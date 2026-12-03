/*
 * Lane OLP: the landing page beside the Source chip, at 390 and 1280, in the owner app (Orders list, an order, Cart
 * tracking list, a cart) and the console (Orders list, the order's Source panel, Cart Tracking list, a cart). Each
 * shot is measured: scrollWidth against the width, the landing link's box, and whether a real click on it lands on
 * the link (elementFromPoint), plus console errors.
 *
 *   sh tools/olp-preview.sh <port>
 *   BASE=http://127.0.0.1:<port> APP=/<owner-app-path> node tools/olp-shots.cjs
 */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, APP = process.env.APP, OUT = path.resolve(__dirname, '../docs/lane-olp');
fs.mkdirSync(OUT, { recursive: true });
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1';
const say = (s) => process.stdout.write(s + '\n');

/** The first element matching sel: its box, whether a click at its centre hits it, and the page width. */
const measure = (page, sel) => page.evaluate((sel) => {
  const el = [...document.querySelectorAll(sel)].find((e) => e.getBoundingClientRect().width > 0);
  const out = { scrollW: document.documentElement.scrollWidth, n: document.querySelectorAll(sel).length };
  if (!el) return out;
  el.scrollIntoView({ block: 'center' });
  const b = el.getBoundingClientRect(), h = document.elementFromPoint(b.left + Math.min(b.width / 2, 20), b.top + b.height / 2);
  return Object.assign(out, { text: el.textContent.trim(), href: el.getAttribute('href'), w: Math.round(b.width), h: Math.round(b.height), font: getComputedStyle(el).fontSize, hit: el === h || el.contains(h) });
}, sel);

async function ctxFor(browser, w) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2, userAgent: w === 390 ? IPHONE : undefined, isMobile: w === 390, hasTouch: w === 390 });
  await ctx.addInitScript(() => { delete Element.prototype.requestFullscreen; Object.defineProperty(Document.prototype, 'fullscreenEnabled', { get: () => false }); });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push('pageerror ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push('console ' + m.text()); });
  return { ctx, page, errors };
}

