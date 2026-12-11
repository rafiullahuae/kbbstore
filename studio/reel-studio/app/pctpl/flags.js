// KBB Studio · PLANET CAREERS CORNER FLAGS AND END SCREENS — 12 templates the owner picked from the preview page
// (Dec 2026, "Corner flags and end screens": all six of each).
//
// Left panel → ▦ Templates → "Corner flags" and "End screens". Each is ONE ordinary 'pc.el' item on its own lane:
//   · corner flag (kind 'cflag'): a real waving flag in a corner, or in all four, for the whole reel. Six styles:
//     F1 Flag on a pole, F2 Corner cloth, F3 Waving badge, F4 Flag ribbon, F5 Unfurl and wave, F6 Flag trio.
//   · end screen (kind 'endscr'): the last ~4.5 s of the reel. Six designs: E1 Centred card, E2 Split panels, E3 Flags
//     along the bottom, E4 Scan the QR, E5 Minimal white, E6 Arabic and English. Website, phone, WhatsApp, email,
//     Instagram and the button text are fields; an empty one hides its row.
// The cloth is the preview's own renderer: the flag cut into vertical strips that ride a travelling sine wave, held
// still at the pole side, never mirrored, each strip lit or shaded by the wave's slope. It is drawn per frame by the
// 'pc.el' layer in core/render.js, so the editor, the hover preview and the MP4 / WebM export draw the same frame.
// A flag set or an end screen replaces the one already on the reel (one undo step), and leaves the 13 video templates
// (index.js) alone; each piece is edited in the Inspector like any template element.
import { roundRect } from '../core/render.js';
import { ops } from '../core/history.js';
import { createItem, createTrack, itemEnd } from '../core/project.js';
import { KINDS, NAVY, RED, loadPcAssets, clothImage, logoImage, font, text, measure, clamp, easeCard } from './draw.js';
import { COUNTRIES, FLAG_OPTIONS } from './templates.js';
import { qrMatrix, drawQr } from '../themes/qr.js';

const SLATE = '#556171';
const ease = (p) => 1 - Math.pow(1 - clamp(p), 3);
export const FLAG_NAMES = [['eu', 'Europe (EU)'], ...COUNTRIES.map(([c, n]) => [c, n])];
const nameOf = (code) => FLAG_NAMES.find((r) => r[0] === code)?.[1] || '';
/** the two flags beside yours in the trio (the preview's pool) */
export const trioOthers = (code) => ['eu', 'de', 'fr', 'it', 'es', 'nl', 'pl', 'gb', 'ca', 'au', 'ae'].filter((c) => c !== code).slice(0, 2);

// ── the cloth: vertical strips on a travelling wave, lit by its slope ──
// fixed: 'l' / 'r' = the side held by the pole (it does not move); 'n' = held at the middle (badge). Never mirrored.
export function cloth(g, code, x, y, w, h, t, fixed, amp, reveal = 1) {
  const im = clothImage(code); if (!im || w <= 0 || h <= 0) return;
  const iw = im.width, ih = im.height, N = Math.max(24, Math.min(120, Math.round(w / 2))), sw = iw / N, dw = w / N;
  for (let i = 0; i < N; i++) {
    const u = i / N;
    if (fixed === 'l' ? u > reveal : fixed === 'r' ? 1 - u - 1 / N > reveal : false) continue;
    const k = fixed === 'l' ? u : fixed === 'r' ? 1 - u : 0.35 + 0.65 * Math.abs(u - 0.5) * 2;
    const ph = (fixed === 'r' ? 1 - u : u) * Math.PI * 2.4 - t * 4.2;
    const dy = Math.sin(ph) * amp * h * k, sl = Math.cos(ph) * k;
    g.drawImage(im, i * sw, 0, Math.min(sw + 0.5, iw - i * sw), ih, x + i * dw, y + dy, dw + 0.7, h);
    g.fillStyle = sl > 0 ? `rgba(255,255,255,${(sl * 0.22).toFixed(3)})` : `rgba(0,0,0,${(-sl * 0.32).toFixed(3)})`;
    g.fillRect(x + i * dw, y + dy, dw, h);
  }
}
export function pole(g, x, y0, y1, s) {
  const gr = g.createLinearGradient(x - s, 0, x + s, 0);
  gr.addColorStop(0, '#8a8f98'); gr.addColorStop(0.45, '#f2f4f7'); gr.addColorStop(1, '#6b707a');
  g.fillStyle = gr; g.fillRect(x - s / 2, Math.min(y0, y1), s, Math.abs(y1 - y0));
  g.fillStyle = '#e8c46a'; g.beginPath(); g.arc(x, Math.min(y0, y1), s * 0.9, 0, Math.PI * 2); g.fill();
}

