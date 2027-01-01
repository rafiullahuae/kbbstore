
(function () {
  'use strict';

  var SCREEN = 'seodesk';
  var TABS = [['pending', 'Waiting for you'], ['applied', 'Approved'], ['rejected', 'Rejected'], ['failed', 'Couldn’t apply'], ['read', 'Reports']];
  var KINDS = [['all', 'Everything'], ['article', 'Articles'], ['cover', 'Covers'], ['link', 'Links'], ['meta', 'Google titles'], ['report', 'Reports']];
  var TYPE = {article: 'New article', routine: 'Routine guide', cover: 'New cover', link: 'Internal link', meta: 'Google title', report: 'Weekly report'};
  var REASONS = ['Not our tone', 'Wrong products', 'Not for our customers', 'Too salesy', 'We already cover this', 'Claims I can’t back'];
  var ICON = {
    article: '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 12h7M9 16h5"/>',
    routine: '<path d="M12 3c2 3 5 4 5 8a5 5 0 0 1-10 0c0-4 3-5 5-8z"/><path d="M12 13v5"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    meta: '<circle cx="11" cy="11" r="6"/><path d="m20 20-4.5-4.5"/>',
    report: '<path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/>',
    cover: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-8 8"/>'
  };
  var TICK = '<svg viewBox="0 0 24 24"><path d="m5 12 4.5 4.5L19 7"/></svg>';
  var CROSS = '<svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg>';
  var st = {tab: 'pending', kind: 'all', data: null, err: '', busy: 0, no: 0, reasons: {}, note: null, sheet: 0, drag: 0, importing: false};

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function cookie(n) { var m = document.cookie.match('(^|;)\\s*' + n + '\\s*=\\s*([^;]+)'); return m ? decodeURIComponent(m.pop()) : ''; }
  function base() { return window.location.pathname.replace(/\/+$/, '').replace(/\/[^\/]*$/, ''); }
  function say(msg) { try { if (typeof window.toast === 'function') window.toast(msg); } catch (e) {} }
  function safeUrl(u) { u = String(u || ''); return /^(https?:\/\/|\/)/i.test(u) ? u : '#'; }
  function a(u, text) { return '<a href="' + esc(safeUrl(u)) + '" target="_blank" rel="noopener">' + esc(text || u) + '</a>'; }
  function short(u) { return String(u || '').replace(/^https?:\/\/[^\/]+/i, '') || '/'; }
  function crumbs(u) { return short(u).replace(/^\/|\/$/g, '').split('/').join(' › '); }
  function svg(path) { return '<svg viewBox="0 0 24 24">' + path + '</svg>'; }
  function day(s) { var d = new Date(String(s || '').replace(' ', 'T')); return isNaN(d) ? '' : d.toLocaleDateString(undefined, {day: 'numeric', month: 'short'}); }
  function host() { return (location.host || 'kbeautybliss.com').replace(/^www\./, ''); }

  async function api(method, path, body) {
    var r = await fetch(base() + '/admin-api/seo-desk' + path, {
      method: method,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') },
      credentials: 'same-origin',
      body: body ? JSON.stringify(body) : undefined
    });
    var data = null;
    try { data = await r.json(); } catch (e) { data = null; }
    if (!r.ok && !(data && (data.saved || data.refused))) {
      var msg = (data && data.message) || (r.status === 403 ? 'Only the owner can use the SEO Desk.' : (r.status === 404 ? 'Not found — has the route cache been cleared?' : 'Something went wrong (' + r.status + ').'));
      var err = new Error(msg); err.status = r.status; throw err;
    }
    return data;
  }

  /* A late answer must not paint over another screen (CLAUDE.md landmine). */
  function root() { return document.querySelector('#content [data-sdk]'); }
  function ours() { var c = document.getElementById('content'); return !!c && (!!root() || c.innerHTML === ''); }

  function frame() {
    var hostEl = document.getElementById('content');
    if (!hostEl) return null;
    if (!root()) hostEl.innerHTML = '<div class="wrap"><div class="sdk" data-sdk></div></div>';
    return root();
  }

  async function load() {
    st.err = '';
    try { st.data = await api('GET', '?status=' + encodeURIComponent(st.tab)); }
    catch (e) { st.err = e.message; }
    if (ours()) draw();
  }

  /* ───────────── pieces ───────────── */

  function heroHtml(d) {
    var c = d.counts || {}, done = d.done || {};
    var last = d.last_round ? 'Last file: ' + esc(d.last_round.name || 'a round') + ', ' + esc(day(d.last_round.at)) : 'No file yet';
    function stat(n, label) { return '<div class="sdk-stat"><b>' + (n || 0) + '</b><span>' + label + '</span></div>'; }
    return '<section class="sdk-hero">'
      + '<div><h2>Your SEO desk</h2>'
      + '<p class="lead">Every Monday your researcher studies Google for your shop and suggests articles, links and better titles. You decide: nothing goes live until you tap yes.</p>'
      + '<div class="sdk-stats">' + stat(c.pending, 'waiting for you') + stat(done.article, 'articles published') + stat(done.link, 'links placed') + stat(done.meta, 'titles improved') + '</div></div>'
      + '<div class="sdk-side">' + claudeHtml(d.claude || {}) + fileHtml(d, last) + '</div></section>';
  }

  var SPARK = svg('<path d="M12 2l2.1 6.2L20 10l-5.9 1.8L12 18l-2.1-6.2L4 10l5.9-1.8z"/><path d="M19 15l.9 2.4 2.1.6-2.1.7L19 21l-.9-2.3-2.1-.7 2.1-.6z"/>');

  /* "Connect Claude": the one key, shown once, then only "connected / last visit". */
  function claudeHtml(c) {
    if (st.key) {
      return '<div class="sdk-cl" data-sdk-claude><div class="clh"><span class="ic">' + SPARK + '</span><div><strong>Your key is ready</strong><small>It is shown only now. Copy it and save it in Claude, then tap Done.</small></div></div>'
        + '<div class="sdk-key"><code data-sdk-keytext>Bearer ' + esc(st.key) + '</code><button type="button" class="sdk-go sdk-small" data-sdk-copy>' + (st.copied ? 'Copied ✓' : 'Copy') + '</button></div>'
        + '<ol class="sdk-ks"><li>In the Claude app, open any Claude Code chat for your shop. At the top, tap the environment name <b>kbbstore</b>, then <b>Edit</b>.</li>'
        + '<li>Under <b>Network secrets</b>, add one: host <b>kbeautybliss.com</b>, header <b>Authorization</b>, value: paste what you copied.</li>'
        + '<li>Save. From Monday the ideas arrive here by themselves.</li></ol>'
        + '<div class="row"><button type="button" class="sdk-soft sdk-small" data-sdk-keydone>Done, I saved it</button></div></div>';
    }
    if (c.connected) {
      var seen = c.last_seen ? 'Last visit ' + esc(day(new Date(c.last_seen * 1000).toISOString())) : 'Waiting for its first visit, Monday morning';
      return '<div class="sdk-cl" data-sdk-claude><div class="clh"><span class="ic">' + SPARK + '</span><div><span class="live"><i></i>Claude is connected</span><strong>Ideas arrive here by themselves</strong><small>' + seen + '. It can only add ideas to your list; nothing goes live without you.</small></div></div>'
        + '<div class="row"><button type="button" class="sdk-ghost sdk-small" data-sdk-keynew>New key</button><button type="button" class="sdk-ghost sdk-small" data-sdk-keyoff>Turn off</button></div></div>';
    }
    return '<div class="sdk-cl" data-sdk-claude><div class="clh"><span class="ic">' + SPARK + '</span><div><strong>Let Claude bring the ideas</strong><small>Connect once and every Monday’s suggestions land on this desk by themselves. No files, no uploads.</small></div></div>'
      + '<div class="row"><button type="button" class="sdk-go" data-sdk-keynew>' + SPARK.replace('<svg', '<svg style="fill:currentColor;stroke:none"') + 'Connect Claude</button></div></div>';
  }

  function fileHtml(d, last) {
    return '<label class="sdk-mini' + (st.importing ? ' busy' : '') + '" data-sdk-drop>'
      + svg('<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>').replace('<svg', '<svg width="18" height="18" style="fill:none;stroke:currentColor;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round"')
      + '<span>' + (st.importing ? 'Adding the ideas…' : 'Have a file instead? Drop it here') + '</span>'
      + '<input type="file" accept=".json,application/json" data-sdk-file aria-label="Choose the researcher’s file" title="' + last + '">'
      + '</label>';
  }

  /* ───────────── the dashboard ───────────── */

  var PAL = ['#d6457a', '#5a63e6', '#0f8f4b', '#e8792b', '#8b5cf6', '#0e98b0', '#c2412d', '#4d7c0f'];
  function hue(t) { var h = 0; t = String(t); for (var i = 0; i < t.length; i++) h = (h * 31 + t.charCodeAt(i)) >>> 0; return PAL[h % PAL.length]; }

  function posHtml(n) {
    if (!n) return '<span class="sdk-pos p0">—<small>not yet</small></span>';
    var c = n <= 3 ? 'p1' : (n <= 10 ? 'p2' : (n <= 20 ? 'p3' : 'p4'));
    var l = n <= 3 ? 'top 3' : (n <= 10 ? 'page 1' : (n <= 20 ? 'page 2' : 'page ' + Math.ceil(n / 10)));
    return '<span class="sdk-pos ' + c + '">' + n + '<small>' + l + '</small></span>';
  }
  function moveHtml(now, was) {
    if (was === 'new') return '<span class="sdk-mv nw">New</span>';
    if (!now && !was) return '<span class="sdk-mv eq">—</span>';
    if (now && !was) return '<span class="sdk-mv up">▲ In</span>';
    if (!now && was) return '<span class="sdk-mv dn">▼ Out</span>';
    var d = was - now;
    return d > 0 ? '<span class="sdk-mv up">▲ ' + d + '</span>' : (d < 0 ? '<span class="sdk-mv dn">▼ ' + (-d) + '</span>' : '<span class="sdk-mv eq">—</span>');
  }

  function raceHtml(dash) {
    var race = dash.race || [];
    var head = function (sub, ring) {
      return '<div class="sdk-ph"><span class="ic" style="background:linear-gradient(135deg,#f5b73b,#e8792b)">' + svg('<path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/>') + '</span>'
        + '<div><h3>Race for Google</h3><p>' + sub + '</p></div><span class="sp"></span>' + (ring || '') + '</div>';
    };
    if (!race.length) {
      return '<section class="sdk-pn">' + head('The searches you want to win, and who is ahead of you')
        + '<div class="sdk-wait"><div class="sdk-ghost-row"></div><div class="sdk-ghost-row"></div><div class="sdk-ghost-row"></div><p>Claude fills this in with its Monday round: each search, your position and the shops ahead of you.</p></div></section>';
    }
    var p1 = race.filter(function (r) { return r.position && r.position <= 10; }).length, pct = Math.round(p1 / race.length * 100);
    var ring = '<div class="sdk-ring" style="background:conic-gradient(#0f8f4b ' + (pct * 3.6) + 'deg,#e4e8f0 0)" title="' + p1 + ' of ' + race.length + ' searches on page one"><b>' + p1 + '/' + race.length + '<small>page one</small></b></div>';
    var seen = race[0] && race[0].checked ? day(race[0].checked) : day(dash.race_at);
    var rows = race.slice().sort(function (a, b) { return (a.position || 999) - (b.position || 999); }).map(function (r) {
      var leaders = (r.leaders || []).map(function (d) { return '<span title="' + esc(d) + '"><i style="background:' + hue(d) + '">' + esc(d.charAt(0).toUpperCase()) + '</i>' + esc(d) + '</span>'; }).join('');
      return '<div class="sdk-rr">' + posHtml(r.position)
        + '<div class="sdk-kw">' + esc(r.keyword) + '<small>' + (r.url ? esc(short(r.url)) : 'no page of ours yet') + '</small></div>' + moveHtml(r.position, r.was)
        + (leaders ? '<div class="sdk-ld">' + (r.position && r.position <= 1 ? '<span class="you">You lead</span> then ' : 'Ahead of you:') + leaders + '</div>' : '') + '</div>';
    }).join('');
    return '<section class="sdk-pn">' + head('As Claude saw Google' + (seen ? ' on ' + esc(seen) : '') + '. Best positions first.', ring) + '<div class="sdk-rc">' + rows + '</div></section>';
  }

  function progressHtml(dash) {
    var w = dash.weeks || [], max = 1, tot = {article: 0, link: 0, meta: 0};
    w.forEach(function (x) { max = Math.max(max, x.sent, x.article + x.link + x.meta); tot.article += x.article; tot.link += x.link; tot.meta += x.meta; });
    var bars = w.map(function (x, i) {
      var live = x.article + x.link + x.meta, h = function (n) { return (n / max * 100).toFixed(1) + '%'; };
      return '<div class="sdk-cb" title="Week of ' + esc(day(x.week)) + ': ' + x.sent + ' ideas sent, ' + live + ' live">'
        + '<span class="snt" style="height:' + h(x.sent) + '"></span>'
        + (live ? '<span class="stk" style="height:' + h(live) + ';animation-delay:' + (i * 60) + 'ms"><i class="c-art" style="flex:' + x.article + '"></i><i class="c-lnk" style="flex:' + x.link + '"></i><i class="c-met" style="flex:' + x.meta + '"></i></span><em style="bottom:calc(' + h(live) + ' + 4px)">' + live + '</em>' : '')
        + '</div>';
    }).join('');
    return '<section class="sdk-pn"><div class="sdk-ph"><span class="ic" style="background:linear-gradient(135deg,#7c8cff,#d6457a)">' + svg('<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>') + '</span>'
      + '<div><h3>Your progress</h3><p>What went live on your shop, the last 8 weeks</p></div></div>'
      + '<div class="sdk-tot"><div><b>' + tot.article + '</b><span><i class="c-art"></i>articles</span></div><div><b>' + tot.link + '</b><span><i class="c-lnk"></i>links</span></div><div><b>' + tot.meta + '</b><span><i class="c-met"></i>titles</span></div></div>'
      + '<div class="sdk-ch">' + bars + '</div><div class="sdk-cl8">' + w.map(function (x) { return '<span>' + esc(day(x.week)) + '</span>'; }).join('') + '</div>'
      + '<div class="sdk-lg"><span><i class="c-snt"></i>ideas Claude sent</span><span><i class="c-art"></i>article</span><span><i class="c-lnk"></i>link</span><span><i class="c-met"></i>title</span></div></section>';
  }

  function dashHtml(dash) { return '<div class="sdk-dash">' + raceHtml(dash) + progressHtml(dash) + '</div>'; }

  function noteHtml() {
    var n = st.note; if (!n) return '';
    var saved = (n.saved || []).length, refused = n.refused || [];
    var head = saved ? saved + ' new idea' + (saved === 1 ? '' : 's') + ' added' + (n.round ? ' from ' + esc(n.round) : '') : 'Nothing new was added';
    return '<div class="sdk-note" role="status"><div class="h"><span class="dot' + (refused.length ? ' warn' : '') + '"></span><span>' + head
      + (refused.length ? ' · ' + refused.length + ' left out' : '') + '</span><button type="button" data-sdk-closenote aria-label="Close">×</button></div>'
      + (refused.length ? '<ul>' + refused.map(function (r) { return '<li>' + (r.title ? '<b>' + esc(r.title) + '</b> — ' : '') + esc(r.error) + '</li>'; }).join('') + '</ul>' : '')
      + '</div>';
  }

  function barHtml(d) {
    var c = d.counts || {};
    return '<div class="sdk-bar"><div class="sdk-seg" role="tablist">' + TABS.map(function (t) {
        var n = c[t[0]] || 0;
        return '<button type="button" role="tab" aria-selected="' + (st.tab === t[0]) + '" data-sdk-tab="' + t[0] + '" class="' + (st.tab === t[0] ? 'on' : '') + '">' + t[1] + (t[0] === 'pending' && n ? '<i>' + n + '</i>' : '') + '</button>';
      }).join('') + '</div>'
      + '<div class="sdk-chips">' + KINDS.map(function (k) {
        return '<button type="button" data-sdk-kind="' + k[0] + '" class="' + (st.kind === k[0] ? 'on' : '') + '">' + k[1] + '</button>';
      }).join('') + '</div></div>';
  }

  function google(title, desc, url) {
    return '<div class="sdk-g"><div class="site"><i></i><span>' + esc(host()) + ' › ' + esc(crumbs(url)) + '</span></div>'
      + '<div class="t">' + esc(title) + '</div><div class="d">' + esc(desc) + '</div></div>';
  }

  function productsHtml(list) {
    if (!list || !list.length) return '';
    return '<div><div class="sdk-cap">Products in this article</div><div class="sdk-prods">' + list.map(function (q) {
      return '<a class="sdk-prod" href="' + esc(safeUrl(q.url)) + '" target="_blank" rel="noopener"><span class="ph' + (q.thumb ? '' : ' no') + '">'
        + (q.thumb ? '<img src="' + esc(safeUrl(q.thumb)) + '" alt="" loading="lazy" width="128" height="128">' : esc(String(q.name || '?').charAt(0).toUpperCase()))
        + (q.live ? '' : '<span class="off">Sold out</span>') + '</span><span class="nm">' + esc(q.name) + '</span></a>';
    }).join('') + '</div></div>';
  }

  // The poster the owner approves (29 Dec: "don't give anything for approval without images").
  function coverHtml(x, cap) {
    return '<div><div class="sdk-cap">' + esc(cap) + '</div>' + (x.cover_url
      ? '<figure class="sdk-cover"><img src="' + esc(safeUrl(x.cover_url)) + '" alt="" width="1600" height="800" loading="lazy" decoding="async"></figure>'
      : '<div class="sdk-cover no">No cover with this card</div>') + '</div>';
  }

  function coverBody(p) {
    return '<div class="sdk-two">' + coverHtml(p.payload || {}, 'The new cover') + '<div><div class="sdk-cap">For the article</div><div class="sdk-facts"><span class="sdk-fact">' + a(p.target_url, short(p.target_url)) + '</span></div></div></div>';
  }

  function articleBody(p) {
    var x = p.payload || {}, facts = [];
    if (x.format) facts.push('<span class="sdk-fact">Format: ' + esc(x.format.replace(/-/g, ' ')) + '</span>');
    if (x.concern) facts.push('<span class="sdk-fact">For ' + esc(x.concern.replace(/-/g, ' ')) + '</span>');
    if ((x.faq || []).length) facts.push('<span class="sdk-fact">' + x.faq.length + ' questions answered</span>');
    if ((x.sources || []).length) facts.push('<span class="sdk-fact">' + x.sources.length + ' source' + (x.sources.length === 1 ? '' : 's') + ' checked</span>');
    (x.links_in || []).slice(0, 3).forEach(function (l) { facts.push('<span class="sdk-fact">Link to it from&nbsp;' + a(l.from, short(l.from)) + '</span>'); });
    return '<div class="sdk-two"><div><div class="sdk-cap">How it will look on Google</div>' + google(x.meta_title || x.headline || x.title || p.title, x.meta_description || x.excerpt || '', p.target_url) + '</div>'
      + '<div><div class="sdk-cap">The new page</div><div class="sdk-facts"><span class="sdk-fact">' + a(p.target_url, short(p.target_url)) + '</span>' + facts.join('') + '</div></div></div>'
      + coverHtml(x, 'The cover') + productsHtml(x.products);
  }

  function linkBody(p) {
    var x = p.payload || {}, s = esc(x.sentence || ''), an = esc(x.anchor || ''), i = an ? s.indexOf(an) : -1;
    var para = i < 0 ? s : s.slice(0, i) + '<span class="new">' + an + '</span><span class="tag">NEW LINK</span>' + s.slice(i + an.length);
    return '<div class="sdk-path"><div class="sdk-page"><small>In the article</small>' + a(p.target_url, short(p.target_url)) + '</div>'
      + '<span class="sdk-arrow">' + svg('<path d="M5 12h14M13 6l6 6-6 6"/>') + '</span>'
      + '<div class="sdk-page"><small>Goes to</small>' + a(x.url, short(x.url)) + '</div></div>'
      + '<div><div class="sdk-cap">Exactly where' + (x.position ? ' · ' + esc(x.position) : '') + '</div><div class="sdk-para">' + para + '</div></div>';
  }

  function meter(id, kind, len, lim, label) {
    var pct = Math.min(100, Math.round(len / lim * 100)), cls = len > lim ? ' over' : (len > lim * .9 ? ' near' : '');
    return '<div class="sdk-meter' + cls + '" data-sdk-m="' + kind + id + '"><b>' + label + '</b><span class="tr"><i style="width:' + pct + '%"></i></span><span class="n">' + len + ' / ' + lim + '</span></div>';
  }

  function pageKind(t) { return t === 'category' ? 'collection' : (t === 'post' ? 'article' : (t || 'page')); }

  function metaBody(p) {
    var x = p.payload || {};
    if (p.status !== 'pending') return '<div class="sdk-two"><div><div class="sdk-cap">New</div>' + google(x.meta_title, x.meta_description, p.target_url) + '</div><div><div class="sdk-cap">Before</div>' + google(x.current_title || '(the page name)', x.current_description || '(written automatically)', p.target_url) + '</div></div>';
    return '<div class="sdk-two"><div><div class="sdk-cap">How it will look on Google · tap the words to change them</div>'
      + '<div class="sdk-g"><div class="site"><i></i><span>' + esc(host()) + ' › ' + esc(crumbs(p.target_url)) + '</span></div>'
      + '<label class="sdk-edit"><textarea class="t" rows="2" data-sdk-mt="' + p.id + '" maxlength="70" aria-label="Google title">' + esc(x.meta_title) + '</textarea></label>'
      + '<label class="sdk-edit"><textarea rows="2" data-sdk-md="' + p.id + '" maxlength="170" aria-label="Google description">' + esc(x.meta_description) + '</textarea></label></div>'
      + meter(p.id, 't', (x.meta_title || '').length, 60, 'Title') + meter(p.id, 'd', (x.meta_description || '').length, 155, 'Description') + '</div>'
      + '<div><div class="sdk-cap">The page</div><div class="sdk-facts"><span class="sdk-fact">' + a(p.target_url, short(p.target_url)) + '</span><span class="sdk-fact">' + esc(pageKind(p.target_type)) + '</span></div>'
      + '<div style="margin-top:14px" class="sdk-was">Title on Google now: <s>' + esc(x.current_title || 'the page name') + '</s><br>Description now: ' + esc(x.current_description || 'written automatically') + '</div>'
      + '<p class="sdk-hint">Google shows about 60 characters of a title and 155 of a description.</p></div></div>';
  }

  function noHtml(p) {
    var on = st.reasons[p.id] || '';
    return '<div class="sdk-no"><p>What’s wrong with it? Your researcher won’t suggest it again.</p>'
      + '<div class="chips">' + REASONS.map(function (r) { return '<button type="button" data-sdk-why="' + esc(r) + '" class="' + (on === r ? 'on' : '') + '">' + esc(r) + '</button>'; }).join('') + '</div>'
      + '<textarea data-sdk-whytext="' + p.id + '" placeholder="Or say it in your own words (optional)"></textarea>'
      + '<div class="row"><button type="button" class="rej" data-sdk-reject="' + p.id + '">Reject it</button><button type="button" class="sdk-ghost" data-sdk-cancel>Keep it</button></div></div>';
  }

  function actHtml(p) {
    if (p.status !== 'pending') {
      var ok = p.status === 'applied' || p.status === 'read';
      return (p.result ? '<div class="sdk-res' + (ok ? ' ok' : ' bad') + '">' + (ok ? TICK : CROSS) + '<span>' + esc(p.result) + '</span></div>' : '')
        + (p.note ? '<div class="sdk-res bad">' + CROSS + '<span>Your reason: ' + esc(p.note) + '</span></div>' : '')
        + (p.type === 'article' || p.type === 'report' ? '<div class="sdk-act"><button type="button" class="sdk-read" data-sdk-sheet="' + p.id + '">' + (p.type === 'report' ? 'Read the report' : 'Read the article') + '</button></div>' : '');
    }
    if (st.no === p.id) return noHtml(p);
    var b = st.busy === p.id ? ' disabled' : '', read = (p.type === 'article' || p.type === 'report') ? '<button type="button" class="sdk-read" data-sdk-sheet="' + p.id + '"' + b + '>' + (p.type === 'report' ? 'Read the report' : 'Read the article') + '</button>' : '';
    if (p.type === 'article') return '<div class="sdk-act"><button type="button" class="sdk-go" data-sdk-ok="' + p.id + '" data-publish="1"' + b + '>' + TICK + 'Publish it</button><button type="button" class="sdk-soft" data-sdk-ok="' + p.id + '" data-publish="0"' + b + '>Save as draft</button>' + read + '<span class="sp"></span><button type="button" class="sdk-ghost" data-sdk-no="' + p.id + '"' + b + '>Not this one</button></div>';
    if (p.type === 'report') return '<div class="sdk-act">' + read + '<button type="button" class="sdk-soft" data-sdk-ok="' + p.id + '"' + b + '>Mark as read</button></div>';
    return '<div class="sdk-act"><button type="button" class="sdk-go" data-sdk-ok="' + p.id + '"' + b + '>' + TICK + (p.type === 'link' ? 'Add this link' : p.type === 'cover' ? 'Use this cover' : 'Use this title') + '</button><span class="sp"></span><button type="button" class="sdk-ghost" data-sdk-no="' + p.id + '"' + b + '>Not this one</button></div>';
  }

  function kindOf(p) { return p.type === 'article' && p.payload && p.payload.kind === 'routine' ? 'routine' : p.type; }

  function cardHtml(p) {
    var k = kindOf(p);
    return '<article class="sdk-c t-' + k + '" data-sdk-card="' + p.id + '">'
      + '<div class="sdk-head"><span class="sdk-ico">' + svg(ICON[k]) + '</span><div style="min-width:0">'
      + '<div class="sdk-kicker"><span class="ty">' + TYPE[k] + '</span>' + (p.keyword ? '<span class="kw">“' + esc(p.keyword) + '”</span>' : '') + '<span>' + esc(day(p.created_at)) + '</span></div>'
      + '<h3>' + esc(p.title) + '</h3></div></div>'
      + (p.why ? '<div class="sdk-why"><b>Why it’s worth it</b>' + esc(p.why) + '</div>' : '')
      + (p.type === 'article' ? articleBody(p) : p.type === 'link' ? linkBody(p) : p.type === 'cover' ? coverBody(p) : p.type === 'meta' ? metaBody(p) : '')
      + actHtml(p)
      + '</article>';
  }

  function emptyHtml() {
    if (st.tab !== 'pending') return '<div class="sdk-empty"><h3>Nothing here yet</h3><p>Ideas you decide on in “Waiting for you” land here.</p></div>';
    return '<div class="sdk-empty">'
      + '<svg width="72" height="72" viewBox="0 0 72 72" aria-hidden="true"><defs><linearGradient id="sdkg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f06292"/><stop offset="1" stop-color="#9575cd"/></linearGradient></defs><circle cx="36" cy="36" r="34" fill="url(#sdkg)" opacity=".14"/><path d="M36 14l5 13 13 5-13 5-5 13-5-13-13-5 13-5z" fill="url(#sdkg)"/><circle cx="54" cy="18" r="3" fill="#ffb74d"/><circle cx="18" cy="54" r="2.5" fill="#4f8cff"/></svg>'
      + '<h3>You’re all caught up</h3><p>When this Monday’s file arrives, drop it in the box above and your researcher’s ideas will appear here.</p>'
      + '<div class="sdk-steps"><div><b>1</b>Every Monday your researcher studies Google: where you’re losing, easy searches to win, gaps your competitors leave.</div>'
      + '<div><b>2</b>You get one file in the Claude app, with articles, links and titles, each with the reason and the exact spot.</div>'
      + '<div><b>3</b>Drop it here. Tap <strong>Publish</strong> or <strong>Not this one</strong>. Nothing changes on the shop without you.</div></div></div>';
  }

  function draw() {
    var el = frame(); if (!el) return;
    if (!st.data) { el.innerHTML = st.err ? '<div class="sdk-empty"><h3>Couldn’t open the desk</h3><p>' + esc(st.err) + '</p></div>' : '<div class="sdk-empty"><p>Opening your desk…</p></div>'; return; }
    var list = (st.data.proposals || []).filter(function (p) { return st.kind === 'all' || p.type === st.kind; });
    el.innerHTML = heroHtml(st.data) + noteHtml() + dashHtml(st.data.dashboard || {}) + barHtml(st.data)
      + (st.err ? '<div class="sdk-note"><div class="h"><span class="dot warn"></span>' + esc(st.err) + '</div></div>' : '')
      + '<div class="sdk-list">' + (list.length ? list.map(cardHtml).join('') : emptyHtml()) + '</div>';
  }

  function find(id) { return ((st.data && st.data.proposals) || []).filter(function (p) { return p.id === id; })[0]; }

  /* ───────────── the reading sheet ───────────── */

  function sheetDoc(p) {
    var x = p.payload || {};
    var css = 'body{margin:0;background:#fff;color:#2a2422;font:18px/1.75 Georgia,"Times New Roman",serif}main{max-width:680px;margin:0 auto;padding:40px 22px 60px}'
      + '.k{font:700 12px/1 Arial,sans-serif;letter-spacing:.12em;text-transform:uppercase;color:#c13e63}h1{font:700 36px/1.18 Georgia,serif;margin:12px 0 10px;letter-spacing:-.01em}'
      + '.ex{font-size:19px;color:#6b6260;margin:0 0 26px}h2{font:700 24px/1.3 Georgia,serif;margin:34px 0 10px}h3{font:700 19px/1.35 Arial,sans-serif;margin:24px 0 6px}'
      + 'a{color:#c13e63}ol,ul{padding-inline-start:22px}li{margin:6px 0}table{border-collapse:collapse;width:100%;font-size:15px}td,th{border:1px solid #eee;padding:8px}'
      + '.pr{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:14px;margin-top:12px}.pr a{text-decoration:none;color:#2a2422;font:600 13px/1.35 Arial,sans-serif}'
      + '.pr img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:14px;background:#f6f2f0;display:block;margin-bottom:6px}.faq h3{font-size:17px}.cv{display:block;width:100%;height:auto;border-radius:16px;margin:0 0 18px}';
    var body;
    if (p.type === 'report') body = '<div class="k">Weekly report</div><h1>' + esc(p.title) + '</h1>' + (x.html || '');
    else {
      body = '<div class="k">' + esc(TYPE[kindOf(p)]) + '</div><h1>' + esc(x.headline || x.title || p.title) + '</h1>' + (x.cover_url ? '<img class="cv" src="' + esc(safeUrl(x.cover_url)) + '" alt="" width="1600" height="800">' : '') + (x.excerpt ? '<p class="ex">' + esc(x.excerpt) + '</p>' : '') + (x.body || '');
      if ((x.products || []).length) body += '<h2>Shop the products</h2><div class="pr">' + x.products.map(function (q) { return '<a href="' + esc(safeUrl(q.url)) + '">' + (q.thumb ? '<img src="' + esc(safeUrl(q.thumb)) + '" alt="">' : '') + esc(q.name) + '</a>'; }).join('') + '</div>';
      if ((x.faq || []).length) body += '<div class="faq"><h2>Frequently asked questions</h2>' + x.faq.map(function (f) { return '<h3>' + esc(f.q) + '</h3><p>' + esc(f.a) + '</p>'; }).join('') + '</div>';
    }
    return '<!doctype html><meta charset="utf-8"><base href="' + esc(location.origin) + '/" target="_blank"><style>' + css + '</style><main>' + body + '</main>';
  }

  function openSheet(p) {
    closeSheet();
    var w = document.createElement('div');
    w.className = 'sdk-sheet'; w.setAttribute('data-sdk-sheetwrap', ''); w.setAttribute('role', 'dialog'); w.setAttribute('aria-modal', 'true'); w.setAttribute('aria-label', p.title);
    var foot = p.status !== 'pending' ? '' : (p.type === 'article'
      ? '<button type="button" class="sdk-ghost" data-sdk-no="' + p.id + '">Not this one</button><button type="button" class="sdk-soft" data-sdk-ok="' + p.id + '" data-publish="0">Save as draft</button><button type="button" class="sdk-go" data-sdk-ok="' + p.id + '" data-publish="1">' + TICK + 'Publish it</button>'
      : '<button type="button" class="sdk-soft" data-sdk-ok="' + p.id + '">Mark as read</button>');
    /* sandbox without allow-scripts or allow-same-origin: the researcher's HTML cannot run anything. */
    w.innerHTML = '<div class="pn"><div class="hd"><b>' + esc(p.title) + '</b><button type="button" data-sdk-closesheet aria-label="Close">×</button></div>'
      + '<iframe sandbox="allow-popups allow-popups-to-escape-sandbox" title="Preview"></iframe><div class="ft">' + foot + '</div></div>';
    w.querySelector('iframe').srcdoc = sheetDoc(p);
    document.body.appendChild(w);
    st.sheet = p.id;
    var c = w.querySelector('[data-sdk-closesheet]'); if (c) c.focus();
  }
  function closeSheet() { var w = document.querySelector('[data-sdk-sheetwrap]'); if (w) w.remove(); st.sheet = 0; }

  /* ───────────── actions ───────────── */

  async function decide(id, path, body) {
    st.busy = id;
    var el = document.querySelector('[data-sdk-card="' + id + '"]');
    try {
      var r = await api('POST', '/' + id + path, body);
      say(r.message || 'Done.');
      closeSheet();
      if (el) { el.classList.add('gone'); await new Promise(function (res) { setTimeout(res, 320); }); }
    } catch (x) { say(x.message); closeSheet(); }
    st.busy = 0; st.no = 0;
    await load();
  }

  async function importFile(file) {
    if (!file || st.importing) return;
    if (file.size > 2000000) { st.note = {saved: [], refused: [{title: file.name, error: 'That file is too big to be a researcher’s round.'}]}; draw(); return; }
    st.importing = true; st.note = null; draw();
    try {
      var text = await file.text();
      st.note = await api('POST', '/import', {text: text, name: file.name});
    } catch (x) { st.note = {saved: [], refused: [{title: file.name, error: x.message}]}; }
    st.importing = false; st.tab = 'pending'; st.kind = 'all';
    await load();
  }

  document.addEventListener('click', async function (e) {
    var t = e.target instanceof Element ? e.target : null;
    if (!t) return;
    var inSheet = t.closest('[data-sdk-sheetwrap]');
    if (!t.closest('[data-sdk]') && !inSheet) return;
    var b;
    if (inSheet && (t === inSheet || t.closest('[data-sdk-closesheet]'))) { closeSheet(); return; }
    if ((b = t.closest('[data-sdk-tab]'))) { st.tab = b.getAttribute('data-sdk-tab'); st.data = null; st.no = 0; draw(); await load(); return; }
    if ((b = t.closest('[data-sdk-kind]'))) { st.kind = b.getAttribute('data-sdk-kind'); draw(); return; }
    if (t.closest('[data-sdk-closenote]')) { st.note = null; draw(); return; }
    if ((b = t.closest('[data-sdk-keynew]'))) {
      if (st.data && st.data.claude && st.data.claude.connected && !confirm('Make a new key? The one saved in Claude stops working until you replace it.')) return;
      b.disabled = true;
      try { st.key = (await api('POST', '/key')).key; st.copied = false; } catch (x) { say(x.message); }
      await load(); return;
    }
    if (t.closest('[data-sdk-keyoff]')) {
      if (!confirm('Turn off Claude? It will not be able to send ideas until you connect again.')) return;
      try { await api('DELETE', '/key'); say('Claude is turned off.'); } catch (x) { say(x.message); }
      await load(); return;
    }
    if (t.closest('[data-sdk-copy]')) {
      var kt = document.querySelector('[data-sdk-keytext]'), val = kt ? kt.textContent : '';
      try { await navigator.clipboard.writeText(val); st.copied = true; } catch (x) {
        var rg = document.createRange(); if (kt) { rg.selectNodeContents(kt); var sl = getSelection(); sl.removeAllRanges(); sl.addRange(rg); } say('Press Ctrl+C (or Cmd+C) to copy.');
      }
      if (st.copied) draw();
      return;
    }
    if (t.closest('[data-sdk-keydone]')) { st.key = ''; st.copied = false; draw(); return; }
    if ((b = t.closest('[data-sdk-sheet]'))) { var sp = find(+b.getAttribute('data-sdk-sheet')); if (sp) openSheet(sp); return; }
    if ((b = t.closest('[data-sdk-no]'))) {
      closeSheet(); st.no = +b.getAttribute('data-sdk-no'); draw();
      var c = document.querySelector('[data-sdk-card="' + st.no + '"]'); if (c) c.scrollIntoView({block: 'nearest', behavior: 'smooth'});
      return;
    }
    if (t.closest('[data-sdk-cancel]')) { st.no = 0; draw(); return; }
    if ((b = t.closest('[data-sdk-why]'))) {
      var r = b.getAttribute('data-sdk-why'); st.reasons[st.no] = st.reasons[st.no] === r ? '' : r;
      b.parentNode.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-sdk-why') === st.reasons[st.no]); });
      return;
    }
    if ((b = t.closest('[data-sdk-reject]'))) {
      var nid = +b.getAttribute('data-sdk-reject'), tx = document.querySelector('[data-sdk-whytext="' + nid + '"]');
      var note = [st.reasons[nid] || '', tx ? tx.value.trim() : ''].filter(Boolean).join(' — ');
      b.disabled = true;
      await decide(nid, '/reject', {note: note});
      return;
    }
    if ((b = t.closest('[data-sdk-ok]'))) {
      var id = +b.getAttribute('data-sdk-ok'), p = find(id); if (!p || st.busy) return;
      var body = {};
      if (p.type === 'article') body.publish = b.getAttribute('data-publish') === '1';
      if (p.type === 'meta') {
        var mt = document.querySelector('[data-sdk-mt="' + id + '"]'), md = document.querySelector('[data-sdk-md="' + id + '"]');
        body.meta_title = mt ? mt.value.replace(/\s+/g, ' ').trim() : ''; body.meta_description = md ? md.value.replace(/\s+/g, ' ').trim() : '';
      }
      b.disabled = true;
      await decide(id, '/approve', body);
    }
  });

  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && st.sheet) closeSheet(); });

  document.addEventListener('change', function (e) {
    var t = e.target instanceof Element ? e.target : null;
    if (t && t.matches('[data-sdk-file]') && t.files && t.files[0]) { importFile(t.files[0]); t.value = ''; }
  });

  document.addEventListener('input', function (e) {
    var t = e.target instanceof Element ? e.target : null;
    if (!t || !t.closest('[data-sdk]')) return;
    var id = t.getAttribute('data-sdk-mt') || t.getAttribute('data-sdk-md'); if (!id) return;
    var isT = t.hasAttribute('data-sdk-mt'), lim = isT ? 60 : 155, m = document.querySelector('[data-sdk-m="' + (isT ? 't' : 'd') + id + '"]');
    if (m) {
      var len = t.value.length;
      m.className = 'sdk-meter' + (len > lim ? ' over' : (len > lim * .9 ? ' near' : ''));
      m.querySelector('i').style.width = Math.min(100, Math.round(len / lim * 100)) + '%';
      m.querySelector('.n').textContent = len + ' / ' + lim;
    }
  });

  /* Drop the file anywhere on the screen, not only on the box. */
  function veil(on) {
    var v = document.querySelector('[data-sdk-veil]');
    if (on && !v) { v = document.createElement('div'); v.className = 'sdk-veil'; v.setAttribute('data-sdk-veil', ''); v.innerHTML = '<div>Drop to add your researcher’s ideas</div>'; document.body.appendChild(v); }
    if (v) v.classList.toggle('on', !!on);
  }
  function hasFile(e) { return !!(e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0); }
  document.addEventListener('dragenter', function (e) { if (!root() || !hasFile(e)) return; e.preventDefault(); st.drag++; veil(true); });
  document.addEventListener('dragover', function (e) { if (!root() || !hasFile(e)) return; e.preventDefault(); });
  document.addEventListener('dragleave', function (e) { if (!root() || !hasFile(e)) return; st.drag = Math.max(0, st.drag - 1); if (!st.drag) veil(false); });
  document.addEventListener('drop', function (e) {
    if (!root() || !hasFile(e)) return;
    e.preventDefault(); st.drag = 0; veil(false);
    importFile(e.dataTransfer.files[0]);
  });

  function addNavEntry() {
    window.kbbAddNavEntry({
      screen: SCREEN,
      label: 'SEO Desk',
      icon: '<path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z"/>',
      group: 'Store',
      after: ['seokeywords', 'seo', 'search']
    });
  }

  var previousGo = window.go;
  window.go = function (id) {
    if (id !== SCREEN) { closeSheet(); veil(false); return previousGo.apply(this, arguments); }
    document.querySelectorAll('.side .nav-item').forEach(function (b) { b.classList.toggle('on', b.dataset.go === SCREEN); });
    var group = document.querySelector('#nav .nav-group[data-sec="Store"]');
    if (group) group.classList.add('open');
    var crumb = document.querySelector('#crumb'), title = document.querySelector('#ptitle');
    if (crumb) crumb.textContent = 'Store';
    if (title) title.textContent = 'SEO Desk';
    var side = document.querySelector('#side');
    if (side) side.classList.remove('open');
    var hostEl = document.getElementById('content');
    if (hostEl) hostEl.innerHTML = '';
    st.data = null; st.note = null; st.no = 0;
    draw();
    load();
    return undefined;
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', addNavEntry);
  else addNavEntry();
})();
