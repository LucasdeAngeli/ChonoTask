import { h, icon, toast } from '../core/dom.js';
import { api } from '../core/api.js';
import { state, emit, on } from '../core/store.js';

// Estado do cronômetro global. O servidor é a fonte da verdade (uma sessão ativa por usuário);
// o relógio local só desenha o contador, corrigido pela diferença de relógio (offset) com o servidor.
export const timer = { active: null, offset: 0 };
const parse = (s) => new Date(s.replace(' ', 'T') + 'Z').getTime();

export const canTrack = () => !!state.config.user.caps.time;
export const isRunning = (taskId) => timer.active?.task_id === taskId;
export const elapsedSeconds = () => (timer.active ? Math.max(0, Math.floor((Date.now() + timer.offset - parse(timer.active.started_at)) / 1000)) : 0);
export const clock = (sec) => [Math.floor(sec / 3600), Math.floor(sec % 3600 / 60), sec % 60].map((n) => String(n).padStart(2, '0')).join(':');

function apply(res) {
  const changed = (timer.active?.id ?? null) !== (res.active?.id ?? null);
  timer.active = res.active;
  timer.offset = parse(res.server_now) - Date.now();
  if (changed) emit('timer', timer.active); // sync periódico sem mudança não re-renderiza telas
}

export async function syncTimer() {
  if (!canTrack()) return;
  try { apply(await api.get('time/active')); } catch { /* best-effort */ }
}

export async function startTimer(taskId) {
  try { apply(await api.post('time/start', { task_id: taskId })); emit('task', { type: 'time' }); toast('Cronômetro iniciado'); }
  catch (e) { toast(e.message, 'error'); }
}

export async function stopTimer() {
  try { apply(await api.post('time/stop')); emit('task', { type: 'time' }); toast('Sessão salva'); }
  catch (e) { toast(e.message, 'error'); }
}

export const toggleTimer = (taskId) => (isRunning(taskId) ? stopTimer() : startTimer(taskId));

/** Pill do header: verde pulsante com HH:MM:SS, título da tarefa e botão Parar. */
export function mountHeaderTimer(container, onOpenTask) {
  if (!canTrack()) return;
  const time = h('span', { class: 'mono-timer text-sm font-semibold' }, '00:00:00');
  const label = h('button', { class: 'max-w-[10rem] truncate text-xs hover:underline', title: 'Abrir tarefa' });
  const pill = h('div', { class: 'hidden items-center gap-2 rounded-full bg-secondary-container py-1 pl-3 pr-1 text-secondary', role: 'timer', 'aria-label': 'Cronômetro ativo' },
    h('span', { class: 'relative flex h-2.5 w-2.5' }, h('span', { class: 'absolute inline-flex h-full w-full animate-ping rounded-full bg-secondary opacity-60' }), h('span', { class: 'relative inline-flex h-2.5 w-2.5 rounded-full bg-secondary' })),
    time, label,
    h('button', { class: 'flex items-center gap-1 rounded-full bg-secondary px-2.5 py-1 text-xs font-semibold text-surface-container-lowest', onclick: stopTimer }, icon('stop', '!text-sm'), 'Parar'));
  container.append(pill);

  const baseTitle = document.title;
  const tick = () => { const c = clock(elapsedSeconds()); time.textContent = c; document.title = timer.active ? `${c} · ${baseTitle}` : baseTitle; };
  const draw = () => {
    const a = timer.active;
    pill.classList.toggle('hidden', !a); pill.classList.toggle('flex', !!a);
    if (a) { label.textContent = `${a.task_code} ${a.task_title}`; label.onclick = () => onOpenTask(a.task_id); }
    tick();
  };
  on('timer', draw);
  setInterval(tick, 1000);
  setInterval(syncTimer, 60000); // sincroniza com outras abas/dispositivos
  document.addEventListener('visibilitychange', () => { if (!document.hidden) syncTimer(); });
  draw();
}

/** Botão Play/Stop reutilizável (Lista, Kanban). */
export function trackButton(taskId, { label = false } = {}) {
  if (!canTrack()) return null;
  const run = isRunning(taskId);
  return h('button', {
    class: `inline-flex items-center gap-1 rounded-full ${label ? 'px-2 py-0.5 text-xs font-medium' : 'p-0.5'} ${run ? 'bg-secondary text-surface-container-lowest' : 'text-secondary hover:bg-secondary-container'}`,
    title: run ? 'Parar cronômetro' : 'Iniciar cronômetro', 'aria-label': run ? 'Parar cronômetro' : 'Iniciar cronômetro', 'aria-pressed': String(run),
    onclick: (e) => { e.stopPropagation(); toggleTimer(taskId); },
  }, icon(run ? 'stop' : 'play_arrow', '!text-base'), label && (run ? 'Parar' : 'Gravar'));
}
