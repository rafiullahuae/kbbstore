// KBB Studio · PLANET CAREERS VIDEO TEMPLATES — the drawing side (one item type, 'pc.el').
//
// Every piece of the 13 templates (news bug, headline, name tag, ticker, passport, stamps, boarding pass, step chips,
// myth/fact cards, checklist, Q&A badge, map card, deadline date and countdown, polaroid, quote card, side strips, the
// sample caption lines, colour sweeps and the end card) is an ordinary timeline item:
//
//   item.type 'pc.el'   style = { k: <kind>, anim, dw (design width, frame units), rot0?, colors:{primary, accent}, ...fields }
//
// Designed in "frame units": the approved preview's 9:16 phone is 100 units wide (1 unit = 1cqw there), so a kind
// draws with u = box width / dw px per unit, and resizing the box in the inspector scales it. Each kind is a pure
// function of its local time and its duration (trim it and it re-times itself), so the preview and the MP4 / WebM
// export draw the same frame through core/render.js. Fonts (Afacad, Cairo), the 33 bundled flags and the Planet
// Careers logos load once (registerPrepare 'pctpl' — the export waits for it). Nothing here touches the network.
import { registerLayer, registerPrepare, roundRect } from '../core/render.js';
import { itemDur } from '../core/project.js';

export const NAVY = '#002768', RED = '#BE0B32', GREEN = '#16a34a', GOLD = '#ffd23f', INK = '#0b1f44', SLATE = '#556171', SOFT = '#EFF4FA';
export const FLAG_CODES = ['gb', 'ca', 'au', 'nz', 'us', 'ie', 'de', 'fr', 'nl', 'it', 'es', 'pt', 'pl', 'mt', 'hu', 'cz', 'lt', 'lv', 'se', 'fi', 'dk', 'at', 'be', 'cy', 'gr', 'ch', 'ae', 'jp', 'kr', 'sg', 'my', 'tr', 'ee'];
const clamp = (x, a = 0, b = 1) => Math.max(a, Math.min(b, x));
const easeOut = (x) => 1 - Math.pow(1 - clamp(x), 3);
const easeIO = (x) => { x = clamp(x); return x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; };
// the preview's cubic-bezier(.2,.85,.25,1.05): fast out with the faintest overshoot
const easeCard = (x) => { x = clamp(x); return 1 - Math.pow(1 - x, 3) + 0.05 * Math.sin(Math.PI * x); };
// the stamp's cubic-bezier(.3,1.6,.5,1): a slam that bounces past and settles
const easeBack = (x) => { x = clamp(x); const k = 2.2; return 1 + (k + 1) * Math.pow(x - 1, 3) + k * Math.pow(x - 1, 2); };
const isAr = (s) => /[؀-ۿ]/.test(String(s || ''));

// ── assets: fonts, flags, logos (local files only) ──
const BASE = new URL('../../', import.meta.url);
const LATIN = 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD';
const LATIN_EXT = 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF';
const ARABIC = 'U+0600-06FF,U+0750-077F,U+0870-088E,U+0890-0891,U+0897-08E1,U+08E3-08FF,U+200C-200E,U+2010-2011,U+204F,U+2E41,U+FB50-FDFF,U+FE70-FE74,U+FE76-FEFC';
const FONT_FILES = [
  ['Afacad', 'brands/planet-careers/fonts/afacad-latin.woff2', '400 700', LATIN],
  ['Afacad', 'brands/planet-careers/fonts/afacad-latin-ext.woff2', '400 700', LATIN_EXT],
  ['Cairo', 'vendor/caption-fonts/cairo-arabic-wght-normal.woff2', '200 1000', ARABIC],
  ['Cairo', 'vendor/caption-fonts/cairo-latin-wght-normal.woff2', '200 1000', LATIN],
];
let FONTS = null;
function loadFonts() {
  if (FONTS) return FONTS;
  if (typeof FontFace === 'undefined' || typeof document === 'undefined') return (FONTS = Promise.resolve());
  return (FONTS = Promise.all(FONT_FILES.map(async ([fam, file, weight, range]) => {
    try { const f = new FontFace(fam, `url(${new URL(file, BASE).href})`, { weight, unicodeRange: range, display: 'block' }); document.fonts.add(await f.load()); }
    catch (e) { console.warn('[pctpl] font', fam, e?.message || e); }
  })));
}
const IMG = new Map();
/** an SVG / PNG rasterised once into a software canvas (flag SVGs carry no intrinsic size) */
function raster(key, file, w, h) {
  if (IMG.has(key)) return IMG.get(key).ready;
  const rec = { img: null };
  rec.ready = new Promise((res) => {
    if (typeof Image === 'undefined') return res();
    const im = new Image();
    im.onload = () => { try { const c = document.createElement('canvas'); c.width = w; c.height = h || Math.round(w * (im.naturalHeight || 1) / (im.naturalWidth || 1)); c.getContext('2d').drawImage(im, 0, 0, c.width, c.height); rec.img = c; } catch {} res(); };
    im.onerror = () => res();
    im.src = new URL(file, BASE).href;
  });
  IMG.set(key, rec); return rec.ready;
}
let EU = null;
function euFlag() {
  if (EU || typeof document === 'undefined') return EU;
  const c = document.createElement('canvas'); c.width = 320; c.height = 240; const g = c.getContext('2d');
  g.fillStyle = '#003399'; g.fillRect(0, 0, 320, 240); g.fillStyle = '#FFCC00';
  for (let i = 0; i < 12; i++) { const a = (i / 12) * Math.PI * 2; star(g, 160 + Math.cos(a) * 80, 120 + Math.sin(a) * 80, 13, 5.2); g.fill(); }
  return (EU = c);
}
export const flagImage = (code) => (code === 'eu' ? euFlag() : IMG.get('flag:' + code)?.img || null);
const logo = (key) => IMG.get(key)?.img || null;
let ASSETS = null;
/** everything the templates draw from files; resolved once, shared by the editor, the hover previews and the export */
export function loadPcAssets() {
  return (ASSETS ||= Promise.all([
    loadFonts(),
    ...FLAG_CODES.map((c) => raster('flag:' + c, `brands/planet-careers/countries/flags/${c}.svg`, 320, 240)),
    raster('flag:eu', 'brands/planet-careers/countries/flags/eu.svg', 360, 240),   // the corner flags' cloth (flags.js)
    raster('logo-white', 'brands/planet-careers/logo-white.svg', 1200),
    raster('logo-navy', 'brands/planet-careers/logo.svg', 1200),
    raster('mark-white', 'brands/planet-careers/logo-mark-white.svg', 400),
  ]).then(() => true));
}
/** the flag as a picture for the waving cloth (flags.js): the bundled SVG, Europe from eu.svg (drawn if it is missing) */
export const clothImage = (code) => (code === 'eu' ? IMG.get('flag:eu')?.img || euFlag() : IMG.get('flag:' + code)?.img || null);
export const logoImage = (key) => logo(key);
registerPrepare('pctpl', async (project) => {
  if ((project.tracks || []).some((t) => t.items.some((i) => i.type === 'pc.el'))) await loadPcAssets();
});

