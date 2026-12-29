/* 2.60.736: Owner app -> an order -> Edit address, and the full Quiqup Delivery card (Refresh, Label, Re-book,
   Cancel). sh tools/qq-preview.sh, then php artisan tinker tools/oa-addr-seed.php with the preview's env, then
   BASE=http://127.0.0.1:<port> APP=/<owner-app-path> ORDER=<booked id> EDIT=<other id> node tools/oa-addr-shots.cjs */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, APP = process.env.APP, OUT = path.resolve(__dirname, '../docs/lane-oa-shots');
const ORDER = process.env.ORDER || '3', EDIT = process.env.EDIT || '1';
fs.mkdirSync(OUT, { recursive: true });
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1';
const hit = (sel) => (page) => page.evaluate((sel) => { const b = [...document.querySelectorAll(sel)].pop(); if (!b) return null; const r = b.getBoundingClientRect(), h = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); return { h: Math.round(r.height), w: Math.round(r.width), clickable: h === b || b.contains(h) }; }, sel);

(async () => {
  const browser = await chromium.launch();
  const report = [];
  for (const w of [390, 1280]) {
    // The run cancels the booking and edits the address: put both back for the next width.
    if (process.env.RESEED) require('node:child_process').execSync(process.env.RESEED, { stdio: 'ignore' });
    const mobile = w === 390;
    const ctx = await browser.newContext({ viewport: { width: w, height: mobile ? 844 : 900 }, deviceScaleFactor: 2, userAgent: mobile ? IPHONE : undefined, isMobile: mobile, hasTouch: mobile, acceptDownloads: true });
    await ctx.addInitScript(() => { delete Element.prototype.requestFullscreen; Object.defineProperty(Document.prototype, 'fullscreenEnabled', { get: () => false }); });
    const page = await ctx.newPage();
    const errors = [], reqs = [];
    page.on('pageerror', (e) => errors.push('pageerror ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console ' + m.text()); });
    page.on('response', (r) => { if (r.status() >= 400 && !r.url().includes('/address')) errors.push(r.status() + ' ' + r.url()); });
    page.on('request', (r) => { if (r.url().includes('/api/orders/')) reqs.push(r.method() + ' ' + r.url().replace(/^.*\/api\//, '')); });

    await page.goto(BASE + APP + '/', { waitUntil: 'networkidle' });
    await page.waitForSelector('[data-enrol]');
    await page.fill('input[name=email]', 'owner@preview.test');
    await page.fill('input[name=pin]', '482613');
    const dn = await page.$('input[name=device_name]');
    if (dn) await dn.fill('oa-' + w);
    await Promise.all([page.waitForResponse((r) => r.url().endsWith('/api/enrol')), page.click('[data-enrol] button[type=submit]')]);
    await page.waitForTimeout(1500);
    await page.keyboard.press('Escape');

    const open = async (id, sel) => { await page.evaluate((id) => { location.hash = '#/orders/' + id; }, id); await page.waitForSelector(sel, { timeout: 20000 }); await page.waitForTimeout(500); };

    // 1. The Delivery card with every action.
    await open(ORDER, '.qqc .qq-acts');
    await page.locator('.qqc').last().scrollIntoViewIfNeeded();
    const acts = await page.evaluate(() => [...document.querySelectorAll('.qqc')].pop().querySelectorAll('[data-act="qqc"]').length);
    const cancelBtn = await hit('.qqc [data-v="cancel"]')(page);
    await page.screenshot({ path: `${OUT}/oa-quiqup-actions-${w}.png` });

    // 2. Label: a PDF arrives as a download.
    const [dl] = await Promise.all([page.waitForEvent('download', { timeout: 15000 }), page.locator('.qqc [data-v="label"]').last().click()]);
    const label = dl.suggestedFilename();
    await page.waitForTimeout(400);

    // 3. Cancel: the confirmation, then the card redrawn with "Schedule with Quiqup" back.
    reqs.length = 0;
    await page.locator('.qqc [data-v="cancel"]').last().click();
    await page.waitForSelector('.sheet.open [data-yes]');
    await page.waitForTimeout(400);
    await page.screenshot({ path: `${OUT}/oa-quiqup-cancel-confirm-${w}.png` });
    await page.click('.sheet.open [data-yes]');
    await page.waitForSelector('.qqc [data-act="qq"]', { timeout: 15000 });
    await page.waitForTimeout(600);
    await page.locator('.qqc').last().scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${OUT}/oa-quiqup-cancelled-schedule-again-${w}.png` });
    const cancelReqs = reqs.slice();

    // 4. Edit address on another order.
    await open(EDIT, '[data-act="addr"][data-v="shipping"]');
    await page.locator('[data-shipcard]').last().scrollIntoViewIfNeeded();
    const editBtn = await hit('[data-act="addr"][data-v="shipping"]')(page);
    await page.screenshot({ path: `${OUT}/oa-edit-address-button-${w}.png` });
    await page.locator('[data-act="addr"][data-v="shipping"]').last().click();
    await page.waitForSelector('.sheet.open [data-save]');
    await page.waitForTimeout(500);
    await page.screenshot({ path: `${OUT}/oa-edit-address-sheet-${w}.png` });
    const sheetW = await page.evaluate(() => document.documentElement.scrollWidth);
    // A bad value is refused by name.
    await page.fill('.sheet.open [name=line1]', 'Flat <9>');
    await page.click('.sheet.open [data-save]');
    await page.waitForSelector('.sheet.open [data-ferr="address.line1"]:not([hidden])');
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${OUT}/oa-edit-address-invalid-${w}.png` });
    reqs.length = 0;
    await page.fill('.sheet.open [name=line1]', 'Flat 401, Al Majaz Tower');
    await page.fill('.sheet.open [name=city]', 'Sharjah');
    await page.fill('.sheet.open [name=state]', 'Sharjah');
    await page.click('.sheet.open [data-save]');
    await page.waitForSelector('.sheet.open', { state: 'detached', timeout: 15000 });
    await page.waitForTimeout(500);
    await page.locator('[data-shipcard]').last().scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${OUT}/oa-edit-address-saved-${w}.png` });
    const saved = await page.evaluate(() => ({ addr: [...document.querySelectorAll('[data-shipcard] .addr')][0].textContent, tag: (document.querySelector('[data-shipcard] .tag') || {}).textContent, note: (document.querySelector('[data-tl] li') || {}).textContent }));
    const saveReqs = reqs.slice();
    report.push({ w, acts, cancelBtn, label, cancelReqs, editBtn, sheetScrollW: sheetW, saved, saveReqs, errors });
    await ctx.close();
  }
  await browser.close();
  console.log(JSON.stringify(report, null, 1));
})().catch((e) => { console.error(e); process.exit(1); });
