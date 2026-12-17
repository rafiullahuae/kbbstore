{{--
  Store -> SEO Desk (17 Dec 2026). Everything the SEO research agent proposes
  waits here for the owner: new articles and routine guides, internal links,
  Google titles and descriptions, and the weekly report. Approve applies it;
  Reject (with a reason the agent reads next time) drops it. Nothing reaches
  the shop without a press here. API: routes/seo-desk-admin.php.
--}}
<style>
.sdk{display:grid;gap:14px}
.sdk-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;background:#fff;border:1px solid #eee5e2;border-radius:14px;padding:12px 14px}
.sdk-bar .st{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;padding:5px 10px;border-radius:999px;background:#f5efed;color:#6b6260}
.sdk-bar .st.ok{background:#e7f5ee;color:#1f7a5b}
.sdk-bar .sp{flex:1}
.sdk button{font:inherit;font-size:14px;border:1px solid #e1d9d6;background:#fff;border-radius:9px;padding:7px 12px;cursor:pointer;color:#1d1a1a;min-height:36px}
.sdk button.pri{background:#1f7a5b;border-color:#1f7a5b;color:#fff;font-weight:600}
.sdk button.no{color:#b0413e}
.sdk button:disabled{opacity:.5;cursor:default}
.sdk-key{background:#fffbea;border:1px solid #f0e2a8;border-radius:12px;padding:12px 14px;font-size:14px;display:grid;gap:8px}
.sdk-key code{display:block;word-break:break-all;background:#fff;border:1px solid #eadfb4;border-radius:8px;padding:8px 10px;font-size:13px}
.sdk-tabs{display:flex;gap:6px;flex-wrap:wrap}
.sdk-tabs button.on{background:#1d1a1a;color:#fff;border-color:#1d1a1a}
.sdk-card{background:#fff;border:1px solid #eee5e2;border-radius:14px;padding:14px 16px;display:grid;gap:10px}
.sdk-top{display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:12px;color:#8b807c}
.sdk-tp{font-weight:700;text-transform:uppercase;letter-spacing:.06em;font-size:11px;padding:3px 8px;border-radius:999px;background:#eef3fb;color:#2f5d9a}
.sdk-tp.t-link{background:#f3eefb;color:#6a3fa0}.sdk-tp.t-meta{background:#fdf1e7;color:#a2561a}.sdk-tp.t-report{background:#eef6ef;color:#2f7a3f}.sdk-tp.t-routine{background:#fbeef3;color:#a03f6a}
.sdk-kw{background:#f6f2f0;border-radius:999px;padding:3px 8px;color:#3b3432;font-weight:600}
.sdk-card h3{margin:0;font-size:17px;line-height:1.35}
.sdk-why{font-size:14px;color:#3b3432;background:#faf7f5;border-radius:10px;padding:10px 12px;white-space:pre-line}
.sdk-why b{display:block;font-size:12px;color:#8b807c;text-transform:uppercase;letter-spacing:.05em;margin-bottom:3px}
.sdk-where{display:grid;gap:6px;font-size:14px}
.sdk-where .r{display:grid;grid-template-columns:130px minmax(0,1fr);gap:8px}
@media (max-width:600px){.sdk-where .r{grid-template-columns:minmax(0,1fr)}}
.sdk-where .k{color:#8b807c;font-size:13px;font-weight:600}
.sdk-where a{color:#1f5fa8;word-break:break-all}
.sdk-where ul{margin:0;padding-inline-start:18px}
.sdk-sent{background:#fbfaf9;border-inline-start:3px solid #d9cfcb;padding:8px 10px;border-radius:6px;font-size:14px}
.sdk-sent mark{background:#fff0a8;padding:0 2px;border-radius:3px}
.sdk-meta{display:grid;gap:8px}
.sdk-meta label{display:grid;gap:4px;font-size:12px;font-weight:600;color:#6b6260}
.sdk-meta input,.sdk-meta textarea{font:inherit;font-size:14px;padding:8px 10px;border:1px solid #e1d9d6;border-radius:9px;width:100%;box-sizing:border-box}
.sdk-meta .cur{font-size:13px;color:#8b807c;font-weight:400}
.sdk-meta .n{font-weight:400;color:#8b807c}
.sdk-meta .n.over{color:#b0413e}
.sdk-snip{border:1px solid #eee5e2;border-radius:10px;padding:10px 12px;font-family:Arial,sans-serif;max-width:600px}
.sdk-snip .u{font-size:12px;color:#4d5156}.sdk-snip .t{font-size:18px;color:#1a0dab;margin:2px 0}.sdk-snip .d{font-size:13px;color:#4d5156}
.sdk-doc{width:100%;height:520px;border:1px solid #eee5e2;border-radius:10px;background:#fff}
.sdk-act{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.sdk-res{font-size:13px;color:#1f7a5b}.sdk-res.bad{color:#b0413e}
.sdk-empty{background:#fff;border:1px dashed #e1d9d6;border-radius:14px;padding:22px;text-align:center;color:#6b6260;font-size:14px}
</style>
@verbatim
<script>
(function () {
  'use strict';

  var SCREEN = 'seodesk';
  var TABS = [['pending', 'Waiting for you'], ['applied', 'Approved'], ['rejected', 'Rejected'], ['failed', 'Could not apply'], ['read', 'Reports read']];
  var TYPE = {article: 'New article', routine: 'Routine guide', link: 'Internal link', meta: 'Google title & description', report: 'Report'};
  var st = {tab: 'pending', data: null, err: '', key: '', open: {}, busy: 0};

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function cookie(n) { var m = document.cookie.match('(^|;)\\s*' + n + '\\s*=\\s*([^;]+)'); return m ? decodeURIComponent(m.pop()) : ''; }
  function base() { return window.location.pathname.replace(/\/+$/, '').replace(/\/[^\/]*$/, ''); }
  function say(msg) { try { if (typeof window.toast === 'function') window.toast(msg); } catch (e) {} }
  function safeUrl(u) { u = String(u || ''); return /^(https?:\/\/|\/)/i.test(u) ? u : '#'; }
  function link(u, text) { return '<a href="' + esc(safeUrl(u)) + '" target="_blank" rel="noopener">' + esc(text || u) + '</a>'; }

  async function api(method, path, body) {
    var r = await fetch(base() + '/admin-api/seo-desk' + path, {
      method: method,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') },
      credentials: 'same-origin',
      body: body ? JSON.stringify(body) : undefined
    });
    var data = null;
    try { data = await r.json(); } catch (e) { data = null; }
    if (!r.ok) {
      var msg = (data && data.message) || (r.status === 403 ? 'Your role cannot do this here.' : (r.status === 404 ? 'Not found — has the route cache been cleared?' : 'Something went wrong (' + r.status + ').'));
      var err = new Error(msg); err.status = r.status; throw err;
    }
    return data;
  }

  /* A late answer must not paint over another screen (CLAUDE.md landmine). */
  function root() { return document.querySelector('#content [data-sdk]'); }
  function ours() { var c = document.getElementById('content'); return !!c && (!!root() || c.innerHTML === ''); }

  function frame() {
    var host = document.getElementById('content');
    if (!host) return null;
    if (!root()) {
      host.innerHTML = '<div class="wrap"><div class="page-head"><h2>SEO Desk</h2>'
        + '<p>Your SEO researcher’s suggestions, each with the reason, the exact page and the exact spot. New articles and routine guides, links between your pages, and better Google titles. Nothing changes on the shop until you approve it here. When you reject one, say why: the researcher reads your reasons before the next round.</p></div>'
        + '<div class="sdk" data-sdk></div></div>';
    }
    return root();
  }

  async function load() {
    st.err = '';
    try { st.data = await api('GET', '?status=' + encodeURIComponent(st.tab)); }
    catch (e) { st.err = e.message; }
    if (ours()) draw();
  }

  function ago(ts) {
    if (!ts) return 'never';
    var s = Math.max(0, Math.round(Date.now() / 1000 - ts));
    if (s < 3600) return Math.max(1, Math.round(s / 60)) + ' min ago';
    if (s < 86400) return Math.round(s / 3600) + ' h ago';
    return Math.round(s / 86400) + ' days ago';
  }

  function barHtml(d) {
    var c = d.counts || {};
    return '<div class="sdk-bar">'
      + '<span class="st' + (d.connected ? ' ok' : '') + '">Researcher: ' + (d.connected ? 'connected · last visit ' + ago(d.last_seen) : 'not connected') + '</span>'
      + '<span class="st' + (d.search_console ? ' ok' : '') + '">Google Search Console: ' + (d.search_console ? 'connected' : 'not connected') + '</span>'
      + '<span class="sp"></span>'
      + '<button type="button" data-sdk-key>' + (d.connected ? 'Replace connection key' : 'Create connection key') + '</button>'
      + (d.connected ? '<button type="button" class="no" data-sdk-revoke>Disconnect</button>' : '')
      + '</div>'
      + (st.key ? '<div class="sdk-key"><b>Your connection key. Copy it now: it is shown only once.</b><code>' + esc(st.key) + '</code>'
        + '<span>Give it to Claude as the secret <b>SEO_DESK_KEY</b> (see the setup steps in docs/SEO-DESK-PLAYBOOK.md). Creating a new key switches the old one off.</span>'
        + '<div><button type="button" data-sdk-copy>Copy key</button> <button type="button" data-sdk-hide>Done</button></div></div>' : '')
      + (!d.search_console ? '<div class="sdk-empty" style="text-align:start">Tip: connect Google Search Console (Store → SEO Keywords → Sources). Then the researcher can see the searches you already show up for, your positions and clicks, and find where you are losing.</div>' : '')
      + '<div class="sdk-tabs" role="tablist">' + TABS.map(function (t) {
        var n = c[t[0]] || 0;
        return '<button type="button" role="tab" data-sdk-tab="' + t[0] + '" class="' + (st.tab === t[0] ? 'on' : '') + '">' + t[1] + (n ? ' (' + n + ')' : '') + '</button>';
      }).join('') + '</div>';
  }

  function whereHtml(p) {
    var x = p.payload || {}, rows = [];
    function r(k, v) { rows.push('<div class="r"><span class="k">' + k + '</span><div>' + v + '</div></div>'); }
    if (p.type === 'article') {
      r('New page', link(p.target_url) + (x.concern ? ' · for <b>' + esc(x.concern) + '</b>' : ''));
      if (x.meta_title) r('Google title', esc(x.meta_title) + ' <span class="k">(' + x.meta_title.length + ' characters)</span>');
      if (x.meta_description) r('Google text', esc(x.meta_description) + ' <span class="k">(' + x.meta_description.length + ')</span>');
      if ((x.products || []).length) r('Products shown', '<ul>' + x.products.map(function (q) { return '<li>' + link(q.url, q.name) + '</li>'; }).join('') + '</ul>');
      if ((x.links_in || []).length) r('Link to it from', '<ul>' + x.links_in.map(function (l) { return '<li>' + link(l.from, l.from) + ' with the words “' + esc(l.anchor) + '” <span class="k">(comes as separate link suggestions once published)</span></li>'; }).join('') + '</ul>');
      if ((x.faq || []).length) r('FAQ', x.faq.length + ' questions, added at the end');
      if ((x.sources || []).length) r('Sources checked', '<ul>' + x.sources.map(function (s) { return '<li>' + link(s) + '</li>'; }).join('') + '</ul>');
    } else if (p.type === 'link') {
      r('In the article', link(p.target_url));
      if (x.position) r('Where', esc(x.position));
      var s = esc(x.sentence || ''), a = esc(x.anchor || '');
      r('The sentence', '<div class="sdk-sent">' + (a ? s.replace(a, '<mark>' + a + '</mark>') : s) + '</div>');
      r('Links to', link(x.url));
    } else if (p.type === 'meta') {
      r('Page', link(p.target_url) + ' <span class="k">(' + esc(p.target_type) + ')</span>');
    }
    return rows.length ? '<div class="sdk-where">' + rows.join('') + '</div>' : '';
  }

  function metaEdit(p) {
    var x = p.payload || {}, host = (location.host || '').replace(/^www\./, '');
    if (p.status !== 'pending') {
      return '<div class="sdk-where"><div class="r"><span class="k">Title</span><div>' + esc(x.meta_title) + '<br><span class="k">was: ' + esc(x.current_title || '(automatic)') + '</span></div></div>'
        + '<div class="r"><span class="k">Description</span><div>' + esc(x.meta_description) + '<br><span class="k">was: ' + esc(x.current_description || '(automatic)') + '</span></div></div></div>';
    }
    return '<div class="sdk-meta">'
      + '<label>New Google title <span class="n" data-sdk-n="t' + p.id + '">' + (x.meta_title || '').length + '/60</span><input data-sdk-mt="' + p.id + '" maxlength="70" value="' + esc(x.meta_title) + '"><span class="cur">Now: ' + esc(x.current_title || '(automatic from the page name)') + '</span></label>'
      + '<label>New Google description <span class="n" data-sdk-n="d' + p.id + '">' + (x.meta_description || '').length + '/155</span><textarea rows="2" data-sdk-md="' + p.id + '" maxlength="170">' + esc(x.meta_description) + '</textarea><span class="cur">Now: ' + esc(x.current_description || '(automatic)') + '</span></label>'
      + '<div class="sdk-snip"><div class="u">' + esc(host) + ' › …</div><div class="t" data-sdk-st="' + p.id + '">' + esc(x.meta_title) + '</div><div class="d" data-sdk-sd="' + p.id + '">' + esc(x.meta_description) + '</div></div>'
      + '</div>';
  }

  function docHtml(p) {
    var x = p.payload || {};
    var html = p.type === 'report' ? (x.html || '') : (x.body || '');
    if (!html) return '';
    var open = !!st.open[p.id] || p.type === 'report';
    var doc = '<!doctype html><meta charset="utf-8"><style>body{font:16px/1.65 Georgia,serif;color:#222;max-width:760px;margin:18px auto;padding:0 16px}h1,h2,h3{font-family:Arial,sans-serif;line-height:1.3}img{max-width:100%}table{border-collapse:collapse}td,th{border:1px solid #ddd;padding:6px}</style>'
      + (p.type === 'article' ? '<h1>' + esc(x.title || p.title) + '</h1>' : '') + html;
    return '<div><button type="button" data-sdk-open="' + p.id + '">' + (open ? 'Hide' : 'Read the full ' + (p.type === 'report' ? 'report' : 'article')) + '</button></div>'
      + (open ? '<iframe class="sdk-doc" sandbox="" title="Preview" srcdoc="' + esc(doc) + '"></iframe>' : '');
  }

  function actHtml(p) {
    if (p.status !== 'pending') {
      return '<div class="sdk-act">' + (p.result ? '<span class="sdk-res' + (p.status === 'failed' ? ' bad' : '') + '">' + esc(p.result) + '</span>' : '')
        + (p.note ? '<span class="sdk-res bad">Your reason: ' + esc(p.note) + '</span>' : '') + '</div>';
    }
    var b = st.busy === p.id ? ' disabled' : '';
    if (p.type === 'article') return '<div class="sdk-act"><button type="button" class="pri" data-sdk-ok="' + p.id + '" data-publish="1"' + b + '>Approve and publish</button><button type="button" data-sdk-ok="' + p.id + '" data-publish="0"' + b + '>Approve as draft</button><button type="button" class="no" data-sdk-no="' + p.id + '"' + b + '>Reject…</button></div>';
    if (p.type === 'report') return '<div class="sdk-act"><button type="button" class="pri" data-sdk-ok="' + p.id + '"' + b + '>Mark as read</button></div>';
    return '<div class="sdk-act"><button type="button" class="pri" data-sdk-ok="' + p.id + '"' + b + '>Approve</button><button type="button" class="no" data-sdk-no="' + p.id + '"' + b + '>Reject…</button></div>';
  }

  function cardHtml(p) {
    var kind = p.type === 'article' && p.payload && p.payload.kind === 'routine' ? 'routine' : p.type;
    return '<article class="sdk-card" data-sdk-card="' + p.id + '">'
      + '<div class="sdk-top"><span class="sdk-tp t-' + kind + '">' + TYPE[kind] + '</span>' + (p.keyword ? '<span class="sdk-kw">' + esc(p.keyword) + '</span>' : '') + '<span>#' + p.id + ' · ' + esc((p.created_at || '').slice(0, 10)) + '</span></div>'
      + '<h3>' + esc(p.title) + '</h3>'
      + (p.why ? '<div class="sdk-why"><b>Why</b>' + esc(p.why) + '</div>' : '')
      + whereHtml(p)
      + (p.type === 'meta' ? metaEdit(p) : '')
      + docHtml(p)
      + actHtml(p)
      + '</article>';
  }

  function draw() {
    var el = frame(); if (!el) return;
    if (!st.data) { el.innerHTML = st.err ? '<div class="sdk-empty">' + esc(st.err) + '</div>' : '<div class="sdk-empty">Reading…</div>'; return; }
    var list = st.data.proposals || [];
    el.innerHTML = barHtml(st.data)
      + (st.err ? '<div class="sdk-empty">' + esc(st.err) + '</div>' : '')
      + (list.length ? list.map(cardHtml).join('') : '<div class="sdk-empty">' + (st.tab === 'pending' ? 'Nothing is waiting for you.' + (st.data.connected ? ' The researcher’s next round will add suggestions here.' : ' Create a connection key and set up the researcher (docs/SEO-DESK-PLAYBOOK.md).') : 'Nothing here yet.') + '</div>');
  }

  function find(id) { return ((st.data && st.data.proposals) || []).filter(function (p) { return p.id === id; })[0]; }

  document.addEventListener('click', async function (e) {
    var t = e.target instanceof Element ? e.target : null;
    if (!t || !t.closest('[data-sdk]')) return;
    var b;
    if ((b = t.closest('[data-sdk-tab]'))) { st.tab = b.getAttribute('data-sdk-tab'); st.data = null; draw(); await load(); return; }
    if ((b = t.closest('[data-sdk-open]'))) { var oid = +b.getAttribute('data-sdk-open'); st.open[oid] = !st.open[oid]; draw(); return; }
    if (t.closest('[data-sdk-hide]')) { st.key = ''; draw(); return; }
    if (t.closest('[data-sdk-copy]')) { try { await navigator.clipboard.writeText(st.key); say('Key copied.'); } catch (x) { say('Select the key and copy it.'); } return; }
    if (t.closest('[data-sdk-key]')) {
      if (st.data && st.data.connected && !confirm('Make a new key? The current key stops working at once, so the researcher needs the new one.')) return;
      try { var k = await api('POST', '/key', {}); st.key = k.key; st.data.connected = true; } catch (x) { say(x.message); }
      if (ours()) draw(); return;
    }
    if (t.closest('[data-sdk-revoke]')) {
      if (!confirm('Disconnect the researcher? Its key stops working until you make a new one.')) return;
      try { await api('POST', '/key', {revoke: true}); st.key = ''; } catch (x) { say(x.message); }
      await load(); return;
    }
    if ((b = t.closest('[data-sdk-ok]'))) {
      var id = +b.getAttribute('data-sdk-ok'), p = find(id); if (!p) return;
      var body = {};
      if (p.type === 'article') body.publish = b.getAttribute('data-publish') === '1';
      if (p.type === 'meta') {
        var mt = document.querySelector('[data-sdk-mt="' + id + '"]'), md = document.querySelector('[data-sdk-md="' + id + '"]');
        body.meta_title = mt ? mt.value : ''; body.meta_description = md ? md.value : '';
      }
      st.busy = id; draw();
      try { var r = await api('POST', '/' + id + '/approve', body); say(r.message || 'Done.'); }
      catch (x) { say(x.message); }
      st.busy = 0; await load(); return;
    }
    if ((b = t.closest('[data-sdk-no]'))) {
      var nid = +b.getAttribute('data-sdk-no');
      var why = prompt('Why reject it? (optional, but the researcher learns from it)', '');
      if (why === null) return;
      st.busy = nid; draw();
      try { await api('POST', '/' + nid + '/reject', {note: why}); say('Rejected.'); } catch (x) { say(x.message); }
      st.busy = 0; await load(); return;
    }
  });

  document.addEventListener('input', function (e) {
    var t = e.target instanceof Element ? e.target : null;
    if (!t || !t.closest('[data-sdk]')) return;
    var id = t.getAttribute('data-sdk-mt') || t.getAttribute('data-sdk-md'); if (!id) return;
    var isT = t.hasAttribute('data-sdk-mt'), n = document.querySelector('[data-sdk-n="' + (isT ? 't' : 'd') + id + '"]'), lim = isT ? 60 : 155;
    if (n) { n.textContent = t.value.length + '/' + lim; n.classList.toggle('over', t.value.length > lim); }
    var s = document.querySelector('[data-sdk-' + (isT ? 'st' : 'sd') + '="' + id + '"]'); if (s) s.textContent = t.value;
  });

  function addNavEntry() {
    window.kbbAddNavEntry({
      screen: SCREEN,
      label: 'SEO Desk',
      icon: '<path d="M4 5h16v11H4z"/><path d="M8 20h8M12 16v4"/><path d="m8 11 2.5 2.5L16 8"/>',
      group: 'Store',
      after: ['seokeywords', 'seo', 'search']
    });
  }

  var previousGo = window.go;
  window.go = function (id) {
    if (id !== SCREEN) return previousGo.apply(this, arguments);
    document.querySelectorAll('.side .nav-item').forEach(function (b) { b.classList.toggle('on', b.dataset.go === SCREEN); });
    var group = document.querySelector('#nav .nav-group[data-sec="Store"]');
    if (group) group.classList.add('open');
    var crumb = document.querySelector('#crumb'), title = document.querySelector('#ptitle');
    if (crumb) crumb.textContent = 'Store';
    if (title) title.textContent = 'SEO Desk';
    var side = document.querySelector('#side');
    if (side) side.classList.remove('open');
    var host = document.getElementById('content');
    if (host) host.innerHTML = '';
    st.data = null; st.key = '';
    draw();
    load();
    return undefined;
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', addNavEntry);
  else addNavEntry();
})();
</script>
@endverbatim
