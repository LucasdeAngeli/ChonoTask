import { h, icon, clear, toast, formModal } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, on, emit, setBoot } from '../core/store.js';
import { dateOnly, todayStr, addDays } from '../core/format.js';
import { reportRescheduled } from '../core/notify.js';
import { openTaskDrawer } from './task-drawer.js';
import { avatarStack } from './list-view.js';

const ROW = 36, HEAD = 52, LEFT = 330, BAR_H = 20;
const ZOOMS = { day: { w: 32, label: 'Dia' }, week: { w: 14, label: 'Semana' }, month: { w: 5, label: 'Mês' } };
const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
const BAR_COLOR = { todo: 'bg-primary/35', in_progress: 'bg-primary', review: 'bg-tertiary', done: 'bg-secondary' };
const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
const daysBetween = (a, b) => Math.round((parse(b) - parse(a)) / 86400000);
const NS = 'http://www.w3.org/2000/svg';
const svg = (tag, attrs = {}) => { const el = document.createElementNS(NS, tag); Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v)); return el; };

/** Gantt da pasta: lista à esquerda, linha do tempo à direita, dependências e caminho crítico. */
export function mountGantt(root, scope) {
  const canWrite = state.config.user.caps.manage;
  const t0 = todayStr();
  const ui = { data: null, zoom: 'day', critical: true, collapsed: new Set(), loading: true };

  const toolbar = h('div', { class: 'mb-3 flex flex-wrap items-center gap-2' });
  const frame = h('div', { class: 'relative overflow-auto rounded-2xl bg-surface-container-lowest shadow-sm', style: 'max-height:calc(100vh - 17rem);min-height:240px' });
  root.append(toolbar, frame);

  async function load() {
    try {
      ui.data = await api.get(`pastas/${scope.pastaId}/gantt`); ui.loading = false; render();
      if (!ui.scrolled) { ui.scrolled = true; frame.scrollLeft = Math.max(0, +frame.dataset.todayX - 120); } // abre perto de hoje
    }
    catch (e) { toast(e.message, 'error'); }
  }

  const spanOf = (t) => {
    const due = dateOnly(t.due_date), start = dateOnly(t.start_date);
    if (!due && !start) return null;
    const s = start || due, e = due || start;
    return { s, e: e < s ? s : e };
  };

  function renderToolbar() {
    clear(toolbar);
    toolbar.append(
      h('div', { class: 'flex rounded-lg bg-surface-container-high p-0.5 text-sm', role: 'group', 'aria-label': 'Zoom' }, Object.entries(ZOOMS).map(([k, z]) =>
        h('button', { class: `rounded-md px-3 py-1 font-medium ${ui.zoom === k ? 'bg-surface-container-lowest shadow-sm' : 'text-on-surface-variant'}`, 'aria-pressed': String(ui.zoom === k), onclick: () => { ui.zoom = k; render(); } }, z.label))),
      h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: scrollToToday }, icon('today', '!text-base'), 'Hoje'),
      h('button', { class: `ct-chip border ${ui.critical ? 'border-error bg-error-container text-error' : 'border-outline-variant text-on-surface-variant'}`, 'aria-pressed': String(ui.critical), onclick: () => { ui.critical = !ui.critical; render(); } }, icon('bolt', '!text-sm'), 'Caminho crítico'),
      canWrite && h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: newFase }, icon('add', '!text-base'), 'Nova fase'),
      h('div', { class: 'ml-auto flex flex-wrap items-center gap-3 text-xs text-on-surface-variant' },
        legend('bg-primary', 'Em andamento'), legend('bg-tertiary', 'Revisão'), legend('bg-secondary', 'Concluída'), legend('bg-error', 'Crítica'),
        h('span', { class: 'inline-flex items-center gap-1' }, icon('flag', '!text-sm'), 'Marco'),
        canWrite && h('span', {}, 'Arraste as barras · duplo clique agenda')));
  }
  const legend = (cls, label) => h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: `h-2.5 w-2.5 rounded-sm ${cls}` }), label);

  /** Linhas: cabeçalho de fase + tarefas (datadas primeiro, por início). */
  function buildRows() {
    const { fases, items } = ui.data;
    const sorter = (a, b) => { const sa = spanOf(a), sb = spanOf(b); return !sa ? 1 : !sb ? -1 : sa.s < sb.s ? -1 : sa.s > sb.s ? 1 : a.id - b.id; };
    const groups = fases.map((f) => ({ fase: f, tasks: items.filter((t) => t.fase_id === f.id).sort(sorter) }));
    const loose = items.filter((t) => !t.fase_id || !fases.some((f) => f.id === t.fase_id)).sort(sorter);
    if (loose.length || !fases.length) groups.push({ fase: fases.length ? { id: 0, name: 'Sem fase' } : null, tasks: loose });
    const rows = [];
    groups.forEach((g) => {
      if (g.fase) rows.push({ kind: 'fase', fase: g.fase, count: g.tasks.length });
      if (!g.fase || !ui.collapsed.has(g.fase.id)) g.tasks.forEach((t) => rows.push({ kind: 'task', t }));
    });
    return rows;
  }

  function render() {
    renderToolbar(); clear(frame);
    if (ui.loading) return frame.append(h('p', { class: 'p-6 text-sm text-on-surface-variant' }, 'Carregando…'));
    const { items, edges, critical } = ui.data;
    const rows = buildRows();
    const dated = items.map(spanOf).filter(Boolean);
    const first = dated.length ? dated.map((s) => s.s).sort()[0] : t0;
    const last = dated.length ? dated.map((s) => s.e).sort().at(-1) : addDays(t0, 30);
    const min = addDays(first < t0 ? first : t0, -7), max = addDays(last > t0 ? last : t0, 21);
    const total = daysBetween(min, max) + 1, dw = ZOOMS[ui.zoom].w, W = total * dw;
    const dx = (date) => daysBetween(min, date) * dw;
    const rowIndex = new Map(); rows.forEach((r, i) => { if (r.kind === 'task') rowIndex.set(r.t.id, i); });
    const critSet = new Set(critical);

    /* ---------- Painel esquerdo (sticky) ---------- */
    const left = h('div', { class: 'sticky left-0 z-30 shrink-0 border-r border-outline-variant/50 bg-surface-container-lowest', style: `width:${LEFT}px` },
      h('div', { class: 'sticky top-0 z-30 flex items-end border-b border-outline-variant/50 bg-surface-container-low px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-on-surface-variant', style: `height:${HEAD}px` }, 'Tarefa'),
      rows.map(leftRow));

    /* ---------- Linha do tempo ---------- */
    const area = h('div', { class: 'relative', style: `width:${W}px;height:${rows.length * ROW}px` });
    for (let i = 0; i < total; i++) { // faixas de fim de semana (só no zoom por dia/semana)
      const d = parse(addDays(min, i)).getDay();
      if (ui.zoom !== 'month' && (d === 0 || d === 6)) area.append(h('div', { class: 'absolute inset-y-0 bg-surface-container-low/70', style: `left:${i * dw}px;width:${dw}px` }));
    }
    rows.forEach((r, i) => area.append(h('div', { class: `absolute inset-x-0 border-b border-outline-variant/30 ${r.kind === 'fase' ? 'bg-surface-container-low/60' : ''}`, style: `top:${i * ROW}px;height:${ROW}px`, ondblclick: r.kind === 'task' && canWrite ? (e) => schedule(r.t, e, min, dw) : null })));
    if (t0 >= min && t0 <= max) area.append(h('div', { class: 'absolute inset-y-0 z-10 w-px bg-error', style: `left:${dx(t0) + dw / 2}px`, title: 'Hoje' }));

    const conn = svg('svg', { width: W, height: rows.length * ROW, class: 'pointer-events-none absolute left-0 top-0 z-10' });
    const defs = svg('defs');
    [['arr', 'rgb(var(--ct-on-surface-variant))'], ['arr-crit', 'rgb(var(--ct-error))']].forEach(([id, fill]) => {
      const m = svg('marker', { id, viewBox: '0 0 8 8', refX: 7, refY: 4, markerWidth: 6, markerHeight: 6, orient: 'auto' });
      m.append(svg('path', { d: 'M0,0 L8,4 L0,8 z', fill })); defs.append(m);
    });
    conn.append(defs);
    edges.forEach((e) => connector(conn, e, rows, rowIndex, spanOf, dx, dw, critSet));
    area.append(conn);
    rows.forEach((r, i) => { if (r.kind === 'task') { const el = barEl(r.t, i, dx, dw, min, critSet); if (el) area.append(el); } });

    const right = h('div', { class: 'relative shrink-0', style: `width:${W}px` }, timeHeader(min, total, dw), area);
    frame.append(h('div', { class: 'flex', style: `width:${LEFT + W}px` }, left, right));
    frame.dataset.todayX = String(dx(t0));
  }

  function timeHeader(min, total, dw) {
    const months = h('div', { class: 'relative h-1/2 border-b border-outline-variant/30' });
    const days = h('div', { class: 'relative h-1/2' });
    let i = 0;
    while (i < total) { // rótulos de mês (segmentos)
      const d = parse(addDays(min, i)); const next = Math.min(total, i + (new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate() - d.getDate() + 1));
      months.append(h('div', { class: 'absolute truncate border-l border-outline-variant/40 px-1 text-xs font-semibold', style: `left:${i * dw}px;width:${(next - i) * dw}px` }, `${MONTHS[d.getMonth()]} ${d.getFullYear()}`));
      i = next;
    }
    for (let k = 0; k < total; k++) {
      const date = addDays(min, k), dow = parse(date).getDay();
      if (ui.zoom === 'day') days.append(h('div', { class: `absolute text-center text-[10px] leading-6 ${date === t0 ? 'font-bold text-error' : dow === 0 || dow === 6 ? 'text-on-surface-variant/60' : 'text-on-surface-variant'}`, style: `left:${k * dw}px;width:${dw}px` }, +date.slice(8)));
      else if (ui.zoom === 'week' && dow === 1) days.append(h('div', { class: 'absolute truncate border-l border-outline-variant/40 pl-1 text-[10px] leading-6 text-on-surface-variant', style: `left:${k * dw}px;width:${7 * dw}px` }, date.slice(8)));
    }
    return h('div', { class: 'sticky top-0 z-20 border-b border-outline-variant/50 bg-surface-container-low', style: `height:${HEAD}px` }, months, days);
  }

  function leftRow(r) {
    if (r.kind === 'fase') {
      const open = !ui.collapsed.has(r.fase.id);
      return h('div', { class: 'flex items-center gap-1 border-b border-outline-variant/30 bg-surface-container-low/60 px-2', style: `height:${ROW}px` },
        h('button', { class: 'flex flex-1 items-center gap-1 text-left text-sm font-bold', 'aria-expanded': String(open), onclick: () => { open ? ui.collapsed.add(r.fase.id) : ui.collapsed.delete(r.fase.id); render(); } },
          icon(open ? 'expand_more' : 'chevron_right', '!text-base'), h('span', { class: 'truncate' }, r.fase.name), h('span', { class: 'ct-chip bg-surface-container-high text-on-surface-variant' }, r.count)),
        canWrite && r.fase.id > 0 && [
          h('button', { class: 'p-1 text-on-surface-variant hover:text-primary', 'aria-label': `Renomear ${r.fase.name}`, onclick: () => renameFase(r.fase) }, icon('edit', '!text-base')),
          h('button', { class: 'p-1 text-on-surface-variant hover:text-error', 'aria-label': `Excluir ${r.fase.name}`, onclick: () => deleteFase(r.fase) }, icon('delete', '!text-base'))]);
    }
    const t = r.t, sp = spanOf(t);
    return h('div', { class: 'flex cursor-pointer items-center gap-2 border-b border-outline-variant/30 px-3 hover:bg-surface-container-low', style: `height:${ROW}px`, tabindex: '0', role: 'button', onclick: () => openTaskDrawer(t.id),
      onkeydown: (e) => e.key === 'Enter' && openTaskDrawer(t.id) },
      t.item_type === 'milestone' ? icon('flag', '!text-base text-tertiary') : h('span', { class: `h-2 w-2 shrink-0 rounded-full ${t.status === 'done' ? 'bg-secondary' : t.status === 'in_progress' ? 'bg-primary' : 'bg-outline-variant'}` }),
      h('span', { class: 'mono-timer shrink-0 text-[11px] text-on-surface-variant' }, t.code),
      h('span', { class: `min-w-0 flex-1 truncate text-sm ${t.status === 'done' ? 'line-through text-on-surface-variant' : ''}` }, t.title),
      h('span', { class: 'shrink-0 text-[11px] text-on-surface-variant' }, sp ? `${sp.s.slice(8)}/${sp.s.slice(5, 7)}${sp.e !== sp.s ? `–${sp.e.slice(8)}/${sp.e.slice(5, 7)}` : ''}` : 'sem datas'),
      avatarStack(t.assignees, 2));
  }

  /** Barra (ou losango, se marco) com progresso, rótulo, arrastar e redimensionar. */
  function barEl(t, i, dxf, dw, min, critSet) {
    const sp = spanOf(t); if (!sp) return null;
    const isCrit = ui.critical && critSet.has(t.id);
    const top = i * ROW + (ROW - BAR_H) / 2;
    const left = dxf(sp.s), width = Math.max(dw, (daysBetween(sp.s, sp.e) + 1) * dw);
    const label = h('span', { class: 'pointer-events-none truncate px-1.5 text-[11px] font-medium text-on-primary' }, t.title);

    if (t.item_type === 'milestone') {
      const el = h('button', { class: `absolute z-20 h-4 w-4 rotate-45 ${isCrit ? 'bg-error' : t.status === 'done' ? 'bg-secondary' : 'bg-tertiary'}`, style: `left:${dxf(sp.e) + dw / 2 - 8}px;top:${i * ROW + ROW / 2 - 8}px`, title: `${t.code} · ${t.title} (marco)`, 'aria-label': `Marco ${t.title}`,
        draggable: null, onclick: () => openTaskDrawer(t.id) });
      if (canWrite) attachDrag(el, t, sp, dw, 'move-milestone');
      return el;
    }
    const el = h('div', { class: `absolute z-20 flex cursor-grab items-center overflow-hidden rounded-md ${t.status === 'done' ? 'bg-secondary' : isCrit ? 'bg-error' : BAR_COLOR[t.status]} ${isCrit && t.status !== 'done' ? 'ring-2 ring-error/40' : ''}`,
      style: `left:${left}px;top:${top}px;width:${width}px;height:${BAR_H}px`, title: `${t.code} · ${t.title} · ${t.progress}%`, role: 'button', tabindex: '0', 'aria-label': `${t.code} ${t.title}`,
      onkeydown: (e) => e.key === 'Enter' && openTaskDrawer(t.id) },
      t.progress > 0 && t.status !== 'done' && h('div', { class: 'absolute inset-y-0 left-0 bg-black/25', style: `width:${t.progress}%` }),
      width > 70 && label,
      canWrite && h('div', { class: 'absolute inset-y-0 left-0 w-1.5 cursor-ew-resize', dataset: { handle: 'start' } }),
      canWrite && h('div', { class: 'absolute inset-y-0 right-0 w-1.5 cursor-ew-resize', dataset: { handle: 'end' } }));
    if (canWrite) attachDrag(el, t, sp, dw, 'bar'); else el.addEventListener('click', () => openTaskDrawer(t.id));
    return el;
  }

  /** Arrastar/redimensionar com Pointer Events; clique sem movimento abre o drawer. */
  function attachDrag(el, t, sp, dw, kind) {
    el.addEventListener('pointerdown', (e) => {
      if (e.button !== 0) return;
      const mode = kind === 'move-milestone' ? 'move' : e.target.dataset.handle === 'start' ? 'start' : e.target.dataset.handle === 'end' ? 'end' : 'move';
      const x0 = e.clientX, baseLeft = parseFloat(el.style.left), baseW = parseFloat(el.style.width || 0); let moved = false;
      el.setPointerCapture(e.pointerId); el.classList.add('opacity-80');
      const onMove = (ev) => {
        const d = Math.round((ev.clientX - x0) / dw) * dw;
        if (Math.abs(ev.clientX - x0) > 3) moved = true;
        if (mode === 'move') el.style.left = `${baseLeft + d}px`;
        else if (mode === 'start') { const nl = Math.min(baseLeft + d, baseLeft + baseW - dw); el.style.left = `${nl}px`; el.style.width = `${baseW - (nl - baseLeft)}px`; }
        else el.style.width = `${Math.max(dw, baseW + d)}px`;
      };
      const onUp = async (ev) => {
        el.removeEventListener('pointermove', onMove); el.removeEventListener('pointerup', onUp); el.classList.remove('opacity-80');
        if (!moved) return openTaskDrawer(t.id);
        const delta = Math.round((ev.clientX - x0) / dw);
        if (!delta) return render();
        const body = {};
        if (mode === 'move') { if (t.start_date) body.start_date = addDays(sp.s, delta); body.due_date = addDays(sp.e, delta); if (!t.start_date && !t.due_date) return; }
        else if (mode === 'start') { const ns = addDays(sp.s, delta); if (ns > sp.e) return render(); body.start_date = ns; if (!t.due_date) body.due_date = sp.e; }
        else { const ne = addDays(sp.e, delta); if (ne < sp.s) return render(); body.due_date = ne; if (!t.start_date) body.start_date = sp.s; }
        try { const res = await api.patch(`tarefas/${t.id}`, body); reportRescheduled(res); emit('task', { type: 'updated', task: res }); }
        catch (err) { toast(err.message, 'error'); render(); }
      };
      el.addEventListener('pointermove', onMove); el.addEventListener('pointerup', onUp);
    });
  }

  /** Conector em L entre as barras (FS: fim -> início; SS: início -> início). Tracejado vermelho = conflito. */
  function connector(conn, e, rows, rowIndex, spanOf, dxf, dw, critSet) {
    const bi = rowIndex.get(e.blocker), di = rowIndex.get(e.blocked);
    if (bi == null || di == null) return;
    const bt = ui.data.items.find((x) => x.id === e.blocker), dt = ui.data.items.find((x) => x.id === e.blocked);
    const bs = spanOf(bt), ds = spanOf(dt); if (!bs || !ds) return;
    const ss = e.type === 'start_to_start';
    const x1 = ss ? dxf(bs.s) : dxf(bs.e) + dw, y1 = bi * ROW + ROW / 2, x2 = dxf(ds.s), y2 = di * ROW + ROW / 2;
    const conflict = ss ? ds.s < bs.s : ds.s <= bs.e && bt.status !== 'done';
    const crit = ui.critical && critSet.has(e.blocker) && critSet.has(e.blocked);
    const bad = conflict && dt.status !== 'done';
    let d;
    if (ss) d = `M${x1},${y1} H${Math.min(x1, x2) - 8} V${y2} H${x2}`;
    else if (x2 >= x1 + 14) d = `M${x1},${y1} H${x1 + 7} V${y2} H${x2}`;
    else { const ym = y1 + (y2 > y1 ? ROW / 2 : -ROW / 2); d = `M${x1},${y1} H${x1 + 7} V${ym} H${x2 - 8} V${y2} H${x2}`; }
    conn.append(svg('path', { d, fill: 'none', 'stroke-width': crit || bad ? 2 : 1.25, stroke: crit || bad ? 'rgb(var(--ct-error))' : 'rgb(var(--ct-on-surface-variant))', 'stroke-dasharray': bad ? '4 3' : '', 'marker-end': `url(#${crit || bad ? 'arr-crit' : 'arr'})`, opacity: crit || bad ? 1 : 0.7 }));
  }

  /** Duplo clique numa linha sem datas: agenda a tarefa (1 dia) no dia clicado. */
  async function schedule(t, e, min, dw) {
    if (spanOf(t)) return;
    const x = e.clientX - e.currentTarget.getBoundingClientRect().left;
    const day = addDays(min, Math.floor(x / dw));
    try { const res = await api.patch(`tarefas/${t.id}`, { start_date: day, due_date: day }); emit('task', { type: 'updated', task: res }); }
    catch (err) { toast(err.message, 'error'); }
  }

  function scrollToToday() { frame.scrollTo({ left: Math.max(0, +frame.dataset.todayX - 120), behavior: 'smooth' }); }

  /* ------------------------------- Fases ------------------------------- */
  const refreshTree = async () => setBoot(await api.get('bootstrap'));
  function newFase() {
    formModal({ title: 'Nova fase', submitLabel: 'Criar', fields: [{ name: 'name', label: 'Nome da fase (ex.: Planejamento)', required: true, maxlength: 150 }],
      onSubmit: async (v) => { await api.post(`pastas/${scope.pastaId}/fases`, v); await refreshTree(); await load(); } });
  }
  function renameFase(f) {
    formModal({ title: 'Renomear fase', submitLabel: 'Salvar', fields: [{ name: 'name', label: 'Nome', required: true, value: f.name, maxlength: 150 }],
      onSubmit: async (v) => { await api.patch(`fases/${f.id}`, v); await refreshTree(); await load(); } });
  }
  async function deleteFase(f) {
    if (!confirm(`Excluir a fase "${f.name}"? As tarefas continuam, apenas ficam sem fase.`)) return;
    try { await api.del(`fases/${f.id}`); await refreshTree(); await load(); } catch (e) { toast(e.message, 'error'); }
  }

  const off = on('task', load);
  load();
  return { destroy() { off(); } };
}
