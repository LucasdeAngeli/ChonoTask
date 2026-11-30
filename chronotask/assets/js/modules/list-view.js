import { h, icon, clear, debounce, toast } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, on, emit } from '../core/store.js';
import { STATUS, STATUS_ORDER, PRIORITY, dueStatus, formatSeconds, formatMinutes, dateOnly, todayStr, addDays } from '../core/format.js';
import { openTaskDrawer } from './task-drawer.js';
import { trackButton, isRunning } from './timer.js';

/** Faixas de prazo: Atrasadas / A Fazer Hoje (vence hoje ou já está em andamento) / Próximas (7 dias) / Futuras & Backlog. */
export function dueBucket(t) {
  const today = todayStr(), d = dateOnly(t.due_date);
  if (d && d < today) return 'overdue';
  if (d === today || t.status === 'in_progress') return 'today';
  if (d && d <= addDays(today, 7)) return 'week';
  return 'later';
}

const GROUPS = {
  due: { keys: ['overdue', 'today', 'week', 'later'], label: (k) => ({ overdue: 'Atrasadas', today: 'A Fazer Hoje', week: 'Próximas (Esta Semana)', later: 'Futuras & Backlog' })[k], of: dueBucket,
    dot: { overdue: 'bg-error', today: 'bg-primary', week: 'bg-tertiary', later: 'bg-outline-variant' } },
  status: { keys: STATUS_ORDER, label: (k) => STATUS[k].label, of: (t) => t.status },
  priority: { keys: ['urgent', 'high', 'medium', 'low', 'none'], label: (k) => PRIORITY[k].label, of: (t) => t.priority },
};

export function avatarStack(ids, max = 3) {
  const users = ids.map((id) => state.userById.get(id)).filter(Boolean);
  return h('div', { class: 'flex -space-x-2' },
    users.slice(0, max).map((u) => h('img', { src: u.avatar, alt: u.name, title: u.name, class: 'h-6 w-6 rounded-full border-2 border-surface-container-lowest bg-surface-container-high', loading: 'lazy' })),
    users.length > max && h('span', { class: 'flex h-6 w-6 items-center justify-center rounded-full border-2 border-surface-container-lowest bg-surface-container-high text-[10px] font-semibold' }, `+${users.length - max}`),
  );
}

/**
 * @param {HTMLElement} root
 * @param {{pastaId?:number, assignee?:string, groupBy?:'status'|'priority'|'due', hideDone?:boolean, quickToday?:boolean}} scope
 *   pastaId => visão da pasta; assignee:'me' => Minhas Tarefas; groupBy/hideDone/quickToday => stream do Dashboard
 */
