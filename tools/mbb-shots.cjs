// Lane MBB: /brands/medicube/ (EN, AR), an unchanged brand, /collections/medicube/
// and /super-sale/ at 390 and 1280 in Chromium (deviceScaleFactor 2) --
// scrollWidth, console errors, the banner's box, elementFromPoint over every
// link from the top of the page to below the banner, and a real crumb click.
//   node tools/mbb-shots.cjs http://127.0.0.1:12180 docs/lane-mbb-shots [suffix]
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const base = process.argv[2];
const out = process.argv[3] || 'docs/lane-mbb-shots';
const suffix = process.argv[4] ? '-' + process.argv[4] : '';
fs.mkdirSync(out, { recursive: true });

(async () => {
  const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
  const pages = [['brand-medicube-en', '/brands/medicube/'], ['brand-medicube-ar', '/ar/brands/medicube/'], ['brand-stylpro-en', '/brands/stylpro/'],
    ['collections-medicube-en', '/collections/medicube/'], ['super-sale-en', '/super-sale/']];
  const report = [];
  for (const w of [390, 1280]) {
    for (const [name, p] of pages) {
      const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2 });
      const page = await ctx.newPage();
      const errors = [];
      page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
      page.on('pageerror', (e) => errors.push(String(e)));
      const failed = [];
      page.on('response', (r) => { if (r.status() >= 400) failed.push(r.status() + ' ' + new URL(r.url()).pathname); });
      const res = await page.goto(base + p, { waitUntil: 'networkidle' });
      const m = await page.evaluate(() => {
        const b = document.querySelector('.kbb-ssb');
        const r = b ? b.getBoundingClientRect() : null;
        const end = r ? r.bottom + window.scrollY : 600;
        let blocked = 0, checked = 0, covered = 0;
        const bad = [];
        // The banner draws no link of its own; what it must not cover is the
        // breadcrumb (when shown) and the product cards right under it.
        const cands = [...document.querySelectorAll('nav.brw-crumb a[href], nav.crumb a[href], .kbb-ssb a[href], main a[href], .brw a[href], .wrap a[href]')]
          .filter((a) => { const q = a.getBoundingClientRect(); return q.width > 0 && q.height > 0 && !a.closest('header, footer, nav.kbb-nav, .mega') && q.top + scrollY < end + 700; });
        for (const a of cands.slice(0, 40)) {
          document.documentElement.style.scrollBehavior = 'auto';
          a.scrollIntoView({ block: 'center', behavior: 'instant' });
          const ar = a.getBoundingClientRect();
          checked++;
          const hit = document.elementFromPoint(ar.left + ar.width / 2, ar.top + ar.height / 2);
          const owner = hit && hit.closest('a[href]');
          // Answers the same address (the card's image and name are two links to one product) or is the link itself.
          if (!hit || !(hit === a || a.contains(hit) || (owner && owner.href === a.href))) { blocked++; bad.push(a.getAttribute('href') + ' <- ' + (hit ? hit.tagName + '.' + hit.className : 'null')); }
          if (hit && hit.closest('.kbb-ssb') && !a.closest('.kbb-ssb')) covered++;
        }
        window.scrollTo(0, 0);
        return {
          scrollWidth: document.documentElement.scrollWidth,
          banner: r ? { w: Math.round(r.width), h: Math.round(r.height), top: Math.round(r.top) } : null,
          template: b ? [...b.classList].filter((c) => c.startsWith('ssb-t-')).join(' ') : null,
          gifts: document.querySelectorAll('.kbb-ssb .ssb-c img').length,
          h1: [...document.querySelectorAll('h1')].map((h) => h.className + ':' + h.textContent.trim()),
          brandHeader: !!document.querySelector('.brw-hero, .brw-phw'),
          links: { checked, blocked, covered, bad },
        };
      });
      let nav = null;
      const crumb = page.locator('#brandGrid a[href*="/product/"], .grid a[href*="/product/"], main a[href*="/product/"]').first();
      if (await crumb.count()) {
        await Promise.all([page.waitForNavigation({ timeout: 10000 }).catch(() => null), crumb.click({ timeout: 5000 }).catch(() => null)]);
        nav = new URL(page.url()).pathname;
        await page.goBack({ waitUntil: 'networkidle' });
      }
      const file = path.join(out, `${name}-${w}${suffix}.png`);
      await page.screenshot({ path: file, fullPage: false });
      report.push({ name, width: w, status: res.status(), ...m, cardClick: nav, consoleErrors: errors, failed, file });
      await ctx.close();
    }
  }
  await browser.close();
  fs.writeFileSync(path.join(out, `measurements${suffix}.json`), JSON.stringify(report, null, 2));
  for (const r of report) console.log(r.name, r.width, r.status, 'sw', r.scrollWidth, 'banner', JSON.stringify(r.banner), r.template, 'gifts', r.gifts, 'hdr', r.brandHeader, 'links', r.links.checked + '/' + r.links.blocked + ' coveredByBanner ' + r.links.covered, 'click', r.cardClick, 'err', r.consoleErrors.length, r.failed.join(','));
})();
