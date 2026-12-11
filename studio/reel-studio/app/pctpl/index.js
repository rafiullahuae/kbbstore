// KBB Studio · PLANET CAREERS VIDEO TEMPLATES — 13 overlay packages for a filmed talking-head reel (Dec 2026).
//
// Left panel → ▦ Templates → "Planet Careers video templates": hover a row and it plays, "Apply" puts the template
// on the open reel in ONE undo step:
//   · every piece becomes an ordinary 'pc.el' item on its own "Template" lanes (move, trim, delete, undo, save), timed
//     to the reel's length (the opening keeps its pace, the middle stretches, the end card goes after the last clip);
//   · captions: a reel that already has captions gets the template's caption look; one without gets the sample lines
//     (editable, deletable) until Auto captions writes the real ones;
//   · Q&A podcast stacks the first two clips (top / bottom) and moves the rest up; with one clip it stays full screen;
//   · applying another template replaces this one (and puts a split back); "Remove template" takes it all off.
// Inspector (select any piece): its words in English and Arabic, names, flags (the 33 bundled + Europe), dates, list
// items, side-strip phrases with a flag each, speed, colours — and for the whole template: one country, brand colours.
import { registerInspectorSection } from '../core/modules.js';
import { h, field, select } from '../editor/ui.js';
import { ops } from '../core/history.js';
import { createItem, createTrack, itemEnd, findItem } from '../core/project.js';
import { KINDS, CAP_VARIANTS, NAVY, RED, loadPcAssets } from './draw.js';
import { TEMPLATES, templateById, buildTemplate, COUNTRIES, FLAG_OPTIONS, END_SECS } from './templates.js';
import { PC_CTA } from '../auto/recipes/recipes.js';
import * as F from './flags.js';   // corner flags and end screens (v1.5.0): their kinds, gallery groups and inspector bits

export { TEMPLATES, templateById, buildTemplate, KINDS, loadPcAssets };

const redraw = () => { try { window.kbbEditor?.preview?.draw?.(); } catch {} };
const allItems = (p) => p.tracks.flatMap((t) => t.items.map((item) => ({ track: t, item })));
const clipsOf = (p) => p.tracks.filter((t) => t.kind === 'video').flatMap((t) => t.items.filter((i) => i.type === 'clip').map((item) => ({ track: t, item }))).sort((a, b) => a.item.t0 - b.item.t0);
const clone = (x) => JSON.parse(JSON.stringify(x));

/** the template on a project, if any */
export const appliedTemplate = (p) => (p?.pcTemplate && templateById(p.pcTemplate)) || null;

// the caption look each template gives REAL captions (captions/styles.js ids + overrides in Planet Careers' colours)
const CAP_LOOK = {
  news: { id: 'news', color: '#0b1f44', bg: { type: 'bar', color: '#ffffff', opacity: 1, radius: 0, pad: 24 }, accent: RED, active: RED },
  pill: { id: 'soft-beauty', color: NAVY, active: RED, bg: { type: 'pill', color: '#ffffff', opacity: 0.94, radius: 40, pad: 22 } },
  box: { id: 'word-box', activeBg: '#ffd23f' },
  mark: { id: 'marker', color: '#ffffff', bg: { type: 'marker', color: RED, opacity: 0.8, radius: 6, pad: 10 } },
  kara: { id: 'karaoke', active: '#4fd1ff' },
  min: { id: 'minimal' },
  out: { id: 'bold-outline', active: '#ff5a5a' },
  ar: { id: 'bilingual' },
  def: { id: 'word-color', active: '#ffd23f' },
};
export const captionLookFor = (tpl) => CAP_LOOK[tpl.els.find((e) => e.k === 'cap')?.st.v] || null;

/** the commands that take a template off (items, its lanes, a podcast split), applied to `v` as well so the caller
 *  can plan on the result */
