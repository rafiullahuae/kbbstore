// Lane MCC: 400% crops of the Medicube banner's product pictures AS THE PAGE DRAWS
// THEM -- the browser renders at deviceScaleFactor 4, so every edge pixel of the
// products over the real banner background is visible (white fringes, matte, halo).
//   node tools/mcc-crops.cjs http://127.0.0.1:12340 docs/lane-mcc-shots
const { chromium } = require('playwright');
const path = require('path');

const base = process.argv[2];
const out = process.argv[3] || 'docs/lane-mcc-shots';

(async () => {
  const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
  for (const w of [390, 1280]) {
    for (const [lang, p] of [['en', '/collections/medicube/'], ['ar', '/ar/collections/medicube/']]) {
      const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 4 });
      const page = await ctx.newPage();
      await page.goto(base + p, { waitUntil: 'networkidle' });
      const box = await page.locator('.kbb-ssb .ssb-model').boundingBox();
      const hero = await page.locator('.kbb-ssb .ssb-hero').boundingBox();
      // The picture's box, widened to the hero so the edge against the banner shows too.
      const clip = { x: Math.max(0, box.x - 4), y: hero.y, width: Math.min(w - Math.max(0, box.x - 4), box.width + 8), height: hero.height };
      await page.screenshot({ path: path.join(out, `crop400-${lang}-${w}-v3.png`), clip });
      await ctx.close();
    }
  }
  await browser.close();
})();
