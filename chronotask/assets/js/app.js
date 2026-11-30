import { h, icon, clear, debounce, toast, formModal } from './core/dom.js';
import { api, setConfig } from './core/api.js';
import { state, setBoot, on, emit } from './core/store.js';
import { mountListView } from './modules/list-view.js';
import { mountKanbanView } from './modules/kanban-view.js';
import { mountTimesheet } from './modules/timesheet-view.js';
import { mountSettings } from './modules/settings-view.js';
import { mountDashboard } from './modules/dashboard-view.js';
import { mountCalendar } from './modules/calendar-view.js';
import { mountGantt } from './modules/gantt-view.js';
import { mountReports } from './modules/reports-view.js';
import { openTaskDrawer } from './modules/task-drawer.js';
import { PRIORITY } from './core/format.js';
import { mountHeaderTimer, syncTimer } from './modules/timer.js';
import { mountBell } from './modules/notifications.js';
import { mountHelp, openShortcutsModal } from './modules/help-view.js';

const config = JSON.parse(document.getElementById('ct-config').textContent);
config.basePath = new URL(config.baseUrl).pathname; // ex.: /chronotask/
state.config = config;
setConfig(config);

const root = document.getElementById('ct-app');
const expanded = new Set(JSON.parse(sessionStorage.getItem('ct-expanded') || '[]'));
let view = null;
let main, sidebarTree, breadcrumb, timerSlot, avatarImg, bellSlot;

/* ------------------------------ Rotas ------------------------------ */
const routePath = () => location.pathname.slice(config.basePath.length).replace(/\/+$/, '');

