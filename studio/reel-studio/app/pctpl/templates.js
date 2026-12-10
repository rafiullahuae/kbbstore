// KBB Studio · PLANET CAREERS VIDEO TEMPLATES — the 13 approved templates as data (owner-approved preview,
// Dec 2026: "okay give me patch"), and the one function that turns a template into timeline items for a reel.
//
// Each element: E(start s, end s, kind, entrance, box, style). Times are the preview's 10 s loop (the end card starts at
// `end`); boxes are in frame units (the 9:16 phone is 100 wide, 177.8 high). buildTemplate() scales the times to the
// reel's length (the opening keeps its own pace, the middle stretches, the end card goes after the last clip) and the
// boxes to the canvas. Every word is a placeholder the owner edits in the inspector; nothing here is a real client.
import { createItem } from '../core/project.js';
import { NAVY, RED, GREEN, GOLD, KINDS } from './draw.js';
import { PC_CTA } from '../auto/recipes/recipes.js';

export const COUNTRIES = [['gb', 'United Kingdom', 'المملكة المتحدة'], ['ca', 'Canada', 'كندا'], ['au', 'Australia', 'أستراليا'], ['nz', 'New Zealand', 'نيوزيلندا'], ['us', 'United States', 'الولايات المتحدة'], ['ie', 'Ireland', 'أيرلندا'], ['de', 'Germany', 'ألمانيا'], ['fr', 'France', 'فرنسا'], ['nl', 'Netherlands', 'هولندا'], ['it', 'Italy', 'إيطاليا'], ['es', 'Spain', 'إسبانيا'], ['pt', 'Portugal', 'البرتغال'], ['pl', 'Poland', 'بولندا'], ['mt', 'Malta', 'مالطا'], ['hu', 'Hungary', 'المجر'], ['cz', 'Czechia', 'التشيك'], ['lt', 'Lithuania', 'ليتوانيا'], ['lv', 'Latvia', 'لاتفيا'], ['se', 'Sweden', 'السويد'], ['fi', 'Finland', 'فنلندا'], ['dk', 'Denmark', 'الدنمارك'], ['at', 'Austria', 'النمسا'], ['be', 'Belgium', 'بلجيكا'], ['cy', 'Cyprus', 'قبرص'], ['gr', 'Greece', 'اليونان'], ['ch', 'Switzerland', 'سويسرا'], ['ae', 'United Arab Emirates', 'الإمارات العربية المتحدة'], ['jp', 'Japan', 'اليابان'], ['kr', 'South Korea', 'كوريا الجنوبية'], ['sg', 'Singapore', 'سنغافورة'], ['my', 'Malaysia', 'ماليزيا'], ['tr', 'Türkiye', 'تركيا'], ['ee', 'Estonia', 'إستونيا']];
export const FLAG_OPTIONS = [['', 'No flag'], ['eu', 'Europe (EU)'], ...COUNTRIES.map(([c, n]) => [c, n])];

// the end cards speak Planet Careers' own calls to action (auto/recipes/recipes.js PC_CTA, English + Arabic)
const [BOOK, DM, CALL] = PC_CTA.cta;
const ctaArFor = (en) => PC_CTA.ctaAr[PC_CTA.cta.indexOf(en)] || PC_CTA.ctaAr[0];
const E = (s, e, k, anim, box, st = {}) => ({ s, e, k, anim, box, st });
const FW = (y, h) => ({ fw: [y, h] });
const CAPBOX = { news: [0, 125, 78, 26], pill: [10, 122, 80, 27.3] };
const cap = (s, e, v, text, sub) => E(s, e, 'cap', 'up', CAPBOX[v] || [7, 117, 86, 32.3], { v, text, ...(sub ? { sub } : {}) });
const end = (s, st) => E(s, 'END', 'end', st.look === 'white' ? 'fade' : 'zoom', 'full', { keep: true, lang: 'en', look: 'navy', barcode: false, cta: '', ctaAr: ctaArFor(st.cta), sub: '', ...st });
const sweep = (s, e, st) => E(s, e, 'sweep', 'none', 'full', { keep: true, ...st });

