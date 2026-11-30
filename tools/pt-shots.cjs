/* (30 Nov) COD / PAID on the owner app's order list: the list at 390 and 1280, the badge measured, clickable rows,
   scrollWidth and console errors. sh tools/oag-preview.sh <port>; BASE=http://127.0.0.1:<port> APP=/<path> node tools/pt-shots.cjs */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, APP = process.env.APP, OUT = path.resolve(__dirname, '../docs/lane-pt');
fs.mkdirSync(OUT, { recursive: true });
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1';
(async () => {
  const browser = await chromium.launch();
  for (const w of [390, 1280]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2, userAgent: w === 390 ? IPHONE : undefined, isMobile: w === 390, hasTouch: w === 390 });
    await ctx.addInitScript(() => { delete Element.prototype.requestFullscreen; Object.defineProperty(Document.prototype, 'fullscreenEnabled', { get: () => false }); });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push('pageerror ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') errors.push('console ' + m.text()); });
    await page.goto(BASE + APP + '/', { waitUntil: 'networkidle' });
    await page.waitForSelector('[data-enrol]');
    await page.fill('input[name=email]', 'owner@example.com');
    await page.fill('input[name=pin]', '482615');
    await page.fill('input[name=device_name]', 'pt-' + w);
    await Promise.all([page.waitForResponse((r) => r.url().endsWith('/api/enrol')), page.click('[data-enrol] button[type=submit]')]);
    await page.waitForTimeout(1500);
    await page.keyboard.press('Escape');
    await page.evaluate(() => { location.hash = '#/orders'; });
    await page.waitForSelector('.row.ord .pt', { timeout: 20000 });
    await page.waitForTimeout(600);
    const m = await page.evaluate(() => {
      const rows = [...document.querySelectorAll('.row.ord')].slice(0, 9).map((r) => {
        const t = r.querySelector('.pt'), re = r.querySelector('.re'), b = re.getBoundingClientRect();
        const h = document.elementFromPoint(b.left + b.width / 2, b.top + 8);
        return { n: r.querySelector('.rm b').textContent.split(' ')[0], tag: t ? t.textContent : '', h: t ? Math.round(t.getBoundingClientRect().height) : 0, font: t ? getComputedStyle(t).fontSize : '', rowH: Math.round(r.getBoundingClientRect().height), click: re.contains(h) };
      });
      return { rows, scrollW: document.documentElement.scrollWidth };
    });
    console.log(w, JSON.stringify(m), errors.length ? errors : 'no errors');
    await page.screenshot({ path: path.join(OUT, 'orders-' + w + '.png') });
    await ctx.close();
  }
  await browser.close();
})();