// ── the six corner styles, as the preview draws them: W × H is the 9:16 frame, c the corner, t the wave clock,
//    e the entrance 0..1 ──
export const STYLES = [
  { n: 1, id: 'f1', name: 'Flag on a pole', use: 'A classic flag on a short silver pole, waving in from the corner', draw(g, W, H, c, t, e, s) {
    const fw = W * 0.36, fh = fw * 0.66, left = c[1] === 'l', top = c[0] === 't', px = left ? W * 0.07 : W * 0.93, py = top ? H * 0.04 : H * 0.70, off = (1 - e) * W * 0.5 * (left ? -1 : 1);
    pole(g, px + off, py, py + fh * 2.1, W * 0.016); cloth(g, s.flag, left ? px + off : px + off - fw, py + W * 0.01, fw, fh, t, left ? 'l' : 'r', 0.07);
  } },
  { n: 2, id: 'f2', name: 'Corner cloth', use: 'A large flag held at the edge of the frame, no pole, rippling inward', draw(g, W, H, c, t, e, s) {
    const fw = W * 0.42, fh = fw * 0.66, left = c[1] === 'l', top = c[0] === 't', x = left ? -W * 0.02 : W * 1.02 - fw, y = top ? H * 0.03 : H * 0.97 - fh, off = (1 - e) * fw * (left ? -1 : 1);
    g.save(); g.translate(x + off + fw / 2, y + fh / 2); g.rotate((left ? 1 : -1) * (top ? 0.07 : -0.07)); cloth(g, s.flag, -fw / 2, -fh / 2, fw, fh, t, left ? 'l' : 'r', 0.09); g.restore();
  } },
  { n: 3, id: 'f3', name: 'Waving badge', use: 'A rounded flag card with a white edge and the country name under it', draw(g, W, H, c, t, e, s) {
    const fw = W * 0.27, fh = fw * 0.66, left = c[1] === 'l', top = c[0] === 't', x = left ? W * 0.05 : W * 0.95 - fw, y = top ? H * 0.035 : H * 0.965 - fh - W * 0.08, k = 0.4 + 0.6 * ease(e);
    const name = String(s.name ?? '').trim() || nameOf(s.flag);
    g.save(); g.globalAlpha *= Math.min(1, e * 1.5); g.translate(x + fw / 2, y + fh / 2); g.scale(k, k);
    g.fillStyle = '#fff'; g.beginPath(); roundRect(g, -fw / 2 - W * 0.012, -fh / 2 - W * 0.012, fw + W * 0.024, fh + W * 0.024, W * 0.03); g.fill();
    g.save(); g.beginPath(); roundRect(g, -fw / 2, -fh / 2, fw, fh, W * 0.022); g.clip(); cloth(g, s.flag, -fw / 2, -fh / 2 - fh * 0.06, fw, fh * 1.12, t, 'n', 0.035); g.restore();
    if (name) {
      const tw = measure(g, name, W * 0.045, 700, false) + W * 0.05;
      g.fillStyle = s.colors?.primary || NAVY; g.beginPath(); roundRect(g, -tw / 2, fh / 2 + W * 0.025, tw, W * 0.065, W * 0.0325); g.fill();
      font(g, W * 0.045, 700); g.fillStyle = '#fff'; g.textAlign = 'center'; g.textBaseline = 'alphabetic'; g.direction = 'ltr'; g.fillText(name, 0, fh / 2 + W * 0.072);
    }
    g.restore();
  } },
  { n: 4, id: 'f4', name: 'Flag ribbon', use: 'A long streamer of the flag flowing diagonally out of the corner', draw(g, W, H, c, t, e, s) {
    const fw = W * 0.5, fh = W * 0.1, left = c[1] === 'l', top = c[0] === 't', ang = (top ? 1 : -1) * (left ? 0.5 : -0.5);
    g.save(); g.translate(left ? -W * 0.02 : W * 1.02, top ? H * 0.02 : H * 0.98); g.rotate(ang); cloth(g, s.flag, left ? 0 : -fw, top ? 0 : -fh, fw, fh, t * 1.2, left ? 'l' : 'r', 0.3, ease(e)); g.restore();
  } },
  { n: 5, id: 'f5', name: 'Unfurl and wave', use: 'The flag unrolls from its pole, then keeps waving', draw(g, W, H, c, t, e, s, lt) {
    const fw = W * 0.38, fh = fw * 0.66, left = c[1] === 'l', top = c[0] === 't', px = left ? W * 0.06 : W * 0.94, py = top ? H * 0.035 : H * 0.965 - fh * 2.2, r = ease(lt / 1.6);
    pole(g, px, py, py + fh * 2.2, W * 0.016); cloth(g, s.flag, left ? px : px - fw, py + W * 0.012, fw, fh, t, left ? 'l' : 'r', 0.06 + 0.08 * (1 - r), r);
  } },
  // the trio is drawn smaller than in the preview (owner: they crowd when all four corners are used): 0.17 wide, not 0.21
  { n: 6, id: 'f6', name: 'Flag trio', use: 'Your country with two more on three poles of different heights (good for "Europe" or multi-country posts)', draw(g, W, H, c, t, e, s) {
    const left = c[1] === 'l', top = c[0] === 't', fw = W * 0.17, fh = fw * 0.66, d = trioOthers(s.flag), codes = [s.flag, s.flag2 || d[0], s.flag3 || d[1]];
    codes.forEach((cd, i) => {
      const px = left ? W * (0.05 + i * 0.065) : W * (0.95 - i * 0.065), lift = i * H * 0.03, py = (top ? H * 0.03 : H * 0.76) + lift, k = ease(e * 1.5 - i * 0.25), off = (1 - k) * W * 0.6 * (left ? -1 : 1);
      pole(g, px + off, py, py + H * 0.17, W * 0.012); cloth(g, cd, left ? px + off : px + off - fw, py + W * 0.007, fw, fh, t + i * 0.7, left ? 'l' : 'r', 0.07);
    });
  } },
];
export const CORNERS = [['tl', 'Top left'], ['tr', 'Top right'], ['bl', 'Bottom left'], ['br', 'Bottom right'], ['all', 'All 4 corners']];
export const styleById = (id) => STYLES.find((x) => x.id === id) || null;

