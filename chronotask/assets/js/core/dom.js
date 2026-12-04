// Helper de DOM sem innerHTML: strings viram nós de texto (à prova de XSS).
export function h(tag, props = {}, ...children) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(props || {})) {
    if (v === false || v == null) continue;
    if (k === 'class') el.className = v;
    else if (k === 'dataset') Object.assign(el.dataset, v);
    else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2).toLowerCase(), v);
    else if (k === 'value') el.value = v;
    else if (k === 'checked' || k === 'disabled' || k === 'selected' || k === 'readOnly') el[k] = !!v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  append(el, children);
  return el;
}

function append(el, children) {
  for (const c of children.flat(Infinity)) {
    if (c == null || c === false) continue;
    el.append(c instanceof Node ? c : document.createTextNode(String(c)));
  }
}

export const icon = (name, cls = '') => h('span', { class: `material-symbols-outlined ${cls}`, 'aria-hidden': 'true' }, name);

export function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); return el; }

export function debounce(fn, ms) {
  let t;
  const wrapped = (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
  wrapped.flush = (...a) => { clearTimeout(t); fn(...a); };
  return wrapped;
}

export function toast(msg, kind = 'info') {
  const host = document.getElementById('ct-toasts') || document.body.appendChild(h('div', { id: 'ct-toasts', class: 'fixed bottom-4 right-4 z-[100] flex flex-col gap-2' }));
  const t = h('div', { class: `rounded-lg px-4 py-2 text-sm shadow-lg ${kind === 'error' ? 'bg-error text-on-primary' : 'bg-on-surface text-surface'}`, role: 'status' }, msg);
  host.append(t);
  setTimeout(() => leave(t), 4000);
}

/** Remove um elemento com animação de saída (classe .ct-leave); cai para remoção imediata se não houver animação. */
export function leave(el) {
  if (!el || !el.isConnected || el.classList.contains('ct-leave')) return;
  el.classList.add('ct-leave');
  if (el.contains(document.activeElement)) document.activeElement.blur(); // foco volta ao documento já (atalhos de tecla voltam a funcionar)
  el.setAttribute('inert', '');
  setTimeout(() => el.remove(), 180);
}

/** Modal simples com formulário. fields: [{name,label,type,options,required,value}] */
export function formModal({ title, fields, submitLabel = 'Salvar', onSubmit }) {
  const form = h('form', { class: 'space-y-3' },
    fields.map((f) => h('label', { class: 'block text-sm' },
      h('span', { class: 'mb-1 block font-medium text-on-surface-variant' }, f.label),
      f.type === 'select'
        ? h('select', { name: f.name, class: 'ct-input', required: !!f.required }, f.options.map((o) => h('option', { value: o.value, selected: String(o.value) === String(f.value ?? '') }, o.label)))
        : h('input', { name: f.name, type: f.type || 'text', class: 'ct-input', required: !!f.required, value: f.value ?? '', maxlength: f.maxlength || 255, autocomplete: 'off' }),
    )),
    h('div', { class: 'flex justify-end gap-2 pt-2' },
      h('button', { type: 'button', class: 'ct-btn-secondary', onclick: () => close() }, 'Cancelar'),
      h('button', { type: 'submit', class: 'ct-btn-primary' }, submitLabel)),
  );
  const overlay = h('div', { class: 'fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4', onclick: (e) => e.target === overlay && close() },
    h('div', { class: 'w-full max-w-md rounded-2xl bg-surface-container-lowest p-6 shadow-xl', role: 'dialog', 'aria-modal': 'true' },
      h('h2', { class: 'mb-4 font-headline text-lg font-bold' }, title), form));
  function close() { leave(overlay); document.removeEventListener('keydown', onKey); }
  function onKey(e) { if (e.key === 'Escape') close(); }
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('[type=submit]'); btn.disabled = true; btn.classList.add('is-loading');
    try { await onSubmit(Object.fromEntries(new FormData(form))); close(); } catch (err) { toast(err.message, 'error'); btn.disabled = false; btn.classList.remove('is-loading'); }
  });
  document.addEventListener('keydown', onKey);
  document.body.append(overlay);
  form.querySelector('input,select')?.focus();
}