function removeCommands(p, v) {
  const cmds = [], ids = allItems(p).filter((x) => x.item.pct).map((x) => x.item.id);
  if (ids.length) cmds.push(ops.removeItems(ids, 'Remove template'));
  for (const t of v.tracks) t.items = t.items.filter((i) => !i.pct);
  for (const t of p.tracks.filter((t) => t.pct && t.items.every((i) => i.pct))) { cmds.push(ops.removeTrack(t.id, 'Remove template')); }
  v.tracks = v.tracks.filter((t) => !(t.pct && t.items.length === 0));
  // a podcast split: every clip it moved goes back to its own track, time and box
  const moved = allItems(p).filter((x) => x.item.pcSplit);
  if (moved.length) {
    cmds.push(ops.moveItems(moved.map((x) => ({ id: x.item.id, trackId: x.item.pcSplit.trackId, t0: x.item.pcSplit.t0 })), 'Undo split'));
    cmds.push(ops.setItems(moved.map((x) => ({ id: x.item.id, props: { x: x.item.pcSplit.x, y: x.item.pcSplit.y, w: x.item.pcSplit.w, h: x.item.pcSplit.h, pcSplit: null } })), 'Undo split'));
    for (const x of moved) {
      const hit = findItem(v, x.item.id); if (!hit) continue;
      const it = hit.item, o = x.item.pcSplit;
      hit.track.items = hit.track.items.filter((i) => i.id !== it.id);
      Object.assign(it, { x: o.x, y: o.y, w: o.w, h: o.h, t0: o.t0, pcSplit: null });
      (v.tracks.find((t) => t.id === o.trackId) || hit.track).items.push(it);
    }
    // the split's own video lane, once empty
    for (const t of p.tracks.filter((t) => t.pctSplit)) { cmds.push(ops.removeTrack(t.id, 'Undo split')); v.tracks = v.tracks.filter((x) => x.id !== t.id); }
  }
  return cmds;
}

/** Q&A podcast: the first two clips stacked (top / bottom, from the same moment), the clips after them moved up */
function splitCommands(v) {
  const cl = clipsOf(v);
  if (cl.length < 2) return { cmds: [], note: 'Q&A podcast: add a second clip and apply again for the two-camera split (one clip plays full screen).' };
  const W = v.canvas.w, H = v.canvas.h, [A, B] = cl;
  const dA = itemEnd(A.item) - A.item.t0, dB = itemEnd(B.item) - B.item.t0, endB = itemEnd(B.item);
  const rest = cl.slice(2).filter((x) => x.item.t0 >= endB - 0.01);
  const shift = Math.max(0, endB - (A.item.t0 + Math.max(dA, dB)));
  const lane = Object.assign(createTrack('video', 'Camera 2'), { pct: true, pctSplit: true });
  const idx = v.tracks.indexOf(A.track) + 1;
  const keep = (x) => ({ trackId: x.track.id, t0: x.item.t0, x: x.item.x, y: x.item.y, w: x.item.w, h: x.item.h });
  const cmds = [ops.addTrack(lane, idx, 'Camera 2'),
    ops.moveItems([{ id: B.item.id, trackId: lane.id, t0: A.item.t0 }, ...rest.map((x) => ({ id: x.item.id, t0: +(x.item.t0 - shift).toFixed(4) }))], 'Split screen'),
    ops.setItems([{ id: A.item.id, props: { x: 0, y: 0, w: W, h: H / 2, pcSplit: keep(A) } }, { id: B.item.id, props: { x: 0, y: H / 2, w: W, h: H / 2, pcSplit: keep(B) } },
      ...rest.map((x) => ({ id: x.item.id, props: { pcSplit: keep(x) } }))], 'Split screen')];
  // the same on the plan
  const vl = { ...lane, items: [] }; v.tracks.splice(idx, 0, vl);
  B.track.items = B.track.items.filter((i) => i !== B.item); Object.assign(B.item, { t0: A.item.t0, x: 0, y: H / 2, w: W, h: H / 2 }); vl.items.push(B.item);
  Object.assign(A.item, { x: 0, y: 0, w: W, h: H / 2 });
  for (const x of rest) x.item.t0 = +(x.item.t0 - shift).toFixed(4);
  return { cmds, note: '' };
}

