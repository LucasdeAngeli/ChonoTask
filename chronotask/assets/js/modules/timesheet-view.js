import { h, icon, clear, toast, formModal } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, on, emit } from '../core/store.js';
import { formatDate } from '../core/format.js';
import { openTaskDrawer } from './task-drawer.js';

const WEEKDAYS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
const pad = (n) => String(n).padStart(2, '0');
const parseDay = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
const fmtDay = formatDate;
const hm = (sec) => (sec ? `${Math.floor(sec / 3600)}:${pad(Math.floor(sec % 3600 / 60))}` : '');
const hours = (sec) => `${(sec / 3600).toFixed(1).replace('.', ',')}h`;
const isoDate = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const shiftWeek = (start, n) => { const d = parseDay(start); d.setDate(d.getDate() + 7 * n); return isoDate(d); };

/** "1:30" | "1,5" | "2h30" | "45m" | "2" (= horas) => minutos; null se inválido. */
export function parseDuration(input) {
  const v = input.trim().toLowerCase().replace(',', '.');
  if (v === '' || v === '-' || v === '0') return 0;
  let m;
  if ((m = v.match(/^(\d{1,2}):([0-5]?\d)$/))) return +m[1] * 60 + +m[2];
  if ((m = v.match(/^(\d{1,2})\s*h\s*(?:([0-5]?\d)\s*(?:m|min)?)?$/))) return +m[1] * 60 + (+m[2] || 0);
  if ((m = v.match(/^(\d{1,4})\s*(?:m|min)$/))) return +m[1];
  if ((m = v.match(/^\d{1,2}(?:\.\d{1,2})?$/))) return Math.round(parseFloat(v) * 60);
  return null;
}

