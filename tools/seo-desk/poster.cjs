#!/usr/bin/env node
/*
 * SEO Desk poster maker: the cover every `article` (and `cover`) proposal must carry.
 * The owner, 29 Dec 2026: "don't give anything for approval without images design according
 * to the content. all the products images u have from our website".
 *
 *   node tools/seo-desk/poster.cjs spec.json [--out DIR] [--png]
 *
 * spec.json:
 *   {
 *     "title":    "The best Korean sunscreens for oily skin in UAE heat",   (the article's headline)
 *     "kicker":   "Sun care",                                               (a short topic label)
 *     "subtitle": "Light, matte and made for humidity",                     (optional, one line)
 *     "layout":   "shelf" | "hero" | "split" | "grid" | "ingredient" | "ribbon",
 *     "ingredient": "Centella",                                             (layout "ingredient": the big word)
 *     "palette":  "blush" | "peach" | "mint" | "lilac" | "sky" | "butter" | "sand"  or  ["#FDEFF3", "#F6D3DE"],
 *     "products": ["https://kbeautybliss.com/product/<slug>/", "<slug>", ...]   (1-6; the article's own)
 *   }
 *
 * Writes DIR/poster.webp and DIR/poster.datauri.txt (paste the data URL into the proposal's
 * `cover`), and DIR/poster.png with --png (to look at it). 1600x800, under 2.5 MB.
 *
 * Product photos come from the PUBLIC shop only (GET /api/products/<slug> -> "image"), at most
 * one request a second: the shop rate-limits and bans bursts. Photos on white are trimmed and
 * blended onto the pastel with mix-blend-mode:multiply so the white disappears; a photo that is
 * not on white is shown as a rounded picture instead. No prices, no badges, no claims: the
 * poster says only what the spec says.
 *
 * Node + the preinstalled Playwright (Chromium); no other dependency.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const SHOP = (process.env.SEO_DESK_SITE || 'https://kbeautybliss.com').replace(/\/+$/, '');
const W = 1600;
const H = 800;
const LAYOUTS = ['shelf', 'hero', 'split', 'grid', 'ingredient', 'ribbon'];
const PALETTES = {
  blush: { bg: '#FBEFF2', band: '#F5D5DE', ink: '#3A2830', accent: '#B94E72' },
  peach: { bg: '#FDF2EA', band: '#F8D8C3', ink: '#3B2A21', accent: '#C9683F' },
  mint: { bg: '#EEF7F2', band: '#CDEADB', ink: '#1F352B', accent: '#357F5F' },
  lilac: { bg: '#F4F0FA', band: '#DDD3F2', ink: '#2D2742', accent: '#6E55B5' },
  sky: { bg: '#EEF5FB', band: '#CFE2F4', ink: '#1F2E3C', accent: '#356FA8' },
  butter: { bg: '#FCF8E8', band: '#F3E4B1', ink: '#38311B', accent: '#94731A' },
  sand: { bg: '#F8F3ED', band: '#E8DBCB', ink: '#33302B', accent: '#8C6A4C' },
};

function fail(msg) {
  process.stderr.write('poster: ' + msg + '\n');
  process.exit(2);
}

function hex(c) {
  return typeof c === 'string' && /^#[0-9a-f]{6}$/i.test(c) ? c.toUpperCase() : null;
}

function darken(c, f) {
  const n = parseInt(c.slice(1), 16);
  const ch = (s) => Math.max(0, Math.min(255, Math.round(((n >> s) & 255) * f)));
  return '#' + [16, 8, 0].map((s) => ch(s).toString(16).padStart(2, '0')).join('');
}

function palette(p) {
  if (typeof p === 'string' && PALETTES[p]) return PALETTES[p];
  if (Array.isArray(p) && hex(p[0]) && hex(p[1])) {
    return { bg: hex(p[0]), band: hex(p[1]), ink: '#2F2A2C', accent: darken(hex(p[1]), 0.55) };
  }
  if (p === undefined) return PALETTES.blush;
  fail('palette must be one of ' + Object.keys(PALETTES).join(', ') + ', or two hex colours ["#rrggbb", "#rrggbb"]');
}

function slugOf(s) {
  s = String(s || '').trim();
  if (/^https?:\/\//i.test(s)) {
    const u = new URL(s);
    s = u.pathname;
  }
  const seg = s.split('/').filter(Boolean).pop() || '';
  return /^[a-z0-9][a-z0-9-]{0,190}$/i.test(seg) ? seg : '';
}

function esc(s) {
  return String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function font(re) {
  const dir = path.resolve(__dirname, '../../public/build/assets');
  const f = (fs.existsSync(dir) ? fs.readdirSync(dir) : []).find((n) => re.test(n));
  return f ? 'data:font/woff2;base64,' + fs.readFileSync(path.join(dir, f)).toString('base64') : null;
}

/* One request a second, never a burst. */
let last = 0;
async function polite(req, url) {
  const wait = last + 1100 - Date.now();
  if (wait > 0) await new Promise((r) => setTimeout(r, wait));
  last = Date.now();
  const res = await req.get(url, { timeout: 30000, headers: { Accept: url.includes('/api/') ? 'application/json' : 'image/*' } });
  if (res.status() === 429) fail('the shop says slow down (429) at ' + url + '; wait a few minutes and run again');
  if (!res.ok()) throw new Error(res.status() + ' at ' + url);
  return res;
}

