import { h, icon, clear, toast } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, on } from '../core/store.js';
import { PRIORITY, STATUS, STATUS_ORDER, formatSeconds, formatMinutes, todayStr, addDays } from '../core/format.js';
import { mountListView } from './list-view.js';
import { mountKanbanView } from './kanban-view.js';
import { openTaskDrawer } from './task-drawer.js';
import { timer, elapsedSeconds } from './timer.js';
import { openPomodoro } from './pomodoro.js';

const FILTERS = [['all', 'Todas', () => true], ['urgent', 'Urgentes', (t) => t.priority === 'urgent'], ['doing', 'Em andamento', (t) => t.status === 'in_progress'], ['review', 'Em revisão', (t) => t.status === 'review']];
const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const PRIO_BAR = { urgent: 'bg-error', high: 'bg-orange-500', medium: 'bg-yellow-400', low: 'bg-sky-500', none: 'bg-outline-variant' };
const STATUS_STROKE = { done: 'stroke-secondary', in_progress: 'stroke-primary', review: 'stroke-tertiary', todo: 'stroke-outline-variant' };
const STATUS_DOT = { done: 'bg-secondary', in_progress: 'bg-primary', review: 'bg-tertiary', todo: 'bg-outline-variant' };

const greeting = () => { const hr = new Date().getHours(); return hr < 12 ? 'Bom dia' : hr < 18 ? 'Boa tarde' : 'Boa noite'; };
const card = (cls, ...c) => h('section', { class: `rounded-2xl p-4 shadow-sm ${cls || 'bg-surface-container-lowest'}` }, ...c);
const bar = (pct, tone = 'bg-primary') => h('div', { class: 'mt-2 h-1.5 overflow-hidden rounded-full bg-surface-container-high' }, h('div', { class: `h-full ${tone}`, style: `width:${Math.min(100, Math.max(0, pct))}%` }));