/** the brand colours: the open company's kit (Planet Careers: navy #002768, red #BE0B32) */
async function brandOf(ctx) {
  try { const A = await import('../auto/index.js'); const kit = await A.brandKit(ctx); const c = kit?.colors || {}; if (c.primary) return { primary: c.primary, accent: c.accent || c.secondary || RED }; } catch {}
  return { primary: NAVY, accent: RED };
}

/** put template `id` on the open reel: one undo step. Returns { items, note } */
export async function applyTemplate(ctx, id, { today = new Date(), brand = null } = {}) {
  const tpl = templateById(id); if (!tpl) throw new Error('No such template');
  await loadPcAssets();
  const p = ctx.project, v = clone(p), cmds = removeCommands(p, v);
  let note = '';
  if (tpl.split) { const s = splitCommands(v); cmds.push(...s.cmds); note = s.note; }
  const cl = clipsOf(v), L = cl.length ? Math.max(...cl.map((x) => itemEnd(x.item))) : tpl.end;
  const hasCaps = !!p.captions?.words?.length;
  const built = buildTemplate(tpl, { W: p.canvas.w, H: p.canvas.h, L, brand: brand || await brandOf(ctx), today, captions: !hasCaps });
  // lanes: drawing order kept (a piece never lands under one placed before it at the same time)
  const lanes = [], placed = [];
  for (const b of built.filter((x) => x.lane === 'main')) {
    const a0 = b.item.t0, a1 = itemEnd(b.item);
    const min = Math.max(-1, ...placed.filter((x) => x.t0 < a1 && x.t1 > a0).map((x) => x.lane)) + 1;
    let li = min; while (lanes[li] && lanes[li].some((x) => x.t0 < a1 && x.t1 > a0)) li++;
    (lanes[li] ||= []).push({ t0: a0, t1: a1, item: b.item }); placed.push({ t0: a0, t1: a1, lane: li });
  }
  const capAt = v.tracks.findIndex((t) => t.kind === 'caption'), at = capAt >= 0 ? capAt : v.tracks.findIndex((t) => t.kind === 'music' || t.kind === 'sfx');
  let ins = at >= 0 ? at : v.tracks.length;
  const add = [];
  const lane = (kind, name, list) => { if (!list.length) return; const t = Object.assign(createTrack(kind, name), { pct: true }); cmds.push(ops.addTrack(t, ins++, 'Template lane')); for (const it of list) add.push({ trackId: t.id, item: it }); };
  lanes.forEach((l, i) => lane('overlay', lanes.length > 1 ? `Template ${i + 1}` : 'Template', l.map((x) => x.item)));
  lane('text', 'Template captions', built.filter((x) => x.lane === 'cap').map((x) => x.item));
  ins++;   // the end card and the sweeps over the captions
  lane('overlay', 'Template end', built.filter((x) => x.lane === 'top').map((x) => x.item));
  if (add.length) cmds.push(ops.addItems(add, 'Template'));
  if (hasCaps) {
    const look = captionLookFor(tpl);
    if (look) { try { const C = await import('../captions/commands.js'); cmds.push(C.setStyle(look, true, p.canvas)); } catch (e) { console.warn('[pctpl] caption look', e.message); } }
  }
  cmds.push(ops.setProject({ pcTemplate: tpl.id }, 'Template'));
  ctx.history.apply(ops.batch('Template · ' + tpl.name, cmds));
  redraw();
  return { items: add.length, note, length: L + END_SECS };
}

/** take the template off the reel (one undo step) */
export function removeTemplate(ctx) {
  const p = ctx.project, cmds = removeCommands(p, clone(p));
  if (!cmds.length && !p.pcTemplate) return 0;
  cmds.push(ops.setProject({ pcTemplate: null }, 'Template'));
  ctx.history.apply(ops.batch('Remove template', cmds));
  redraw();
  return cmds.length;
}

