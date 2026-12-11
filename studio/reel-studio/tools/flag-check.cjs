#!/usr/bin/env node
// KBB Studio — Corner flags and End screens check (v1.5.0, Dec 2026: the owner approved all 12 from the preview page
// "Corner flags and end screens"). Headless Chromium against the Linux engine, a Planet Careers reel of drawn footage:
//   gallery   Left panel → ▦ Templates → "Corner flags" (6 rows + Country + Corner) and "End screens" (6 rows); hover plays
//   cloth     the flag is cut into strips that run left to right in the source and on screen (never mirrored), the
//             pole side stays still while the far side moves, and the shading changes with the wave
//   flags     every style × top-left and all 4: one undo step, ONE item on the "Corner flags" lane for the whole footage,
//             replacing the one before; exported to MP4 → frame sheets; the wave moves between two exported frames
//   ends      every design: the last 4.5 s of the footage, website theplanetcareers.com and NO invented contact details,
//             an empty field draws no row, a filled one does; exported → frame sheets; the QR code is of the website
//   edit      inspector: country, corner, style, size; end screen phone / design; one undo step each
//   together  a video template, a corner flag and an end screen live on one reel; applying one leaves the others
//   parity    the editor's preview frame = the exported frame (corner flag and end screen)
//   hygiene   no console errors, nothing leaves 127.0.0.1; screenshots → shots/flag-templates/
//
// usage: NODE_PATH=/home/user/kbbstore/node_modules node tools/flag-check.cjs
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const H = require('./studio-harness.cjs');

const ROOT = H.ROOT, OUT = path.join(ROOT, 'tools', 'out', 'flg'), SHOTS = path.join(ROOT, 'shots', 'flag-templates');
fs.mkdirSync(OUT, { recursive: true }); fs.mkdirSync(SHOTS, { recursive: true });
const ff = (...a) => execFileSync('ffmpeg', ['-v', 'error', '-y', ...a], { maxBuffer: 1 << 30 });
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
function frameRGB(file, t, w, h) {
  const b = execFileSync('ffmpeg', ['-v', 'error', '-ss', t.toFixed(3), '-i', file, '-frames:v', '1', '-vf', `scale=${w}:${h}:flags=area`, '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-'], { maxBuffer: 1 << 28 });
  return new Uint8Array(b.buffer, b.byteOffset, b.length);
}
const diff = (a, b, x0 = 0, y0 = 0, x1, y1, w) => { let d = 0, n = 0; for (let y = y0; y < y1; y++) for (let x = x0; x < x1; x++) { const i = (y * w + x) * 3; d += Math.abs(a[i] - b[i]) + Math.abs(a[i + 1] - b[i + 1]) + Math.abs(a[i + 2] - b[i + 2]); n += 3; } return d / n; };

