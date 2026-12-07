#!/usr/bin/env node
// Open tabs, a slow Meta and a running cycle never leave a screen spinning (0.6.28). The owner, 7 Dec 2026, with a
// screenshot of Overview: "i can't see the creatives when i click, before it was okay, but now mostly pages are just
// loading". What it was: every open tab of the app holds one /api/events stream, the launcher opens a new tab on every
// start, and a browser opens at most 6 connections to 127.0.0.1:<port>. With six tabs open every screen's request
// queued in the browser behind the streams and never left (measured on 0.6.27: 7 tabs → Campaigns, Creatives,
// Videos, Audiences, Strategy … all "STILL SPINNING >15 s"), and Review on "Made by Claude Code on this Mac" opened
// the Images tab, not the ads it named. Against the REAL engine -mock with the real brain, in Chromium:
//   1  seven tabs, fake Meta answering every call in 3 s, a cycle running: every screen in the newest tab loads < 3 s
//   2  an older tab was let go ("Open in another tab · Use here"); Use here takes the stream back
//   3  a read that never answers shows "This page could not load" + Try again (not a skeleton for good); Try again loads it
//   4  Review on a "Made by Claude Code" notice opens Creatives → Made with Claude with THAT request's session marked
//      and opened
//   5  no console errors
//   NODE_PATH=<repo>/node_modules node tools/tabs-check.cjs [--shots]
// MUTATIONS: maxStreams = 99 in engine/main.go → 1 is red; drop the AbortSignal in app/js/api.js → 3 is red;
// reviewHref back to "#/creatives" → 4 is red.
'use strict';
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path');
const fs = require('fs');
const os = require('os');

const ROOT = path.resolve(__dirname, '..');
const SHOTS = path.join(ROOT, 'shots');
const PORT = 43800 + Math.floor(Math.random() * 100);
const shots = process.argv.includes('--shots');
const results = [];
const check = (n, ok, msg) => { results.push(ok); console.log(`${ok ? 'PASS' : 'FAIL'}  ${n}  ${msg}`); };
const ROUTES = ['portfolio', 'campaigns', 'creatives', 'videos', 'audiences', 'strategy', 'research', 'learned', 'plan', 'activity', 'approvals', 'settings', 'overview'];

