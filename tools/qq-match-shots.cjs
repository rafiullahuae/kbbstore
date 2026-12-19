/* 2.60.727: Store -> Quiqup -> Activity -> "Delivered in Quiqdash -> complete here": Check, then Complete.
   sh tools/qq-preview.sh, seed storage/framework/testing/lane-qq-preview/seed-match.php, then
   BASE=http://127.0.0.1:<port> node tools/qq-match-shots.cjs */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, OUT = path.resolve(__dirname, '../docs/lane-qq-fix');
fs.mkdirSync(OUT, { recursive: true });

(async () => {
  const browser = await chromium.launch();
  const report = [];
  for (const [w, step] of [[1280, 'check'], [390, 'check'], [1280, 'apply']]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2 });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push('pageerror ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console ' + m.text()); });
    await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
    await page.fill('input[name=email]', 'owner@preview.test');
    await page.fill('input[name=password]', 'preview-secret-1');
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
    await page.evaluate(() => window.go('quiqup'));
    await page.waitForSelector('[data-qq-tab="act"]', { timeout: 20000 });
    await page.click('[data-qq-tab="act"]');
    await page.waitForSelector('[data-qq-match="0"]', { timeout: 20000 });
    await page.click('[data-qq-match="0"]');
    await page.waitForSelector('[data-qq-matchcard] .qq-list', { timeout: 20000 });
    if (step === 'apply') {
      await page.click('[data-qq-match="1"]');
      await page.waitForFunction(() => /Last completed/.test(document.querySelector('[data-qq-matchcard]')?.textContent || ''), null, { timeout: 20000 });
      await page.click('[data-qq-match="0"]');
      await page.waitForSelector('[data-qq-matchcard] .qq-list', { timeout: 20000 });
    }
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(1200);
    await page.locator('[data-qq-matchcard]').scrollIntoViewIfNeeded();
    await page.waitForTimeout(300);
    const card = page.locator('[data-qq-matchcard]');
    await card.screenshot({ path: `${OUT}/match-${step}-${w}.png` });
    report.push({ w, step, text: (await card.innerText()).slice(0, 900), scrollW: await page.evaluate(() => document.documentElement.scrollWidth), errors });
    await ctx.close();
  }
  await browser.close();
  console.log(JSON.stringify(report, null, 1));
})().catch((e) => { console.error(e); process.exit(1); });
