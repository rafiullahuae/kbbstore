/* Prices Updates, on the phone.                                     (Lane PRICES)

   The console's Prices Updates → Supplier prices, phone first: brand and platform chips, a Changed chip, a card
   per product with its picture, the cheapest accepted buy price, the change since the last report (▲ / ▼), the
   link to every site, and a bulk sheet (type the regular and sale price, or increase / decrease by % or AED, or mark out of stock) with Undo.

   ONE RULE. Nothing here decides anything: the report is the server's (App\Services\PriceWatch\Report), every
   price change goes through the admin product editor's own save (PriceActions), and Start check takes the same
   lock as the console. While a check runs, one small status GET every 2 s -- ONLY while this screen is open and
   the run is active; it stops when the run ends, on an error, or the moment another screen is shown. The bar's
   length is the server's percentage through data-sx (scaleX); nothing measures layout. Every value passes esc(). */
import { S, esc, api, $, th, top, back, toast, paint, errorBox, screen, onScreen, once, isFresh, landed, onReset, ln, times, skNote, sheet } from './core.js';

const CH = { gone: ['No longer available', 'bad'], up: ['Price up ▲', 'bad'], seller: ['Seller changed', 'warn'], back: ['Available again', 'info'], down: ['Price down ▼', 'good'] };
const RANK = { gone: 0, up: 1, seller: 2, back: 3, down: 4 };
const P = { d: null, brand: 'all', plat: 'all', changed: false, sel: {}, busy: false, timer: 0, undo: null };
onReset(() => { stopPoll(); Object.assign(P, { d: null, brand: 'all', plat: 'all', changed: false, sel: {}, busy: false, undo: null }); });

const aed = (f) => (f == null ? '—' : 'AED ' + (f % 100 === 0 ? (f / 100).toLocaleString('en-US') : (f / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })));
const can = () => !!(P.d && P.d.can_manage && S.me.can.prices_edit);
const label = (k) => { const p = P.d && P.d.platforms.find((x) => x.key === k); return p ? p.short : k; };
const shownPlats = () => (P.d ? P.d.platforms.map((p) => p.key).filter((k) => P.plat === 'all' || P.plat === k) : []);
const changesOf = (p) => { const ks = shownPlats(); return (p.changes || []).filter((c) => ks.indexOf(c.platform) >= 0); };
function best(p) {
  let b = null;
  shownPlats().forEach((k) => { const c = p.platforms[k]; if (c && c.buyable && (!b || c.price < b.price)) b = { k, price: c.price, c }; });
  return b;
}
const fmtWhen = (iso) => {
  if (!iso) return '';
  const d = new Date(String(iso).replace(' ', 'T') + (/[zZ]|[+-]\d\d:?\d\d$/.test(iso) ? '' : 'Z'));
  return isNaN(d) ? '' : d.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false, timeZone: S.tz || 'Asia/Dubai' });
};

/* ------------------------------------------------------------ the data */

export function fetchPrices(passive, force) {
  return once('prices', async () => {
    const g = S.gen;
    const r = await api('GET', 'prices', undefined, passive);
    if (g !== S.gen) return false;
    const host = onScreen('prices');
    if (!r.ok) {
      if (host && !P.d) paint($(':scope > .body', host), errorBox(r.data.message));
      else if (!passive) toast(r.data.message || 'Could not refresh the prices.', true);
      return false;
    }
    P.d = r.data;
    landed('prices');
    redraw();
    watch();
    return true;
  }, force);
}

/* poll ONLY while a run is active and this screen is open */
function stopPoll() { if (P.timer) { clearTimeout(P.timer); P.timer = 0; } }
function watch() {
  stopPoll();
  if (!P.d || !P.d.checks.active || !onScreen('prices')) return;
  P.timer = setTimeout(poll, 2000);
}
async function poll() {
  P.timer = 0;
  if (!onScreen('prices') || !P.d) return;
  let r;
  try { r = await api('GET', 'prices/status', undefined, true); } catch (e) { return; }
  if (!onScreen('prices') || !P.d) return;
  if (!r.ok) { toast(r.data.message || 'Lost touch with the check.', true); return; }
  const was = P.d.checks.active;
  P.d.checks.active = r.data.active;
  if (!r.data.active) {
    const l = r.data.last;
    toast(l && l.status === 'failed' ? (l.error || 'The check stopped.') : 'Check finished.', !!(l && l.status === 'failed'));
    if (was) { fetchPrices(false, true); return; }
  }
  const box = $('[data-pprog]', onScreen('prices'));
  if (box) { box.outerHTML = progress(); paint(onScreen('prices')); }
  watch();
}

