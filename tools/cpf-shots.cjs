/* (4 Dec 2026) paid first, details later. At 390 and 1280:
   1. checkout with only the email typed: which boxes would stop Place order, for Card, Tabby, Tamara and COD (read
      from the browser's own :invalid, which every Place-order path asks), and a picture with the card chosen;
   2. the order-received page of a paid order with no address: the boxes open at once; filled and saved.
   FG_SEED=cpf-seed.php sh tools/fg-preview.sh <port>; BASE=http://127.0.0.1:<port> ORDER=<n> PID=<id> node tools/cpf-shots.cjs */
const path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, ORDER = process.env.ORDER, PID = Number(process.env.PID), OUT = path.resolve(__dirname, '../docs/lane-cpf');
require('node:fs').mkdirSync(OUT, { recursive: true });
(async () => {
  const b = await chromium.launch();
  for (const w of (process.env.WIDTHS || '390,1280').split(',').map(Number)) {
    const ctx = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2, isMobile: w === 390, hasTouch: w === 390, userAgent: w === 390 ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1' : 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' });
    const p = await ctx.newPage(); const errs = [];
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error' && !/stripe/i.test(m.text())) errs.push(m.text()); });
    await p.goto(BASE + '/', { waitUntil: 'domcontentloaded' });
    const st = await p.evaluate(async (id) => (await fetch((window.KBB && window.KBB.base || '') + '/api/cart/add', { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.KBB.csrf }, body: JSON.stringify({ product_id: id, quantity: 1 }) })).status, PID);
    if (st !== 200) throw new Error('add ' + st);
    await p.goto(BASE + '/checkout/', { waitUntil: 'networkidle' });
    await p.fill('#billing_email', 'anin@example.com');
    const offered = await p.$$eval('input[name="payment_method"]', (a) => a.map((r) => r.value));
    const stops = {};
    for (const m of ['stripe', 'tabby', 'tamara', 'cod']) {
      if (!offered.includes(m)) { stops[m] = 'not offered'; continue; }
      await p.evaluate((m) => { const r = document.querySelector('input[name="payment_method"][value="' + m + '"]'); r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }, m);
      stops[m] = await p.evaluate(() => [...document.querySelectorAll('#billing_email, [name^="billing_"]')].filter((e) => e.willValidate && !e.validity.valid).map((e) => e.name));
    }
    await p.evaluate(() => { const r = document.querySelector('input[name="payment_method"][value="stripe"]'); r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); r.closest('li, .wc_payment_method, label')?.scrollIntoView({ block: 'center', behavior: 'instant' }); });
    await p.screenshot({ path: `${OUT}/1-checkout-card-${w}.png` });
    const sw1 = await p.evaluate(() => document.documentElement.scrollWidth);

    const lp = await ctx.newPage();
    await lp.goto(BASE + '/my-account/', { waitUntil: 'networkidle' });
    const f = lp.locator('form:has(input[name=password])').first();
    await f.locator('input[name=email]').fill('aisha@example.com'); await f.locator('input[name=password]').fill('preview-pass-123');
    await Promise.all([lp.waitForNavigation(), f.locator('button[type=submit]').first().click()]);
    await lp.goto(BASE + '/checkout/success?order=' + ORDER, { waitUntil: 'networkidle' });
    lp.on('response', async (r) => { if (r.request().method() === 'POST' && r.url().includes('/success/address')) console.log('RESP', r.status(), (await r.text()).slice(0, 300)); });
    const card = lp.locator('#kbb-addr-check');
    await card.scrollIntoViewIfNeeded(); await lp.evaluate(() => window.scrollBy(0, -80));
    const open = await lp.evaluate(() => ({ form: !document.querySelector('[data-ac-form]').hidden, yesBtn: !document.querySelector('[data-ac-acts]').hidden, box: !document.querySelector('[data-ac-lines]').hidden, sw: document.documentElement.scrollWidth }));
    await lp.screenshot({ path: `${OUT}/2-thankyou-empty-${w}.png` });
    await lp.fill('input[name=line1]', 'Villa 7, Street 12'); await lp.fill('input[name=line2]', 'Al Barsha 2');
    await lp.selectOption('select[name=state]', 'Dubai'); await lp.fill('input[name=phone]', '+971 55 123 4567');
    await lp.click('[data-ac-form] button[type=submit]');
    await lp.waitForSelector('[data-ac-done]:not([hidden])');
    await card.scrollIntoViewIfNeeded(); await lp.evaluate(() => window.scrollBy(0, -80));
    await lp.screenshot({ path: `${OUT}/3-thankyou-saved-${w}.png` });
    const saved = await lp.evaluate(() => document.querySelector('[data-ac-lines]').innerText);
    console.log(w, 'stops', JSON.stringify(stops), 'checkout scrollWidth', sw1, 'thank-you', JSON.stringify(open), 'saved', JSON.stringify(saved), errs.length ? errs : 'no errors');
    await ctx.close();
  }
  await b.close();
})();