// ── text helpers ──
const FAM_EN = '"Afacad", "Cairo", Arial, sans-serif', FAM_AR = '"Cairo", "Afacad", Arial, sans-serif';
function font(c, size, weight = 700, ar = false) { c.font = `${weight} ${Math.max(1, size)}px ${ar ? FAM_AR : FAM_EN}`; }
/** "*word*" marks the accent words, as the preview's <b> did */
export function tokens(str) {
  const out = []; let acc = false;
  for (const raw of String(str || '').split(/\s+/).filter(Boolean)) {
    // "*yes*," — the closing mark may sit before punctuation
    let w = raw; const open = w.startsWith('*');
    if (open) { acc = true; w = w.slice(1); }
    const close = /\*[.,!?;:"'’)\u060C\u061F]*$/.test(w);
    const a = acc; if (close) { w = w.replace(/\*([.,!?;:"'’)\u060C\u061F]*)$/, '$1'); acc = false; }
    if (w) out.push({ w, a });
  }
  return out;
}
const plain = (str) => String(str || '').replace(/\*/g, '');
function wrapTokens(c, toks, maxW, firstIndent = 0) {
  const lines = []; let cur = [], wsum = 0; const sp = c.measureText(' ').width;
  for (const t of toks) {
    const tw = c.measureText(t.w).width, lim = maxW - (lines.length ? 0 : firstIndent);
    if (cur.length && wsum + sp + tw > lim) { lines.push(cur); cur = []; wsum = 0; }
    wsum += (cur.length ? sp : 0) + tw; cur.push({ ...t, tw });
  }
  if (cur.length) lines.push(cur);
  return lines;
}
const lineW = (c, line) => line.reduce((s, t, i) => s + t.tw + (i ? c.measureText(' ').width : 0), 0);
function shadow(c, u, on = true, k = 1) { if (on) { c.shadowColor = 'rgba(0,0,0,.69)'; c.shadowBlur = 2 * u * k; c.shadowOffsetY = 0.5 * u * k; } else { c.shadowColor = 'transparent'; c.shadowBlur = 0; c.shadowOffsetY = 0; } }
function rect(c, x, y, w, h, r, fill) { c.beginPath(); if (r) roundRect(c, x, y, w, h, r); else c.rect(x, y, w, h); c.fillStyle = fill; c.fill(); }
function card(c, x, y, w, h, u, r = 3) { c.save(); c.shadowColor = 'rgba(0,0,0,.4)'; c.shadowBlur = 5 * u; c.shadowOffsetY = 2 * u; rect(c, x, y, w, h, r * u, '#ffffff'); c.restore(); }
function text(c, s, x, y, { size, weight = 700, color = '#fff', align = 'left', ar = isAr(s), ls = 0 } = {}) {
  font(c, size, weight, ar); c.fillStyle = color; c.textAlign = align; c.textBaseline = 'middle';
  c.direction = ar ? 'rtl' : 'ltr';
  if (ls) c.letterSpacing = ls + 'px';
  c.fillText(s, x, y);
  if (ls) c.letterSpacing = '0px';
  c.direction = 'ltr';
}
function measure(c, s, size, weight = 700, ar = isAr(s), ls = 0) { font(c, size, weight, ar); if (ls) c.letterSpacing = ls + 'px'; const w = c.measureText(s).width; if (ls) c.letterSpacing = '0px'; return w; }
function flag(c, code, x, y, w, h, u, ring = true) {
  const im = flagImage(code); if (!code) return;
  c.save(); c.beginPath(); roundRect(c, x, y, w, h, 0.8 * u); c.clip();
  if (im) { const k = Math.max(w / im.width, h / im.height); c.drawImage(im, x + (w - im.width * k) / 2, y + (h - im.height * k) / 2, im.width * k, im.height * k); }
  else { c.fillStyle = '#ffffff55'; c.fillRect(x, y, w, h); }
  c.restore();
  if (ring) { c.save(); c.beginPath(); roundRect(c, x, y, w, h, 0.8 * u); c.strokeStyle = 'rgba(255,255,255,.55)'; c.lineWidth = 0.3 * u; c.stroke(); c.restore(); }
}
// ── vector glyphs (no emoji font needed, the same on every Mac) ──
function star(c, x, y, r, r2, n = 5) { c.beginPath(); for (let i = 0; i < n * 2; i++) { const a = -Math.PI / 2 + (i * Math.PI) / n, rr = i % 2 ? r2 : r; c.lineTo(x + Math.cos(a) * rr, y + Math.sin(a) * rr); } c.closePath(); }
const PLANE = typeof Path2D !== 'undefined' ? new Path2D('M21 16v-2l-8-5V3.5c0-.83-.67-1.5-1.5-1.5S10 2.67 10 3.5V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z') : null;
function plane(c, x, y, size, color = '#fff') { if (!PLANE) return; c.save(); c.translate(x, y); c.rotate(Math.PI / 2); const k = size / 24; c.scale(k, k); c.translate(-11.5, -12); c.fillStyle = color; c.fill(PLANE); c.restore(); }
function tick(c, x, y, s, color = '#fff', lw = 0.16) { c.save(); c.beginPath(); c.moveTo(x - s * 0.32, y + s * 0.02); c.lineTo(x - s * 0.08, y + s * 0.26); c.lineTo(x + s * 0.34, y - s * 0.24); c.strokeStyle = color; c.lineWidth = s * lw; c.lineCap = 'round'; c.lineJoin = 'round'; c.stroke(); c.restore(); }
function cross(c, x, y, s, color, lw = 0.16) { c.save(); c.beginPath(); c.moveTo(x - s * 0.28, y - s * 0.28); c.lineTo(x + s * 0.28, y + s * 0.28); c.moveTo(x + s * 0.28, y - s * 0.28); c.lineTo(x - s * 0.28, y + s * 0.28); c.strokeStyle = color; c.lineWidth = s * lw; c.lineCap = 'round'; c.stroke(); c.restore(); }
function warn(c, x, y, s, color = '#fff') { c.save(); c.beginPath(); c.moveTo(x, y - s * 0.45); c.lineTo(x + s * 0.5, y + s * 0.42); c.lineTo(x - s * 0.5, y + s * 0.42); c.closePath(); c.strokeStyle = color; c.lineWidth = s * 0.1; c.lineJoin = 'round'; c.stroke(); c.fillStyle = color; c.fillRect(x - s * 0.05, y - s * 0.15, s * 0.1, s * 0.32); c.fillRect(x - s * 0.05, y + s * 0.24, s * 0.1, s * 0.09); c.restore(); }
function pin(c, x, y, s, color = '#e53935') { c.save(); c.beginPath(); c.arc(x, y - s * 0.18, s * 0.3, Math.PI * 0.85, Math.PI * 0.15); c.lineTo(x, y + s * 0.45); c.closePath(); c.fillStyle = color; c.fill(); c.beginPath(); c.arc(x, y - s * 0.18, s * 0.11, 0, Math.PI * 2); c.fillStyle = '#ffffff'; c.fill(); c.restore(); }
function sparkle4(c, x, y, r) { c.beginPath(); for (let i = 0; i < 8; i++) { const a = -Math.PI / 2 + (i * Math.PI) / 4, rr = i % 2 ? r * 0.28 : r; c.lineTo(x + Math.cos(a) * rr, y + Math.sin(a) * rr); } c.closePath(); c.fill(); }
const colOf = (s, k) => s.colors?.[k] || (k === 'primary' ? NAVY : RED);
export { font, text, measure, clamp, easeCard, isAr };
const pulse = (t, period) => 1 - 0.8 * (1 - Math.abs(((t / period) % 1) * 2 - 1));   // 1 → .2 → 1, as @keyframes pulse{50%{opacity:.2}}

// ── the sample caption lines (each variant is one of the preview's caption styles) ──
export const CAP_VARIANTS = {
  def: { label: 'Classic', size: 7.2, weight: 700, hi: GOLD },
  news: { label: 'News bar', size: 5.6, weight: 700, color: INK, bg: '#ffffff', padX: 4, padY: 2, border: 2, align: 'left', hi: RED, noShadow: true },
  pill: { label: 'Pill', size: 5.8, weight: 700, color: NAVY, bg: 'rgba(255,255,255,.94)', padX: 4, padY: 1.6, radius: 99, hi: RED, noShadow: true },
  box: { label: 'Word box', size: 8.4, weight: 800, upper: true, hi: GOLD, box: true },
  mark: { label: 'Marker', size: 7.2, weight: 700, hi: '#ffffff', mark: 'rgba(190,11,50,.8)' },
  kara: { label: 'Karaoke', size: 6.6, weight: 700, hi: '#4fd1ff' },
  min: { label: 'Minimal', size: 6, weight: 600, hi: '#ffffff', small: true },
  out: { label: 'Outline', size: 8, weight: 800, upper: true, stroke: 0.5, hi: '#ff5a5a' },
  ar: { label: 'Arabic + English', size: 6.6, weight: 700, ar: true, hi: GOLD },
};
function drawCap(c, s, S) {
  const V = CAP_VARIANTS[s.v] || CAP_VARIANTS.def, u = S.u, size = V.size * u, padX = (V.padX || 0) * u, padY = (V.padY || 0) * u, lh = size * 1.15;
  const hi = s.hi || V.hi, main = V.upper ? String(s.text || '').toUpperCase() : String(s.text || '');
  const ar = V.ar || isAr(main);
  font(c, size, V.weight, ar);
  const toks = tokens(main), lines = wrapTokens(c, toks, S.w - padX * 2 - (V.border || 0) * u);
  const sub = V.ar ? String(s.sub || '') : '';
  const subSize = 4.6 * u, subH = sub ? subSize * 1.3 : 0;
  const total = lines.length * lh + subH + padY * 2;
  const y0 = S.h - total;
  if (V.bg) {
    rect(c, 0, y0, S.w, total, V.radius ? Math.min(V.radius * u, total / 2) : 0, V.bg);
    if (V.border) rect(c, 0, y0, V.border * u, total, 0, colOf(s, 'accent'));
  }
  const sh = !V.noShadow;
  let y = y0 + padY + lh / 2;
  for (const line of lines) {
    font(c, size, V.weight, ar);
    const sp = c.measureText(' ').width, lw = lineW(c, line);
    const left = V.align === 'left' ? padX + (V.border || 0) * u : (S.w - lw) / 2;
    // right-to-left: words laid out from the right edge
    let x = ar ? left + lw : left;
    for (const t of line) {
      const wx = ar ? x - t.tw : x;
      if (t.a && V.box) { rect(c, wx - 1.4 * u, y - size * 0.6, t.tw + 2.8 * u, size * 1.2, u, hi); }
      if (t.a && V.mark) { rect(c, wx - 0.3 * u, y + size * 0.02, t.tw + 0.6 * u, size * 0.52, 0, V.mark); }
      c.save(); shadow(c, u * (V.small ? 0.4 : 0.8), sh && !V.stroke);
      font(c, size, t.a && V.small ? 700 : V.weight, ar); c.textAlign = 'left'; c.textBaseline = 'middle'; c.direction = 'ltr';
      if (V.stroke) { c.lineJoin = 'round'; c.strokeStyle = '#000'; c.lineWidth = V.stroke * u * 2; c.strokeText(t.w, wx, y); }
      c.fillStyle = t.a ? (V.box ? NAVY : hi) : (V.color || '#ffffff');
      c.fillText(t.w, wx, y);
      c.restore();
      x = ar ? x - t.tw - sp : x + t.tw + sp;
    }
    y += lh;
  }
  if (sub) { c.save(); shadow(c, u * 0.8, true); c.globalAlpha *= 0.9; text(c, sub, S.w / 2, y - lh / 2 + subH / 2 + size * 0.15, { size: subSize, weight: 600, align: 'center', ar: false }); c.restore(); }
}

// ── the kinds: draw(c, style, S) with S = { w, h, u, t (s into the item), d (its duration) } ──
export const KINDS = {};
const K = (id, def) => { KINDS[id] = { id, ...def }; };

K('bug', { label: 'News bug', fields: [['text', 'Text']], colors: [['accent', 'Box']], draw(c, s, S) {
  const u = S.u, fs = 4.2 * u, ls = 0.04 * fs, tw = measure(c, s.text || '', fs, 700, false, ls);
  const H = fs * 1.5 + 2 * u, W = 2.6 * u + 1.8 * u + 1.4 * u + tw + 2.6 * u;
  rect(c, 0, 0, W, H, 0, colOf(s, 'accent'));
  c.save(); c.globalAlpha *= pulse(S.t, 1); c.beginPath(); c.arc(2.6 * u + 0.9 * u, H / 2, 0.9 * u, 0, Math.PI * 2); c.fillStyle = '#fff'; c.fill(); c.restore();
  text(c, s.text || '', 2.6 * u + 1.8 * u + 1.4 * u, H / 2 + 0.2 * u, { size: fs, weight: 700, ls });
} });

K('headline', { label: 'Headline', fields: [['lines', 'Lines (one per line; *word* = accent colour)', 'lines'], ['ar', 'Arabic line', 'ar'], ['flag', 'Flag', 'flag'], ['size', 'Text size', 'num', { min: 3, max: 30, step: 0.5 }], ['align', 'Align', 'select', [['center', 'Centre'], ['left', 'Left'], ['right', 'Right']]]],
  styleColors: [['color', 'Text', '#ffffff'], ['accent', 'Accent words', GOLD], ['arColor', 'Arabic line', '#ffffff']], draw(c, s, S) {
  const u = S.u, size = (s.size || 9) * u, w8 = s.weight || 700, lines = (s.lines || []).filter((x) => String(x).trim() !== '');
  const step = (s.step ? s.step * u : null), lh = step || size * (s.lh || 1.1);
  const arSize = (s.arSize || 6.4) * u, arLh = arSize * 1.35, align = s.align || 'center';
  const ax = align === 'left' ? 0 : align === 'right' ? S.w : S.w / 2;
  const rows = [];
  if (s.ar && s.arFirst) rows.push({ ar: true, str: s.ar, size: arSize, h: arLh, flag: s.flag });
  lines.forEach((ln, i) => rows.push({ str: s.upper ? String(ln).toUpperCase() : ln, size: (s.sizes?.[i] || s.size || 9) * u, h: step || (s.sizes?.[i] || s.size || 9) * u * (s.lh || 1.1), flag: !s.arFirst && i === lines.length - 1 ? s.flag : null }));
  if (s.ar && !s.arFirst) rows.push({ ar: true, str: s.ar, size: arSize, h: arLh, arc: true });
  let y = 0;
  rows.forEach((r, i) => {
    const cy = y + r.h / 2; y += r.h;
    let a = 1, tr = null;
    if (s.stagger) {
      const li = S.t - i * s.stagger; if (li <= 0) return;
      const q = easeCard(li / 0.5); a = clamp(li / 0.3);
      tr = s.lineAnim === 'up' ? { dy: (1 - q) * 0.4 * r.h } : { k: 2.3 - 1.3 * q };
    }
    c.save(); c.globalAlpha *= a;
    font(c, r.size, r.ar ? 800 : w8, r.ar);
    const toks = r.ar ? [{ w: r.str, a: false, tw: c.measureText(r.str).width }] : tokens(r.str).map((t) => ({ ...t, tw: c.measureText(t.w).width }));
    const sp = c.measureText(' ').width, fw = r.flag ? 9 * u * (r.size / (9 * u)) ** 0.5 : 0, fh = fw * 0.71;
    const tw = toks.reduce((s2, t, k) => s2 + t.tw + (k ? sp : 0), 0) + (r.flag ? sp + fw : 0);
    let x = align === 'left' ? 0 : align === 'right' ? S.w - tw : (S.w - tw) / 2;
    if (tr) { const cx = x + tw / 2; c.translate(cx, cy + (tr.dy || 0)); if (tr.k) c.scale(tr.k, tr.k); c.translate(-cx, -cy); }
    if (r.flag && r.ar) { flag(c, r.flag, x, cy - fh / 2, fw, fh, u); x += fw + sp; }
    for (const t of toks) {
      c.save(); shadow(c, u, s.shadow !== false);
      font(c, r.size, r.ar ? 800 : w8, r.ar); c.textAlign = 'left'; c.textBaseline = 'middle'; c.direction = r.ar ? 'rtl' : 'ltr';
      c.fillStyle = r.ar ? (s.arColor || '#ffffff') : t.a ? (s.accent || GOLD) : (s.color || '#ffffff');
      if (r.ar) { c.textAlign = 'right'; c.fillText(t.w, x + t.tw, cy); } else c.fillText(t.w, x, cy + r.size * 0.04);
      c.restore(); x += t.tw + sp;
    }
    if (r.flag && !r.ar) flag(c, r.flag, x, cy - fh / 2, fw, fh, u);
    c.restore();
  });
  void ax;
} });

K('lower3', { label: 'Name tag', fields: [['name', 'Name'], ['role', 'Role / company']], colors: [['primary', 'Role bar'], ['accent', 'Edge']], draw(c, s, S) {
  const u = S.u, rtl = !!s.rtl, ns = (rtl ? 6 : 6.4) * u, nH = ns * (rtl ? 1.5 : 1.2) + (rtl ? 2 : 2.8) * u, rs = 4.2 * u, rH = rs * 1.5 + 2 * u;
  rect(c, 0, 0, S.w, nH, 0, '#ffffff');
  rect(c, rtl ? S.w - 2.2 * u : 0, 0, 2.2 * u, nH, 0, colOf(s, 'accent'));
  text(c, s.name || '', rtl ? S.w - 2.2 * u - 3.4 * u : 2.2 * u + 3.4 * u, nH / 2 + 0.2 * u, { size: ns, weight: rtl ? 800 : 700, color: colOf(s, 'primary'), align: rtl ? 'right' : 'left' });
  const rw = rtl ? S.w : Math.min(S.w, measure(c, s.role || '', rs, 400, false) + 6.8 * u);
  if (s.role) { rect(c, rtl ? S.w - rw : 0, nH, rw, rH, 0, colOf(s, 'primary')); text(c, s.role, rtl ? S.w - 3.4 * u : 3.4 * u, nH + rH / 2, { size: rs, weight: 400, align: rtl ? 'right' : 'left', ar: false }); }
} });

K('ticker', { label: 'News ticker', fields: [['label', 'Label'], ['text', 'Scrolling text'], ['speed', 'Seconds per pass', 'num', { min: 3, max: 30, step: 0.5 }]], colors: [['primary', 'Bar'], ['accent', 'Label']], draw(c, s, S) {
  const u = S.u, fs = 4.2 * u;
  rect(c, 0, 0, S.w, S.h, 0, colOf(s, 'primary'));
  const lw = s.label ? measure(c, s.label, fs, 600) + 4 * u : 0, tw = measure(c, s.text || '', fs, 600);
  const f = ((S.t / (s.speed || 9)) % 1), x = lw + S.w - f * (S.w + tw);
  c.save(); c.beginPath(); c.rect(lw, 0, S.w - lw, S.h); c.clip(); text(c, s.text || '', x, S.h / 2, { size: fs, weight: 600 }); c.restore();
  if (s.label) { rect(c, 0, 0, lw, S.h, 0, colOf(s, 'accent')); text(c, s.label, 2 * u, S.h / 2, { size: fs, weight: 600 }); }
} });

K('cap', { label: 'Caption line (sample)', fields: [['text', 'Words (*word* = highlight)', 'area'], ['sub', 'English line under it'], ['v', 'Caption style', 'select', Object.entries(CAP_VARIANTS).map(([k, v]) => [k, v.label])]], styleColors: [['hi', 'Highlight', null]], colors: [['accent', 'Edge']], draw: drawCap });

K('sweep', { label: 'Colour sweep', fields: [['flag', 'Flag (instead of a colour)', 'flag']], styleColors: [['color', 'Colour', RED]], draw(c, s, S) {
  const f = clamp(S.t / S.d);
  const off = f < 0.45 ? -1.02 * (1 - easeIO(f / 0.45)) : f < 0.55 ? 0 : 1.02 * easeIO((f - 0.55) / 0.45);
  if (s.glyph === 'plane') { plane(c, S.w / 2 + off * S.w, (s.gy || 79) * S.u, 16 * S.u); return; }
  c.save(); c.translate(off * S.w, 0);
  const im = s.flag ? flagImage(s.flag) : null;
  if (im) { const k = Math.max(S.w / im.width, S.h / im.height); c.drawImage(im, (S.w - im.width * k) / 2, (S.h - im.height * k) / 2, im.width * k, im.height * k); }
  else rect(c, 0, 0, S.w, S.h, 0, s.color || RED);
  c.restore();
} });

K('end', { label: 'End card', fields: [['cta', 'Call to action (English)'], ['ctaAr', 'Call to action (Arabic)', 'ar'], ['sub', 'Line under it'], ['lang', 'Button language', 'select', [['en', 'English'], ['ar', 'Arabic']]], ['look', 'Look', 'select', [['navy', 'Navy'], ['white', 'White']]], ['barcode', 'Boarding-pass barcode', 'check']],
  colors: [['primary', 'Background'], ['accent', 'Button']], draw(c, s, S) {
  const u = S.u, white = s.look === 'white';
  if (white) rect(c, 0, 0, S.w, S.h, 0, '#ffffff');
  else {
    const cx = S.w / 2, cy = S.h * 0.38, rx = S.w * 0.7, ry = S.h * 0.5;
    c.save(); c.translate(cx, cy); c.scale(rx, ry);
    const g = c.createRadialGradient(0, 0, 0, 0, 0, 1); g.addColorStop(0, '#0A3A8C'); g.addColorStop(0.6, colOf(s, 'primary')); g.addColorStop(1, '#00163D');
    c.fillStyle = g; c.fillRect(-cx / rx, -cy / ry, S.w / rx, S.h / ry); c.restore();
  }
  const btn = s.lang === 'ar' ? (s.ctaAr || '') : (s.cta || '');
  const lg = logo(white ? 'logo-navy' : 'logo-white'), lw = 62 * u, lh = lg ? lw * lg.height / lg.width : lw * 0.3;
  const parts = [];
  if (s.barcode) parts.push(8 * u);
  parts.push(lh);
  const bs = 5.6 * u, bh = bs * 1.5 + 4 * u;
  if (btn) parts.push(bh);
  const ss = (white ? 5 : 4.2) * u;
  if (s.sub) parts.push(ss * 1.5);
  const tot = parts.reduce((a, b) => a + b, 0) + (parts.length - 1) * 3 * u;
  let y = (S.h - tot) / 2;
  if (s.barcode) { const bw = 56 * u, x0 = (S.w - bw) / 2; c.fillStyle = white ? NAVY : '#ffffff'; for (let x = 0, i = 0; x < bw; i++) { const k = i % 2 ? 0.4 : 0.6; c.fillRect(x0 + x, y, k * u, 8 * u); x += 1.4 * u + (i % 3 === 2 ? 0.8 * u : 0); } y += 8 * u + 3 * u; }
  if (lg) c.drawImage(lg, (S.w - lw) / 2, y, lw, lh);
  y += lh + 3 * u;
  if (btn) {
    const ar = isAr(btn), bw = measure(c, btn, bs, 700, ar) + 10 * u;
    rect(c, (S.w - bw) / 2, y, bw, bh, bh / 2, colOf(s, 'accent'));
    text(c, btn, S.w / 2, y + bh / 2 + (ar ? 0 : 0.2 * u), { size: bs, weight: 700, align: 'center', ar });
    y += bh + 3 * u;
  }
  if (s.sub) { c.save(); c.globalAlpha *= white ? 1 : 0.85; text(c, s.sub, S.w / 2, y + ss * 0.75, { size: ss, weight: white ? 600 : 400, align: 'center', color: white ? colOf(s, 'primary') : '#ffffff' }); c.restore(); }
} });

K('passport', { label: 'Passport', fields: [['title', 'Cover word'], ['sub', 'Line under the emblem']], styleColors: [['cover', 'Cover', '#0b2a63'], ['gold', 'Gold', '#e8c46a']], draw(c, s, S) {
  const u = S.u; font(c, 7.4 * u, 700); const lines = wrapTokens(c, tokens(s.sub || ''), S.w - 8 * u);
  const H = 5 * u + 9 * u + 12 * u + lines.length * 7.4 * u * 1.25 + 5 * u;
  card(c, 0, 0, S.w, H, u); rect(c, 0, 0, S.w, H, 3 * u, s.cover || '#0b2a63');
  text(c, s.title || '', S.w / 2, 5 * u + 4.5 * u, { size: 6 * u, color: s.gold || '#e8c46a', align: 'center' });
  c.fillStyle = s.gold || '#e8c46a'; sparkle4(c, S.w / 2, 5 * u + 9 * u + 6 * u, 5.4 * u);
  let y = 5 * u + 9 * u + 12 * u + 7.4 * u * 0.62;
  for (const ln of lines) { text(c, ln.map((t) => t.w).join(' '), S.w / 2, y, { size: 7.4 * u, align: 'center' }); y += 7.4 * u * 1.25; }
} });

K('route', { label: 'Flight route', fields: [['from', 'From'], ['to', 'To'], ['flag', 'Flag', 'flag']], colors: [['primary', 'Pill']], draw(c, s, S) {
  const u = S.u, fs = 5 * u, H = fs * 1.5 + 3.2 * u;
  c.save(); c.globalAlpha *= 0.8; rect(c, 0, 0, S.w, H, H / 2, colOf(s, 'primary')); c.restore();
  const fw = measure(c, s.from || '', fs), tw = measure(c, s.to || '', fs), flw = s.flag ? 9 * u : 0, pw = 5 * u, gap = 2 * u;
  const lineLen = Math.max(2 * u, (S.w - 6 * u - fw - tw - pw - flw - gap * (s.flag ? 5 : 4)) / 2);
  let x = 3 * u; const cy = H / 2;
  text(c, s.from || '', x, cy + 0.2 * u, { size: fs }); x += fw + gap;
  c.save(); c.setLineDash([1.6 * u, 1 * u]); c.strokeStyle = '#fff'; c.lineWidth = 0.6 * u; c.beginPath(); c.moveTo(x, cy); c.lineTo(x + lineLen, cy); c.moveTo(x + lineLen + gap * 2 + pw, cy); c.lineTo(x + lineLen * 2 + gap * 2 + pw, cy); c.stroke(); c.restore();
  x += lineLen + gap; plane(c, x + pw / 2, cy, pw); x += pw + gap + lineLen + gap;
  text(c, s.to || '', x, cy + 0.2 * u, { size: fs }); x += tw + gap;
  if (s.flag) flag(c, s.flag, x, cy - 3.2 * u, 9 * u, 6.4 * u, u);
} });

K('stamp', { label: 'Round stamp', fields: [['text', 'Words']], styleColors: [['color', 'Ink', RED]], draw(c, s, S) {
  const u = S.u, r = Math.min(S.w, S.h) / 2, col = s.color || RED;
  c.beginPath(); c.arc(S.w / 2, S.h / 2, r - 0.45 * u, 0, Math.PI * 2); c.fillStyle = 'rgba(255,255,255,.9)'; c.fill(); c.strokeStyle = col; c.lineWidth = 0.9 * u; c.stroke();
  font(c, 4.2 * u, 800); const lines = wrapTokens(c, tokens(s.text || ''), S.w - 6 * u);
  const lh = 4.2 * u * 1.05; let y = S.h / 2 - (lines.length - 1) * lh / 2;
  for (const ln of lines) { text(c, ln.map((t) => t.w).join(' '), S.w / 2, y + 0.2 * u, { size: 4.2 * u, weight: 800, color: col, align: 'center' }); y += lh; }
} });

K('boarding', { label: 'Boarding pass', fields: [['from', 'From (code)'], ['fromCity', 'From (city)'], ['to', 'To (code)'], ['toCity', 'To (city)'], ['flag', 'Flag', 'flag'], ['passenger', 'Passenger'], ['visa', 'Visa'], ['gate', 'Gate'], ['seat', 'Seat']], colors: [['accent', 'Accent']], draw(c, s, S) {
  const u = S.u, acc = colOf(s, 'accent'), H = 62.6 * u;
  card(c, 0, 0, S.w, H, u);
  const px = 4 * u; let y = 3.4 * u + 3 * u;
  text(c, 'BOARDING PASS', px, y, { size: 4 * u, color: acc }); plane(c, S.w - px - 2.2 * u, y, 4.4 * u, acc);
  y = 3.4 * u + 6 * u + 2 * u;
  text(c, s.from || '', px, y + 6.5 * u, { size: 13 * u, color: INK });
  text(c, s.fromCity || '', px, y + 13 * u + 3 * u, { size: 4 * u, color: SLATE });
  text(c, s.to || '', S.w - px, y + 6.5 * u, { size: 13 * u, color: INK, align: 'right' });
  const cw = measure(c, s.toCity || '', 4 * u), fl = s.flag ? 9 * u + 1.2 * u : 0;
  text(c, s.toCity || '', S.w - px - fl, y + 16 * u, { size: 4 * u, color: SLATE, align: 'right' });
  if (s.flag) flag(c, s.flag, S.w - px - 9 * u, y + 16 * u - 3.2 * u, 9 * u, 6.4 * u, u);
  void cw;
  // the arrow
  const ax = S.w / 2, ay = y + 8 * u; c.save(); c.strokeStyle = acc; c.lineWidth = 0.9 * u; c.lineCap = 'round'; c.lineJoin = 'round'; c.beginPath(); c.moveTo(ax - 3.5 * u, ay); c.lineTo(ax + 3.5 * u, ay); c.moveTo(ax + 1.2 * u, ay - 2.3 * u); c.lineTo(ax + 3.5 * u, ay); c.lineTo(ax + 1.2 * u, ay + 2.3 * u); c.stroke(); c.restore();
  y += 19 * u + 2 * u;
  c.save(); c.setLineDash([1.2 * u, 0.8 * u]); c.strokeStyle = '#c6d0de'; c.lineWidth = 0.4 * u; c.beginPath(); c.moveTo(px, y); c.lineTo(S.w - px, y); c.stroke(); c.restore();
  y += 2 * u;
  const cells = [['PASSENGER', s.passenger], ['VISA', s.visa], ['GATE', s.gate], ['SEAT', s.seat]], colW = (S.w - px * 2 - 2 * u) / 2;
  cells.forEach(([l, v], i) => { const x = px + (i % 2) * (colW + 2 * u), yy = y + Math.floor(i / 2) * (11.4 * u + 2 * u); text(c, l, x, yy + 2.85 * u, { size: 3.8 * u, color: SLATE }); text(c, v || '', x, yy + 8.55 * u, { size: 3.8 * u, color: INK }); });
} });

K('chip', { label: 'Route chip', fields: [['text', 'Text'], ['flag', 'Flag', 'flag']], draw(c, s, S) {
  const u = S.u, fs = 4.4 * u, tw = measure(c, s.text || '', fs), fw = s.flag ? 9 * u + measure(c, ' ', fs) : 0, W = tw + fw + 6 * u, H = fs * 1.5 + 3.2 * u;
  const x0 = s.align === 'left' ? 0 : S.w - W;
  card(c, x0, 0, W, H, u); text(c, s.text || '', x0 + 3 * u, H / 2 + 0.2 * u, { size: fs, color: INK });
  if (s.flag) flag(c, s.flag, x0 + 3 * u + tw + measure(c, ' ', fs), H / 2 - 3.2 * u, 9 * u, 6.4 * u, u);
} });

K('rail', { label: 'Progress rail', fields: [['count', 'Steps', 'num', { min: 2, max: 9, step: 1 }]], colors: [['primary', 'Rail']], draw(c, s, S) {
  const u = S.u, n = Math.max(2, Math.min(9, s.count | 0 || 5)), H = 6 * u + n * 7 * u + (n - 1) * 4.6 * u;
  c.save(); c.globalAlpha *= 0.6; rect(c, 0, 0, S.w, H, S.w / 2, colOf(s, 'primary')); c.restore();
  for (let i = 0; i < n; i++) { const cy = 3 * u + 3.5 * u + i * 11.6 * u; c.beginPath(); c.arc(S.w / 2, cy, 3.5 * u, 0, Math.PI * 2); c.fillStyle = 'rgba(255,255,255,.2)'; c.fill(); text(c, String(i + 1), S.w / 2, cy + 0.2 * u, { size: 4 * u, align: 'center' }); }
} });

K('step', { label: 'Step', fields: [['num', 'Number'], ['text', 'Step']], colors: [['accent', 'Number']], draw(c, s, S) {
  const u = S.u, cy = 3.6 * u;
  c.beginPath(); c.arc(3.5 * u, cy, 3.5 * u, 0, Math.PI * 2); c.fillStyle = colOf(s, 'accent'); c.fill();
  text(c, String(s.num ?? ''), 3.5 * u, cy + 0.2 * u, { size: 4 * u, align: 'center' });
  const fs = 5.4 * u, tw = measure(c, s.text || '', fs), x = 9 * u, H = fs * 1.5 + 2 * u;
  rect(c, x, cy - H / 2, tw + 6 * u, H, 2 * u, '#ffffff'); text(c, s.text || '', x + 3 * u, cy + 0.2 * u, { size: fs, color: colOf(s, 'primary') });
} });

K('mof', { label: 'Myth or fact?', fields: [['a', 'First word'], ['mid', 'Middle'], ['b', 'Second word']], styleColors: [['ca', 'First box', RED], ['cb', 'Second box', GREEN]], draw(c, s, S) {
  const u = S.u, fs = 11 * u, H = fs * 1.5, aw = measure(c, s.a || '', fs, 800) + 6 * u, bw = measure(c, s.b || '', fs, 800) + 6 * u, mw = measure(c, s.mid || '', 6 * u, 800), gap = 2 * u;
  let x = (S.w - aw - bw - mw - gap * 2) / 2;
  rect(c, x, 0, aw, H, 0, s.ca || RED); text(c, s.a || '', x + aw / 2, H / 2 + 0.4 * u, { size: fs, weight: 800, align: 'center' }); x += aw + gap;
  text(c, s.mid || '', x, H / 2 + 0.3 * u, { size: 6 * u, weight: 800 }); x += mw + gap;
  rect(c, x, 0, bw, H, 0, s.cb || GREEN); text(c, s.b || '', x + bw / 2, H / 2 + 0.4 * u, { size: fs, weight: 800, align: 'center' });
} });

K('claim', { label: 'Myth / fact card', fields: [['text', 'Words', 'area'], ['mark', 'Mark', 'select', [['x', '✕ Myth'], ['check', '✓ Fact'], ['', 'None']]]], styleColors: [['color', 'Edge', RED]], draw(c, s, S) {
  const u = S.u, fs = 6 * u, lh = fs * 1.5, ind = s.mark ? 6.4 * u : 0;
  font(c, fs, 700); const lines = wrapTokens(c, tokens(s.text || ''), S.w - 10 * u, ind);
  const H = lines.length * lh + 6 * u;
  card(c, 0, 0, S.w, H, u, 3);
  c.save(); c.beginPath(); roundRect(c, 0, 0, S.w, H, 3 * u); c.clip(); rect(c, 0, 0, 2 * u, H, 0, s.color || RED); c.restore();
  let y = 3 * u + lh / 2;
  if (s.mark === 'x') cross(c, 6 * u + 2 * u, y, 5 * u, INK, 0.2); else if (s.mark === 'check') tick(c, 6 * u + 2 * u, y, 5.6 * u, INK, 0.2);
  lines.forEach((ln, i) => { text(c, ln.map((t) => t.w).join(' '), 6 * u + (i ? 0 : ind), y + 0.2 * u, { size: fs, color: INK }); y += lh; });
} });

K('rstamp', { label: 'Stamp', fields: [['text', 'Words (new line for a second line)', 'area']], styleColors: [['color', 'Ink', RED]], draw(c, s, S) {
  const u = S.u, fs = (s.size || 9) * u, lines = String(s.text || '').split('\n'), lh = fs * (s.lh || 1.5), py = (s.padY || 0) * u;
  const W = Math.max(...lines.map((l) => measure(c, l, fs, 800))) + 6 * u + 2 * u, H = lines.length * lh + py * 2 + 2 * u;
  const x0 = (S.w - W) / 2, y0 = (S.h - H) / 2, col = s.color || RED;
  rect(c, x0, y0, W, H, 0, s.bg || '#ffffff');
  c.strokeStyle = col; c.lineWidth = u; c.strokeRect(x0 + u / 2, y0 + u / 2, W - u, H - u);
  lines.forEach((l, i) => text(c, l, S.w / 2, y0 + u + py + lh * (i + 0.5) + 0.3 * u, { size: fs, weight: 800, color: col, align: 'center' }));
} });

K('tag', { label: 'Label', fields: [['text', 'Text']], styleColors: [['bg', 'Background', RED], ['color', 'Text', '#ffffff']], draw(c, s, S) {
  const u = S.u, fs = (s.size || 5.6) * u, ls = (s.ls || 0) * fs, iw = s.icon ? fs * 1.3 : 0, tw = measure(c, s.text || '', fs, s.weight || 700, isAr(s.text), ls) + iw;
  const px = (s.padX ?? 4) * u, py = (s.padY ?? 1.4) * u, H = fs * 1.5 + py * 2;
  const W = s.full ? S.w : tw + px * 2, x0 = s.full ? 0 : s.align === 'right' ? S.w - W : s.align === 'center' ? (S.w - W) / 2 : 0;
  c.save(); if (s.pulse) c.globalAlpha *= pulse(S.t, s.pulse);
  if (s.bg) rect(c, x0, 0, W, H, (s.radius || 0) * u, s.bg);
  const tx0 = s.full || s.align === 'center' ? x0 + (W - tw) / 2 : x0 + px;
  if (s.icon === 'warn') warn(c, tx0 + fs * 0.5, H / 2, fs, s.color || '#fff');
  text(c, s.text || '', tx0 + iw, H / 2 + 0.2 * u, { size: fs, weight: s.weight || 700, color: s.color || '#ffffff', ls });
  c.restore();
} });

K('checklist', { label: 'Checklist', fields: [['items', 'Items (one per line)', 'lines']], styleColors: [['done', 'Tick', GREEN]], draw(c, s, S) {
  const u = S.u, items = (s.items || []).filter((x) => String(x).trim()), fs = 4.8 * u, row = fs * 1.5, gap = 2.2 * u, H = 6 * u + items.length * row + Math.max(0, items.length - 1) * gap;
  card(c, 0, 0, S.w, H, u);
  const n = items.length, step = Math.min(0.156, 0.64 / Math.max(1, n - 1));
  items.forEach((it, i) => {
    const cy = 3 * u + row / 2 + i * (row + gap), bx = 3.4 * u, bs = 5.4 * u;
    c.save(); c.beginPath(); roundRect(c, bx, cy - bs / 2, bs, bs, u); c.strokeStyle = '#c6d0de'; c.lineWidth = 0.6 * u; c.stroke(); c.restore();
    const at = S.d * (0.104 + i * step), lt = S.t - at;
    if (lt > 0) { const q = easeCard(lt / 0.5), k = 0.3 + 0.7 * q; c.save(); c.globalAlpha *= clamp(lt / 0.3); c.translate(bx + bs / 2, cy); c.scale(k, k); rect(c, -bs / 2, -bs / 2, bs, bs, u, s.done || GREEN); tick(c, 0, 0.1 * u, bs * 0.9, '#fff', 0.2); c.restore(); }
    text(c, String(it), bx + bs + 2 * u, cy + 0.2 * u, { size: fs, color: INK });
  });
} });

K('qa', { label: 'Q&A badge', fields: [['text', 'Text']], colors: [['accent', 'Badge']], draw(c, s, S) {
  const u = S.u, fs = 5.4 * u, tw = measure(c, s.text || '', fs, 800), bw = 6 * 0.8 * u + 4 * 0.6 * u, W = tw + 1.4 * u + bw + 6 * u, H = fs * 1.5 + 2 * u, x0 = (S.w - W) / 2;
  rect(c, x0, 0, W, H, H / 2, colOf(s, 'accent'));
  text(c, s.text || '', x0 + 3 * u, H / 2 + 0.2 * u, { size: fs, weight: 800 });
  const hs = [3, 6, 4, 7, 5]; let x = x0 + 3 * u + tw + 1.4 * u; const base = H / 2 + 2 * u;
  hs.forEach((hh, i) => { const per = 0.5 + i * 0.1, ph = (S.t % per) / per, k = [1, 2.3, 1.2, 2.6, 1, 1.9][Math.min(5, Math.floor(ph * 6))] / 2.6; const bh = Math.max(0.6 * u, hh * 0.5 * u * k * 1.3); c.fillStyle = '#fff'; c.fillRect(x, base - bh, 0.8 * u, bh); x += 0.8 * u + 0.6 * u; });
} });

K('question', { label: 'Question card', fields: [['prefix', 'Prefix'], ['text', 'Question', 'area']], colors: [['accent', 'Prefix']], draw(c, s, S) {
  const u = S.u, fs = 5.4 * u, lh = fs * 1.5, pw = s.prefix ? measure(c, s.prefix + ' ', fs) : 0;
  font(c, fs, 700); const lines = wrapTokens(c, tokens(s.text || ''), S.w - 6.8 * u, pw);
  const H = lines.length * lh + 4.8 * u;
  card(c, 0, 0, S.w, H, u);
  let y = 2.4 * u + lh / 2;
  if (s.prefix) text(c, s.prefix, 3.4 * u, y + 0.2 * u, { size: fs, color: colOf(s, 'accent') });
  lines.forEach((ln, i) => { text(c, ln.map((t) => t.w).join(' '), 3.4 * u + (i ? 0 : pw), y + 0.2 * u, { size: fs, color: INK }); y += lh; });
} });

K('mapcard', { label: 'Map card', fields: [['city', 'City'], ['flag', 'Flag', 'flag']], draw(c, s, S) {
  const u = S.u, W = S.w, H = 2.4 * u + 24 * u + 1.4 * u + 4.6 * u * 1.5 + 2.4 * u;
  card(c, 0, 0, W, H, u);
  const mx = 2.4 * u, my = 2.4 * u, mw = W - 4.8 * u, mh = 24 * u;
  c.save(); c.beginPath(); roundRect(c, mx, my, mw, mh, 2 * u); c.clip(); c.fillStyle = '#eef3fb'; c.fillRect(mx, my, mw, mh);
  c.fillStyle = '#9fb6d8'; for (let y = my + 1.2 * u; y < my + mh; y += 2.4 * u) for (let x = mx + 1.2 * u; x < mx + mw; x += 2.4 * u) { c.beginPath(); c.arc(x, y, 0.5 * u, 0, Math.PI * 2); c.fill(); }
  c.restore();
  const bob = Math.abs(Math.sin(S.t * Math.PI / 0.6)) * 1.4 * u;
  pin(c, mx + mw * 0.52 + 3 * u, my + mh * 0.36 + 4 * u - bob, 8 * u);
  const y = my + mh + 1.4 * u + 3.45 * u;
  if (s.flag) flag(c, s.flag, mx, y - 3.2 * u, 9 * u, 6.4 * u, u);
  text(c, s.city || '', mx + (s.flag ? 10.4 * u : 0), y + 0.2 * u, { size: 4.6 * u, color: INK });
} });

K('chips', { label: 'Pills', fields: [['items', 'Pills (one per line)', 'lines']], colors: [['primary', 'Pill']], draw(c, s, S) {
  const u = S.u, fs = 5 * u, H = fs * 1.5 + 2 * u;
  (s.items || []).filter((x) => String(x).trim()).forEach((it, i) => {
    const lt = S.t - i * (s.stagger ?? 0.5); if (lt <= 0) return;
    const q = easeCard(lt / 0.5), k = 0.3 + 0.7 * q, W = measure(c, it, fs) + 6.8 * u, y = i * 12.4 * u;
    c.save(); c.globalAlpha *= clamp(lt / 0.3); c.translate(W / 2, y + H / 2); c.scale(k, k); c.translate(-W / 2, -(y + H / 2));
    rect(c, 0, y, W, H, H / 2, '#ffffff'); rect(c, 0.5 * u, y + 0.5 * u, W - u, H - u, (H - u) / 2, colOf(s, 'primary'));
    text(c, it, 3.4 * u, y + H / 2 + 0.2 * u, { size: fs }); c.restore();
  });
} });

K('datecard', { label: 'Date card', fields: [['month', 'Month'], ['day', 'Day']], colors: [['accent', 'Band']], draw(c, s, S) {
  const u = S.u, bh = 6 * u * 1.5 + 2 * u, H = bh + 22 * u * 1.1;
  card(c, 0, 0, S.w, H, u);
  c.save(); c.beginPath(); roundRect(c, 0, 0, S.w, H, 3 * u); c.clip(); rect(c, 0, 0, S.w, bh, 0, colOf(s, 'accent')); c.restore();
  text(c, s.month || '', S.w / 2, bh / 2 + 0.3 * u, { size: 6 * u, weight: 800, align: 'center' });
  text(c, s.day || '', S.w / 2, bh + 22 * u * 0.58, { size: 22 * u, weight: 800, color: INK, align: 'center' });
} });

/** the countdown's words at s seconds into the item: to a date (counted from the day the video goes out) or a fixed text */
export function countdownText(s, t) {
  if (s.mode === 'static') return String(s.text || '');
  // a bare date is that day's local midnight (Date.parse would read it as UTC)
  const at = (v) => Date.parse(/^\d{4}-\d\d-\d\d$/.test(String(v || '')) ? v + 'T00:00:00' : String(v || ''));
  const target = at(s.target), from = at(s.from);
  if (!Number.isFinite(target) || !Number.isFinite(from)) return String(s.text || '');
  const left = Math.max(0, Math.floor((target - from) / 1000) - Math.floor(t)), p = (n) => String(n).padStart(2, '0');
  return `${Math.floor(left / 86400)}d ${p(Math.floor(left % 86400 / 3600))}:${p(Math.floor(left % 3600 / 60))}:${p(left % 60)}`;
}
K('countdown', { label: 'Countdown', fields: [['mode', 'Show', 'select', [['date', 'Count down to a date'], ['static', 'A fixed value']]], ['target', 'Deadline (date and time)', 'datetime'], ['from', 'Counted from (the day it is posted)', 'date'], ['text', 'Fixed value (when "A fixed value")'], ['label', 'Line under it']], draw(c, s, S) {
  const u = S.u, fs = 9 * u, str = countdownText(s, S.t), H = fs * 1.5 + 2 * u;
  c.save(); c.globalAlpha *= 0.67; rect(c, 0, 0, S.w, H, 2 * u, '#000000'); c.restore();
  c.save(); c.fontVariantNumeric = 'tabular-nums'; text(c, str, S.w / 2, H / 2 + 0.3 * u, { size: fs, weight: 800, align: 'center' }); c.restore();
  if (s.label) text(c, s.label, S.w / 2, H + u + 3.15 * u, { size: 4.2 * u, weight: 400, align: 'center' });
} });

K('polaroid', { label: 'Photo card', fields: [['label', 'Caption'], ['flag', 'Flag', 'flag']], draw(c, s, S) {
  const u = S.u, W = S.w, pw = W - 4 * u, ph = pw * 40 / 44, H = 2 * u + ph + 1.4 * u + 4.6 * u * 1.5 + 6 * u;
  c.save(); c.shadowColor = 'rgba(0,0,0,.44)'; c.shadowBlur = 5 * u; c.shadowOffsetY = 2 * u; rect(c, 0, 0, W, H, 0, '#ffffff'); c.restore();
  const g = c.createLinearGradient(2 * u, 2 * u, 2 * u + pw * 0.34, 2 * u + ph); g.addColorStop(0, '#8fb8e0'); g.addColorStop(1, '#e9d6c0'); c.fillStyle = g; c.fillRect(2 * u, 2 * u, pw, ph);
  const lw = measure(c, s.label || '', 4.6 * u), fw = s.flag ? 9 * u + 1.2 * u : 0, y = 2 * u + ph + 1.4 * u + 3.45 * u, x = (W - lw - fw) / 2;
  text(c, s.label || '', x, y + 0.2 * u, { size: 4.6 * u, color: INK });
  if (s.flag) flag(c, s.flag, x + lw + 1.2 * u, y - 3.2 * u, 9 * u, 6.4 * u, u, false);
} });

K('confetti', { label: 'Confetti', fields: [['count', 'Pieces', 'num', { min: 4, max: 40, step: 1 }]], draw(c, s, S) {
  const u = S.u, n = Math.max(4, Math.min(40, s.count | 0 || 8)), cols = ['#BE0B32', '#ffd23f', '#4fd1ff', '#16a34a'], fh = S.h / u;
  for (let i = 0; i < n; i++) {
    const q = easeCard(S.t / 0.5), k = 0.3 + 0.7 * q, x = (8 + (i * 29) % 84) * u, y = ((20 + (i * 37) % 30) / 100) * fh * u, drift = (4 + (i % 3) * 3) * u * q + S.t * (1.5 + (i % 4)) * u;
    c.save(); c.translate(x, y); c.rotate((i * 40 * Math.PI / 180) * q + S.t * (i % 2 ? 1 : -1)); c.translate(0, drift); c.scale(k, k);
    c.fillStyle = cols[i % 4]; c.fillRect(-1.2 * u, -1.8 * u, 2.4 * u, 3.6 * u); c.restore();
  }
} });

K('quote', { label: 'Quote card', fields: [['label', 'Label'], ['text', 'Their words (leave empty for a placeholder)', 'area'], ['who', 'Name under it'], ['stars', 'Stars', 'num', { min: 0, max: 5, step: 1 }]], colors: [['accent', 'Quote mark']], draw(c, s, S) {
  const u = S.u, fs = 5 * u, lh = fs * 1.3;
  font(c, fs, 600); const lines = s.text ? wrapTokens(c, tokens(s.text), S.w - 8 * u) : [];
  const bodyH = lines.length ? 2 * u + lines.length * lh : 2 * u + 2.6 * u + 1.6 * u + 2.6 * u, nst = Math.max(0, Math.min(5, s.stars | 0));
  const H = 3 * u + 8.4 * u + 6 * u + bodyH + (s.who ? 6.6 * u : 0) + (nst ? 2 * u + 6.6 * u : 0) + 3 * u;
  card(c, 0, 0, S.w, H, u);
  let y = 3 * u;
  text(c, '“', 4 * u, y + 4.6 * u, { size: 14 * u, weight: 800, color: colOf(s, 'accent') }); y += 8.4 * u;
  text(c, s.label || '', 4 * u, y + 3 * u, { size: 4 * u, weight: 600, color: SLATE }); y += 6 * u + 2 * u;
  if (lines.length) for (const ln of lines) { text(c, ln.map((t) => t.w).join(' '), 4 * u, y + lh / 2, { size: fs, weight: 600, color: INK }); y += lh; }
  else { rect(c, 4 * u, y, S.w - 8 * u, 2.6 * u, 2 * u, '#dbe3ef'); y += 2.6 * u + 1.6 * u; rect(c, 4 * u, y, (S.w - 8 * u) * 0.7, 2.6 * u, 2 * u, '#dbe3ef'); y += 2.6 * u; }
  if (s.who) { text(c, '— ' + s.who, 4 * u, y + 3.3 * u + u, { size: 4.4 * u, weight: 700, color: INK }); y += 6.6 * u; }
  if (nst) { y += 2 * u; c.fillStyle = INK; for (let i = 0; i < nst; i++) { star(c, 4 * u + 2.2 * u + i * 4.6 * u, y + 3.3 * u, 2.2 * u, 0.95 * u); c.fill(); } }
} });

K('frame', { label: 'Corner frame', fields: [], styleColors: [['color', 'Line', 'rgba(255,255,255,.4)']], draw(c, s, S) {
  const u = S.u; c.beginPath(); roundRect(c, S.w * 0.05 + 0.25 * u, S.h * 0.05 + 0.25 * u, S.w * 0.9 - 0.5 * u, S.h * 0.9 - 0.5 * u, 2 * u); c.strokeStyle = s.color || 'rgba(255,255,255,.4)'; c.lineWidth = 0.5 * u; c.stroke();
} });

K('mark', { label: 'Logo mark', fields: [], draw(c, s, S) { const im = logo('mark-white'); if (im) c.drawImage(im, 0, 0, S.w, S.w * im.height / im.width); } });

/** a side strip: phrases with a flag after each, running up (left) or down (right) for as long as the item lasts */
K('strip', { label: 'Side strip', fields: [['items', 'Phrases and flags', 'strip'], ['speed', 'Speed', 'num', { min: 0.25, max: 4, step: 0.25 }], ['dir', 'Direction', 'select', [['up', 'Up'], ['down', 'Down']]]], styleColors: [['bg', 'Strip', NAVY], ['color', 'Text', '#ffffff']], draw(c, s, S) {
  const u = S.u, fs = 5.6 * u, ls = 0.04 * fs, gap = 4 * u, fl = 7 * u, fw = 5 * u;
  rect(c, 0, 0, S.w, S.h, 0, s.bg || NAVY);
  const items = (s.items || []).filter((x) => x && String(x.text || '').trim());
  if (!items.length) return;
  const seq = items.map((it) => { const str = String(it.text).toUpperCase().slice(0, 40); return { str, len: measure(c, str, fs, 800, isAr(str), ls), flag: it.flag }; });
  const L = seq.reduce((a, x) => a + x.len + gap + (x.flag ? fl + gap : 0), 0);
  if (L <= 0) return;
  c.save(); c.beginPath(); c.rect(0, 0, S.w, S.h); c.clip();
  const left = s.side === 'l';
  // the strip's own frame: x runs along the strip (left: bottom → top, right: top → bottom), y across it
  if (left) { c.translate(S.w / 2, S.h); c.rotate(-Math.PI / 2); } else { c.translate(S.w / 2, 0); c.rotate(Math.PI / 2); }
  const up = (s.dir || (left ? 'up' : 'down')) === 'up', v = (s.speed || 1) * 40 * u;
  // moving up on screen is +x in the left frame and −x in the right one
  const sign = left ? (up ? 1 : -1) : (up ? -1 : 1);
  const off = (((sign * S.t * v) % L) + L) % L;
  for (let x0 = -L + off; x0 < S.h; x0 += L) {
    let x = x0;
    for (const it of seq) {
      if (x > S.h + 10 * u) break;
      if (x + it.len > -10 * u) text(c, it.str, x, 0.2 * u, { size: fs, weight: 800, color: s.color || '#fff', ls });
      x += it.len + gap;
      if (it.flag) { flag(c, it.flag, x, -fw / 2, fl, fw, u * 0.7, false); x += fl + gap; }
    }
  }
  c.restore();
} });

// ── enter / leave: the preview's CSS transitions, as a function of time ──
function animate(c, s, t, d, w, h) {
  const a = s.anim || 'fade';
  let alpha = clamp(t / 0.3);
  if (!s.keep) alpha *= clamp((d - t) / 0.3);
  const qIn = a === 'stamp' ? easeBack(t / 0.5) : a === 'wipe' || a === 'wiper' || a === 'wipeu' ? easeOut(t / 0.55) : easeCard(t / 0.5);
  const q = s.keep ? qIn : Math.min(qIn, easeOut((d - t) / 0.5));
  const cx = w / 2, cy = h / 2;
  switch (a) {
    case 'up': c.translate(0, (1 - q) * 0.4 * h); break;
    case 'dn': c.translate(0, -(1 - q) * 0.6 * h); break;
    case 'lf': c.translate(-(1 - q) * 1.15 * w, 0); break;
    case 'rt': c.translate((1 - q) * 1.15 * w, 0); break;
    case 'pop': { const k = 0.3 + 0.7 * q; c.translate(cx, cy); c.scale(k, k); c.translate(-cx, -cy); break; }
    case 'slam': { const k = 2.3 - 1.3 * q; c.translate(cx, cy); c.scale(k, k); c.translate(-cx, -cy); break; }
    case 'zoom': { const k = 1.08 - 0.08 * q; c.translate(cx, cy); c.scale(k, k); c.translate(-cx, -cy); break; }
    case 'flip': { const k = Math.max(0.02, Math.cos((85 * Math.PI / 180) * (1 - q))); c.translate(cx, cy); c.scale(k, 1); c.translate(-cx, -cy); break; }
    case 'stamp': { const k = 2.8 - 1.8 * q; c.translate(cx, cy); c.rotate((-13 * (1 - q)) * Math.PI / 180); c.scale(k, k); c.translate(-cx, -cy); break; }
    case 'wipe': c.beginPath(); c.rect(0, -h, w * q, h * 3); c.clip(); break;
    case 'wiper': c.beginPath(); c.rect(w * (1 - q), -h, w * q + 1, h * 3); c.clip(); break;
    case 'wipeu': c.beginPath(); c.rect(-w, h * (1 - q), w * 3, h * q + 1); c.clip(); break;
    case 'none': alpha = s.keep ? 1 : clamp((d - t) / 0.3); break;
    default: break;
  }
  return alpha;
}

registerLayer('pc.el', (c, item, t, project, env) => {
  const s = item.style || {}, kind = KINDS[s.k]; if (!kind) return;
  // a reel opened before this module registered its prepare step: fetch the fonts / flags / logos now, then redraw
  if (!ASSETS && env.preview) loadPcAssets().then(() => { try { globalThis.window?.kbbEditor?.preview?.draw?.(); } catch {} });
  const { w, h } = env.box, d = itemDur(item), lt = env.local;
  const u = w / (s.dw || 100);
  if (s.rot0) { c.translate(w / 2, h / 2); c.rotate(s.rot0 * Math.PI / 180); c.translate(-w / 2, -h / 2); }
  const a = animate(c, s, lt, d, w, h);
  if (a <= 0.001) return;
  c.globalAlpha *= a;
  kind.draw(c, s, { w, h, u, t: lt, d });
});
