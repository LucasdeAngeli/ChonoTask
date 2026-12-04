import { h, icon, clear, debounce, toast, formModal, leave } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, emit, on } from '../core/store.js';
import { reportRescheduled } from '../core/notify.js';
import { isRunning, toggleTimer, canTrack, timer, elapsedSeconds, clock } from './timer.js';
import { STATUS, STATUS_ORDER, PRIORITY, dateOnly, dueStatus, formatSeconds, formatMinutes, formatDateTime, formatBytes } from '../core/format.js';

let current = null; // { destroy }

export async function openTaskDrawer(id) {
  current?.destroy();
  const canWrite = state.config.user.caps.manage;
  const isClient = state.config.user.caps.client;

  const body = h('div', { class: 'flex-1 space-y-6 overflow-y-auto p-6' }, h('p', { class: 'text-sm text-on-surface-variant' }, 'Carregando…'));
  const syncLabel = h('span', { class: 'text-xs text-on-surface-variant' }, '');
  const footer = h('div', { class: 'flex items-center justify-between border-t border-outline-variant/50 px-6 py-3' });
  const header = h('div', { class: 'flex items-center justify-between gap-2 border-b border-outline-variant/50 px-6 py-3' });
  const panel = h('aside', { class: 'flex h-full w-full max-w-2xl flex-col bg-surface-container-lowest shadow-2xl', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Detalhes da tarefa' }, header, body, footer);
  const overlay = h('div', { class: 'fixed inset-0 z-50 flex justify-end bg-black/30 backdrop-blur-[1px]', onclick: (e) => e.target === overlay && close() }, panel);
  const onKey = (e) => { if (e.key === 'Escape') close(); };
  const prevFocus = document.activeElement;

  let live = null;
  const offTimer = on('timer', () => task && reload());
  const cleanup = () => { clearInterval(live); offTimer(); document.removeEventListener('keydown', onKey); };
  function close() {
    saveNow.flush?.();
    leave(overlay); cleanup(); current = null; prevFocus?.focus?.();
  }
  document.addEventListener('keydown', onKey);
  document.body.append(overlay);
  current = { destroy: () => { overlay.remove(); cleanup(); } };

  let task;
  const pending = {};
  const flush = async () => {
    const changes = { ...pending }; Object.keys(pending).forEach((k) => delete pending[k]);
    if (!Object.keys(changes).length) return;
    syncLabel.textContent = 'Salvando…';
    try {
      const upd = await api.patch(`tarefas/${id}`, changes);
      task = { ...task, ...upd, comments: task.comments, timeline: task.timeline };
      reportRescheduled(upd);
      syncLabel.textContent = 'Salvo';
      emit('task', { type: 'updated', task: upd });
      if ('status' in changes || 'is_archived' in changes) render();
    } catch (e) { syncLabel.textContent = 'Erro ao salvar'; toast(e.message, 'error'); }
  };
  const saveNow = debounce(flush, 700);
  const set = (field, value) => { pending[field] = value; saveNow(); };

  async function reload() {
    await flush(); // não perde edição pendente ao recarregar
    try { task = await api.get(`tarefas/${id}`); render(); } catch (e) { toast(e.message, 'error'); close(); }
  }
  const apply = (t) => { task = { ...t, timeline: task.timeline }; reportRescheduled(t); emit('task', { type: 'updated', task: t }); render(); };

  function field(label, control) {
    return h('label', { class: 'block text-xs font-medium text-on-surface-variant' }, h('span', { class: 'mb-1 block' }, label), control);
  }
  const section = (title, ...children) => h('section', {}, h('h3', { class: 'mb-2 font-headline text-sm font-bold' }, title), ...children);

  function render() {
    const ro = !canWrite;
    clear(header); clear(footer); clear(body);

    header.append(
      h('div', { class: 'flex items-center gap-2 text-xs text-on-surface-variant' }, icon('folder', '!text-base'), `${task.cliente_name} / ${task.pasta_name}`),
      h('div', { class: 'flex items-center gap-1' },
        h('select', { class: 'ct-input w-auto py-1.5', 'aria-label': 'Status', disabled: ro, onchange: (e) => { task.status = e.target.value; set('status', e.target.value); } },
          STATUS_ORDER.map((s) => h('option', { value: s, selected: s === task.status }, STATUS[s].label))),
        h('button', { class: 'ct-btn-ghost', title: 'Copiar link', 'aria-label': 'Copiar link da tarefa', onclick: () => { navigator.clipboard?.writeText(`${location.origin}${state.config.basePath}pasta/${task.pasta_id}?tarefa=${task.id}`); toast('Link copiado'); } }, icon('link')),
        h('button', { class: 'ct-btn-ghost', 'aria-label': 'Fechar', onclick: close }, icon('close'))));

    const due = dueStatus(task);
    body.append(
      h('div', {},
        h('div', { class: 'mb-2 flex items-center gap-3' },
          h('span', { class: 'mono-timer text-xs font-semibold text-primary' }, task.code),
          !isClient && h('button', { class: `ct-chip ${task.is_client_visible ? 'bg-secondary-container text-secondary' : 'bg-surface-container-high text-on-surface-variant'}`, disabled: ro,
            onclick: () => { task.is_client_visible = !task.is_client_visible; set('is_client_visible', task.is_client_visible); render(); } },
            icon(task.is_client_visible ? 'visibility' : 'lock', '!text-sm'), task.is_client_visible ? 'Visível para o cliente' : 'Interno')),
        h('input', { class: 'w-full bg-transparent font-headline text-2xl font-bold focus:outline-none', value: task.title, maxlength: 255, readOnly: ro, 'aria-label': 'Título',
          oninput: (e) => set('title', e.target.value) })),

      h('div', { class: 'grid grid-cols-2 gap-3' },
        field('Prioridade', h('select', { class: 'ct-input', disabled: ro, onchange: (e) => set('priority', e.target.value) },
          Object.entries(PRIORITY).map(([k, v]) => h('option', { value: k, selected: k === task.priority }, v.label)))),
        field('Pasta', h('select', { class: 'ct-input', disabled: ro, onchange: (e) => set('pasta_id', Number(e.target.value)) },
          state.boot.tree.flatMap((c) => c.pastas.map((p) => h('option', { value: p.id, selected: p.id === task.pasta_id }, `${c.name} / ${p.name}`))))),
        field('Fase (Gantt)', h('select', { class: 'ct-input', disabled: ro, onchange: (e) => set('fase_id', e.target.value ? Number(e.target.value) : null) },
          h('option', { value: '' }, 'Sem fase'), (state.boot.tree.flatMap((c) => c.pastas).find((p) => p.id === task.pasta_id)?.fases || []).map((f) => h('option', { value: f.id, selected: f.id === task.fase_id }, f.name)))),
        field('Início', h('input', { type: 'date', class: 'ct-input', value: dateOnly(task.start_date), disabled: ro, onchange: (e) => set('start_date', e.target.value || null) })),
        field(`Término ${due && task.status !== 'done' ? `· ${due.text}` : ''}`, h('input', { type: 'date', class: `ct-input ${due?.tone?.includes('error') ? 'border-error' : ''}`, value: dateOnly(task.due_date), disabled: ro, onchange: (e) => set('due_date', e.target.value || null) })),
        field('Estimativa (minutos)', h('input', { type: 'number', min: 0, step: 15, class: 'ct-input', value: task.estimated_minutes, disabled: ro, onchange: (e) => set('estimated_minutes', Number(e.target.value) || 0) })),
        field('Timebox · início (agenda do dia)', h('input', { type: 'time', class: 'ct-input', value: task.timebox_start || '', disabled: ro, onchange: (e) => set('timebox_start', e.target.value || null) })),
        field('Timebox · fim', h('input', { type: 'time', class: 'ct-input', value: task.timebox_end || '', disabled: ro, onchange: (e) => set('timebox_end', e.target.value || null) })),
        field('Tags (separadas por vírgula)', h('input', { class: 'ct-input', value: task.tags.map((t) => `#${t}`).join(', '), disabled: ro, placeholder: '#BlackFriday, #Dev',
          onchange: (e) => set('tags', e.target.value.split(',').map((s) => s.trim().replace(/^#/, '')).filter(Boolean)) }))),

      !isClient && section('Responsáveis', assigneePicker(ro)),

      !isClient && timeWidget(),

      section('Dependências', dependencies(ro)),
      section('Descrição', richText('description', task.description, 'Descreva a tarefa…', ro)),
      section(`Checklist (${task.subtasks.filter((s) => s.done).length}/${task.subtasks.length})`, checklist(ro)),
      !isClient && section('Arquivos e links', attachments(ro)),
      section('Diretrizes', richText('guidelines', task.guidelines, 'Diretrizes e links de referência…', ro)),
      !isClient && section('Histórico e comentários', activity(ro)),
    );

    footer.append(syncLabel, ro ? h('span') : h('div', { class: 'flex items-center gap-2' },
      h('button', { class: 'ct-btn-ghost', onclick: () => { task.is_archived = !task.is_archived; set('is_archived', task.is_archived); toast(task.is_archived ? 'Tarefa arquivada' : 'Tarefa restaurada'); if (task.is_archived) setTimeout(close, 900); } }, icon('archive', '!text-base'), task.is_archived ? 'Restaurar' : 'Arquivar'),
      task.status !== 'done' && h('button', { class: 'ct-btn-primary', onclick: () => { task.status = 'done'; set('status', 'done'); saveNow.flush(); } }, icon('check', '!text-base'), 'Marcar como Concluída')));
  }

  /** Widget de tempo: total x estimativa, cronômetro e sessões recentes. */
  function timeWidget() {
    clearInterval(live);
    const running = isRunning(id);
    const total = task.logged_seconds;
    const pct = task.estimated_minutes ? Math.min(100, Math.round(total / 60 / task.estimated_minutes * 100)) : 0;
    const ticker = h('span', { class: 'mono-timer text-sm font-semibold text-secondary' }, clock(elapsedSeconds()));
    if (running) live = setInterval(() => { ticker.textContent = clock(elapsedSeconds()); }, 1000);
    const logs = task.time_logs || [];
    return h('div', { class: 'rounded-xl bg-surface-container-low p-4' },
      h('div', { class: 'flex items-baseline justify-between text-sm' }, h('span', { class: 'font-semibold' }, 'Tempo registrado'),
        h('span', { class: 'mono-timer' }, `${formatSeconds(total)} / ${formatMinutes(task.estimated_minutes)} · ${pct}%`)),
      h('div', { class: 'mt-2 h-2 overflow-hidden rounded-full bg-surface-container-high' }, h('div', { class: `h-full ${pct >= 100 ? 'bg-error' : 'bg-secondary'}`, style: `width:${pct}%` })),
      canTrack() && h('div', { class: 'mt-3 flex flex-wrap items-center gap-2' },
        h('button', { class: running ? 'ct-btn bg-secondary text-surface-container-lowest' : 'ct-btn-primary', onclick: () => toggleTimer(id) }, icon(running ? 'stop' : 'play_arrow', '!text-base'), running ? 'Parar cronômetro' : 'Iniciar cronômetro'),
        running && ticker,
        h('button', { class: 'ct-btn-ghost', onclick: manualEntry }, icon('add', '!text-base'), 'Registrar manual')),
      timer.active && !running && canTrack() && h('p', { class: 'mt-2 text-xs text-on-surface-variant' }, `Iniciar aqui encerra o cronômetro de ${timer.active.task_code}.`),
      logs.length > 0 && h('ul', { class: 'mt-3 space-y-1 border-t border-outline-variant/40 pt-3' }, logs.map((l) => h('li', { class: 'group flex items-center gap-2 text-xs' },
        h('span', { class: `h-2 w-2 shrink-0 rounded-full ${l.running ? 'animate-pulse bg-secondary' : l.billable ? 'bg-secondary' : 'bg-outline-variant'}`, title: l.billable ? 'Faturável' : 'Não faturável' }),
        h('span', { class: 'text-on-surface-variant' }, formatDateTime(l.started_at)),
        h('span', { class: 'min-w-0 flex-1 truncate' }, `${l.user}${l.description ? ` — ${l.description}` : ''}`),
        h('span', { class: 'mono-timer font-semibold' }, l.running ? 'em andamento' : formatSeconds(l.seconds)),
        !l.running && (l.user_id === state.config.user.id || state.config.user.caps.workspace) && h('button', { class: 'invisible text-on-surface-variant hover:text-error group-hover:visible', 'aria-label': 'Excluir sessão',
          onclick: async () => { if (!confirm('Excluir esta sessão de tempo?')) return; try { await api.del(`time/${l.id}`); emit('task', { type: 'time' }); await reload(); } catch (e) { toast(e.message, 'error'); } } }, icon('close', '!text-base')))))
    );
  }

  function manualEntry() {
    formModal({
      title: 'Registrar tempo manualmente', submitLabel: 'Registrar',
      fields: [
        { name: 'date', label: 'Data', type: 'date', required: true, value: new Date().toLocaleDateString('sv-SE') },
        { name: 'minutes', label: 'Duração (minutos)', type: 'number', required: true, value: 60 },
        { name: 'description', label: 'Descrição (opcional)', maxlength: 255 },
        { name: 'billable', label: 'Tipo', type: 'select', value: '1', options: [{ value: '1', label: 'Faturável' }, { value: '0', label: 'Não faturável' }] },
      ],
      onSubmit: async (v) => { await api.post('time/manual', { task_id: id, date: v.date, minutes: Number(v.minutes), description: v.description, billable: v.billable === '1' }); emit('task', { type: 'time' }); await reload(); },
    });
  }

  function assigneePicker(ro) {
    return h('div', { class: 'flex flex-wrap gap-2' }, state.boot.team.map((u) => {
      const on = task.assignees.includes(u.id);
      return h('button', { class: `ct-chip border ${on ? 'border-primary bg-primary/10 text-primary' : 'border-outline-variant text-on-surface-variant'}`, disabled: ro, 'aria-pressed': String(on),
        onclick: () => { task.assignees = on ? task.assignees.filter((x) => x !== u.id) : [...task.assignees, u.id]; set('assignees', task.assignees); render(); } },
        h('img', { src: u.avatar, alt: '', class: 'h-4 w-4 rounded-full' }), u.name);
    }));
  }

  function richText(fieldName, html, placeholder, ro) {
    const editor = h('div', { class: 'ct-rich min-h-[96px] rounded-lg border border-outline-variant bg-surface-container-lowest p-3 text-sm focus:outline-none focus:ring-2 focus:ring-primary/40',
      contenteditable: ro ? 'false' : 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': fieldName, 'data-placeholder': placeholder,
      oninput: () => set(fieldName, editor.innerHTML) });
    editor.innerHTML = html || ''; // HTML já sanitizado no servidor (wp_kses_post na gravação e na leitura)
    const cmd = (c, label, ic) => h('button', { type: 'button', class: 'ct-btn-ghost !p-1', title: label, 'aria-label': label, onmousedown: (e) => { e.preventDefault(); document.execCommand(c); editor.dispatchEvent(new Event('input')); } }, icon(ic, '!text-base'));
    return h('div', {}, !ro && h('div', { class: 'mb-1 flex gap-1' }, cmd('bold', 'Negrito', 'format_bold'), cmd('italic', 'Itálico', 'format_italic'), cmd('insertUnorderedList', 'Lista', 'format_list_bulleted')), editor);
  }

  function checklist(ro) {
    const input = h('input', { class: 'ct-input', placeholder: '+ Adicionar item (Enter)', maxlength: 255, disabled: ro });
    input.addEventListener('keydown', async (e) => {
      if (e.key !== 'Enter' || !input.value.trim()) return;
      try { apply(await api.post(`tarefas/${id}/subtarefas`, { title: input.value.trim() })); } catch (err) { toast(err.message, 'error'); }
    });
    return h('div', { class: 'space-y-1' },
      task.subtasks.map((s) => h('div', { class: 'group flex items-center gap-2 rounded-lg px-1 py-1 hover:bg-surface-container-low' },
        h('input', { type: 'checkbox', class: 'h-4 w-4 accent-primary', checked: s.done, disabled: ro, 'aria-label': s.title,
          onchange: async (e) => { try { apply(await api.patch(`subtarefas/${s.id}`, { done: e.target.checked })); } catch (err) { toast(err.message, 'error'); } } }),
        h('span', { class: `flex-1 text-sm ${s.done ? 'line-through text-on-surface-variant' : ''}` }, s.title),
        !ro && h('button', { class: 'invisible text-on-surface-variant hover:text-error group-hover:visible', 'aria-label': 'Remover item',
          onclick: async () => { try { apply(await api.del(`subtarefas/${s.id}`)); } catch (err) { toast(err.message, 'error'); } } }, icon('close', '!text-base')))),
      !ro && input);
  }

  function dependencies(ro) {
    const list = (title, items, direction) => h('div', {},
      h('div', { class: 'mb-1 text-xs font-medium text-on-surface-variant' }, title),
      items.length ? items.map((d) => h('div', { class: 'mb-1 flex items-center gap-2 rounded-lg bg-surface-container-low px-3 py-2 text-sm' },
        icon(direction === 'blocked_by' ? 'lock' : 'link', '!text-base'), h('span', { class: 'mono-timer text-xs' }, d.code), h('span', { class: 'flex-1 truncate' }, d.title),
        h('span', { class: `ct-chip ${STATUS[d.status].cls}` }, STATUS[d.status].label),
        !ro && h('button', { 'aria-label': 'Remover dependência', class: 'text-on-surface-variant hover:text-error',
          onclick: async () => { try { apply(await api.del(`tarefas/${id}/dependencias`, { other_id: d.id, direction })); } catch (e) { toast(e.message, 'error'); } } }, icon('close', '!text-base'))))
        : h('div', { class: 'text-xs text-on-surface-variant' }, '—'),
      !ro && addDependency(direction));
    return h('div', { class: 'grid gap-3 sm:grid-cols-2' }, list('Aguardando / Bloqueada por', task.blocked_by, 'blocked_by'), list('Bloqueia / Dá sequência a', task.blocks, 'blocks'));
  }

  function addDependency(direction) {
    const results = h('div', { class: 'mt-1 space-y-1' });
    const input = h('input', { class: 'ct-input py-1.5 text-xs', placeholder: '+ Buscar por código ou título', 'aria-label': 'Adicionar dependência',
      oninput: debounce(async (e) => {
        clear(results);
        const q = e.target.value.trim(); if (q.length < 2) return;
        try {
          const { items } = await api.get('tarefas', { q });
          items.filter((t) => t.id !== id).slice(0, 5).forEach((t) => results.append(h('button', { class: 'block w-full truncate rounded-md px-2 py-1 text-left text-xs hover:bg-surface-container-high',
            onclick: async () => { try { apply(await api.post(`tarefas/${id}/dependencias`, { other_id: t.id, direction })); } catch (err) { toast(err.message, 'error'); } } }, `${t.code} · ${t.title}`)));
        } catch { /* busca é best-effort */ }
      }, 250) });
    return h('div', {}, input, results);
  }

  /* ---------------- Arquivos e links ---------------- */
  const up = { busy: false, msg: '' };
  const PREVIEW = /^(image\/(png|jpeg|gif|webp)|application\/pdf|video\/mp4|text\/plain)$/;
  const safeHref = (u) => { try { const x = new URL(u); return ['http:', 'https:'].includes(x.protocol) ? x.href : '#'; } catch { return '#'; } };

  async function sendFiles(files) {
    const max = state.config.maxUploadMb * 1024 * 1024;
    const list = [...files];
    up.busy = true;
    for (let i = 0; i < list.length; i++) {
      const f = list[i];
      up.msg = `Enviando ${i + 1}/${list.length}: ${f.name}`; render();
      if (f.size > max) { toast(`"${f.name}" excede o limite de ${state.config.maxUploadMb} MB.`, 'error'); continue; }
      try { const fd = new FormData(); fd.append('file', f); task.attachments = (await api.upload(`tarefas/${id}/anexos`, fd)).attachments; }
      catch (e) { toast(`${f.name}: ${e.message}`, 'error'); }
    }
    up.busy = false; up.msg = ''; emit('task', { type: 'updated' }); render();
  }

  function attachments(ro) {
    const list = task.attachments || [];
    const files = list.filter((a) => a.type === 'file'), links = list.filter((a) => a.type === 'link');
    const input = h('input', { type: 'file', multiple: true, class: 'hidden', 'aria-label': 'Selecionar arquivos', onchange: (e) => { if (e.target.files.length) sendFiles(e.target.files); e.target.value = ''; } });
    const zone = h('div', { class: 'flex cursor-pointer flex-col items-center gap-1 rounded-xl border-2 border-dashed border-outline-variant p-5 text-center text-sm text-on-surface-variant transition hover:border-primary hover:bg-primary/5', role: 'button', tabindex: '0', 'aria-label': 'Adicionar arquivos',
      onclick: () => input.click(), onkeydown: (e) => (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), input.click()),
      ondragover: (e) => { e.preventDefault(); zone.classList.add('border-primary', 'bg-primary/5'); }, ondragleave: () => zone.classList.remove('border-primary', 'bg-primary/5'),
      ondrop: (e) => { e.preventDefault(); zone.classList.remove('border-primary', 'bg-primary/5'); if (e.dataTransfer.files.length) sendFiles(e.dataTransfer.files); } },
      icon('upload_file', '!text-3xl'), up.busy ? h('span', { class: 'font-medium text-primary' }, up.msg) : h('span', {}, 'Arraste arquivos aqui ou clique para enviar'),
      h('span', { class: 'text-xs' }, `PNG, JPG, PDF, FIG, MP4, documentos… até ${state.config.maxUploadMb} MB. Guardados com segurança fora do site.`));

    const url = h('input', { class: 'ct-input', type: 'url', placeholder: 'https://… (Drive, Figma, Notion)', maxlength: 2000, 'aria-label': 'URL do link' });
    const title = h('input', { class: 'ct-input', placeholder: 'Título (opcional)', maxlength: 255, 'aria-label': 'Título do link' });
    const addLink = h('button', { class: 'ct-btn-primary', onclick: async () => {
      if (!url.value.trim()) return;
      try { task.attachments = (await api.post(`tarefas/${id}/links`, { url: url.value.trim(), title: title.value })).attachments; emit('task', { type: 'updated' }); render(); }
      catch (e) { toast(e.message, 'error'); }
    } }, icon('add_link', '!text-base'), 'Adicionar');

    const remove = (a) => async () => {
      if (!confirm(`Remover "${a.name}"?${a.type === 'file' ? ' O arquivo será apagado do servidor.' : ''}`)) return;
      try { task.attachments = (await api.del(`anexos/${a.id}`)).attachments; emit('task', { type: 'updated' }); render(); } catch (e) { toast(e.message, 'error'); }
    };
    const canDelete = (a) => !ro && (a.user_id === state.config.user.id || state.config.user.caps.workspace);
    const base = `${state.config.basePath}download/`;

    return h('div', { class: 'space-y-3' }, !ro && [zone, input],
      files.length > 0 && h('ul', { class: 'space-y-2' }, files.map((a) => h('li', { class: 'flex items-center gap-3 rounded-xl bg-surface-container-low p-2' },
        a.mime && a.mime.startsWith('image/') && PREVIEW.test(a.mime) ? h('img', { src: `${base}${a.id}?inline=1`, alt: '', loading: 'lazy', class: 'h-10 w-10 shrink-0 rounded-lg object-cover' })
          : h('span', { class: 'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-surface-container-high text-on-surface-variant' }, icon(a.mime === 'application/pdf' ? 'picture_as_pdf' : (a.mime || '').startsWith('video/') ? 'movie' : 'description')),
        h('div', { class: 'min-w-0 flex-1' }, h('div', { class: 'truncate text-sm font-medium', title: a.name }, a.name), h('div', { class: 'text-xs text-on-surface-variant' }, `${formatBytes(a.size)} · ${a.user} · ${formatDateTime(a.created_at)}`)),
        PREVIEW.test(a.mime || '') && h('a', { class: 'ct-btn-ghost !p-1.5', href: `${base}${a.id}?inline=1`, target: '_blank', rel: 'noopener noreferrer', 'aria-label': `Visualizar ${a.name}`, title: 'Visualizar' }, icon('visibility', '!text-base')),
        h('a', { class: 'ct-btn-ghost !p-1.5', href: `${base}${a.id}`, download: a.name, 'aria-label': `Baixar ${a.name}`, title: 'Baixar' }, icon('download', '!text-base')),
        canDelete(a) && h('button', { class: 'ct-btn-ghost !p-1.5 text-error', 'aria-label': `Remover ${a.name}`, onclick: remove(a) }, icon('delete', '!text-base'))))),
      links.length > 0 && h('ul', { class: 'space-y-2' }, links.map((a) => h('li', { class: 'flex items-center gap-3 rounded-xl bg-surface-container-low p-2' },
        h('span', { class: 'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary' }, icon('link')),
        h('div', { class: 'min-w-0 flex-1' }, h('a', { class: 'block truncate text-sm font-medium text-primary hover:underline', href: safeHref(a.url), target: '_blank', rel: 'noopener noreferrer nofollow', title: a.url }, a.name), h('div', { class: 'truncate text-xs text-on-surface-variant' }, `${(() => { try { return new URL(a.url).host; } catch { return ''; } })()} · ${a.user}`)),
        h('a', { class: 'ct-btn-ghost !p-1.5', href: safeHref(a.url), target: '_blank', rel: 'noopener noreferrer nofollow', 'aria-label': `Abrir ${a.name}` }, icon('open_in_new', '!text-base')),
        canDelete(a) && h('button', { class: 'ct-btn-ghost !p-1.5 text-error', 'aria-label': `Remover ${a.name}`, onclick: remove(a) }, icon('delete', '!text-base'))))),
      !ro && h('div', { class: 'flex flex-wrap gap-2' }, h('div', { class: 'min-w-[12rem] flex-1' }, url), h('div', { class: 'w-44' }, title), addLink),
      ro && !list.length && h('p', { class: 'text-sm text-on-surface-variant' }, 'Nenhum anexo.'));
  }

  function activity(ro) {
    const box = h('textarea', { class: 'ct-input', rows: 2, maxlength: 5000, placeholder: 'Escreva um comentário… use @login para mencionar', disabled: ro, 'aria-label': 'Novo comentário' });
    const feed = [
      ...task.comments.map((c) => ({ at: c.at, node: h('div', { class: 'flex gap-3' }, h('img', { src: c.avatar, alt: '', class: 'h-7 w-7 rounded-full' }),
        h('div', { class: 'min-w-0 flex-1 rounded-xl bg-surface-container-low p-3' }, h('div', { class: 'text-xs text-on-surface-variant' }, `${c.user} · ${formatDateTime(c.at)}`), h('p', { class: 'mt-1 whitespace-pre-wrap break-words text-sm' }, c.content))) })),
      ...(task.timeline || []).filter((e) => e.action !== 'attachment_downloaded').map((e) => ({ at: e.at, node: h('div', { class: 'flex items-center gap-2 text-xs text-on-surface-variant' }, icon('history', '!text-sm'), `${e.user} · ${describe(e)} · ${formatDateTime(e.at)}`) })),
    ].sort((a, b) => (a.at < b.at ? 1 : -1));
    return h('div', { class: 'space-y-3' },
      !ro && h('div', { class: 'space-y-2' }, box, h('div', { class: 'flex justify-end' }, h('button', { class: 'ct-btn-primary', onclick: async () => {
        if (!box.value.trim()) return;
        try { apply(await api.post(`tarefas/${id}/comentarios`, { content: box.value })); reloadTimeline(); } catch (e) { toast(e.message, 'error'); } } }, 'Comentar'))),
      feed.map((f) => f.node));
  }

  const ACTIONS = { task_created: 'criou a tarefa', comment_added: 'comentou', dependency_added: 'adicionou uma dependência', dependency_removed: 'removeu uma dependência', attachment_added: 'anexou um arquivo', link_added: 'adicionou um link', attachment_removed: 'removeu um anexo', time_started: 'iniciou o cronômetro', time_stopped: 'parou o cronômetro', time_manual: 'registrou horas', time_adjusted: 'ajustou horas', time_deleted: 'removeu uma sessão de tempo' };
  const FIELDS = { status: 'status', priority: 'prioridade', title: 'título', due_date: 'prazo', start_date: 'início', assignees: 'responsáveis', pasta_id: 'pasta', is_archived: 'arquivamento', estimated_minutes: 'estimativa', is_client_visible: 'visibilidade' };
  function describe(e) {
    if (e.action === 'task_updated' && e.payload) return `alterou ${Object.keys(e.payload).filter((k) => FIELDS[k]).map((k) => FIELDS[k]).join(', ') || 'a tarefa'}`;
    return ACTIONS[e.action] || e.action;
  }
  async function reloadTimeline() { try { task = { ...(await api.get(`tarefas/${id}`)) }; render(); } catch { /* ignora */ } }

  await reload();
}
