/* Lane GRD (the owner, 3 Dec 2026: "the gifts product should move up and down ... changing the positions inside the
   boxes"). Against FG_SEED=grd-seed.php sh tools/fg-preview.sh <port>:
     shop    the cart page's free gifts box, list open, for the AED 2,000 band -- BEFORE any move (390 + 1280)
     admin   1280: Ranges & gifts, AED 2,000, the Full size box with its arrows; Move up on the third full-size gift
             (one POST), the box and the preview after. 390: the same screen, Move down on the first mini.
     shop    the same cart box AFTER, in the new order (390 + 1280)
     owner   390: Free gifts -> AED 2,000 -> the Full size box with its arrows; Move up -> after
   Measures: each arrow clickable on the first try (elementFromPoint), requests per move, scrollWidth, console errors.
   BASE=http://127.0.0.1:<port> APP=/<owner-app-path> node tools/grd-shots.cjs */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const BASE = process.env.BASE, APP = process.env.APP, OUT = path.resolve(__dirname, '../docs/lane-grd');
fs.mkdirSync(OUT, { recursive: true });
const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1';
const EXE = undefined;   // playwright's own Chromium
const hitFn = (sel) => { const el = document.querySelector(sel); if (!el) return null; el.scrollIntoView({ block: 'center' }); const b = el.getBoundingClientRect(), h = document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2); return h === el || el.contains(h); };
const report = [];

async function shop(browser, w, tag) {
  const ctx = await browser.newContext({ userAgent: UA, viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: w === 390 ? 2 : 1 });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  await page.goto(BASE + '/', { waitUntil: 'domcontentloaded' });
  const pid = Number(process.env.PID);   // the seed's 'Glow Ritual Set 2400' (fg-band-2400): a basket in the AED 2,000 band
  const s = await page.evaluate(async (id) => (await fetch((window.KBB && window.KBB.base || '') + '/api/cart/add', { method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.KBB.csrf }, body: JSON.stringify({ product_id: id, quantity: 1 }) })).status, pid);
  await page.goto(BASE + '/cart/', { waitUntil: 'networkidle' });
  const f = page.locator('main .fgb').filter({ visible: true }).first();
  await f.scrollIntoViewIfNeeded();
  await f.locator('.fgb-th .fgb-tg').click();
  await page.waitForTimeout(250);
  const names = await f.evaluate((x) => [...x.querySelectorAll('.fgb-ls .fgb-ln')].map((n) => n.textContent.trim()));
  await f.screenshot({ path: `${OUT}/shop-${w}-${tag}.png` });
  report.push({ shop: tag, w, add: s, names, scrollW: await page.evaluate(() => document.documentElement.scrollWidth), errors });
  await ctx.close();
}

async function login(page) {
  await page.goto(BASE + '/admin/login');
  await page.fill('#email', 'owner@example.com');
  await page.fill('#password', 'preview-password');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
}