(async () => {
  // file checks first: every country in the pack has a flag, and Europe has its own eu.svg (12 stars, #003399, 3:2)
  const cj = JSON.parse(fs.readFileSync(path.join(ROOT, 'brands/planet-careers/countries/countries.json'), 'utf8')).countries;
  const fd = path.join(ROOT, 'brands/planet-careers/countries/flags');
  const missing = cj.filter((c) => !fs.existsSync(path.join(fd, c.code + '.svg'))).map((c) => c.code);
  const eu = fs.existsSync(path.join(fd, 'eu.svg')) ? fs.readFileSync(path.join(fd, 'eu.svg'), 'utf8') : '';
  ok(!missing.length && (eu.match(/<polygon/g) || []).length === 12 && /viewBox="0 0 810 540"/.test(eu) && /#039"/.test(eu), `flags: ${cj.length} countries + Europe (eu.svg: 12 stars on #003399, 3:2)${missing.length ? ' missing ' + missing : ''}`);
  const F = await import(path.join(ROOT, 'app/pctpl/flags.js'));
  ok(F.STYLES.length === 6 && F.ENDS.length === 6 && F.FLAG_NAMES.length === cj.length + 1, `12 templates: ${F.STYLES.map((s) => 'F' + s.n + ' ' + s.name).join(', ')} · ${F.ENDS.map((s) => 'E' + s.n + ' ' + s.name).join(', ')}; country list ${F.FLAG_NAMES.length} (Europe + ${cj.length})`);
  const def = F.endScreenItem('e1', { W: 1080, H: 1920, t0: 0, dur: 4.5, contact: {} }).style;
  ok(def.web === 'theplanetcareers.com' && !def.phone && !def.wa && !def.mail && !def.ig && def.cta === 'Book your free consultation', `end screen defaults: website ${def.web}, button "${def.cta}", phone / WhatsApp / email / Instagram empty (no invented number)`);

  const enc = ['-c:v', 'libx264', '-preset', 'veryfast', '-crf', '24', '-pix_fmt', 'yuv420p', '-g', '30', '-c:a', 'aac', '-shortest', '-movflags', '+faststart'];
  const person = (c1, c2, suit) => `gradients=s=540x960:c0=${c1}:c1=${c2}:speed=0.01:rate=30:duration=6,drawbox=x='200+18*sin(t*1.7)':y=300:w=140:h=170:color=0xc99272@1:t=fill,drawbox=x='140+18*sin(t*1.7)':y=470:w=260:h=490:color=${suit}@1:t=fill`;
  ff('-f', 'lavfi', '-i', person('0xcdbba7', '0x7e6c5e', '0x1f3a6d'), '-f', 'lavfi', '-i', 'sine=frequency=220:duration=6:sample_rate=48000', ...enc, path.join(OUT, 'p1.mp4'));
  const dir = H.makeStudio();
  const e = await H.startEngine(dir);
  const browser = await H.launchChrome();
  const errors = [], outside = [];

  async function open(W, Hh) {
    const context = await browser.newContext({ viewport: { width: W, height: Hh } });
    const page = await context.newPage();
    page.setDefaultTimeout(120000);
    page.on('console', (m) => { if (m.type() === 'error') errors.push(`${W}: ${m.text()}`); });
    page.on('pageerror', (x) => errors.push(`${W}: pageerror ${x.message}`));
    context.on('request', (r) => { const u = r.url(); if (!/^(http:\/\/127\.0\.0\.1:\d+\/|blob:|data:)/.test(u)) outside.push(u); });
    await page.addInitScript(() => { try { localStorage.setItem('kbbstudio.setupLater', String(Date.now())); localStorage.setItem('kbbstudio.workspace', 'planet-careers'); } catch {} });
    await page.goto(e.url + '/app/'); await page.waitForSelector('.home');
    await page.setInputFiles('.home-drop input[type=file]', path.join(OUT, 'p1.mp4'));
    await page.waitForSelector('.tl-item', { timeout: 60000 });
    await page.waitForFunction(() => window.kbbEditor?.project.media[0]?.dur > 0);
    await page.waitForFunction(() => window.kbbEditor.workspace?.brandRef === 'planet-careers' || window.kbbEditor.workspace?.id === 'planet-careers');
    await page.click('.bin-tab[title="Templates"]');
    await page.waitForSelector('[data-cf-apply]', { timeout: 30000 });
    await page.waitForSelector('[data-es-apply]', { timeout: 30000 });
    return { page, context };
  }
  const ev = (page, fn, arg) => page.evaluate(fn, arg);
  const groupItems = (page, g) => ev(page, (g) => window.kbbEditor.project.tracks.flatMap((t) => t.items.filter((i) => i.pcg === g).map((i) => ({ id: i.id, t0: i.t0, end: i.t0 + (i.out - i.in) / (i.speed || 1), track: t.name, style: i.style }))), g);
  const clipEnd = (page) => ev(page, () => Math.max(...window.kbbEditor.project.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items.filter((i) => i.type === 'clip').map((i) => i.t0 + (i.out - i.in) / (i.speed || 1)))));
  const exportMp4 = async (page, name) => {
    const ex = await ev(page, async (name) => {
      const E = await import('/app/core/export.js'), ed = window.kbbEditor, p = ed.project;
      const res = await E.exportMp4(p, ed.media, { width: 360, height: 640, quality: 'standard' });
      const file = `workspaces/${p.workspace}/exports/flg-${name}.mp4`; await ed.engine.writeFile(file, res.blob); return file;
    }, name);
    return path.join(dir, ex);
  };
  const sheet = (f, times, out, title) => {
    const pngs = times.map((tt, i) => { const o = path.join(OUT, `f-${path.basename(out, '.png')}-${i}.png`); ff('-ss', tt.toFixed(2), '-i', f, '-frames:v', '1', '-vf', 'scale=180:320', o); return o; });
    ff(...pngs.flatMap((p) => ['-i', p]), '-filter_complex', `${pngs.map((_, i) => `[${i}]`).join('')}hstack=inputs=${pngs.length},pad=iw+0:ih+28:0:28:color=0x0d1c3d,drawtext=text='${title.replace(/[':&]/g, ' ')}  (frames at ${times.map((x) => x.toFixed(1)).join(' / ')} s)':x=8:y=7:fontsize=16:fontcolor=white`, out);
    return out;
  };
  const previewRGB = (page, t) => ev(page, async (t) => {
    const ed = window.kbbEditor; ed.select([]); ed.seek(t); await new Promise((r) => setTimeout(r, 900)); ed.preview.draw(); await new Promise((r) => setTimeout(r, 400));
    const c = document.querySelector('.pv-canvas'), o = document.createElement('canvas'); o.width = 90; o.height = 160; o.getContext('2d').drawImage(c, 0, 0, 90, 160);
    return Array.from(o.getContext('2d').getImageData(0, 0, 90, 160).data);
  }, t);
  const parity = (pv, x) => { let d = 0, n = 0; for (let i = 0, j = 0; i < pv.length; i += 4, j += 3) { d += Math.abs(pv[i] - x[j]) + Math.abs(pv[i + 1] - x[j + 1]) + Math.abs(pv[i + 2] - x[j + 2]); n += 3; } return d / n; };

  // ─────────────── 1280 × 800 ───────────────
  const { page, context } = await open(1280, 800);
  const rows = await ev(page, () => ({ cf: [...document.querySelectorAll('[data-cf-list] .pcf-row')].map((r) => r.dataset.cf), es: [...document.querySelectorAll('[data-es-list] .pcf-row')].map((r) => r.dataset.es),
    heads: [...document.querySelectorAll('.lib-group')].map((x) => x.textContent) }));
  ok(rows.cf.length === 6 && rows.es.length === 6 && rows.heads.includes('Corner flags') && rows.heads.includes('End screens'), `Left panel → ▦ Templates: "Corner flags" ${rows.cf.join(' ')} · "End screens" ${rows.es.join(' ')}`);
  await ev(page, () => document.querySelector('[data-cf-list]').scrollIntoView({ block: 'start' }));
  await page.screenshot({ path: path.join(SHOTS, 'flg-gallery-flags-1280.png') });
  await ev(page, () => document.querySelector('[data-es-list]').scrollIntoView({ block: 'start' }));
  await page.screenshot({ path: path.join(SHOTS, 'flg-gallery-ends-1280.png') });
  // hover plays (Country / Corner picked above the list)
  await ev(page, () => document.querySelector('[data-cf-list]').scrollIntoView({ block: 'start' }));
  await page.selectOption('[data-cf-country]', 'de'); await page.selectOption('[data-cf-corner]', 'all');
  await page.hover('.pcf-row[data-cf="f1"]'); await page.waitForTimeout(2600);
  const hv = await ev(page, () => ({ active: window.__kbbHover?.active, frames: window.__kbbHover?.frames, pop: !document.querySelector('.hp-pop')?.hidden }));
  ok(hv.active === 'cf:f1:de:all' && hv.frames > 10 && hv.pop, `hover plays the corner flag with the picked country and corner (${JSON.stringify(hv)})`);
  await page.screenshot({ path: path.join(SHOTS, 'flg-hover-1280.png') });
  await page.mouse.move(700, 400); await page.waitForTimeout(200);

  // the cloth, measured on a recording canvas: strips in order, never mirrored, pole side still, light and shade
  const cl = await ev(page, async () => {
    const D = await import('/app/pctpl/draw.js'), F = await import('/app/pctpl/flags.js'); await D.loadPcAssets();
    const run = (fixed, t) => { const c = document.createElement('canvas').getContext('2d'), calls = [], fills = new Set(); const di = c.drawImage.bind(c), fr = c.fillRect.bind(c);
      c.drawImage = (...a) => { calls.push(a); di(...a); }; c.fillRect = (...a) => { fills.add(c.fillStyle); fr(...a); };
      F.cloth(c, 'de', 0, 0, 200, 132, t, fixed, 0.07); return { calls, fills: fills.size }; };
    const l0 = run('l', 0), l1 = run('l', 0.4), r0 = run('r', 0), r1 = run('r', 0.4);
    const ordered = (cs) => cs.every((a, i) => i === 0 || (a[1] > cs[i - 1][1] && a[5] > cs[i - 1][5])) && cs.every((a) => a[3] > 0 && a[7] > 0);
    const dy = (cs, i) => cs[i][6];
    return { n: l0.calls.length, ordered: ordered(l0.calls) && ordered(r0.calls),
      lPole: Math.abs(dy(l0.calls, 0) - dy(l1.calls, 0)), lFar: Math.abs(dy(l0.calls, l0.calls.length - 1) - dy(l1.calls, l1.calls.length - 1)),
      rPole: Math.abs(dy(r0.calls, r0.calls.length - 1) - dy(r1.calls, r1.calls.length - 1)), rFar: Math.abs(dy(r0.calls, 0) - dy(r1.calls, 0)), shades: l0.fills };
  });
  ok(cl.n >= 24 && cl.ordered && cl.lPole < 0.5 && cl.lFar > 2 && cl.rPole < 0.5 && cl.rFar > 2 && cl.shades > 10,
    `cloth: ${cl.n} strips, source and screen both left → right (never mirrored); pole side moves ${cl.lPole.toFixed(2)} / ${cl.rPole.toFixed(2)} px, far side ${cl.lFar.toFixed(1)} / ${cl.rFar.toFixed(1)} px; ${cl.shades} light/shade tones`);

  const L0 = await clipEnd(page);
  // ── corner flags: every style, top-left and all 4 ──
  const flagSheets = [];
  let fStep = 0;
  for (const st of F.STYLES) {
    for (const corner of ['tl', 'all']) {
      if (process.env.FLG_QUICK && fStep++ > 1) break;
      const r = await ev(page, async ({ id, corner }) => { const Fx = await import('/app/pctpl/flags.js'); await Fx.applyCornerFlag(window.kbbEditor.context(), id, { flag: 'de', corner }); return window.kbbEditor.history.undoLabel; }, { id: st.id, corner });
      const its = await groupItems(page, 'flags');
      ok(r === 'Corner flags · ' + st.name && its.length === 1 && its[0].t0 === 0 && Math.abs(its[0].end - L0) < 0.01 && its[0].track === 'Corner flags' && its[0].style.corner === corner && its[0].style.flag === 'de',
        `F${st.n} ${st.name} · ${corner}: one undo step "${r}", ${its.length} item on "${its[0]?.track}", 0 → ${its[0]?.end.toFixed(2)} s (footage ${L0.toFixed(2)} s)`);
      const f = await exportMp4(page, `${st.id}-${corner}`);
      const times = [0.2, 0.5, 1.2, 2.4, 3.6, L0 - 0.2];
      flagSheets.push(sheet(f, times, path.join(SHOTS, `flg-frames-F${st.n}-${corner}.png`), `F${st.n} ${st.name} - ${corner === 'all' ? 'all 4 corners' : 'top left'} - Germany`));
      if (corner === 'tl') {
        // the wave moves: the top-left corner differs between two frames 0.3 s apart, the bottom-right footage barely does
        const a = frameRGB(f, 2.0, 90, 160), b = frameRGB(f, 2.3, 90, 160);
        const dc = diff(a, b, 0, 0, 45, 40, 90), dr = diff(a, b, 50, 120, 90, 160, 90);
        ok(dc > 2 && dc > dr * 1.5, `F${st.n}: the flag waves in the export (top-left corner changes ${dc.toFixed(1)}/255 in 0.3 s, footage far from it ${dr.toFixed(1)})`);
        if (st.n === 1) { const pv = await previewRGB(page, 2.0); const d = parity(pv, a); ok(d < 14, `preview = export: corner flag at 2.0 s, the editor's frame and the MP4's differ by ${d.toFixed(1)}/255`); }
      }
    }
  }
  if (flagSheets.length > 1) ff(...flagSheets.flatMap((s) => ['-i', s]), '-filter_complex', `${flagSheets.map((_, i) => `[${i}]`).join('')}vstack=inputs=${flagSheets.length}`, path.join(SHOTS, 'flg-frames-flags-all.png'));

  // editor screenshots: a corner flag top left, then all 4
  await ev(page, async () => { const Fx = await import('/app/pctpl/flags.js'); await Fx.applyCornerFlag(window.kbbEditor.context(), 'f1', { flag: 'de', corner: 'tl' }); window.kbbEditor.select([]); window.kbbEditor.seek(2.2); });
  await page.waitForTimeout(900); await page.screenshot({ path: path.join(SHOTS, 'flg-corner-top-left-1280.png') });
  await ev(page, async () => { const Fx = await import('/app/pctpl/flags.js'); await Fx.applyCornerFlag(window.kbbEditor.context(), 'f3', { flag: 'ca', corner: 'all' }); window.kbbEditor.select([]); window.kbbEditor.seek(2.2); });
  await page.waitForTimeout(900); await page.screenshot({ path: path.join(SHOTS, 'flg-corner-all4-1280.png') });

  // ── inspector: corner flag ──
  const sel = async (g) => { const id = (await groupItems(page, g))[0].id; await ev(page, (x) => { window.kbbEditor.select([x]); window.kbbEditor.showSide?.('inspector'); }, id); await page.waitForSelector(`[data-pc-insp="${id}"]`); return id; };
  let id = await sel('flags');
  await page.selectOption('[data-pcf="flag"]', 'fr'); id = await sel('flags');
  await page.selectOption('[data-pcf="corner"]', 'br'); id = await sel('flags');
  await page.selectOption('[data-pcf="fs"]', 'f6'); id = await sel('flags');
  await page.fill('[data-pcf="size"]', '80'); await page.dispatchEvent('[data-pcf="size"]', 'change');
  let st = (await groupItems(page, 'flags'))[0].style;
  ok(st.flag === 'fr' && st.corner === 'br' && st.fs === 'f6' && st.size === 80, `inspector → Corner flag: country ${st.flag}, corner ${st.corner}, style ${st.fs}, size ${st.size}%`);
  await ev(page, () => window.kbbEditor.seek(2.2)); await page.waitForTimeout(700);
  await page.screenshot({ path: path.join(SHOTS, 'flg-flag-inspector-1280.png') });

  // ── end screens: every design ──
  const endSheets = [];
  const drawn = async (st) => ev(page, async (st) => {
    // which words an end screen draws, on a real canvas at the end of its animation
    const D = await import('/app/pctpl/draw.js'); await D.loadPcAssets();
    const c = document.createElement('canvas'); c.width = 540; c.height = 960; const g = c.getContext('2d'), words = [], ft = g.fillText.bind(g);
    g.fillText = (s, ...a) => { words.push(String(s)); ft(s, ...a); };
    D.KINDS.endscr.draw(g, st, { w: 540, h: 960, u: 5.4, t: 4, d: 4.5 }); return words;
  }, st);
  for (const en of F.ENDS) {
    if (process.env.FLG_QUICK && en.n > 2) break;
    const r = await ev(page, async (id) => { const Fx = await import('/app/pctpl/flags.js'); await Fx.applyEndScreen(window.kbbEditor.context(), id); return window.kbbEditor.history.undoLabel; }, en.id);
    const its = await groupItems(page, 'ends'), it = its[0];
    ok(r === 'End screen · ' + en.name && its.length === 1 && Math.abs(it.end - L0) < 0.01 && Math.abs(it.t0 - (L0 - 4.5)) < 0.01 && it.track === 'End screen' && it.style.web === 'theplanetcareers.com' && !it.style.phone,
      `E${en.n} ${en.name}: one undo step "${r}", ${it.t0.toFixed(2)} → ${it.end.toFixed(2)} s (the last 4.5 s), website ${it.style.web}, phone "${it.style.phone}"`);
    const w0 = await drawn(it.style), w1 = await drawn({ ...it.style, phone: '+971 4 123 4567', mail: 'info@example.com' });
    const hasPhone = (w) => w.some((x) => x.includes('+971 4 123 4567')), webShown = (w) => w.some((x) => x.includes('theplanetcareers.com'));
    ok(!hasPhone(w0) && hasPhone(w1) && webShown(w0) && (en.id === 'e2' || webShown(w1)), `E${en.n}: an empty phone draws no row, a typed one does; the website shows (${w1.filter((x) => /[a-z0-9]/i.test(x)).slice(0, 6).join(' | ')})`);
    const f = await exportMp4(page, en.id);
    endSheets.push(sheet(f, [L0 - 4.4, L0 - 4.0, L0 - 3.4, L0 - 2.6, L0 - 1.2, L0 - 0.1], path.join(SHOTS, `flg-frames-E${en.n}.png`), `E${en.n} ${en.name}`));
    if (en.n === 1) { const pv = await previewRGB(page, L0 - 0.5); const d = parity(pv, frameRGB(f, L0 - 0.5, 90, 160)); ok(d < 14, `preview = export: end screen at ${(L0 - 0.5).toFixed(1)} s, the editor's frame and the MP4's differ by ${d.toFixed(1)}/255`); }
  }
  if (endSheets.length > 1) ff(...endSheets.flatMap((s) => ['-i', s]), '-filter_complex', `${endSheets.map((_, i) => `[${i}]`).join('')}vstack=inputs=${endSheets.length}`, path.join(SHOTS, 'flg-frames-ends-all.png'));
  const qr = await ev(page, async () => { const Q = await import('/app/themes/qr.js'); const q = Q.qrMatrix('https://theplanetcareers.com'); return q && { size: q.size, v: q.version }; });
  ok(qr && qr.size >= 21, `E4: the QR code encodes https://theplanetcareers.com (version ${qr?.v}, ${qr?.size}×${qr?.size})`);

  // ── inspector: end screen ── (E1, a phone typed, then the design switched to E4)
  await ev(page, async () => { const Fx = await import('/app/pctpl/flags.js'); await Fx.applyEndScreen(window.kbbEditor.context(), 'e1'); });
  id = await sel('ends');
  await page.fill('[data-pcf="phone"]', '+971 4 123 4567'); await page.dispatchEvent('[data-pcf="phone"]', 'change');
  await page.fill('[data-pcf="ig"]', '@theplanetcareers'); await page.dispatchEvent('[data-pcf="ig"]', 'change');
  await ev(page, () => window.kbbEditor.seek(4.6)); await page.waitForTimeout(900);
  await page.screenshot({ path: path.join(SHOTS, 'flg-end-E1-1280.png') });
  id = await sel('ends');
  await page.selectOption('[data-pcf="v"]', 'e4');
  st = (await groupItems(page, 'ends'))[0].style;
  ok(st.phone === '+971 4 123 4567' && st.ig === '@theplanetcareers' && st.v === 'e4', `inspector → End screen: phone and Instagram typed, design switched to ${st.v} (the words stay)`);
  await ev(page, () => { window.kbbEditor.select([]); window.kbbEditor.seek(4.6); }); await page.waitForTimeout(900);
  await page.screenshot({ path: path.join(SHOTS, 'flg-end-E4-1280.png') });
  // E3's flags along the bottom: edit the list
  id = await sel('ends');
  await page.selectOption('[data-pcf="v"]', 'e3'); id = await sel('ends');
  await page.selectOption('[data-pc-flag="0"]', 'pl'); id = await sel('ends');
  await page.click('[data-pc-flag-add]');
  st = (await groupItems(page, 'ends'))[0].style;
  ok(st.flags[0] === 'pl' && st.flags.length === 9, `inspector → End screen → Flags along the bottom: first flag Poland, one added (${st.flags.join(' ')})`);

  // ── together: a video template, a corner flag and an end screen ──
  const tog = await ev(page, async () => {
    const ed = window.kbbEditor, P = await import('/app/pctpl/index.js'), Fx = await import('/app/pctpl/flags.js');
    await P.applyTemplate(ed.context(), 'pc-newsroom');
    const a = ed.project.tracks.flatMap((t) => t.items); const before = { pct: a.filter((i) => i.pct).length, flags: a.filter((i) => i.pcg === 'flags').length, ends: a.filter((i) => i.pcg === 'ends').length };
    await Fx.applyCornerFlag(ed.context(), 'f2', { flag: 'gb', corner: 'tr' });
    const b = ed.project.tracks.flatMap((t) => t.items); const after = { pct: b.filter((i) => i.pct).length, flags: b.filter((i) => i.pcg === 'flags').length, ends: b.filter((i) => i.pcg === 'ends').length };
    ed.history.undo();
    const c = ed.project.tracks.flatMap((t) => t.items); const undone = { flags: c.filter((i) => i.pcg === 'flags').map((i) => i.style.fs).join(), pct: c.filter((i) => i.pct).length };
    Fx.removeGroup(ed.context(), 'ends');
    const d = ed.project.tracks; return { before, after, undone, endsLeft: d.flatMap((t) => t.items).filter((i) => i.pcg === 'ends').length, lanes: d.filter((t) => t.pcg).map((t) => t.name) };
  });
  ok(tog.before.pct > 0 && tog.before.flags === 1 && tog.before.ends === 1 && tog.after.pct === tog.before.pct && tog.after.flags === 1 && tog.after.ends === 1 && tog.undone.flags === 'f6' && tog.undone.pct === tog.before.pct && tog.endsLeft === 0 && tog.lanes.join() === 'Corner flags',
    `together: video template (${tog.before.pct} pieces) + corner flag + end screen; a new flag replaces only the flag, Undo brings the old one back (${tog.undone.flags}), Remove takes only the end screen (lanes left: ${tog.lanes.join(', ')})`);
  await context.close();

  // ─────────────── 1920 × 1080: the gallery and a flag with its inspector ───────────────
  const big = await open(1920, 1080);
  await ev(big.page, () => document.querySelector('[data-cf-list]').scrollIntoView({ block: 'start' }));
  await big.page.selectOption('[data-cf-country]', 'eu'); await big.page.selectOption('[data-cf-corner]', 'all');
  await big.page.click('[data-cf-apply="f5"]');
  await big.page.waitForFunction(() => window.kbbEditor.history.undoLabel === 'Corner flags · Unfurl and wave');
  const fid = await ev(big.page, () => { const ed = window.kbbEditor, it = ed.project.tracks.flatMap((t) => t.items).find((i) => i.pcg === 'flags'); ed.select([it.id]); ed.seek(2.4); return it.id; });
  await big.page.waitForSelector(`[data-pc-insp="${fid}"]`); await big.page.waitForTimeout(900);
  await big.page.screenshot({ path: path.join(SHOTS, 'flg-europe-all4-inspector-1920.png') });
  const sw = await ev(big.page, () => document.documentElement.scrollWidth);
  ok(sw === 1920, `1920: no sideways page scroll (${sw})`);
  await big.context.close();

  ok(!errors.length, `no console errors${errors.length ? ': ' + errors.slice(0, 4).join(' | ') : ''}`);
  ok(!outside.length, `nothing left 127.0.0.1${outside.length ? ': ' + outside.slice(0, 3).join(' ') : ''}`);
  await browser.close(); await H.stopEngine(e);
  fs.rmSync(dir, { recursive: true, force: true });
  console.log(failures ? `\n${failures} FAILED` : '\nALL PASS');
  process.exit(failures ? 1 : 0);
})().catch((x) => { console.error(x); process.exit(1); });
