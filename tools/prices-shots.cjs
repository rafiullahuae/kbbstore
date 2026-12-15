/*
 * Lane PRICES -- Prices Updates in the admin (1280 and 390) and the owner app (390), with the numbers behind them.
 *
 *   sh tools/prices-preview.sh          # prints the port and the owner-app path
 *   BASE=http://127.0.0.1:<port> APP=/<owner-app-path> node tools/prices-shots.cjs
 *
 * Writes docs/lane-prices/*.png and prints scrollWidth, console errors, failed requests and the click checks.
 */
const fs = require('node:fs');
const { chromium } = require('playwright');

const BASE = process.env.BASE, APP = process.env.APP, OUT = process.env.OUT || 'docs/lane-prices';
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1';
fs.mkdirSync(OUT, { recursive: true });
const say = (s) => process.stdout.write(s + '\n');
function watch(page) {
  const errors = [];
  page.on('pageerror', (e) => errors.push('pageerror ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push('console ' + m.text()); });
  page.on('response', (r) => { if (r.status() >= 400 && r.status() !== 409) errors.push(r.status() + ' ' + r.url()); });
  return errors;
}
/* every link and button in the screen answers a real click where it is drawn */
async function clickable(page, scope) {
  return page.evaluate((sel) => {
    const bad = [];
    document.querySelectorAll(sel + ' a[href], ' + sel + ' button:not([disabled])').forEach((el) => {
      const r = el.getBoundingClientRect();
      if (!r.width || !r.height || r.bottom < 0 || r.top > innerHeight || r.right < 0 || r.left > innerWidth) return;
      const x = r.left + r.width / 2, y = r.top + r.height / 2, hit = document.elementFromPoint(x, y);
      if (!hit || !(hit === el || el.contains(hit))) bad.push((el.textContent || el.getAttribute('aria-label') || '').trim().slice(0, 40));
    });
    return bad;
  }, scope);
}

async function admin(browser, w) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 1000 }, deviceScaleFactor: 2 });
  const page = await ctx.newPage();
  const errors = watch(page);
  await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=email]', 'owner@example.com');
  await page.fill('input[name=password]', 'preview-password');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);
  const res = {};
  for (const id of ['prices-overview', 'prices-list', 'prices-email', 'prices-settings']) {
    await page.evaluate((s) => window.go(s), id);
    await page.waitForSelector('[data-pu] .pu-sub', { timeout: 30000 });
    await page.waitForTimeout(500);
    await page.screenshot({ path: `${OUT}/admin-${id}-${w}.png`, fullPage: true });
    res[id] = { scrollWidth: await page.evaluate(() => document.documentElement.scrollWidth), unclickable: await clickable(page, '[data-pu]') };
  }
  // Supplier prices: only changed, a selection with the bulk bar
  await page.evaluate(() => window.go('prices-list'));
  await page.waitForSelector('[data-pu] .pu-t');
  await page.click('[data-pu-f="chg"][data-v="changed"]');
  const changedRows = await page.locator('[data-pu] tr.chg').count();
  await page.locator('[data-pu-sel]').first().check();
  await page.locator('[data-pu-sel]').nth(1).check();
  await page.waitForSelector('[data-pu-bulk]');
  await page.screenshot({ path: `${OUT}/admin-changed-bulk-${w}.png`, fullPage: true });
  // Noon only
  await page.click('[data-pu-f="chg"][data-v="all"]');
  await page.click('[data-pu-f="plat"][data-v="noon"]');
  await page.screenshot({ path: `${OUT}/admin-noon-only-${w}.png`, fullPage: false });
  const noonCols = await page.locator('[data-pu] .pu-t thead th').count();
  // Settings: add a brand -> Yes / No; then the run's progress bar
  await page.evaluate(() => window.go('prices-settings'));
  await page.waitForSelector('[data-pu-find]');
  await page.fill('[data-pu-fq]', 'COSRX');
  await page.click('[data-pu-find] button[type=submit]');
  await page.waitForSelector('[data-pu-add]');
  await page.click('[data-pu-add]');
  await page.waitForSelector('[data-pu-dlg]');
  await page.screenshot({ path: `${OUT}/admin-ask-${w}.png` });
  const ask = await page.textContent('[data-pu-dlg] h3');
  await page.click('[data-pu-no]');
  // a running check (the row is written as the scheduler would, so the bar can be photographed mid-run)
  await page.evaluate(() => window.go('dash'));
  await page.waitForSelector('[data-pu-dashcard] [data-pu-dash]', { timeout: 15000 }).catch(() => {});
  await page.screenshot({ path: `${OUT}/admin-dashboard-card-${w}.png` });
  const dash = await page.locator('[data-pu-dashcard]').count();
  await ctx.close();
  return { res, changedRows, noonCols, ask, dash, errors };
}

async function ownerApp(browser) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, userAgent: IPHONE });
  await ctx.addInitScript(() => { try { localStorage.setItem('oa.ic', String(Date.now())); localStorage.setItem('oa.bo', '1'); localStorage.setItem('oa.np', String(Date.now())); } catch (e) {} });
  await ctx.addInitScript(() => { delete Element.prototype.requestFullscreen; Object.defineProperty(Document.prototype, 'fullscreenEnabled', { get: () => false }); });
  const page = await ctx.newPage();
  const errors = watch(page);
  await page.goto(BASE + APP + '/', { waitUntil: 'networkidle' });
  await page.waitForSelector('[data-enrol]');
  await page.fill('input[name=email]', 'owner@example.com');
  await page.fill('input[name=pin]', '482615');
  await page.fill('input[name=device_name]', 'prices-390');
  await Promise.all([page.waitForResponse((r) => r.url().endsWith('/api/enrol')), page.click('[data-enrol] button[type=submit]')]);
  await page.waitForTimeout(1500);
  await page.keyboard.press('Escape');
  await page.evaluate(() => { location.hash = '#/more'; });
  await page.waitForSelector('a[href="#/prices"]');
  await page.screenshot({ path: `${OUT}/app-more-390.png` });
  await page.click('a[href="#/prices"]');
  await page.waitForSelector('.pz-card');
  await page.waitForTimeout(400);
  await page.screenshot({ path: `${OUT}/app-prices-390.png` });
  const tall = async (name) => {
    const h = await page.evaluate(() => { const b = document.querySelector('#oa-view .body'); return b ? b.scrollHeight + 160 : 844; });
    await page.setViewportSize({ width: 390, height: Math.max(844, Math.min(h, 4000)) });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${OUT}/${name}.png` });
    await page.setViewportSize({ width: 390, height: 844 });
  };
  await tall('app-prices-all-390');
  await page.click('[data-pf="changed"][data-v="true"]');
  await page.waitForTimeout(300);
  await page.screenshot({ path: `${OUT}/app-changed-390.png` });
  const cards = await page.locator('.pz-card').count();
  await page.locator('[data-psel]').first().check();
  await page.click('[data-pbulk]');
  await page.waitForSelector('.pz-sheet');
  await page.waitForTimeout(400);
  await page.screenshot({ path: `${OUT}/app-bulk-sheet-390.png` });
  const sw = await page.evaluate(() => document.documentElement.scrollWidth);
  await ctx.close();
  return { cards, scrollWidth: sw, errors };
}

(async () => {
  const browser = await chromium.launch();
  const out = { admin1280: await admin(browser, 1280), admin390: await admin(browser, 390), app: await ownerApp(browser) };
  say(JSON.stringify(out, null, 1));
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
