import { toast } from './dom.js';

/** Avisa quando o servidor reagendou dependentes em cascata (resposta de PATCH/dependências). */
export function reportRescheduled(res) {
  const list = res?.rescheduled || [];
  if (!list.length) return;
  const names = list.slice(0, 3).map((t) => t.code).join(', ');
  toast(`${list.length} tarefa${list.length > 1 ? 's' : ''} dependente${list.length > 1 ? 's' : ''} reagendada${list.length > 1 ? 's' : ''} (${names}${list.length > 3 ? '…' : ''})`);
}
