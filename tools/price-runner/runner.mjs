// Prices Updates: the Mac runner for Noon and Amazon.                               (Lane PRICES)
//
// Noon and Amazon refuse requests from servers, so this small program reads them from the owner's Mac, in the
// owner's own Google Chrome, in a window placed off-screen (the Mac stays usable: nothing pops up, nothing takes
// the keyboard), and sends what it saw to the shop over a signed channel:
//
//   POST <shop>/price-runner/v1/wanted   -> { run } -- asked once a minute by launchd (--if-wanted): true after Start in
//                                           the admin or owner app, the shop's schedule, or newly added products
//   POST <shop>/price-runner/v1/start    -> { check, links: [{ product, platform, url }], search: [{ product, platform, query }] }
//   POST <shop>/price-runner/v1/suggest  <- what each search's results page listed; the SHOP picks the match (stored
//                                           unconfirmed) and answers with the new pages to read in this run
//   POST <shop>/price-runner/v1/results  <- 5 rows at a time
//   POST <shop>/price-runner/v1/finish   -> the shop compares with the last report and emails the changes
//
// Every request carries X-KBB-Timestamp, X-KBB-Nonce and X-KBB-Signature = hex HMAC-SHA256(key,
// ts \n nonce \n POST \n /price-runner/v1/<action> \n body). The key is made in the admin (Prices Updates ->
// Settings -> Make the key) and kept in ~/.kbb-price-runner/config.json, readable by this user only.
//
// The SHOP decides who counts as a seller ("Sold by noon"; Amazon.ae or Esthetica). This program only reports
// the seller's name exactly as the page shows it.
//
// Install: docs/PRICES-RUNNER.md. launchd runs `runner.mjs --if-wanted` every minute; it exits at once unless the shop
// asks for a run, so pressing Start on the website is all it takes. A lock file keeps two runs off one Chrome profile.

