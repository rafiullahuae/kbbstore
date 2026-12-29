/*
 * Lane TOC: the switch in the admin -- Content -> Blog Posts, above the list --
 * on, then off (and the article without its panel), then back on.
 *   TOC_BASE=http://127.0.0.1:<port> node tools/toc-admin-shots.cjs
 */
const { chromium } = require('playwright');
const path = require('path');
const BASE = process.env.TOC_BASE || 'http://127.0.0.1:11490';
const OUT = process.env.TOC_OUT || path.resolve(__dirname, '..', 'docs', 'lane-toc-shots');
(async () => {
  const b = await chromium.launch();
  const page = await b.newPage({ viewport: { width: 1280, height: 800 } });
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=email]', 'owner@preview.test');
  await page.fill('input[name=password]', 'preview-secret-1');
  await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
  await page.goto(BASE + '/admin', { waitUntil: 'networkidle' });
  await page.evaluate(() => window.go('posts')); // the sidebar's Content -> Blog Posts
  await page.waitForSelector('#pj-toc:not([disabled])');
  const on = await page.isChecked('#pj-toc');
  await page.screenshot({ path: `${OUT}/admin-blog-posts-switch-on-1280.png`, clip: { x: 0, y: 0, width: 1280, height: 420 } });
  await page.click('#pj-toc');
  await page.waitForSelector('#pj-toc:not([disabled])');
  const off = await page.isChecked('#pj-toc');
  await page.screenshot({ path: `${OUT}/admin-blog-posts-switch-off-1280.png`, clip: { x: 0, y: 0, width: 1280, height: 420 } });
  const art = await b.newPage({ viewport: { width: 1280, height: 900 } });
  await art.goto(BASE + '/blog/long-article/', { waitUntil: 'networkidle' });
  const panelWhenOff = await art.evaluate(() => !!document.querySelector('.kbb-toc'));
  await art.screenshot({ path: `${OUT}/after-article-1280-switch-off.png` });
  await page.click('#pj-toc');
  await page.waitForSelector('#pj-toc:not([disabled])');
  const back = await page.isChecked('#pj-toc');
  await art.reload({ waitUntil: 'networkidle' });
  const panelWhenOn = await art.evaluate(() => !!document.querySelector('.kbb-toc'));
  console.log(JSON.stringify({ shippedOn: on, afterClick: off, panelWhenOff, backOn: back, panelWhenOn, errors }));
  await b.close();
})();
