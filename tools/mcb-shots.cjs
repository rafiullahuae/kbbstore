// Lane MCB: /collections/medicube/ (EN, AR) and an unchanged category at 390 and
// 1280 in Chromium -- scrollWidth, console errors, the banner's box, and a
// real click on every link the banner area renders.
//   node tools/mcb-shots.cjs http://127.0.0.1:11980 docs/lane-mcb-shots
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const base = process.argv[2];
const out = process.argv[3] || 'docs/lane-mcb-shots';
fs.mkdirSync(out, { recursive: true });

(async () => {
  const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
  const pages = [['medicube-en', '/collections/medicube/'], ['medicube-ar', '/ar/collections/medicube/'], ['sunscreens-en', '/collections/sunscreens/'], ['super-sale-en', '/super-sale/']];
  const report = [];
  for (const w of [390, 1280]) {
    for (const [name, p] of pages) {
      const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 1 });
      const page = await ctx.newPage();
      const errors = [];
      page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
      page.on('pageerror', (e) => errors.push(String(e)));
      await page.goto(base + p, { waitUntil: 'networkidle' });
      const m = await page.evaluate(() => {
        const b = document.querySelector('.kbb-ssb');
        const r = b ? b.getBoundingClientRect() : null;
        const title = document.querySelector('.kbb-ssb .ssb-super');
        // Every link from the top of the page to the end of the banner answers a click on its own box.
        const end = r ? r.bottom + window.scrollY : 0;
        let blocked = 0, checked = 0;
        document.querySelectorAll('.wrap a[href]').forEach((a) => {
          const ar = a.getBoundingClientRect();
          if (!ar.width || ar.top + window.scrollY > end + 400 || ar.bottom < 0 || ar.top > innerHeight) return;
          checked++;
          const hit = document.elementFromPoint(ar.left + ar.width / 2, ar.top + ar.height / 2);
          if (!hit || !(hit === a || a.contains(hit))) blocked++;
        });
        return {
          scrollWidth: document.documentElement.scrollWidth,
          banner: r ? { w: Math.round(r.width), h: Math.round(r.height), top: Math.round(r.top) } : null,
          titleFont: title ? getComputedStyle(title).fontSize : null,
          gifts: document.querySelectorAll('.kbb-ssb .ssb-c img').length,
          h1: [...document.querySelectorAll('h1')].map((h) => h.className + ':' + h.textContent.trim()),
          links: { checked, blocked },
        };
      });
      // A real click that navigates: the breadcrumb's Shop link.
      let nav = null;
      const shop = page.locator('nav.crumb a:visible').nth(1);
      if (await shop.count()) {
        await Promise.all([page.waitForNavigation({ timeout: 10000 }).catch(() => null), shop.click({ timeout: 5000 }).catch(() => null)]);
        nav = new URL(page.url()).pathname;
        await page.goBack({ waitUntil: 'networkidle' });
      }
      const file = path.join(out, `${name}-${w}.png`);
      await page.screenshot({ path: file, fullPage: false });
      report.push({ name, width: w, ...m, crumbClick: nav, consoleErrors: errors, file });
      await ctx.close();
    }
  }
  await browser.close();
  fs.writeFileSync(path.join(out, 'measurements.json'), JSON.stringify(report, null, 2));
  for (const r of report) console.log(r.name, r.width, 'scrollWidth', r.scrollWidth, 'banner', JSON.stringify(r.banner), 'gifts', r.gifts, 'links', JSON.stringify(r.links), 'click', r.crumbClick, 'errors', r.consoleErrors.length);
})();