import { createHmac, randomBytes } from 'node:crypto';
import { readFileSync, existsSync, mkdirSync, statSync, openSync, closeSync, writeSync, unlinkSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const HOME = join(homedir(), '.kbb-price-runner');
const CONFIG = join(HOME, 'config.json');
const BATCH = 5; // sent every 5 searches / pages, so the shop's progress bar moves while the Mac works
const LOCK = join(HOME, 'run.lock');

const alive = (pid) => { try { process.kill(pid, 0); return true; } catch (e) { return e.code === 'EPERM'; } };
/** One run at a time: a second one would fight the first over the Chrome profile. A lock left by a dead run is taken over. */
export function takeLock(file = LOCK) {
  for (let i = 0; i < 2; i++) {
    try { const fd = openSync(file, 'wx', 0o600); writeSync(fd, String(process.pid)); closeSync(fd); return true; }
    catch (e) {
      if (e.code !== 'EEXIST') throw e;
      let pid = 0; try { pid = parseInt(readFileSync(file, 'utf8'), 10) || 0; } catch {}
      if (pid && alive(pid)) return false;
      try { unlinkSync(file); } catch {}
    }
  }
  return false;
}
export function dropLock(file = LOCK) { try { if (parseInt(readFileSync(file, 'utf8'), 10) === process.pid) unlinkSync(file); } catch {} }

function config() {
  if (!existsSync(CONFIG)) throw new Error('No ' + CONFIG + '. See docs/PRICES-RUNNER.md, step 2.');
  const mode = statSync(CONFIG).mode & 0o077;
  if (mode !== 0) throw new Error(CONFIG + ' can be read by other users. Run: chmod 600 ' + CONFIG);
  const c = JSON.parse(readFileSync(CONFIG, 'utf8'));
  if (!/^https:\/\/[a-z0-9.-]+(\/[A-Za-z0-9._~\/-]*)?$/.test(c.shop || '')) throw new Error('config.json: "shop" must be the shop\'s https address, e.g. https://kbeautybliss.com');
  if (!/^[a-f0-9]{64}$/.test(c.key || '')) throw new Error('config.json: "key" must be the 64-character key from the admin.');
  return { shop: c.shop.replace(/\/+$/, ''), key: c.key };
}

export function sign(key, action, body, ts = Math.floor(Date.now() / 1000), nonce = randomBytes(18).toString('base64url')) {
  const msg = ts + '\n' + nonce + '\nPOST\n/price-runner/v1/' + action + '\n' + body;
  return { 'X-KBB-Timestamp': String(ts), 'X-KBB-Nonce': nonce, 'X-KBB-Signature': createHmac('sha256', key).update(msg).digest('hex') };
}

/** One signed call. A dropped connection or a busy server (5xx) is tried again, 3 times in all, each with a fresh
 *  nonce; a refusal (4xx) is final. A Wi-Fi blip no longer ends a run half way. */
async function call(cfg, action, payload) {
  const body = JSON.stringify(payload);
  for (let attempt = 1; ; attempt++) {
    let r;
    try {
      r = await fetch(cfg.shop + '/price-runner/v1/' + action, {
        method: 'POST', redirect: 'error', signal: AbortSignal.timeout(60000),
        headers: Object.assign({ 'Content-Type': 'application/json', Accept: 'application/json' }, sign(cfg.key, action, body)),
        body,
      });
    } catch (e) {
      if (attempt >= 3) throw new Error(action + ': ' + e.message);
      await sleep(5000 * attempt);
      continue;
    }
    const j = await r.json().catch(() => ({}));
    if (r.ok) return j;
    if (r.status < 500 || attempt >= 3) throw new Error(action + ': HTTP ' + r.status + ' ' + (j.error || ''));
    await sleep(5000 * attempt);
  }
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const money = (s) => {
  const m = String(s || '').replace(/,/g, '').match(/(\d+(?:\.\d{1,2})?)/);
  if (!m) return null;
  const f = Math.round(parseFloat(m[1]) * 100);
  return f > 0 && f <= 1000000 ? f : null;
};
const clip = (s, n = 120) => (s == null ? null : String(s).replace(/\s+/g, ' ').trim().slice(0, n) || null);

/** What a Noon product page shows: price, the old price, in stock, and the "Sold by" name. */
async function readNoon(page) {
  return page.evaluate(() => {
    const txt = (el) => (el ? el.textContent : '');
    const q = (s) => document.querySelector(s);
    const price = txt(q('[data-qa="div-price-now"]')) || txt(q('.priceNow')) || (q('meta[itemprop="price"]') || {}).content || '';
    const was = txt(q('[data-qa="div-price-was"]')) || txt(q('.priceWas'));
    let seller = '';
    for (const el of document.querySelectorAll('div,span,p,a')) {
      if (el.children.length < 4 && /^\s*sold by\s*$/i.test(el.firstChild && el.firstChild.textContent || '')) { seller = el.textContent.replace(/sold by/i, ''); break; }
    }
    if (!seller) { const m = document.body.innerText.match(/Sold by\s*\n?\s*([^\n]{2,80})/i); if (m) seller = m[1]; }
    const body = document.body.innerText;
    const out = /out of stock|currently unavailable|sold out/i.test(body) && !/add to cart/i.test(body);
    const gone = /page you are looking for|product not found|no longer available/i.test(body);
    return { price, was, seller, out, gone };
  });
}

/** What an Amazon.ae product page shows. */
async function readAmazon(page) {
  return page.evaluate(() => {
    const txt = (s) => { const el = document.querySelector(s); return el ? el.textContent : ''; };
    const price = txt('#corePrice_feature_div .a-price .a-offscreen') || txt('#corePriceDisplay_desktop_feature_div .a-price .a-offscreen') || txt('#price_inside_buybox') || txt('.a-price .a-offscreen');
    const was = txt('#corePriceDisplay_desktop_feature_div .basisPrice .a-offscreen') || txt('.a-price.a-text-price .a-offscreen');
    let seller = txt('#merchantInfoFeature_feature_div .offer-display-feature-text-message') || txt('#sellerProfileTriggerId') || txt('#tabular-buybox .tabular-buybox-text[tabular-attribute-name="Sold by"]');
    if (!seller) { const m = (txt('#merchant-info') || '').match(/sold by\s+([^.]+)/i); if (m) seller = m[1]; }
    const avail = txt('#availability');
    const out = /currently unavailable|out of stock/i.test(avail) || !document.querySelector('#add-to-cart-button, #buy-now-button');
    const gone = /looking for something\?|page not found|dogs of amazon/i.test(document.body.innerText) && !price;
    return { price, was, seller, out, gone };
  });
}

/** Open a page and move on the moment what we came for is on it (16 Dec 2026: no fixed waits any more -- a page that
 *  shows its price in 1.5 s is read in 1.5 s). `ready` is the price (or the results list); `settle` a short grace for a
 *  page that keeps drawing after it. Pictures, video and fonts are never downloaded (see main()). */
async function open(page, url, ready, settle = 0) {
  let res = null;
  for (let attempt = 0; attempt < 2; attempt++) {
    try {
      res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 });
      break;
    } catch (e) {
      if (attempt === 1 || !/timeout|interrupted|ERR_/i.test(e.message)) throw e;
      await sleep(3000);
    }
  }
  if (ready) await page.waitForSelector(ready, { timeout: 15000 }).catch(() => {});
  if (settle) await sleep(settle);
  return res;
}