export function mountListView(root, scope) {
  const ui = { tasks: [], group: scope.groupBy || 'status', q: '', selected: new Set(), collapsed: new Set(scope.groupBy === 'due' ? ['later'] : []), loading: true };
  const canWrite = state.config.user.caps.manage;
  const compact = !!scope.groupBy; // área estreita (dashboard): sem coluna de pasta; prioridade vira ícone ao lado do título
  const COLS = compact ? 'lg:grid-cols-[56px_minmax(0,1fr)_110px_110px_64px]' : 'lg:grid-cols-[56px_minmax(0,1fr)_150px_110px_130px_110px_90px]';

  const list = h('div', { class: 'space-y-3' });
  const dock = h('div');
  const search = h('input', { type: 'search', class: 'ct-input max-w-xs', placeholder: 'Buscar nesta lista…', 'aria-label': 'Buscar tarefas', oninput: debounce((e) => { ui.q = e.target.value.trim(); load(); }, 250) });
  const groupSel = h('select', { class: 'ct-input w-auto', 'aria-label': 'Agrupar por', onchange: (e) => { ui.group = e.target.value; render(); } },
    [['status', 'Status'], ['priority', 'Prioridade'], ['due', 'Prazo']].map(([v, l]) => h('option', { value: v, selected: v === ui.group }, `Agrupar: ${l}`)));
  root.append(
    h('div', { class: 'mb-4 flex flex-wrap items-center gap-2' }, search, groupSel),
    h('div', { class: `hidden gap-3 px-4 text-xs font-semibold uppercase tracking-wide text-on-surface-variant lg:grid ${COLS}` },
      h('span'), h('span', {}, 'Tarefa'), !compact && h('span', {}, 'Pasta / Cliente'), !compact && h('span', {}, 'Prioridade'), h('span', {}, 'Prazo'), h('span', {}, 'Horas'), h('span', {}, 'Membros')),
    list, dock,
  );

  async function load() {
    try {
      const { items } = await api.get('tarefas', { pasta_id: scope.pastaId, assignee: scope.assignee, q: ui.q });
      ui.tasks = items.filter((t) => (!scope.hideDone || t.status !== 'done') && (!scope.filter || scope.filter(t))); ui.loading = false;
      ui.selected = new Set([...ui.selected].filter((id) => items.some((t) => t.id === id)));
      render();
    } catch (e) { toast(e.message, 'error'); }
  }

  function render() {
    clear(list);
    if (ui.loading) { list.append(h('p', { class: 'p-6 text-sm text-on-surface-variant' }, 'Carregando…')); return; }
    const g = GROUPS[ui.group];
    if (!ui.tasks.length && !scope.pastaId) {
      list.append(h('div', { class: 'rounded-2xl bg-surface-container-lowest p-10 text-center text-on-surface-variant' }, icon('task_alt', '!text-4xl'), h('p', { class: 'mt-2' }, 'Nenhuma tarefa por aqui.')));
    }
    for (const key of g.keys) {
      const items = ui.tasks.filter((t) => g.of(t) === key);
      if (!items.length && !(scope.pastaId && ui.group === 'status') && !(scope.quickToday && key === 'today')) continue;
      list.append(groupBlock(key, items));
    }
    renderDock();
  }

  function groupBlock(key, items) {
    const g = GROUPS[ui.group];
    const open = !ui.collapsed.has(key);
    const est = items.reduce((a, t) => a + t.estimated_minutes, 0), logged = items.reduce((a, t) => a + t.logged_seconds, 0);
    const meta = ui.group === 'status' ? STATUS[key] : g.dot ? { dot: g.dot[key] } : null;
    return h('section', { class: 'overflow-hidden rounded-2xl bg-surface-container-lowest shadow-sm' },
      h('button', { class: 'flex w-full items-center gap-2 px-4 py-3 text-left hover:bg-surface-container-low', 'aria-expanded': String(open),
        onclick: () => { open ? ui.collapsed.add(key) : ui.collapsed.delete(key); render(); } },
        icon(open ? 'expand_more' : 'chevron_right'),
        meta && h('span', { class: `h-2.5 w-2.5 rounded-full ${meta.dot}` }),
        h('span', { class: 'font-headline text-sm font-bold' }, g.label(key)),
        h('span', { class: 'ct-chip bg-surface-container-high text-on-surface-variant' }, items.length),
        h('span', { class: 'ml-auto text-xs text-on-surface-variant mono-timer' }, `${formatSeconds(logged)} / ${formatMinutes(est)}`)),
      open && h('div', { class: 'divide-y divide-outline-variant/40' }, items.map(row),
        canWrite && scope.pastaId && ui.group === 'status' && quickAdd(key),
        canWrite && scope.quickToday && ui.group === 'due' && key === 'today' && quickAddToday()),
    );
  }

  function quickAdd(status) {
    const input = h('input', { class: 'ct-input', placeholder: '+ Adicionar tarefa (Enter para salvar)', maxlength: 255, 'aria-label': `Adicionar tarefa em ${STATUS[status].label}` });
    input.addEventListener('keydown', async (e) => {
      if (e.key !== 'Enter' || !input.value.trim()) return;
      input.disabled = true;
      try {
        const t = await api.post('tarefas', { title: input.value.trim(), pasta_id: scope.pastaId, status });
        emit('task', { type: 'created', task: t });
      } catch (err) { toast(err.message, 'error'); input.disabled = false; }
    });
    return h('div', { class: 'p-3' }, input);
  }

  /** Dashboard: adicionar tarefa para hoje, atribuída a mim (a pasta escolhida fica lembrada). */
  function quickAddToday() {
    const pastas = state.boot.tree.flatMap((c) => c.pastas.map((p) => ({ id: p.id, label: `${c.name} / ${p.name}` })));
    if (!pastas.length) return h('p', { class: 'p-3 text-xs text-on-surface-variant' }, 'Crie uma pasta para adicionar tarefas.');
    const last = Number(localStorage.getItem('ct-last-pasta'));
    const sel = h('select', { class: 'ct-input w-auto max-w-[14rem]', 'aria-label': 'Pasta da nova tarefa' }, pastas.map((p) => h('option', { value: p.id, selected: p.id === last }, p.label)));
    const input = h('input', { class: 'ct-input', placeholder: '+ Adicionar nova tarefa para hoje (Enter)', maxlength: 255, 'aria-label': 'Nova tarefa para hoje' });
    input.addEventListener('keydown', async (e) => {
      if (e.key !== 'Enter' || !input.value.trim()) return;
      input.disabled = true;
      try {
        localStorage.setItem('ct-last-pasta', sel.value);
        emit('task', { type: 'created', task: await api.post('tarefas', { title: input.value.trim(), pasta_id: Number(sel.value), due_date: todayStr(), assignees: [state.config.user.id] }) });
      } catch (err) { toast(err.message, 'error'); input.disabled = false; }
    });
    return h('div', { class: 'flex gap-2 p-3' }, input, sel);
  }

  function row(t) {
    const due = dueStatus(t);
    const done = t.status === 'done';
    return h('div', { class: `grid cursor-pointer grid-cols-[56px_minmax(0,1fr)] items-center gap-3 px-4 py-3 hover:bg-surface-container-low ${COLS} ${t.is_archived ? 'opacity-50' : ''}`,
      tabindex: '0', role: 'button', onclick: () => openTaskDrawer(t.id),
      onkeydown: (e) => { if (e.key === 'Enter' && e.target === e.currentTarget) openTaskDrawer(t.id); } },
      h('div', { class: 'flex items-center gap-2', onclick: (e) => e.stopPropagation() },
        canWrite && h('input', { type: 'checkbox', class: 'h-4 w-4 accent-primary', 'aria-label': `Selecionar ${t.code}`, checked: ui.selected.has(t.id),
          onchange: (e) => { e.target.checked ? ui.selected.add(t.id) : ui.selected.delete(t.id); renderDock(); } }),
        canWrite && h('button', { class: done ? 'text-secondary' : 'text-on-surface-variant hover:text-secondary', title: done ? 'Reabrir' : 'Concluir', 'aria-label': done ? 'Reabrir tarefa' : 'Concluir tarefa',
          onclick: () => quickStatus(t, done ? 'todo' : 'done') }, icon(done ? 'check_circle' : 'radio_button_unchecked'))),
      h('div', { class: 'min-w-0' },
        h('div', { class: 'flex items-center gap-2' },
          h('span', { class: `truncate text-sm font-medium ${done ? 'line-through text-on-surface-variant' : ''}` }, t.title),
          t.item_type === 'milestone' && icon('flag', '!text-base text-tertiary'),
          compact && t.priority !== 'none' && h('span', { class: PRIORITY[t.priority].flag, title: `Prioridade ${PRIORITY[t.priority].label}` }, icon('flag', '!text-base'))),
        h('div', { class: 'mt-0.5 flex flex-wrap items-center gap-2 text-xs text-on-surface-variant' },
          h('span', { class: 'mono-timer' }, t.code),
          t.subtask_total > 0 && h('span', { class: 'inline-flex items-center gap-0.5' }, icon('checklist', '!text-sm'), `${t.subtask_done}/${t.subtask_total}`),
          t.blocked_count > 0 && h('span', { class: 'inline-flex items-center gap-0.5 text-error' }, icon('lock', '!text-sm'), 'Bloqueada'),
          t.comment_count > 0 && h('span', { class: 'inline-flex items-center gap-0.5' }, icon('chat_bubble', '!text-sm'), t.comment_count),
          t.attachment_count > 0 && h('span', { class: 'inline-flex items-center gap-0.5' }, icon('attach_file', '!text-sm'), t.attachment_count),
          t.tags.map((tag) => h('span', { class: 'ct-chip bg-primary/10 text-primary' }, `#${tag}`)))),
      !compact && h('div', { class: 'hidden items-center gap-2 text-sm lg:flex' },
        h('span', { class: 'h-2.5 w-2.5 shrink-0 rounded-full', style: `background:${t.cliente_color}` }),
        h('span', { class: 'truncate', title: `${t.cliente_name} / ${t.pasta_name}` }, t.pasta_name)),
      !compact && h('div', { class: 'hidden lg:block' }, h('span', { class: `ct-chip ${PRIORITY[t.priority].cls}` }, icon('flag', '!text-sm'), PRIORITY[t.priority].label)),
      h('div', { class: `hidden text-xs lg:block ${due?.tone || ''}` }, due?.text || '—'),
      h('div', { class: 'mono-timer hidden items-center gap-1 text-xs lg:flex' }, `${formatSeconds(t.logged_seconds)} / ${formatMinutes(t.estimated_minutes)}`, trackButton(t.id)),
      h('div', { class: 'hidden lg:block' }, avatarStack(t.assignees)),
    );
  }

  async function quickStatus(t, status) {
    try { const upd = await api.patch(`tarefas/${t.id}`, { status }); emit('task', { type: 'updated', task: upd }); } catch (e) { toast(e.message, 'error'); }
  }

  /* ---- Dock de ações em massa ---- */
  function renderDock() {
    clear(dock);
    if (!ui.selected.size) return;
    const ids = [...ui.selected];
    const apply = async (changes) => {
      try { await api.post('tarefas/bulk', { ids, action: 'update', changes }); ui.selected.clear(); emit('task', { type: 'bulk' }); } catch (e) { toast(e.message, 'error'); }
    };
    const select = (label, opts, field) => h('select', { class: 'ct-input w-auto py-1.5', 'aria-label': label, onchange: (e) => e.target.value && apply({ [field]: field === 'assignees' ? [Number(e.target.value)] : e.target.value }) },
      h('option', { value: '' }, label), opts.map(([v, l]) => h('option', { value: v }, l)));
    dock.append(h('div', { class: 'fixed bottom-6 left-1/2 z-40 flex max-w-[95vw] -translate-x-1/2 flex-wrap items-center gap-2 rounded-2xl bg-on-surface px-4 py-3 text-surface shadow-2xl' },
      h('span', { class: 'text-sm font-semibold' }, `${ids.length} selecionada${ids.length > 1 ? 's' : ''}`),
      select('Status', STATUS_ORDER.map((s) => [s, STATUS[s].label]), 'status'),
      select('Prioridade', Object.entries(PRIORITY).map(([k, v]) => [k, v.label]), 'priority'),
      select('Responsável', state.boot.team.map((u) => [u.id, u.name]), 'assignees'),
      h('input', { type: 'date', class: 'ct-input w-auto py-1.5', 'aria-label': 'Prazo', onchange: (e) => e.target.value && apply({ due_date: e.target.value }) }),
      h('button', { class: 'ct-btn bg-error text-on-primary', onclick: async () => {
        if (!confirm(`Excluir ${ids.length} tarefa(s)? Esta ação não pode ser desfeita.`)) return;
        try { await api.post('tarefas/bulk', { ids, action: 'delete' }); ui.selected.clear(); emit('task', { type: 'bulk' }); } catch (e) { toast(e.message, 'error'); }
      } }, icon('delete', '!text-base'), 'Excluir'),
      h('button', { class: 'ct-btn-ghost !text-surface', 'aria-label': 'Limpar seleção', onclick: () => { ui.selected.clear(); render(); } }, icon('close'))));
  }

  const off = on('task', load);
  const offTimer = on('timer', () => !ui.loading && render());
  load();
  return { destroy() { off(); offTimer(); dock.remove(); } };
}
