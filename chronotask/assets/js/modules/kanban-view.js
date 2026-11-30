import { h, icon, clear, toast } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, on, emit } from '../core/store.js';
import { STATUS, STATUS_ORDER, PRIORITY, dueStatus, formatSeconds, formatMinutes } from '../core/format.js';
import { openTaskDrawer } from './task-drawer.js';
import { avatarStack } from './list-view.js';
import { trackButton } from './timer.js';

const STRIPE = { urgent: 'bg-error', high: 'bg-orange-500', medium: 'bg-yellow-400', low: 'bg-sky-500', none: 'bg-outline-variant' };

/** Quadro Kanban. scope: { pastaId?, assignee? } (mesmos filtros da Lista). */
export function mountKanbanView(root, scope) {
  const canWrite = state.config.user.caps.manage;
  const ui = { tasks: [], q: '', loading: true, dragId: null };
  const board = h('div', { class: `grid gap-4 md:grid-cols-2 ${scope.compact ? '' : 'xl:grid-cols-4'}` }); // compact: área estreita (dashboard)
  root.append(board);

  async function load() {
    try { ui.tasks = (await api.get('tarefas', { pasta_id: scope.pastaId, assignee: scope.assignee })).items; ui.loading = false; render(); }
    catch (e) { toast(e.message, 'error'); }
  }

  const column = (status) => ui.tasks.filter((t) => t.status === status);

  function render() {
    clear(board);
    if (ui.loading) return board.append(h('p', { class: 'text-sm text-on-surface-variant' }, 'Carregando…'));
    for (const status of STATUS_ORDER) board.append(columnEl(status));
  }

  function columnEl(status) {
    const items = column(status);
    const list = h('div', { class: 'min-h-[80px] flex-1 space-y-3 overflow-y-auto p-3', dataset: { status } }, items.map(card));
    const el = h('section', { class: 'flex max-h-[calc(100vh-14rem)] flex-col rounded-2xl bg-surface-container-low', 'aria-label': STATUS[status].label },
      h('div', { class: 'flex items-center gap-2 px-4 pt-3' },
        h('span', { class: `h-2.5 w-2.5 rounded-full ${STATUS[status].dot}` }),
        h('h2', { class: 'font-headline text-sm font-bold' }, STATUS[status].label),
        h('span', { class: 'ct-chip bg-surface-container-high text-on-surface-variant' }, items.length)),
      canWrite && scope.pastaId && h('button', { class: 'mx-3 mt-2 flex items-center gap-1 rounded-lg px-2 py-1.5 text-left text-sm text-on-surface-variant hover:bg-surface-container-high', onclick: () => quickAdd(status, list) }, icon('add', '!text-base'), 'Adicionar tarefa'),
      list);
    if (canWrite) wireDrop(list, status);
    return el;
  }

  function quickAdd(status, list) {
    if (list.querySelector('input')) return;
    const input = h('input', { class: 'ct-input', placeholder: 'Título (Enter)', maxlength: 255, 'aria-label': 'Novo título' });
    input.addEventListener('keydown', async (e) => {
      if (e.key === 'Escape') return input.remove();
      if (e.key !== 'Enter' || !input.value.trim()) return;
      input.disabled = true;
      try { emit('task', { type: 'created', task: await api.post('tarefas', { title: input.value.trim(), pasta_id: scope.pastaId, status }) }); }
      catch (err) { toast(err.message, 'error'); input.disabled = false; }
    });
    list.prepend(input); input.focus();
  }

  function card(t) {
    const due = dueStatus(t);
    const hasSubs = t.subtask_total > 0;
    const pct = hasSubs ? Math.round(100 * t.subtask_done / t.subtask_total) : (t.estimated_minutes ? Math.min(100, Math.round(t.logged_seconds / 60 / t.estimated_minutes * 100)) : 0);
    return h('article', {
      class: `relative cursor-pointer overflow-hidden rounded-xl bg-surface-container-lowest p-3 pl-4 shadow-sm outline-none transition focus-visible:ring-2 focus-visible:ring-primary ${t.is_archived ? 'opacity-50' : ''}`,
      draggable: canWrite ? 'true' : null, tabindex: '0', dataset: { id: t.id },
      'aria-label': `${t.code} ${t.title}`,
      onclick: () => openTaskDrawer(t.id),
      onkeydown: (e) => keyboard(e, t),
      ondragstart: (e) => { ui.dragId = t.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(t.id)); requestAnimationFrame(() => e.target.classList.add('opacity-40')); },
      ondragend: (e) => { ui.dragId = null; e.target.classList.remove('opacity-40'); clearIndicators(); },
    },
      h('span', { class: `absolute inset-y-0 left-0 w-1 ${STRIPE[t.priority]}` }),
      h('div', { class: 'mb-1 flex items-center justify-between' },
        h('span', { class: 'mono-timer text-xs font-semibold text-on-surface-variant' }, t.code),
        h('span', { class: `ct-chip ${PRIORITY[t.priority].cls}` }, icon('flag', '!text-sm'), PRIORITY[t.priority].label)),
      h('h3', { class: `text-sm font-medium ${t.status === 'done' ? 'line-through text-on-surface-variant' : ''}` }, t.title),
      t.tags.length > 0 && h('div', { class: 'mt-2 flex flex-wrap gap-1' }, t.tags.map((g) => h('span', { class: 'ct-chip bg-primary/10 text-primary' }, `#${g}`))),
      t.blocked_count > 0 && h('div', { class: 'mt-2 flex items-center gap-1 text-xs font-medium text-error' }, icon('lock', '!text-sm'), 'Bloqueada por dependência'),
      (hasSubs || t.estimated_minutes > 0) && h('div', { class: 'mt-3' },
        h('div', { class: 'mb-1 flex justify-between text-[11px] text-on-surface-variant' },
          h('span', {}, hasSubs ? `Checklist ${t.subtask_done}/${t.subtask_total}` : 'Horas'),
          h('span', { class: 'mono-timer' }, hasSubs ? `${pct}%` : `${formatSeconds(t.logged_seconds)} / ${formatMinutes(t.estimated_minutes)}`)),
        h('div', { class: 'h-1.5 overflow-hidden rounded-full bg-surface-container-high' }, h('div', { class: `h-full ${pct >= 100 ? 'bg-secondary' : 'bg-primary'}`, style: `width:${pct}%` }))),
      h('div', { class: 'mt-3 flex items-center justify-between text-xs text-on-surface-variant' },
        h('div', { class: 'flex items-center gap-3' },
          due && h('span', { class: due.tone }, due.text),
          t.comment_count > 0 && h('span', { class: 'inline-flex items-center gap-0.5' }, icon('chat_bubble', '!text-sm'), t.comment_count),
          t.attachment_count > 0 && h('span', { class: 'inline-flex items-center gap-0.5' }, icon('attach_file', '!text-sm'), t.attachment_count),
          t.status !== 'done' && trackButton(t.id, { label: true })),
        avatarStack(t.assignees)));
  }

  /* ---- Drag & drop com atualização otimista ---- */
  function clearIndicators() { board.querySelectorAll('[data-indicator]').forEach((n) => n.remove()); board.querySelectorAll('[data-status]').forEach((l) => l.classList.remove('bg-primary/10')); }

  /** Índice de inserção a partir da posição vertical do mouse. */
  function indexAt(list, y) {
    const cards = [...list.querySelectorAll('article')].filter((c) => Number(c.dataset.id) !== ui.dragId);
    let idx = cards.length;
    for (let i = 0; i < cards.length; i++) { const r = cards[i].getBoundingClientRect(); if (y < r.top + r.height / 2) { idx = i; break; } }
    return { idx, cards };
  }

  function wireDrop(list, status) {
    list.addEventListener('dragover', (e) => {
      if (ui.dragId == null) return;
      e.preventDefault(); e.dataTransfer.dropEffect = 'move';
      clearIndicators(); list.classList.add('bg-primary/10');
      const { idx, cards } = indexAt(list, e.clientY);
      const line = h('div', { dataset: { indicator: '1' }, class: 'h-1 rounded-full bg-primary' });
      cards[idx] ? list.insertBefore(line, cards[idx]) : list.append(line);
    });
    list.addEventListener('dragleave', (e) => { if (!list.contains(e.relatedTarget)) clearIndicators(); });
    list.addEventListener('drop', (e) => {
      e.preventDefault();
      const id = ui.dragId; if (id == null) return;
      const { idx, cards } = indexAt(list, e.clientY);
      clearIndicators();
      const order = cards.map((c) => Number(c.dataset.id)); order.splice(idx, 0, id);
      moveTo(id, status, order);
    });
  }

  async function moveTo(id, status, order) {
    const before = ui.tasks;
    const rank = new Map(order.map((tid, i) => [tid, i]));
    ui.tasks = ui.tasks.map((t) => (t.id === id ? { ...t, status } : t))
      .sort((a, b) => (a.status === status && b.status === status ? rank.get(a.id) - rank.get(b.id) : 0));
    render();
    try { await api.post('tarefas/reorder', { status, ids: order }); emit('task', { type: 'moved', skip: true }); }
    catch (e) { ui.tasks = before; render(); toast(e.message, 'error'); }
  }

  /** Alternativa de teclado: Alt+← / Alt+→ move o cartão para a coluna vizinha (fim da coluna). */
  function keyboard(e, t) {
    if (e.key === 'Enter' && e.target === e.currentTarget) return openTaskDrawer(t.id);
    if (!canWrite || !e.altKey || !['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
    e.preventDefault();
    const i = STATUS_ORDER.indexOf(t.status) + (e.key === 'ArrowRight' ? 1 : -1);
    if (i < 0 || i >= STATUS_ORDER.length) return;
    const target = STATUS_ORDER[i];
    moveTo(t.id, target, [...column(target).map((x) => x.id), t.id]).then(() => board.querySelector(`[data-id="${t.id}"]`)?.focus());
  }

  const off = on('task', (d) => { if (!d?.skip) load(); });
  const offTimer = on('timer', () => !ui.loading && render());
  load();
  return { destroy() { off(); offTimer(); } };
}
