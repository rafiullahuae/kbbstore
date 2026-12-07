// Lane MCC: the two alternate Medicube product pictures on template c1, at 1280 EN,
// so the owner can choose -- the page as served, with the banner picture's request
// answered by the alternate file (same size, same shape). Also names every link
// that elementFromPoint finds covered on /ar/collections/medicube/ at 390.
//   node tools/mcc-alt-shots.cjs http://127.0.0.1:12340 docs/lane-mcc-shots
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const base = process.argv[2];
const out = process.argv[3] || 'docs/lane-mcc-shots';
const banners = path.join(__dirname, '..', 'resources', 'banners');

(async () => {
  const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
  for (const [alt, w] of [['b', 1280], ['c', 1280], ['b', 390], ['c', 390]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 } });
    const page = await ctx.newPage();
    const file = path.join(banners, `kbb-medicube-banner-${alt}.webp`);
    // The original and its img-cache copies: answer with the alternate (resized by the browser).
    await page.route(/kbb-medicube-banner\.webp$/, (r) => r.fulfill({ body: fs.readFileSync(file), contentType: 'image/webp' }));
    await page.goto(base + '/collections/medicube/', { waitUntil: 'networkidle' });
    await page.screenshot({ path: path.join(out, `medicube-en-${w}-alt-${alt}.png`) });
    await ctx.close();
  }

  for (const [lang, p] of [['en', '/collections/medicube/'], ['ar', '/ar/collections/medicube/']]) {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const page = await ctx.newPage();
    await page.goto(base + p, { waitUntil: 'networkidle' });
    const covered = await page.evaluate(() => {
      const b = document.querySelector('.kbb-ssb').getBoundingClientRect();
      const end = b.bottom + window.scrollY;
      const out = [];
      document.querySelectorAll('.wrap a[href]').forEach((a) => {
        const ar = a.getBoundingClientRect();
        if (!ar.width || ar.top + window.scrollY > end + 400 || ar.bottom < 0 || ar.top > innerHeight) return;
        const hit = document.elementFromPoint(ar.left + ar.width / 2, ar.top + ar.height / 2);
        if (!hit || !(hit === a || a.contains(hit))) {
          out.push({ href: a.getAttribute('href'), text: a.textContent.trim().slice(0, 40), cls: a.className, box: [ar.left, ar.top, ar.width, ar.height].map(Math.round),
            hit: hit ? hit.tagName + '.' + String(hit.className).slice(0, 60) + ' < ' + (hit.parentElement ? hit.parentElement.className : '') : null });
        }
      });
      return out;
    });
    console.log(lang, 'covered', JSON.stringify(covered));
    await ctx.close();
  }
  await browser.close();
})();
