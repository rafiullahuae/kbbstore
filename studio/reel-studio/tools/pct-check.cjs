#!/usr/bin/env node
// KBB Studio — Planet Careers video templates check (Dec 2026, the owner: "okay give me patch" on the 13 approved
// designs). Headless Chromium against the Linux engine, a Planet Careers reel made of drawn test footage:
//   gallery   Left panel → ▦ Templates → "Planet Careers video templates": 13 rows, hover plays one (frames drawn)
//   apply     every template: one undo step, its pieces as 'pc.el' items on Template lanes, timed to the reel (the end
//             card starts where the footage ends), sample caption lines (no captions yet), no console errors
//   export    each template exported to MP4 (360×640) → a frame sheet per template + one for all 13; a WebM (alpha)
//             export of one template's overlays; preview canvas vs the exported frame at the same moment
//   edit      inspector: headline words, Arabic line, flag, side-strip phrase + its flag + speed, countdown (fixed
//             value), the whole template's country; captions already on the reel get the template's caption look
//   podcast   two clips → stacked top / bottom; one clip → full screen with a note; another template puts it back
//   hygiene   no console errors, nothing leaves 127.0.0.1; screenshots at 1280×800 and 1920×1080 → shots/pc-templates/
//
// usage: NODE_PATH=/home/user/kbbstore/node_modules node tools/pct-check.cjs
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const H = require('./studio-harness.cjs');

const ROOT = H.ROOT, OUT = path.join(ROOT, 'tools', 'out', 'pct'), SHOTS = path.join(ROOT, 'shots', 'pc-templates');
fs.mkdirSync(OUT, { recursive: true }); fs.mkdirSync(SHOTS, { recursive: true });
const ff = (...a) => execFileSync('ffmpeg', ['-v', 'error', '-y', ...a], { maxBuffer: 1 << 30 });
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
function frameRGB(file, t, w, h) {
  const b = execFileSync('ffmpeg', ['-v', 'error', '-ss', t.toFixed(3), '-i', file, '-frames:v', '1', '-vf', `scale=${w}:${h}:flags=area`, '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-'], { maxBuffer: 1 << 28 });
  return new Uint8Array(b.buffer, b.byteOffset, b.length);
}