/* ------------------------------------------------------------ drawing */

/* Noon and Amazon are read on the owner's Mac, which asks the shop once a minute whether Start was pressed */
function macSmall() {
  const m = P.d.checks.mac, r = P.d.checks.runner;
  if (!m || !m.key) return '<small class="pz-mac">Noon &amp; Amazon: Mac not set up yet</small>';
  if (r && (r.status === 'running' || r.status === 'queued')) return '<small class="pz-mac on">Noon &amp; Amazon: your Mac is working now</small>';
  if (m.waiting) return '<small class="pz-mac ' + (m.online ? 'on">Noon &amp; Amazon: your Mac starts within a minute' : 'off">Noon &amp; Amazon: waiting for your Mac to be open') + '</small>';
  return '<small class="pz-mac">Noon &amp; Amazon: Mac ready' + (m.seen_at ? ', seen ' + esc(fmtWhen(m.seen_at)) : '') + '</small>';
}

function progress() {
  const a = P.d.checks.active, l = P.d.checks.last;
  if (a) {
    return '<div class="card pz-prog" data-pprog role="status" aria-live="polite"><div class="pz-ph"><b>' + esc(a.message || 'A check is running.') + '</b><span class="pz-pct">' + (a.percent | 0) + '%</span></div>'
      + '<div class="bar pz-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + (a.percent | 0) + '"><i data-sx="' + ((a.percent | 0) / 100) + '"></i></div>'
      + '<small>' + (a.processed | 0) + ' of ' + (a.total | 0) + ' products' + (a.platform ? ' · reading ' + esc(a.platform) : '') + '</small>'
      + macSmall() + (can() ? '<button type="button" class="btn sec wide" disabled aria-disabled="true">Check in progress…</button>' : '') + '</div>';
  }
  return '<div class="card pz-prog" data-pprog><div class="pz-ph"><div><b>' + (l ? 'Report ' + esc(fmtWhen(l.finished_at)) : 'No report yet') + '</b>'
    + '<small>' + (P.d.checks.next_at ? 'Next check ' + esc(fmtWhen(P.d.checks.next_at)) : 'Automatic checks are off') + '</small>' + macSmall() + '</div>'
    + (can() ? '<button type="button" class="btn pri" data-prun>Start check</button>' : '') + '</div></div>';
}

function chipRow(aria, key, opts) {
  return '<div class="chips" role="group" aria-label="' + aria + '">' + opts.map((o) => '<button type="button" data-pf="' + key + '" data-v="' + esc(o[0]) + '"' + (String(P[key]) === String(o[0]) ? ' class="on" aria-pressed="true"' : ' aria-pressed="false"') + '>' + esc(o[1]) + (o[2] != null ? '<span>' + o[2] + '</span>' : '') + '</button>').join('') + '</div>';
}

