/* 2.60.731: Track my order, wide two-column on desktop (>=1024px), unchanged on phones.
   sh tools/qq-preview.sh <port>; tinker tools/qq-seed-mail.php; BASE=http://127.0.0.1:<port> node tools/qq-track-wide-shots.cjs */
const path = require('node:path');
const { chromium } = require('playwright');
const OUT = path.resolve(__dirname, '../docs/lane-qq-fix');
(async () => {
  const b = await chromium.launch(); const rep = [];
  for (const [w, q] of [[390, 'found'], [1024, 'found'], [1280, 'found'], [1440, 'found'], [1280, 'form'], [1280, 'miss']]) {
    const p = await (await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 })).newPage();
    const errs = []; p.on('pageerror', e => errs.push(e.message)); p.on('console', m => { if (m.type() === 'error') errs.push(m.text()); });
    const qs = q === 'found' ? '?order=57170&email=owner%40kbeautybliss.com' : q === 'miss' ? '?order=57170&email=x%40y.z' : '';
    await p.goto(`${process.env.BASE}/track-my-order${qs}`, { waitUntil: 'networkidle' });
    await p.addStyleTag({ content: '[class*="wa-"],[class*="whats"],.kbb-chat,#kbb-chat{display:none!important}' }).catch(() => {});
    await p.screenshot({ path: `${OUT}/track-wide-${q}-${w}.png`, fullPage: true });
    rep.push({ w, q, sw: await p.evaluate(() => document.documentElement.scrollWidth),
      card: await p.evaluate(() => { const r = document.querySelector('.authcard').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; }),
      cols: await p.evaluate(() => { const c = document.querySelector('.kbbtr-cols'); return c ? getComputedStyle(c).gridTemplateColumns : 'no wrapper'; }),
      go: await p.locator('.kdt-go').evaluate(a => { const r = a.getBoundingClientRect(); return document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)?.closest('a') === a; }).catch(() => 'n/a'),
      errs });
  }
  await b.close(); console.log(JSON.stringify(rep));
})().catch(e => { console.error(e); process.exit(1); });