async function photo(req, slug) {
  const p = await (await polite(req, SHOP + '/api/products/' + encodeURIComponent(slug))).json();
  let img = String((p && p.image) || '');
  if (!img) throw new Error('no photo for ' + slug);
  if (img.startsWith('/')) img = SHOP + img;
  if (!/^https:\/\//i.test(img)) throw new Error('odd photo address for ' + slug);
  const r = await polite(req, img);
  const type = (r.headers()['content-type'] || 'image/jpeg').split(';')[0];
  if (!/^image\/(jpeg|png|webp|avif|gif)$/.test(type)) throw new Error('not a picture for ' + slug);
  return { slug, name: String(p.name || slug), src: 'data:' + type + ';base64,' + (await r.body()).toString('base64') };
}

function css(pal, fonts) {
  return `
@font-face{font-family:PF;src:url(${fonts.pf}) format('woff2');font-weight:400 900;font-style:normal}
@font-face{font-family:DM;src:url(${fonts.dm}) format('woff2');font-weight:100 1000}
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:${W}px;height:${H}px;overflow:hidden}
body{background:${pal.bg};color:${pal.ink};font-family:DM,Arial,sans-serif;position:relative}
.pv{position:absolute;inset:0;overflow:hidden}
.wm{position:absolute;font-family:PF,Georgia,serif;font-style:italic;font-weight:500;font-size:34px;letter-spacing:.2px;color:${pal.ink};white-space:nowrap}
.wm i{display:inline-block;width:8px;height:8px;border-radius:50%;background:${pal.accent};margin:0 0 6px 8px;vertical-align:middle}
.tx{position:absolute;display:flex;flex-direction:column;gap:18px}
.tx>*{flex:0 0 auto}
.ki{font-weight:700;font-size:19px;letter-spacing:3.5px;text-transform:uppercase;color:${pal.accent};display:flex;align-items:center;gap:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ki:before{content:"";width:38px;height:3px;border-radius:2px;background:${pal.accent};flex:0 0 auto}
.hl{font-weight:700;letter-spacing:-1.2px;line-height:1.08;color:${pal.ink};overflow-wrap:break-word;hyphens:manual}
.sub{font-size:24px;line-height:1.35;color:${pal.ink};opacity:.78;max-width:100%}
.band{position:absolute;background:${pal.band}}
.row{position:absolute;display:flex;align-items:flex-end;justify-content:center}
.pr{position:relative;display:flex;align-items:flex-end;justify-content:center;flex:0 0 auto}
.pr .sh{position:absolute;left:12%;right:12%;bottom:-14px;height:26px;border-radius:50%;background:radial-gradient(closest-side,rgba(40,20,30,.24),rgba(40,20,30,0))}
.pr img{position:relative;display:block;max-width:100%;max-height:100%;width:auto;height:auto;mix-blend-mode:multiply}
.pr.photo img{mix-blend-mode:normal;border-radius:28px;width:100%;height:100%;object-fit:cover;box-shadow:0 24px 50px -24px rgba(40,20,30,.45)}
.pr.photo .sh{display:none}
.dot{position:absolute;border-radius:50%}
`;
}

/* Each layout: background shapes, a text box, and product slots ({x,y,w,h} bottom-aligned). */
function layout(spec, pal, n) {
  const L = spec.layout;
  const slots = [];
  let shapes = '';
  let text = { x: 90, y: 150, w: 640, h: 440, max: 76 };
  let wm = 'left:90px;top:56px';

  const rowSlots = (x0, x1, base, hMax, count, gap) => {
    const w = Math.min(330, (x1 - x0 - gap * (count - 1)) / count);
    const total = w * count + gap * (count - 1);
    let x = x0 + (x1 - x0 - total) / 2;
    for (let i = 0; i < count; i++, x += w + gap) slots.push({ x, y: base - hMax, w, h: hMax });
  };

  if (L === 'shelf') {
    // A long pastel shelf with a lip; products stand on it in a row, the headline above.
    const base = H - 120;
    shapes = `<div class="band" style="left:0;right:0;top:${base}px;bottom:0"></div>
      <div class="band" style="left:70px;right:70px;top:${base - 22}px;height:30px;border-radius:16px;background:${darken(pal.band, 0.93)}"></div>
      <div class="dot" style="width:520px;height:520px;right:-170px;top:-300px;background:${pal.band};opacity:.55"></div>`;
    if (n <= 2) {
      text = { x: 90, y: 110, w: 700, h: base - 170, max: 74 };
      rowSlots(860, 1520, base - 12, 470, n, 40);
    } else {
      text = { x: 90, y: 70, w: 1080, h: 210, max: 64 };
      const span = Math.min(1440, n * 300);
      rowSlots((W - span) / 2, (W + span) / 2, base - 12, 360, n, 28);
    }
    wm = 'right:90px;top:52px';
  } else if (L === 'hero') {
    // One product, big, on a soft disc; the headline beside it.
    shapes = `<div class="dot" style="width:640px;height:640px;left:${W - 760}px;top:80px;background:${pal.band}"></div>
      <div class="dot" style="width:150px;height:150px;left:${W - 230}px;top:60px;background:${pal.band};opacity:.6"></div>
      <div class="band" style="left:${W - 700}px;width:520px;top:640px;height:18px;border-radius:9px;background:${darken(pal.band, 0.9)};opacity:.55"></div>`;
    text = { x: 90, y: 160, w: 680, h: 460, max: 80 };
    slots.push({ x: W - 690, y: 130, w: 500, h: 510 });
    if (n > 1) slots.push({ x: W - 300, y: 450, w: 170, h: 190 });
  } else if (L === 'split') {
    // Text on the left half; a tall rounded panel on the right with the products grouped.
    shapes = `<div class="band" style="left:${W / 2 + 20}px;right:40px;top:40px;bottom:40px;border-radius:44px"></div>
      <div class="dot" style="width:220px;height:220px;left:${W / 2 - 120}px;bottom:-110px;background:${pal.band};opacity:.6"></div>`;
    text = { x: 90, y: 150, w: 640, h: 470, max: 74 };
    const k = Math.min(n, 3);
    rowSlots(W / 2 + 60, W - 80, H - 110, k === 1 ? 560 : k === 2 ? 480 : 420, k, 18);
  } else if (L === 'grid') {
    // Four soft tiles, one product each; the headline on the left.
    text = { x: 90, y: 170, w: 640, h: 440, max: 74 };
    const k = Math.min(n, 4);
    const tw = 330;
    const th = 300;
    const gx = 850;
    const gy = 75;
    const gap = 26;
    for (let i = 0; i < 4; i++) {
      const cx = gx + (i % 2) * (tw + gap);
      const cy = gy + Math.floor(i / 2) * (th + gap);
      shapes += `<div class="band" style="left:${cx}px;top:${cy}px;width:${tw}px;height:${th}px;border-radius:34px;${i >= k ? 'opacity:.45' : ''}"></div>`;
      if (i < k) slots.push({ x: cx + 30, y: cy + 26, w: tw - 60, h: th - 62 });
    }
  } else if (L === 'ingredient') {
    // The ingredient, huge and quiet behind the products; headline bottom-left.
    const word = String(spec.ingredient || spec.kicker || '').trim().slice(0, 18);
    const size = Math.max(120, Math.min(300, Math.floor(1500 / Math.max(4, word.length) * 1.7)));
    shapes = `<div style="position:absolute;left:60px;right:60px;top:70px;text-align:center;font-family:PF,Georgia,serif;font-style:italic;font-weight:600;font-size:${size}px;line-height:1;color:${pal.band};white-space:nowrap;overflow:hidden">${esc(word)}</div>
      <div class="band" style="left:0;right:0;top:${H - 250}px;bottom:0;background:${darken(pal.bg, 0.985)}"></div>`;
    text = { x: 90, y: H - 300, w: 720, h: 250, max: 58, bottom: true };
    rowSlots(860, 1520, H - 90, 420, Math.min(n, 3), 22);
    wm = 'right:90px;top:40px';
  } else if (L === 'ribbon') {
    // A diagonal pastel ribbon carries the products across the poster; text top-left.
    shapes = `<div class="band" style="left:-200px;right:-200px;top:430px;height:300px;transform:rotate(-7deg);transform-origin:center"></div>`;
    text = { x: 90, y: 110, w: 660, h: 300, max: 70 };
    const k = Math.min(n, 4);
    const w = k > 3 ? 200 : 236;
    for (let i = 0; i < k; i++) {
      const x = 1520 - (k - i) * (w + 16);
      const base = 690 - (x + w / 2 - W / 2) * Math.tan((7 * Math.PI) / 180);
      slots.push({ x, y: base - 330, w, h: 330 });
    }
    wm = 'right:90px;top:52px';
  } else {
    fail('layout must be one of ' + LAYOUTS.join(', '));
  }

  return { shapes, text, slots, wm };
}

function page(spec, pal, fonts, prods) {
  const lay = layout(spec, pal, prods.length);
  const t = lay.text;
  const items = lay.slots.map((s, i) => {
    const p = prods[i % prods.length];
    return `<div class="pr" data-p="${i}" style="left:${s.x}px;top:${s.y}px;width:${s.w}px;height:${s.h}px;position:absolute"><span class="sh"></span><img alt="" data-src="${i % prods.length}"></div>`;
  }).join('');
  return `<!doctype html><html><head><meta charset="utf-8"><style>${css(pal, fonts)}</style></head><body><div class="pv">
    ${lay.shapes}
    <div class="wm" style="${lay.wm}">K-Beauty Bliss<i></i></div>
    <div class="tx" data-tx style="left:${t.x}px;top:${t.y}px;width:${t.w}px;height:${t.h}px;justify-content:${t.bottom ? 'flex-end' : 'center'}">
      ${spec.kicker ? `<div class="ki">${esc(spec.kicker)}</div>` : ''}
      <div class="hl" data-hl data-max="${t.max}">${esc(spec.title)}</div>
      ${spec.subtitle ? `<div class="sub" data-sub>${esc(spec.subtitle)}</div>` : ''}
    </div>
    ${items}
  </div></body></html>`;
}

/* In the page: trim white margins off each photo (so every product stands on the same line),
 * decide cut-out vs picture, then fit the headline: at most 3 lines, inside its box. */
async function compose(pg, prods) {
  return pg.evaluate(async (srcs) => {
    const load = (src) => new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => no(new Error('bad image')); i.src = src; });
    const out = [];
    for (const src of srcs) {
      const im = await load(src);
      const sc = Math.min(1, 900 / Math.max(im.naturalWidth, im.naturalHeight));
      const w = Math.max(1, Math.round(im.naturalWidth * sc));
      const h = Math.max(1, Math.round(im.naturalHeight * sc));
      const c = document.createElement('canvas');
      c.width = w; c.height = h;
      const x = c.getContext('2d', { willReadFrequently: true });
      x.fillStyle = '#fff'; x.fillRect(0, 0, w, h);
      x.drawImage(im, 0, 0, w, h);
      const d = x.getImageData(0, 0, w, h).data;
      const at = (px, py) => { const o = (py * w + px) * 4; return Math.min(d[o], d[o + 1], d[o + 2]); };
      let corner = 255;
      for (const [cx, cy] of [[2, 2], [w - 3, 2], [2, h - 3], [w - 3, h - 3]]) corner = Math.min(corner, at(Math.max(0, cx), Math.max(0, cy)));
      if (corner < 232) { out.push({ src, photo: true }); continue; }
      let x0 = w, y0 = h, x1 = -1, y1 = -1;
      for (let py = 0; py < h; py++) for (let px = 0; px < w; px++) if (at(px, py) < 238) { if (px < x0) x0 = px; if (px > x1) x1 = px; if (py < y0) y0 = py; if (py > y1) y1 = py; }
      if (x1 < 0) { out.push({ src, photo: true }); continue; }
      const pad = 2;
      x0 = Math.max(0, x0 - pad); y0 = Math.max(0, y0 - pad); x1 = Math.min(w - 1, x1 + pad); y1 = Math.min(h - 1, y1 + pad);
      const t = document.createElement('canvas');
      t.width = x1 - x0 + 1; t.height = y1 - y0 + 1;
      t.getContext('2d').drawImage(c, x0, y0, t.width, t.height, 0, 0, t.width, t.height);
      out.push({ src: t.toDataURL('image/png'), photo: false });
    }
    const imgs = [...document.querySelectorAll('img[data-src]')];
    await Promise.all(imgs.map((img) => {
      const o = out[+img.dataset.src];
      if (o.photo) img.parentElement.classList.add('photo');
      img.src = o.src;
      return img.decode().catch(() => {});
    }));
    await document.fonts.ready;

    // Fit the headline: shrink until it is at most 3 lines and the text box does not overflow.
    const hl = document.querySelector('[data-hl]');
    const box = document.querySelector('[data-tx]');
    const sub = document.querySelector('[data-sub]');
    let size = +hl.dataset.max;
    const lines = () => Math.round(hl.getBoundingClientRect().height / (size * 1.08));
    // Overflow either way: the content's real height against the box (a centred or bottom-aligned
    // flex box overflows upwards, which scrollHeight never reports), and any glyph past the box.
    const glyphs = (el) => { const g = document.createRange(); g.selectNodeContents(el); return [...g.getClientRects()]; };
    const over = () => {
      const kids = [...box.children].map((e) => e.getBoundingClientRect());
      const b = box.getBoundingClientRect();
      const tall = kids[kids.length - 1].bottom - kids[0].top;
      return tall > b.height + 1 || glyphs(hl).some((q) => q.right > b.right + 1 || q.left < b.left - 1);
    };
    for (; size > 30; size -= 2) {
      hl.style.fontSize = size + 'px';
      if (sub) sub.style.fontSize = Math.max(18, Math.min(26, Math.round(size * 0.36))) + 'px';
      if (lines() <= 3 && !over()) break;
    }
    if (sub && over()) sub.remove();

    // Report what a reviewer needs: overlaps between text and products, overflow.
    const r = (e) => e.getBoundingClientRect();
    const texts = [...glyphs(hl), ...[...box.children].filter((e) => e !== hl).map(r), r(document.querySelector('.wm'))];
    const hits = [...document.querySelectorAll('.pr img')].filter((im) => {
      const b = r(im);
      return texts.some((tb) => !(b.right <= tb.left || b.left >= tb.right || b.bottom <= tb.top || b.top >= tb.bottom));
    }).length;
    const bottoms = [...document.querySelectorAll('.pr img')].map((im) => Math.round(r(im).bottom));
    return { size, lines: lines(), overflow: over(), textOverProducts: hits, bottoms };
  }, prods.map((p) => p.src));
}