export const TEMPLATES = [
  { n: 1, id: 'pc-newsroom', name: 'Newsroom brief', ar: 'نشرة الأخبار', use: 'Visa news and rule changes, told by a consultant', tags: ['News captions', 'Bar wipe'], end: 8.7, els: [
    E(0, 8.6, 'bug', 'lf', [5, 8.9, 40, 8.3], { text: 'VISA UPDATE' }),
    E(0.4, 3.6, 'headline', 'up', [6, 23.1, 88, 19], { lines: ['UK student visa:', '*3 things to know*'], size: 9, lh: 1.02, accent: GOLD }),
    E(3.8, 7.6, 'lower3', 'lf', [5, 105.6, 80, 18.8], { name: 'Sara Ahmed', role: 'Senior Visa Consultant · Planet Careers' }),
    E(0, 8.6, 'ticker', 'fade', FW(165.4, 12.4), { label: 'UPDATE', text: 'New intake dates announced · Book a free consultation · Study · Work · Visit visas ·', speed: 9 }),
    cap(3.7, 5.6, 'news', 'First, check your *course start date*'), cap(5.7, 7.6, 'news', 'Then book your *visa appointment* early'), cap(7.7, 8.5, 'news', 'We can help with *every step*'),
    sweep(8.3, 9.0, { color: RED }), end(8.7, { cta: BOOK, sub: CALL })] },
  { n: 2, id: 'pc-passport', name: 'Passport journey', ar: 'رحلة الجواز', use: 'Study-visa process from offer letter to visa', tags: ['Pill captions', 'Stamps'], end: 8.8, els: [
    E(0.3, 3.4, 'passport', 'pop', [20, 17.8, 60, 46], { title: 'PASSPORT', sub: 'STUDY IN THE UK' }),
    E(3.4, 8.4, 'route', 'wipe', [6, 10.7, 88, 10.7], { from: 'DXB', to: 'LHR', flag: 'gb' }),
    ...['OFFER LETTER', 'CAS NUMBER', 'VISA ✓'].map((t, i) => E(3.7 + i * 1.4, 8.4, 'stamp', 'stamp', [i % 2 ? 62 : 6, 1.778 * (17 + i * 15), 24, 24], { text: t, color: i === 2 ? GREEN : RED, rot0: -9 })),
    cap(3.6, 5.9, 'pill', 'Step one: your *offer letter*'), cap(6.0, 8.4, 'pill', 'Then the *CAS*, then your *visa*'),
    sweep(8.4, 9.1, { color: '#0b2a63' }), end(8.8, { cta: DM, sub: 'Study · Work · Visit' })] },
  { n: 3, id: 'pc-boarding', name: 'Boarding pass hook', ar: 'بطاقة الصعود', use: 'Opening hook for a destination or intake', tags: ['Word-box captions', 'Plane fly-by'], end: 8.7, els: [
    E(0.2, 3.6, 'boarding', 'flip', [7, 21.3, 86, 62.6], { from: 'DXB', fromCity: 'Dubai', to: 'YYZ', toCity: 'Toronto', flag: 'ca', passenger: 'YOU', visa: 'Study', gate: 'Sept intake', seat: 'Reserved' }),
    E(3.5, 4.3, 'sweep', 'none', 'frame', { keep: true, glyph: 'plane', gy: 79.1 }),
    E(4.0, 8.6, 'chip', 'rt', [45, 8.9, 50, 10.2], { text: 'DXB → YYZ', flag: 'ca', align: 'right' }),
    cap(3.9, 5.3, 'box', 'Study in *Canada*'), cap(5.4, 7.0, 'box', 'Apply for the *September* intake'), cap(7.1, 8.6, 'box', 'We do the *paperwork*'),
    end(8.7, { cta: 'Your seat is waiting', sub: BOOK, barcode: true })] },
  { n: 4, id: 'pc-steps', name: 'Step tracker', ar: 'متتبع الخطوات', use: 'Any "N steps to…" explainer', tags: ['Marker captions', 'Progress rail'], end: 8.7, els: [
    E(0.2, 2.4, 'headline', 'none', [6, 34.5, 88, 58.8], { lines: ['5 steps', 'to your', '*study visa*'], sizes: [11, 11, 13], step: 19.6, stagger: 0.35, lineAnim: 'slam', accent: GOLD, shadow: false }),
    E(2.4, 8.6, 'rail', 'lf', [4, 32, 10.2, 59.4], { count: 5 }),
    ...['Choose a course', 'Get your offer', 'Show funds', 'Book biometrics', 'Get your visa'].map((t, i) => E(2.6 + i * 1.2, 3.8 + i * 1.2, 'step', 'fade', [13, 1.778 * (18 + i * 9.6), 80, 7.6], { num: String(i + 1), text: t })),
    cap(2.5, 5.0, 'mark', 'Start with the *right course*'), cap(5.1, 7.4, 'mark', 'Your bank statement must *match*'), cap(7.5, 8.6, 'mark', 'Then the *visa* lands'),
    end(8.7, { cta: BOOK, sub: CALL })] },
  { n: 5, id: 'pc-myth', name: 'Myth or fact', ar: 'خرافة أم حقيقة', use: 'Busting common visa myths, one per clip', tags: ['Outline captions', 'Stamp hits'], end: 8.6, els: [
    E(0.2, 2.3, 'mof', 'pop', [6, 42.7, 88, 16.5], { a: 'MYTH', mid: 'or', b: 'FACT?' }),
    E(2.4, 5.1, 'claim', 'lf', [6, 24.9, 88, 22], { mark: 'x', text: '"You need a job offer to move abroad."', color: RED }),
    E(3.0, 5.1, 'rstamp', 'stamp', [56, 52, 36, 18], { text: 'MYTH', color: RED, size: 9, rot0: -9 }),
    E(5.3, 8.4, 'claim', 'rt', [6, 24.9, 88, 22], { mark: 'check', text: 'Study and some skilled routes don\'t need one.', color: GREEN }),
    E(5.9, 8.4, 'rstamp', 'stamp', [56, 55.5, 36, 18], { text: 'FACT', color: GREEN, size: 9, rot0: -9 }),
    cap(2.4, 5.1, 'out', 'Heard this *one*?'), cap(5.3, 8.4, 'out', 'Here is the *truth*'),
    end(8.6, { cta: 'Ask us your question', sub: DM })] },
  { n: 6, id: 'pc-checklist', name: 'Document checklist', ar: 'قائمة المستندات', use: 'What to prepare before applying', tags: ['Minimal captions', 'Ticks'], end: 8.7, els: [
    E(0.2, 8.6, 'tag', 'dn', [6, 8.9, 70, 11.2], { text: 'Documents you need', size: 5.6, bg: RED, padX: 4, padY: 1.4, radius: 2 }),
    E(0.9, 8.6, 'checklist', 'rt', [43, 26.7, 52, 50.8], { items: ['Passport', 'Bank statement', 'Offer letter', 'Language test', 'Photos'] }),
    cap(1.6, 4.3, 'min', 'Keep your *passport* valid for six months'), cap(4.4, 7.0, 'min', 'Translate anything not in *English*'), cap(7.1, 8.6, 'min', 'We check it all *for free*'),
    end(8.7, { cta: 'Get your personal checklist', sub: CALL })] },
  { n: 7, id: 'pc-podcast', name: 'Q&A podcast', ar: 'بودكاست أسئلة وأجوبة', use: 'Consultant answers client questions, two cameras', tags: ['Karaoke captions', 'Split screen'], split: true, end: 8.7, els: [
    E(0, 8.6, 'qa', 'pop', [30, 84.4, 40, 10.1], { text: 'Q&A' }),
    E(0.4, 3.9, 'question', 'lf', [5, 10.7, 90, 13], { prefix: 'Q:', text: 'Can I bring my family?' }),
    E(5.0, 8.4, 'question', 'lf', [5, 10.7, 90, 13], { prefix: 'Q:', text: 'How long does it take?' }),
    cap(1.2, 4.8, 'kara', 'On many routes, *yes*, your partner and children can join'), cap(5.6, 8.5, 'kara', 'It depends on the *country* and the season'),
    end(8.7, { cta: 'Send us your question', sub: 'New answers every week' })] },
  { n: 8, id: 'pc-country', name: 'Country spotlight', ar: 'دولة تحت الضوء', use: 'Introduce a destination, with flag and map pin', tags: ['Bilingual captions', 'Flag sweep'], end: 8.6, els: [
    sweep(0, 0.9, { flag: 'de', color: '#000000' }),
    E(0.7, 3.3, 'headline', 'slam', [6, 28.4, 88, 30], { lines: ['GERMANY'], size: 15, weight: 800, lh: 1, ar: 'ألمانيا', arSize: 8, arColor: GOLD, country: 'de' }),
    E(3.4, 8.4, 'mapcard', 'pop', [54.2, 10.7, 40.8, 37.1], { city: 'Berlin', flag: 'de' }),
    E(3.8, 8.4, 'chips', 'fade', [6, 85.3, 40, 34], { items: ['Study', 'Work', 'Settle'], stagger: 0.5 }),
    cap(3.6, 6.0, 'ar', 'الدراسة والعمل في ألمانيا', 'Study and work in Germany'), cap(6.1, 8.4, 'ar', 'نرافقك خطوة بخطوة', 'We guide you step by step'),
    end(8.6, { cta: 'Check your eligibility', sub: CALL })] },
  { n: 9, id: 'pc-deadline', name: 'Deadline alert', ar: 'تنبيه الموعد النهائي', use: 'Intake closing dates and last calls', tags: ['Bold outline captions', 'Countdown'], end: 8.7, els: [
    E(0.2, 8.6, 'tag', 'dn', FW(0, 11.3), { text: 'APPLICATIONS CLOSE SOON', icon: 'warn', size: 5.4, weight: 800, bg: RED, full: true, pulse: 1.2, padY: 1.6 }),
    E(0.6, 3.8, 'datecard', 'flip', [30, 24.9, 40, 35.2], { month: 'JAN', day: '31' }),
    E(3.9, 8.6, 'countdown', 'up', [14, 21.3, 72, 24], { mode: 'date', label: 'left to apply', text: '12 days left' }),
    cap(1.2, 4.2, 'out', 'The *January* intake closes soon'), cap(4.3, 6.8, 'out', 'Don\'t leave it to the *last week*'), cap(6.9, 8.6, 'out', 'Apply *today*'),
    end(8.7, { cta: 'Apply before the deadline', sub: CALL })] },
  { n: 10, id: 'pc-success', name: 'Success story', ar: 'قصة نجاح', use: 'Client result, in the client\'s own words', tags: ['Soft captions', 'Approved stamp'], end: 8.6, els: [
    E(0.3, 4.2, 'polaroid', 'pop', [20, 16, 48, 56.3], { label: 'Client · Canada', flag: 'ca', rot0: -4 }),
    E(1.5, 4.2, 'rstamp', 'stamp', [36, 47, 44, 24], { text: 'VISA\nAPPROVED', color: GREEN, size: 7.4, lh: 1.05, padY: 0.6, rot0: -9 }),
    E(1.5, 3.2, 'confetti', 'fade', 'frame', { count: 8 }),
    E(4.4, 8.4, 'quote', 'up', [8, 17.8, 84, 44], { label: 'CLIENT QUOTE', text: '', who: '', stars: 5 }),
    cap(4.4, 8.4, 'pill', 'Her words, her *result*'),
    end(8.6, { cta: 'Your story could be next', sub: BOOK })] },
  { n: 11, id: 'pc-minimal', name: 'Minimal premium', ar: 'أسلوب أنيق بسيط', use: 'Brand videos and calm talking-head posts', tags: ['Clean subtitles', 'Corner frame'], end: 8.5, els: [
    E(0, 8.6, 'frame', 'fade', 'frame', {}),
    E(0.3, 3.0, 'headline', 'none', [9, 32, 82, 64], { lines: ['Study.', 'Work.', 'Live.'], size: 14, step: 21.3, align: 'left', stagger: 0.5, lineAnim: 'up', shadow: false }),
    E(3.0, 8.6, 'mark', 'pop', [80, 14.2, 11, 8.8], {}),
    E(3.2, 8.6, 'tag', 'lf', [9, 155.5, 82, 6.3], { text: 'DUBAI · PLANET CAREERS', size: 4.2, weight: 600, ls: 0.06, bg: '', padX: 0, padY: 0 }),
    cap(3.1, 5.8, 'min', 'We plan your move *with you*'), cap(5.9, 8.6, 'min', 'From the first call to the *visa*'),
    end(8.5, { look: 'white', cta: '', sub: BOOK })] },
  { n: 12, id: 'pc-arabic', name: 'Arabic first', ar: 'العربية أولاً', use: 'Arabic-speaking audience, English beneath', tags: ['Arabic + English captions', 'Right-to-left wipes'], end: 8.7, els: [
    E(0.3, 3.6, 'headline', 'wiper', [6, 21.3, 88, 30], { ar: 'الدراسة في كندا', arSize: 12, arFirst: true, flag: 'ca', lines: ['Study in Canada'], size: 5.6, align: 'right' }),
    E(3.8, 7.6, 'lower3', 'rt', [19, 105.6, 76, 19.3], { rtl: true, name: 'سارة أحمد', role: 'مستشارة تأشيرات · Visa Consultant' }),
    cap(3.7, 6.0, 'ar', 'كل ما تحتاجه للتقديم', 'Everything you need to apply'), cap(6.1, 8.5, 'ar', 'تواصل معنا اليوم', 'Talk to us today'),
    sweep(8.3, 9.0, { color: RED }), end(8.7, { lang: 'ar', cta: BOOK, sub: BOOK })] },
  { n: 13, id: 'pc-side-strips', name: 'Side strips', ar: 'شرائط جانبية', use: 'Jobs and visa posts: your own words run up the left edge and down the right, with flags', tags: ['Your text', 'Moving side strips'], end: 8.7, els: [
    E(0, 8.6, 'strip', 'lf', { strip: 'l' }, { side: 'l', dir: 'up', speed: 1, bg: NAVY, items: [{ text: 'Work in Europe', flag: 'eu' }, { text: 'Jobs in Germany', flag: 'de' }, { text: 'Apply today', flag: 'pl' }] }),
    E(0, 8.6, 'strip', 'rt', { strip: 'r' }, { side: 'r', dir: 'down', speed: 1, bg: RED, items: [{ text: 'Study in Europe', flag: 'eu' }, { text: 'Visa support', flag: 'de' }, { text: 'Free consultation', flag: 'fr' }] }),
    E(0.4, 3.8, 'headline', 'dn', [16, 17.8, 68, 32], { lines: ['JOBS IN', 'EUROPE'], flag: 'eu', size: 10, weight: 800, lh: 1.05, ar: 'وظائف في أوروبا', arSize: 6.4 }),
    cap(3.9, 6.2, 'box', 'Work in *Europe*'), cap(6.3, 8.6, 'box', 'We handle the *visa*'),
    end(8.7, { cta: 'Apply today', sub: CALL })] },
];
export const templateById = (id) => TEMPLATES.find((t) => t.id === id) || null;
export const END_SECS = 3;

