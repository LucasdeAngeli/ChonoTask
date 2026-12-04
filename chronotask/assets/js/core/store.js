// Estado global mínimo com pub/sub. Eventos: 'boot', 'task' (tarefa criada/alterada/removida), 'tree'.
const bus = new EventTarget();
export const state = { config: null, boot: null, userById: new Map() };

export const on = (type, fn) => { const h = (e) => fn(e.detail); bus.addEventListener(type, h); return () => bus.removeEventListener(type, h); };
export const emit = (type, detail) => bus.dispatchEvent(new CustomEvent(type, { detail }));

export function setBoot(boot) {
  state.boot = boot;
  state.userById = new Map(boot.team.map((u) => [u.id, u]));
  emit('boot', boot);
}
export const userName = (id) => state.userById.get(id)?.name || 'Usuário';