// ── hover preview: the template over the drawn stand-in clip, through the real renderer (preview = export) ──
export async function templateSpec(id) {
  const tpl = templateById(id); if (!tpl) return null;
  const H = await import('../themes/hover.js');
  const p = H.miniProject('9:16'), W = p.canvas.w, Hh = p.canvas.h, L = tpl.end, dur = +(L + 1.6).toFixed(2);
  const clip = (variant, box) => createItem('clip', { id: 'hp-pc-' + variant, t0: 0, in: 0, out: dur + 1, x: 0, y: 0, w: W, h: Hh, variant, ...box });
  if (tpl.split) p.tracks[0].items.push(clip(0, { h: Hh / 2 }), clip(1, { y: Hh / 2, h: Hh / 2 }));
  else p.tracks[0].items.push(clip(0));
  const built = buildTemplate(tpl, { W, H: Hh, L, captions: true });
  const top = { id: 'hp-top', kind: 'overlay', items: [] }; p.tracks.push(top);
  for (const b of built) (b.lane === 'top' ? top : b.lane === 'cap' ? p.tracks[2] : p.tracks[1]).items.push(b.item);
  let ready = null;
  return { id: 'pct:' + id, label: tpl.name, aspect: '9:16', dur, prepare: () => (ready ||= loadPcAssets()), draw: (g, w, h, t) => H.drawMini(g, w, h, p, t), project: p };
}

