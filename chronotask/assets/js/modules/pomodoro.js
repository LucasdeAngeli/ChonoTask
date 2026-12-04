import { h, icon, clear, toast } from '../core/dom.js';

// Pomodoro: 25 min de foco / 5 min de pausa. O fim fica salvo como timestamp, então sobrevive a trocas de rota/recargas.
const KEY = 'ct-pomodoro';
const DURATION = { focus: 25 * 60, break: 5 * 60 };
let widget = null; let tickId = null;

const load = () => { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch { return {}; } };
const save = (s) => localStorage.setItem(KEY, JSON.stringify(s));
const fmt = (sec) => `${String(Math.floor(sec / 60)).padStart(2, '0')}:${String(sec % 60).padStart(2, '0')}`;

function beep() {
  try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const o = ctx.createOscillator(); const g = ctx.createGain();
    o.connect(g); g.connect(ctx.destination); o.frequency.value = 880; g.gain.value = 0.08;
    o.start(); o.stop(ctx.currentTime + 0.4);
  } catch { /* sem áudio: segue só com o aviso visual */ }
}

export function openPomodoro() {
  if (widget) return;
  let s = { mode: 'focus', endAt: null, remaining: DURATION.focus, ...load() };
  const time = h('div', { class: 'mono-timer text-4xl font-bold', 'aria-live': 'off' });
  const label = h('div', { class: 'text-xs font-semibold uppercase tracking-wide' });
  const toggle = h('button', { class: 'ct-btn-primary' });
  const left = () => (s.endAt ? Math.max(0, Math.round((s.endAt - Date.now()) / 1000)) : s.remaining);

  function draw() {
    const r = left();
    time.textContent = fmt(r);
    label.textContent = s.mode === 'focus' ? 'Foco' : 'Pausa';
    label.className = `text-xs font-semibold uppercase tracking-wide ${s.mode === 'focus' ? 'text-primary' : 'text-secondary'}`;
    clear(toggle); toggle.append(icon(s.endAt ? 'pause' : 'play_arrow', '!text-base'), s.endAt ? 'Pausar' : 'Iniciar');
    if (s.endAt && r <= 0) { // ciclo concluído: alterna foco <-> pausa
      beep(); toast(s.mode === 'focus' ? 'Foco concluído! Hora de uma pausa.' : 'Pausa encerrada. Vamos focar?');
      s = { mode: s.mode === 'focus' ? 'break' : 'focus', endAt: null, remaining: DURATION[s.mode === 'focus' ? 'break' : 'focus'] };
      save(s); draw();
    }
  }
  toggle.onclick = () => {
    if (s.endAt) s = { ...s, remaining: left(), endAt: null };
    else s = { ...s, endAt: Date.now() + s.remaining * 1000 };
    save(s); draw();
  };
  const reset = () => { s = { mode: s.mode, endAt: null, remaining: DURATION[s.mode] }; save(s); draw(); };
  const switchMode = () => { const m = s.mode === 'focus' ? 'break' : 'focus'; s = { mode: m, endAt: null, remaining: DURATION[m] }; save(s); draw(); };

  widget = h('div', { class: 'fixed bottom-4 left-4 z-40 w-60 rounded-2xl bg-surface-container-lowest p-4 shadow-2xl ring-1 ring-outline-variant/50 lg:left-72', role: 'dialog', 'aria-label': 'Foco Pomodoro' },
    h('div', { class: 'mb-1 flex items-center justify-between' }, label,
      h('button', { class: 'text-on-surface-variant hover:text-on-surface', 'aria-label': 'Fechar Pomodoro', onclick: closePomodoro }, icon('close', '!text-base'))),
    time,
    h('div', { class: 'mt-3 flex items-center gap-2' }, toggle,
      h('button', { class: 'ct-btn-ghost', title: 'Reiniciar', 'aria-label': 'Reiniciar', onclick: reset }, icon('restart_alt', '!text-base')),
      h('button', { class: 'ct-btn-ghost', title: 'Alternar foco/pausa', 'aria-label': 'Alternar foco ou pausa', onclick: switchMode }, icon('swap_horiz', '!text-base'))));
  document.body.append(widget);
  draw(); tickId = setInterval(draw, 500);
}

export function closePomodoro() { clearInterval(tickId); widget?.remove(); widget = null; }
export const pomodoroOpen = () => !!widget;
