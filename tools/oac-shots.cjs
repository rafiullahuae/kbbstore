/* (3 Dec 2026) the order-received page's address check: before, edit open, saved ("You're all set now"), at 390 and
   1280; measures the buttons (clickable via elementFromPoint), scrollWidth, console errors, requests.
   FG_SEED=oac-seed.php sh tools/fg-preview.sh <port>; BASE=http://127.0.0.1:<port> ORDER=<n> node tools/oac-shots.cjs */
const path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, ORDER = process.env.ORDER, OUT = path.resolve(__dirname, '../docs/lane-oac');
(async () => {
  const b = await chromium.launch();
  for (const w of (process.env.WIDTHS || '390,1280').split(',').map(Number)) {
    const ctx = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2, userAgent: w === 390 ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1' : 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', isMobile: w === 390, hasTouch: w === 390 });
    const p = await ctx.newPage(); const errs = []; let posts = 0;
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
    p.on('response', async (r) => { if (r.request().method() === 'POST' && r.url().includes('/success/address')) console.log('RESP', r.status(), r.url(), (await r.text()).slice(0, 300)); });
    p.on('request', (r) => { if (r.method() === 'POST' && r.url().includes('/checkout/success/address')) posts++; });
    await p.goto(BASE + '/my-account/', { waitUntil: 'networkidle' });
    const f = p.locator('form:has(input[name=password])').first();
    await f.locator('input[name=email]').fill('aisha@example.com'); await f.locator('input[name=password]').fill('preview-pass-123');
    await Promise.all([p.waitForNavigation(), f.locator('button[type=submit]').first().click()]);
    await p.goto(BASE + '/checkout/success?order=' + ORDER, { waitUntil: 'networkidle' });
    const card = p.locator('#kbb-addr-check');
    await card.scrollIntoViewIfNeeded(); await p.evaluate(() => window.scrollBy(0, -80));
    const hit = (sel) => p.evaluate((sel) => { const el = document.querySelector(sel), r = el.getBoundingClientRect(), h = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); return h === el || el.contains(h); }, sel);
    const m1 = { ok: await hit('[data-ac-ok]'), edit: await hit('[data-ac-edit]'), sw: await p.evaluate(() => document.documentElement.scrollWidth), cardH: Math.round((await card.boundingBox()).height) };
    await p.screenshot({ path: `${OUT}/1-check-${w}.png` });
    await p.click('[data-ac-edit]');
    await p.fill('input[name=line1]', 'Villa 7, Street 12'); await p.fill('input[name=line2]', 'Al Barsha 2');
    await p.selectOption('select[name=state]', 'Dubai'); await p.fill('input[name=phone]', '+971 55 123 4567');
    await card.scrollIntoViewIfNeeded(); await p.evaluate(() => window.scrollBy(0, -80));
    await p.screenshot({ path: `${OUT}/2-edit-${w}.png` });
    await p.click('[data-ac-form] button[type=submit]');
    await p.waitForSelector('[data-ac-done]:not([hidden])');
    await card.scrollIntoViewIfNeeded(); await p.evaluate(() => window.scrollBy(0, -80));
    await p.screenshot({ path: `${OUT}/3-saved-${w}.png` });
    const after = await p.evaluate(() => [document.querySelector('[data-ac-lines]').innerText, document.querySelector('[data-ac-mirror]').innerText, document.documentElement.scrollWidth]);
    console.log(w, JSON.stringify(m1), JSON.stringify(after), 'posts', posts, errs.length ? errs : 'no errors');
    await ctx.close();
  }
  await b.close();
})();