async function main() {
  const args = process.argv.slice(2);
  const file = args.find((a) => !a.startsWith('--') && args[args.indexOf(a) - 1] !== '--out');
  const outDir = args.includes('--out') ? args[args.indexOf('--out') + 1] : process.cwd();
  if (!file) fail('usage: node tools/seo-desk/poster.cjs spec.json [--out DIR] [--png]');

  const spec = JSON.parse(fs.readFileSync(file, 'utf8'));
  spec.title = String(spec.title || '').trim();
  spec.kicker = String(spec.kicker || '').trim().slice(0, 40);
  spec.subtitle = String(spec.subtitle || '').trim().slice(0, 90);
  spec.layout = String(spec.layout || 'shelf');
  if (!spec.title) fail('title is required');
  if (spec.title.length > 120) fail('title is longer than 120 characters; use the article headline');
  if (!LAYOUTS.includes(spec.layout)) fail('layout must be one of ' + LAYOUTS.join(', '));
  const pal = palette(spec.palette);
  const slugs = [...new Set((Array.isArray(spec.products) ? spec.products : []).map(slugOf).filter(Boolean))].slice(0, 6);
  if (!slugs.length) fail('products: name 1 to 6 of the article\'s own products (page addresses or slugs)');

  const fonts = { pf: font(/^playfair-display-latin-.*\.woff2$/), dm: font(/^dm-sans-latin-[^e].*\.woff2$/) || font(/^dm-sans-latin-.*\.woff2$/) };
  if (!fonts.pf || !fonts.dm) fail('fonts not found in public/build/assets (Playfair Display, DM Sans)');

  const browser = await chromium.launch();
  try {
    const ctx = await browser.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 1 });
    const prods = [];
    for (const s of slugs) {
      try { prods.push(await photo(ctx.request, s)); } catch (e) { process.stderr.write('poster: skipped ' + s + ' (' + e.message + ')\n'); }
    }
    if (!prods.length) fail('none of the products had a photo on the shop');

    const pg = await ctx.newPage();
    // Nothing on the poster page may reach the network: every byte is already inlined.
    await pg.route('**/*', (route) => (route.request().url().startsWith('data:') ? route.continue() : route.abort()));
    await pg.setContent(page(spec, pal, fonts, prods), { waitUntil: 'load' });
    const report = await compose(pg, prods);
    const png = await pg.screenshot({ type: 'png', clip: { x: 0, y: 0, width: W, height: H } });

    // WebP from the same pixels, encoded by Chromium.
    const webp = await pg.evaluate(async (b64) => {
      const i = new Image();
      i.src = 'data:image/png;base64,' + b64;
      await i.decode();
      const c = document.createElement('canvas');
      c.width = i.naturalWidth; c.height = i.naturalHeight;
      c.getContext('2d').drawImage(i, 0, 0);
      return c.toDataURL('image/webp', 0.86);
    }, png.toString('base64'));
    if (!webp.startsWith('data:image/webp;base64,')) fail('this Chromium cannot encode WebP');

    const bytes = Buffer.from(webp.slice(webp.indexOf(',') + 1), 'base64');
    if (bytes.length > 2_500_000) fail('poster came out over 2.5 MB');
    fs.mkdirSync(outDir, { recursive: true });
    fs.writeFileSync(path.join(outDir, 'poster.webp'), bytes);
    fs.writeFileSync(path.join(outDir, 'poster.datauri.txt'), webp);
    if (args.includes('--png')) fs.writeFileSync(path.join(outDir, 'poster.png'), png);

    const warn = [];
    if (report.lines > 3) warn.push('headline still over 3 lines: shorten it');
    if (report.overflow) warn.push('text overflows its box: shorten the headline or subtitle');
    if (report.textOverProducts) warn.push('text overlaps a product');
    process.stdout.write(JSON.stringify({ ok: warn.length === 0, layout: spec.layout, products: prods.map((p) => p.slug), headline_px: report.size, lines: report.lines, bytes: bytes.length, warnings: warn, out: path.resolve(outDir, 'poster.webp') }) + '\n');
    if (warn.length) process.exitCode = 1;
  } finally {
    await browser.close();
  }
}

main().catch((e) => fail(e && e.message ? e.message : String(e)));
