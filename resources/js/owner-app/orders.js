/*
 * Orders (screens 07–09 and the tablet split view) — Petal.
 *
 * Grouped Today / Yesterday / Earlier, status chips with counts, search that
 * waits for a pause in typing, bulk selection (long-press a row, tap a
 * customer's initials, or "Select" in the header; Lane ORD),
 * and the order itself: products, payment with Tabby/Tamara instalments,
 * shipping, customer, attribution and the notes timeline.
 *
 * Every write goes to the server, which runs the ADMIN's own action — the
 * same emails, the same stock, the same order notes.
 */
import { S, fn, esc, api, $, $$, ic, av, th, pill, stWord, top, back, toast, sheet, busy, debounce, paint, errorBox, day, time, when, year, isTablet,
  screen, onScreen, mark, once, landed, isFresh, onReset, merge, ln, blk, times, skChips, skNote } from './core.js';

const L = { q: '', status: '', emirate: '', emirates: null, from: '', to: '', payment: '', rows: [], next: null, counts: {}, payments: [], emails: {}, today: '', yesterday: '', sel: new Set(), mode: false, loaded: false, at: null, paged: false, lastQ: '', cur: 0, top: 0, back: null, flash: 0 };
let O = null;
onReset(() => { Object.assign(L, { rows: [], next: null, counts: {}, emirates: null, payments: [], emails: {}, mode: false, loaded: false, at: null, paged: false, lastQ: '', cur: 0, top: 0, back: null, flash: 0 }); L.sel.clear(); O = null; });

/*
 * WHERE HE LEFT THE LIST (owner, 1 November: "when we open any order and come
 * back to list it went to top ... we have 100s of orders"). The list is one
 * scroller, its .body; renderOrders() repaints the shell, so a fresh .body
 * starts at 0. Its scrollTop is kept when an order is opened from the list
 * (L.top) and written back after the list is painted again (L.back) -- one
 * read and one write of that one element's scrollTop, nothing measured. The
 * pages "Show more" opened stay in L.rows, so the row he was on is still
 * there to come back to.
 *
 * Two things would move it anyway. Rows wear content-visibility:auto, so rows
 * never drawn since the repaint count at a 70px estimate rather than the
 * height he scrolled past -- about 2px a row, 45px at row 20, more the deeper
 * he was. For the one write the scroller carries .cv-all (every row drawn
 * for real), dropped two frames later, once each row's real height is
 * remembered. And a silent refresh that lands with the same rows does not
 * repaint them (the list's markup is compared with what is on screen), so
 * the remembered heights stay; changed rows repaint as they always did.
 */
const listBody = (view) => $(':scope > .body', $('[data-pl]', view) || view);

/* Selection mode (Lane ORD): on while anything is ticked, and also straight
   after "Select" with nothing ticked yet. */
const selecting = () => L.mode || L.sel.size > 0;
const SETTABLE = ['pending', 'processing', 'onhold', 'shipped', 'completed', 'cancelled'];
const appEl = () => document.getElementById('oa-app');

export const ordersState = () => L;

function query(extra) {
  const p = new URLSearchParams();
  [['q', L.q], ['status', L.status], ['emirate', L.emirate], ['from', L.from], ['to', L.to], ['payment', L.payment]].forEach(([k, v]) => { if (v) p.set(k, v); });
  if (extra) Object.keys(extra).forEach((k) => p.set(k, extra[k]));
  const s = p.toString();
  return 'orders' + (s ? '?' + s : '');
}

/* --------------------------------------------------------------- routing */

/*
 * Held and fresh: the list (and the open order) are drawn at once from
 * memory and refreshed silently. Otherwise grey bars in their shape until the
 * request lands. Either way one request per list and per order.
 */
export async function renderOrders(view, id) {
  const held = L.loaded && isFresh('orders');
  if (isTablet()) {
    const pd = $('[data-pd]', view);
    if (pd && L.loaded && held) {                 // the split is up and fresh: only the right pane changes
      markCur(view, id);
      if (id) await loadDetail(pd, id, true);
      return;
    }
    view.className = 'view';
    const was = view.getAttribute('data-scr') === 'orders' && listBody(view);
    L.back = was ? was.scrollTop : null;
    paint(view, '<div class="split"><div class="pane-l" data-pl>' + listShell(held) + '</div><div class="pane-d" data-pd></div></div>');
    mark(view, 'orders', 0, !held);
    wireSearch(view);
    const pane = $('[data-pd]', view);
    if (held) paintList(view);
    const first = id || (held && L.rows[0] && L.rows[0].id);
    if (first) {
      markCur(view, first);
      await Promise.all([fetchOrders(), loadDetail(pane, first, true)]);
      return;
    }
    screen(pane, 'order', 0, top('Order', '', '', '', 'nosync'), orderSkel(), true);
    await fetchOrders();
    const f = L.rows[0] && L.rows[0].id;
    markCur(view, f);
    if (f) await loadDetail(pane, f, true);
    else screen(pane, 'order', 0, top('Orders', '', '', '', 'nosync'), '<div class="card empty">No orders yet.</div>');
    return;
  }
  view.className = 'view single';
  const scr = view.getAttribute('data-scr'), sc = listBody(view);
  if (id) {
    // Leaving the list for an order: remember where it was, and which row.
    if (scr === 'orders' && sc) L.top = sc.scrollTop;
    L.flash = +id || 0;
    await loadDetail(view, id, false);
    return;
  }
  // Back from an order (Back, browser back): where he was. The same list
  // drawn again (Sync now): where it is. Anywhere else: the top.
  L.back = scr === 'order' ? L.top : (scr === 'orders' && sc ? sc.scrollTop : null);
  if (scr !== 'order') L.flash = 0;
  L.cur = 0;                                    // the tablet's mark; the phone lights its row once (L.flash)
  paint(view, listShell(held));
  mark(view, 'orders', 0, !held);
  wireSearch(view);
  if (held) paintList(view);
  await fetchOrders();
}

function markCur(view, id) {
  L.cur = +id || 0;
  $$('.row.ord', view).forEach((r) => r.classList.toggle('cur', +r.getAttribute('data-o') === L.cur));
}

/* ------------------------------------------------------------------ list */

const selHdr = () => '<header class="top selhdr"><button class="ib plain" type="button" data-act="selnone" aria-label="Clear selection">' + ic('x') + '</button><div class="tt"><h3><span data-count>0</span> selected</h3></div><button class="tbtn" type="button" data-act="selall">Select all</button></header>';
const bulkBar = () => '<div class="bulk" role="region" aria-label="Bulk actions"><div class="bulk-h"><span><b data-count>0</b> selected</span><button type="button" data-act="selnone">Cancel</button></div><div class="bulk-a">'
  + '<button type="button" data-act="bulk" data-v="processing">' + ic('refresh') + 'Processing</button><button type="button" data-act="bulk" data-v="completed">' + ic('check') + 'Complete</button>'
  + '<button type="button" data-act="bulk" data-v="onhold">' + ic('clock') + 'On hold</button><button type="button" data-act="bulk-more">' + ic('dots') + 'Set status…</button></div></div>';

/* "Select" in the header: selection mode without a long-press. */
const selBtn = () => '<button class="tbtn" type="button" data-act="selmode">Select</button>';

function listShell(held) {
  return selHdr() + top('Orders', '<span data-sub>' + (held ? '' : 'Syncing…') + '</span>', '', selBtn(), 'norm')
    + '<div class="body"><label class="search">' + ic('search', 's') + '<input type="search" data-search placeholder="Search orders, names, products" aria-label="Search orders" value="' + esc(L.q) + '" enterkeyhint="search"><kbd>/</kbd></label>'
    + '<div class="chips" role="group" aria-label="Filter by status" data-chips>' + (held ? '' : skChips(5)) + '</div>'
    + '<div class="chips dr" role="group" aria-label="Filter by date" data-dchips' + (fn('date_chips') ? '>' + dateChips() : ' hidden>') + '</div>'
    + '<div class="chips" role="group" aria-label="Orders by emirate" data-emchips hidden></div><div data-list>' + (held ? '' : listSkel()) + '</div></div>' + bulkBar();
}

/* Grey bars shaped like the list: a day heading and order rows (initials,
   number and name, date line, total and status pill). */
const listSkel = () => skNote + '<div class="og"><div class="gh">' + ln(15, 'k-h') + '</div><div class="list">'
  + times(6, () => '<div class="row ord">' + blk('av') + '<div class="rm">' + ln(55) + ln(40, 'k-sm') + '</div><div class="re">' + ln(0, 'k-amt') + blk('k-pill') + '</div></div>') + '</div></div>';

/* …and the order: name and status, products, payment. */
const orderSkel = () => skNote + '<div class="od-sum">' + ln(55, 'k-nm') + '<div class="ln">' + blk('k-pill') + ln(35, 'k-sm') + '</div></div>'
  + '<section class="card"><h4 class="sh">' + ln(25, 'k-h') + '</h4>' + times(2, () => '<div class="row">' + blk('th') + '<div class="rm">' + ln(70) + ln(45, 'k-sm') + '</div><div class="re">' + ln(0, 'k-amt') + '</div></div>') + '</section>'
  + '<section class="card"><h4 class="sh">' + ln(20, 'k-h') + '</h4>' + times(4, () => '<div class="kv">' + ln(30) + ln(0, 'k-amt') + '</div>') + '</section>';

