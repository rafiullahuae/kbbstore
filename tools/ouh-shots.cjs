/* (3 Dec 2026) "if user update their phone number, then that order must be slightly highlighted in the list ... the
   same for Address update": the admin Orders list at 1280 and 390, the order screen's Shipping chip, and the owner
   app's order list at 390. Measures scrollWidth, console errors, and that a highlighted row still opens on a click.
   FG_SEED=oac-seed.php sh tools/fg-preview.sh <port>; mark orders (phone_updated_at / address_updated_at);
   BASE=http://127.0.0.1:<port> APP=/<owner-app-path> ADDR=<order id with address_updated_at> node tools/ouh-shots.cjs */
const path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, APP = process.env.APP, OUT = path.resolve(__dirname, '../docs/lane-ouh');
require('node:fs').mkdirSync(OUT, { recursive: true });
(async () => {
  const b = await chromium.launch();
  for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2 });
    const p = await ctx.newPage(); const errs = [];
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
    await p.goto(BASE + '/admin/login'); await p.fill('#email', 'owner@example.com'); await p.fill('#password', 'preview-password');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    await p.evaluate(() => window.go('orders')); await p.waitForSelector('tr.olrow', { timeout: 20000 }); await p.waitForTimeout(400);
    const m = await p.evaluate(() => ({ rows: document.querySelectorAll('tr.olrow').length, upd: document.querySelectorAll('tr.olrow[data-olupd]').length,
      chips: [...document.querySelectorAll('.olup')].map((c) => c.textContent), sw: document.documentElement.scrollWidth,
      bg: getComputedStyle(document.querySelector('tr.olrow[data-olupd]>td')).backgroundColor }));
    await p.screenshot({ path: `${OUT}/admin-list-${w}.png` });
    if (w === 1280) {
      await Promise.all([p.waitForResponse((r) => r.url().includes('/detail')), p.click('tr.olrow[data-olupd][data-olrow="' + process.env.ADDR + '"] .ollink')]);
      await p.waitForSelector('#odShipView'); await p.waitForTimeout(400);
      await p.locator('#odGeneral').screenshot({ path: `${OUT}/admin-order-shipping-1280.png` });
      m.chip = await p.evaluate(() => (document.querySelector('#odShipView').parentElement.textContent.match(/Address updated by customer[^\n]*/) || [''])[0]);
    }
    console.log('admin', w, JSON.stringify(m), errs.length ? errs : 'no errors');
    await ctx.close();
  }
  const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); const errs = [];
  p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
  await p.goto(BASE + APP, { waitUntil: 'networkidle' }); await p.waitForSelector('[data-enrol]');
  await p.fill('input[name=email]', 'owner@example.com'); await p.fill('input[name=pin]', '482615'); await p.fill('input[name=device_name]', 'ouh');
  await Promise.all([p.waitForResponse((r) => r.url().endsWith('/api/enrol')), p.click('[data-enrol] button[type=submit]')]);
  await p.waitForTimeout(1500); await p.keyboard.press('Escape');
  await p.evaluate(() => { location.hash = '#/orders'; }); await p.waitForSelector('.row.ord', { timeout: 15000 }); await p.waitForTimeout(500);
  const m = await p.evaluate(() => ({ upd: document.querySelectorAll('.row.ord.upd').length, chips: [...document.querySelectorAll('.row.ord .up')].map((c) => c.textContent), sw: document.documentElement.scrollWidth }));
  await p.screenshot({ path: `${OUT}/owner-app-orders-390.png` });
  console.log('owner app', JSON.stringify(m), errs.length ? errs : 'no errors');
  await b.close();
})();