KINDS.cflag = { id: 'cflag', label: 'Corner flag',
  fields: [['fs', 'Style', 'select', STYLES.map((x) => [x.id, `F${x.n} ${x.name}`])], ['flag', 'Country', 'select', FLAG_NAMES], ['corner', 'Corner', 'select', CORNERS],
    ['name', 'Name on the pill (Waving badge; empty = the country)'], ['flag2', 'Second flag (Flag trio)', 'flag'], ['flag3', 'Third flag (Flag trio)', 'flag'],
    ['size', 'Size (%)', 'num', { min: 40, max: 200, step: 5 }], ['speed', 'Wave speed', 'num', { min: 0.25, max: 3, step: 0.25 }]],
  colors: [['primary', 'Name pill']],
  draw(c, s, S) {
    const st = styleById(s.fs) || STYLES[0], lt = S.t, d = S.d;
    // in over 0.8 s, out over the last 0.5 s (the preview's loop)
    const e = ease(lt / 0.8) * (d - lt < 0.5 ? Math.max(0, (d - lt) / 0.5) : 1);
    const k = clamp((+s.size || 100) / 100, 0.4, 2), Z = Math.min(S.w, (S.h * 9) / 16) * k, Hz = (Z * 16) / 9, t = lt * (+s.speed || 1);
    for (const cn of s.corner === 'all' ? ['tl', 'tr', 'bl', 'br'] : [s.corner || 'tl']) {
      // each corner draws in a 9:16 frame whose same corner sits on the canvas corner (identical to the preview on 9:16)
      c.save(); c.translate(cn[1] === 'r' ? S.w - Z : 0, cn[0] === 'b' ? S.h - Hz : 0);
      st.draw(c, Z, Hz, cn, t, e, s, lt);
      c.restore();
    }
  } };

// ── end screens ──
const IC = {
  phone: { fill: ['M6.6 10.8a15 15 0 006.6 6.6l2.2-2.2a1 1 0 011-.25 11.4 11.4 0 003.6.6 1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.25 1z'] },
  wa: { fill: ['M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7a11 11 0 01-4.3-3.8c-.3-.4-1-1.4-1-2.7s.7-1.9.9-2.2c.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.4.6-.4.4c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1.1c.2-.3.4-.2.6-.1l2 1c.3.1.5.2.5.3.1.1.1.6-.1 1.2z'] },
  mail: { stroke: ['M3 5h18v14H3z', 'M3 6l9 7 9-7'] },
  web: { stroke: ['M21 12a9 9 0 1 1-18 0a9 9 0 1 1 18 0z', 'M3 12h18M12 3c3 3.2 3 14.8 0 18M12 3c-3 3.2-3 14.8 0 18'] },
  ig: { stroke: ['M8 3h8a5 5 0 0 1 5 5v8a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5V8a5 5 0 0 1 5-5z', 'M16 12a4 4 0 1 1-8 0a4 4 0 1 1 8 0z'], fill: ['M18.5 6.7a1.2 1.2 0 1 1-2.4 0a1.2 1.2 0 1 1 2.4 0z'] },
};
const P2D = new Map();
const path2d = (d) => { if (typeof Path2D === 'undefined') return null; if (!P2D.has(d)) P2D.set(d, new Path2D(d)); return P2D.get(d); };
function icon(c, k, x, y, size, color) {
  const ic = IC[k]; if (!ic) return;
  c.save(); c.translate(x, y); c.scale(size / 24, size / 24); c.fillStyle = color; c.strokeStyle = color; c.lineWidth = 2;
  for (const d of ic.stroke || []) { const p = path2d(d); if (p) c.stroke(p); }
  for (const d of ic.fill || []) { const p = path2d(d); if (p) c.fill(p); }
  c.restore();
}
export const AR_CTA = 'احجز استشارتك المجانية';
export const DEF_CTA = 'Book your free consultation';
export const DEF_FLAGS = ['eu', 'gb', 'ca', 'de', 'au', 'fr', 'it', 'ae'];
const KEYS = ['phone', 'wa', 'mail', 'ig', 'web'];
const info = (s) => { const v = (k) => String(s[k] ?? '').trim(); return { web: v('web'), phone: v('phone'), wa: v('wa'), mail: v('mail'), ig: v('ig'), cta: v('cta') || DEF_CTA }; };

