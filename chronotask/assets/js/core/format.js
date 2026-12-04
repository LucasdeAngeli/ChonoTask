export const STATUS = {
  in_progress: { label: 'Em Andamento', cls: 'bg-primary/15 text-primary', dot: 'bg-primary' },
  todo: { label: 'A Fazer', cls: 'bg-surface-container-high text-on-surface-variant', dot: 'bg-on-surface-variant' },
  review: { label: 'Em Revisão', cls: 'bg-tertiary-container text-tertiary', dot: 'bg-tertiary' },
  done: { label: 'Concluído', cls: 'bg-secondary-container text-secondary', dot: 'bg-secondary' },
};
export const STATUS_ORDER = ['in_progress', 'todo', 'review', 'done'];

export const PRIORITY = {
  urgent: { label: 'Urgente', cls: 'bg-error-container text-error', flag: 'text-error' },
  high: { label: 'Alta', cls: 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300', flag: 'text-orange-500' },
  medium: { label: 'Média', cls: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300', flag: 'text-yellow-500' },
  low: { label: 'Baixa', cls: 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300', flag: 'text-sky-500' },
  none: { label: 'Rotina', cls: 'bg-surface-container-high text-on-surface-variant', flag: 'text-on-surface-variant' },
};

const DAY = 86400000;
export const dateOnly = (s) => (s ? s.slice(0, 10) : '');
const pad2 = (n) => String(n).padStart(2, '0');
export const isoLocal = (d) => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
export const todayStr = () => isoLocal(new Date());
export const addDays = (str, n) => { const [y, m, d] = str.split('-').map(Number); return isoLocal(new Date(y, m - 1, d + n)); };
const toDate = (s) => { const [y, m, d] = dateOnly(s).split('-').map(Number); return new Date(y, m - 1, d); };
const today = () => { const n = new Date(); return new Date(n.getFullYear(), n.getMonth(), n.getDate()); };

/** "2026-11-30" => "30 nov" */
export function formatDate(s) {
  if (!s) return '';
  const d = toDate(s);
  return `${String(d.getDate()).padStart(2, '0')} ${d.toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '')}`;
}

/** { text, tone } para o prazo: Vence Hoje / Atrasada X dias / Em X dias. */
export function dueStatus(task) {
  if (!task.due_date) return null;
  if (task.status === 'done') return { text: formatDate(task.due_date), tone: 'text-on-surface-variant' };
  const diff = Math.round((toDate(task.due_date) - today()) / DAY);
  if (diff < 0) return { text: `Atrasada ${-diff} dia${diff === -1 ? '' : 's'}`, tone: 'text-error font-semibold' };
  if (diff === 0) return { text: 'Vence Hoje', tone: 'text-orange-600 dark:text-orange-300 font-semibold' };
  return { text: `Em ${diff} dia${diff === 1 ? '' : 's'}`, tone: 'text-on-surface-variant' };
}

export function formatMinutes(min) {
  if (!min) return '0h';
  const h = Math.floor(min / 60), m = min % 60;
  return h ? (m ? `${h}h ${m}m` : `${h}h`) : `${m}m`;
}
export const formatSeconds = (s) => formatMinutes(Math.round((s || 0) / 60));

export function initials(name = '') {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('') || '?';
}

export function formatDateTime(s) {
  if (!s) return '';
  const d = new Date(s.replace(' ', 'T') + 'Z');
  return d.toLocaleString('pt-BR', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
}

export function formatBytes(n) {
  if (n < 1024) return `${n} B`;
  if (n < 1048576) return `${Math.round(n / 1024)} KB`;
  return `${(n / 1048576).toFixed(1).replace('.', ',')} MB`;
}
