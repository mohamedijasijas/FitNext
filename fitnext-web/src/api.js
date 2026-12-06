const origin = (import.meta.env.VITE_API_ORIGIN || '').replace(/\/$/, '');
export class ApiError extends Error {
  constructor(status, data) { super(data?.message || `Request failed (${status}).`); this.status = status; this.errors = data?.errors || {}; }
}
const cookie = () => {
  const value = document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='));
  return value ? decodeURIComponent(value.slice('XSRF-TOKEN='.length)) : '';
};
export async function csrf() {
  const r = await fetch(`${origin}/sanctum/csrf-cookie`, { credentials: 'include', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, referrer: window.location.origin + '/', referrerPolicy: 'origin' });
  if (!r.ok) throw new ApiError(r.status, { message: 'Could not start a secure session. Check the API connection and session settings.' });
}
export async function api(path, options = {}) {
  const { method = 'GET', body, signal, silentAuth = false } = options;
  const write = !['GET', 'HEAD'].includes(method);
  if (write && !cookie()) await csrf();
  async function send() {
    let r;
    try { r = await fetch(`${origin}/api/v1${path}`, { method, credentials: 'include', signal, referrer: window.location.origin + '/', referrerPolicy: 'origin', headers: {
      Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(write && cookie() ? { 'X-XSRF-TOKEN': cookie() } : {})
    }, ...(body !== undefined ? { body: JSON.stringify(body) } : {}) }); }
    catch (e) { if (e.name === 'AbortError') throw e; throw new Error('Cannot reach FitNext. Make sure the Laravel server is running, then retry.'); }
    return r;
  }
  let r = await send();
  if (r.status === 419 && write) { await csrf(); r = await send(); }
  const data = await r.json().catch(e => { if (e.name === 'AbortError') throw e; return { message: 'The API returned an unexpected response. Check the Laravel server.' }; });
  if (!r.ok) {
    if (r.status === 401 && !silentAuth) window.dispatchEvent(new Event('fitnext:expired'));
    if (r.status === 429) data.message = 'Too many attempts. Please wait a moment before trying again.';
    throw new ApiError(r.status, data);
  }
  return data;
}
