/*
 * Lane TOC: the "In this article" panel, photographed and measured.
 *
 *   sh tools/toc-preview.sh            then
 *   TOC_BASE=http://127.0.0.1:<port> node tools/toc-shots.cjs <before|after>
 *
 * Shots: 1280 top and scrolled (sticky), 390 details closed and open, /ar at
 * 1280 top and scrolled. Measures: scrollWidth against width from 320 to 1440,
 * every panel link answering elementFromPoint and a click that lands its
 * heading just below the sticky header, CLS, console errors, request count,
 * HTML bytes. JSON summary to docs/lane-toc-shots/<label>.json.
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const BASE = process.env.TOC_BASE || 'http://127.0.0.1:11490';
const OUT = process.env.TOC_OUT || path.resolve(__dirname, '..', 'docs', 'lane-toc-shots');
const LABEL = process.argv[2] || 'after';
const ART = '/blog/long-article/';
const AR = '/ar/blog/long-article/';
const PAGES = { home: '/', category: '/collections/cleansers/', brand: '/brands/anua/', blog: '/blog/', article: ART, short: '/blog/short-article/', ar: AR };

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch();
  const out = { label: LABEL, widths: {}, pages: {}, links: {}, sticky: {} };

  // CLS + console errors + requests, per page type, at 390 and 1280.
  for (const w of [390, 1280]) {
    for (const [name, url] of Object.entries(PAGES)) {
      const ctx = await browser.newContext({ viewport: { width: w, height: w > 900 ? 900 : 844 } });
      await ctx.addInitScript(() => {
        window.__cls = 0;
        new PerformanceObserver((l) => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__cls += e.value; })
          .observe({ type: 'layout-shift', buffered: true });
      });
      const page = await ctx.newPage();
      const errors = []; let requests = 0;
      page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text().slice(0, 160)); });
      page.on('pageerror', (e) => errors.push(String(e).slice(0, 160)));
      page.on('request', () => requests++);
      const res = await page.goto(BASE + url, { waitUntil: 'networkidle' });
      const html = (await res.text()).length;
      await page.waitForTimeout(500);
      const m = await page.evaluate(() => ({
        cls: Math.round(window.__cls * 10000) / 10000,
        sw: document.documentElement.scrollWidth, iw: window.innerWidth,
        toc: !!document.querySelector('.kbb-toc'),
      }));
      out.pages[`${name}-${w}`] = { status: res.status(), html, requests, errors, ...m };
      await ctx.close();
    }
  }

  // No sideways scroll, 320..1440, article and its Arabic.
  for (const url of [ART, AR]) {
    const ctx = await browser.newContext({ viewport: { width: 320, height: 800 } });
    const page = await ctx.newPage();
    await page.goto(BASE + url, { waitUntil: 'load' });
    for (const w of [320, 340, 360, 375, 390, 414, 430, 600, 768, 900, 1024, 1099, 1100, 1280, 1440]) {
      await page.setViewportSize({ width: w, height: 800 });
      await page.waitForTimeout(80);
      const sw = await page.evaluate(() => document.documentElement.scrollWidth);
      out.widths[`${url}@${w}`] = sw === w ? 'ok' : `scrollWidth ${sw}`;
    }
    await ctx.close();
  }

  // Shots + link checks.
  const shoot = async (url, w, h, tag) => {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const page = await ctx.newPage();
    await page.goto(BASE + url, { waitUntil: 'networkidle' });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${OUT}/${LABEL}-${tag}-${w}-top.png` });
    const desk = w >= 1100;
    const hasToc = await page.evaluate(() => !!document.querySelector('.kbb-toc'));
    if (!hasToc) { await ctx.close(); return; }

    if (!desk) {
      await page.locator('.kbb-toc-m').scrollIntoViewIfNeeded();
      await page.evaluate(() => window.scrollBy(0, -140));
      await page.waitForTimeout(150);
      out.sticky[`${tag}-${w}-details-closed`] = await page.evaluate(() => ({ open: document.querySelector('.kbb-toc-m').open, h: Math.round(document.querySelector('.kbb-toc-m').getBoundingClientRect().height) }));
      await page.screenshot({ path: `${OUT}/${LABEL}-${tag}-${w}-details-closed.png` });
      await page.click('.kbb-toc-m summary');
      await page.waitForTimeout(150);
      out.sticky[`${tag}-${w}-details-open`] = await page.evaluate(() => ({ open: document.querySelector('.kbb-toc-m').open, h: Math.round(document.querySelector('.kbb-toc-m').getBoundingClientRect().height), sw: document.documentElement.scrollWidth }));
      await page.screenshot({ path: `${OUT}/${LABEL}-${tag}-${w}-details-open.png` });
    } else {
      const before = await page.evaluate(() => Math.round(document.querySelector('.kbb-toc-d').getBoundingClientRect().top));
      await page.evaluate(() => window.scrollTo(0, 1600));
      await page.waitForTimeout(300);
      const after = await page.evaluate(() => {
        const a = document.querySelector('.kbb-toc-d').getBoundingClientRect();
        const hd = document.querySelector('header').getBoundingClientRect();
        return { top: Math.round(a.top), bottom: Math.round(a.bottom), headerBottom: Math.round(hd.bottom), position: getComputedStyle(document.querySelector('.kbb-toc-d')).position };
      });
      out.sticky[`${tag}-${w}`] = { topBeforeScroll: before, afterScroll1600: after };
      await page.screenshot({ path: `${OUT}/${LABEL}-${tag}-${w}-scrolled.png` });
    }

    // Every link: hit-tested at its centre, then clicked; its heading must
    // land below the sticky header and near the top.
    const sel = desk ? '.kbb-toc-d a' : '.kbb-toc-m a';
    const n = await page.locator(sel).count();
    const rows = [];
    for (let i = 0; i < n; i++) {
      if (!desk) {
        const open = await page.evaluate(() => document.querySelector('.kbb-toc-m').open);
        if (!open) await page.click('.kbb-toc-m summary');
        await page.locator('.kbb-toc-m').scrollIntoViewIfNeeded();
      }
      const link = page.locator(sel).nth(i);
      // Centred, so the sticky header is not what sits over it.
      await link.evaluate((a) => a.scrollIntoView({ block: 'center', behavior: 'instant' }));
      await page.waitForTimeout(100);
      const hit = await link.evaluate((a) => {
        const r = a.getBoundingClientRect();
        const e = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
        return e === a || a.contains(e);
      });
      await link.click();
      // html has scroll-behavior:smooth on this shop: let the scroll finish.
      await page.waitForTimeout(1400);
      const land = await link.evaluate((a) => {
        const id = decodeURIComponent(a.getAttribute('href').slice(1));
        const hEl = document.getElementById(id);
        const hd = document.querySelector('header').getBoundingClientRect();
        const r = hEl.getBoundingClientRect();
        return { id, hash: decodeURIComponent(location.hash.slice(1)) === id, headingTop: Math.round(r.top), headerBottom: Math.round(hd.bottom),
          visible: r.top >= hd.bottom - 1 && r.top < window.innerHeight - 20 };
      });
      rows.push({ text: (await link.textContent()).trim().slice(0, 40), hit, ...land });
    }
    out.links[`${tag}-${w}`] = rows;
    if (desk) await page.screenshot({ path: `${OUT}/${LABEL}-${tag}-${w}-after-click.png` });
    await ctx.close();
  };

  await shoot(ART, 1280, 900, 'article');
  await shoot(ART, 390, 844, 'article');
  await shoot(AR, 1280, 900, 'ar');
  await shoot(AR, 390, 844, 'ar');
  await shoot('/blog/short-article/', 1280, 900, 'short');

  fs.writeFileSync(`${OUT}/${LABEL}.json`, JSON.stringify(out, null, 1));
  await browser.close();
  const bad = Object.entries(out.widths).filter(([, v]) => v !== 'ok');
  const badLinks = Object.values(out.links).flat().filter((r) => !r.hit || !r.hash || !r.visible);
  console.log(JSON.stringify({ widthsBad: bad, linksChecked: Object.values(out.links).flat().length, linksBad: badLinks, sticky: out.sticky }, null, 1));
  for (const [k, v] of Object.entries(out.pages)) console.log(k, JSON.stringify(v));
})();
