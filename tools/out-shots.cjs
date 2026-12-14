/*
 * (14 Dec) The "Phone / address updated" tab on Store -> Orders and the "Updated" chip in the owner app, at 1280
 * and 390: before (All) and after (the tab picked), with scrollWidth, the rows listed, a real click on the chip and
 * console errors.  sh tools/out-preview.sh; BASE=http://127.0.0.1:<port> APP=/<owner-app-path> node tools/out-shots.cjs
 */
const fs = require('node:fs');
const { chromium } = require('playwright');
const BASE = process.env.BASE, APP = process.env.APP, OUT = process.env.OUT || 'docs/lane-out';
fs.mkdirSync(OUT, { recursive: true });
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1';
const watch = (page) => { const e = []; page.on('pageerror', (x) => e.push('pageerror ' + x.message)); page.on('console', (m) => { if (m.type() === 'error') e.push('console ' + m.text()); }); return e; };
async function admin(browser, w) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2 });
  const page = await ctx.newPage(); const errors = watch(page);
  await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=email]', 'owner@preview.test'); await page.fill('input[name=password]', 'preview-secret-1');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit], input[type=submit]')]);
  await page.evaluate(() => window.go('orders')); await page.waitForLoadState('networkidle');
  await page.waitForSelector('#content tr[data-olrow]'); await page.waitForTimeout(500);
  await page.screenshot({ path: `${OUT}/admin-orders-all-${w}.png` });
  const chip = page.locator('#content .chip[data-olf="updated"]');
  const b = await chip.boundingBox();
  const hit = await page.evaluate(([x, y]) => { const el = document.elementFromPoint(x, y); return !!(el && el.closest('[data-olf="updated"]')); }, [b.x + b.width / 2, b.y + b.height / 2]);
  await chip.click(); await page.waitForTimeout(1200);
  const m = await page.evaluate(() => ({ sw: document.documentElement.scrollWidth, chip: document.querySelector('.chip[data-olf="updated"]').textContent.trim(), on: document.querySelector('.chip[data-olf="updated"]').classList.contains('on'),
    rows: [...document.querySelectorAll('#content tr[data-olrow]')].map((r) => r.querySelector('.ollink').textContent.trim() + ' ' + [...r.querySelectorAll('.olup')].map((x) => x.textContent).join('+')) }));
  console.log(`admin ${w}: chip "${m.chip}" hit=${hit} on=${m.on} scrollWidth=${m.sw} rows=${JSON.stringify(m.rows)} errors=${JSON.stringify(errors)}`);
  await page.screenshot({ path: `${OUT}/admin-orders-updated-${w}.png` });
  await ctx.close();
}
async function owner(browser, w) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2, userAgent: w === 390 ? IPHONE : undefined, isMobile: w === 390, hasTouch: w === 390 });
  await ctx.addInitScript(() => { delete Element.prototype.requestFullscreen; Object.defineProperty(Document.prototype, 'fullscreenEnabled', { get: () => false }); });
  const page = await ctx.newPage(); const errors = watch(page);
  await page.goto(BASE + APP + '/', { waitUntil: 'networkidle' }); await page.waitForSelector('[data-enrol]');
  await page.fill('input[name=email]', 'owner@example.com'); await page.fill('input[name=pin]', '482615'); await page.fill('input[name=device_name]', 'out-' + w);
  await Promise.all([page.waitForResponse((r) => r.url().endsWith('/api/enrol')), page.click('[data-enrol] button[type=submit]')]);
  await page.waitForTimeout(1500); await page.keyboard.press('Escape');
  await page.evaluate(() => { location.hash = '#/orders'; });
  await page.waitForSelector('[data-chip="updated"]', { timeout: 20000 }); await page.waitForTimeout(500);
  await page.screenshot({ path: `${OUT}/owner-app-all-${w}.png` });
  await page.click('[data-chip="updated"]'); await page.waitForTimeout(1500);
  const m = await page.evaluate(() => ({ sw: document.documentElement.scrollWidth, chip: document.querySelector('[data-chip="updated"]').textContent, on: document.querySelector('[data-chip="updated"]').classList.contains('on'),
    rows: [...document.querySelectorAll('.row.ord')].map((r) => r.querySelector('.rm b').textContent.split(' ')[0] + ' ' + [...r.querySelectorAll('.up')].map((x) => x.textContent).join('+')) }));
  console.log(`owner app ${w}: chip "${m.chip}" on=${m.on} scrollWidth=${m.sw} rows=${JSON.stringify(m.rows)} errors=${JSON.stringify(errors)}`);
  await page.screenshot({ path: `${OUT}/owner-app-updated-${w}.png` });
  await ctx.close();
}
(async () => { const b = await chromium.launch(); for (const w of [1280, 390]) { await admin(b, w); await owner(b, w); } await b.close(); })();
