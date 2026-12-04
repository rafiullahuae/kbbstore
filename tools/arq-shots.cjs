/* (4 Dec 2026) "Ask to confirm address": the email (English 390/680, Arabic 390), the order screen's Shipping column
   before / asking / sent (1280 and 390), and the customer's "Update my address" page before and after a save (390).
   FG_SEED=oac-seed.php sh tools/fg-preview.sh <port>; render the emails with tools/arq-render.php in the preview env;
   BASE=http://127.0.0.1:<port> ORDER_ID=<id of 33445> LINK='<order-address url>' node tools/arq-shots.cjs */
const path = require('node:path');
const { chromium } = require('playwright');
const BASE = process.env.BASE, OUT = path.resolve(__dirname, '../docs/lane-arq');
(async () => {
  const b = await chromium.launch(); const log = (...a) => console.log(...a);
  for (const [f, w] of [['email-en', 390], ['email-en', 680], ['email-ar', 390]]) {
    const p = await b.newPage({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 });
    await p.goto('file://' + OUT + '/' + f + '.html'); await p.waitForTimeout(500);
    await p.screenshot({ path: `${OUT}/${f}-${w}.png`, fullPage: true });
    log(f, w, 'sw', await p.evaluate(() => document.documentElement.scrollWidth)); await p.close();
  }
  for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 2 });
    const p = await ctx.newPage(); const errs = [];
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
    await p.goto(BASE + '/admin/login'); await p.fill('#email', 'owner@example.com'); await p.fill('#password', 'preview-password');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    await p.evaluate(() => window.go('orders')); await p.waitForSelector('tr.olrow', { timeout: 20000 });
    await p.click('tr.olrow[data-olrow="' + process.env.ORDER_ID + '"] .ollink'); await p.waitForSelector('#odShipView', { timeout: 20000 }); await p.waitForTimeout(500);
    const card = p.locator('#odGeneral');
    const hit = await p.evaluate(() => { const el = document.getElementById('odAddrReqGo'); if (!el) return 'missing'; el.scrollIntoView({ block: 'center' }); const r = el.getBoundingClientRect(); return document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2) === el; });
    await card.screenshot({ path: `${OUT}/admin-${w}-1-button.png` });
    await p.click('#odAddrReqGo'); await p.waitForTimeout(200);
    await card.screenshot({ path: `${OUT}/admin-${w}-2-ask.png` });
    if (w === 1280) {
      const [r] = await Promise.all([p.waitForResponse((x) => x.url().includes('/address-request')), p.click('#odAddrReqSend')]);
      log('send', r.status(), (await r.text()).slice(0, 160));
      // The preview has no mail server, so the send reports a failure and leaves no mark (correct). Mark it as the
      // live shop would, then reopen the order to picture the "sent" state.
      require('node:child_process').execSync(`php -r '$p=new PDO("sqlite:${process.env.DB}"); $p->exec("update orders set address_request_sent_at=datetime(\\"now\\") where id=${process.env.ORDER_ID}");'`);
      await p.evaluate(() => window.go('orders')); await p.waitForSelector('tr.olrow'); await p.click('tr.olrow[data-olrow="' + process.env.ORDER_ID + '"] .ollink');
      await p.waitForSelector('#odAddrReqGo[data-again="1"]', { timeout: 10000 }); await p.waitForTimeout(300);
      await p.locator('#odGeneral').screenshot({ path: `${OUT}/admin-${w}-3-sent.png` });
    }
    log('admin', w, 'clickable', hit, 'sw', await p.evaluate(() => document.documentElement.scrollWidth), errs.length ? errs : 'no errors');
    await ctx.close();
  }
  const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1', isMobile: true, hasTouch: true });
  const p = await ctx.newPage(); const errs = [];
  p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
  await p.goto(process.env.LINK, { waitUntil: 'networkidle' });
  await p.screenshot({ path: `${OUT}/page-390-1-before.png`, fullPage: true });
  await p.fill('input[name=line1]', 'Villa 30, Al Wasl Road'); await p.fill('input[name=line2]', 'Jumeirah 1');
  await Promise.all([p.waitForNavigation(), p.click('.kbbad-btn')]);
  await p.screenshot({ path: `${OUT}/page-390-2-saved.png`, fullPage: true });
  log('page', 'sw', await p.evaluate(() => document.documentElement.scrollWidth), 'done', await p.locator('.kbbad-done').count(), errs.length ? errs : 'no errors');
  await b.close();
})();