function card(p) {
  const cs = changesOf(p), b = best(p), sel = !!P.sel[p.id];
  const m = b && p.selling ? p.selling - b.price : null, pct = m !== null ? Math.round(m / p.selling * 1000) / 10 : null;
  let prev = '';
  if (b && b.c.prev_price != null && b.c.prev_buyable) {
    const d = b.price - b.c.prev_price;
    prev = d === 0 ? '<small class="pz-pv">Last report: same price</small>' : '<small class="pz-pv ' + (d > 0 ? 'up' : 'dn') + '">Last report ' + esc(aed(b.c.prev_price)) + ' ' + (d > 0 ? '▲ +' : '▼ −') + esc(aed(Math.abs(d)).replace('AED ', '')) + '</small>';
  } else if (b && P.d.checks.previous_at && b.c.prev_state) prev = '<small class="pz-pv up">Last report: not available → now available</small>';
  const links = shownPlats().map((k) => {
    const c = p.platforms[k] || {};
    if (!c.link) return '<span class="pz-l x">' + esc(label(k)) + ' —</span>';
    const t = c.state === 'found' && c.price != null ? (c.buyable ? (c.price / 100).toFixed(c.price % 100 ? 2 : 0) : (c.in_stock === false ? 'out' : (c.eligible ? '—' : 'other seller'))) : (c.state === 'pending' ? 'pending' : 'not listed');
    // a suggested page is not yet trusted: it never sets the buy price and is labelled until it is confirmed
    return '<a class="pz-l' + (c.confirmed === false ? ' sug' : '') + '" href="' + esc(c.link) + '" target="_blank" rel="noopener noreferrer"' + (c.match ? ' title="' + esc(c.match) + '"' : '') + '>' + esc(label(k)) + ' ' + esc(c.confirmed === false ? 'suggested, check' : (c.learned ? t + ' · auto-matched' : t)) + ' ↗</a>';
  }).join('');
  return '<article class="card pz-card' + (sel ? ' on' : '') + (cs.length ? ' pz-' + cs[0].type : '') + '">'
    + (can() ? '<label class="pz-cb"><input type="checkbox" data-psel="' + p.id + '"' + (sel ? ' checked' : '') + ' aria-label="Select ' + esc(p.name) + '"></label>' : '')
    + '<div class="pz-top">' + th(p.thumb, 'pz-th') + '<div class="pz-m"><a class="pz-n" href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.name) + '</a>'
    + (p.is_new && P.d.checks.previous_at ? '<span class="pz-tag" title="Not in the report before">New</span>' : '')
    + '<div class="pz-row"><span>You sell <b>' + esc(aed(p.selling)) + '</b></span>' + (b ? '<span>Buy <b>' + esc(aed(b.price)) + '</b></span>' : '<span class="pz-tag">' + (p.stock_status === 'outofstock' ? 'Out of stock here' : 'Not found') + '</span>') + '</div>'
    + (b ? '<div class="pz-row"><small>Sold by ' + esc(b.c.seller || label(b.k)) + '</small><b class="pz-mg ' + (m < 0 ? 'neg' : (pct < 15 ? 'lo' : 'ok')) + '">' + esc(aed(m)) + ' <small>' + pct + '%</small></b></div>' : '')
    + prev
    + cs.map((c) => '<span class="pz-chg t-' + CH[c.type][1] + '">' + CH[c.type][0] + ' · ' + esc(label(c.platform)) + '</span>').join('') + '</div></div>'
    + '<div class="pz-ls">' + links + '</div></article>';
}

function paintPrices() {
  const host = onScreen('prices');
  if (!host || !P.d) return;
  const all = P.d.products || [];
  const brands = {};
  all.forEach((p) => { if (p.brand_id != null) brands[p.brand_id] = p.brand; });
  const inBrand = (p) => P.brand === 'all' || String(p.brand_id) === String(P.brand);
  const changed = all.filter((p) => changesOf(p).length).length;
  const rows = all.filter((p) => inBrand(p) && (!P.changed || changesOf(p).length));
  rows.sort((a, b) => (P.changed ? (RANK[changesOf(a)[0].type] - RANK[changesOf(b)[0].type]) : 0) || a.brand.localeCompare(b.brand) || a.name.localeCompare(b.name));
  let list = '', cur = null;
  rows.forEach((p) => { if (!P.changed && p.brand !== cur) { cur = p.brand; list += '<p class="pz-brand">' + esc(cur || 'No brand') + '</p>'; } list += card(p); });
  const nsel = Object.keys(P.sel).length;
  const l = P.d.checks.last;
  const sub = (l ? 'Report ' + fmtWhen(l.finished_at) : 'No report yet') + (P.d.checks.previous_at ? ' · ' + changed + ' changed since ' + fmtWhen(P.d.checks.previous_at) : '');
  screen(host, 'prices', 0, top('Prices Updates', esc(sub), back('#/more')),
    progress()
    + chipRow('Show', 'changed', [[false, 'All', all.length], [true, 'Changed', changed]])
    + chipRow('Brand', 'brand', [['all', 'All brands', null]].concat(Object.keys(brands).sort((a, b) => brands[a].localeCompare(brands[b])).map((id) => [id, brands[id], all.filter((p) => String(p.brand_id) === id).length])))
    + chipRow('Platform', 'plat', [['all', 'All platforms', null]].concat(P.d.platforms.map((p) => [p.key, p.short, null])))
    + (P.undo ? '<div class="card pz-undo"><span>' + esc(P.undo.text) + '</span>' + (P.undo.batch ? '<button type="button" class="btn sec" data-pundo="' + esc(P.undo.batch) + '">Undo</button>' : '') + '</div>' : '')
    + (list || '<div class="card empty">' + (P.changed ? 'Nothing changed since the last report.' : 'No products are being checked. Add brands in the admin: Prices Updates → Settings.') + '</div>')
    + (can() && nsel ? '<div class="pz-fab"><button type="button" class="btn pri wide" data-pbulk>Change ' + nsel + ' selected</button></div>' : ''));
}

