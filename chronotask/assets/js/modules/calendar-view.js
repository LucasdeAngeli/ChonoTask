import { h, icon, clear, toast, formModal } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, on, emit } from '../core/store.js';
import { dateOnly, todayStr, addDays, isoLocal } from '../core/format.js';
import { reportRescheduled } from '../core/notify.js';
import { openTaskDrawer } from './task-drawer.js';

const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const WEEKDAYS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
const LANE_H = 24;
const pad = (n) => String(n).padStart(2, '0');
const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
const daysBetween = (a, b) => Math.round((parse(b) - parse(a)) / 86400000);

/** Calendário mensal multi-dia. scope: { pastaId? }. Arrastar uma barra reagenda (e as dependentes em cascata). */
export function mountCalendar(root, scope = {}) {
  const canWrite = state.config.user.caps.manage;
  const t0 = todayStr();
  const ui = { year: +t0.slice(0, 4), month: +t0.slice(5, 7), cliente: '', mine: false, showDone: false, items: [], loading: true, drag: null };

  const toolbar = h('div', { class: 'mb-4 flex flex-wrap items-center gap-2' });
  const board = h('div', { class: 'overflow-hidden rounded-2xl bg-surface-container-lowest shadow-sm' });
  root.append(toolbar, board);

  /** Segunda-feira da 1ª semana visível e quantidade de semanas necessárias. */
  function gridRange() {
    const first = new Date(ui.year, ui.month - 1, 1);
    const start = new Date(ui.year, ui.month - 1, 1 - ((first.getDay() + 6) % 7));
    const last = new Date(ui.year, ui.month, 0);
    const weeks = Math.ceil((((last - start) / 86400000) + 1) / 7);
    return { start: isoLocal(start), weeks };
  }

  async function load() {
    const { start, weeks } = gridRange();
    try {
      const res = await api.get('tarefas', { pasta_id: scope.pastaId, cliente_id: ui.cliente, assignee: ui.mine ? 'me' : '', from: start, to: addDays(start, weeks * 7 - 1) });
      ui.items = res.items.filter((t) => ui.showDone || t.status !== 'done'); ui.loading = false; render();
    } catch (e) { toast(e.message, 'error'); }
  }

  const shift = (n) => { const d = new Date(ui.year, ui.month - 1 + n, 1); ui.year = d.getFullYear(); ui.month = d.getMonth() + 1; load(); };
  const chip = (label, active, fn) => h('button', { class: `ct-chip border ${active ? 'border-primary bg-primary/10 text-primary' : 'border-outline-variant text-on-surface-variant'}`, 'aria-pressed': String(active), onclick: fn }, label);

  function renderToolbar() {
    clear(toolbar);
    toolbar.append(
      h('div', { class: 'flex items-center gap-1' },
        h('button', { class: 'ct-btn-ghost', 'aria-label': 'Mês anterior', onclick: () => shift(-1) }, icon('chevron_left')),
        h('h2', { class: 'min-w-[10rem] text-center font-headline text-base font-bold capitalize' }, `${MONTHS[ui.month - 1]} ${ui.year}`),
        h('button', { class: 'ct-btn-ghost', 'aria-label': 'Próximo mês', onclick: () => shift(1) }, icon('chevron_right')),
        h('button', { class: 'ct-btn-ghost', onclick: () => { ui.year = +t0.slice(0, 4); ui.month = +t0.slice(5, 7); load(); } }, 'Hoje')),
      !scope.pastaId && h('select', { class: 'ct-input w-auto', 'aria-label': 'Filtrar por cliente', onchange: (e) => { ui.cliente = e.target.value; load(); } },
        h('option', { value: '' }, 'Todos os clientes'), state.boot.tree.map((c) => h('option', { value: c.id, selected: String(c.id) === String(ui.cliente) }, c.name))),
      chip('Só minhas', ui.mine, () => { ui.mine = !ui.mine; load(); }),
      chip('Mostrar concluídas', ui.showDone, () => { ui.showDone = !ui.showDone; load(); }),
      h('div', { class: 'ml-auto flex items-center gap-3 text-xs text-on-surface-variant' },
        h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2.5 w-2.5 rounded-sm bg-error' }), 'Prazo crítico (atrasada ou urgente)'),
        canWrite && h('span', {}, 'Arraste para reagendar')));
  }

  /** Atrasada ou urgente (e não concluída) => prazo crítico. */
  const critical = (t) => t.status !== 'done' && (t.priority === 'urgent' || (t.due_date && dateOnly(t.due_date) < t0));

  function render() {
    renderToolbar(); clear(board);
    if (ui.loading) return board.append(h('p', { class: 'p-6 text-sm text-on-surface-variant' }, 'Carregando…'));
    const { start, weeks } = gridRange();
    board.append(h('div', { class: 'grid grid-cols-7 border-b border-outline-variant/50 bg-surface-container-low text-center text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, WEEKDAYS.map((d) => h('div', { class: 'py-2' }, d))));
    for (let w = 0; w < weeks; w++) board.append(weekRow(addDays(start, w * 7)));
  }

  function weekRow(weekStart) {
    const weekEnd = addDays(weekStart, 6);
    const segs = ui.items.map((t) => {
      const s = dateOnly(t.start_date) || dateOnly(t.due_date), e = dateOnly(t.due_date) || s;
      return { t, s, e: e < s ? s : e };
    }).filter((x) => x.s <= weekEnd && x.e >= weekStart).sort((a, b) => (a.s === b.s ? (b.e > a.e ? 1 : -1) : a.s < b.s ? -1 : 1));
    const laneEnds = []; // fim (coluna) de cada faixa, para empacotar sem sobrepor
    segs.forEach((g) => {
      g.col = Math.max(0, daysBetween(weekStart, g.s)); g.end = Math.min(6, daysBetween(weekStart, g.e));
      g.contL = g.s < weekStart; g.contR = g.e > weekEnd;
      let lane = laneEnds.findIndex((end) => end < g.col);
      if (lane === -1) { lane = laneEnds.length; laneEnds.push(-1); }
      laneEnds[lane] = g.end; g.lane = lane;
    });
    const height = Math.max(104, 30 + laneEnds.length * LANE_H + 8);
    const row = h('div', { class: 'relative border-b border-outline-variant/40 last:border-b-0', style: `height:${height}px`, dataset: { week: weekStart } });
    const cols = h('div', { class: 'absolute inset-0 grid grid-cols-7' });
    for (let i = 0; i < 7; i++) {
      const date = addDays(weekStart, i), other = +date.slice(5, 7) !== ui.month, isToday = date === t0;
      cols.append(h('div', { class: `group relative border-r border-outline-variant/40 last:border-r-0 ${other ? 'bg-surface-container-low/60' : ''}`, dataset: { date } },
        h('span', { class: `m-1 inline-flex h-6 min-w-[1.5rem] items-center justify-center rounded-full px-1 text-xs ${isToday ? 'bg-primary font-bold text-on-primary' : other ? 'text-on-surface-variant/60' : 'text-on-surface'}` }, +date.slice(8)),
        canWrite && h('button', { class: 'invisible absolute right-1 top-1 rounded p-0.5 text-on-surface-variant hover:bg-surface-container-high group-hover:visible', 'aria-label': `Nova tarefa em ${date}`, onclick: () => newForDay(date) }, icon('add', '!text-base'))));
    }
    row.append(cols);
    segs.forEach((g) => row.append(bar(g)));

    if (canWrite) { // alvo do arrastar-e-soltar: o dia sob o cursor
      row.addEventListener('dragover', (e) => { if (ui.drag) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; } });
      row.addEventListener('drop', (e) => {
        e.preventDefault(); if (!ui.drag) return;
        const r = row.getBoundingClientRect();
        const col = Math.min(6, Math.max(0, Math.floor(((e.clientX - r.left) / r.width) * 7)));
        move(ui.drag, addDays(weekStart, col));
      });
    }
    return row;
  }

  function bar(g) {
    const t = g.t, crit = critical(t), done = t.status === 'done';
    const color = crit ? 'rgb(var(--ct-error))' : t.cliente_color;
    const el = h('button', {
      class: `absolute z-10 flex items-center gap-1 overflow-hidden px-1.5 text-left text-xs font-medium ${g.contL ? 'rounded-l-none' : 'rounded-l-md'} ${g.contR ? 'rounded-r-none' : 'rounded-r-md'} ${done ? 'line-through opacity-60' : ''} hover:brightness-95 focus-visible:ring-2 focus-visible:ring-primary`,
      style: `left:calc(${(g.col / 7) * 100}% + 2px);width:calc(${((g.end - g.col + 1) / 7) * 100}% - 4px);top:${30 + g.lane * LANE_H}px;height:${LANE_H - 3}px;background:color-mix(in srgb, ${color} 18%, transparent);border-left:3px solid ${color};color:rgb(var(--ct-on-surface))`,
      title: `${t.code} · ${t.title}${t.due_date ? ` · prazo ${dateOnly(t.due_date).split('-').reverse().join('/')}` : ''}`,
      draggable: canWrite ? 'true' : null, dataset: { id: t.id },
      onclick: () => openTaskDrawer(t.id),
      ondragstart: (e) => {
        const r = el.parentElement.getBoundingClientRect();
        const colUnder = Math.floor(((e.clientX - r.left) / r.width) * 7); // coluna agarrada: mantém o "ponto de pegada" ao soltar
        ui.drag = { id: t.id, start: dateOnly(t.start_date), due: dateOnly(t.due_date), grabbed: addDays(el.parentElement.dataset.week, Math.min(6, Math.max(0, colUnder))) };
        e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(t.id));
      },
      ondragend: () => { ui.drag = null; },
    },
      crit && icon('priority_high', '!text-sm text-error'), t.item_type === 'milestone' && icon('flag', '!text-sm'), h('span', { class: 'truncate' }, t.title));
    return el;
  }

  /** Move a tarefa (duração preservada): o dia solto corresponde ao dia agarrado. */
  async function move(drag, dropDay) {
    const delta = daysBetween(drag.grabbed, dropDay);
    ui.drag = null;
    if (!delta) return;
    const body = {};
    if (drag.start) body.start_date = addDays(drag.start, delta);
    if (drag.due) body.due_date = addDays(drag.due, delta);
    try { const res = await api.patch(`tarefas/${drag.id}`, body); reportRescheduled(res); emit('task', { type: 'updated', task: res }); }
    catch (e) { toast(e.message, 'error'); load(); }
  }

  function newForDay(date) {
    const pastas = state.boot.tree.flatMap((c) => c.pastas.map((p) => ({ value: p.id, label: `${c.name} / ${p.name}` })));
    if (!pastas.length) return toast('Crie uma pasta primeiro.', 'error');
    formModal({
      title: `Nova tarefa · ${date.split('-').reverse().join('/')}`, submitLabel: 'Criar',
      fields: [{ name: 'title', label: 'Título', required: true }, { name: 'pasta_id', label: 'Pasta', type: 'select', options: pastas, value: scope.pastaId ?? pastas[0].value }],
      onSubmit: async (v) => { const t = await api.post('tarefas', { title: v.title, pasta_id: Number(v.pasta_id), due_date: date }); emit('task', { type: 'created', task: t }); openTaskDrawer(t.id); },
    });
  }

  const off = on('task', load);
  load();
  return { destroy() { off(); } };
}
