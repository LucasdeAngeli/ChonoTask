import { h, icon, clear, toast } from '../core/dom.js';
import { api } from '../core/api.js';
import { state } from '../core/store.js';
import { todayStr, addDays, formatSeconds, formatMinutes } from '../core/format.js';

const brl = (n) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n);
const hours = (sec) => `${(sec / 3600).toFixed(1).replace('.', ',')}h`;
const pct = (v) => (v == null ? '—' : `${v}%`);
const PRESETS = [['7', 'Últimos 7 dias'], ['30', 'Últimos 30 dias'], ['90', 'Últimos 90 dias'], ['month', 'Este mês']];

/** CSV seguro: separador ";" + BOM; neutraliza fórmulas (=, +, -, @). */
function csvCell(v) {
  let s = v == null ? '' : String(v);
  if (/^[=+\-@\t\r]/.test(s)) s = `'${s}`;
  return /[;"\r\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
}

export function mountReports(root) {
  const ui = { preset: '30', from: addDays(todayStr(), -29), to: todayStr(), cliente: '', data: null };
  const toolbar = h('div', { class: 'mb-4 flex flex-wrap items-end gap-2 print:hidden' });
  const body = h('div', { class: 'space-y-6' });
  root.append(toolbar, body);

  function applyPreset(p) {
    const t = todayStr(); ui.preset = p;
    if (p === 'month') ui.from = `${t.slice(0, 8)}01`; else ui.from = addDays(t, -(Number(p) - 1));
    ui.to = t;
  }

  async function load() {
    try { ui.data = await api.get('reports', { from: ui.from, to: ui.to, cliente_id: ui.cliente }); render(); }
    catch (e) { toast(e.message, 'error'); }
  }

  function renderToolbar() {
    clear(toolbar);
    const from = h('input', { type: 'date', class: 'ct-input w-auto', value: ui.from, max: ui.to, 'aria-label': 'Data inicial', onchange: (e) => { ui.from = e.target.value; ui.preset = ''; load(); } });
    const to = h('input', { type: 'date', class: 'ct-input w-auto', value: ui.to, max: todayStr(), 'aria-label': 'Data final', onchange: (e) => { ui.to = e.target.value; ui.preset = ''; load(); } });
    toolbar.append(
      h('div', { class: 'flex flex-wrap gap-1' }, PRESETS.map(([k, l]) => h('button', { class: `ct-chip border ${ui.preset === k ? 'border-primary bg-primary/10 text-primary' : 'border-outline-variant text-on-surface-variant'}`, 'aria-pressed': String(ui.preset === k), onclick: () => { applyPreset(k); load(); } }, l))),
      from, to,
      h('select', { class: 'ct-input w-auto', 'aria-label': 'Cliente', onchange: (e) => { ui.cliente = e.target.value; load(); } }, h('option', { value: '' }, 'Todos os clientes'), state.boot.tree.map((c) => h('option', { value: c.id, selected: String(c.id) === String(ui.cliente) }, c.name))),
      h('div', { class: 'ml-auto flex gap-2' },
        h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: exportCsv }, icon('download', '!text-base'), 'CSV'),
        h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: () => window.print() }, icon('print', '!text-base'), 'PDF')));
  }

  const kpi = (title, value, sub, tone = '') => h('div', { class: 'min-w-0 rounded-2xl bg-surface-container-lowest p-4 shadow-sm' },
    h('div', { class: 'text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, title), h('div', { class: `mt-1 truncate font-headline text-xl font-extrabold mono-timer ${tone}` }, value), h('div', { class: 'text-xs text-on-surface-variant' }, sub));

  function render() {
    renderToolbar(); clear(body);
    const d = ui.data, s = d.summary;
    const onTimeTone = s.on_time_pct == null ? '' : s.on_time_pct >= 80 ? 'text-secondary' : s.on_time_pct >= 50 ? 'text-orange-600 dark:text-orange-300' : 'text-error';
    body.append(
      h('p', { class: 'hidden text-sm print:block' }, `Período: ${d.period.from.split('-').reverse().join('/')} a ${d.period.to.split('-').reverse().join('/')}`),
      h('div', { class: `grid gap-4 sm:grid-cols-2 ${s.amount != null ? 'xl:grid-cols-6' : 'xl:grid-cols-5'}` },
        kpi('Concluídas', s.completed, `em ${d.period.days} dia${d.period.days > 1 ? 's' : ''}`),
        kpi('Horas registradas', hours(s.seconds), s.billable_pct == null ? '—' : `${s.billable_pct}% faturáveis`),
        kpi('Entregas no prazo', pct(s.on_time_pct), `${s.on_time} no prazo · ${s.late} atrasada${s.late === 1 ? '' : 's'}`, onTimeTone),
        kpi('Ciclo médio', s.avg_cycle_days == null ? '—' : `${String(s.avg_cycle_days).replace('.', ',')} d`, 'da criação à conclusão'),
        kpi('Atrasadas abertas', s.overdue_open, 'agora', s.overdue_open ? 'text-error' : ''),
        s.amount != null && kpi('Valor faturável', brl(s.amount), s.effective_rate == null ? '—' : `${brl(s.effective_rate)} por hora`)),
      h('div', { class: 'grid gap-6 lg:grid-cols-2' }, barChart('Tarefas concluídas por dia', d.series, (x) => x.completed, (x) => `${x.completed}`, 'bg-primary'), hoursChart(d.series)),
      clientTable(d), userTable(d), budgetTable(d));
  }

  /** Barras simples por dia, com rótulos de eixo espaçados. */
  function barChart(title, series, val, label, cls) {
    const max = Math.max(1, ...series.map(val));
    const step = Math.max(1, Math.ceil(series.length / 8));
    return h('section', { class: 'rounded-2xl bg-surface-container-lowest p-4 shadow-sm', 'aria-label': title },
      h('h2', { class: 'mb-3 font-headline text-sm font-bold' }, title),
      h('div', { class: 'flex h-36 items-end gap-px border-b border-outline-variant/50' }, series.map((x) => h('div', { class: 'flex h-full min-w-[2px] flex-1 flex-col justify-end', title: `${x.date.split('-').reverse().join('/')}: ${label(x)}` }, h('div', { class: `${cls} rounded-t-sm`, style: `height:${(val(x) / max) * 100}%` })))),
      h('div', { class: 'mt-1 flex justify-between text-[10px] text-on-surface-variant' }, series.filter((_, i) => i % step === 0).map((x) => h('span', {}, x.date.slice(8) + '/' + x.date.slice(5, 7)))));
  }

  function hoursChart(series) {
    const max = Math.max(1, ...series.map((x) => x.seconds)); const step = Math.max(1, Math.ceil(series.length / 8));
    return h('section', { class: 'rounded-2xl bg-surface-container-lowest p-4 shadow-sm', 'aria-label': 'Horas por dia' },
      h('h2', { class: 'mb-3 font-headline text-sm font-bold' }, 'Horas por dia'),
      h('div', { class: 'flex h-36 items-end gap-px border-b border-outline-variant/50' }, series.map((x) => h('div', { class: 'flex h-full min-w-[2px] flex-1 flex-col justify-end', title: `${x.date.split('-').reverse().join('/')}: ${hours(x.seconds)}` },
        h('div', { class: 'overflow-hidden rounded-t-sm', style: `height:${(x.seconds / max) * 100}%` }, h('div', { class: 'bg-outline-variant', style: `height:${x.seconds ? ((x.seconds - x.billable_seconds) / x.seconds) * 100 : 0}%` }), h('div', { class: 'bg-secondary', style: `height:${x.seconds ? (x.billable_seconds / x.seconds) * 100 : 0}%` }))))),
      h('div', { class: 'mt-1 flex justify-between text-[10px] text-on-surface-variant' }, series.filter((_, i) => i % step === 0).map((x) => h('span', {}, x.date.slice(8) + '/' + x.date.slice(5, 7)))),
      h('div', { class: 'mt-2 flex gap-4 text-xs text-on-surface-variant' }, h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2.5 w-2.5 rounded-sm bg-secondary' }), 'Faturável'), h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2.5 w-2.5 rounded-sm bg-outline-variant' }), 'Não faturável')));
  }

  const table = (title, head, rows, empty) => h('section', { class: 'overflow-x-auto rounded-2xl bg-surface-container-lowest shadow-sm' },
    h('h2', { class: 'px-4 pt-4 font-headline text-sm font-bold' }, title),
    h('table', { class: 'mt-2 w-full min-w-[640px] border-collapse text-sm' },
      h('thead', {}, h('tr', { class: 'text-xs uppercase tracking-wide text-on-surface-variant' }, head.map(([l, right], i) => h('th', { class: `px-4 py-2 ${right ? 'text-right' : 'text-left'}` }, l)))),
      h('tbody', {}, rows.length ? rows : h('tr', {}, h('td', { colspan: head.length, class: 'px-4 py-6 text-center text-on-surface-variant' }, empty)))));
  const td = (v, right = true, cls = '') => h('td', { class: `border-t border-outline-variant/40 px-4 py-2 ${right ? 'mono-timer text-right' : ''} ${cls}` }, v);

  function clientTable(d) {
    const money = d.summary.amount != null;
    return table('Por cliente: produtividade, pontualidade e rentabilidade',
      [['Cliente'], ['Concluídas', true], ['No prazo', true], ['Horas', true], ['% faturável', true], ...(money ? [['Valor', true], ['R$/hora', true]] : [])],
      d.by_cliente.map((c) => h('tr', { class: 'hover:bg-surface-container-low' },
        td(h('span', { class: 'flex items-center gap-2' }, h('i', { class: 'h-2.5 w-2.5 rounded-full', style: `background:${c.color}` }), c.name), false),
        td(c.completed), td(pct(c.on_time_pct), true, c.on_time_pct != null && c.on_time_pct < 50 ? 'text-error' : ''), td(hours(c.seconds)), td(pct(c.billable_pct)), ...(money ? [td(brl(c.amount), true, 'font-semibold'), td(c.effective_rate == null ? '—' : brl(c.effective_rate))] : []))),
      'Sem dados no período.');
  }

  function userTable(d) {
    const money = d.summary.amount != null;
    return table('Por colaborador', [['Colaborador'], ['Concluídas', true], ['Horas', true], ['% faturável', true], ...(money ? [['Valor', true]] : [])],
      d.by_user.map((u) => h('tr', { class: 'hover:bg-surface-container-low' }, td(u.name, false), td(u.completed), td(hours(u.seconds)), td(pct(u.billable_pct)), ...(money ? [td(brl(u.amount), true, 'font-semibold')] : []))), 'Sem dados no período.');
  }

  function budgetTable(d) {
    return table('Orçamento de horas por pasta (acumulado)', [['Pasta'], ['Cliente'], ['Orçado', true], ['Consumido', true], ['Uso', true]],
      d.budgets.map((b) => h('tr', { class: 'hover:bg-surface-container-low' }, td(b.name, false), td(b.cliente, false, 'text-on-surface-variant'), td(formatMinutes(b.budget_minutes)), td(formatSeconds(b.logged_seconds)),
        h('td', { class: 'border-t border-outline-variant/40 px-4 py-2' }, h('div', { class: 'flex items-center justify-end gap-2' },
          h('div', { class: 'h-2 w-28 overflow-hidden rounded-full bg-surface-container-high' }, h('div', { class: `h-full ${b.pct > 100 ? 'bg-error' : b.pct >= 80 ? 'bg-orange-500' : 'bg-secondary'}`, style: `width:${Math.min(100, b.pct)}%` })),
          h('span', { class: `mono-timer w-12 text-right text-xs font-semibold ${b.pct > 100 ? 'text-error' : ''}` }, `${b.pct}%`))))),
      'Nenhuma pasta com orçamento de horas definido (Configurações → Clientes e Pastas).');
  }

  function exportCsv() {
    const d = ui.data, money = d.summary.amount != null;
    const rows = [['Relatório ChronoTask', `${d.period.from} a ${d.period.to}`], [],
      ['Resumo'], ['Concluídas', d.summary.completed], ['Horas', (d.summary.seconds / 3600).toFixed(2).replace('.', ',')], ['% faturável', d.summary.billable_pct ?? ''], ['% no prazo', d.summary.on_time_pct ?? ''], ['Ciclo médio (dias)', d.summary.avg_cycle_days ?? ''], ['Atrasadas abertas', d.summary.overdue_open], ...(money ? [['Valor faturável', d.summary.amount.toFixed(2).replace('.', ',')]] : []), [],
      ['Por cliente'], ['Cliente', 'Concluídas', 'No prazo %', 'Horas', 'Faturável %', ...(money ? ['Valor', 'R$/hora'] : [])],
      ...d.by_cliente.map((c) => [c.name, c.completed, c.on_time_pct ?? '', (c.seconds / 3600).toFixed(2).replace('.', ','), c.billable_pct ?? '', ...(money ? [c.amount.toFixed(2).replace('.', ','), c.effective_rate == null ? '' : c.effective_rate.toFixed(2).replace('.', ',')] : [])]), [],
      ['Por colaborador'], ['Colaborador', 'Concluídas', 'Horas', 'Faturável %', ...(money ? ['Valor'] : [])],
      ...d.by_user.map((u) => [u.name, u.completed, (u.seconds / 3600).toFixed(2).replace('.', ','), u.billable_pct ?? '', ...(money ? [u.amount.toFixed(2).replace('.', ',')] : [])]), [],
      ['Orçamento de horas'], ['Pasta', 'Cliente', 'Orçado (h)', 'Consumido (h)', 'Uso %'],
      ...d.budgets.map((b) => [b.name, b.cliente, (b.budget_minutes / 60).toFixed(1).replace('.', ','), (b.logged_seconds / 3600).toFixed(2).replace('.', ','), b.pct])];
    const csv = `﻿${rows.map((r) => r.map(csvCell).join(';')).join('\r\n')}\r\n`;
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const a = h('a', { href: url, download: `chronotask-relatorio-${d.period.from}_${d.period.to}.csv` }); document.body.append(a); a.click(); a.remove(); URL.revokeObjectURL(url);
  }

  load();
  return { destroy() {} };
}