/*
 * DATE CHIPS (owner, 1 November: "filter by today, yesterday, last 7 days and
 * custom date range"). They set the list's own from / to -- the same two the
 * Filters sheet sets and the server already reads in the SHOP's time zone, for
 * the rows AND the status-chip counts in its one GROUP BY. So no new request:
 * a tap is the list's ordinary call with from= and to=. "Today" is the
 * server's today (L.today), the phone's clock only before the first answer.
 * Which chip is lit is read from from / to, so dates picked in Filters light
 * the right one. Tapping the lit chip clears the dates; Custom opens a sheet.
 */
const ymd = (d) => new Intl.DateTimeFormat('en-CA', { timeZone: S.tz || undefined, year: 'numeric', month: '2-digit', day: '2-digit' }).format(d);
const isDay = (v) => /^\d{4}-\d{2}-\d{2}$/.test(v || '');
export function shiftDay(day, n) {
  const d = new Date(day + 'T12:00:00Z');
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}
export function dateRange(k, today) {
  if (k === 'today') return [today, today];
  if (k === 'yday') { const y = shiftDay(today, -1); return [y, y]; }
  if (k === '7d') return [shiftDay(today, -6), today];
  return ['', ''];
}
const todayKey = () => (isDay(L.today) ? L.today : ymd(new Date()));
function activeRange() {
  if (!L.from && !L.to) return '';
  const t = todayKey();
  for (const k of ['today', 'yday', '7d']) { const [f, x] = dateRange(k, t); if (L.from === f && L.to === x) return k; }
  return 'custom';
}
const short = (v) => (isDay(v) ? new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', day: 'numeric', month: 'short' }).format(new Date(v + 'T12:00:00Z')) : '…');
function dateChips() {
  const on = activeRange();
  const label = on === 'custom' ? (L.from === L.to ? short(L.from) : short(L.from) + ' – ' + short(L.to)) : 'Custom';
  return [['today', 'Today'], ['yday', 'Yesterday'], ['7d', 'Last 7 days'], ['custom', label]]
    .map(([k, l]) => '<button type="button" data-dr="' + k + '"' + (on === k ? ' class="on" aria-pressed="true"' : ' aria-pressed="false"') + '>' + (k === 'custom' ? ic('clock', 's') + ' ' : '') + esc(l) + '</button>').join('');
}

function customSheet(view) {
  const t = todayKey();
  sheet('Custom dates', '<div class="g-dates"><label class="fld"><span>From</span><span class="inp"><input type="date" name="from" max="' + t + '" value="' + esc(L.from) + '"></span></label>'
    + '<label class="fld"><span>To</span><span class="inp"><input type="date" name="to" max="' + t + '" value="' + esc(L.to) + '"></span></label></div>'
    + '<p class="alert" data-err hidden></p>'
    + '<div class="btns dr-btns"><button class="btn sec" type="button" data-clear>Clear</button><button class="btn pri" type="button" data-apply>Show orders</button></div>', (panel, close) => {
    panel.addEventListener('click', (e) => {
      if (e.target.closest('[data-clear]')) { L.from = L.to = ''; }
      else if (e.target.closest('[data-apply]')) {
        let f = panel.querySelector('[name=from]').value, x = panel.querySelector('[name=to]').value;
        if (!isDay(f) && !isDay(x)) { const er = $('[data-err]', panel); er.hidden = false; er.textContent = 'Pick a date.'; return; }
        if (!isDay(f)) f = x;
        if (!isDay(x)) x = f;
        if (f > x) { const s = f; f = x; x = s; }
        L.from = f; L.to = x;
      } else return;
      close();
      loadList(view);
    });
  });
}

function wireSearch(view) {
  const input = $('[data-search]', view);
  if (!input) return;
  input.addEventListener('input', debounce(() => { L.q = input.value.trim(); loadList(view); }, 300));
}

/**
 * The list's one request for the current filters. Joins one already in the
 * air for the same filters; `force` starts afresh (after a write or a new
 * filter). Lands into the list if it is on screen — never under a finger
 * mid-selection. A newer first page keeps the pages he had already opened.
 */
export function fetchOrders(passive, force) {
  const q = query();
  return once('orders?' + q, async () => {
    const g = S.gen;
    const r = await api('GET', q, undefined, passive);
    if (g !== S.gen || q !== query()) return false;    // locked, or the filters moved on
    const host = onScreen('orders');
    if (!r.ok) {
      const list = host && $('[data-list]', host);
      if (list && host.hasAttribute('data-sk')) { paint(list, errorBox(r.data.message)); mark(host, 'orders', 0, false); }
      return false;
    }
    const keep = q === L.lastQ && L.paged;
    L.rows = merge(r.data.orders, L.rows, keep);
    if (!keep) { L.next = r.data.next; L.paged = false; }
    L.lastQ = q;
    if (r.data.counts) { L.counts = r.data.counts; L.payments = r.data.payments || []; L.emails = r.data.emails || {}; L.emirates = r.data.emirates || null; }
    L.today = r.data.today || L.today; L.yesterday = r.data.yesterday || L.yesterday;
    L.loaded = true;
    L.at = new Date().toISOString();
    landed('orders');
    if (host && !selecting()) { paintList(host); mark(host, 'orders', 0, false); }
    document.dispatchEvent(new CustomEvent('oa:badge'));
    return true;
  }, force);
}

async function loadList(view, more) {
  if (!more) { L.back = null; await fetchOrders(false, true); return; }
  const r = await api('GET', query({ before: L.next }));
  if (!r.ok) { toast(r.data.message || 'Could not load more.', true); return; }
  L.rows = L.rows.concat(r.data.orders);
  L.next = r.data.next;
  L.paged = true;
  if ($('[data-list]', view)) paintList(view);
}

function paintList(view) {
  const total = Object.entries(L.counts).reduce((a, [k, n]) => k === 'updated' ? a : a + n, 0);  // 'updated' overlaps the statuses
  const sub = $('[data-sub]', view);
  if (sub) sub.textContent = 'Updated ' + time(L.at) + ' · ' + total.toLocaleString('en-US') + ' order' + (total === 1 ? '' : 's');
  // (14 Dec) "Updated": every order whose phone or address the customer corrected.
  const chips = [['', 'All', total], ['updated', 'Updated'], ['processing', 'Processing'], ['pending', 'Pending'], ['onhold', 'On hold'], ['shipped', 'Shipped'], ['completed', 'Completed'], ['failed', 'Failed'], ['cancelled', 'Cancelled'], ['refunded', 'Refunded']]
    .filter(([k]) => k === '' || L.counts[k] || L.status === k);
  const filtered = L.from || L.to || L.payment;
  paint($('[data-chips]', view), chips.map(([k, l, n]) => '<button type="button" data-chip="' + k + '"' + (L.status === k ? ' class="on"' : '') + '>' + l + '<span>' + (k ? (L.counts[k] || 0) : n) + '</span></button>').join('')
    + '<button type="button" data-act="filters"' + (filtered ? ' class="on"' : '') + '>' + ic('filter', 's') + ' Filters</button>');
  const dc = $('[data-dchips]', view);
  if (dc && fn('date_chips')) paint(dc, dateChips());
  paintEmirates(view);

  const groups = [];
  L.rows.forEach((o) => {
    const g = o.day === L.today ? 'Today' : o.day === L.yesterday ? 'Yesterday' : 'Earlier';
    if (!groups.length || groups[groups.length - 1][0] !== g) groups.push([g, []]);
    groups[groups.length - 1][1].push(o);
  });
  const list = $('[data-list]', view);
  const html = (groups.length ? groups.map(([g, rows], i) => '<div class="og"><div class="gh"><span>' + g + '</span>' + (i === 0 ? '<button type="button" data-act="selall">Select all</button>' : '') + '</div><div class="list">' + rows.map(row).join('') + '</div></div>').join('')
    : '<div class="card empty">' + (L.q || L.status || L.emirate || filtered ? 'No orders match.' : 'No orders yet.') + '</div>')
    + (L.next ? '<button type="button" class="btn sec wide" data-act="more">Show more</button>' : '');
  // The same rows as on screen (a silent refresh with nothing new): left as
  // they are, so the scroll and each row's remembered height stay put.
  if (list && list.oaHtml !== html) { paint(list, html); list.oaHtml = html; }
  syncSel(view);
  // Back where he left it, once, the first time the list is drawn again.
  if (L.back !== null) {
    const b = listBody(view);
    if (b) {
      b.classList.add('cv-all');
      b.scrollTop = L.back;
      requestAnimationFrame(() => requestAnimationFrame(() => b.classList.remove('cv-all')));
    }
    L.back = null;
    // The order he opened lights once, and is on screen whatever happened.
    const cur = L.flash && $('.row.ord[data-o="' + L.flash + '"]', view);
    if (cur) { cur.classList.add('cur'); cur.scrollIntoView({ block: 'nearest' }); }
    L.flash = 0;
  }
}

/*
 * Orders by emirate (Lane EM): DXB 12 · AUH 4 · ALAIN 2 … Other, for the list's
 * search, filters and status chip, counted by the server in the statement that
 * counts the status chips. A tap shows that emirate's orders; tapping it again
 * shows them all. The emirates with orders, busiest first; an empty one only
 * while it is the one picked.
 */
function paintEmirates(view) {
  const host = $('[data-emchips]', view);
  if (!host) return;
  const em = L.emirates;
  // Hidden unless switched back on (Customise app → 'emirates'; ships off).
  if (!em || !fn('emirates')) { host.hidden = true; return; }
  const chips = (em.rows || []).map((r) => [r.key, r.code, r.orders, r.key]).concat([['other', 'Other', em.other || 0, 'Outside the UAE, or no emirate on the address']])
    .filter(([k, , n]) => n || L.emirate === k);
  host.hidden = !chips.length;
  paint(host, chips.length ? chips.map(([k, c, n, t]) => '<button type="button" data-em="' + esc(k) + '" title="' + esc(t) + '"' + (L.emirate === k ? ' class="on"' : '') + '>' + esc(c) + '<span>' + n.toLocaleString('en-US') + '</span></button>').join('') : '');
}

/**
 * Lane OLG: EN / AR, the language the order was placed in, as a small badge;
 * AR in the app's pink. Nothing where the payload carried no language.
 */
/* (30 Nov) "COD / PAID" on the list: a fixed word per tag, never a value from the server. */
const PAY_TAG = { cod: 'COD', paid: 'PAID', unpaid: 'UNPAID' };
const payTag = (t) => PAY_TAG[t] ? '<span class="pt pt-' + t + '">' + PAY_TAG[t] + '</span>' : '';
const lang = (l) => (l === 'ar' || l === 'en') ? '<span class="lg' + (l === 'ar' ? ' ar' : '') + '" title="Placed in ' + (l === 'ar' ? 'Arabic' : 'English') + '">' + l.toUpperCase() + '</span>' : '';

/* (3 Dec) the customer corrected the phone / the address after ordering: the row is tinted and says which. Fixed words. */
/* (19 Dec) Quiqup on the row, the same signs as Store -> Orders: grey truck not booked yet, green truck booked,
   green truck + green tick delivered. Absent while Quiqup is off. Constant markup, no text from the server. */
const QQ_TRUCK = (on) => '<svg width="16" height="16" viewBox="0 0 24 24" fill="' + (on ? 'currentColor' : 'none') + '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 4h13v11H1zM14 8h4l3 3v4h-7z"/><circle cx="5.5" cy="17.5" r="2" fill="#fff"/><circle cx="17.5" cy="17.5" r="2" fill="#fff"/></svg>';
const QQ_TICK = '<svg width="15" height="15" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="currentColor"/><path d="M7 12.5l3.2 3.2L17 9" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
const QQ_SAY = { none: 'Not scheduled with Quiqup yet', on: 'Scheduled with Quiqup', done: 'Delivered by Quiqup' };
export const qqIcons = (st) => QQ_SAY[st] ? '<span class="qqi ' + (st === 'none' ? 'off' : 'on') + '" role="img" title="' + QQ_SAY[st] + '" aria-label="' + QQ_SAY[st] + '">' + QQ_TRUCK(st !== 'none') + (st === 'done' ? QQ_TICK : '') + '</span>' : '';
const upd = (o) => (o.phone_updated ? '<span class="up">Phone updated</span>' : '') + (o.address_updated ? '<span class="up">Address updated</span>' : '');

export function row(o) {
  const ec = fn('emirates') ? o.emirate_code : '';
  return '<div class="row ord' + (L.sel.has(o.id) ? ' on' : '') + (o.id === L.cur ? ' cur' : '') + (o.phone_updated || o.address_updated ? ' upd' : '') + '" data-o="' + o.id + '"><button type="button" class="sel" data-act="sel" aria-label="Select order ' + esc(o.number) + '">' + av(o.name) + ic('check') + '</button>'
    + '<a class="rm" href="#/orders/' + o.id + '"><b>#' + esc(o.number) + qqIcons(o.qq) + ' <span>' + esc(o.name) + '</span></b><small>' + (ec ? '<span class="em">' + esc(ec) + '</span> ' : '') + (o.locale ? lang(o.locale) + ' ' : (ec ? '· ' : '')) + esc(day(o.created_at)) + ' · ' + esc(time(o.created_at))
    + (o.items !== null && o.items !== undefined ? ' · ' + o.items + ' item' + (o.items === 1 ? '' : 's') : '') + '</small>'
    + (o.source ? '<small class="src">' + esc(o.source) + '</small>' : '') + (o.landing ? '<small class="lnd" title="Landed on ' + esc(o.landing.path) + '">' + esc(o.landing.label) + '</small>' : '')
    + (o.phone_updated || o.address_updated ? '<small class="ups">' + upd(o) + '</small>' : '') + '</a>'
    + '<a class="re" href="#/orders/' + o.id + '" tabindex="-1"><b>' + payTag(o.pay_tag) + esc(o.total_display) + '</b>' + pill(o.status) + '</a></div>';
}

/** A history row (customer screen): no selection. */
export const plainRow = (o) => '<a class="row" href="#/orders/' + o.id + '"><div class="rm"><b>#' + esc(o.number) + '</b><small>' + esc(day(o.created_at)) + ' ' + esc(year(o.created_at)) + '</small></div><div class="re re-row">' + pill(o.status) + '<b>' + esc(o.total_display) + '</b></div></a>';

function syncSel(view) {
  const host = $('[data-pl]', view) || view;
  const n = L.sel.size;
  host.classList.toggle('selecting', selecting());
  appEl().classList.toggle('selecting', selecting());
  $$('[data-count]', host).forEach((x) => { x.textContent = n; });
}

export function clearSelection() {
  L.sel.clear();
  L.mode = false;
  const app = appEl();
  if (app) app.classList.remove('selecting');
}

/* ---------------------------------------------------------------- detail */

async function loadDetail(host, id, pane) {
  if (O && O.id === +id && isFresh('order:' + id)) { O.pane = pane; paintDetail(host); }
  else screen(host, 'order', id, top('Order', '', pane ? '' : back('#/orders', 'Back to orders'), '', pane ? 'nosync' : ''), orderSkel(), true);
  await fetchOrder(id);
}

/** One order's request; lands into whichever pane or screen shows it. */
export function fetchOrder(id, passive, force) {
  return once('order:' + id, async () => {
    const g = S.gen;
    const r = await api('GET', 'orders/' + id, undefined, passive);
    if (g !== S.gen) return false;
    const host = onScreen('order', id);
    const pane = !!host && host.hasAttribute('data-pd');
    if (!r.ok) {
      if (host && host.hasAttribute('data-sk')) screen(host, 'order', id, top('Order', '', pane ? '' : back('#/orders'), '', pane ? 'nosync' : ''), errorBox(r.data.message || 'This order could not be opened.'));
      return false;
    }
    O = r.data.order;
    O.pane = pane;
    landed('order:' + id);
    if (host) paintDetail(host);
    return true;
  }, force);
}

function payBlock(o) {
  const p = o.payment, ins = p.instalments;
  if (ins) {
    const prov = p.kind === 'tabby' ? 'Tabby' : 'Tamara';
    return '<div class="paid' + (p.paid ? '' : ' wait') + '">' + ic(p.paid ? 'check' : 'clock') + '<div><b>' + (p.paid ? 'Paid ' : 'Awaiting ') + esc(o.totals.total) + ' via ' + prov + '</b>'
      + esc(ins.plan) + ' × ' + esc(ins.each_display) + '. No interest, no fees.' + (p.paid ? ' The shop is paid in full.' : '') + '</div>'
      + '<div class="inst' + (ins.parts.length === 3 ? ' n3' : '') + '">' + ins.parts.map((x) => '<div class="' + (x.done ? 'pd' : '') + '"><i></i><b>' + esc(x.amount.replace(/^[A-Z]{3}\s*/, '')) + '</b>' + esc(x.date) + '</div>').join('') + '</div></div>';
  }
  return '<div class="paid' + (p.paid ? '' : ' wait') + '">' + ic(p.paid ? 'card' : 'clock') + '<div><b>' + (p.paid ? 'Paid ' : 'Not paid · ') + esc(o.totals.total) + ' · ' + esc(p.title) + '</b>' + (p.paid_at ? esc(when(p.paid_at)) : (p.paid ? '' : 'Waiting for payment')) + '</div></div>';
}

/* (Lane TM) Payment journey: the server's verdict, then each step it read
   from the order, payment log, provider events and notes. All text escaped. */
function journeyCard(o) {
  const j = o.payment_journey;
  if (!j || !j.steps) return '';
  return '<section class="card pj"><h4 class="sh">Payment journey</h4>'
    + '<p class="pj-v ' + esc(j.verdict.tone) + '">' + esc(j.verdict.text) + '</p><ul class="tl">'
    + j.steps.map(stepLi).join('')
    + '</ul></section>';
}

/* (Lane OLP) The Source chip and the page that visit landed on, a link to it on the shop.
   The href is a same-site path the server checked; no source recorded shows no card. */
const srcCard = (o) => o.source ? '<section class="card"><h4 class="sh">Source</h4><div class="kv"><span>Came from</span><span>' + esc(o.source) + '</span></div>'
  + (o.landing ? '<div class="kv lnd-kv"><span>Landing page</span><a href="' + esc(o.landing.href) + '" target="_blank" rel="noopener" title="' + esc(o.landing.path) + '">' + esc(o.landing.label) + '</a></div>' : '') + '</section>' : '';

/* (Lane TM) Customer journey (landing source, basket, placed) and the order's emails. */
const stepLi = (s) => '<li class="' + esc(s.tone || '') + '"><b>' + esc(s.title) + '</b>' + (s.detail ? '<br>' + esc(s.detail) : '') + '<small>' + esc(s.at_label) + '</small></li>';
function storyCards(o) {
  const c = o.customer_journey, m = o.emails;
  let out = '';
  if (c) {
    out += '<section class="card cj"><h4 class="sh">Customer journey</h4><ul class="tl">' + c.steps.map(stepLi).join('') + '</ul>'
      + (c.cart_id ? '<a class="lnk" href="#/carts">' + ic('chev', 's') + 'Cart tracking · basket #' + esc(String(c.cart_id)) + '</a>' : '')
      + '<p class="muted cj-n">' + esc(c.not_tracked) + '</p></section>';
  }
  if (m) {
    out += '<section class="card em"><h4 class="sh">Emails <span class="muted">' + m.rows.length + '</span></h4>'
      + (m.rows.length ? m.rows.map((r) => '<div class="em-r"><div><b>' + esc(r.type) + '</b><small>' + esc(r.to) + ' · ' + esc(r.at_label) + '</small>'
        + (r.error ? '<small class="danger">' + esc(r.error) + '</small>' : '') + '</div><span class="em-s ' + esc(r.status) + '">' + esc(r.status) + '</span></div>').join('')
        : '<p class="muted">No email has been sent for this order.</p>')
      + '<p class="muted cj-n">' + esc(m.note) + '</p></section>';
  }
  return out;
}

function addr(a) {
  if (!a) return '<div class="addr"><span>None given</span></div>';
  return '<div class="addr"><b>' + esc(a.name) + '</b>' + [a.company, a.line1, a.line2, [a.city, a.state].filter(Boolean).join(', ')].filter(Boolean).map((x) => '<br>' + esc(x)).join('')
    + '<br><span>' + esc([a.country, a.phone].filter(Boolean).join(' · ')) + '</span></div>';
}

/* (Lane OQ) A line of MORE THAN ONE piece wears its quantity in a red circle
   on the photo's corner, so "she took three" is the first thing seen. One
   piece: the plain photo, exactly the markup it always was. */
function thq(src, qty) {
  const n = +qty || 0;
  if (n <= 1) return th(src);
  return '<span class="thq">' + th(src) + '<b class="qb" role="img" aria-label="Quantity ' + n + '">' + n + '×</b></span>';
}

function paintDetail(host) {
  const o = O, t = o.totals;
  const offers = (o.gifts || []).filter((g) => g.offer), freeGifts = (o.gifts || []).filter((g) => !g.offer);
  const right = '<a class="ib plain" href="' + (o.next_id ? '#/orders/' + o.next_id : '#/orders/' + o.id) + '" aria-label="Newer order"' + (o.next_id ? '' : ' aria-disabled="true"') + '>' + ic('up') + '</a>'
    + '<a class="ib plain" href="' + (o.prev_id ? '#/orders/' + o.prev_id : '#/orders/' + o.id) + '" aria-label="Older order"' + (o.prev_id ? '' : ' aria-disabled="true"') + '>' + ic('down') + '</a>';
  const primary = o.can.paid ? '<button type="button" class="btn pri" data-act="paid">' + ic('card', 's') + 'Mark as paid</button>'
    : (o.can.status && ['processing', 'onhold', 'shipped'].indexOf(o.status) !== -1 ? '<button type="button" class="btn pri" data-act="setst" data-v="completed">' + ic('check', 's') + 'Mark complete</button>' : '');
  const phone = o.customer.phone || o.phone || (o.shipping && o.shipping.phone) || '';
  // (Lane TM) tel: carries digits and a leading + only; the number is shown as stored.
  const tel = phone.replace(/[^\d+]/g, '');
  screen(host, 'order', o.id, top('Order #' + esc(o.number), esc(day(o.created_at)) + ' · ' + esc(t.total), O.pane ? '' : back('#/orders', 'Back to orders'), right, O.pane ? 'nosync' : ''), ''
    + '<div class="od-sum"><p class="nm">' + esc(o.customer.name || o.email) + '</p><div class="ln">'
    + (o.can.status ? '<button type="button" class="pill" data-s="' + esc(pillCode(o.status)) + '" data-act="status" aria-label="Change status, now ' + esc(stWord(o.status)) + '">' + esc(stWord(o.status)) + ' ' + ic('edit') + '</button>' : pill(o.status))
    + '<span>' + esc(when(o.created_at)) + '</span>' + lang(o.locale) + '</div></div>'
    + (primary || payLinkOn(o) ? '<div class="btns od-act">' + primary + (payLinkOn(o) ? '<button type="button" class="btn ' + (primary ? 'sec' : 'pri') + '" data-act="paylink">' + ic('link', 's') + 'Send order link</button>' : '') + '</div>' : '')
    + (payLinkOn(o) && o.pay_link.last ? '<p class="muted pl-last" data-pl-last>' + plLast(o.pay_link.last) + '</p>' : '')
    // Marketing -> Gift offers: the additional gift the shopper claimed, above Products so it gets packed (owner, 4 Nov).
    + (offers.length ? '<section class="card goffer"><h4 class="sh">🎁 Additional gift · pack this too</h4>'
      + offers.map((g) => '<' + (g.product_id ? 'a href="#/products/' + g.product_id + '"' : 'div') + ' class="row">' + thq(g.thumb, g.qty) + '<div class="rm"><b class="cl2">' + esc(g.name) + '</b><small>' + (g.brand ? esc(g.brand) + ' · ' : '') + g.qty + ' × gift offer, full size</small></div><div class="re"><span class="gofree">FREE</span></div></' + (g.product_id ? 'a' : 'div') + '>').join('') + '</section>' : '')
    + '<section class="card"><h4 class="sh">Products <span class="muted">' + o.items.reduce((a, i) => a + i.qty, 0) + ' items</span></h4>'
    + o.items.map((i) => '<' + (i.product_id ? 'a href="#/products/' + i.product_id + '"' : 'div') + ' class="row">' + thq(i.thumb, i.qty) + '<div class="rm"><b class="cl2">' + esc(i.name) + '</b><small>' + (i.variant ? esc(i.variant) + ' · ' : '') + i.qty + ' × ' + esc(i.unit_display) + (i.sku ? ' · ' + esc(i.sku) : '') + '</small></div><div class="re"><b>' + esc(i.total_display) + '</b></div></' + (i.product_id ? 'a' : 'div') + '>').join('') + '</section>'
    // The free gifts on the order, always open under Products (owner, 23 Oct: "i want the opened free gifts box by default there. so i can see in one go").
    + (freeGifts.length ? '<section class="card gifts"><h4 class="sh">Free gifts <span class="muted">' + freeGifts.reduce((a, g) => a + g.qty, 0) + ' items</span></h4>'
      + freeGifts.map((g) => '<' + (g.product_id ? 'a href="#/products/' + g.product_id + '"' : 'div') + ' class="row">' + thq(g.thumb, g.qty) + '<div class="rm"><b class="cl2">' + esc(g.name) + '</b><small>' + (g.brand ? esc(g.brand) + ' · ' : '') + g.qty + ' × free gift</small></div><div class="re"><span class="gfree">FREE</span></div></' + (g.product_id ? 'a' : 'div') + '>').join('') + '</section>' : '')
    + '<section class="card"><h4 class="sh">Payment</h4><div class="kv"><span>Products</span><span>' + esc(t.subtotal) + '</span></div>'
    + (t.discount ? '<div class="kv"><span>Discount' + (t.coupon ? ' <span class="tag">' + esc(t.coupon) + '</span>' : '') + '</span><span>−' + esc(t.discount) + '</span></div>' : '')
    + '<div class="kv"><span>Shipping' + (o.shipping_method ? ' · ' + esc(o.shipping_method) : '') + '</span><span>' + esc(t.shipping) + '</span></div>'
    + (t.fees ? '<div class="kv"><span>Fees</span><span>' + esc(t.fees) + '</span></div>' : '')
    + (t.tax ? '<div class="kv"><span>VAT</span><span>' + esc(t.tax) + '</span></div>' : '')
    + '<div class="kv tot"><span>Order total</span><span>' + esc(t.total) + '</span></div>'
    + (t.refunded ? '<div class="kv"><span>Refunded</span><span class="danger">−' + esc(t.refunded) + '</span></div>' : '') + payBlock(o) + '</section>'
    + journeyCard(o)
    + qqCard(o)
    + shipCard(o)
    + '<section class="card"><h4 class="sh">Customer</h4><' + (o.customer.id ? 'a href="#/customers/' + o.customer.id + '"' : 'div') + ' class="row">' + av(o.customer.name || o.email) + '<div class="rm"><b>' + esc(o.customer.name || o.email) + '</b><small>' + o.customer.orders + ' order' + (o.customer.orders === 1 ? '' : 's') + ' · ' + esc(o.customer.spent_display) + ' lifetime</small></div>' + (o.customer.id ? ic('chev', 'chev s') : '') + '</' + (o.customer.id ? 'a' : 'div') + '>'
    + (phone ? '<div class="kv cu-ph"><span>Phone</span><a href="tel:' + esc(tel) + '">' + esc(phone) + '</a></div>' : '')
    + '<div class="cu-act"><a href="mailto:' + esc(o.email) + '">' + ic('mail') + 'Email</a>'
    + (phone ? '<a href="tel:' + esc(tel) + '">' + ic('phone') + 'Call</a><a href="https://wa.me/' + esc(phone.replace(/\D/g, '')) + '" target="_blank" rel="noopener noreferrer">' + ic('chat') + 'WhatsApp</a>' : '<span>' + ic('phone') + 'Call</span><span>' + ic('chat') + 'WhatsApp</span>') + '</div>'
    + (o.customer_note ? '<div class="kv"><span>Customer note</span><span>' + esc(o.customer_note) + '</span></div>' : '') + '</section>'
    + srcCard(o)
    + storyCards(o)
    + (o.origin ? '<section class="card"><h4 class="sh">Attribution</h4><div class="kv"><span>Origin</span><span>' + esc(o.origin) + '</span></div></section>' : '')
    + '<section class="card"><h4 class="sh">Order notes' + (o.can.note ? ' <button type="button" class="tbtn" data-act="note">+ Add a note</button>' : '') + '</h4><ul class="tl" data-tl>'
    + o.notes.map(noteLi).join('') + '</ul></section>');
}

/* The Shipping card. (29 Dec) "Edit address" on ANY order (orders.edit): the shipping address, and the
   billing details under "Show billing". */
function shipCard(o) {
  const ed = (v, label) => o.address_edit ? '<button type="button" class="tbtn" data-act="addr" data-v="' + v + '">' + ic('edit', 's') + label + '</button>' : '';
  return '<section class="card" data-shipcard><h4 class="sh">Shipping' + (o.emirate_code ? ' <span class="tag" title="' + esc(o.emirate) + '">' + esc(o.emirate_code) + '</span>' : '') + ed('shipping', 'Edit address') + '</h4>'
    + addr(o.shipping || o.billing) + (o.shipping_method ? '<div class="kv"><span>Method</span><span>' + esc(o.shipping_method) + '</span></div>' : '')
    + '<details><summary class="lnk">' + ic('down', 's') + 'Show billing</summary>' + addr(o.billing) + (o.address_edit ? '<div class="btns">' + ed('billing', 'Edit billing details') + '</div>' : '') + '</details></section>';
}

const noteLi = (n, fresh) => '<li class="' + (n.customer ? 'c ' : '') + esc(n.tone || '') + (fresh ? ' new' : '') + '">' + esc(n.content) + '<small>' + esc(when(n.at)) + (n.author ? ' · ' + esc(n.author) : '') + '</small></li>';
const pillCode = (s) => ({ pending: 'pend', processing: 'proc', onhold: 'hold', shipped: 'ship', completed: 'done', cancelled: 'canc', refunded: 'ref', failed: 'fail' }[s] || 'pend');

/* ---------------------------------------------------------------- clicks */

export async function ordersClick(e, view) {
  const b = e.target.closest('[data-act],[data-chip],[data-em],[data-dr]');
  const act = b ? b.getAttribute('data-act') : null;
  const rowEl = e.target.closest('.row.ord');

  if (b && b.hasAttribute('data-chip')) { L.status = b.getAttribute('data-chip'); await loadList(view); return true; }
  if (b && b.hasAttribute('data-em')) { if (!fn('emirates')) return true; const k = b.getAttribute('data-em'); L.emirate = L.emirate === k ? '' : k; await loadList(view); return true; }
  if (b && b.hasAttribute('data-dr')) {
    const k = b.getAttribute('data-dr'), on = activeRange();
    if (k === 'custom') { customSheet(view); return true; }
    [L.from, L.to] = on === k ? ['', ''] : dateRange(k, todayKey());
    await loadList(view);
    return true;
  }
  // Bulk status change switched off (Customise app, Lane OA4): no selecting at all; the server refuses it too.
  if (!fn('bulk') && ['sel', 'selall', 'selnone', 'bulk', 'bulk-more'].indexOf(act) !== -1) return true;
  if (!fn('bulk') && act === 'selmode') return true;
  // The click a long-press ends with is not a tap (Lane ORD).
  if (rowEl && LP.fired) { LP.fired = false; e.preventDefault(); return true; }
  if (act === 'sel' && rowEl) { e.preventDefault(); toggle(view, rowEl); return true; }
  if (rowEl && selecting() && !act) { e.preventDefault(); toggle(view, rowEl); return true; }
  if (act === 'selmode') { L.mode = true; syncSel(view); return true; }
  if (act === 'selall') { L.mode = true; L.rows.forEach((o) => L.sel.add(o.id)); $$('.row.ord', view).forEach((r) => r.classList.add('on')); syncSel(view); return true; }
  if (act === 'selnone') { L.sel.clear(); L.mode = false; $$('.row.ord.on', view).forEach((r) => r.classList.remove('on')); syncSel(view); return true; }
  if (act === 'more') { await busy(b, () => loadList(view, true)); return true; }
  if (act === 'filters') { filters(view); return true; }
  if (act === 'bulk') { askBulk(view, b.getAttribute('data-v')); return true; }
  if (act === 'bulk-more') { if (L.sel.size) statusSheet('Set ' + L.sel.size + ' order' + (L.sel.size === 1 ? '' : 's') + ' to…', '', (s) => askBulk(view, s)); return true; }

  if (!O) return false;
  const host = O.pane ? $('[data-pd]', view) : view;
  if (act === 'status') { statusSheet('Order status', O.status, (s) => setStatus(host, s)); return true; }
  if (act === 'setst') { await busy(b, () => setStatus(host, b.getAttribute('data-v'))); return true; }
  if (act === 'note') { noteSheet(host); return true; }
  if (act === 'paid') { paidSheet(host); return true; }
  if (act === 'paylink') { await busy(b, () => payLinkSheet(host)); return true; }
  if (act === 'qq') { await busy(b, () => qqSheet()); return true; }
  if (act === 'qqc') { await qqAction(host, b, b.getAttribute('data-v')); return true; }
  if (act === 'addr') { await busy(b, () => addressSheet(host, b.getAttribute('data-v'))); return true; }
  return false;
}

function toggle(view, rowEl) {
  const id = +rowEl.getAttribute('data-o');
  if (L.sel.has(id)) L.sel.delete(id); else L.sel.add(id);
  rowEl.classList.toggle('on', L.sel.has(id));
  // Untick the last one and selection mode ends, as it always did.
  if (!L.sel.size) L.mode = false;
  syncSel(view);
}

/* ------------------------------------------------------------ long-press */

/*
 * LONG-PRESS A ROW TO START SELECTING (Lane ORD). Pointer events, so one path
 * serves a finger, a stylus and a mouse; no library, no timer left running.
 *
 *   held LP_MS without moving more than LP_SLOP px  -> selection mode, that
 *                                                      row ticked, a buzz
 *   moved further (a scroll, a swipe)               -> nothing
 *   the browser takes the gesture (pointercancel)   -> nothing
 *
 * The click that follows the release is swallowed by ordersClick (LP.fired),
 * so the row is not toggled straight back off or opened. The phone's own
 * long-press menu ("Open in new tab") is held back on these rows only.
 */
export const LP_MS = 450;
export const LP_SLOP = 10;
const LP = { t: 0, x: 0, y: 0, row: null, fired: false };

function lpStop() { clearTimeout(LP.t); LP.t = 0; LP.row = null; }

function lpDown(e) {
  LP.fired = false;
  if (e.button > 0 || !fn('bulk')) return;
  const rowEl = e.target.closest && e.target.closest('.list .row.ord');
  if (!rowEl || e.target.closest('[data-act]')) return;
  lpStop();
  LP.row = rowEl; LP.x = e.clientX; LP.y = e.clientY;
  LP.t = setTimeout(() => {
    const r = LP.row;
    lpStop();
    if (!r || !r.isConnected) return;
    const view = r.closest('.view');
    if (!view) return;
    LP.fired = true;
    L.mode = true;
    const id = +r.getAttribute('data-o');
    if (!L.sel.has(id)) { L.sel.add(id); r.classList.add('on'); }
    syncSel(view);
    try { if (navigator.vibrate) navigator.vibrate(12); } catch (err) { /* no haptics here */ }
  }, LP_MS);
}

function lpMove(e) {
  if (!LP.t) return;
  if (Math.abs(e.clientX - LP.x) > LP_SLOP || Math.abs(e.clientY - LP.y) > LP_SLOP) lpStop();
}

if (typeof document !== 'undefined') {
  document.addEventListener('pointerdown', lpDown, { passive: true });
  document.addEventListener('pointermove', lpMove, { passive: true });
  document.addEventListener('pointerup', lpStop, { passive: true });
  document.addEventListener('pointercancel', lpStop, { passive: true });
  document.addEventListener('scroll', lpStop, { passive: true, capture: true });
  document.addEventListener('contextmenu', (e) => {
    if ((LP.t || LP.fired) && e.target.closest && e.target.closest('.list .row.ord')) e.preventDefault();
  });
}

function statusSheet(title, cur, pick) {
  sheet(title, '<div class="stlist">' + SETTABLE.map((s) => '<button type="button" data-st="' + s + '"' + (s === cur ? ' class="cur"' : '') + '>' + pill(s) + ic('check') + '</button>').join('') + '</div>', (panel, close) => {
    panel.addEventListener('click', (e) => {
      const b = e.target.closest('[data-st]');
      if (!b) return;
      close();
      if (b.getAttribute('data-st') !== cur) pick(b.getAttribute('data-st'));
    });
  });
}

async function setStatus(host, status) {
  const r = await api('POST', 'orders/' + O.id + '/status', { status });
  if (!r.ok) { toast(r.data.message || 'Not changed.', true); return; }
  const was = O.status;
  toast('#' + O.number + ' is now ' + stWord(r.data.status));
  await fetchOrder(O.id, false, true);
  const lr = L.rows.find((x) => x.id === O.id);
  if (lr) { lr.status = r.data.status; const el = document.querySelector('.row.ord[data-o="' + O.id + '"] .pill'); if (el) { el.setAttribute('data-s', pillCode(r.data.status)); el.textContent = stWord(r.data.status); } }
  if (was !== r.data.status) { L.counts[was] = Math.max(0, (L.counts[was] || 1) - 1); L.counts[r.data.status] = (L.counts[r.data.status] || 0) + 1; }
}

/*
 * THE CONFIRMATION STEP (Lane ORD). Nothing is sent when a status is picked:
 * a sheet says what Proceed will do -- how many orders, to what, and whether
 * the customers are emailed -- and only Proceed sends the one request.
 */
function askBulk(view, status) {
  const n = L.sel.size;
  if (!n || SETTABLE.indexOf(status) === -1) return;
  sheet('Confirm', '<p class="hint" data-confirm>Set <b>' + n + '</b> order' + (n === 1 ? '' : 's') + ' to <b>' + esc(stWord(status)) + '</b>?'
    + (L.emails[status] ? ' Customers will be emailed.' : '') + ' A note is added to each order.</p>'
    + '<div class="btns"><button class="btn sec" type="button" data-close>Cancel</button><button class="btn pri" type="button" data-proceed>Proceed</button></div>', (panel, close) => {
    $('[data-proceed]', panel).addEventListener('click', async (e) => {
      await busy(e.currentTarget, () => bulk(view, status));
      close();
    });
  });
}

async function bulk(view, status) {
  const ids = Array.from(L.sel);
  if (!ids.length) return;
  const r = await api('POST', 'orders-bulk-status', { ids, status });
  if (!r.ok) { toast(r.data.message || 'Not changed.', true); return; }
  const moved = (r.data.changed_ids || []).slice();
  const force = r.data.skipped.filter((s) => s.forceable);
  if (force.length) {
    const ok = await confirmSheet(force.length + ' paid order' + (force.length === 1 ? '' : 's') + ' would leave the revenue figures', 'Change ' + (force.length === 1 ? 'it' : 'them') + ' to ' + stWord(status) + ' anyway?', 'Change anyway');
    if (ok) {
      const r2 = await api('POST', 'orders-bulk-status', { ids: force.map((s) => s.id), status, force: true });
      if (r2.ok) { r.data.changed += r2.data.changed; moved.push(...(r2.data.changed_ids || [])); r.data.skipped = r.data.skipped.filter((s) => !s.forceable); }
    }
  }
  // The rows move in place at once; the list's own request follows to bring
  // the chip counts and the groups up to date.
  moved.forEach((id) => {
    const lr = L.rows.find((x) => x.id === id);
    if (lr) lr.status = status;
    const el = document.querySelector('.row.ord[data-o="' + id + '"] .pill');
    if (el) { el.setAttribute('data-s', pillCode(status)); el.textContent = stWord(status); }
  });
  const same = (r.data.unchanged_ids || []).length;
  const left = r.data.skipped.filter((s) => s.forceable).length;
  const refused = r.data.skipped.filter((s) => !s.forceable);
  toast(r.data.changed + ' updated' + (same ? ', ' + same + ' skipped: already ' + stWord(status) : '') + (left ? ', ' + left + ' left alone' : '')
    + (refused.length ? ', ' + refused.length + ' refused: ' + refused[0].reason : ''), refused.length > 0);
  L.sel.clear();
  L.mode = false;
  $$('.row.ord.on', view).forEach((x) => x.classList.remove('on'));
  syncSel(view);
  await loadList(view);
  if (O && ids.indexOf(O.id) !== -1) await fetchOrder(O.id, false, true);
}

function confirmSheet(title, text, yes) {
  return new Promise((resolve) => {
    let answered = false;
    sheet(title, '<p class="hint">' + esc(text) + '</p><div class="btns"><button class="btn sec" type="button" data-no>Leave them</button><button class="btn pri" type="button" data-yes>' + esc(yes) + '</button></div>', (panel, close) => {
      panel.addEventListener('click', (e) => {
        if (e.target.closest('[data-yes]')) { answered = true; close(); resolve(true); }
        else if (e.target.closest('[data-no],[data-close]')) { answered = true; close(); resolve(false); }
      });
    });
    setTimeout(() => { if (!answered && !document.querySelector('.sheet.open')) resolve(false); }, 60000);
  });
}

function filters(view) {
  const pay = '<option value="">Any method</option>' + L.payments.map((p) => '<option value="' + esc(p.id) + '"' + (L.payment === p.id ? ' selected' : '') + '>' + esc(p.title) + '</option>').join('');
  sheet('Filter orders', '<label class="fld"><span>From</span><span class="inp"><input type="date" name="from" value="' + esc(L.from) + '"></span></label>'
    + '<label class="fld"><span>To</span><span class="inp"><input type="date" name="to" value="' + esc(L.to) + '"></span></label>'
    + '<label class="fld"><span>Payment method</span><span class="inp"><select name="payment">' + pay + '</select></span></label>'
    + '<div class="btns"><button class="btn sec" type="button" data-clear>Clear</button><button class="btn pri" type="button" data-apply>Show orders</button></div>', (panel, close) => {
    panel.addEventListener('click', (e) => {
      if (e.target.closest('[data-clear]')) { L.from = L.to = L.payment = ''; }
      else if (e.target.closest('[data-apply]')) { L.from = panel.querySelector('[name=from]').value; L.to = panel.querySelector('[name=to]').value; L.payment = panel.querySelector('[name=payment]').value; }
      else return;
      close();
      loadList(view);
    });
  });
}

function noteSheet(host) {
  sheet('Add a note', '<textarea class="ta" maxlength="5000" placeholder="Only your team sees this" aria-label="Note"></textarea><p class="alert" data-err hidden></p><button class="btn pri wide" type="button" data-save>Add note</button>', (panel, close) => {
    const ta = $('textarea', panel);
    $('[data-save]', panel).addEventListener('click', async (e) => {
      const content = ta.value.trim();
      if (!content) { ta.focus(); return; }
      await busy(e.currentTarget, async () => {
        const r = await api('POST', 'orders/' + O.id + '/notes', { content });
        if (!r.ok) { const er = $('[data-err]', panel); er.hidden = false; er.textContent = r.data.message || 'Not added.'; return; }
        close();
        O.notes.unshift(r.data.note);
        const tl = $('[data-tl]', host);
        if (tl) tl.insertAdjacentHTML('afterbegin', noteLi(r.data.note, true));
        toast('Note added');
      });
    });
  });
}

function paidSheet(host) {
  const opts = O.paid_methods.map((m) => '<option value="' + esc(m.id) + '">' + esc(m.title) + '</option>').join('');
  sheet('Mark as paid', '<label class="fld"><span>Paid with</span><span class="inp"><select name="m">' + opts + '</select></span></label>'
    + '<label class="fld"><span>Reference (optional)</span><span class="inp"><input name="ref" maxlength="120"></span></label>'
    + '<label class="fld"><span>Then move it to</span><span class="inp"><select name="st"><option value="processing">Processing</option><option value="completed">Completed</option><option value="">Leave the status</option></select></span></label>'
    + '<p class="alert" data-err hidden></p><button class="btn pri wide" type="button" data-save>Mark as paid</button>', (panel, close) => {
    $('[data-save]', panel).addEventListener('click', async (e) => {
      const body = { payment_method: panel.querySelector('[name=m]').value, reference: panel.querySelector('[name=ref]').value || null };
      const st = panel.querySelector('[name=st]').value;
      if (st) body.status = st;
      await busy(e.currentTarget, async () => {
        const r = await api('POST', 'orders/' + O.id + '/mark-paid', body);
        if (!r.ok) { const er = $('[data-err]', panel); er.hidden = false; er.textContent = r.data.message || 'Not saved.'; return; }
        close();
        toast(r.data.message || 'Marked as paid');
        await fetchOrder(O.id, false, true);
      });
    });
  });
}

/* (Lane OL) "Send order link": a failed or unpaid order handed back to the
   customer as one signed link, by WhatsApp, email or copy. The server mints it
   (the same link all day) and writes the order note for each send. */
const payLinkOn = (o) => !!(o.pay_link && o.pay_link.can && o.pay_link.offered);
const plLast = (l) => (l ? 'Link last sent: ' + esc(l.label) + ' · ' + esc(l.at_label) + (l.by ? ' · by ' + esc(l.by) : '') : 'Not sent yet.');

async function payLinkSheet(host) {
  const id = O.id;
  const r = await api('POST', 'orders/' + id + '/pay-link', { via: '' });
  if (!r.ok) { toast(r.data.message || 'Could not make the link.', true); return; }
  const j = r.data;
  let sent = false;
  sheet('Send order link', '<p class="hint">The customer opens order #' + esc(O.number) + ' exactly as placed, chooses how to pay and completes this same order. Works until ' + esc(j.expires_label) + '.</p>'
    + (j.problems.length ? '<p class="alert">Payment is blocked until this is sorted: ' + j.problems.map(esc).join('; ') + '.</p>' : '')
    + '<label class="fld"><span>Order link</span><span class="inp"><input readonly data-url value="' + esc(j.url) + '"></span></label>'
    + '<div class="btns pl-acts"><button class="btn sec" type="button" data-pl="copy">' + ic('link', 's') + 'Copy</button>'
    + '<a class="btn pri pl-wa" data-pl="whatsapp" href="' + esc(j.whatsapp_url) + '" target="_blank" rel="noopener noreferrer">' + ic('chat', 's') + 'WhatsApp</a>'
    + '<button class="btn sec" type="button" data-pl="email"' + (j.email ? '' : ' disabled') + '>' + ic('mail', 's') + 'Email</button></div>'
    + (j.has_phone ? '' : '<p class="muted">No number WhatsApp can dial on this order — pick the chat in WhatsApp.</p>')
    + (j.email ? '<p class="muted">Email goes to ' + esc(j.email) + ' (order email, not marketing).</p>' : '')
    + '<p class="muted" data-last>' + plLast(j.last) + '</p><p class="alert" data-err hidden></p>', (panel) => {
    const err = $('[data-err]', panel);
    const tell = async (via, el) => {
      const res = await api('POST', 'orders/' + id + '/pay-link', { via });
      if (!res.ok) { err.hidden = false; err.textContent = res.data.message || 'That did not go through.'; return; }
      sent = true;
      $('[data-last]', panel).innerHTML = plLast(res.data.last);
      const line = $('[data-pl-last]', host);
      if (line) line.innerHTML = plLast(res.data.last);
      if (res.data.message) toast(res.data.message);
      if (el) el.blur();
    };
    panel.addEventListener('click', (e) => {
      const b = e.target.closest('[data-pl]');
      if (!b || b.disabled) return;
      const via = b.getAttribute('data-pl');
      if (via === 'copy') {
        const done = () => tell('copy', b);
        if (navigator.clipboard) navigator.clipboard.writeText(j.url).then(done, () => { $('[data-url]', panel).select(); done(); });
        else { $('[data-url]', panel).select(); done(); }
      } else if (via === 'whatsapp') {
        tell('whatsapp', b); // the link itself opens WhatsApp
      } else {
        busy(b, () => tell('email', b));
      }
    });
  }, 'pl');
  return sent;
}

/* (29 Dec) EDIT ADDRESS: the admin's own billing / shipping editor (AdminOrderController::updateAddress, the
   same ten fields, checks and order note), one GET to open it and one POST to save. The order and its list row
   redraw from the save's answer; other open devices hear of it through the change feed. */
let COUNTRIES = null;
async function addressSheet(host, type) {
  const id = O.id;
  const r = await api('GET', 'orders/' + id + '/address');
  if (!r.ok) { toast(r.data.message || 'Could not open the address.', true); return; }
  const j = r.data, a = (type === 'billing' ? j.billing : j.shipping) || {};
  if (!COUNTRIES) COUNTRIES = Object.keys(j.countries).sort((x, y) => String(j.countries[x]).localeCompare(String(j.countries[y]))).map((k) => [k, j.countries[k]]);
  const cur = String(a.country || '').toUpperCase();
  const known = COUNTRIES.some((c) => c[0] === cur);
  const fld = (k, label, extra) => '<label class="fld"><span>' + label + '</span><span class="inp"><input name="' + k + '" value="' + esc(a[k] || '') + '"' + (extra || '') + '></span><small class="ferr" data-ferr="address.' + k + '" hidden></small></label>';
  const two = (x, y) => '<div class="f2">' + x + y + '</div>';
  sheet(type === 'billing' ? 'Edit billing details' : 'Edit shipping address', '<p class="hint">Order #' + esc(j.number) + '. Every change is written to the order notes.</p>'
    + two(fld('first_name', 'First name', ' maxlength="100" autocomplete="off"'), fld('last_name', 'Last name', ' maxlength="100" autocomplete="off"'))
    + fld('company', 'Company', ' maxlength="150"')
    + fld('line1', 'Address line 1', ' maxlength="200"')
    + fld('line2', 'Address line 2', ' maxlength="200"')
    + two(fld('city', 'City', ' maxlength="100"'), fld('state', 'State / Emirate', ' maxlength="100" list="oaEmirates"'))
    + '<datalist id="oaEmirates">' + j.emirates.map((e) => '<option value="' + esc(e) + '">').join('') + '</datalist>'
    + two(fld('postcode', 'Postcode', ' maxlength="20"'),
      '<label class="fld"><span>Country</span><span class="inp"><select name="country"><option value="">—</option>' + (cur && !known ? '<option value="' + esc(cur) + '" selected>' + esc(cur) + '</option>' : '')
      + COUNTRIES.map((c) => '<option value="' + esc(c[0]) + '"' + (c[0] === cur ? ' selected' : '') + '>' + esc(c[1]) + '</option>').join('') + '</select></span><small class="ferr" data-ferr="address.country" hidden></small></label>')
    + fld('phone', 'Phone', ' type="tel" inputmode="tel" maxlength="40"')
    + (type === 'billing' ? '<label class="fld"><span>Email address</span><span class="inp"><input name="email" type="email" maxlength="191" value="' + esc(j.email) + '"></span><small class="ferr" data-ferr="email" hidden></small></label>' : '')
    + '<p class="alert" data-err hidden></p><button class="btn pri wide" type="button" data-save>Save</button>', (panel, close) => {
    const err = $('[data-err]', panel);
    $('[data-save]', panel).addEventListener('click', (e) => busy(e.currentTarget, async () => {
      const address = {};
      $$('input[name],select[name]', panel).forEach((f) => { if (f.name !== 'email') address[f.name] = f.value; });
      const body = { type, address };
      const em = panel.querySelector('[name=email]');
      if (em) body.email = em.value.trim();
      $$('[data-ferr]', panel).forEach((x) => { x.hidden = true; x.textContent = ''; });
      err.hidden = true;
      const res = await api('POST', 'orders/' + id + '/address', body);
      if (!res.ok) {
        let placed = false;
        Object.keys(res.data.errors || {}).forEach((k) => {
          const slot = panel.querySelector('[data-ferr="' + k.replace(/[^\w.]/g, '') + '"]');
          if (slot) { slot.hidden = false; slot.textContent = res.data.errors[k][0]; placed = true; }
        });
        if (!placed) { err.hidden = false; err.textContent = res.data.message || 'Not saved.'; }
        return;
      }
      close();
      toast(res.data.changed ? res.data.message : 'Nothing changed');
      if (!res.data.changed) return;
      const d = res.data;
      const lr = L.rows.find((x) => x.id === id);
      if (lr) { lr.name = d.name; lr.emirate_code = d.emirate_code; repaintRow(lr); }
      if (!O || O.id !== id) return;
      Object.assign(O, { billing: d.billing, shipping: d.shipping, emirate: d.emirate, emirate_code: d.emirate_code, email: d.email, phone: d.phone });
      if (d.note) O.notes.unshift(d.note);
      const sc = $('[data-shipcard]', host);
      if (sc) sc.outerHTML = shipCard(O);
      const tl = $('[data-tl]', host);
      if (tl && d.note) tl.insertAdjacentHTML('afterbegin', noteLi(d.note, true));
    }));
  }, 'addr');
}

/* (19 Dec) "Schedule with Quiqup" in the app: the Delivery card on the order and the booking sheet. Every call
   runs the admin's own Quiqup code for this one order (QuiqupController); quiqup.ship to book. */
function qqCard(o) {
  const q = o.quiqup;
  if (!q) return '';
  const s = q.shipment, live = !!(s && s.live);
  const st = live ? (s.done ? 'done' : 'on') : 'none';
  const ship = q.can_ship, created = !!(s && s.job === 'created' && s.qq_id);
  // (29 Dec) The admin card's rule: book whenever there is no live booking (never booked, refused or cancelled);
  // pending/failed/cancelled orders are refused by the draft anyway, so the button is not offered on them.
  const book = ship && !live && QQ_BOOKABLE.indexOf(o.status) !== -1;
  const act = (v, label, cls) => '<button type="button" class="btn ' + (cls || 'sec') + '" data-act="qqc" data-v="' + v + '">' + label + '</button>';
  const acts = (s && s.qq_id ? act('refresh', ic('refresh', 's') + 'Refresh') : '')
    + (ship && created && live ? act('label', ic('print', 's') + 'Label') : '')
    + (ship && s && s.cancellable ? act('rebook', 'Re-book…') + act('cancel', 'Cancel delivery…', 'sec danger') : '');
  const job = s ? (s.job === 'created' || (s.job === 'cancelled' && s.state) ? (s.state_label || s.job) : (QQ_JOB[s.job] || s.job)) : '';
  return '<section class="card qqc"><h4 class="sh">Delivery · Quiqup ' + qqIcons(st) + (q.mode === 'testing' || (s && s.test) ? ' <span class="tag">Test</span>' : '') + '</h4>'
    + (s ? '<div class="kv"><span>Status</span><span' + (s.done ? ' class="ok"' : '') + ' data-qq-st>' + esc(job) + '</span></div>'
      + (s.qq_id ? '<div class="kv"><span>Quiqup #</span><span>' + esc(s.qq_id) + '</span></div>' : '')
      + (s.service ? '<div class="kv"><span>Service</span><span>' + esc(s.service) + (s.parcels > 1 ? ' · ' + s.parcels + ' parcels' : '') + '</span></div>' : '')
      + (s.payment ? '<div class="kv"><span>Payment</span><span>' + esc(s.payment) + '</span></div>' : '')
      + (s.error && s.job !== 'created' ? '<p class="alert">' + esc(s.error) + '</p>' : '')
      + (s.tracking_url && live ? '<a class="lnk" href="' + esc(s.tracking_url) + '" target="_blank" rel="noopener noreferrer">' + ic('chev', 's') + 'Track the delivery</a>' : '')
      + (created && live && !s.cancellable && !s.done && s.dashboard ? '<a class="lnk" href="' + esc(s.dashboard) + '" target="_blank" rel="noopener noreferrer">' + ic('chev', 's') + 'Change in Quiqdash (a courier has it)</a>' : '')
      : '<p class="muted">Not scheduled with Quiqup yet.</p>')
    + (acts ? '<div class="btns qq-acts">' + acts + '</div>' : '')
    + (book ? '<div class="btns"><button type="button" class="btn pri wide" data-act="qq">' + QQ_TRUCK(true) + ' Schedule with Quiqup</button></div>' : '')
    + '</section>';
}
const QQ_BOOKABLE = ['processing', 'onhold', 'shipped', 'completed'];
const QQ_SHIPPED = ['shipped', 'completed'];
const QQ_JOB = { failed: 'Booking failed', queued: 'Waiting to send', creating: 'Sending to Quiqup…', cancelled: 'Cancelled' };

/* (29 Dec) The rest of the admin's Delivery card: one request each, the card redrawn from the answer. */
const QQ_ASK = {
  cancel: ['Cancel this delivery at Quiqup?', 'The courier booking is cancelled. The order itself is not changed, and nothing is refunded.', 'Cancel delivery'],
  rebook: ['Re-book this delivery?', 'The current Quiqup booking is cancelled and a new one is made with today\'s pickup and the shop\'s defaults.', 'Re-book'],
};
async function qqAction(host, b, what) {
  const id = O.id;
  if (what === 'label') { await busy(b, () => qqLabel(id)); return; }
  if (QQ_ASK[what] && !(await confirmSheet(QQ_ASK[what][0], QQ_ASK[what][1], QQ_ASK[what][2]))) return;
  await busy(b, async () => {
    const r = await api('POST', 'orders/' + id + '/quiqup/' + what, {});
    if (!r.ok) { toast(r.data.message || 'Quiqup refused.', true); return; }
    toast(r.data.message || 'Done');
    if (!O || O.id !== id) return;
    O.quiqup = r.data.quiqup;
    const card = $('.qqc', host);
    if (card) card.outerHTML = qqCard(O);
    const lr = L.rows.find((x) => x.id === id);
    if (lr && lr.qq !== null && lr.qq !== undefined) {
      const sh = O.quiqup && O.quiqup.shipment;
      lr.qq = sh && sh.live ? (sh.done ? 'done' : 'on') : 'none';
      repaintRow(lr);
    }
  });
}

/* The label PDF: fetched with the app's own headers (the API needs them), handed to the phone as a file. */
async function qqLabel(id) {
  let r;
  try {
    r = await fetch(S.base + '/api/orders/' + id + '/quiqup/label', { headers: { Accept: 'application/pdf, application/json', 'X-OA': '1', 'X-OA-CSRF': S.csrf }, credentials: 'same-origin', cache: 'no-store' });
  } catch (e) { toast('No connection. Check the network and try again.', true); return; }
  if (!r.ok || (r.headers.get('Content-Type') || '').indexOf('application/pdf') !== 0) {
    let m = '';
    try { m = (await r.json()).message || ''; } catch (e) { m = ''; }
    toast(m || 'No label.', true);
    return;
  }
  const url = URL.createObjectURL(await r.blob());
  const a = document.createElement('a');
  a.href = url; a.download = 'quiqup-label-' + (O ? O.number : id) + '.pdf';
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 60000);
  toast('Label downloaded');
}

