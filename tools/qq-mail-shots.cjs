/* Preview: the shipped email before/after (Shipped with Quiqup) and /track-my-order with the Quiqup strip.
   sh tools/qq-preview.sh <port>; tinker tools/qq-seed-mail.php; BASE=http://127.0.0.1:<port> EMAIL=<order email> node tools/qq-mail-shots.cjs */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require('playwright');
const OUT = path.resolve(__dirname, '../docs/lane-qq-fix'), LOG = path.resolve(__dirname, '../storage/qq-logs');
(async () => {
  const b = await chromium.launch(); const rep = [];
  for (const w of [390, 1280]) {
    for (const k of ['before', 'after']) {
      const p = await (await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 })).newPage();
      await p.setContent(fs.readFileSync(`${LOG}/mail-${k}.html`, 'utf8'), { waitUntil: 'load' });
      await p.screenshot({ path: `${OUT}/mail-shipped-${k}-${w}.png`, fullPage: true });
      rep.push({ w, k, sw: await p.evaluate(() => document.documentElement.scrollWidth), btn: await p.evaluate(() => [...document.querySelectorAll('a')].filter(a => /Track/.test(a.textContent)).map(a => a.textContent.trim() + ' -> ' + a.href)) });
    }
    const p = await (await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 })).newPage();
    const errs = []; p.on('pageerror', e => errs.push(e.message)); p.on('console', m => { if (m.type() === 'error') errs.push(m.text()); });
    await p.goto(`${process.env.BASE}/track-my-order?order=57170&email=${encodeURIComponent(process.env.EMAIL)}`, { waitUntil: 'networkidle' });
    await p.screenshot({ path: `${OUT}/track-quiqup-${w}.png`, fullPage: true });
    const go = p.locator('.kdt-go');
    rep.push({ w, k: 'track', sw: await p.evaluate(() => document.documentElement.scrollWidth), strip: await p.locator('.kdt-qq').innerText().catch(() => 'none'),
      href: await go.getAttribute('href').catch(() => null), hit: await go.evaluate(a => { const r = a.getBoundingClientRect(); return document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)?.closest('a') === a; }).catch(() => null), h: await go.evaluate(a => a.offsetHeight).catch(() => null), errs });
  }
  await b.close(); console.log(JSON.stringify(rep, null, 1));
})().catch(e => { console.error(e); process.exit(1); });
