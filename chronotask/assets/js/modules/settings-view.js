import { h, icon, clear, toast, formModal } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, setBoot } from '../core/store.js';
import { formatDateTime } from '../core/format.js';

const caps = () => state.config.user.caps;
const refreshBoot = async () => setBoot(await api.get('bootstrap'));
const brl = (n) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n);

const TABS = [
  ['workspace', 'Workspace', 'tune', () => caps().workspace],
  ['clientes', 'Clientes e Pastas', 'folder', () => caps().workspace],
  ['tags', 'Tags', 'sell', () => caps().workspace],
  ['equipe', 'Equipe', 'groups', () => caps().team],
  ['armazenamento', 'Armazenamento', 'storage', () => caps().admin],
  ['diagnostico', 'Diagnóstico', 'troubleshoot', () => caps().admin],
];

const field = (label, control, hint) => h('label', { class: 'block text-xs font-medium text-on-surface-variant' }, h('span', { class: 'mb-1 block' }, label), control, hint && h('span', { class: 'mt-1 block font-normal' }, hint));
const card = (title, ...children) => h('section', { class: 'rounded-2xl bg-surface-container-lowest p-5 shadow-sm' }, title && h('h2', { class: 'mb-4 font-headline text-base font-bold' }, title), ...children);
const input = (props) => h('input', { class: 'ct-input', ...props });

/** Executa uma ação de salvar com feedback e trava o botão. */
async function saving(btn, fn, okMsg = 'Salvo') {
  btn.disabled = true;
  try { await fn(); toast(okMsg); } catch (e) { toast(e.message, 'error'); } finally { btn.disabled = false; }
}