/** the preview's CSS entrances (.7 s, cubic-bezier(.2,.85,.25,1.05)) as transforms on a block; false = not shown yet */
function enter(c, an, t, d, b, dur = 0.7) {
  const p = clamp((t - d) / dur); if (p <= 0) return false;
  const q = easeCard(p), cx = b.x + b.w / 2, cy = b.y + b.h / 2;
  switch (an) {
    case 'up': c.globalAlpha *= clamp(q); c.translate(0, (1 - q) * 0.3 * b.h); break;
    case 'pop': { c.globalAlpha *= clamp(q); const k = 0.4 + 0.6 * q; c.translate(cx, cy); c.scale(k, k); c.translate(-cx, -cy); break; }
    case 'lf': c.globalAlpha *= clamp(q); c.translate(-(1 - q) * 0.4 * b.w, 0); break;
    case 'rt': c.globalAlpha *= clamp(q); c.translate((1 - q) * 0.4 * b.w, 0); break;
    case 'fade': c.globalAlpha *= clamp(q); break;
    case 'grow': c.translate(cx, cy); c.scale(Math.max(0.001, q), 1); c.translate(-cx, -cy); break;
    case 'slidel': c.translate(-(1 - q) * 1.01 * b.w, 0); break;
    case 'slider': c.translate((1 - q) * 1.01 * b.w, 0); break;
    case 'mask': c.beginPath(); c.rect(b.x, b.y - b.h, b.w * clamp(q), b.h * 3); c.clip(); break;
    default: break;
  }
  return true;
}
/** a flex column (align-items centre): blocks of { w, h, draw(x, y) }, gap g, between top and bottom (+ padding) */
function column(blocks, cx, top, bottom, g, justify = 'center') {
  const tot = blocks.reduce((a, b) => a + b.h, 0) + g * Math.max(0, blocks.length - 1);
  let y = justify === 'start' ? top : top + (bottom - top - tot) / 2;
  for (const b of blocks) { b.x = cx - b.w / 2; b.y = y; y += b.h + g; }
  return blocks;
}
function play(c, t, blocks) {
  for (const b of blocks) { if (!b.draw) continue; c.save(); if (enter(c, b.an, t, b.d || 0, b, b.dur)) b.draw(b.x, b.y, b); c.restore(); }
}
// the pieces
function textBlock(c, str, size, weight, color, an, d, { ar = false, dur, caret = 0, t = 0 } = {}) {
  const w = measure(c, str, size, weight, ar) + (caret ? caret * 1.0 : 0), h = size * 1.5;
  return { w, h, an, d, dur, draw: (x, y) => {
    text(c, str, ar ? x + w : x, y + h / 2 + (ar ? 0 : size * 0.04), { size, weight, color, align: ar ? 'right' : 'left', ar });
    if (caret && Math.floor(t / 0.4) % 2 === 0) { c.fillStyle = color; c.fillRect(x + w - caret, y + h / 2 - size * 0.45, caret, size); }
  } };
}
function rowsBlock(c, I, u, color, an, step, start, keys = KEYS) {
  const list = keys.filter((k) => I[k]), ih = 6.4 * u, gap = 2.6 * u, fs = 5.2 * u, rh = fs * 1.5, rg = 2.4 * u;
  const ws = list.map((k) => ih + gap + measure(c, I[k], fs, 600, false));
  const w = Math.max(0, ...ws), h = list.length ? list.length * rh + (list.length - 1) * rg : 0;
  return { w, h, draw: null, rows: (t, x0, y0) => {
    let d = start;
    list.forEach((k, i) => {
      d += step;
      const b = { x: x0, y: y0 + i * (rh + rg), w: ws[i], h: rh };
      c.save();
      if (enter(c, an, t, d, b)) { icon(c, k, b.x, b.y + (rh - ih) / 2, ih, color); text(c, I[k], b.x + ih + gap, b.y + rh / 2 + fs * 0.04, { size: fs, weight: 600, color, ar: false }); }
      c.restore();
    });
  } };
}
function ctaBlock(c, str, u, bg, an, d, pulseAt = 0, t = 0) {
  const fs = 5.4 * u, h = fs * 1.5 + 4.4 * u, w = measure(c, str, fs, 700, false) + 12 * u;
  return { w, h, an, d, draw: (x, y) => {
    if (pulseAt && t > pulseAt) { const k = 1 + 0.06 * (0.5 - 0.5 * Math.cos(((t - pulseAt) / 1.6) * Math.PI * 2)); c.translate(x + w / 2, y + h / 2); c.scale(k, k); c.translate(-x - w / 2, -y - h / 2); }
    c.fillStyle = bg; c.beginPath(); roundRect(c, x, y, w, h, h / 2); c.fill();
    text(c, str, x + w / 2, y + h / 2 + fs * 0.04, { size: fs, weight: 700, color: '#ffffff', align: 'center', ar: false });
  } };
}
function radial(c, W, H, at, mid) {
  const cx = W / 2, cy = H * at, rx = W * 0.7, ry = H * 0.5;
  c.save(); c.translate(cx, cy); c.scale(rx, ry);
  const g = c.createRadialGradient(0, 0, 0, 0, 0, 1); g.addColorStop(0, '#0A3A8C'); g.addColorStop(0.6, mid); g.addColorStop(1, '#00163D');
  c.fillStyle = g; c.fillRect(-cx / rx, -cy / ry, W / rx, H / ry); c.restore();
}

export const ENDS = [
  { n: 1, id: 'e1', name: 'Centred card', use: 'Logo, a short line, your contact rows and the button, on brand navy' },
  { n: 2, id: 'e2', name: 'Split panels', use: 'White top with the logo, navy bottom with the contacts. Both panels slide in' },
  { n: 3, id: 'e3', name: 'Flags along the bottom', use: 'Logo and website large, with a row of waving country flags under them' },
  { n: 4, id: 'e4', name: 'Scan the QR', use: 'A QR code for your website, with a scan line, plus the website and phone' },
  { n: 5, id: 'e5', name: 'Minimal white', use: 'The logo wipes in, the website types itself out, and the contact line sits quietly below' },
  { n: 6, id: 'e6', name: 'Arabic and English', use: 'An Arabic call to action with English beneath, then the contact rows' },
];
export const endById = (id) => ENDS.find((x) => x.id === id) || null;

