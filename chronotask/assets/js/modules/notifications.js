import { h, icon, clear, toast } from '../core/dom.js';
import { api } from '../core/api.js';
import { state } from '../core/store.js';

const POLL_MS = 60000;

/** "há 5 min" / "há 3 h" / "12 dez" (datas do servidor estão em UTC). */
function timeAgo(utc) {
  const d = new Date(utc.replace(' ', 'T') + 'Z'), sec = Math.max(0, Math.round((Date.now() - d.getTime()) / 1000));
  if (sec < 60) return 'agora';
  if (sec < 3600) return `há ${Math.floor(sec / 60)} min`;
  if (sec < 86400) return `há ${Math.floor(sec / 3600)} h`;
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' }).replace('.', '');
}

const DEADLINE = { overdue: 'está atrasada', today: 'vence hoje', tomorrow: 'vence amanhã' };
function describe(n) {
  if (n.type === 'mention') return `${n.actor || 'Alguém'} mencionou você em ${n.task_code}`;
  if (n.type === 'assigned') return `${n.actor || 'Alguém'} atribuiu ${n.task_code} a você`;
  return `${n.task_code} ${DEADLINE[n.bucket] || 'tem prazo próximo'}`;
}
const ICON = { mention: 'alternate_email', assigned: 'assignment_ind', deadline: 'schedule' };