function redraw() { if (onScreen('prices')) paintPrices(); }

export async function renderPrices(v) {
  v.className = 'view single';
  if (P.d) { screen(v, 'prices', 0, '', ''); paintPrices(); watch(); if (!isFresh('prices')) fetchPrices(); return; }
  screen(v, 'prices', 0, top('Prices Updates', 'Syncing…', back('#/more')),
    skNote + '<div class="card">' + ln(60) + ln(40, 'k-sm') + '</div>' + times(4, () => '<div class="card">' + ln(70) + ln(50, 'k-sm') + ln(35, 'k-sm') + '</div>'), true);
  await fetchPrices();
}

/* ------------------------------------------------------------ actions */

/* The sheet asks first: type the prices (the default, 16 Dec 2026), a formula, or stock. */
function bulkSheet() {
  const ids = Object.keys(P.sel).map(Number), L = P.d.limits;
  const st = { kind: 'manual', op: 'increase', mode: 'pct', target: 'selling', rounding: 'whole' };
  const fa = (f) => (f == null || f <= 0 ? '' : (f % 100 === 0 ? String(f / 100) : (f / 100).toFixed(2)));
  const byId = {}; (P.d.products || []).forEach((p) => { byId[p.id] = p; });
  const typed = {};
  ids.forEach((id) => { const p = byId[id]; if (p && !p.variable) typed[id] = { regular: fa(p.price), sale: p.sale_price > 0 && p.sale_price < p.price ? fa(p.sale_price) : '' }; });
  const seg = (k, opts) => '<div class="chips pz-seg" role="group">' + opts.map((o) => '<button type="button" data-bs="' + k + '" data-v="' + o[0] + '"' + (st[k] === o[0] ? ' class="on"' : '') + '>' + o[1] + '</button>').join('') + '</div>';
  const manual = () => '<div class="pz-man">' + ids.map((id) => {
    const p = byId[id]; if (!p) return '';
    if (!typed[id]) return '<div class="pz-mr"><b>' + esc(p.name) + '</b><small>Has options: change each option in the product editor.</small></div>';
    return '<div class="pz-mr"><b>' + esc(p.name) + '</b><div class="pz-mi"><label>Regular AED<input type="text" inputmode="decimal" data-bt="' + id + ':regular" value="' + esc(typed[id].regular) + '"></label>'
      + '<label>Sale AED<input type="text" inputmode="decimal" data-bt="' + id + ':sale" value="' + esc(typed[id].sale) + '" placeholder="none"></label></div></div>';
  }).join('') + '</div>';
  const body = () => '<div class="pz-sheet"><p class="pz-sh">' + ids.length + ' product' + (ids.length === 1 ? '' : 's') + '</p>'
    + seg('kind', [['manual', 'Type prices'], ['formula', 'Formula'], ['stock', 'Out of stock']])
    + (st.kind === 'manual' ? manual() : st.kind === 'stock' ? '' : seg('op', [['increase', 'Increase'], ['decrease', 'Decrease']]) + seg('mode', [['pct', '%'], ['aed', 'AED']])
      + '<input type="number" inputmode="decimal" min="0" step="0.5" max="' + (st.mode === 'pct' ? L.pct : L.aed) + '" data-bv placeholder="' + (st.mode === 'pct' ? 'e.g. 5' : 'e.g. 10') + '" aria-label="Amount">'
      + seg('target', [['selling', 'Selling price'], ['both', 'Regular + sale']]) + seg('rounding', [['whole', 'Whole AED'], ['nine', 'End in 9']]))
    + '<button type="button" class="btn pri wide" data-bgo>' + (st.kind === 'manual' ? 'Save prices' : 'Apply') + '</button><small>Saved through the product editor. You can undo it afterwards.</small></div>';
  sheet('Change prices', body(), (panel, close) => {
    panel.addEventListener('input', (e) => { const t = e.target.closest('[data-bt]'); if (t) { const x = t.getAttribute('data-bt').split(':'); typed[x[0]][x[1]] = t.value; } });
    panel.addEventListener('click', async (e) => {
      const b = e.target.closest('[data-bs]');
      if (b) { const keep = ($('[data-bv]', panel) || {}).value || ''; st[b.getAttribute('data-bs')] = b.getAttribute('data-v'); $('.pz-sheet', panel).outerHTML = body(); const v = $('[data-bv]', panel); if (v) v.value = keep; return; }
      if (!e.target.closest('[data-bgo]')) return;
      if (st.kind === 'manual') {
        if (!Object.keys(typed).length) { toast('Nothing to type a price for.', true); return; }
        close();
        await act({ op: 'set', prices: typed, ids });
        return;
      }
      if (st.kind === 'stock') { close(); await act({ op: 'out_of_stock', ids }); return; }
      const v = parseFloat(($('[data-bv]', panel) || {}).value || '');
      if (!(v > 0)) { toast('Enter the amount first.', true); return; }
      close();
      await act({ op: st.op, mode: st.mode, target: st.target, rounding: st.rounding, value: v, ids });
    });
  });
}