(async () => {
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'kaa-tabs-'));
  const bin = path.join(tmp, 'kaa');
  execFileSync('go', ['build', '-o', bin, '.'], { cwd: path.join(ROOT, 'engine'), env: Object.assign({}, process.env, { CGO_ENABLED: '0' }) });
  const env = Object.assign({}, process.env, { KAA_SECRETS_FILE: '1' });
  delete env.KAA_BRAIN;
  const eng = spawn(bin, ['-dir', ROOT, '-data', path.join(tmp, 'data'), '-port', String(PORT), '-no-browser', '-mock', '-no-scheduler', '-idle', '600s'], { stdio: ['ignore', 'pipe', 'pipe'], env });
  process.on('exit', () => { try { eng.kill(); fs.rmSync(tmp, { recursive: true, force: true }); } catch {} }); // also when a step throws
  let log = ''; eng.stdout.on('data', (d) => { log += d; }); eng.stderr.on('data', (d) => { log += d; });
  const base = `http://127.0.0.1:${PORT}`;
  let info = null;
  for (let i = 0; i < 120 && !info; i++) { await new Promise((r) => setTimeout(r, 250)); info = await fetch(base + '/api/info').then((r) => (r.ok ? r.json() : null)).catch(() => null); }
  if (!info) { console.log(log); process.exit(2); }
  const H = { 'X-KAA': info.token, 'content-type': 'application/json' };
  const api = async (p, method = 'GET', body) => { const r = await fetch(base + p, { method, headers: H, body: body ? JSON.stringify(body) : undefined }); const t = await r.text(); try { return JSON.parse(t); } catch { return t; } };
  for (let i = 0; i < 40; i++) { const c = await api('/api/connections'); if (c && c.meta && c.meta.ok && c.claude.ok && c.shop.ok) break; await new Promise((r) => setTimeout(r, 250)); }
  await api('/api/limits', 'PUT', { daily_aed: 300, monthly_aed: 9000, autopilot: 'auto', countries: ['AE'] });
  const acct = (await api('/api/accounts')).selected;
  // a session made for a creation request, as Claude Code on this Mac saves it (the MCP tools' authored path)
  const RID = 'cqtabs01';
  const prod = ((await api('/api/catalog')).products || []).find((p) => p.allowed && p.in_stock);
  const nd = await api('/api/brain/x/create', 'POST', { request_id: RID, key: 'tabs-check-' + RID, authored: [{ product_ids: [prod.id], angle: 'glow', hook: 'glass skin', template: 'glow', formats: ['1:1'],
    sets: [{ lang: 'en', headline: 'Your daily glow', primary_text: 'A gentle Korean routine.', cta: 'SHOP_NOW' }, { lang: 'ar', headline: 'إشراقة يومية لبشرتك', primary_text: 'روتين كوري لطيف.', cta: 'SHOP_NOW' }] }] });
  const doneLine = String(nd).trim().split('\n').map((l) => { try { return JSON.parse(l); } catch { return {}; } }).find((l) => l.session) || {};
  const SID = doneLine.session && doneLine.session.id;
  if (!SID) { console.log('no session:', String(nd).slice(0, 400)); process.exit(2); }
  // a slow Meta and a cycle that runs while the owner clicks around
  await api('/api/test/meta-delay', 'POST', { ms: 3000 });
  const cycle = fetch(base + '/api/cycle', { method: 'POST', headers: H, body: JSON.stringify({ mode: 'auto' }) }).catch(() => null);

  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  await ctx.addInitScript(() => { try { localStorage.setItem('kaa.onboarded', '1'); } catch {} });
  const errors = [];
  const watch = (p) => { p.on('pageerror', (e) => errors.push(String(e))); p.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); }); };
  const old = [];
  for (let i = 0; i < 6; i++) { const p = await ctx.newPage(); watch(p); await p.goto(base + '/app/#/overview'); await p.waitForFunction(() => window.__kaa && window.__kaa.state, null, { timeout: 30000 }); old.push(p); }
  const page = await ctx.newPage(); watch(page);
  await page.goto(base + '/app/#/overview', { waitUntil: 'commit' }); // 0.6.27: the 7th tab never even got its page
  await page.waitForFunction(() => window.__kaa && window.__kaa.state && !document.querySelector('#view .sk'), null, { timeout: 30000 });

  // 1 every screen, newest tab
  const times = {};
  for (const r of ROUTES) {
    const t = Date.now();
    await page.evaluate((r) => { location.hash = '#/' + r; }, r);
    const ok = await page.waitForFunction(() => !document.querySelector('#view .sk'), null, { timeout: 15000 }).then(() => true).catch(() => false);
    times[r] = ok ? Date.now() - t : Infinity;
  }
  const worst = Math.max(...Object.values(times));
  check(1, worst < 3000, `7 tabs, Meta 3 s a call, a cycle running: every screen loads, slowest ${worst} ms (${Object.entries(times).map(([k, v]) => `${k} ${v}`).join(', ')})`);

  // 2 an older tab was let go, and takes the stream back on Use here
  const let1 = await old[0].waitForSelector('#use-here', { timeout: 5000 }).then(() => true).catch(() => false);
  if (shots) { fs.mkdirSync(SHOTS, { recursive: true }); await old[0].screenshot({ path: path.join(SHOTS, 'tabs-older-tab-1280.jpg'), type: 'jpeg', quality: 70 }); }
  let back = false;
  if (let1) { await old[0].click('#use-here'); back = await old[0].waitForFunction(() => !document.getElementById('use-here') && /Connected/.test(document.getElementById('conn').innerText), null, { timeout: 5000 }).then(() => true).catch(() => false); }
  check(2, let1 && back, `the oldest tab shows "Use here": ${let1}; Use here takes the stream back: ${back}`);
  for (const p of old) await p.close();

  // 3 a read that never answers → error + Try again, then it loads
  await page.evaluate(() => { window.__kaaReadTimeout = 1500; });
  let hang = true;
  await page.route('**/api/brain/x/research', (route) => (hang ? null : route.continue()));
  await page.evaluate(() => { window.__kaa.cache.delete('|research'); location.hash = '#/research'; });
  const shown = await page.waitForSelector('#view [data-failed] [data-retry]', { timeout: 5000 }).then(() => true).catch(() => false);
  const msg = shown ? await page.$eval('#view [data-failed]', (n) => n.innerText) : '';
  if (shots) await page.screenshot({ path: path.join(SHOTS, 'tabs-try-again-1280.jpg'), type: 'jpeg', quality: 70 });
  hang = false;
  if (shown) await page.click('#view [data-retry]');
  const loaded = shown && await page.waitForFunction(() => !document.querySelector('#view .sk') && !document.querySelector('#view [data-failed]') && /Research/.test(document.querySelector('#view').innerText), null, { timeout: 5000 }).then(() => true).catch(() => false);
  check(3, shown && loaded, `no answer in 1.5 s → "${msg.replace(/\s+/g, ' ').slice(0, 90)}"; Try again loads it: ${loaded}`);
  await page.unroute('**/api/brain/x/research');
  await page.evaluate(() => { window.__kaaReadTimeout = 0; });

  // 4 Review on the notice → Creatives → Made with Claude, that session marked and opened
  await page.evaluate(() => { location.hash = '#/overview'; });
  await page.evaluate(async ([acct, RID, SID]) => {
    const b = await import('/app/js/create/banner.js');
    const m = await import('/app/js/main.js');
    b.setCreation(acct, { mode: 'with_me', requests: [{ id: RID, status: 'done', session_id: SID, title: 'Today 12:09: EN 1:1 ad for Anua' }], notifications: [{ id: 'n1', kind: 'local_done', at: new Date().toISOString(), request: RID, title: 'Made by Claude Code on this Mac', body: '8 ads ready for "Today 12:09: EN 1:1 ad for Anua": Creatives → Made with Claude.', body_ar: '' }] });
    m.rerender();
  }, [acct, RID, SID]);
  await page.waitForSelector('[data-local-done] [data-review]', { timeout: 5000 });
  if (shots) await page.screenshot({ path: path.join(SHOTS, 'tabs-review-banner-1280.jpg'), type: 'jpeg', quality: 70 });
  await page.click('[data-local-done] [data-review]');
  const opened = await page.waitForFunction((SID) => document.querySelector('#view [data-tab="claude"].on') && document.querySelector(`#view .cc-hit[data-sess="${SID}"]`) && document.getElementById('cc') && document.getElementById('cc').open, SID, { timeout: 8000 }).then(() => true).catch(() => false);
  const hash = await page.evaluate(() => location.hash);
  if (shots) { await page.screenshot({ path: path.join(SHOTS, 'tabs-review-opened-1280.jpg'), type: 'jpeg', quality: 70 }); await page.evaluate(() => document.getElementById('cc').close()); await page.screenshot({ path: path.join(SHOTS, 'tabs-review-made-with-claude-1280.jpg'), type: 'jpeg', quality: 70 }); }
  check(4, opened && hash === '#/creatives', `Review → ${hash}, tab "Made with Claude" on, session ${SID} marked and opened: ${opened}`);

  check(5, errors.length === 0, `console errors: ${errors.length ? errors.slice(0, 3).join(' | ') : 'none'}`);
  await api('/api/test/meta-delay', 'POST', { ms: 0 });
  await Promise.race([cycle, new Promise((r) => setTimeout(r, 1000))]);
  await browser.close();
  eng.kill();
  fs.rmSync(tmp, { recursive: true, force: true });
  const ok = results.every(Boolean);
  console.log(ok ? `ALL ${results.length} PASS` : 'FAILED');
  process.exit(ok ? 0 : 1);
})().catch((e) => { console.log(`FAIL  ${results.length + 1}  ${String(e && e.message).split('\n')[0]}`); console.log('FAILED'); process.exit(1); });