/** scope: { pastaId? } */
export function mountTimesheet(root, scope = {}) {
  const ui = { start: '', cliente_id: '', user: 'me', billable: 'all', data: null, loading: true };
  const caps = state.config.user.caps;

  const toolbar = h('div', { class: 'mb-4 flex flex-wrap items-center gap-2 print:hidden' });
  const body = h('div', { class: 'space-y-6' });
  root.append(toolbar, body);

  const params = () => ({ start: ui.start, cliente_id: scope.pastaId ? '' : ui.cliente_id, pasta_id: scope.pastaId, user: ui.user, billable: ui.billable === 'all' ? '' : ui.billable });

  async function load() {
    try { ui.data = await api.get('time/timesheet', params()); ui.start = ui.data.week.start; ui.loading = false; render(); }
    catch (e) { toast(e.message, 'error'); }
  }

  function select(label, value, options, onChange) {
    return h('select', { class: 'ct-input w-auto', 'aria-label': label, onchange: (e) => onChange(e.target.value) },
      options.map(([v, l]) => h('option', { value: v, selected: String(v) === String(value) }, l)));
  }

  function renderToolbar() {
    clear(toolbar);
    const w = ui.data?.week;
    toolbar.append(
      h('div', { class: 'flex items-center gap-1' },
        h('button', { class: 'ct-btn-ghost', 'aria-label': 'Semana anterior', onclick: () => { ui.start = shiftWeek(ui.start || w.start, -1); load(); } }, icon('chevron_left')),
        h('span', { class: 'min-w-[11rem] text-center font-headline text-sm font-bold' }, w ? `${fmtDay(w.start)} – ${fmtDay(w.end)} • W${pad(w.number)}` : '…'),
        h('button', { class: 'ct-btn-ghost', 'aria-label': 'Próxima semana', onclick: () => { ui.start = shiftWeek(ui.start || w.start, 1); load(); } }, icon('chevron_right')),
        h('button', { class: 'ct-btn-ghost', onclick: () => { ui.start = ''; load(); } }, 'Hoje')),
      !scope.pastaId && select('Cliente', ui.cliente_id, [['', 'Todos os clientes'], ...state.boot.tree.map((c) => [c.id, c.name])], (v) => { ui.cliente_id = v; load(); }),
      caps.viewAll && select('Colaborador', ui.user, [['me', 'Eu'], ['all', 'Todos'], ...state.boot.team.filter((u) => u.id !== state.config.user.id).map((u) => [u.id, u.name])], (v) => { ui.user = v; load(); }),
      select('Tipo', ui.billable, [['all', 'Faturável e não'], ['1', 'Faturável'], ['0', 'Não faturável']], (v) => { ui.billable = v; load(); }),
      h('div', { class: 'ml-auto flex flex-wrap gap-2' },
        caps.export && h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: exportCsv }, icon('download', '!text-base'), 'CSV'),
        h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: () => window.print() }, icon('print', '!text-base'), 'PDF'),
        h('button', { class: 'ct-btn-primary', onclick: manualEntry }, icon('add', '!text-base'), 'Adicionar horas')));
  }

  function kpi(title, value, sub, bar) {
    return h('div', { class: 'rounded-2xl bg-surface-container-lowest p-4 shadow-sm' },
      h('div', { class: 'text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, title),
      h('div', { class: 'mt-1 font-headline text-2xl font-extrabold mono-timer' }, value),
      h('div', { class: 'text-xs text-on-surface-variant' }, sub),
      bar != null && h('div', { class: 'mt-2 h-1.5 overflow-hidden rounded-full bg-surface-container-high' }, h('div', { class: `h-full ${bar >= 100 ? 'bg-secondary' : 'bg-primary'}`, style: `width:${Math.min(100, bar)}%` })));
  }

  function render() {
    renderToolbar(); clear(body);
    const d = ui.data; if (!d) return;
    const { totals, goals } = d;
    const weekGoal = goals.weekly_minutes * 60, non = totals.total - totals.billable;
    const daysWith = Object.values(totals.days).filter((x) => x.s > 0).length;
    body.append(
      h('div', { class: `grid gap-4 sm:grid-cols-2 ${d.amount != null ? 'xl:grid-cols-5' : 'xl:grid-cols-4'}` },
        kpi('Total da semana', hours(totals.total), `meta ${hours(weekGoal)}`, weekGoal ? Math.round(100 * totals.total / weekGoal) : 0),
        kpi('Horas faturáveis', hours(totals.billable), totals.total ? `${Math.round(100 * totals.billable / totals.total)}% do total` : '—', totals.total ? Math.round(100 * totals.billable / totals.total) : 0),
        kpi('Não faturáveis', hours(non), totals.total ? `${Math.round(100 * non / totals.total)}% do total` : '—'),
        d.amount != null && kpi('Valor faturável', new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(d.amount), 'horas faturáveis × taxa'),
        kpi('Média por dia com registro', daysWith ? hours(totals.total / daysWith) : '0,0h', `${daysWith} dia${daysWith === 1 ? '' : 's'} com horas`)),
      chart(d), grid(d));
  }

  /** Barras por dia (faturável + não faturável) com linha pontilhada da meta diária. */
  function chart(d) {
    const goal = d.goals.daily_minutes * 60;
    const max = Math.max(goal, ...Object.values(d.totals.days).map((x) => x.s), 1);
    return h('section', { class: 'rounded-2xl bg-surface-container-lowest p-4 shadow-sm', 'aria-label': 'Horas por dia versus meta diária' },
      h('h2', { class: 'mb-3 font-headline text-sm font-bold' }, `Horas por dia · meta ${hours(goal)}`),
      h('div', { class: 'relative flex h-40 items-end gap-3 border-b border-outline-variant/50' },
        h('div', { class: 'absolute inset-x-0 border-t border-dashed border-primary/60', style: `bottom:${(goal / max) * 100}%`, title: 'Meta diária' }),
        d.week.days.map((day, i) => {
          const t = d.totals.days[day];
          return h('div', { class: 'relative flex h-full flex-1 flex-col items-center justify-end', title: `${WEEKDAYS[i]} ${fmtDay(day)}: ${hours(t.s)}` },
            h('div', { class: 'flex w-full max-w-[3rem] flex-col justify-end overflow-hidden rounded-t-md', style: `height:${(t.s / max) * 100}%` },
              h('div', { class: 'bg-outline-variant', style: `height:${t.s ? ((t.s - t.b) / t.s) * 100 : 0}%` }),
              h('div', { class: 'bg-secondary', style: `height:${t.s ? (t.b / t.s) * 100 : 0}%` })));
        })),
      h('div', { class: 'mt-1 flex gap-3' }, d.week.days.map((day, i) => h('div', { class: `flex-1 text-center text-xs ${day === d.week.today ? 'font-bold text-primary' : 'text-on-surface-variant'}` }, `${WEEKDAYS[i]} ${day.slice(8)}`))),
      h('div', { class: 'mt-2 flex gap-4 text-xs text-on-surface-variant' },
        h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2.5 w-2.5 rounded-sm bg-secondary' }), 'Faturável'),
        h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2.5 w-2.5 rounded-sm bg-outline-variant' }), 'Não faturável')));
  }

  function grid(d) {
    const head = h('tr', { class: 'text-xs uppercase tracking-wide text-on-surface-variant' },
      h('th', { class: 'px-4 py-2 text-left' }, 'Tarefa'),
      d.week.days.map((day, i) => h('th', { class: `w-20 px-1 py-2 text-center ${day === d.week.today ? 'text-primary' : ''}` }, h('div', {}, WEEKDAYS[i]), h('div', { class: 'font-normal normal-case' }, day.slice(8)))),
      h('th', { class: 'w-20 px-3 py-2 text-right' }, 'Total'));
    const rows = d.rows.map((r) => h('tr', { class: 'border-t border-outline-variant/40 hover:bg-surface-container-low' },
      h('td', { class: 'px-4 py-2' },
        h('button', { class: 'flex max-w-xs items-center gap-2 text-left', onclick: () => openTaskDrawer(r.task_id) },
          h('span', { class: 'h-2.5 w-2.5 shrink-0 rounded-full', style: `background:${r.color}` }),
          h('span', { class: 'min-w-0' }, h('span', { class: 'block truncate text-sm font-medium' }, r.title), h('span', { class: 'block truncate text-xs text-on-surface-variant' }, `${r.code} · ${r.cliente_name} / ${r.pasta_name}`)))),
      d.week.days.map((day) => h('td', { class: 'px-1 py-1 text-center' }, cell(r, day, d))),
      h('td', { class: 'mono-timer px-3 py-2 text-right text-sm font-semibold' }, hm(r.total))));
    return h('section', { class: 'overflow-x-auto rounded-2xl bg-surface-container-lowest shadow-sm' },
      h('table', { class: 'w-full min-w-[760px] border-collapse' }, h('thead', {}, head),
        h('tbody', {}, rows.length ? rows : h('tr', {}, h('td', { colspan: 9, class: 'p-8 text-center text-sm text-on-surface-variant' }, 'Nenhuma hora registrada nesta semana.'))),
        h('tfoot', {}, h('tr', { class: 'border-t-2 border-outline-variant font-semibold' },
          h('td', { class: 'px-4 py-2 text-sm' }, 'Total'),
          d.week.days.map((day) => h('td', { class: 'mono-timer px-1 py-2 text-center text-sm' }, hm(d.totals.days[day].s) || '—')),
          h('td', { class: 'mono-timer px-3 py-2 text-right text-sm' }, hm(d.totals.total) || '—')))));
  }

  /** Célula editável (só na própria grade e até hoje). */
  function cell(r, day, d) {
    const sec = r.days[day].s;
    if (!d.editable || day > d.week.today) return h('span', { class: 'mono-timer text-sm text-on-surface-variant' }, hm(sec) || '·');
    const input = h('input', { class: `mono-timer w-16 rounded-md border border-transparent bg-transparent px-1 py-1 text-center text-sm hover:border-outline-variant focus:border-primary focus:bg-surface-container-lowest focus:outline-none ${sec ? 'font-medium' : 'text-on-surface-variant'}`,
      value: hm(sec), placeholder: '·', 'aria-label': `${r.code} em ${fmtDay(day)} (ex.: 1:30, 1,5 ou 45m)`, title: 'Aceita 1:30 · 1,5 · 2h30 · 45m' });
    const original = hm(sec);
    const commit = async () => {
      if (input.value === original) return;
      const min = parseDuration(input.value);
      if (min == null || min > 1440) { toast('Duração inválida. Use 1:30, 1,5, 2h30 ou 45m.', 'error'); input.value = original; return; }
      input.disabled = true;
      try { await api.post('time/cell', { task_id: r.task_id, date: day, minutes: min, billable: ui.billable !== '0' }); emit('task', { type: 'time' }); }
      catch (e) { toast(e.message, 'error'); input.value = original; input.disabled = false; }
    };
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') input.blur(); if (e.key === 'Escape') { input.value = original; input.blur(); } });
    input.addEventListener('blur', commit);
    return input;
  }

  async function manualEntry() {
    let items = [];
    try { items = (await api.get('tarefas', { pasta_id: scope.pastaId })).items.filter((t) => !t.is_archived); } catch (e) { return toast(e.message, 'error'); }
    if (!items.length) return toast('Não há tarefas para apontar horas.', 'error');
    formModal({
      title: 'Adicionar horas manualmente', submitLabel: 'Registrar',
      fields: [
        { name: 'task_id', label: 'Tarefa', type: 'select', options: items.map((t) => ({ value: t.id, label: `${t.code} · ${t.title} (${t.pasta_name})` })) },
        { name: 'date', label: 'Data', type: 'date', required: true, value: ui.data?.week.today || isoDate(new Date()) },
        { name: 'duration', label: 'Duração (1:30, 1,5, 2h30 ou 45m)', required: true, value: '1:00' },
        { name: 'description', label: 'Descrição (opcional)', maxlength: 255 },
        { name: 'billable', label: 'Tipo', type: 'select', value: '1', options: [{ value: '1', label: 'Faturável' }, { value: '0', label: 'Não faturável' }] },
      ],
      onSubmit: async (v) => {
        const min = parseDuration(v.duration);
        if (!min || min > 1440) throw new Error('Duração inválida.');
        await api.post('time/manual', { task_id: Number(v.task_id), date: v.date, minutes: min, description: v.description, billable: v.billable === '1' });
        emit('task', { type: 'time' });
      },
    });
  }

  async function exportCsv() {
    try {
      const { filename, csv } = await api.get('time/export', params());
      const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
      const a = h('a', { href: url, download: filename }); document.body.append(a); a.click(); a.remove(); URL.revokeObjectURL(url);
    } catch (e) { toast(e.message, 'error'); }
  }

  const offs = [on('task', load), on('timer', () => load())];
  load();
  return { destroy() { offs.forEach((o) => o()); } };
}