/** draws one end screen: c, style, S = { w, h, t } (the whole canvas) */
function drawEnd(c, s, S) {
  const W = S.w, H = S.h, t = S.t, Z = Math.min(W, (H * 9) / 16), u = Z / 100, cx = W / 2;
  const I = info(s), navy = s.colors?.primary || NAVY, red = s.colors?.accent || RED;
  const logo = (key, w, an, d) => { const im = logoImage(key), h = im ? (w * im.height) / im.width : w * 0.3; return { w, h, an, d, draw: (x, y) => { if (im) c.drawImage(im, x, y, w, h); } }; };
  const tb = (str, ...a) => (str ? textBlock(c, str, ...a) : { w: 0, h: 0 });   // an empty line takes no room
  const v = s.v || 'e1';
  if (v === 'e1') {
    radial(c, W, H, 0.35, navy);
    const rows = rowsBlock(c, I, u, '#ffffff', 'lf', 0.12, 0.9);
    const bl = column([logo('logo-white', 53.76 * u, 'pop', 0), { w: 33.6 * u, h: 0.6 * u, an: 'grow', d: 0.5, draw: (x, y, b) => { c.fillStyle = red; c.fillRect(x, y, b.w, b.h); } }, rows, ctaBlock(c, I.cta, u, red, 'up', 1.7, 2.4, t)], cx, 8 * u, H - 8 * u, 3.4 * u);
    play(c, t, bl); rows.rows(t, rows.x, rows.y);
  } else if (v === 'e2') {
    const top = { x: 0, y: 0, w: W, h: H / 2 }, bot = { x: 0, y: H / 2, w: W, h: H - H / 2 };
    c.save(); if (enter(c, 'slidel', t, 0, top)) { c.fillStyle = '#ffffff'; c.fillRect(top.x, top.y, top.w, top.h); } c.restore();
    const bl = column([logo('logo-navy', 56.32 * u, 'fade', 0.5), tb(I.web, 6.6 * u, 700, red, 'up', 0.8)], cx, 6 * u, H / 2 - 6 * u, 3.4 * u);
    play(c, t, bl);
    c.save(); if (enter(c, 'slider', t, 0, bot)) { c.fillStyle = navy; c.fillRect(bot.x, bot.y, bot.w, bot.h); } c.restore();
    const rows = rowsBlock(c, I, u, '#ffffff', 'rt', 0.12, 0.7, ['phone', 'wa', 'mail', 'ig']);
    const b2 = column([rows, ctaBlock(c, I.cta, u, red, 'up', 1.6)], cx, H / 2 + 6 * u, H - 6 * u, 3.4 * u);
    play(c, t, b2); rows.rows(t, rows.x, rows.y);
  } else if (v === 'e3') {
    const g = c.createLinearGradient(0, 0, 0, H); g.addColorStop(0, navy); g.addColorStop(1, '#00163D'); c.fillStyle = g; c.fillRect(0, 0, W, H);
    const rows = rowsBlock(c, I, u, '#ffffff', 'up', 0.12, 0.6, ['phone', 'wa', 'mail']);
    const web = tb(I.web, 8 * u, 700, '#ffffff', 'up', 0.5);
    const bl = column([logo('logo-white', 53.76 * u, 'pop', 0), web, rows, ctaBlock(c, I.cta, u, red, 'up', 1.4)], cx, (H - (Z * 16) / 9) / 2 + 22 * u, H, 3.4 * u, 'start');
    play(c, t, bl); rows.rows(t, rows.x, rows.y);
    // the waving row along the bottom, on the same clock
    const codes = (Array.isArray(s.flags) && s.flags.filter(Boolean).length ? s.flags.filter(Boolean) : DEF_FLAGS);
    const rh = 0.22 * ((Z * 16) / 9), step = Z / 4, fw = step * 0.86, fh = fw * 0.66, span = step * codes.length, y = H - fh - rh * 0.12;
    for (let rep = 0; rep * span < W + step; rep++) codes.forEach((cd, i) => { const x = ((i * step + t * Z * 0.06) % span) - step + rep * span; if (x < W && x + fw > 0) cloth(c, cd, x, y, fw, fh, t + i, 'l', 0.06); });
  } else if (v === 'e4') {
    c.fillStyle = '#ffffff'; c.fillRect(0, 0, W, H);
    const side = 40.32 * u, q = qrMatrix('https://' + (I.web || 'theplanetcareers.com').replace(/^https?:\/\//i, ''));
    const qr = { w: side, h: side, an: 'pop', d: 0.4, draw: (x, y) => {
      c.fillStyle = '#ffffff'; c.beginPath(); roundRect(c, x, y, side, side, 4 * u); c.fill();
      c.strokeStyle = navy; c.lineWidth = u; c.beginPath(); roundRect(c, x + u / 2, y + u / 2, side - u, side - u, 3.5 * u); c.stroke();
      const inner = side - 8 * u; drawQr(c, q, x + 4 * u, y + 4 * u, inner, navy, '#ffffff', 0);
      // the scan line: up and down the inside of the frame, 1.8 s each way
      const ph = (t % 3.6) / 1.8, pp = ph <= 1 ? ph : 2 - ph, k = 0.5 - 0.5 * Math.cos(Math.PI * pp), pad = side - 2 * u;
      c.fillStyle = red + 'cc'; c.fillRect(x + u, y + u + k * (pad - 1.2 * u), pad, 1.2 * u);
    } };
    const web = tb(I.web, 6.6 * u, 700, red, 'up', 1.0);
    const scan = String(s.scan ?? 'Scan to visit').trim();
    const list = [logo('logo-navy', 47.04 * u, 'fade', 0), qr, ...(scan ? [textBlock(c, scan, 5 * u, 700, navy, 'up', 0.8)] : []), web];
    let ph = null;
    if (I.phone) { const r = rowsBlock(c, I, u, navy, 'up', 0, 1.2, ['phone']); ph = r; list.push(r); }
    const bl = column(list, cx, 8 * u, H - 8 * u, 3.4 * u);
    play(c, t, bl); if (ph) ph.rows(t, ph.x, ph.y);
  } else if (v === 'e5') {
    c.fillStyle = '#ffffff'; c.fillRect(0, 0, W, H);
    const web = tb(I.web, 7.4 * u, 700, navy, 'mask', 0.7, { dur: 1.4, caret: 0.5 * u, t });
    const line = [I.phone, I.mail, I.ig].filter(Boolean).join(' · ');
    const ln = line ? textBlock(c, line, 4.6 * u, 400, SLATE, 'fade', 1.8) : { w: 0, h: 0 };
    play(c, t, column([logo('logo-navy', 53.76 * u, 'mask', 0), web, ln], cx, 8 * u, H - 8 * u, 5 * u));
  } else {
    radial(c, W, H, 0.3, navy);
    const ar = String(s.ctaAr ?? AR_CTA).trim();
    const rows = rowsBlock(c, I, u, '#ffffff', 'rt', 0.12, 0.8);
    const bl = column([logo('logo-white', 53.76 * u, 'pop', 0), ...(ar ? [textBlock(c, ar, 8 * u, 800, '#ffffff', 'rt', 0.4, { ar: true })] : []), textBlock(c, I.cta, 5 * u, 400, '#ffffff', 'up', 0.6), rows], cx, 8 * u, H - 8 * u, 3.4 * u);
    play(c, t, bl); rows.rows(t, rows.x, rows.y);
  }
}

KINDS.endscr = { id: 'endscr', label: 'End screen',
  fields: [['v', 'Design', 'select', ENDS.map((x) => [x.id, `E${x.n} ${x.name}`])], ['web', 'Website (also the QR code)'], ['phone', 'Phone'], ['wa', 'WhatsApp'], ['mail', 'Email'], ['ig', 'Instagram'],
    ['cta', 'Button text'], ['ctaAr', 'Arabic line (Arabic and English)', 'ar'], ['scan', 'Line under the QR (Scan the QR)'], ['flags', 'Flags along the bottom (Flags along the bottom)', 'flaglist']],
  colors: [['primary', 'Navy'], ['accent', 'Button / red']],
  draw(c, s, S) { drawEnd(c, s, S); } };

// ── on the reel ──
const allItems = (p) => p.tracks.flatMap((t) => t.items.map((item) => ({ track: t, item })));
const footageEnd = (p) => { const cl = p.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items.filter((i) => i.type === 'clip')); return cl.length ? Math.max(...cl.map(itemEnd)) : 0; };
export const END_LEN = 4.5;
export const GROUPS = { flags: { label: 'Corner flags', lane: 'Corner flags' }, ends: { label: 'End screen', lane: 'End screen' } };
/** the corner flag / end screen on the reel, if any */
export const groupItem = (p, g) => allItems(p).find((x) => x.item.pcg === g)?.item || null;

function removeCmds(p, g) {
  const cmds = [], ids = allItems(p).filter((x) => x.item.pcg === g).map((x) => x.item.id);
  if (ids.length) cmds.push(ops.removeItems(ids, 'Remove ' + GROUPS[g].label.toLowerCase()));
  for (const t of p.tracks.filter((t) => t.pcg === g && t.items.every((i) => i.pcg === g))) cmds.push(ops.removeTrack(t.id, 'Remove ' + GROUPS[g].label.toLowerCase()));
  return cmds;
}
function laneAt(p, g) {
  if (g === 'ends') return p.tracks.length;   // on top of everything, the template's end card included
  const i = p.tracks.findIndex((t) => t.kind === 'caption' || t.kind === 'music' || t.kind === 'sfx');
  return i >= 0 ? i : p.tracks.length;
}
function place(ctx, g, item, label) {
  const p = ctx.project, cmds = removeCmds(p, g);
  const lane = Object.assign(createTrack('overlay', GROUPS[g].lane), { pcg: g });
  const kept = p.tracks.filter((t) => !(t.pcg === g && t.items.every((i) => i.pcg === g)));
  cmds.push(ops.addTrack(lane, Math.min(laneAt({ tracks: kept }, g), kept.length), 'Template lane'), ops.addItems([{ trackId: lane.id, item }], label));
  ctx.history.apply(ops.batch(label, cmds));
  try { window.kbbEditor?.preview?.draw?.(); } catch {}
  return item;
}
async function brandColors(ctx) {
  try { const A = await import('../auto/index.js'); const kit = await A.brandKit(ctx); const c = kit?.colors || {}; return { colors: { primary: c.primary || NAVY, accent: c.accent || c.secondary || RED }, contact: kit?.contact || {} }; } catch {}
  return { colors: { primary: NAVY, accent: RED }, contact: {} };
}

/** a corner flag in its style: whole reel, one undo step, replaces the corner flag already on it */
export function cornerFlagItem(styleId, { flag = 'eu', corner = 'tl', W, H, t0 = 0, dur, colors } = {}) {
  const st = styleById(styleId) || STYLES[0], d = trioOthers(flag);
  return createItem('pc.el', { t0, in: 0, out: +dur.toFixed(3), x: 0, y: 0, w: W, h: H, name: `Corner flag · ${st.name} · ${nameOf(flag)}`, pcg: 'flags',
    style: { k: 'cflag', anim: 'none', keep: true, dw: 100, fs: st.id, flag, corner, name: '', flag2: d[0], flag3: d[1], size: 100, speed: 1, colors: { primary: NAVY, accent: RED, ...colors } } });
}
export async function applyCornerFlag(ctx, styleId, { flag = 'eu', corner = 'tl' } = {}) {
  await loadPcAssets();
  const p = ctx.project, L = footageEnd(p) || 10, b = await brandColors(ctx);
  const item = cornerFlagItem(styleId, { flag, corner, W: p.canvas.w, H: p.canvas.h, dur: L, colors: b.colors });
  return place(ctx, 'flags', item, 'Corner flags · ' + styleById(item.style.fs).name);
}
/** an end screen: the last END_LEN s of the footage, contact details from the brand kit (only the website by default) */
export function endScreenItem(endId, { W, H, t0, dur, colors, contact = {} }) {
  const e = endById(endId) || ENDS[0], cv = (k) => String(contact[k] || '').trim();
  return createItem('pc.el', { t0: +t0.toFixed(3), in: 0, out: +dur.toFixed(3), x: 0, y: 0, w: W, h: H, name: `End screen · ${e.name}`, pcg: 'ends',
    style: { k: 'endscr', anim: 'none', keep: true, dw: 100, v: e.id, web: cv('website') || 'theplanetcareers.com', phone: cv('phone'), wa: cv('whatsapp'), mail: cv('email'), ig: cv('instagram'),
      cta: DEF_CTA, ctaAr: AR_CTA, scan: 'Scan to visit', flags: DEF_FLAGS.slice(), colors: { primary: NAVY, accent: RED, ...colors } } });
}
export async function applyEndScreen(ctx, endId) {
  await loadPcAssets();
  const p = ctx.project, L = footageEnd(p) || END_LEN, b = await brandColors(ctx), dur = Math.min(END_LEN, L);
  const item = endScreenItem(endId, { W: p.canvas.w, H: p.canvas.h, t0: Math.max(0, L - dur), dur, colors: b.colors, contact: b.contact });
  return place(ctx, 'ends', item, 'End screen · ' + endById(item.style.v).name);
}
export function removeGroup(ctx, g) {
  const cmds = removeCmds(ctx.project, g); if (!cmds.length) return 0;
  ctx.history.apply(ops.batch('Remove ' + GROUPS[g].label.toLowerCase(), cmds));
  try { window.kbbEditor?.preview?.draw?.(); } catch {}
  return cmds.length;
}

// ── hover previews: the piece over the drawn stand-in clip, through the real renderer ──
export async function flagSpec(styleId, flag, corner) {
  const H = await import('../themes/hover.js');
  const p = H.miniProject('9:16'), W = p.canvas.w, Hh = p.canvas.h, dur = 8;
  p.tracks[0].items.push(createItem('clip', { id: 'hp-cf-clip', t0: 0, in: 0, out: dur + 1, x: 0, y: 0, w: W, h: Hh, variant: 0 }));
  p.tracks[1].items.push(cornerFlagItem(styleId, { flag, corner, W, H: Hh, dur }));
  let ready = null;
  return { id: `cf:${styleId}:${flag}:${corner}`, label: styleById(styleId)?.name, aspect: '9:16', dur, prepare: () => (ready ||= loadPcAssets()), draw: (g, w, h, t) => H.drawMini(g, w, h, p, t), project: p };
}
export async function endSpec(endId) {
  const H = await import('../themes/hover.js');
  const p = H.miniProject('9:16'), W = p.canvas.w, Hh = p.canvas.h, dur = 5;
  p.tracks[0].items.push(createItem('clip', { id: 'hp-es-clip', t0: 0, in: 0, out: dur + 1, x: 0, y: 0, w: W, h: Hh, variant: 1 }));
  p.tracks[1].items.push(endScreenItem(endId, { W, H: Hh, t0: 0.4, dur: dur - 0.4, contact: { phone: '' } }));
  let ready = null;
  return { id: 'es:' + endId, label: endById(endId)?.name, aspect: '9:16', dur, prepare: () => (ready ||= loadPcAssets()), draw: (g, w, h, t) => H.drawMini(g, w, h, p, t), project: p };
}

// ── Left panel → ▦ Templates: the two groups ──
const GAL = { flag: 'eu', corner: 'tl' };
export async function galleries(box, ed, { rerender, alive } = {}) {
  const U = await import('../editor/ui.js'), Hv = await import('../themes/hover.js');
  if (alive && !alive()) return;
  const { h, select, toast } = U;
  const ctx = () => ed.context();
  const flags = h('div.lib-list.pcf-list', { dataset: { cfList: '1' } }), ends = h('div.lib-list.pcf-list', { dataset: { esList: '1' } });
  box.append(flags, ends);
  const paintFlags = () => {
    flags.replaceChildren();
    const on = groupItem(ed.project, 'flags');
    flags.append(h('h4.lib-group', 'Corner flags'),
      h('p.muted.small', 'A waving flag in a corner of your video, or in all four, for the whole reel. Choose the country and the corner, hover a style to watch it, then Apply. Click it on the timeline to change it.'));
    const cs = select(FLAG_NAMES, GAL.flag, (x) => { GAL.flag = x; paintFlags(); }); cs.dataset.cfCountry = '1';
    const cn = select(CORNERS, GAL.corner, (x) => { GAL.corner = x; paintFlags(); }); cn.dataset.cfCorner = '1';
    flags.append(U.field('Country', cs), U.field('Corner', cn));
    for (const st of STYLES) {
      const used = on?.style?.fs === st.id;
      flags.append(Hv.hoverPreview(h('div.lib-row.recipe-row.pcf-row' + (used ? '.on' : ''), { dataset: { cf: st.id }, title: st.use, tabIndex: 0 },
        h('span.lcol', h('span.lname', `F${st.n}. ${st.name}`), h('small.lmeta', st.use)),
        h('span.rbtns', h('button.btn.small.primary', { dataset: { cfApply: st.id }, title: 'Put this flag on the open reel (one undo step; replaces a corner flag already on it)', on: { click: async () => {
          try { await applyCornerFlag(ctx(), st.id, { flag: GAL.flag, corner: GAL.corner }); toast(`Corner flag: ${st.name} · ${nameOf(GAL.flag)}`, 'ok', 2600); rerender ? rerender() : paintFlags(); }
          catch (e) { toast(e.message, 'error'); }
        } } }, used ? 'Apply again' : 'Apply'))),
        Hv.lazySpec(`cf:${st.id}:${GAL.flag}:${GAL.corner}`, st.name, () => flagSpec(st.id, GAL.flag, GAL.corner), { dur: 8 })));
    }
    if (on) flags.append(h('button.btn.small', { dataset: { cfRemove: '1' }, on: { click: () => { removeGroup(ctx(), 'flags'); toast('Corner flag removed', 'ok'); rerender ? rerender() : paintFlags(); } } }, 'Remove the corner flag from this reel'));
  };
  const paintEnds = () => {
    ends.replaceChildren();
    const on = groupItem(ed.project, 'ends');
    ends.append(h('h4.lib-group', 'End screens'),
      h('p.muted.small', 'Your logo, website, contact details and button for the last 4–5 seconds of the reel. Apply one, then click it on the timeline to type your phone, WhatsApp, email and Instagram. An empty line is hidden.'));
    for (const e of ENDS) {
      const used = on?.style?.v === e.id;
      ends.append(Hv.hoverPreview(h('div.lib-row.recipe-row.pcf-row' + (used ? '.on' : ''), { dataset: { es: e.id }, title: e.use, tabIndex: 0 },
        h('span.lcol', h('span.lname', `E${e.n}. ${e.name}`), h('small.lmeta', e.use)),
        h('span.rbtns', h('button.btn.small.primary', { dataset: { esApply: e.id }, title: 'Put this end screen on the last seconds of the open reel (one undo step; replaces an end screen already on it)', on: { click: async () => {
          try { await applyEndScreen(ctx(), e.id); toast(`End screen: ${e.name}`, 'ok', 2600); rerender ? rerender() : paintEnds(); }
          catch (x) { toast(x.message, 'error'); }
        } } }, used ? 'Apply again' : 'Apply'))),
        Hv.lazySpec('es:' + e.id, e.name, () => endSpec(e.id), { dur: 5 })));
    }
    if (on) ends.append(h('button.btn.small', { dataset: { esRemove: '1' }, on: { click: () => { removeGroup(ctx(), 'ends'); toast('End screen removed', 'ok'); rerender ? rerender() : paintEnds(); } } }, 'Remove the end screen from this reel'));
  };
  paintFlags(); paintEnds();
}

// ── Inspector: the flag list editor (E3) and the group's own section ──
export function flagListEditor(cur, set, seal, h, select) {
  const wrap = h('div.pc-strip', { dataset: { pcFlags: '1' } });
  const opts = FLAG_OPTIONS.filter(([c]) => c);
  const paint = () => {
    wrap.replaceChildren();
    const list = (cur().style.flags || []).slice();
    list.forEach((code, i) => {
      const fl = select(opts, code, (x) => { const l = (cur().style.flags || []).slice(); l[i] = x; set({ flags: l }, 'End screen flag'); seal(); });
      fl.dataset.pcFlag = String(i);
      const del = h('button.icon-btn', { type: 'button', title: 'Remove this flag', on: { click: () => { const l = (cur().style.flags || []).slice(); l.splice(i, 1); set({ flags: l }, 'End screen flag'); seal(); paint(); } } }, '✕');
      wrap.append(h('div.pc-strip-row', fl, del));
    });
    if (list.length < 12) wrap.append(h('button.btn.small', { type: 'button', dataset: { pcFlagAdd: '1' }, on: { click: () => { const l = (cur().style.flags || []).slice(); l.push('eu'); set({ flags: l }, 'End screen flag'); seal(); paint(); } } }, '+ Add a flag'));
  };
  paint();
  return wrap;
}
export function groupSection(ctx, item, h) {
  const g = item.pcg; if (!GROUPS[g]) return null;
  const rm = h('button.btn.small', { type: 'button', dataset: { pcgRemove: g }, on: { click: () => { removeGroup(ctx, g); window.kbbEditor?.select?.([]); } } }, g === 'flags' ? 'Remove the corner flag' : 'Remove the end screen');
  return h('details.sec', { open: false, dataset: { pcg: g } }, h('summary', g === 'flags' ? '🌍 Corner flags' : '🌍 End screens'), h('div.sec-body',
    h('small.muted', g === 'flags' ? 'Left panel → ▦ Templates → Corner flags: Apply another style to swap it (one undo step).' : 'Left panel → ▦ Templates → End screens: Apply another design to swap it. Drag its edges on the timeline to change when it starts.'), rm));
}