const p2 = (n) => String(n).padStart(2, '0');
const localDate = (d) => `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}`;
const localDT = (d) => { const p = (n) => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`; };

/**
 * The template as items for a canvas W×H whose footage runs L seconds.
 * returns [{ lane: 'main' | 'cap' | 'top', item }] in drawing order; the end card starts at L and runs END_SECS.
 * opts: { brand: { primary, accent }, today: Date, captions: false (skip the sample caption lines) }
 */
export function buildTemplate(tpl, { W, H, L, brand = {}, today = new Date(), captions = true }) {
  const cw = Math.min(W, (H * 9) / 16), fh = (cw * 16) / 9, x0 = (W - cw) / 2, y0 = (H - fh) / 2, U = cw / 100;
  const B = tpl.end, I = 3.5;
  const body = (t) => (L >= B ? (t <= I ? t : I + ((t - I) * (L - I)) / (B - I)) : (t * L) / B);
  const at = (t) => (t === 'END' ? L + END_SECS : t >= B - 0.5 ? L + (t - B) : body(t));
  const colors = { primary: brand.primary || NAVY, accent: brand.accent || RED };
  const out = [];
  for (const e of tpl.els) {
    if (e.k === 'cap' && !captions) continue;
    let t0 = Math.max(0, at(e.s)), t1 = at(e.e);
    if (t1 - t0 < 0.3) t1 = t0 + 0.3;
    let box, dw;
    if (Array.isArray(e.box)) { const [x, y, w, h] = e.box; box = { x: x0 + x * U, y: y0 + y * U, w: w * U, h: h * U }; dw = w; }
    else if (e.box === 'full') { box = { x: 0, y: 0, w: W, h: H }; dw = W / U; }
    else if (e.box === 'frame') { box = { x: x0, y: y0, w: cw, h: fh }; dw = 100; }
    else if (e.box.fw) { box = { x: 0, y: y0 + e.box.fw[0] * U, w: W, h: e.box.fw[1] * U }; dw = W / U; }
    else if (e.box.strip) { const w = 13 * U; box = { x: e.box.strip === 'l' ? 0 : W - w, y: 0, w, h: H }; dw = 13; }
    const style = { k: e.k, anim: e.anim, dw: +dw.toFixed(4), colors: { ...colors }, ...JSON.parse(JSON.stringify(e.st)) };
    // the countdown: counted from the day the reel is made, to a deadline 12 days 08:45:10 later (the preview's numbers)
    if (e.k === 'countdown') { const d0 = new Date(today.getFullYear(), today.getMonth(), today.getDate()); style.from = localDate(d0); style.target = localDT(new Date(d0.getTime() + ((12 * 24 + 8) * 3600 + 45 * 60 + 10) * 1000)); }
    for (const k of ['x', 'y', 'w', 'h']) box[k] = Math.round(box[k] * 100) / 100;
    const label = KINDS[e.k]?.label || e.k;
    const item = createItem('pc.el', { t0: +t0.toFixed(3), in: 0, out: +(t1 - t0).toFixed(3), ...box, name: `${tpl.name} · ${label}`, pct: tpl.id, style });
    out.push({ lane: e.k === 'cap' ? 'cap' : e.k === 'end' || e.k === 'sweep' ? 'top' : 'main', item });
  }
  return out;
}