// ── the inspector ──
const COLOR_RE = /^#[0-9a-f]{6}$/i;
function hex(c, d = '#ffffff') {
  if (!c) return d;
  if (COLOR_RE.test(c)) return c;
  if (/^#[0-9a-f]{3}$/i.test(c)) return '#' + c.slice(1).split('').map((x) => x + x).join('');
  const m = /rgba?\((\d+),\s*(\d+),\s*(\d+)/.exec(c);
  return m ? '#' + [m[1], m[2], m[3]].map((x) => (+x).toString(16).padStart(2, '0')).join('') : d;
}
const COUNTRY_OPTS = COUNTRIES.map(([c, n]) => [c, n]);

function inspector(ctx, item) {
  const id = item.id, cur = () => findItem(ctx.project, id)?.item || item;
  // nothing changes, nothing is applied: a field's own 'change' on blur (the inspector rebuilding under it) is a no-op
  const set = (patch, label = 'Template text') => { const it = cur(); if (Object.keys(patch).every((k) => JSON.stringify(it.style?.[k]) === JSON.stringify(patch[k]))) return; ctx.history.apply(ops.setItems([{ id, props: { style: { ...clone(it.style), ...patch } } }], label)); redraw(); };
  const seal = () => ctx.history.seal();
  const stop = (el) => { el.addEventListener('keydown', (e) => e.stopPropagation()); return el; };
  const s = item.style || {}, K = KINDS[s.k] || { fields: [] };
  const kids = [];
  if (s.k === 'end') {
    // Planet Careers' own calls to action, English with its Arabic (auto/recipes/recipes.js)
    const pick = select([['', '— pick a Planet Careers call to action —'], ...PC_CTA.cta.map((c, i) => [String(i), `${c} · ${PC_CTA.ctaAr[i]}`])], '', (x) => { if (x === '') return; set({ cta: PC_CTA.cta[+x], ctaAr: PC_CTA.ctaAr[+x] }, 'End card call to action'); seal(); window.kbbEditor?.inspector?.render?.(true); });
    pick.dataset.pcCta = '1'; kids.push(field('Ready-made', pick));
  }
  const fields = [...(s.country !== undefined ? [['country', 'Country (sets the name in English and Arabic)', 'country']] : []), ...(K.fields || [])];
  for (const [key, label, type = 'text', opt] of fields) {
    const v = s[key];
    let el;
    if (type === 'text' || type === 'ar') {
      el = stop(h('input', { type: 'text', value: v ?? '', dir: type === 'ar' ? 'rtl' : 'auto', dataset: { pcf: key } }));
      el.addEventListener('input', () => set({ [key]: el.value })); el.addEventListener('change', seal);
    } else if (type === 'area' || type === 'lines') {
      el = stop(h('textarea', { rows: type === 'lines' ? Math.max(2, (v || []).length) : 2, dir: 'auto', dataset: { pcf: key } }));
      el.value = type === 'lines' ? (v || []).join('\n') : (v ?? '');
      el.addEventListener('input', () => set({ [key]: type === 'lines' ? el.value.split('\n') : el.value })); el.addEventListener('change', seal);
    } else if (type === 'flag') {
      el = select(FLAG_OPTIONS, v || '', (x) => { set({ [key]: x }, 'Template flag'); seal(); }); el.dataset.pcf = key;
    } else if (type === 'country') {
      el = select(COUNTRY_OPTS, v || '', (x) => { const c = COUNTRIES.find((r) => r[0] === x); set({ country: x, lines: [c[1].toUpperCase()], ar: c[2] }, 'Template country'); seal(); }); el.dataset.pcf = key;
    } else if (type === 'select') {
      el = select(opt, v ?? opt[0][0], (x) => { set({ [key]: x }, 'Template option'); seal(); }); el.dataset.pcf = key;
    } else if (type === 'num') {
      el = stop(h('input', { type: 'number', min: opt?.min, max: opt?.max, step: opt?.step || 1, value: v ?? '', dataset: { pcf: key } }));
      el.addEventListener('change', () => { const n = +el.value; if (Number.isFinite(n)) { set({ [key]: Math.max(opt?.min ?? -1e9, Math.min(opt?.max ?? 1e9, n)) }, 'Template number'); seal(); } });
    } else if (type === 'datetime' || type === 'date') {
      el = stop(h('input', { type: type === 'date' ? 'date' : 'datetime-local', step: 1, value: v || '', dataset: { pcf: key } }));
      el.addEventListener('change', () => { set({ [key]: el.value }, 'Template date'); seal(); });
    } else if (type === 'check') {
      el = h('input', { type: 'checkbox', checked: !!v, dataset: { pcf: key } });
      el.addEventListener('change', () => { set({ [key]: el.checked }, 'Template option'); seal(); });
    } else if (type === 'flaglist') {
      el = F.flagListEditor(cur, set, seal, h, select); kids.push(h('div.pc-strip-l', h('span.lbl', label), el)); continue;
    } else if (type === 'strip') {
      el = stripEditor(cur, set, seal); kids.push(h('div.pc-strip-l', h('span.lbl', label), el)); continue;
    }
    kids.push(field(label, el));
  }
  // colours: the brand pair on every piece, and the piece's own
  const colRow = (label, val, onPick, key) => { const el = h('input', { type: 'color', value: hex(val), dataset: { pcc: key } }); el.addEventListener('input', () => onPick(el.value)); el.addEventListener('change', seal); return field(label, el); };
  for (const [key, label] of K.colors || []) kids.push(colRow(label, s.colors?.[key] || (key === 'primary' ? NAVY : RED), (c) => set({ colors: { ...(cur().style.colors || {}), [key]: c } }, 'Template colour'), key));
  for (const [key, label, d] of K.styleColors || []) kids.push(colRow(label, s[key] ?? (s.k === 'cap' && key === 'hi' ? CAP_VARIANTS[s.v || 'def']?.hi : d), (c) => set({ [key]: c }, 'Template colour'), key));
  kids.push(h('small.muted', item.pcg ? 'Position, size, timing and fades are below; drag it on the timeline like any clip.' : 'Sample words: replace them with your own. Position, size, timing and fades are below; drag it on the timeline like any clip.'));
  const box = h('details.sec', { open: true, dataset: { pcInsp: id } }, h('summary', `▦ ${K.label || 'Template element'}`), h('div.sec-body', kids));
  return h('div', box, templateSection(ctx, item), F.groupSection(ctx, item, h));
}

/** side strip: one row per phrase (words + its flag), add / remove */
function stripEditor(cur, set, seal) {
  const wrap = h('div.pc-strip', { dataset: { pcStrip: '1' } });
  const paint = () => {
    wrap.replaceChildren();
    const items = clone(cur().style.items || []);
    items.forEach((it, i) => {
      const inp = h('input', { type: 'text', value: it.text || '', maxLength: 40, dir: 'auto', dataset: { pcPhrase: String(i) } });
      inp.addEventListener('keydown', (e) => e.stopPropagation());
      inp.addEventListener('input', () => { const list = clone(cur().style.items || []); list[i] = { ...list[i], text: inp.value }; set({ items: list }, 'Strip phrase'); });
      inp.addEventListener('change', seal);
      const fl = select(FLAG_OPTIONS, it.flag || '', (x) => { const list = clone(cur().style.items || []); list[i] = { ...list[i], flag: x }; set({ items: list }, 'Strip flag'); seal(); });
      fl.dataset.pcPhraseFlag = String(i);
      const del = h('button.icon-btn', { type: 'button', title: 'Remove this phrase', on: { click: () => { const list = clone(cur().style.items || []); list.splice(i, 1); set({ items: list }, 'Strip phrase'); seal(); paint(); } } }, '✕');
      wrap.append(h('div.pc-strip-row', inp, fl, del));
    });
    if (items.length < 8) wrap.append(h('button.btn.small', { type: 'button', dataset: { pcAdd: '1' }, on: { click: () => { const list = clone(cur().style.items || []); list.push({ text: 'Your words', flag: 'eu' }); set({ items: list }, 'Strip phrase'); seal(); paint(); } } }, '+ Add a phrase'));
  };
  paint();
  return wrap;
}

/** the whole template: one country for every flag, the brand colours, remove */
function templateSection(ctx, item) {
  const tpl = templateById(item.pct); if (!tpl) return null;
  const mine = () => allItems(ctx.project).filter((x) => x.item.pct === tpl.id).map((x) => x.item);
  const flags = mine().map((i) => i.style?.flag || i.style?.country).filter(Boolean);
  const cur = flags.find((f) => f !== 'eu') || '';
  const country = select([['', '— keep each piece’s own —'], ...COUNTRY_OPTS], cur, (x) => {
    if (!x) return;
    const c = COUNTRIES.find((r) => r[0] === x);
    const list = mine().filter((i) => i.style?.flag || i.style?.country).map((i) => {
      const st = { ...clone(i.style) };
      if (st.flag && st.flag !== 'eu') st.flag = x;
      if (st.country) Object.assign(st, { country: x, lines: [c[1].toUpperCase()], ar: c[2] });
      return { id: i.id, props: { style: st } };
    });
    if (list.length) { ctx.history.apply(ops.setItems(list, 'Template country')); ctx.history.seal(); redraw(); }
  });
  country.dataset.pcCountry = '1';
  const first = mine()[0]?.style?.colors || {};
  const brand = (key, label) => { const el = h('input', { type: 'color', value: hex(first[key], key === 'primary' ? NAVY : RED), dataset: { pcBrand: key } });
    el.addEventListener('input', () => { ctx.history.apply(ops.setItems(mine().map((i) => ({ id: i.id, props: { style: { ...clone(i.style), colors: { ...(i.style.colors || {}), [key]: el.value } } } })), 'Template colours')); redraw(); });
    el.addEventListener('change', () => ctx.history.seal()); return field(label, el); };
  const rm = h('button.btn.small', { type: 'button', dataset: { pcRemove: '1' }, on: { click: () => { removeTemplate(ctx); window.kbbEditor?.select?.([]); } } }, 'Remove template');
  return h('details.sec', { open: false, dataset: { pcTpl: tpl.id } }, h('summary', `🌍 ${tpl.name} (whole template)`), h('div.sec-body',
    field('Country (every flag)', country), brand('primary', 'Brand colour'), brand('accent', 'Accent colour'),
    h('small.muted', 'Applying another template (Left panel → Templates) replaces this one.'), rm));
}

registerInspectorSection({ id: 'pc-template', when: (item) => item.type === 'pc.el', render: (ctx, item) => inspector(ctx, item) });

// rows for the gallery (Left panel → Templates)
export const galleryRows = () => TEMPLATES.map((t) => ({ id: t.id, n: t.n, name: t.name, ar: t.ar, use: t.use, meta: [t.ar, ...t.tags].join(' · ') }));