export function navigate(path, replace = false) {
  history[replace ? 'replaceState' : 'pushState']({}, '', config.basePath + path.replace(/^\//, ''));
  route();
}

function route() {
  view?.destroy?.(); view = null; clear(main);
  const path = routePath();
  const m = path.match(/^(pasta\/\d+|minhas-tarefas)(?:\/(kanban|horas|calendario|gantt))?$/);
  const base = m ? m[1] : path;
  const mode = m?.[2] || 'lista';
  const mount = (el, scope) => ({ kanban: mountKanbanView, horas: mountTimesheet, calendario: mountCalendar, gantt: mountGantt }[mode] || mountListView)(el, scope);
  highlightNav();

  if (base.startsWith('pasta/')) {
    const found = findPasta(Number(base.split('/')[1]));
    if (!found) return notFound();
    setCrumb(found.cliente.name, found.pasta.name);
    main.append(pageHeader(found.pasta.name, `${found.cliente.name} · ${found.pasta.status || ''}`, found.pasta.id, base, mode, true));
    view = mount(main.appendChild(h('div')), { pastaId: found.pasta.id });
  } else if (path === '') {
    if (config.user.caps.client) { // perfil Cliente não tem dashboard: vai para a primeira pasta liberada
      const f = state.boot.tree[0]?.pastas[0];
      if (f) return navigate(`pasta/${f.id}`, true);
      main.append(h('p', { class: 'p-6 text-on-surface-variant' }, 'Nenhum projeto liberado para você ainda.'));
      return;
    }
    setCrumb('Início', 'Dashboard');
    view = mountDashboard(main);
  } else if (base === 'minhas-tarefas') {
    setCrumb('Início', 'Minhas Tarefas');
    main.append(pageHeader('Minhas Tarefas', `Olá, ${config.user.name.split(' ')[0]}! Tudo o que está atribuído a você.`, undefined, 'minhas-tarefas', mode, false));
    view = mount(main.appendChild(h('div')), { assignee: 'me' });
  } else if (path === 'tempo') {
    setCrumb('Início', 'Rastreamento de Tempo');
    main.append(h('div', { class: 'mb-6' }, h('h1', { class: 'font-headline text-2xl font-extrabold' }, 'Rastreamento de Tempo'), h('p', { class: 'text-sm text-on-surface-variant' }, 'Timesheet semanal, metas e horas faturáveis.')));
    view = mountTimesheet(main.appendChild(h('div')), {});
  } else if (/^configuracoes(\/\w+)?$/.test(path)) {
    setCrumb('ChronoTask', 'Configurações');
    main.append(h('div', { class: 'mb-6' }, h('h1', { class: 'font-headline text-2xl font-extrabold' }, 'Configurações'), h('p', { class: 'text-sm text-on-surface-variant' }, 'Workspace, clientes, equipe e armazenamento.')));
    view = mountSettings(main.appendChild(h('div')), path.split('/')[1]);
  } else if (path === 'calendario') {
    setCrumb('Início', 'Calendário');
    main.append(h('div', { class: 'mb-6' }, h('h1', { class: 'font-headline text-2xl font-extrabold' }, 'Calendário'), h('p', { class: 'text-sm text-on-surface-variant' }, 'Entregas e prazos de todos os clientes.')));
    view = mountCalendar(main.appendChild(h('div')), {});
  } else if (path === 'relatorios') {
    setCrumb('Início', 'Relatórios');
    if (!config.user.caps.viewAll) { main.append(h('p', { class: 'p-6 text-on-surface-variant' }, 'Os relatórios são exclusivos de gestores e administradores.')); return; }
    main.append(h('div', { class: 'mb-6' }, h('h1', { class: 'font-headline text-2xl font-extrabold' }, 'Relatórios'), h('p', { class: 'text-sm text-on-surface-variant' }, 'Produtividade, entregas no prazo e rentabilidade.')));
    view = mountReports(main.appendChild(h('div')), {});
  } else if (path === 'ajuda') {
    setCrumb('ChronoTask', 'Ajuda e Suporte');
    main.append(h('div', { class: 'mb-6' }, h('h1', { class: 'font-headline text-2xl font-extrabold' }, 'Ajuda e Suporte'), h('p', { class: 'text-sm text-on-surface-variant' }, 'Guia rápido, atalhos de teclado e contato.')));
    view = mountHelp(main.appendChild(h('div')));
  } else notFound();

  const open = new URLSearchParams(location.search).get('tarefa');
  if (open && /^\d+$/.test(open)) openTaskDrawer(Number(open));
}

function highlightNav() {
  const path = (routePath() === '' ? 'inicio' : routePath()).replace(/\/(kanban|horas|calendario|gantt)$/, '').replace(/^(configuracoes)\/\w+$/, '$1');
  document.querySelectorAll('[data-nav]').forEach((a) => a.classList.toggle('bg-primary/10', a.dataset.nav === path));
}

function notFound() { setCrumb('ChronoTask', '404'); main.append(h('p', { class: 'p-6 text-on-surface-variant' }, 'Página não encontrada.')); }
function setCrumb(a, b) { breadcrumb.textContent = ''; breadcrumb.append(h('span', { class: 'text-on-surface-variant' }, a), ' / ', h('span', { class: 'font-semibold' }, b)); }

function findPasta(id) {
  for (const cliente of state.boot.tree) { const pasta = cliente.pastas.find((p) => p.id === id); if (pasta) return { cliente, pasta }; }
  return null;
}

const TABS = [['lista', 'Lista', 'list'], ['kanban', 'Kanban', 'view_kanban'], ['calendario', 'Calendário', 'calendar_month'], ['gantt', 'Linha do Tempo', 'timeline'], ['horas', 'Horas', 'schedule']];
const tabSuffix = (key) => (key === 'lista' ? '' : `/${key}`);
const READY = new Set(['lista', 'kanban', 'horas', 'calendario', 'gantt']);

function pageHeader(title, subtitle, pastaId, base, mode, folderTabs) {
  const tabs = folderTabs
    ? TABS.map(([key, label, ic]) => READY.has(key)
      ? h('a', { href: `${config.basePath}${base}${tabSuffix(key)}`, class: `flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium ${mode === key ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-on-surface'}`, 'aria-current': mode === key ? 'page' : null,
        onclick: (e) => { e.preventDefault(); navigate(`${base}${tabSuffix(key)}`); } }, icon(ic, '!text-base'), label)
      : h('span', { class: 'flex cursor-not-allowed items-center gap-1.5 border-b-2 border-transparent px-3 py-2 text-sm text-on-surface-variant/50', title: 'Em breve', 'aria-disabled': 'true' }, icon(ic, '!text-base'), label, h('span', { class: 'text-[10px] uppercase' }, 'em breve')))
    : null;
  const toggle = !folderTabs && h('div', { class: 'flex rounded-lg bg-surface-container-high p-0.5 text-sm', role: 'group', 'aria-label': 'Modo de exibição' },
    [['lista', 'Lista', ''], ['kanban', 'Quadro', '/kanban']].map(([key, label, suffix]) => h('button', { class: `rounded-md px-3 py-1 font-medium ${mode === key ? 'bg-surface-container-lowest shadow-sm' : 'text-on-surface-variant'}`, 'aria-pressed': String(mode === key), onclick: () => navigate(base + suffix) }, label)));
  return h('div', { class: 'mb-6' },
    h('div', { class: 'flex flex-wrap items-end justify-between gap-3' },
      h('div', {}, h('h1', { class: 'font-headline text-2xl font-extrabold' }, title), h('p', { class: 'text-sm text-on-surface-variant' }, subtitle)),
      h('div', { class: 'flex items-center gap-2' }, toggle, config.user.caps.manage && h('button', { class: 'ct-btn-primary', onclick: () => newTask(pastaId) }, icon('add', '!text-base'), 'Nova Tarefa'))),
    tabs && h('nav', { class: 'mt-4 flex gap-1 overflow-x-auto border-b border-outline-variant/50', 'aria-label': 'Visualizações' }, tabs));
}

/* --------------------------- Ações globais --------------------------- */
function newTask(pastaId) {
  const pastas = state.boot.tree.flatMap((c) => c.pastas.map((p) => ({ value: p.id, label: `${c.name} / ${p.name}` })));
  if (!pastas.length) return toast('Crie um cliente e uma pasta primeiro.', 'error');
  formModal({
    title: 'Nova tarefa', submitLabel: 'Criar',
    fields: [
      { name: 'title', label: 'Título', required: true },
      { name: 'pasta_id', label: 'Pasta', type: 'select', options: pastas, value: pastaId ?? pastas[0].value },
      { name: 'priority', label: 'Prioridade', type: 'select', value: 'none', options: Object.entries(PRIORITY).map(([value, v]) => ({ value, label: v.label })) },
      { name: 'due_date', label: 'Prazo', type: 'date' },
    ],
    onSubmit: async (v) => {
      const t = await api.post('tarefas', { ...v, pasta_id: Number(v.pasta_id), due_date: v.due_date || null });
      emit('task', { type: 'created', task: t }); await refreshTree(); openTaskDrawer(t.id);
    },
  });
}

function newCliente() {
  formModal({ title: 'Novo cliente', fields: [{ name: 'name', label: 'Nome', required: true, maxlength: 150 }, { name: 'code', label: 'Sigla para os códigos (ex.: AQ)', maxlength: 8 }, { name: 'color', label: 'Cor', type: 'color', value: '#4648d4' }],
    onSubmit: async (v) => { await api.post('clientes', v); await refreshTree(); } });
}
function newPasta(cliente) {
  formModal({ title: `Nova pasta em ${cliente.name}`, fields: [{ name: 'name', label: 'Nome da pasta / projeto', required: true, maxlength: 150 }],
    onSubmit: async (v) => { await api.post('pastas', { ...v, cliente_id: cliente.id }); expanded.add(cliente.id); await refreshTree(); } });
}

async function refreshTree() { setBoot(await api.get('bootstrap')); }

/* ------------------------------ Layout ------------------------------ */
function renderTree() {
  clear(sidebarTree);
  const canWs = config.user.caps.workspace;
  for (const c of state.boot.tree) {
    const open = expanded.has(c.id);
    sidebarTree.append(h('div', {},
      h('div', { class: 'group flex items-center' },
        h('button', { class: 'flex flex-1 items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm hover:bg-surface-container-high', 'aria-expanded': String(open),
          onclick: () => { open ? expanded.delete(c.id) : expanded.add(c.id); sessionStorage.setItem('ct-expanded', JSON.stringify([...expanded])); renderTree(); } },
          icon(open ? 'expand_more' : 'chevron_right', '!text-base'), h('span', { class: 'h-2.5 w-2.5 rounded-full', style: `background:${c.color}` }),
          h('span', { class: 'flex-1 truncate font-medium' }, c.name), h('span', { class: 'text-xs text-on-surface-variant' }, c.pastas.length)),
        canWs && h('button', { class: 'invisible p-1 text-on-surface-variant hover:text-primary group-hover:visible', 'aria-label': `Nova pasta em ${c.name}`, onclick: () => newPasta(c) }, icon('add', '!text-base'))),
      open && h('div', { class: 'ml-6 space-y-0.5 border-l border-outline-variant/50 pl-2' }, c.pastas.map((p) =>
        h('a', { href: `${config.basePath}pasta/${p.id}`, 'data-nav': `pasta/${p.id}`, class: 'flex items-center justify-between rounded-lg px-2 py-1 text-sm hover:bg-surface-container-high',
          onclick: (e) => { e.preventDefault(); navigate(`pasta/${p.id}`); closeMobileNav(); } },
          h('span', { class: 'truncate' }, p.name), p.open_count > 0 && h('span', { class: 'text-xs text-on-surface-variant' }, p.open_count))))));
  }
  highlightNav();
  if (!state.boot.tree.length) sidebarTree.append(h('p', { class: 'px-2 text-xs text-on-surface-variant' }, 'Nenhum cliente ainda.'));
}

const navItem = (path, ic, label, key = path) => h('a', { href: config.basePath + path, 'data-nav': key, class: 'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium hover:bg-surface-container-high',
  onclick: (e) => { e.preventDefault(); navigate(path); closeMobileNav(); } }, icon(ic), label);

let sidebar;
const closeMobileNav = () => sidebar.classList.add('-translate-x-full');

/* Tema: a escolha do usuário é salva no servidor; sem escolha, segue o tema do sistema operacional. */
const isDark = () => document.documentElement.classList.contains('dark');
let themeBtn;
const SVG_NS = 'http://www.w3.org/2000/svg';
function themeIcon(dark) { // sol (no escuro, leva ao claro) / lua (no claro, leva ao escuro)
  const svg = document.createElementNS(SVG_NS, 'svg');
  for (const [k, v] of Object.entries({ viewBox: '0 0 24 24', width: '20', height: '20', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) svg.setAttribute(k, v);
  const add = (tag, attrs) => { const el = document.createElementNS(SVG_NS, tag); for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, v); svg.append(el); };
  if (dark) {
    add('circle', { cx: 12, cy: 12, r: 4 });
    add('path', { d: 'M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4' });
  } else {
    add('path', { d: 'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z' });
  }
  return svg;
}
function paintThemeButton(spin = false) {
  if (!themeBtn) return;
  const dark = isDark();
  const label = dark ? 'Mudar para o tema claro' : 'Mudar para o tema escuro';
  themeBtn.title = label; themeBtn.setAttribute('aria-label', label); themeBtn.setAttribute('aria-pressed', String(dark));
  themeBtn.replaceChildren(themeIcon(dark));
  if (spin) themeBtn.firstChild.animate([{ transform: 'rotate(-90deg) scale(.6)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 280, easing: 'cubic-bezier(0.16, 1, 0.3, 1)' });
}
function applyTheme(dark, save) {
  document.documentElement.classList.toggle('dark', dark);
  paintThemeButton(save);
  if (save) api.post('me/theme', { theme: dark ? 'dark' : 'light' }).catch(() => {});
}
function toggleTheme() { applyTheme(!isDark(), true); }
function initTheme() {
  const mq = window.matchMedia?.('(prefers-color-scheme: dark)');
  if (!config.theme && mq) { // nunca escolheu: segue o sistema (inclusive se ele mudar durante o uso)
    document.documentElement.classList.toggle('dark', mq.matches);
    mq.addEventListener?.('change', (e) => { if (!config.theme) applyTheme(e.matches, false); });
  }
}

function buildShell() {
  initTheme();
  sidebarTree = h('div', { class: 'space-y-1' });
  breadcrumb = h('div', { class: 'truncate text-sm' });
  main = h('main', { class: 'mx-auto w-full max-w-7xl flex-1 p-6', id: 'ct-main' });

  sidebar = h('aside', { class: 'fixed inset-y-0 left-0 z-30 flex w-64 -translate-x-full flex-col border-r print:hidden border-outline-variant/50 bg-surface-container-low transition-transform lg:translate-x-0' },
    h('div', { class: 'flex items-center gap-2 px-4 py-4' }, h('div', { class: 'flex h-9 w-9 items-center justify-center rounded-xl bg-primary text-on-primary' }, icon('timer')),
      h('div', { class: 'min-w-0' }, h('div', { class: 'font-headline font-extrabold leading-tight' }, 'ChronoTask'), h('div', { class: 'truncate text-xs text-on-surface-variant' }, state.boot.workspace.name))),
    h('nav', { class: 'space-y-0.5 px-3', 'aria-label': 'Principal' },
      !config.user.caps.client && [navItem('', 'home', 'Início', 'inicio'), navItem('minhas-tarefas', 'task_alt', 'Minhas Tarefas'), navItem('tempo', 'schedule', 'Rastreamento de Tempo'), navItem('calendario', 'calendar_month', 'Calendário'), config.user.caps.viewAll && navItem('relatorios', 'bar_chart', 'Relatórios')]),
    h('div', { class: 'mt-4 flex items-center justify-between px-5 text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, 'Clientes',
      config.user.caps.workspace && h('button', { class: 'ct-btn-ghost !p-1', 'aria-label': 'Novo cliente', onclick: newCliente }, icon('add', '!text-base'))),
    h('div', { class: 'flex-1 overflow-y-auto px-3 py-2' }, sidebarTree),
    h('div', { class: 'space-y-0.5 border-t border-outline-variant/50 p-3' },
      config.user.caps.workspace && navItem('configuracoes', 'settings', 'Configurações'), navItem('ajuda', 'help', 'Ajuda e Suporte'),
      config.wpAdmin && h('a', { href: config.wpAdmin, class: 'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium hover:bg-surface-container-high' }, icon('arrow_back'), 'Voltar ao WP'),
      h('a', { href: config.logoutUrl, class: 'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium hover:bg-surface-container-high' }, icon('logout'), 'Sair')));

  const header = h('header', { class: 'sticky top-0 z-20 flex h-16 print:hidden items-center gap-3 border-b border-outline-variant/50 bg-surface/90 px-4 backdrop-blur' },
    h('button', { class: 'ct-btn-ghost lg:hidden', 'aria-label': 'Abrir menu', onclick: () => sidebar.classList.toggle('-translate-x-full') }, icon('menu')),
    breadcrumb,
    h('button', { class: 'ml-2 hidden items-center gap-2 rounded-lg border border-outline-variant bg-surface-container-lowest px-3 py-1.5 text-sm text-on-surface-variant sm:flex', onclick: openPalette },
      icon('search', '!text-base'), 'Buscar tarefas…', h('kbd', { class: 'ml-6 rounded bg-surface-container-high px-1.5 text-xs' }, navigator.platform.includes('Mac') ? '⌘K' : 'Ctrl K')),
    h('div', { class: 'ml-auto flex items-center gap-2' },
      (timerSlot = h('div')),
      config.user.caps.manage && h('button', { class: 'ct-btn-primary', onclick: () => newTask() }, icon('add', '!text-base'), h('span', { class: 'hidden sm:inline' }, 'Nova Tarefa')),
      (themeBtn = h('button', { class: 'ct-btn-ghost !px-2.5', type: 'button', onclick: () => { config.theme = isDark() ? 'light' : 'dark'; toggleTheme(); } })),
      (bellSlot = h('div')),
      h('button', { class: 'rounded-full focus-visible:ring-2 focus-visible:ring-primary', title: 'Alterar foto de perfil', 'aria-label': 'Alterar foto de perfil', onclick: avatarModal }, (avatarImg = h('img', { src: config.user.avatar, alt: '', class: 'h-8 w-8 rounded-full' })))));

  root.append(sidebar, h('div', { class: 'flex min-h-full flex-col lg:pl-64 print:pl-0' }, header, main));
  paintThemeButton();
}

/* ------------------------- Foto de perfil ------------------------- */
function avatarModal() {
  const preview = h('img', { src: avatarImg.src, alt: '', class: 'h-24 w-24 rounded-full' });
  const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', class: 'ct-input', 'aria-label': 'Escolher foto' });
  const apply = (url) => { avatarImg.src = url; preview.src = url; config.user.avatar = url; };
  const send = h('button', { class: 'ct-btn-primary', onclick: async () => {
    if (!file.files[0]) return toast('Escolha uma imagem.', 'error');
    if (file.files[0].size > 2 * 1024 * 1024) return toast('A imagem deve ter até 2 MB.', 'error');
    send.disabled = true;
    try { const fd = new FormData(); fd.append('avatar', file.files[0]); apply((await api.upload('me/avatar', fd)).avatar); toast('Foto atualizada'); close(); }
    catch (e) { toast(e.message, 'error'); } finally { send.disabled = false; }
  } }, 'Enviar foto');
  const remove = h('button', { class: 'ct-btn-ghost border border-outline-variant', onclick: async () => {
    try { apply((await api.del('me/avatar')).avatar); toast('Voltou para as iniciais'); } catch (e) { toast(e.message, 'error'); }
  } }, 'Usar iniciais');
  const overlay = h('div', { class: 'fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4', onclick: (e) => e.target === overlay && close() },
    h('div', { class: 'w-full max-w-sm space-y-4 rounded-2xl bg-surface-container-lowest p-6 shadow-xl', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Foto de perfil' },
      h('h2', { class: 'font-headline text-lg font-bold' }, 'Foto de perfil'),
      h('div', { class: 'flex justify-center' }, preview), file,
      h('p', { class: 'text-xs text-on-surface-variant' }, 'JPG, PNG ou WebP até 2 MB. A imagem é recortada em quadrado e fica guardada com segurança no servidor (nada vai para serviços externos).'),
      h('div', { class: 'flex justify-between gap-2' }, remove, h('div', { class: 'flex gap-2' }, h('button', { class: 'ct-btn-ghost', onclick: () => close() }, 'Fechar'), send))));
  const onKey = (e) => e.key === 'Escape' && close();
  function close() { overlay.remove(); document.removeEventListener('keydown', onKey); }
  document.addEventListener('keydown', onKey); document.body.append(overlay);
}

/* ----------------------- Busca global (Ctrl/⌘ + K) ----------------------- */
function openPalette() {
  if (document.getElementById('ct-palette')) return;
  const results = h('div', { class: 'max-h-80 overflow-y-auto' });
  const input = h('input', { class: 'w-full bg-transparent px-4 py-3 text-sm focus:outline-none', placeholder: 'Buscar por título ou código (#AQ-1082)…', 'aria-label': 'Busca global',
    oninput: debounce(async (e) => {
      clear(results); const q = e.target.value.trim(); if (q.length < 2) return;
      try {
        const { items } = await api.get('tarefas', { q });
        if (!items.length) results.append(h('p', { class: 'px-4 py-3 text-sm text-on-surface-variant' }, 'Nada encontrado.'));
        items.slice(0, 10).forEach((t) => results.append(h('button', { class: 'flex w-full items-center gap-3 px-4 py-2 text-left text-sm hover:bg-surface-container-low', onclick: () => { close(); openTaskDrawer(t.id); } },
          h('span', { class: 'mono-timer text-xs text-primary' }, t.code), h('span', { class: 'flex-1 truncate' }, t.title), h('span', { class: 'text-xs text-on-surface-variant' }, t.pasta_name))));
      } catch (err) { toast(err.message, 'error'); }
    }, 200) });
  const overlay = h('div', { id: 'ct-palette', class: 'fixed inset-0 z-[70] flex items-start justify-center bg-black/40 p-4 pt-24', onclick: (e) => e.target === overlay && close() },
    h('div', { class: 'w-full max-w-xl overflow-hidden rounded-2xl bg-surface-container-lowest shadow-2xl', role: 'dialog', 'aria-modal': 'true' }, input, results));
  const onKey = (e) => e.key === 'Escape' && close();
  function close() { overlay.remove(); document.removeEventListener('keydown', onKey); }
  document.addEventListener('keydown', onKey);
  document.body.append(overlay); input.focus();
}

document.addEventListener('keydown', (e) => { if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openPalette(); } });

/* Atalhos de uma tecla (estilo "g depois i"): ignorados ao digitar, com modificadores ou com janela aberta. */
const GO = { i: ['', (c) => !c.client], m: ['minhas-tarefas', (c) => !c.client], t: ['tempo', (c) => !c.client], c: ['calendario', (c) => !c.client], r: ['relatorios', (c) => c.viewAll] };
let goPending = false;
document.addEventListener('keydown', (e) => {
  if (e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented) return;
  const el = document.activeElement;
  if (el && (/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) || el.isContentEditable)) return;
  if (document.querySelector(':not(.ct-leave) > [role=dialog][aria-modal=true]')) return;
  const caps = config.user.caps, k = e.key.length === 1 ? e.key.toLowerCase() : e.key;
  if (goPending) {
    goPending = false;
    const target = GO[k];
    if (target && target[1](caps)) { e.preventDefault(); navigate(target[0]); }
    return;
  }
  if (k === 'g') { goPending = true; setTimeout(() => { goPending = false; }, 1200); return; }
  if (e.key === '?') { e.preventDefault(); openShortcutsModal(); }
  else if (k === '/') { e.preventDefault(); openPalette(); }
  else if (k === 'n' && caps.manage) { e.preventDefault(); newTask(); }
});
window.addEventListener('popstate', route);

/* -------------------------------- Boot -------------------------------- */
(async function start() {
  try {
    setBoot(await api.get('bootstrap'));
    buildShell();
    mountHeaderTimer(timerSlot, openTaskDrawer);
    mountBell(bellSlot, openTaskDrawer);
    await syncTimer();
    on('boot', renderTree);
    on('task', () => api.get('bootstrap').then(setBoot).catch(() => {})); // contadores da sidebar
    renderTree();
    route();
  } catch (e) {
    root.append(h('p', { class: 'p-8 text-error' }, `Não foi possível iniciar o ChronoTask: ${e.message}`));
  }
})();