/* The one list row, redrawn in place from L.rows (no request). */
function repaintRow(lr) {
  const el = document.querySelector('.row.ord[data-o="' + lr.id + '"]');
  if (!el) return;
  const t = document.createElement('div');
  paint(t, row(lr));
  if (t.firstChild) el.replaceWith(t.firstChild);
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function qqSheet() {
  const id = O.id;
  const shipped = QQ_SHIPPED.indexOf(O.status) !== -1;
  const r = await api('POST', 'orders/' + id + '/quiqup/preview', shipped ? { allow_shipped: true } : {});
  if (!r.ok) { toast(r.data.message || 'Could not open Quiqup.', true); return; }
  const j = r.data, w = j.row;
  const opt = (v, label, on) => '<option value="' + esc(v) + '"' + (on ? ' selected' : '') + '>' + esc(label) + '</option>';
  const svc = Object.keys(j.services).map((k) => opt(k, j.services[k], k === (w.service || j.default_service))).join('');
  const ems = j.emirates.map((e) => opt(e, e, e === w.emirate)).join('');
  sheet('Schedule with Quiqup', '<p class="hint">Order #' + esc(w.number) + ' · ' + esc(w.customer) + (w.cod_aed ? ' · Cash on delivery AED ' + esc(w.cod_aed) : ' · Prepaid') + (j.mode === 'testing' ? ' · Test mode' : '') + '</p>'
    + (w.blocks.length ? '<p class="alert" data-blocks>' + w.blocks.map(esc).join('<br>') + '</p>' : '')
    + (w.warns.length ? '<p class="muted">' + w.warns.map(esc).join('<br>') + '</p>' : '')
    + '<label class="fld"><span>Phone</span><span class="inp"><input name="phone" maxlength="40" inputmode="tel" value="' + esc(w.phone) + '"></span></label>'
    + '<label class="fld"><span>Address</span><span class="inp"><input name="address1" maxlength="300" value="' + esc(w.address1) + '"></span></label>'
    + (w.export ? '' : '<label class="fld"><span>Emirate</span><span class="inp"><select name="emirate">' + (w.emirate ? '' : opt('', 'Choose…', true)) + ems + '</select></span></label>')
    + '<label class="fld"><span>Service</span><span class="inp"><select name="service">' + svc + '</select></span></label>'
    + '<label class="fld"><span>Parcels</span><span class="inp"><input name="parcels" type="number" min="1" max="10" value="' + (w.parcels || 1) + '"></span></label>'
    + '<label class="fld"><span>Note for the driver</span><span class="inp"><input name="note" maxlength="250" value="' + esc(w.note) + '"></span></label>'
    + (shipped ? '<label class="chk"><input type="checkbox" name="allow_shipped"> Book it although the order is already ' + esc(stWord(O.status)) + '</label>' : '')
    + '<p class="alert" data-err hidden></p><button class="btn pri wide" type="button" data-book>Book with Quiqup</button>', (panel, close) => {
    const err = $('[data-err]', panel);
    const say = (t) => { err.hidden = false; err.textContent = t; };
    $('[data-book]', panel).addEventListener('click', (e) => busy(e.currentTarget, async () => {
      const v = (n) => { const el = panel.querySelector('[name=' + n + ']'); return el ? el.value.trim() : undefined; };
      const body = { phone: v('phone'), address1: v('address1'), service: v('service'), parcels: +v('parcels') || 1, note: v('note') };
      if (!w.export) body.emirate = v('emirate');
      const as = panel.querySelector('[name=allow_shipped]');
      if (as) body.allow_shipped = as.checked;
      const res = await api('POST', 'orders/' + id + '/quiqup/schedule', body);
      if (!res.ok) { say(res.data.message || 'That did not go through.'); return; }
      if (res.data.blocks.length) { say(res.data.blocks.join(' · ')); return; }
      if (!res.data.queued) { say(res.data.skipped || 'Not booked.'); return; }
      // Send it now, a few calls at most; whatever is still queued the minute cron sends.
      for (let i = 0; i < 4; i++) {
        const st = await api('POST', 'orders/' + id + '/quiqup/step', {});
        if (!st.ok || st.data.remaining === 0 || st.data.waiting > 0) break;
        await sleep(1500);
      }
      close();
      toast('Scheduled with Quiqup');
      if (O && O.id === id) await fetchOrder(id, false, true);
    }));
  }, 'qq');
}

/** Refresh the list quietly (the live poll found changes). */
export async function refreshOrdersList() {
  if (selecting() || !onScreen('orders')) return;
  await fetchOrders(true);
}
