// KBB Studio · a "whole video" element the owner trims keeps the owner's length (11 Dec 2026).
// The defect: Text behind the host · whole video ran from 0 to the end of the reel and dragging its right edge did
// nothing, because followReel() refitted every whole-video element to the reel after each edit. Mutation: delete the
// released(item) line in themes/apply.js followReel() and the third and fourth checks go red.
import { fileURLToPath } from 'node:url';
const root = new URL('../app/', import.meta.url);
const A = await import(new URL('themes/apply.js', root));
const P = await import(new URL('core/project.js', root));
let bad = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) bad++; };
const vid = P.createItem('clip', { t0: 0, in: 0, out: 18.5 });
const tb = P.createItem('theme.el', { t0: 0, in: 0, out: 18.5, auto: 'theme', name: '🔤 Text behind the host · whole video · Work abroad', style: { el: 'tbehind', whole: 'span' } });
const p = { tracks: [{ kind: 'video', items: [vid] }, { kind: 'overlay', theme: true, items: [tb] }] };
A.followReel(p); ok(P.itemEnd(tb) === 18.5 && tb.style.whole === 'span', 'an untouched whole-video element spans the reel');
vid.out = 15; A.followReel(p); ok(P.itemEnd(tb) === 15, 'it follows when the reel gets shorter');
tb.out = 6; A.followReel(p); ok(P.itemEnd(tb) === 6 && !tb.style.whole && !/whole video/.test(tb.name), 'trimmed by hand, it keeps 6 s and lets go of "whole video"');
vid.out = 12; A.followReel(p); ok(P.itemEnd(tb) === 6, 'a later reel edit leaves the owner\'s length alone');
const mv = P.createItem('theme.el', { t0: 0, in: 0, out: 12, auto: 'theme', name: 'x · whole video · y', style: { el: 'tbehind', whole: 'span' } });
p.tracks[1].items.push(mv); A.followReel(p); mv.t0 = 3; A.followReel(p); ok(mv.t0 === 3, 'moved by hand, it stays where it was put');
console.log(bad ? `${bad} FAILED` : 'ALL PASS'); process.exit(bad ? 1 : 0);