async function admin(browser, w, box, name, dir) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: w === 390 ? 2 : 1 });
  const page = await ctx.newPage();
  const errors = [], posts = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  page.on('request', (r) => { if (r.method() !== 'GET' && r.url().includes('/admin-api/')) posts.push(r.method() + ' ' + r.url().replace(BASE, '')); });
  await login(page);
  await page.evaluate(() => window.go('freegifts'));
  await page.waitForSelector('.fg-tab', { timeout: 20000 });
  await page.locator('.fg-tab', { hasText: 'Ranges' }).first().click();
  const rid = await page.evaluate(async () => (await (await fetch('/admin-api/free-gifts', { headers: { Accept: 'application/json' } })).json()).ranges.find((r) => r.min === 2000).id);
  await page.click('[data-fk="rt-' + rid + '"]');
  await page.waitForSelector('.fg-box.k-' + box + ' .fg-mv', { timeout: 10000 });
  const state = () => page.evaluate((b) => {
    const bx = document.querySelector('.fg-box.k-' + b);
    return { box: [...bx.querySelectorAll(':scope > .fg-gi .fg-gi-n b')].map((n) => n.textContent),
      preview: [...document.querySelectorAll('.fgp-list .fgp-n, .fgp-list b')].map((n) => n.textContent).filter(Boolean).slice(0, 12),
      arrows: [...bx.querySelectorAll(':scope > .fg-gi .fg-mv button')].map((x) => (x.disabled ? '-' : '+')).join(''),
      rowH: Math.round(bx.querySelector('.fg-gi').getBoundingClientRect().height), scrollW: document.documentElement.scrollWidth };
  }, box);
  const sel = await page.evaluate(([b, n, d]) => {
    const row = [...document.querySelectorAll('.fg-box.k-' + b + ' > .fg-gi')].find((r) => r.textContent.includes(n));
    return '[data-fk="' + row.querySelector('.fg-mv button[aria-label^="Move ' + d + '"]').getAttribute('data-fk') + '"]';
  }, [box, name, dir]);
  const before = await state();
  const clickable = await page.evaluate(hitFn, sel);
  await page.locator('.fg-box.k-' + box).scrollIntoViewIfNeeded();
  await page.waitForTimeout(200);
  await page.screenshot({ path: `${OUT}/admin-${w}-1-before.png` });
  await page.locator('.fg-box.k-' + box).screenshot({ path: `${OUT}/admin-${w}-1-box-before.png` });
  const n0 = posts.length;
  const [res] = await Promise.all([page.waitForResponse((r) => r.url().includes('/move')), page.click(sel)]);
  await page.waitForTimeout(600);
  const after = await state();
  await page.locator('.fg-box.k-' + box).scrollIntoViewIfNeeded();
  await page.screenshot({ path: `${OUT}/admin-${w}-2-after.png` });
  await page.locator('.fg-box.k-' + box).screenshot({ path: `${OUT}/admin-${w}-2-box-after.png` });
  const pv = page.locator('.fgp-list').first();
  if (await pv.count()) { await page.locator('.fgp-tg').first().click().catch(() => {}); await page.waitForTimeout(200); await page.locator('.fgp').first().screenshot({ path: `${OUT}/admin-${w}-3-preview-after.png` }).catch(() => {}); }
  report.push({ admin: w, moved: name + ' ' + dir, status: res.status(), requests: posts.slice(n0), clickable, focusKept: await page.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-fk')), before, after, errors });
  await ctx.close();
}

async function ownerApp(browser) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, userAgent: IPHONE, isMobile: true, hasTouch: true });
  await ctx.addInitScript(() => { delete Element.prototype.requestFullscreen; Object.defineProperty(Document.prototype, 'fullscreenEnabled', { get: () => false }); });
  const page = await ctx.newPage();
  const errors = [], posts = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  page.on('request', (r) => { if (r.method() === 'POST' && r.url().includes('/api/gifts')) posts.push(r.url().replace(BASE, '')); });
  await page.goto(BASE + APP, { waitUntil: 'networkidle' });
  await page.waitForSelector('[data-enrol]');
  await page.fill('input[name=email]', 'owner@example.com');
  await page.fill('input[name=pin]', '482615');
  await page.fill('input[name=device_name]', 'grd');
  await Promise.all([page.waitForResponse((r) => r.url().endsWith('/api/enrol')), page.click('[data-enrol] button[type=submit]')]);
  await page.waitForTimeout(1500);
  await page.keyboard.press('Escape');
  await page.evaluate(() => { location.hash = '#/gifts'; });
  await page.waitForTimeout(1500);
  const rid = await page.evaluate(() => { const a = [...document.querySelectorAll('a[href^="#/gifts/"]')].find((x) => /2,?000/.test(x.textContent)); return a ? a.getAttribute('href') : null; });
  await page.evaluate((h) => { location.hash = h; }, rid);
  await page.waitForSelector('.g-box.k-full .g-mv', { timeout: 15000 });
  const state = () => page.evaluate(() => ({ full: [...document.querySelectorAll('.g-box.k-full > .g-gi .g-gn b')].map((n) => n.textContent),
    gets: [...document.querySelectorAll('.card .kv span:first-child')].map((n) => n.textContent).slice(0, 10), scrollW: document.documentElement.scrollWidth }));
  const before = await state();
  const sel = '.g-box.k-full > .g-gi:nth-of-type(2) [data-gmv][data-d="up"]';
  const target = await page.evaluate((s) => { const b = document.querySelector(s); b.scrollIntoView({ block: 'center' }); return b.getAttribute('aria-label'); }, sel);
  const clickable = await page.evaluate(hitFn, sel);
  await page.waitForTimeout(250);
  await page.screenshot({ path: `${OUT}/oa-390-1-before.png` });
  const n0 = posts.length;
  const [res] = await Promise.all([page.waitForResponse((r) => r.url().includes('/move')), page.click(sel)]);
  await page.waitForTimeout(700);
  await page.evaluate(() => document.querySelector('.g-box.k-full').scrollIntoView({ block: 'center' }));
  await page.waitForTimeout(200);
  await page.screenshot({ path: `${OUT}/oa-390-2-after.png` });
  report.push({ ownerApp: 390, target, status: res.status(), requests: posts.slice(n0), clickable, before, after: await state(), errors });
  await ctx.close();
}

(async () => {
  const browser = await chromium.launch({ executablePath: EXE });
  await shop(browser, 1280, 'before');
  await shop(browser, 390, 'before');
  await admin(browser, 1280, 'full', 'Rose PDRN', 'up');
  await admin(browser, 390, 'mini', 'Black Rice', 'down');
  await shop(browser, 1280, 'after');
  await shop(browser, 390, 'after');
  await ownerApp(browser);
  await browser.close();
  fs.writeFileSync(path.join(OUT, 'report.json'), JSON.stringify(report, null, 1));
  console.log(JSON.stringify(report, null, 1));
})().catch((e) => { console.error(e); process.exit(1); });