const READY = {
  noon: '[data-qa="div-price-now"], .priceNow, [data-qa="pdp-add-to-cart-revamp"]',
  amazon: '#corePrice_feature_div .a-price, #corePriceDisplay_desktop_feature_div .a-price, #price_inside_buybox, #availability',
};

/** evaluate() again if the page navigated underneath it (Noon's own reload). */
async function settled(fn) {
  for (let i = 0; ; i++) {
    try { return await fn(); } catch (e) {
      if (i >= 3 || !/context was destroyed|navigation/i.test(e.message)) throw e;
      await sleep(2500);
    }
  }
}

/** Read one saved page: open it, wait for the price and the seller, take them, move on. A page that showed no price
 *  is given one more try before it is reported as unreadable. */
export async function readOne(page, link, retry = true) {
  try {
    const res = await open(page, link.url, READY[link.platform]);
    if (res && res.status() === 404) return { product: link.product, platform: link.platform, found: false, url: link.url };
    // the seller line can draw a moment after the price: wait for it, at most 3 s, and only while it is missing
    await page.waitForFunction(() => /sold by|ships from|unavailable|out of stock/i.test(document.body ? document.body.innerText : ''), null, { timeout: 3000 }).catch(() => {});
    const r = await settled(() => (link.platform === 'noon' ? readNoon(page) : readAmazon(page)));
    if (retry && money(r.price) === null && !r.out && !r.gone) { await sleep(1500); return readOne(page, link, false); }
    if (r.gone) return { product: link.product, platform: link.platform, found: false, url: link.url };
    const price = money(r.price), was = money(r.was);
    if (price === null && !r.out) return { product: link.product, platform: link.platform, found: false, url: link.url, error: 'no price on the page' };
    const row = { product: link.product, platform: link.platform, found: true, in_stock: !r.out && price !== null, seller: clip(r.seller), url: link.url };
    if (price !== null) row.price_fils = price;
    if (was !== null && price !== null && was > price) row.was_fils = was;
    return row;
  } catch (e) {
    return { product: link.product, platform: link.platform, found: false, url: link.url, error: clip('could not open the page: ' + e.message, 180) };
  }
}

/** A site's search results: up to 8 [{url, title}] exactly as listed. The shop decides which one, if any, is the product. */
export async function search(page, platform, query) {
  try {
    if (platform === 'noon') {
      await open(page, 'https://www.noon.com/uae-en/search/?q=' + encodeURIComponent(query), 'a[href*="/p/"]', 800);
      return await settled(() => page.evaluate(() => {
        const seen = new Set(), out = [];
        for (const a of document.querySelectorAll('a[href*="/p/"]')) {
          const href = a.href.split('?')[0];
          if (seen.has(href) || out.length >= 8) continue;
          seen.add(href);
          const t = a.querySelector('[data-qa="product-name"], h2, h3');
          out.push({ url: a.href, title: (t ? t.innerText : a.innerText).replace(/\s+/g, ' ').trim().slice(0, 300) });
        }
        return out;
      }));
    }
    await open(page, 'https://www.amazon.ae/s?k=' + encodeURIComponent(query), '[data-component-type="s-search-result"]', 500);
    return await settled(() => page.evaluate(() => [...document.querySelectorAll('[data-component-type="s-search-result"]')]
      .filter((x) => /^[A-Z0-9]{10}$/.test(x.getAttribute('data-asin') || '') && !x.querySelector('.puis-sponsored-label-text, .s-sponsored-label-text'))
      .slice(0, 8).map((x) => {
        const asin = x.getAttribute('data-asin');
        const t = x.querySelector('[data-cy="title-recipe"]') || x.querySelector('h2');
        return { url: 'https://www.amazon.ae/dp/' + asin, title: (t ? t.innerText : '').replace(/\s+/g, ' ').trim().slice(0, 300) };
      })));
  } catch (e) {
    console.log('search failed', platform, query, '-', clip(e.message, 100));
    return [];
  }
}

