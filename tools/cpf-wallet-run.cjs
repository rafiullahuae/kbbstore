/* (4 Dec 2026) Apple Pay / Google Pay with EVERY box empty, in a real Chromium on the real checkout page, js.stripe.com
   replaced by a stand-in that fires ready -> click -> confirm the way Stripe's Express Checkout Element does. Proves:
   the sheet opens (event.resolve() called, no box focused), the order POST carries the sheet's email/phone/name and
   express_wallet, and /checkout/place does not answer 422. The preview cannot reach api.stripe.com, so the answer after
   validation is the "could not start" refusal -- CheckoutWalletJourneyTest covers the rest with Stripe faked.
   FG_SEED=cpf-seed.php sh tools/fg-preview.sh <port>; BASE=http://127.0.0.1:<port> PID=<id> node tools/cpf-wallet-run.cjs */
const { chromium } = require('playwright');
const BASE = process.env.BASE, PID = Number(process.env.PID);
const STUB = `(function(){window.__ece=[];function el(type,opts){var h={};var e={on:function(n,f){h[n]=f;return e},off:function(){return e},
 mount:function(){if(type==='expressCheckout'){setTimeout(function(){h.ready&&h.ready({availablePaymentMethods:{applePay:true,googlePay:true}})},20)}},
 unmount:function(){},destroy:function(){},update:function(){},focus:function(){},blur:function(){},clear:function(){},collapse:function(){}};
 if(type==='expressCheckout')window.__ece.push({opts:opts,h:h});return e}
 window.Stripe=function(){return{elements:function(){return{create:el,getElement:function(){return null},update:function(){},fetchUpdates:async function(){return{}},submit:async function(){return{}}}},
 confirmPayment:async function(){return{paymentIntent:{status:'succeeded'}}},retrievePaymentIntent:async function(){return{}}}}})();`;
(async () => {
  const b = await chromium.launch();
  for (const w of [390, 1280]) for (const wallet of ['apple_pay', 'google_pay']) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Safari/605.1.15' });
    const p = await ctx.newPage(); const errs = [];
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
    await p.route('https://js.stripe.com/**', (r) => r.fulfill({ contentType: 'application/javascript', body: STUB }));
    let sent = null, answer = null;
    p.on('request', (r) => { if (r.method() === 'POST' && r.url().includes('/checkout/place')) sent = JSON.parse(r.postData() || '{}'); });
    p.on('response', async (r) => { if (r.request().method() === 'POST' && r.url().includes('/checkout/place')) answer = { status: r.status(), body: (await r.text()).slice(0, 240) }; });
    await p.goto(BASE + '/', { waitUntil: 'domcontentloaded' });
    const st = await p.evaluate(async (id) => (await fetch((window.KBB && window.KBB.base || '') + '/api/cart/add', { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.KBB.csrf }, body: JSON.stringify({ product_id: id, quantity: 1 }) })).status, PID);
    if (st !== 200) throw new Error('add ' + st);
    await p.goto(BASE + '/checkout/', { waitUntil: 'networkidle' });
    await p.waitForFunction(() => window.__ece && window.__ece.length > 0, null, { timeout: 8000 });
    const before = await p.evaluate(() => ({ email: document.getElementById('billing_email').value, n: window.__ece.length,
      opts: window.__ece.map((e) => ({ emailRequired: e.opts.emailRequired, phoneNumberRequired: e.opts.phoneNumberRequired })) }));
    const out = await p.evaluate(async (wallet) => {
      const e = window.__ece[0]; let resolved = false, failed = false;
      const active = () => document.activeElement && document.activeElement.name || '';
      e.h.click({ expressPaymentType: wallet, resolve: () => { resolved = true; } });
      const focusAfterClick = active();
      await e.h.confirm({ expressPaymentType: wallet, billingDetails: { name: 'Anin John', email: 'anin@icloud.com', phone: '+971501234567', address: { country: 'AE' } },
        paymentFailed: () => { failed = true; } });
      return { resolved, focusAfterClick, failed };
    }, wallet);
    await p.waitForTimeout(300);
    console.log(w, wallet, JSON.stringify({ before, out, sent: sent && { email: sent.billing_email, phone: sent.billing_phone, name: sent.billing_first_name, express_wallet: sent.express_wallet, payment_method: sent.payment_method, address: sent.billing_address_1 }, answer }), errs.length ? errs : 'no console errors');
    await ctx.close();
  }
  await b.close();
})();