export function mountDashboard(root) {
  const ui = { data: null, month: '', mode: 'lista', filter: 'all' };
  const kpis = h('div', { class: 'grid gap-4 sm:grid-cols-2 xl:grid-cols-4' });
  const stream = h('div');
  const side = h('div', { class: 'space-y-4' });
  const chips = h('div', { class: 'flex flex-wrap gap-2' });
  const toggle = h('div', { class: 'flex rounded-lg bg-surface-container-high p-0.5 text-sm', role: 'group', 'aria-label': 'Modo de exibição' });
  const now = new Date();
  const first = state.config.user.name.split(' ')[0];

  root.append(
    h('div', { class: 'mb-6 flex flex-wrap items-end justify-between gap-3' },
      h('div', {}, h('p', { class: 'text-sm text-on-surface-variant', id: 'ct-date' }, ''), h('h1', { class: 'font-headline text-2xl font-extrabold' }, `${greeting()}, ${first}!`)),
      h('div', { class: 'flex flex-wrap items-center gap-2' }, toggle, h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: openPomodoro }, icon('timer', '!text-base'), 'Foco Pomodoro'))),
    kpis,
    h('div', { class: 'mt-6 grid gap-6 xl:grid-cols-12' },
      h('div', { class: 'space-y-3 xl:col-span-8' }, chips, stream), h('div', { class: 'xl:col-span-4' }, side)));

  let view = null;
  function drawControls() {
    clear(chips); clear(toggle);
    FILTERS.forEach(([k, l]) => chips.append(h('button', { class: `ct-chip border ${ui.filter === k ? 'border-primary bg-primary/10 text-primary' : 'border-outline-variant text-on-surface-variant'}`, 'aria-pressed': String(ui.filter === k), onclick: () => { ui.filter = k; drawControls(); mountStream(); } }, l)));
    [['lista', 'Lista'], ['kanban', 'Quadro']].forEach(([k, l]) => toggle.append(h('button', { class: `rounded-md px-3 py-1 font-medium ${ui.mode === k ? 'bg-surface-container-lowest shadow-sm' : 'text-on-surface-variant'}`, 'aria-pressed': String(ui.mode === k), onclick: () => { ui.mode = k; drawControls(); mountStream(); } }, l)));
  }
  function mountStream() {
    view?.destroy?.(); clear(stream);
    const filter = FILTERS.find((f) => f[0] === ui.filter)[2];
    view = ui.mode === 'kanban' ? mountKanbanView(stream, { assignee: 'me', compact: true }) : mountListView(stream, { assignee: 'me', groupBy: 'due', hideDone: true, quickToday: true, filter });
  }

  async function load() {
    try { ui.data = await api.get('dashboard', { month: ui.month }); ui.month = ui.data.calendar.month; render(); }
    catch (e) { toast(e.message, 'error'); }
  }

  function render() {
    const d = ui.data; const k = d.kpis;
    const [y, m, dd] = d.today.split('-').map(Number);
    const long = new Date(y, m - 1, dd).toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
    root.querySelector('#ct-date').textContent = `${long.charAt(0).toUpperCase()}${long.slice(1)} · Semana ${d.week_number}`;

    // KPIs
    const logged = k.logged_seconds + (timer.active ? elapsedSeconds() : 0);
    const goalSec = k.goal_minutes * 60, pct = goalSec ? Math.round(100 * logged / goalSec) : 0;
    const hr = now.getHours() + now.getMinutes() / 60, expected = Math.min(1, Math.max(0, (hr - 9) / 9));
    const pace = pct >= 100 ? ['Meta batida', 'text-secondary'] : pct / 100 >= expected ? ['No ritmo', 'text-secondary'] : ['Abaixo do ritmo', 'text-orange-600 dark:text-orange-300'];
    const diff = k.done_today - k.done_yesterday;
    clear(kpis);
    kpis.append(
      card('', h('div', { class: 'text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, 'Concluídas hoje'),
        h('div', { class: 'mt-1 font-headline text-2xl font-extrabold' }, `${k.done_today}`, h('span', { class: 'text-base font-semibold text-on-surface-variant' }, ` / ${k.task_goal}`)),
        bar(100 * k.done_today / k.task_goal, 'bg-secondary'), h('div', { class: 'mt-1 text-xs text-on-surface-variant' }, `${diff >= 0 ? '+' : ''}${diff} vs. ontem`)),
      card('', h('div', { class: 'text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, 'Horas registradas'),
        h('div', { class: 'mt-1 font-headline text-2xl font-extrabold mono-timer' }, formatSeconds(logged), h('span', { class: 'text-base font-semibold text-on-surface-variant' }, ` / ${formatMinutes(k.goal_minutes)}`)),
        bar(pct), h('div', { class: `mt-1 text-xs font-medium ${pace[1]}` }, pace[0])),
      card(k.overdue.count ? 'bg-error-container text-error' : 'bg-surface-container-lowest', h('div', { class: 'text-xs font-semibold uppercase tracking-wide opacity-80' }, 'Tarefas atrasadas'),
        h('div', { class: 'mt-1 font-headline text-2xl font-extrabold' }, k.overdue.count),
        h('div', { class: 'mt-1 text-xs opacity-90' }, k.overdue.count ? `${k.overdue.urgent} urgente${k.overdue.urgent === 1 ? '' : 's'} · ${k.overdue.clients.join(', ')}` : 'Tudo em dia 🎉')),
      card('', h('div', { class: 'text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, 'Prazos próximos (48h)'),
        h('div', { class: 'mt-1 font-headline text-2xl font-extrabold' }, k.due_soon), h('div', { class: 'mt-1 text-xs text-on-surface-variant' }, 'entregas hoje e nos próximos 2 dias')));

    clear(side);
    side.append(miniCalendar(d), agenda(d), distribution(d), projects(d));
  }

  function miniCalendar(d) {
    const [y, m] = d.calendar.month.split('-').map(Number);
    const firstDow = (new Date(y, m - 1, 1).getDay() + 6) % 7; // semana começa na segunda
    const days = new Date(y, m, 0).getDate(), today = d.today, weekEnd = addDays(today, 7);
    const cells = [...Array(firstDow).fill(null), ...Array.from({ length: days }, (_, i) => i + 1)];
    const shift = (n) => { const dt = new Date(y, m - 1 + n, 1); ui.month = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}`; load(); };
    return card('', h('div', { class: 'mb-2 flex items-center justify-between' },
      h('button', { class: 'ct-btn-ghost !p-1', 'aria-label': 'Mês anterior', onclick: () => shift(-1) }, icon('chevron_left')),
      h('h2', { class: 'font-headline text-sm font-bold capitalize' }, `${MONTHS[m - 1]} ${y}`),
      h('button', { class: 'ct-btn-ghost !p-1', 'aria-label': 'Próximo mês', onclick: () => shift(1) }, icon('chevron_right'))),
      h('div', { class: 'grid grid-cols-7 gap-1 text-center text-[11px]' },
        ['S', 'T', 'Q', 'Q', 'S', 'S', 'D'].map((x) => h('div', { class: 'font-semibold text-on-surface-variant' }, x)),
        cells.map((n) => {
          if (!n) return h('div');
          const date = `${d.calendar.month}-${String(n).padStart(2, '0')}`, count = d.calendar.days[date] || 0;
          const tone = count && date < today ? 'bg-error-container text-error font-semibold' : date === today ? 'bg-primary text-on-primary font-bold' : count && date <= weekEnd ? 'bg-primary/15 text-primary font-semibold' : '';
          return h('div', { class: `relative rounded-md py-1 ${tone}`, title: count ? `${count} tarefa${count > 1 ? 's' : ''} com prazo` : null }, n);
        })),
      h('div', { class: 'mt-2 flex gap-3 text-[11px] text-on-surface-variant' },
        h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2 w-2 rounded-sm bg-error' }), 'Atraso'), h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2 w-2 rounded-sm bg-primary' }), 'Hoje'), h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: 'h-2 w-2 rounded-sm bg-primary/40' }), 'Esta semana')));
  }

  /** Agenda & Timebox 09:00–18:00 com linha "Agora". */
  function agenda(d) {
    const H0 = 9, H1 = 18, PX = 44, toMin = (s) => { const [a, b] = s.split(':').map(Number); return a * 60 + b; };
    const clamp = (v) => Math.min(H1 * 60, Math.max(H0 * 60, v));
    const grid = h('div', { class: 'relative', style: `height:${(H1 - H0) * PX}px` },
      Array.from({ length: H1 - H0 }, (_, i) => h('div', { class: 'absolute inset-x-0 flex items-start border-t border-outline-variant/40 text-[11px] text-on-surface-variant', style: `top:${i * PX}px;height:${PX}px` }, h('span', { class: 'w-10' }, `${String(H0 + i).padStart(2, '0')}:00`))),
      d.agenda.map((b) => {
        const s = clamp(toMin(b.start)), e = clamp(b.end ? toMin(b.end) : toMin(b.start) + 30);
        return h('button', { class: 'absolute left-11 right-1 overflow-hidden rounded-lg border-l-4 bg-primary/10 px-2 py-1 text-left text-xs hover:bg-primary/20', style: `top:${(s - H0 * 60) / 60 * PX}px;height:${Math.max(24, (e - s) / 60 * PX - 2)}px;border-color:${b.color}`, onclick: () => openTaskDrawer(b.id), title: `${b.start}–${b.end}` },
          h('div', { class: 'truncate font-medium' }, b.title), h('div', { class: 'text-[10px] text-on-surface-variant' }, `${b.start}–${b.end || ''}`));
      }));
    const mins = now.getHours() * 60 + now.getMinutes();
    if (mins >= H0 * 60 && mins <= H1 * 60) grid.append(h('div', { class: 'absolute inset-x-0 z-10 flex items-center', style: `top:${(mins - H0 * 60) / 60 * PX}px` }, h('span', { class: 'rounded bg-error px-1 text-[10px] font-bold text-on-primary' }, 'Agora'), h('div', { class: 'h-px flex-1 bg-error' })));
    return card('', h('h2', { class: 'mb-2 font-headline text-sm font-bold' }, 'Agenda & Timebox'), grid,
      !d.agenda.length && h('p', { class: 'mt-2 text-xs text-on-surface-variant' }, 'Nenhum bloco hoje. Em uma tarefa com prazo para hoje, defina o horário em "Timebox".'));
  }

  function distribution(d) {
    const st = d.distribution.status, total = STATUS_ORDER.reduce((a, k) => a + st[k], 0);
    const R = 40, C = 2 * Math.PI * R; let off = 0;
    const segs = ['done', 'in_progress', 'review', 'todo'].filter((k) => st[k]).map((k) => {
      const len = (st[k] / total) * C; const el = `<circle cx="50" cy="50" r="${R}" fill="none" stroke-width="12" class="${STATUS_STROKE[k]}" stroke-dasharray="${len} ${C - len}" stroke-dashoffset="${-off}" transform="rotate(-90 50 50)"/>`; off += len; return el;
    }).join('');
    const svg = h('div', { class: 'relative h-28 w-28 shrink-0', role: 'img', 'aria-label': `Distribuição: ${STATUS_ORDER.map((k) => `${STATUS[k].label} ${st[k]}`).join(', ')}` });
    svg.innerHTML = `<svg viewBox="0 0 100 100" class="h-full w-full"><circle cx="50" cy="50" r="${R}" fill="none" stroke-width="12" class="stroke-surface-container-high"/>${segs}</svg>`; // markup 100% estático, sem dados do usuário
    svg.append(h('div', { class: 'absolute inset-0 flex flex-col items-center justify-center' }, h('span', { class: 'font-headline text-xl font-extrabold' }, total), h('span', { class: 'text-[10px] text-on-surface-variant' }, 'tarefas')));
    const pr = d.distribution.priority, ptotal = Object.values(pr).reduce((a, b) => a + b, 0);
    return card('', h('h2', { class: 'mb-3 font-headline text-sm font-bold' }, 'Distribuição de carga'),
      h('div', { class: 'flex items-center gap-4' }, svg, h('ul', { class: 'space-y-1 text-xs' }, ['done', 'in_progress', 'review', 'todo'].map((k) => h('li', { class: 'flex items-center gap-2' }, h('i', { class: `h-2.5 w-2.5 rounded-full ${STATUS_DOT[k]}` }), `${STATUS[k].label}: `, h('b', {}, st[k]))))),
      h('div', { class: 'mt-4 text-xs font-semibold text-on-surface-variant' }, 'Abertas por prioridade'),
      h('div', { class: 'mt-1 flex h-2.5 overflow-hidden rounded-full bg-surface-container-high', role: 'img', 'aria-label': Object.entries(pr).map(([k, v]) => `${PRIORITY[k].label} ${v}`).join(', ') },
        ptotal ? Object.entries(pr).filter(([, v]) => v).map(([k, v]) => h('div', { class: PRIO_BAR[k], style: `width:${100 * v / ptotal}%`, title: `${PRIORITY[k].label}: ${v}` })) : null),
      h('div', { class: 'mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-on-surface-variant' }, Object.entries(pr).filter(([, v]) => v).map(([k, v]) => h('span', { class: 'inline-flex items-center gap-1' }, h('i', { class: `h-2 w-2 rounded-sm ${PRIO_BAR[k]}` }), `${PRIORITY[k].label} ${v}`))));
  }

  function projects(d) {
    return card('', h('div', { class: 'mb-2 flex items-center justify-between' }, h('h2', { class: 'font-headline text-sm font-bold' }, 'Projetos ativos'),
      state.config.user.caps.workspace && h('a', { href: `${state.config.basePath}configuracoes/clientes`, class: 'text-xs font-medium text-primary hover:underline', onclick: (e) => { e.preventDefault(); history.pushState({}, '', `${state.config.basePath}configuracoes/clientes`); window.dispatchEvent(new PopStateEvent('popstate')); } }, 'Gerenciar')),
      d.projects.length ? h('ul', { class: 'space-y-1' }, d.projects.map((p) => h('li', {}, h('a', { href: `${state.config.basePath}pasta/${p.pasta_id}`, class: 'flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-surface-container-low',
        onclick: (e) => { e.preventDefault(); history.pushState({}, '', `${state.config.basePath}pasta/${p.pasta_id}`); window.dispatchEvent(new PopStateEvent('popstate')); } },
        h('span', { class: 'h-2.5 w-2.5 rounded-full', style: `background:${p.color}` }), h('span', { class: 'flex-1 truncate' }, p.name),
        p.today > 0 && h('span', { class: 'ct-chip bg-primary/10 text-primary' }, `${p.today} hoje`), p.overdue > 0 && h('span', { class: 'ct-chip bg-error-container text-error' }, `${p.overdue} atrasada${p.overdue > 1 ? 's' : ''}`)))))
        : h('p', { class: 'text-xs text-on-surface-variant' }, 'Nenhuma entrega para hoje ou atrasada. 👏'));
  }

  drawControls(); mountStream(); load();
  const offs = [on('task', load), on('timer', load)];
  return { destroy() { offs.forEach((o) => o()); view?.destroy?.(); } };
}
