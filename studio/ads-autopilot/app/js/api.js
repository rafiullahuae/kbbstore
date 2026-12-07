// Engine API: per-launch token from /api/info, sent as X-KAA; the selected ad
// account goes as X-KAA-Account (SSE: ?t=&account=). 127.0.0.1 only.
let token = '';
// APP_API_LEVEL: the engine API this app needs (engine/main.go apiLevel). An older engine still running after the
// folder was replaced serves THIS app from disk but lacks its endpoints: the page refuses to run on it (staleEngine).
export const APP_API_LEVEL = 2;
// staleEngine: why this engine cannot run this app, or '' -- too old an API, or the app folder holds another version
// than the one the engine started with (the folder was replaced while it ran)
export const staleEngine = (info) => (!info || !(info.apiLevel >= APP_API_LEVEL) ? 'api' : info.folderVersion && info.version && info.folderVersion !== info.version ? 'version' : '');
let account = '';

export async function boot() {
  const r = await fetch('/api/info', { cache: 'no-store' });
  if (!r.ok) throw new Error('engine not answering');
  const info = await r.json();
  token = info.token;
  return info;
}

export function setAccount(id) { account = id || ''; }
export function getAccount() { return account; }
export const getToken = () => token; // this engine start's token (Settings → Updates watches it change)

// readTimeout: how long a read (GET) may take before it is an error the screen shows with Try again. Every read is
// served from the engine's memory or disk (< 5 ms measured during a 293 s cycle), so 15 s means the browser never
// sent it (7 Dec 2026: six open tabs' streams filled the browser's 6 connections and every screen spun for good).
// A write (a cycle, an approve) may wait on Meta by design, so it has none unless it names opts.timeout.
export const readTimeout = () => window.__kaaReadTimeout || 15000;
export async function api(path, opts = {}) {
  const headers = Object.assign({ 'X-KAA': token }, opts.headers || {});
  if (opts.account) headers['X-KAA-Account'] = opts.account; else if (account && !opts.noAccount) headers['X-KAA-Account'] = account;
  let body = opts.body;
  if (body && !(body instanceof Blob) && !(body instanceof ArrayBuffer) && typeof body !== 'string') {
    body = JSON.stringify(body);
    headers['content-type'] = 'application/json';
  }
  const method = opts.method || 'GET';
  const ms = opts.timeout || (method === 'GET' ? readTimeout() : 0);
  let r, data;
  try {
    r = await fetch(path, { method, headers, body, cache: 'no-store', signal: ms ? AbortSignal.timeout(ms) : undefined });
    const ct = r.headers.get('content-type') || '';
    data = ct.includes('json') ? await r.json() : await r.text();
  } catch (x) {
    if (x && (x.name === 'TimeoutError' || x.name === 'AbortError')) {
      const e = new Error(`The engine did not answer in ${Math.round(ms / 1000)} s. Press Try again; if it keeps happening, close the other KBB Ads Autopilot tabs.`);
      e.timeout = true;
      throw e;
    }
    throw x;
  }
  if (!r.ok) {
    const e = new Error((data && data.error) || `HTTP ${r.status}`);
    e.status = r.status;
    throw e;
  }
  return data;
}

// Server-sent events with automatic reconnect (EventSource does it itself).
export function events(onEvent) {
  const es = new EventSource(`/api/events?t=${encodeURIComponent(token)}`);
  for (const t of ['hello', 'heartbeat', 'connections', 'cycle.start', 'cycle.end', 'action.execution', 'action.safety', 'action.kill', 'action.alert', 'alert', 'metrics.updated', 'research.updated', 'backfill.progress', 'creation', 'render.request', 'update', 'warmup', 'dailyplan', 'watch', 'claudecode', 'live', 'superseded']) {
    es.addEventListener(t, (ev) => { let d = {}; try { d = JSON.parse(ev.data || '{}'); } catch {} onEvent(t, d); });
  }
  es.onerror = () => onEvent('disconnected', {});
  return es;
}

// Same-origin product photos (canvas stays untainted so it can export PNG).
export const img = (u) => `/api/brain/x/img?u=${encodeURIComponent(u)}`;
// The engine wants the token in a header (only the SSE stream takes ?t=), so
// images behind /api are fetched with it and shown from a blob: URL (cached).
const blobs = new Map();
export function blobURL(path) {
  if (!blobs.has(path)) blobs.set(path, fetch(path, { headers: { 'X-KAA': token, 'X-KAA-Account': account }, signal: AbortSignal.timeout(readTimeout()) }).then((r) => (r.ok ? r.blob() : null)).then((b) => (b ? URL.createObjectURL(b) : '')).catch(() => { blobs.delete(path); return ''; }));
  return blobs.get(path);
}
// <img data-src="/api/..."> -> real src, after a render
export function hydrate(root) {
  for (const im of root.querySelectorAll('img[data-src]')) { const p = im.dataset.src; im.removeAttribute('data-src'); blobURL(p).then((u) => { if (u) im.src = u; }); }
}
// NDJSON stream (Create with Claude, render jobs): each line is handed to onLine as it arrives.
export async function apiStream(path, body, onLine, opts = {}) {
  const headers = { 'X-KAA': token, 'content-type': 'application/json' };
  if (opts.account || account) headers['X-KAA-Account'] = opts.account || account;
  const r = await fetch(path, { method: 'POST', headers, body: JSON.stringify(body), cache: 'no-store', signal: opts.signal });
  if (!r.ok) { let m = `HTTP ${r.status}`; try { m = (await r.json()).error || m; } catch {} throw new Error(m); }
  const rd = r.body.getReader(), dec = new TextDecoder();
  let buf = '', last = null;
  for (;;) {
    const { value, done } = await rd.read();
    if (done) break;
    buf += dec.decode(value, { stream: true });
    let i;
    while ((i = buf.indexOf('\n')) >= 0) {
      const ln = buf.slice(0, i).trim(); buf = buf.slice(i + 1);
      if (!ln) continue;
      try { last = JSON.parse(ln); } catch { continue; }
      onLine(last);
    }
  }
  return last;
}
export const authed = (u) => u + (u.includes('?') ? '&' : '?') + `t=${encodeURIComponent(token)}&account=${encodeURIComponent(account)}`;
