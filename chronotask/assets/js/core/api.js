// Cliente REST. Nunca usa console.log; dados sensíveis só trafegam por fetch autenticado (cookie + X-WP-Nonce).
let cfg = { restUrl: '', nonce: '' };
export const setConfig = (c) => { cfg = c; };

export class ApiError extends Error {
  constructor(message, status, code) { super(message); this.status = status; this.code = code; }
}

async function request(method, path, { query, body, form } = {}) {
  const url = new URL(cfg.restUrl + path.replace(/^\//, ''), location.origin);
  for (const [k, v] of Object.entries(query || {})) if (v !== '' && v != null) url.searchParams.set(k, v);
  const res = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: { 'X-WP-Nonce': cfg.nonce, ...(body ? { 'Content-Type': 'application/json' } : {}) }, // com FormData o navegador define o boundary
    body: form || (body ? JSON.stringify(body) : undefined),
  });
  let data = null;
  try { data = await res.json(); } catch { /* corpo vazio */ }
  if (!res.ok) {
    if (res.status === 401 || (res.status === 403 && data?.code === 'rest_cookie_invalid_nonce')) {
      location.reload(); // sessão/nonce expirou: recarrega para renovar
    }
    throw new ApiError(data?.message || 'Erro inesperado. Tente novamente.', res.status, data?.code);
  }
  return data;
}

export const api = {
  get: (p, query) => request('GET', p, { query }),
  post: (p, body) => request('POST', p, { body }),
  patch: (p, body) => request('PATCH', p, { body }),
  del: (p, body) => request('DELETE', p, { body }),
  upload: (p, form) => request('POST', p, { form }),
};