/** Sino do header: contador com polling leve, painel com a lista e preferências. */
export function mountBell(container, onOpenTask) {
  if (state.config.user.caps.client) return; // perfil Cliente não tem notificações
  const ui = { open: false, unread: 0, items: [] };
  const badge = h('span', { class: 'absolute -right-0.5 -top-0.5 hidden min-w-[1.1rem] rounded-full bg-error px-1 text-center text-[10px] font-bold leading-4 text-on-primary' });
  const btn = h('button', { class: 'ct-btn-ghost relative', 'aria-haspopup': 'true', 'aria-expanded': 'false', onclick: toggle }, icon('notifications'), badge);
  const panel = h('div', { class: 'absolute right-0 top-full z-50 mt-2 hidden w-96 max-w-[92vw] overflow-hidden rounded-2xl bg-surface-container-lowest shadow-2xl ring-1 ring-outline-variant/50', role: 'dialog', 'aria-label': 'Notificações' });
  container.classList.add('relative'); container.append(btn, panel);

  function drawBadge() {
    badge.textContent = ui.unread > 99 ? '99+' : String(ui.unread);
    badge.classList.toggle('hidden', ui.unread === 0);
    btn.setAttribute('aria-label', ui.unread ? `Notificações: ${ui.unread} não lida${ui.unread > 1 ? 's' : ''}` : 'Notificações');
  }

  async function poll() { try { ui.unread = (await api.get('notifications', { count: 1 })).unread; drawBadge(); } catch { /* best-effort */ } }

  async function loadList() {
    try { const r = await api.get('notifications'); ui.items = r.items; ui.unread = r.unread; drawBadge(); drawPanel(); }
    catch (e) { toast(e.message, 'error'); }
  }

  function toggle() {
    ui.open = !ui.open;
    panel.classList.toggle('hidden', !ui.open); btn.setAttribute('aria-expanded', String(ui.open));
    if (ui.open) { drawPanel(); loadList(); document.addEventListener('mousedown', outside); document.addEventListener('keydown', onKey); }
    else { document.removeEventListener('mousedown', outside); document.removeEventListener('keydown', onKey); }
  }
  const outside = (e) => { if (!container.contains(e.target)) toggle(); };
  const onKey = (e) => { if (e.key === 'Escape') { toggle(); btn.focus(); } };

  async function markRead(body) {
    try { ui.unread = (await api.post('notifications/read', body)).unread; drawBadge(); } catch (e) { toast(e.message, 'error'); }
  }

  function item(n) {
    return h('li', {}, h('button', { class: `flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-surface-container-low ${n.read ? '' : 'bg-primary/5'}`,
      onclick: async () => { if (!n.read) { n.read = true; await markRead({ ids: [n.id] }); } toggle(); onOpenTask(n.task_id); } },
      n.actor_avatar && n.type !== 'deadline' ? h('img', { src: n.actor_avatar, alt: '', class: 'mt-0.5 h-8 w-8 shrink-0 rounded-full' })
        : h('span', { class: `mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${n.bucket === 'overdue' ? 'bg-error-container text-error' : 'bg-primary/10 text-primary'}` }, icon(ICON[n.type] || 'notifications', '!text-base')),
      h('div', { class: 'min-w-0 flex-1' },
        h('div', { class: 'text-sm' }, describe(n)),
        h('div', { class: 'truncate text-xs text-on-surface-variant' }, n.task_title),
        n.snippet && h('div', { class: 'mt-1 line-clamp-2 rounded-lg bg-surface-container-low px-2 py-1 text-xs italic' }, `“${n.snippet}”`),
        h('div', { class: 'mt-1 text-[11px] text-on-surface-variant' }, timeAgo(n.created_at))),
      !n.read && h('span', { class: 'mt-2 h-2 w-2 shrink-0 rounded-full bg-primary', 'aria-label': 'Não lida' })));
  }

  function drawPanel() {
    clear(panel);
    panel.append(
      h('div', { class: 'flex items-center justify-between border-b border-outline-variant/50 px-4 py-3' },
        h('h2', { class: 'font-headline text-sm font-bold' }, 'Notificações'),
        h('div', { class: 'flex items-center gap-1' },
          h('button', { class: 'ct-btn-ghost !px-2 !py-1 text-xs', disabled: ui.unread === 0, onclick: async () => { await markRead({ all: true }); ui.items.forEach((n) => { n.read = true; }); drawPanel(); } }, icon('done_all', '!text-base'), 'Marcar todas'),
          h('button', { class: 'ct-btn-ghost !p-1.5', 'aria-label': 'Preferências de notificação', title: 'Preferências', onclick: () => { toggle(); prefsModal(); } }, icon('tune', '!text-base')))),
      ui.items.length ? h('ul', { class: 'max-h-[26rem] divide-y divide-outline-variant/30 overflow-y-auto' }, ui.items.map(item))
        : h('p', { class: 'px-4 py-10 text-center text-sm text-on-surface-variant' }, 'Nada por aqui. Menções, atribuições e prazos críticos aparecem neste sino.'));
  }

  poll();
  setInterval(poll, POLL_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
}

/** Preferências: sino x e-mail. E-mail é opt-in (desligado por padrão). */
async function prefsModal() {
  let prefs;
  try { prefs = await api.get('notifications/prefs'); } catch (e) { return toast(e.message, 'error'); }
  const row = (channel, key, label, hint) => {
    const cb = h('input', { type: 'checkbox', class: 'mt-0.5 h-4 w-4 accent-primary', checked: prefs[channel][key], id: `np-${channel}-${key}`, onchange: (e) => { prefs[channel][key] = e.target.checked; } });
    return h('label', { class: 'flex items-start gap-3 py-2 text-sm', for: `np-${channel}-${key}` }, cb, h('span', {}, label, hint && h('span', { class: 'block text-xs text-on-surface-variant' }, hint)));
  };
  const save = h('button', { class: 'ct-btn-primary', onclick: async () => {
    save.disabled = true;
    try { await api.post('notifications/prefs', prefs); toast('Preferências salvas'); close(); } catch (e) { toast(e.message, 'error'); save.disabled = false; }
  } }, 'Salvar');
  const overlay = h('div', { class: 'fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4', onclick: (e) => e.target === overlay && close() },
    h('div', { class: 'w-full max-w-md rounded-2xl bg-surface-container-lowest p-6 shadow-xl', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Preferências de notificação' },
      h('h2', { class: 'mb-2 font-headline text-lg font-bold' }, 'Preferências de notificação'),
      h('h3', { class: 'mt-3 text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, 'No sino (dentro do sistema)'),
      row('app', 'mention', 'Menções em comentários'), row('app', 'assigned', 'Tarefas atribuídas a mim'), row('app', 'deadline', 'Prazos críticos', 'Atrasadas, que vencem hoje ou amanhã'),
      h('h3', { class: 'mt-3 text-xs font-semibold uppercase tracking-wide text-on-surface-variant' }, 'Por e-mail (desligado por padrão)'),
      row('email', 'mention', 'Avisar por e-mail quando me mencionarem'), row('email', 'assigned', 'Avisar por e-mail quando me atribuírem uma tarefa'), row('email', 'digest', 'Resumo diário às 07h', 'Atrasadas, vencimentos do dia e não lidas — só se houver algo a dizer'),
      h('div', { class: 'mt-4 flex justify-end gap-2' }, h('button', { class: 'ct-btn-secondary', onclick: () => close() }, 'Cancelar'), save)));
  const onKey = (e) => e.key === 'Escape' && close();
  function close() { overlay.remove(); document.removeEventListener('keydown', onKey); }
  document.addEventListener('keydown', onKey); document.body.append(overlay);
}
