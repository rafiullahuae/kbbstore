// Prices Updates: the Mac runner for Noon and Amazon.                               (Lane PRICES)
//
// Noon and Amazon refuse requests from servers, so this small program reads them from the owner's Mac, in the
// owner's own Google Chrome, in a window placed off-screen (the Mac stays usable: nothing pops up, nothing takes
// the keyboard), and sends what it saw to the shop over a signed channel:
//
//   POST <shop>/price-runner/v1/start    -> { check, links: [{ product, platform, url }] }
//   POST <shop>/price-runner/v1/results  <- up to 25 rows at a time
//   POST <shop>/price-runner/v1/finish   -> the shop compares with the last report and emails the changes
//
// Every request carries X-KBB-Timestamp, X-KBB-Nonce and X-KBB-Signature = hex HMAC-SHA256(key,
// ts \n nonce \n POST \n /price-runner/v1/<action> \n body). The key is made in the admin (Prices Updates ->
// Settings -> Make the key) and kept in ~/.kbb-price-runner/config.json, readable by this user only.
//
// The SHOP decides who counts as a seller ("Sold by noon"; Amazon.ae or Esthetica). This program only reports
// the seller's name exactly as the page shows it.
//
// Install and schedule: docs/PRICES-RUNNER.md.

import { createHmac, randomBytes } from 'node:crypto';
import { readFileSync, existsSync, mkdirSync, statSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const HOME = join(homedir(), '.kbb-price-runner');
const CONFIG = join(HOME, 'config.json');
const BATCH = 25;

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

async function call(cfg, action, payload) {
  const body = JSON.stringify(payload);
  const r = await fetch(cfg.shop + '/price-runner/v1/' + action, {
    method: 'POST', redirect: 'error',
    headers: Object.assign({ 'Content-Type': 'application/json', Accept: 'application/json' }, sign(cfg.key, action, body)),
    body,
  });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(action + ': HTTP ' + r.status + ' ' + (j.error || ''));
  return j;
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

async function readOne(page, link) {
  try {
    const res = await page.goto(link.url, { waitUntil: 'domcontentloaded', timeout: 45000 });
    await sleep(2500 + Math.random() * 2000);
    if (res && res.status() === 404) return { product: link.product, platform: link.platform, found: false, url: link.url };
    const r = link.platform === 'noon' ? await readNoon(page) : await readAmazon(page);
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

async function main() {
  const cfg = config();
  mkdirSync(join(HOME, 'profile'), { recursive: true });
  const start = await call(cfg, 'start', {});
  const links = (start.links || []).filter((l) => l && (l.platform === 'noon' || l.platform === 'amazon') && /^https:\/\//.test(l.url));
  console.log(new Date().toISOString(), 'check', start.check, '-', links.length, 'pages to read');

  // The owner's own Chrome, a profile of its own, a real window placed far off-screen.
  const ctx = await chromium.launchPersistentContext(join(HOME, 'profile'), {
    channel: 'chrome', headless: false, viewport: { width: 1280, height: 900 }, locale: 'en-AE', timezoneId: 'Asia/Dubai',
    args: ['--window-position=-2400,-2400', '--window-size=1280,900', '--no-first-run', '--no-default-browser-check'],
  });
  const page = ctx.pages()[0] || await ctx.newPage();
  let buf = [], done = 0;
  try {
    for (const l of links) {
      buf.push(await readOne(page, l));
      done++;
      if (buf.length >= BATCH) { await call(cfg, 'results', { check: start.check, results: buf }); buf = []; console.log('sent', done, 'of', links.length); }
      await sleep(1500 + Math.random() * 2500);
    }
    if (buf.length) await call(cfg, 'results', { check: start.check, results: buf });
    const fin = await call(cfg, 'finish', { check: start.check });
    console.log(new Date().toISOString(), 'finished:', fin.changes, 'changes, email', fin.email);
  } finally {
    await ctx.close();
  }
}

if (process.argv[1] && process.argv[1].endsWith('runner.mjs')) {
  main().catch((e) => { console.error(new Date().toISOString(), 'stopped:', e.message); process.exit(1); });
}