(async () => {
  const browser = await chromium.launch();

  for (const w of [390, 1280]) {
    /* ── owner app ─────────────────────────────────────────────── */
    const { ctx, page, errors } = await ctxFor(browser, w);
    await page.goto(BASE + APP + '/', { waitUntil: 'networkidle' });
    await page.waitForSelector('[data-enrol]');
    await page.fill('input[name=email]', 'owner@example.com');
    await page.fill('input[name=pin]', '482615');
    await page.fill('input[name=device_name]', 'olp-' + w);
    await Promise.all([page.waitForResponse((r) => r.url().endsWith('/api/enrol')), page.click('[data-enrol] button[type=submit]')]);
    await page.waitForTimeout(1500);
    await page.keyboard.press('Escape');

    await page.evaluate(() => { location.hash = '#/orders'; });
    await page.waitForSelector('.row.ord small.lnd', { timeout: 20000 });
    await page.waitForTimeout(600);
    await page.evaluate(() => document.querySelector('.list, [data-pl]')?.scrollIntoView());
    say(`owner app orders ${w}: ${JSON.stringify(await page.evaluate(() => ({ scrollW: document.documentElement.scrollWidth, rows: [...document.querySelectorAll('.row.ord')].slice(0, 8).map((r) => [r.querySelector('.rm b').textContent.split(' ')[0], r.querySelector('small.src')?.textContent || '', r.querySelector('small.lnd')?.textContent || '', Math.round(r.getBoundingClientRect().height)]) })))}`);
    await page.screenshot({ path: path.join(OUT, `owner-app-orders-${w}.png`) });

    const gid = await page.evaluate(() => { const r = [...document.querySelectorAll('.row.ord')].find((x) => /\/product\/anua/.test(x.textContent)); return r && r.dataset.o; });
    await page.evaluate((id) => { location.hash = '#/orders/' + id; }, gid);
    await page.waitForSelector('.lnd-kv a', { timeout: 20000 });
    await page.waitForTimeout(500);
    say(`owner app order ${w}: ${JSON.stringify(await measure(page, '.lnd-kv a'))}`);
    await page.waitForTimeout(300);
    await page.screenshot({ path: path.join(OUT, `owner-app-order-${w}.png`) });

    await page.evaluate(() => { location.hash = '#/carts'; });
    await page.waitForSelector('.ct-row small.lnd', { timeout: 20000 });
    await page.waitForTimeout(600);
    say(`owner app carts ${w}: ${JSON.stringify(await page.evaluate(() => ({ scrollW: document.documentElement.scrollWidth, rows: [...document.querySelectorAll('.ct-row')].slice(0, 7).map((r) => [r.querySelector('small.src')?.textContent || '', r.querySelector('small.lnd')?.textContent || '']) })))}`);
    await page.screenshot({ path: path.join(OUT, `owner-app-carts-${w}.png`) });
    await page.click('.ct-row');
    await page.waitForSelector('.ct-sheet .lnd-kv a', { timeout: 20000 });
    await page.waitForTimeout(700);
    say(`owner app cart sheet ${w}: ${JSON.stringify(await measure(page, '.ct-sheet .lnd-kv a'))}`);
    await page.screenshot({ path: path.join(OUT, `owner-app-cart-${w}.png`) });
    say(`owner app ${w} errors: ${errors.length ? errors.join(' | ') : 'none'}`);
    await ctx.close();

    /* ── console ──────────────────────────────────────────────── */
    const c = await ctxFor(browser, w);
    const p = c.page;
    await p.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
    await p.fill('input[name=email]', 'owner@preview.test');
    await p.fill('input[name=password]', 'preview-secret-1');
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.click('button[type=submit], input[type=submit]')]);
    await p.goto(BASE + '/admin#orders', { waitUntil: 'networkidle' });
    await p.waitForTimeout(800);
    await p.evaluate(() => window.go('orders'));
    await p.waitForSelector('a.ol-land', { timeout: 20000 });
    await p.waitForTimeout(800);
    say(`console orders ${w}: ${JSON.stringify(await measure(p, 'a.ol-land'))}`);
    await p.screenshot({ path: path.join(OUT, `console-orders-${w}.png`) });

    const oid = await p.evaluate(async () => {
      const j = await (await fetch('/admin-api/orders-list?source=google', { headers: { Accept: 'application/json' } })).json();
      const o = j.orders.find((x) => x.landing && /anua/.test(x.landing.path)); return o && o.id;
    });
    await p.goto(BASE + '/admin?o=' + oid + '#orders/' + oid, { waitUntil: 'networkidle' });
    await p.waitForSelector('a.od-land', { timeout: 20000 });
    await p.waitForTimeout(800);
    say(`console order ${w}: ${JSON.stringify(await measure(p, 'a.od-land'))}`);
    await p.evaluate(() => document.getElementById('odAttr').scrollIntoView({ block: 'center' }));
    await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(OUT, `console-order-${w}.png`) });

    await p.evaluate(() => window.go('carttracking'));
    await p.waitForSelector('.ctk-src a', { timeout: 20000 });
    await p.waitForTimeout(800);
    say(`console carts ${w}: ${JSON.stringify(await measure(p, '.ctk-src a'))}`);
    await p.evaluate(() => document.querySelector('.ctk-src').scrollIntoView({ block: 'center' }));
    await p.screenshot({ path: path.join(OUT, `console-carts-${w}.png`) });
    // Open the first cart with a source: its page carries the same line in the Visitor card.
    await p.evaluate(() => { const tr = document.querySelector('.ctk-src').closest('tr[data-ctk-open]'); tr.querySelector('.ctk-agent, .nm').click(); });
    await p.waitForTimeout(1500);
    say(`console cart ${w}: ${JSON.stringify(await measure(p, '.ctk-sec .ctk-src a'))}`);
    await p.screenshot({ path: path.join(OUT, `console-cart-${w}.png`) });
    say(`console ${w} errors: ${c.errors.length ? c.errors.join(' | ') : 'none'}`);
    await c.ctx.close();
  }
  await browser.close();
})();
