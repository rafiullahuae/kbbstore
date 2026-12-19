/* 2.60.728: Store -> Quiqup -> Activity -> "Previous orders (before Live) -> complete silently": the list to
   confirm, one row unticked, then Complete selected silently. sh tools/qq-preview.sh, seed seed-prev.php, then
   BASE=http://127.0.0.1:<port> node tools/qq-prev-shots.cjs */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, OUT = path.resolve(__dirname, '../docs/lane-qq-fix');
(async () => {
  const browser = await chromium.launch();
  const report = [];
  for (const [w, apply] of [[390, false], [1280, true]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2 });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
    await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
    await page.fill('input[name=email]', 'owner@preview.test');
    await page.fill('input[name=password]', 'preview-secret-1');
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
    await page.evaluate(() => window.go('quiqup'));
    await page.click('[data-qq-tab="act"]');
    await page.waitForSelector('[data-qq-prev="find"]', { timeout: 20000 });
    await page.click('[data-qq-prev="find"]');
    await page.waitForSelector('[data-qq-prevcard] .qq-list', { timeout: 20000 });
    await page.waitForTimeout(600);
    const card = page.locator('[data-qq-prevcard]');
    await card.screenshot({ path: `${OUT}/prev-list-${w}.png` });
    if (apply) {
      await page.locator('[data-qq-prevrow]').last().click();     // untick one
      await page.waitForTimeout(300);
      await card.screenshot({ path: `${OUT}/prev-ticked-${w}.png` });
      await page.click('[data-qq-prev="apply"]');
      await page.waitForSelector('dialog [data-i="1"]');
      await page.screenshot({ path: `${OUT}/prev-confirm-${w}.png` });
      await page.click('dialog [data-i="1"]');
      await page.waitForFunction(() => /Completed silently/.test(document.querySelector('[data-qq-prevcard]')?.textContent || ''), null, { timeout: 20000 });
      await page.waitForTimeout(500);
      await card.screenshot({ path: `${OUT}/prev-done-${w}.png` });
    }
    report.push({ w, scrollW: await page.evaluate(() => document.documentElement.scrollWidth), text: (await card.innerText()).slice(0, 700), errors });
    await ctx.close();
  }
  await browser.close();
  console.log(JSON.stringify(report, null, 1));
})().catch((e) => { console.error(e); process.exit(1); });