async function act(body) {
  if (P.busy) return;
  P.busy = true;
  try {
    const r = await api('POST', 'prices/actions', body);
    const d = r.data || {};
    P.undo = { text: (d.message || 'Nothing was changed.') + (d.skipped && d.skipped.length ? ' Skipped: ' + d.skipped.slice(0, 3).map((s) => s.name + ' (' + s.why + ')').join('; ') : ''), batch: d.batch || null };
    if (d.ok) P.sel = {};
    toast(d.message || 'Nothing was changed.', !d.ok);
  } finally { P.busy = false; }
  await fetchPrices(false, true);
}

export async function pricesClick(e) {
  const t = e.target;
  const f = t.closest('[data-pf]');
  if (f) {
    const k = f.getAttribute('data-pf'), v = f.getAttribute('data-v');
    P[k] = k === 'changed' ? v === 'true' : v;
    paintPrices();
    return true;
  }
  const s = t.closest('[data-psel]');
  if (s) { const id = s.getAttribute('data-psel'); if (s.checked) P.sel[id] = true; else delete P.sel[id]; paintPrices(); return true; }
  if (t.closest('[data-pbulk]')) { bulkSheet(); return true; }
  const u = t.closest('[data-pundo]');
  if (u) {
    const r = await api('POST', 'prices/actions/' + encodeURIComponent(u.getAttribute('data-pundo')) + '/undo', {});
    P.undo = { text: (r.data && r.data.message) || 'Not undone.', batch: null };
    toast(P.undo.text, !r.ok);
    await fetchPrices(false, true);
    return true;
  }
  if (t.closest('[data-prun]')) {
    const r = await api('POST', 'prices/run', {});
    if (r.data && r.data.check) P.d.checks.active = r.data.check;
    toast((r.data && r.data.message) || 'The check did not start.', !r.ok);
    paintPrices();
    watch();
    return true;
  }
  return false;
}

export function leavePrices() { stopPoll(); }