(async () => {
  // stand-in footage: a soft gradient room and a "person" shape that sways, with sound (like a filmed talking head)
  const enc = ['-c:v', 'libx264', '-preset', 'veryfast', '-crf', '24', '-pix_fmt', 'yuv420p', '-g', '30', '-c:a', 'aac', '-shortest', '-movflags', '+faststart'];
  const person = (c1, c2, suit) => `gradients=s=540x960:c0=${c1}:c1=${c2}:speed=0.01:rate=30:duration=5,drawbox=x='200+18*sin(t*1.7)':y=300:w=140:h=170:color=0xc99272@1:t=fill,drawbox=x='140+18*sin(t*1.7)':y=470:w=260:h=490:color=${suit}@1:t=fill`;
  ff('-f', 'lavfi', '-i', person('0xcdbba7', '0x7e6c5e', '0x1f3a6d'), '-f', 'lavfi', '-i', 'sine=frequency=220:duration=5:sample_rate=48000', ...enc, path.join(OUT, 'p1.mp4'));
  ff('-f', 'lavfi', '-i', person('0x2f5bb0', '0x050d22', '0x6b2236'), '-f', 'lavfi', '-i', 'sine=frequency=330:duration=5:sample_rate=48000', ...enc, path.join(OUT, 'p2.mp4'));
  const dir = H.makeStudio();
  fs.mkdirSync(path.join(dir, 'library', 'pct-test'), { recursive: true });
  for (const f of ['p1.mp4', 'p2.mp4']) fs.copyFileSync(path.join(OUT, f), path.join(dir, 'library', 'pct-test', f));
  const e = await H.startEngine(dir);
  const browser = await H.launchChrome();
  const errors = [], outside = [];
  const T = (await import(path.join(ROOT, 'app/pctpl/templates.js').replace(/\\/g, '/'))).TEMPLATES;
  ok(T.length === 13 && new Set(T.map((t) => t.id)).size === 13, `13 templates: ${T.map((t) => t.id).join(', ')}`);

  const D0 = await import(path.join(ROOT, 'app/pctpl/draw.js'));
  const tk = D0.tokens('On many routes, *yes*, your *course start date*');
  ok(tk.filter((x) => x.a).map((x) => x.w).join(' ') === 'yes, course start date' && !tk.some((x) => /\*/.test(x.w)), `accent words: "*yes*," highlights "yes," with no stray * (it once showed "yes*,")`);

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
    await page.waitForSelector('[data-pct-apply]', { timeout: 30000 });
    return { page, context };
  }
  const ev = (page, fn, arg) => page.evaluate(fn, arg);
  const items = (page) => ev(page, () => { const p = window.kbbEditor.project; return p.tracks.flatMap((t) => t.items.filter((i) => i.type === 'pc.el').map((i) => ({ id: i.id, k: i.style.k, t0: i.t0, end: i.t0 + (i.out - i.in) / (i.speed || 1), track: t.name, pct: i.pct }))); });
  const clipEnd = (page) => ev(page, () => Math.max(...window.kbbEditor.project.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items.filter((i) => i.type === 'clip').map((i) => i.t0 + (i.out - i.in) / (i.speed || 1)))));

  // ─────────────── 1280 × 800: the whole run ───────────────
  const { page, context } = await open(1280, 800);
  const rows = await ev(page, () => [...document.querySelectorAll('[data-pct] .pct-row, .pct-row')].map((r) => r.dataset.pct));
  ok(rows.length === 13, `Left panel → Templates → Planet Careers video templates: ${rows.length} rows`);
  await page.screenshot({ path: path.join(SHOTS, 'pct-gallery-1280.png') });
  // hover plays (the shared pop-over draws frames of the template over the stand-in clip)
  await page.hover('.pct-row[data-pct="pc-side-strips"]'); await page.waitForTimeout(2600);
  const hv = await ev(page, () => ({ active: window.__kbbHover?.active, frames: window.__kbbHover?.frames, pop: !document.querySelector('.hp-pop')?.hidden }));
  ok(hv.active === 'pct:pc-side-strips' && hv.frames > 10 && hv.pop, `hover plays the template (${JSON.stringify(hv)})`);
  await page.screenshot({ path: path.join(SHOTS, 'pct-hover-1280.png') });
  // a hover frame of each template, from its own spec (the same renderer), into the sheet folder
  await page.mouse.move(700, 400); await page.waitForTimeout(200);

  const L0 = await clipEnd(page);
  const sheets = [];
  for (const t of (process.env.PCT_QUICK ? T.slice(0, 1) : T)) {
    const r = await ev(page, async (id) => { const P = await import('/app/pctpl/index.js'); const out = await P.applyTemplate(window.kbbEditor.context(), id); return { ...out, label: window.kbbEditor.history.undoLabel }; }, t.id);
    await page.waitForTimeout(300);
    const its = await items(page);
    const end = its.find((i) => i.k === 'end'), caps = its.filter((i) => i.k === 'cap').length;
    const expect = t.els.length;
    const others = its.filter((i) => i.pct !== t.id).length;
    ok(r.label === 'Template · ' + t.name && its.length === expect && others === 0 && end && Math.abs(end.t0 - L0) < 0.01 && its.every((i) => i.end > i.t0 && i.t0 >= 0),
      `${t.n}. ${t.name}: one undo step "${r.label}", ${its.length}/${expect} pieces (${caps} sample caption lines) on ${new Set(its.map((i) => i.track)).size} lanes, end card from ${end?.t0.toFixed(2)} s (footage ends ${L0.toFixed(2)} s)${r.note ? ' · ' + r.note : ''}`);
    // export: a frame sheet of this template
    const ex = await ev(page, async (id) => {
      const E = await import('/app/core/export.js'), ed = window.kbbEditor, p = ed.project;
      const res = await E.exportMp4(p, ed.media, { width: 360, height: 640, quality: 'standard' });
      const file = `workspaces/${p.workspace}/exports/pct-${id}.mp4`; await ed.engine.writeFile(file, res.blob);
      return { file, note: res.note };
    }, t.id);
    const f = path.join(dir, ex.file), dur = +execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', f]).toString();
    ok(Math.abs(dur - (L0 + 3)) < 0.25, `${t.id}: exported MP4 ${dur.toFixed(2)} s (footage ${L0.toFixed(2)} s + 3 s end card)`);
    const times = [0.6, 1.6, 2.8, 3.9, L0 - 0.35, L0 + 1.6];
    const pngs = times.map((tt, i) => { const o = path.join(OUT, `f-${t.id}-${i}.png`); ff('-ss', tt.toFixed(2), '-i', f, '-frames:v', '1', '-vf', 'scale=180:320', o); return o; });
    const sheet = path.join(SHOTS, `pct-frames-${t.n.toString().padStart(2, '0')}-${t.id}.png`);
    ff(...pngs.flatMap((p) => ['-i', p]), '-filter_complex', `${pngs.map((_, i) => `[${i}]`).join('')}hstack=inputs=${pngs.length},pad=iw+0:ih+28:0:28:color=0x0d1c3d,drawtext=text='${t.n}. ${t.name.replace(/[':&]/g, ' ')}  (frames at ${times.map((x) => x.toFixed(1)).join(' / ')} s)':x=8:y=7:fontsize=16:fontcolor=white`, sheet);
    sheets.push(sheet);
    if (t.id === 'pc-newsroom') {
      // the preview draws what the export writes: the editor's canvas at 2.0 s against the exported frame at 2.0 s
      const pv = await ev(page, async () => {
        const ed = window.kbbEditor; ed.select([]); ed.seek(2.0); await new Promise((r) => setTimeout(r, 900)); ed.preview.draw(); await new Promise((r) => setTimeout(r, 400));
        const c = document.querySelector('.pv-canvas'), o = document.createElement('canvas'); o.width = 90; o.height = 160; o.getContext('2d').drawImage(c, 0, 0, 90, 160);
        return Array.from(o.getContext('2d').getImageData(0, 0, 90, 160).data);
      });
      const x = frameRGB(f, 2.0, 90, 160); let d = 0, n = 0;
      for (let i = 0, j = 0; i < pv.length; i += 4, j += 3) { d += Math.abs(pv[i] - x[j]) + Math.abs(pv[i + 1] - x[j + 1]) + Math.abs(pv[i + 2] - x[j + 2]); n += 3; }
      ok(d / n < 14, `preview = export: the editor's frame at 2.0 s and the MP4's differ by ${(d / n).toFixed(1)}/255 on average (encoding and scaling only)`);
    }
  }
  // all 13 sheets in one picture
  const all = path.join(SHOTS, 'pct-frames-all.png');
  if (sheets.length > 1) ff(...sheets.flatMap((s) => ['-i', s]), '-filter_complex', `${sheets.map((_, i) => `[${i}]`).join('')}vstack=inputs=${sheets.length}`, all);
  ok(fs.existsSync(all), `frame sheet of every template: ${path.relative(ROOT, all)}`);

  // WebM: the overlays alone with alpha (the transparent export) for the side strips
  await ev(page, async () => { const P = await import('/app/pctpl/index.js'); await P.applyTemplate(window.kbbEditor.context(), 'pc-side-strips'); });
  const wb = await ev(page, async () => {
    try { const X = await import('/app/core/export-alpha.js'), ed = window.kbbEditor, p = ed.project; const only = new Set(p.tracks.flatMap((t) => t.items).filter((i) => i.pct).map((i) => i.id));
      const r = await X.exportAlpha(p, ed.media, { format: 'webm', only, width: 270, height: 480 }); const file = `workspaces/${p.workspace}/exports/pct-strips.webm`; await ed.engine.writeFile(file, r.blob); return { file, note: r.note }; }
    catch (x) { return { err: String(x.message || x) }; }
  });
  if (wb.err) ok(false, 'WebM export: ' + wb.err);
  else { const wf = path.join(dir, wb.file), pr = execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'stream=codec_name,width,height', '-of', 'csv=p=0', wf]).toString().trim(); ok(/vp9/.test(pr), `WebM (alpha) export of the side strips' overlays: ${pr.replace(/\n/g, ' | ')} · ${wb.note}`); }

  // ── editing in the inspector ──
  const sel = async (k, n = 0) => { const id = (await items(page)).filter((i) => i.k === k)[n].id; await ev(page, (x) => { window.kbbEditor.select([x]); window.kbbEditor.showSide?.('inspector'); }, id); await page.waitForSelector(`[data-pc-insp="${id}"]`); return id; };
  const styleOf = (id) => ev(page, (x) => { for (const t of window.kbbEditor.project.tracks) for (const i of t.items) if (i.id === x) return i.style; return null; }, id);
  // side strips: a phrase, its flag, the speed
  let id = await sel('strip', 0);
  await page.fill('[data-pc-phrase="0"]', 'Jobs in Poland');
  await page.selectOption('[data-pc-phrase-flag="0"]', 'pl');
  await page.click('[data-pc-add]');
  await page.fill('[data-pcf="speed"]', '2'); await page.dispatchEvent('[data-pcf="speed"]', 'change');
  let st = await styleOf(id);
  ok(st.items[0].text === 'Jobs in Poland' && st.items[0].flag === 'pl' && st.items.length === 4 && st.speed === 2, `side strip: phrase + its flag + a new phrase + speed edited in the inspector (${JSON.stringify(st.items.map((x) => x.text + '/' + x.flag))}, speed ${st.speed})`);
  await ev(page, () => window.kbbEditor.seek(2.2)); await page.waitForTimeout(700);
  await page.screenshot({ path: path.join(SHOTS, 'pct-strips-inspector-1280.png') });
  // headline: English lines, Arabic line, flag
  id = await sel('headline', 0);
  await page.fill('[data-pcf="lines"]', 'JOBS IN\nPOLAND'); await page.fill('[data-pcf="ar"]', 'وظائف في بولندا');
  await page.selectOption('[data-pcf="flag"]', 'pl');
  st = await styleOf(id);
  ok(st.lines.join('|') === 'JOBS IN|POLAND' && st.ar === 'وظائف في بولندا' && st.flag === 'pl', `headline: English lines, Arabic line and flag edited (${st.lines.join(' / ')} · ${st.ar} · ${st.flag})`);
  // the whole template's country
  await ev(page, () => { document.querySelector('[data-pc-tpl]').open = true; });
  await page.selectOption('[data-pc-country]', 'de');
  const flags = (await ev(page, () => window.kbbEditor.project.tracks.flatMap((t) => t.items).filter((i) => i.pct).map((i) => i.style.flag).filter(Boolean)));
  ok(flags.includes('de') && !flags.includes('pl'), `whole template → Country: every country flag now Germany, Europe kept (${flags.join(' ')})`);
  // deadline: a fixed value instead of the countdown, and the date card
  await ev(page, async () => { const P = await import('/app/pctpl/index.js'); await P.applyTemplate(window.kbbEditor.context(), 'pc-deadline'); });
  id = await sel('countdown', 0);
  const cd0 = await styleOf(id);
  await page.selectOption('[data-pcf="mode"]', 'static'); await page.waitForTimeout(200);
  id = await sel('countdown', 0);
  await page.fill('[data-pcf="text"]', 'Last 3 days'); await page.dispatchEvent('[data-pcf="text"]', 'change');
  const D = await ev(page, async (x) => { const Dr = await import('/app/pctpl/draw.js'); let st2 = null; for (const t of window.kbbEditor.project.tracks) for (const i of t.items) if (i.id === x) st2 = i.style; return { stat: Dr.countdownText(st2, 1), live0: Dr.countdownText({ ...st2, mode: 'date' }, 0), live3: Dr.countdownText({ ...st2, mode: 'date' }, 3) }; }, id);
  ok(cd0.mode === 'date' && D.live0 === '12d 08:45:10' && D.live3 === '12d 08:45:07' && D.stat === 'Last 3 days', `countdown: to a date (${D.live0} → ${D.live3} three seconds in) or a fixed value ("${D.stat}")`);
  await ev(page, () => window.kbbEditor.seek(4.4)); await page.waitForTimeout(600);
  await page.screenshot({ path: path.join(SHOTS, 'pct-deadline-inspector-1280.png') });
  // end card: Planet Careers' own calls to action
  id = await sel('end', 0);
  await page.selectOption('[data-pc-cta]', '1'); await page.waitForTimeout(200);
  st = await styleOf(id);
  ok(st.cta === 'DM us "VISA" to start' && /فيزا/.test(st.ctaAr), `end card: a Planet Careers call to action in English and Arabic (${st.cta} · ${st.ctaAr})`);
  // undo: the whole template is one step
  const before = (await items(page)).length;
  await ev(page, () => { const h = window.kbbEditor.history; while (h.undoLabel && h.undoLabel !== 'Template · Deadline alert') h.undo(); h.undo(); });
  const after = await items(page);
  ok(before > 0 && after.every((i) => i.pct === 'pc-side-strips'), `undo takes the template off in one step (${before} pieces → back to the side strips it replaced)`);

  // ── podcast: two clips stacked; one clip full screen with a note; another template puts the split back ──
  const one = await ev(page, async () => { const P = await import('/app/pctpl/index.js'); return P.applyTemplate(window.kbbEditor.context(), 'pc-podcast'); });
  ok(/second clip/.test(one.note || ''), `Q&A podcast with one clip: stays full screen, says "${one.note}"`);
  await ev(page, async () => { const ed = window.kbbEditor; const m = await ed.media.importPath('library/pct-test/p2.mp4'); const end = Math.max(...ed.project.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items).map((i) => i.t0 + (i.out - i.in))); ed.addMediaToTimeline(m, { t0: end }); });
  await page.waitForFunction(() => window.kbbEditor.project.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items).length === 2);
  await ev(page, async () => { const P = await import('/app/pctpl/index.js'); await P.applyTemplate(window.kbbEditor.context(), 'pc-podcast'); });
  const sp = await ev(page, () => { const p = window.kbbEditor.project, cl = p.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items.map((i) => ({ t0: i.t0, y: i.y, h: i.h, track: t.name }))); return { cl, H: p.canvas.h }; });
  ok(sp.cl.length === 2 && sp.cl.every((c) => Math.abs(c.t0 - sp.cl[0].t0) < 0.01) && sp.cl.some((c) => c.y === 0 && c.h === sp.H / 2) && sp.cl.some((c) => c.y === sp.H / 2), `Q&A podcast with two clips: stacked from the same moment (${JSON.stringify(sp.cl)})`);
  await page.mouse.move(640, 790); await ev(page, () => { window.kbbEditor.select([]); window.kbbEditor.seek(2.4); }); await page.waitForTimeout(1800);
  await page.screenshot({ path: path.join(SHOTS, 'pct-podcast-1280.png') });
  await ev(page, async () => { const P = await import('/app/pctpl/index.js'); await P.applyTemplate(window.kbbEditor.context(), 'pc-minimal'); });
  const back = await ev(page, () => { const p = window.kbbEditor.project; return { tracks: p.tracks.filter((t) => t.kind === 'video').length, cl: p.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items.map((i) => ({ t0: +i.t0.toFixed(2), h: i.h }))) }; });
  ok(back.tracks === 1 && back.cl.every((c) => c.h === 1920) && back.cl[1].t0 > 4, `another template puts the clips back one after another, full screen (${JSON.stringify(back.cl)})`);

  // ── captions already on the reel: the template dresses them, no sample lines ──
  const cs = await ev(page, async () => {
    const ed = window.kbbEditor, C = await import('/app/captions/commands.js'), M = await import('/app/captions/model.js');
    let t = 0.3; const words = 'We help you study and work abroad every step of the way'.split(' ').map((w) => { const o = { t0: +t.toFixed(2), t1: +(t + 0.3).toFixed(2), w, conf: 1 }; t += 0.35; return o; });
    ed.apply(C.setCaptions({ ...ed.project.captions, words, lang: 'en', style: { id: 'word-box' }, lines: M.buildLines(words, 'word-box', ed.project.canvas) }, ed.project.canvas));
    const P = await import('/app/pctpl/index.js'); await P.applyTemplate(ed.context(), 'pc-newsroom');
    const p = ed.project; return { style: p.captions.style?.id || p.captions.style, sample: p.tracks.flatMap((t) => t.items).filter((i) => i.pct && i.style.k === 'cap').length };
  });
  ok(cs.style === 'news' && cs.sample === 0, `a reel with captions: Newsroom gives them its caption look (${cs.style}) instead of sample lines (${cs.sample})`);
  await ev(page, () => window.kbbEditor.seek(4.2)); await page.waitForTimeout(700);
  await page.screenshot({ path: path.join(SHOTS, 'pct-newsroom-captions-1280.png') });
  await context.close();

  // ─────────────── 1920 × 1080: the gallery, a template on the reel, its inspector ───────────────
  const big = await open(1920, 1080);
  await big.page.screenshot({ path: path.join(SHOTS, 'pct-gallery-1920.png') });
  await big.page.hover('.pct-row[data-pct="pc-passport"]'); await big.page.waitForTimeout(3400);
  await big.page.screenshot({ path: path.join(SHOTS, 'pct-hover-1920.png') });
  await big.page.click('[data-pct-apply="pc-side-strips"]');
  await big.page.waitForFunction(() => window.kbbEditor.history.undoLabel === 'Template · Side strips');
  const sid = await ev(big.page, () => { const ed = window.kbbEditor, it = ed.project.tracks.flatMap((t) => t.items).find((i) => i.pct && i.style.k === 'strip'); ed.select([it.id]); ed.seek(1.8); return it.id; });
  await big.page.waitForSelector(`[data-pc-insp="${sid}"]`); await big.page.waitForTimeout(800);
  await big.page.screenshot({ path: path.join(SHOTS, 'pct-strips-inspector-1920.png') });
  await big.page.waitForSelector('[data-pct-apply]');
  await big.page.click('[data-pct-apply="pc-country"]');
  await big.page.waitForFunction(() => window.kbbEditor.history.undoLabel === 'Template · Country spotlight');
  const hid = await ev(big.page, () => { const ed = window.kbbEditor, it = ed.project.tracks.flatMap((t) => t.items).find((i) => i.pct && i.style.k === 'headline'); ed.select([it.id]); ed.seek(1.6); return it.id; });
  await big.page.waitForSelector(`[data-pc-insp="${hid}"]`); await big.page.waitForTimeout(800);
  await big.page.screenshot({ path: path.join(SHOTS, 'pct-country-inspector-1920.png') });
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