async function main() {
  const cfg = config();
  mkdirSync(join(HOME, 'profile'), { recursive: true });
  const start = await call(cfg, 'start', {});
  const ok = (l) => l && (l.platform === 'noon' || l.platform === 'amazon') && /^https:\/\//.test(l.url);
  const links = (start.links || []).filter(ok);
  const todo = (start.search || []).filter((s) => s && (s.platform === 'noon' || s.platform === 'amazon') && typeof s.query === 'string');
  console.log(new Date().toISOString(), 'check', start.check, '-', links.length, 'pages to read,', todo.length, 'searches');

  // The owner's own Chrome, a profile of its own, a real window -- minimised to the Dock the moment it opens. Hidden
  // (headless) Chrome is not an option: Amazon answers it with a "continue shopping" page instead of the product
  // (measured 16 Dec). Minimised reads exactly like a window on screen, and the three flags keep Chrome from slowing
  // a minimised page down.
  const ctx = await chromium.launchPersistentContext(join(HOME, 'profile'), {
    channel: 'chrome', headless: false, viewport: { width: 1280, height: 900 }, locale: 'en-AE', timezoneId: 'Asia/Dubai',
    args: ['--window-position=-2400,-2400', '--window-size=1280,900', '--no-first-run', '--no-default-browser-check',
      '--disable-background-timer-throttling', '--disable-renderer-backgrounding', '--disable-backgrounding-occluded-windows'],
  });
  // Only the words and numbers are read, so pictures, video and fonts are never fetched: most of a product page's
  // weight, and most of the time it took to open.
  await ctx.route('**/*', (route) => (['image', 'media', 'font'].includes(route.request().resourceType()) ? route.abort() : route.continue()));
  const page = ctx.pages()[0] || await ctx.newPage();
  try {
    const cdp = await ctx.newCDPSession(page);
    const { windowId } = await cdp.send('Browser.getWindowForTarget');
    await cdp.send('Browser.setWindowBounds', { windowId, bounds: { windowState: 'minimized' } });
  } catch (e) { console.log('could not minimise the window:', clip(e.message, 100)); }
  let buf = [], done = 0;
  try {
    // Amazon answers a cold deep link with its "Sorry" page; a visit to the home page first sets it up.
    if (links.some((l) => l.platform === 'amazon') || todo.some((s) => s.platform === 'amazon')) {
      await open(page, 'https://www.amazon.ae/').catch(() => {});
    }
    let sug = [];
    for (const s of todo) {
      sug.push({ product: s.product, platform: s.platform, candidates: await search(page, s.platform, s.query) });
      if (sug.length >= BATCH) { const r = await call(cfg, 'suggest', { check: start.check, suggestions: sug }); links.push(...(r.links || []).filter(ok)); sug = []; }
      await sleep(900 + Math.random() * 900);   // a person's pace between searches, not a robot's
    }
    if (sug.length) { const r = await call(cfg, 'suggest', { check: start.check, suggestions: sug }); links.push(...(r.links || []).filter(ok)); }
    if (todo.length) console.log(new Date().toISOString(), 'searched', todo.length, '- now', links.length, 'pages to read');
    for (const l of links) {
      buf.push(await readOne(page, l));
      done++;
      if (buf.length >= BATCH) { await call(cfg, 'results', { check: start.check, results: buf }); buf = []; console.log('sent', done, 'of', links.length); }
      await sleep(600 + Math.random() * 700);
    }
    if (buf.length) await call(cfg, 'results', { check: start.check, results: buf });
    const fin = await call(cfg, 'finish', { check: start.check });
    console.log(new Date().toISOString(), 'finished:', fin.changes, 'changes, email', fin.email);
  } finally {
    await ctx.close();
  }
}

async function entry() {
  const polled = process.argv.includes('--if-wanted');
  if (!takeLock()) { if (!polled) console.log('Another run is already going.'); return; }
  try {
    if (polled) {
      // Once a minute: quiet unless there is work. Offline or asleep is not an error worth a log line a minute.
      let w;
      try { w = await call(config(), 'wanted', {}); } catch { return; }
      if (!w || w.run !== true) return;
      console.log(new Date().toISOString(), 'the shop asked for a check');
    }
    await main();
  } finally {
    dropLock();
  }
}

if (process.argv[1] && process.argv[1].endsWith('runner.mjs')) {
  entry().catch((e) => { console.error(new Date().toISOString(), 'stopped:', e.message); dropLock(); process.exit(1); });
}