export function mountSettings(root, tab) {
  const available = TABS.filter((t) => t[3]());
  if (!available.length) { root.append(h('p', { class: 'text-on-surface-variant' }, 'Você não tem permissão para acessar as configurações.')); return {}; }
  const current = available.find((t) => t[0] === tab) || available[0];

  const content = h('div', { class: 'space-y-4' });
  root.append(
    h('nav', { class: 'mb-6 flex gap-1 overflow-x-auto border-b border-outline-variant/50', 'aria-label': 'Configurações' },
      available.map(([key, label, ic]) => h('a', { href: `${state.config.basePath}configuracoes/${key}`, class: `flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium ${key === current[0] ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-on-surface'}`, 'aria-current': key === current[0] ? 'page' : null,
        onclick: (e) => { e.preventDefault(); history.pushState({}, '', `${state.config.basePath}configuracoes/${key}`); window.dispatchEvent(new PopStateEvent('popstate')); } }, icon(ic, '!text-base'), label))),
    content);

  const views = { workspace, clientes, tags, equipe, armazenamento, diagnostico };
  views[current[0]]().catch((e) => toast(e.message, 'error'));

  /* ------------------------------ Workspace ------------------------------ */
  async function workspace() {
    const { workspace: ws } = await api.get('settings');
    const name = input({ value: ws.name, maxlength: 150 });
    const daily = input({ type: 'number', step: '0.5', min: '0.5', max: '24', value: ws.daily_goal_minutes / 60 });
    const weekly = input({ type: 'number', step: '0.5', min: '1', max: '168', value: ws.weekly_goal_minutes / 60 });
    const taskGoal = input({ type: 'number', step: '1', min: '1', max: '100', value: ws.daily_task_goal });
    const support = h('textarea', { class: 'ct-input', rows: 3, maxlength: 600, placeholder: 'Ex.: Dúvidas? Fale com suporte@suaagencia.com.br ou no ramal 123.', 'aria-label': 'Mensagem de suporte' }); support.value = ws.support_text || '';
    const save = h('button', { class: 'ct-btn-primary', onclick: () => saving(save, async () => {
      await api.patch('settings/workspace', { name: name.value, daily_goal_minutes: Math.round(daily.value * 60), weekly_goal_minutes: Math.round(weekly.value * 60), daily_task_goal: Number(taskGoal.value), support_text: support.value });
      state.config.supportText = support.value;
      await refreshBoot();
    }) }, icon('save', '!text-base'), 'Salvar');
    content.append(card('Workspace', h('div', { class: 'grid max-w-3xl gap-4 sm:grid-cols-2 lg:grid-cols-4' }, field('Nome', name), field('Meta diária (horas)', daily), field('Meta semanal (horas)', weekly), field('Meta de tarefas concluídas por dia', taskGoal)),
      h('div', { class: 'mt-4 max-w-3xl' }, field('Mensagem de suporte (aparece em Ajuda e Suporte)', support)),
      h('p', { class: 'mt-2 text-xs text-on-surface-variant' }, 'As metas alimentam os KPIs do Dashboard e o gráfico do Timesheet.'), h('div', { class: 'mt-4' }, save)));
  }

  /* --------------------------- Clientes e Pastas --------------------------- */
  async function clientes() {
    const { clientes: list } = await api.get('settings');
    if (!list.length) content.append(card('Clientes', h('p', { class: 'text-sm text-on-surface-variant' }, 'Nenhum cliente ainda. Use o botão + na barra lateral.')));
    for (const c of list) {
      const name = input({ value: c.name, maxlength: 150, 'aria-label': 'Nome do cliente' });
      const code = input({ value: c.code, maxlength: 8, class: 'ct-input w-24 uppercase', 'aria-label': 'Sigla' });
      const color = h('input', { type: 'color', value: c.color, class: 'h-9 w-12 cursor-pointer rounded border border-outline-variant bg-transparent', 'aria-label': 'Cor' });
      const archived = c.status === 'archived';
      const save = h('button', { class: 'ct-btn-primary', onclick: () => saving(save, async () => { await api.patch(`clientes/${c.id}`, { name: name.value, code: code.value, color: color.value }); await refreshBoot(); }) }, icon('save', '!text-base'), 'Salvar');
      const toggle = h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: () => saving(toggle, async () => { await api.patch(`clientes/${c.id}`, { status: archived ? 'active' : 'archived' }); await refreshBoot(); views.clientes_reload(); }, archived ? 'Cliente reativado' : 'Cliente arquivado') }, icon('archive', '!text-base'), archived ? 'Reativar' : 'Arquivar');
      content.append(card(null,
        h('div', { class: `flex flex-wrap items-end gap-3 ${archived ? 'opacity-60' : ''}` }, h('div', { class: 'min-w-[12rem] flex-1' }, field('Cliente', name)), field('Sigla (novas tarefas)', code), field('Cor', color), save, toggle),
        c.pastas.length > 0 && h('div', { class: 'mt-4 space-y-2 border-t border-outline-variant/40 pt-4' }, c.pastas.map(pastaRow))));
    }
  }
  views.clientes_reload = () => { clear(content); clientes(); };

  function pastaRow(p) {
    const name = input({ value: p.name, maxlength: 150, 'aria-label': 'Nome da pasta' });
    const status = input({ value: p.campaign_status || '', maxlength: 60, class: 'ct-input w-40', 'aria-label': 'Status da campanha' });
    const budget = input({ type: 'number', min: '0', step: '1', value: Math.round(p.budget_minutes / 60), class: 'ct-input w-24', 'aria-label': 'Orçamento em horas' });
    const vis = h('input', { type: 'checkbox', class: 'h-4 w-4 accent-primary', checked: p.is_client_visible, id: `pv${p.id}` });
    const save = h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: () => saving(save, async () => {
      await api.patch(`pastas/${p.id}`, { name: name.value, campaign_status: status.value, budget_minutes: Math.round(budget.value * 60), is_client_visible: vis.checked }); await refreshBoot();
    }) }, icon('save', '!text-base'), 'Salvar');
    return h('div', { class: 'flex flex-wrap items-end gap-3' }, icon('folder', 'text-on-surface-variant'),
      h('div', { class: 'min-w-[10rem] flex-1' }, field('Pasta', name)), field('Status da campanha', status), field('Orçamento (h)', budget),
      h('label', { class: 'flex items-center gap-2 pb-2 text-xs text-on-surface-variant', for: `pv${p.id}` }, vis, 'Visível ao cliente'), save);
  }

  /* -------------------------------- Tags --------------------------------- */
  async function tags() {
    const { tags: list } = await api.get('settings');
    const nName = input({ placeholder: 'Nova tag (ex.: BlackFriday)', maxlength: 60, 'aria-label': 'Nome da nova tag' });
    const nColor = h('input', { type: 'color', value: '#4648d4', class: 'h-9 w-12 rounded border border-outline-variant bg-transparent', 'aria-label': 'Cor da nova tag' });
    const add = h('button', { class: 'ct-btn-primary', onclick: () => saving(add, async () => { await api.post('tags', { name: nName.value, color: nColor.value }); await refreshBoot(); clear(content); await tags(); }, 'Tag criada') }, icon('add', '!text-base'), 'Adicionar');
    content.append(card('Tags', h('div', { class: 'mb-4 flex items-end gap-2' }, h('div', { class: 'max-w-xs flex-1' }, nName), nColor, add),
      list.length ? h('div', { class: 'divide-y divide-outline-variant/40' }, list.map((t) => {
        const name = input({ value: t.name, maxlength: 60, 'aria-label': 'Nome da tag' }); const color = h('input', { type: 'color', value: t.color, class: 'h-9 w-12 rounded border border-outline-variant bg-transparent', 'aria-label': 'Cor' });
        const save = h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: () => saving(save, async () => { await api.patch(`tags/${t.id}`, { name: name.value, color: color.value }); await refreshBoot(); }) }, icon('save', '!text-base'), 'Salvar');
        const del = h('button', { class: 'ct-btn-ghost text-error', 'aria-label': `Excluir ${t.name}`, onclick: async () => {
          if (!confirm(`Excluir a tag #${t.name}? Ela será removida de ${t.uses} tarefa(s).`)) return;
          await saving(del, async () => { await api.del(`tags/${t.id}`); await refreshBoot(); clear(content); await tags(); }, 'Tag excluída');
        } }, icon('delete', '!text-base'));
        return h('div', { class: 'flex flex-wrap items-center gap-2 py-2' }, h('div', { class: 'max-w-xs flex-1' }, name), color, h('span', { class: 'w-24 text-xs text-on-surface-variant' }, `${t.uses} tarefa${t.uses === 1 ? '' : 's'}`), save, del);
      })) : h('p', { class: 'text-sm text-on-surface-variant' }, 'Nenhuma tag ainda. Elas também são criadas ao digitar #tags numa tarefa.')));
  }

  /* -------------------------------- Equipe -------------------------------- */
  const ROLES = [['none', 'Sem acesso'], ['colaborador', 'Colaborador'], ['gestor', 'Gestor'], ['cliente', 'Cliente']];
  async function equipe() {
    const [team, { clientes: cls }] = await Promise.all([api.get('team'), api.get('settings').catch(() => ({ clientes: [] }))]);
    const { users, can_edit_rates, assignable } = team;
    const q = input({ type: 'search', placeholder: 'Buscar usuário…', 'aria-label': 'Buscar usuário', class: 'ct-input max-w-xs' });
    const list = h('div', { class: 'divide-y divide-outline-variant/40' });
    const draw = () => { clear(list); users.filter((u) => !q.value || (u.name + u.login).toLowerCase().includes(q.value.toLowerCase())).forEach((u) => list.append(memberRow(u, cls, can_edit_rates, assignable))); };
    q.addEventListener('input', draw); draw();
    const invite = h('button', { class: 'ct-btn-primary', onclick: () => inviteModal(assignable) }, icon('add', '!text-base'), 'Convidar pessoa');
    content.append(card('Equipe e permissões',
      h('p', { class: 'mb-3 text-xs text-on-surface-variant' }, 'Gestor vê tudo e gerencia o workspace; Colaborador cria tarefas e registra horas; Cliente só vê itens marcados como "Visível ao cliente" dos clientes vinculados. Administradores do WordPress têm acesso total.'),
      h('div', { class: 'mb-3 flex flex-wrap items-center justify-between gap-2' }, q, invite), list));
  }

  function inviteModal(assignable) {
    const labels = { colaborador: 'Colaborador', gestor: 'Gestor', cliente: 'Cliente' };
    formModal({
      title: 'Convidar pessoa', submitLabel: 'Enviar convite',
      fields: [
        { name: 'name', label: 'Nome', required: true, maxlength: 100 },
        { name: 'email', label: 'E-mail', type: 'email', required: true, maxlength: 100 },
        { name: 'role', label: 'Papel', type: 'select', value: 'colaborador', options: assignable.filter((r) => r !== 'none').map((r) => ({ value: r, label: labels[r] })) },
      ],
      onSubmit: async (v) => {
        const res = await api.post('team/invite', v);
        toast(res.mail_sent ? 'Convite enviado por e-mail' : 'Usuário criado, mas o e-mail não pôde ser enviado. Use "Reenviar convite".', res.mail_sent ? 'info' : 'error');
        clear(content); await equipe();
      },
    });
  }


  function memberRow(u, cls, canRates, assignable) {
    let role = u.role; let clientIds = [...u.client_ids];
    const row = h('div', { class: 'flex flex-wrap items-center gap-3 py-3' });
    const render = () => {
      clear(row);
      const sel = h('select', { class: 'ct-input w-40', 'aria-label': `Papel de ${u.name}`, disabled: u.is_self || u.locked, onchange: (e) => { role = e.target.value; render(); } },
        ROLES.filter(([v]) => assignable.includes(v)).map(([v, l]) => h('option', { value: v, selected: v === role }, l)));
      const rate = canRates && input({ type: 'number', min: '0', step: '0.01', value: u.rate || '', placeholder: '0,00', class: 'ct-input w-28', 'aria-label': `Taxa por hora de ${u.name}` });
      const save = h('button', { class: 'ct-btn-primary', onclick: () => saving(save, async () => {
        const body = {};
        if (role !== u.role && u.role !== 'admin') body.role = role;
        if (role === 'cliente') body.client_ids = clientIds;
        if (canRates && rate && Number(rate.value || 0) !== Number(u.rate || 0)) body.rate = Number(rate.value || 0);
        if (!Object.keys(body).length) return;
        const res = await api.patch(`team/${u.id}`, body);
        Object.assign(u, res.users.find((x) => x.id === u.id)); role = u.role; clientIds = [...u.client_ids];
        render();
      }) }, icon('save', '!text-base'), 'Salvar');
      row.append(h('img', { src: u.avatar, alt: '', class: 'h-8 w-8 rounded-full bg-surface-container-high' }),
        h('div', { class: 'min-w-[10rem] flex-1' }, h('div', { class: 'text-sm font-medium' }, u.name, u.is_self && h('span', { class: 'ml-2 text-xs text-on-surface-variant' }, '(você)')), h('div', { class: 'text-xs text-on-surface-variant' }, `@${u.login}`)),
        u.role === 'admin' ? h('span', { class: 'ct-chip bg-primary/10 text-primary' }, 'Administrador (acesso total)') : u.locked ? h('span', { class: 'ct-chip bg-surface-container-high text-on-surface-variant' }, `${ROLES.find((r) => r[0] === u.role)?.[1] || u.role} · somente administrador altera`) : sel,
        u.pending && h('span', { class: 'ct-chip bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300' }, 'Convite pendente'),
        u.pending && !u.locked && h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: (e) => saving(e.currentTarget, async () => { const r = await api.post(`team/${u.id}/resend`); if (!r.mail_sent) throw new Error('Não foi possível enviar o e-mail.'); }, 'Convite reenviado') }, icon('mail', '!text-base'), 'Reenviar convite'),
        rate && field('R$/hora', rate),
        role === 'cliente' && h('div', { class: 'flex w-full flex-wrap gap-2 pl-11' }, h('span', { class: 'self-center text-xs text-on-surface-variant' }, 'Pode ver:'),
          cls.length ? cls.map((c) => { const on = clientIds.includes(c.id);
            return h('button', { class: `ct-chip border ${on ? 'border-primary bg-primary/10 text-primary' : 'border-outline-variant text-on-surface-variant'}`, 'aria-pressed': String(on), onclick: () => { clientIds = on ? clientIds.filter((x) => x !== c.id) : [...clientIds, c.id]; render(); } }, c.name); })
            : h('span', { class: 'text-xs text-on-surface-variant' }, 'Nenhum cliente cadastrado.')),
        ((u.role !== 'admin' && !u.locked) || (rate && !u.locked) || (u.role === 'admin' && rate)) && save);
    };
    render();
    return row;
  }

  /* ------------------------------- Diagnóstico ------------------------------- */
  const STATUS_UI = { ok: ['check_circle', 'text-secondary'], warn: ['warning', 'text-orange-600 dark:text-orange-300'], error: ['error', 'text-error'] };
  async function diagnostico() {
    const { checks, summary } = await api.get('settings/health');
    const again = h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: () => { clear(content); diagnostico().catch((e) => toast(e.message, 'error')); } }, icon('refresh', '!text-base'), 'Reexecutar');
    const mail = h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: () => saving(mail, async () => { await api.post('settings/health/test-mail'); }, 'E-mail de teste enviado para você') }, icon('mail', '!text-base'), 'Enviar e-mail de teste');
    content.append(card('Diagnóstico da instalação',
      h('div', { class: 'mb-4 flex flex-wrap items-center gap-2' },
        h('span', { class: 'ct-chip bg-secondary-container text-secondary' }, `${summary.ok} ok`), summary.warn > 0 && h('span', { class: 'ct-chip bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300' }, `${summary.warn} aviso${summary.warn > 1 ? 's' : ''}`),
        summary.error > 0 && h('span', { class: 'ct-chip bg-error-container text-error' }, `${summary.error} erro${summary.error > 1 ? 's' : ''}`), h('div', { class: 'ml-auto flex gap-2' }, mail, again)),
      h('ul', { class: 'divide-y divide-outline-variant/40' }, checks.map((c) => h('li', { class: 'flex items-start gap-3 py-3' },
        icon(STATUS_UI[c.status][0], `mt-0.5 ${STATUS_UI[c.status][1]}`),
        h('div', { class: 'min-w-0 flex-1' }, h('div', { class: 'text-sm font-medium' }, c.label), h('div', { class: 'text-xs text-on-surface-variant' }, c.detail), c.hint && h('div', { class: 'mt-1 rounded-lg bg-surface-container-low px-2 py-1 text-xs' }, c.hint))))),
      h('p', { class: 'mt-3 text-xs text-on-surface-variant' }, 'Guia completo de instalação e de cron do servidor: docs/INSTALL.md (no pacote do plugin).')));
  }

  /* ----------------------------- Armazenamento ----------------------------- */
  async function armazenamento() {
    const s = await api.get('settings/storage');
    const st = s.status;
    const path = input({ value: s.custom_path, placeholder: '/caminho/absoluto/fora/da/web-root', 'aria-label': 'Caminho do vault', disabled: s.constant_set });
    const mb = input({ type: 'number', min: '1', max: '50', value: s.max_upload_mb, class: 'ct-input w-28', 'aria-label': 'Limite de upload em MB' });
    const purge = h('input', { type: 'checkbox', class: 'h-4 w-4 accent-primary', checked: s.purge_on_uninstall, id: 'purge1' });
    const purgeVault = h('input', { type: 'checkbox', class: 'h-4 w-4 accent-primary', checked: s.purge_vault, id: 'purge2' });
    const save = h('button', { class: 'ct-btn-primary', onclick: () => saving(save, async () => {
      await api.patch('settings/storage', { custom_path: s.constant_set ? undefined : path.value, max_upload_mb: Number(mb.value), purge_on_uninstall: purge.checked, purge_vault: purgeVault.checked });
      clear(content); await armazenamento();
    }, 'Configurações revalidadas') }, icon('save', '!text-base'), 'Salvar e revalidar');
    const ok = st.ok && !(st.warnings || []).length;
    content.append(
      card('Cofre de anexos (vault)',
        h('div', { class: `mb-4 flex items-start gap-3 rounded-xl p-3 text-sm ${ok ? 'bg-secondary-container text-secondary' : 'bg-error-container text-error'}` }, icon(ok ? 'check_circle' : 'error'),
          h('div', {}, h('div', { class: 'font-semibold' }, ok ? 'Armazenamento seguro' : 'Atenção'), h('div', { class: 'mono-timer break-all text-xs' }, st.path || '(indisponível)'),
            h('div', { class: 'text-xs' }, `Origem: ${st.source} · Verificado em ${formatDateTime(new Date((st.checked_at || 0) * 1000).toISOString().slice(0, 19).replace('T', ' '))}`),
            (st.warnings || []).map((w) => h('p', { class: 'mt-1 text-xs' }, w)))),
        h('div', { class: 'grid max-w-2xl gap-4' }, field('Caminho personalizado', path, s.constant_set ? 'Definido pela constante CHRONOTASK_VAULT_PATH no wp-config.php (tem prioridade).' : 'Vazio = padrão (pasta acima da raiz do WordPress). Arquivos já enviados NÃO são movidos ao trocar o caminho.'), field('Limite por arquivo (MB, máx. 50)', mb)),
        (st.attempts || []).length > 0 && h('details', { class: 'mt-4 text-xs text-on-surface-variant' }, h('summary', { class: 'cursor-pointer' }, 'Diagnóstico das tentativas'),
          h('ul', { class: 'mt-2 space-y-1' }, st.attempts.map((a) => h('li', { class: 'mono-timer break-all' }, `${a.ok ? '✔' : '✖'} ${a.source}: ${a.path} — ${a.reason}`))))),
      card('Desinstalação',
        h('label', { class: 'mb-2 flex items-center gap-2 text-sm', for: 'purge1' }, purge, 'Apagar tabelas e opções ao desinstalar o plugin'),
        h('label', { class: 'flex items-center gap-2 text-sm', for: 'purge2' }, purgeVault, 'Apagar também os arquivos do vault (irreversível)'),
        h('p', { class: 'mt-2 text-xs text-on-surface-variant' }, 'Sem essas marcas, desinstalar o plugin não remove nenhum dado.'), h('div', { class: 'mt-4' }, save)));
  }

  return { destroy() {} };
}
