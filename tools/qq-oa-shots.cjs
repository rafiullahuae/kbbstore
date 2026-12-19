/* 2.60.726: the delivered tick on Store -> Orders, and Quiqup in the owner app (list icons, the Delivery card,
   Schedule with Quiqup). sh tools/qq-preview.sh, seed one delivered + one in-transit booking and an owner-app
   member (PIN 482613), then BASE=http://127.0.0.1:<port> APP=/<owner-app-path> node tools/qq-oa-shots.cjs */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, APP = process.env.APP, OUT = path.resolve(__dirname, '../docs/lane-qq-fix');
fs.mkdirSync(OUT, { recursive: true });
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1';

(async () => {
  const browser = await chromium.launch();
  const report = [];
  for (const w of [390, 1280]) {
    const mobile = w === 390;
    const ctx = await browser.newContext({ viewport: { width: w, height: mobile ? 844 : 900 }, deviceScaleFactor: 2, userAgent: mobile ? IPHONE : undefined, isMobile: mobile, hasTouch: mobile });
    await ctx.addInitScript(() => { delete Element.prototype.requestFullscreen; Object.defineProperty(Document.prototype, 'fullscreenEnabled', { get: () => false }); });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push('pageerror ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console ' + m.text()); });
    page.on('response', (r) => { if (r.status() >= 400 && !r.url().includes('/quiqup/schedule')) errors.push(r.status() + ' ' + r.url()); });

    // Admin: Store -> Orders
    await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
    await page.fill('input[name=email]', 'owner@preview.test');
    await page.fill('input[name=password]', 'preview-secret-1');
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit], input[type=submit]')]);
    await page.evaluate(() => window.go('orders'));
    await page.waitForSelector('.olqd', { state: 'attached', timeout: 20000 });
    await page.waitForTimeout(600);
    const adm = await page.evaluate(() => ({ trucks: document.querySelectorAll('.olqq:not(.olqd)').length, ticks: [...document.querySelectorAll('.olqd')].map((t) => t.closest('td').querySelector('.ollink').textContent), scrollW: document.documentElement.scrollWidth }));
    await page.locator('.olqd').first().scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${OUT}/orders-list-delivered-tick-${w}.png` });

    // Owner app
    await page.goto(BASE + APP + '/', { waitUntil: 'networkidle' });
    await page.waitForSelector('[data-enrol]');
    await page.fill('input[name=email]', 'owner@preview.test');
    await page.fill('input[name=pin]', '482613');
    const dn = await page.$('input[name=device_name]');
    if (dn) await dn.fill('qq-' + w);
    await Promise.all([page.waitForResponse((r) => r.url().endsWith('/api/enrol')), page.click('[data-enrol] button[type=submit]')]);
    await page.waitForTimeout(1500);
    await page.keyboard.press('Escape');
    await page.evaluate(() => { location.hash = '#/orders'; });
    await page.waitForSelector('.row.ord .qqi', { timeout: 20000 });
    await page.waitForTimeout(500);
    const list = await page.evaluate(() => [...document.querySelectorAll('.row.ord')].slice(0, 8).map((r) => { const q = r.querySelector('.qqi'); return [r.querySelector('.rm b').childNodes[0].textContent.trim(), q ? q.getAttribute('aria-label') : null]; }));
    await page.screenshot({ path: `${OUT}/oa-orders-list-${w}.png` });

    const open = async (id) => { await page.evaluate((id) => { location.hash = '#/orders/' + id; }, id); await page.waitForSelector('.qqc', { timeout: 20000 }); await page.waitForTimeout(500); };
    await open(8);
    await page.locator('.qqc').last().scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${OUT}/oa-delivery-card-delivered-${w}.png` });
    await open(6);
    await page.locator('.qqc').last().scrollIntoViewIfNeeded();
    const btn = await page.evaluate(() => { const b = [...document.querySelectorAll('.qqc [data-act="qq"]')].pop(); if (!b) return null; const r = b.getBoundingClientRect(), h = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); return { h: Math.round(r.height), w: Math.round(r.width), clickable: h === b || b.contains(h) }; });
    await page.screenshot({ path: `${OUT}/oa-schedule-button-${w}.png` });
    await page.locator('.qqc [data-act="qq"]').last().click();
    await page.waitForSelector('.sheet.open [data-book]', { timeout: 20000 });
    await page.waitForTimeout(500);
    await page.screenshot({ path: `${OUT}/oa-schedule-sheet-${w}.png` });
    const sheetW = await page.evaluate(() => document.documentElement.scrollWidth);
    report.push({ w, admin: adm, list, button: btn, sheetScrollW: sheetW, errors });
    await ctx.close();
  }
  await browser.close();
  console.log(JSON.stringify(report, null, 1));
})().catch((e) => { console.error(e); process.exit(1); });
