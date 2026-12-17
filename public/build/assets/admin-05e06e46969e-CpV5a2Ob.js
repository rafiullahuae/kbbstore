
(function(){
  'use strict';

  var BASE = window.location.pathname.replace(/\/+$/, '');
  var S = {data:null, sel:null, draft:null, dirty:false, busy:false, msg:'', adding:false, results:[], loading:false};
  var host = null;

  function cookie(n){ var m = document.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? decodeURIComponent(m[1]) : ''; }
  function esc(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function say(m){ try { window.toast(m); } catch (e) {} }
  async function api(path, method, body){
    var o = {method: method || 'GET', credentials:'same-origin', headers:{'Accept':'application/json','X-XSRF-TOKEN':cookie('XSRF-TOKEN')}};
    if (body !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    var r = await fetch(BASE.replace(/\/[^\/]*$/, '') + '/admin-api/banners/brand' + path, o);
    var d = null; try { d = await r.json(); } catch (e) {}
    if (!r.ok) { var err = new Error((d && (d.error || d.message)) || ('HTTP ' + r.status)); err.status = r.status; throw err; }
    return d || {};
  }
  function why(e){
    if (e && e.status === 403) return 'Your role cannot change banners.';
    if (e && e.status === 404) return 'Not in the route table yet: clear the cache (Platform → Cache) and reload.';
    return (e && e.message) || 'That did not complete. Try again.';
  }
  function live(){ return host && document.body.contains(host); }
  function find(id){ var l = (S.data && S.data.banners) || []; for (var i = 0; i < l.length; i++) if (l[i].id === id) return l[i]; return null; }
  function copy(b){ return JSON.parse(JSON.stringify(b)); }
  function pick(id){
    if (S.dirty && !confirm('You have unsaved changes on this banner. Leave them?')) return;
    var b = find(id); S.sel = id; S.draft = b ? copy(b) : null; S.dirty = false; S.msg = ''; paint();
  }

  async function load(){
    if (S.loading) return; S.loading = true;
    try {
      S.data = await api('');
      var first = S.data.banners && S.data.banners[0];
      if (S.sel === null && first) { S.sel = first.id; S.draft = copy(first); }
    } catch (e) { S.msg = why(e); }
    S.loading = false;
    if (live()) paint();
  }

  function listView(){
    var l = S.data.banners;
    if (!l.length) return '<div class="bbr-empty">No brand banners yet. Use “+ Add banner” to make one for a product.</div>';
    return '<ul>' + l.map(function(b, i){
      var name = esc(b.product || '(product not found)');
      return '<li class="' + (b.id === S.sel ? 'cur' : '') + '" data-id="' + b.id + '" draggable="true" style="--c:' + esc(b.colors[0]) + '">'
        + '<span class="gr" title="Drag to move" aria-hidden="true">⋮⋮</span>'
        + '<input class="ps" type="number" inputmode="numeric" min="1" max="' + l.length + '" value="' + (i + 1) + '" data-pos aria-label="Position (1 to ' + l.length + ')" title="Position: type a number and press Enter">'
        + '<span class="bbr-tg" title="Show on website"><input type="checkbox" aria-label="Show on website" data-on ' + (b.active ? 'checked' : '') + '><i></i></span>'
        + (b.thumb ? '<img alt="" src="' + esc(b.thumb) + '" loading="lazy">' : '<span class="ph"></span>')
        + '<span class="nm"><small>' + esc(b.brand || '—') + '</small><span title="' + name + '">' + name + '</span>'
        + (b.product_id && !b.product_live ? '<em>Product is not live: this banner will not show</em>' : '')
        + (!b.image ? '<em>No picture yet: this banner will not show</em>' : '') + '</span>'
        + '<button type="button" data-up aria-label="Move up" ' + (i === 0 ? 'disabled' : '') + '>↑</button>'
        + '<button type="button" data-dn aria-label="Move down" ' + (i === l.length - 1 ? 'disabled' : '') + '>↓</button>'
        + '<button type="button" data-del aria-label="Delete">✕</button></li>';
    }).join('') + '</ul>';
  }

  function num(label, k, i, v, min, max, step){
    return '<label>' + label + '<input type="number" data-el="' + i + '" data-k="' + k + '" value="' + esc(v) + '" min="' + min + '" max="' + max + '" step="' + step + '"></label>';
  }

  function editorView(){
    var d = S.draft;
    if (!d) return '<div class="bbr-ed"><div class="ro">Pick a banner on the left to edit it.</div></div>';
    var pics = (S.data.pictures || []);
    var els = (d.elements || []).map(function(e, i){
      return '<div class="bbr-el"><img alt="" src="' + esc(e.url || '') + '">'
        + '<label>Picture<select data-el="' + i + '" data-k="src">' + pics.map(function(p){ return '<option value="' + esc(p.src) + '"' + (p.src === e.src ? ' selected' : '') + '>' + esc(p.name) + '</option>'; }).join('')
        + (pics.some(function(p){ return p.src === e.src; }) ? '' : '<option value="' + esc(e.src) + '" selected>' + esc(e.src.split('/').pop()) + '</option>') + '</select></label>'
        + num('Left ↔ right', 'x', i, e.x, 0, 100, 1) + num('Up ↕ down', 'y', i, e.y, 0, 100, 1) + num('Size', 's', i, e.s, 2, 60, .5)
        + num('Turn °', 'r', i, e.r, -180, 180, 1) + num('Blur', 'blur', i, e.blur, 0, 4, .1) + num('Opacity', 'op', i, e.op, .3, 1, .05)
        + '<label>Show<span class="bbr-tg"><input type="checkbox" data-el="' + i + '" data-k="on" ' + (e.on !== false ? 'checked' : '') + '><i></i></span></label>'
        + '<button type="button" data-elx="' + i + '" aria-label="Remove ingredient">✕</button></div>';
    }).join('');
    var names = ['Background', 'Big word', 'Text', 'Accent', 'Light 1', 'Light 2'];
    return '<div class="bbr-ed">'
      + '<h4>' + esc((d.brand ? d.brand + ' — ' : '') + (d.product || '')) + '</h4>'
      + '<div class="ro">Product link and brand come live from the product. No price is shown. The button says “More from ' + esc(d.brand || 'the brand') + '” and opens the brand page unless you give it a link.</div>'
      + '<div class="bbr-pic" style="--c:' + esc(d.colors[0]) + '">' + (d.image_url ? '<img alt="" src="' + esc(d.image_url) + '">' : '')
      + '<button type="button" data-act="pic">Replace product picture</button>'
      + '<label style="display:flex;align-items:center;gap:8px;font-size:13px"><span class="bbr-tg"><input type="checkbox" data-f="small" ' + (d.small ? 'checked' : '') + '><i></i></span>Smaller product (wide or round packs)</label>'
      + '<button type="button" data-act="prod">Change product</button></div>'
      + (S.adding === 'prod' ? searchView() : '')
      + '<label>Big word<input type="text" data-f="word" value="' + esc(d.word) + '" maxlength="12"></label>'
      + '<label>Button link (empty = brand page)<input type="url" data-f="button_url" value="' + esc(d.button_url) + '" placeholder="https://… or /page/"></label>'
      + '<h5>English</h5>'
      + '<label class="w">Title (empty = product name)<input type="text" data-f="title" value="' + esc(d.title) + '" maxlength="160"></label>'
      + '<label>Side line<input type="text" data-f="side" value="' + esc(d.side) + '" maxlength="60"></label>'
      + '<label>Tags (comma separated, up to 4)<input type="text" data-f="tags" value="' + esc((d.tags || []).join(', ')) + '"></label>'
      + '<label class="w">Description<textarea data-f="description" maxlength="400">' + esc(d.description) + '</textarea></label>'
      + '<h5>Arabic (shown on /ar pages; empty = the English)</h5>'
      + '<label class="w">Title<input type="text" dir="rtl" data-f="title_ar" value="' + esc(d.title_ar) + '" maxlength="160"></label>'
      + '<label>Side line<input type="text" dir="rtl" data-f="side_ar" value="' + esc(d.side_ar) + '" maxlength="60"></label>'
      + '<label>Tags<input type="text" dir="rtl" data-f="tags_ar" value="' + esc((d.tags_ar || []).join(', ')) + '"></label>'
      + '<label class="w">Description<textarea dir="rtl" data-f="description_ar" maxlength="400">' + esc(d.description_ar) + '</textarea></label>'
      + '<h5>Colours</h5><div class="bbr-cl">' + names.map(function(n, i){ return '<label>' + n + '<input type="color" data-ci="' + i + '" value="' + esc(d.colors[i]) + '"></label>'; }).join('') + '</div>'
      + '<h5>Ingredient pictures (up to 8; they never sit on the product)</h5><div class="bbr-els">' + els + '</div>'
      + '<div class="bbr-ft" style="margin-top:0">' + ((d.elements || []).length < 8 ? '<button type="button" data-act="addel">+ Add ingredient</button><button type="button" data-act="upel">Upload a picture</button>' : '') + '</div>'
      + '<div class="bbr-ft"><button type="button" class="pri" data-act="save" ' + (S.dirty && !S.busy ? '' : 'disabled') + '>Save banner</button>'
      + '<button type="button" data-act="undo" ' + (S.dirty ? '' : 'disabled') + '>Undo changes</button><span class="msg">' + esc(S.msg) + '</span></div>'
      + '</div>';
  }

  function searchView(){
    return '<div class="w" style="grid-column:1/-1"><label>Find a product<input type="text" data-search placeholder="Type a product or brand name" autocomplete="off"></label>'
      + '<div class="bbr-res">' + S.results.map(function(p){ return '<button type="button" data-pid="' + p.id + '">' + esc(p.brand ? p.brand + ' · ' : '') + esc(p.name) + (p.live ? '' : ' <i>(not live)</i>') + '</button>'; }).join('') + '</div></div>';
  }

  function paint(){
    if (!live()) return;
    if (!S.data) { host.innerHTML = '<div class="bbr"><div class="bbr-empty">' + esc(S.msg || 'Reading brand banners…') + '</div></div>'; return; }
    var on = !!S.data.on, n = S.data.banners.filter(function(b){ return b.active; }).length;
    host.innerHTML = '<div class="bbr" data-bbr>'
      + '<div class="bbr-hd"><div><b>Brand banners</b><small>One banner per product. The ones switched on rotate in one live banner on the homepage, in this order.</small></div>'
      + '<label class="bbr-sw"><span class="bbr-tg"><input type="checkbox" data-switch ' + (on ? 'checked' : '') + '><i></i></span>Replace the homepage banner with brand banners'
      + '<span class="st' + (on ? ' on' : '') + '">' + (on ? 'Live: ' + n + ' showing' : 'Off: your usual banner shows') + '</span></label>'
      + '<label class="bbr-mh">Height on phones <input type="number" data-mh min="40" max="90" step="1" inputmode="numeric" value="' + (+S.data.mobile_height || 60) + '"> % of the screen <small>(40 to 90; computers stay at 70%, upright tablets 60%)</small></label>'
      + '<label class="bbr-mh bbr-rnd"><input type="checkbox" data-rnd ' + (S.data.random !== false ? 'checked' : '') + '> Start on a different banner at every visit <small>(then the rest follow in your order)</small></label></div>'
      + '<div class="bbr-bar"><button type="button" data-act="add">+ Add banner</button><button type="button" data-act="allon">All on</button><button type="button" data-act="alloff">All off</button>'
      + '<span>' + S.data.banners.length + ' banners · ' + n + ' switched on</span></div>'
      + (S.adding === 'new' ? '<div class="bbr-ed">' + searchView() + '</div>' : '')
      + '<div class="bbr-gr">' + listView() + editorView() + '</div></div>';
  }

  function markDirty(){ S.dirty = true; S.msg = ''; var b = host.querySelector('[data-act=save]'), u = host.querySelector('[data-act=undo]'); if (b) b.disabled = S.busy; if (u) u.disabled = false; }

  async function quick(fn, okMsg){
    try { var d = await fn(); if (d && d.banners) S.data.banners = d.banners; if (okMsg) say(okMsg); }
    catch (e) { say(why(e)); }
    if (S.draft) { var b = find(S.draft.id); if (b && !S.dirty) S.draft = copy(b); }
    if (live()) paint();
  }

  var searchTimer = null;
  function search(q){
    clearTimeout(searchTimer);
    searchTimer = setTimeout(async function(){
      if (q.trim().length < 2) { S.results = []; } else {
        try { S.results = (await api('/products?q=' + encodeURIComponent(q))).products || []; } catch (e) { S.results = []; say(why(e)); }
      }
      if (!live()) return;
      var box = host.querySelector('.bbr-res');
      if (box) box.innerHTML = S.results.map(function(p){ return '<button type="button" data-pid="' + p.id + '">' + esc(p.brand ? p.brand + ' · ' : '') + esc(p.name) + (p.live ? '' : ' <i>(not live)</i>') + '</button>'; }).join('') || (q.trim().length >= 2 ? '<span class="msg">Nothing found.</span>' : '');
    }, 300);
  }

  /* One place every reorder goes through: the arrows, drag and drop and the position box. */
  async function move(id, to){
    var l = S.data.banners, from = -1;
    for (var q = 0; q < l.length; q++) if (l[q].id === id) from = q;
    to = Math.max(0, Math.min(l.length - 1, to));
    if (from < 0 || from === to) { if (live()) paint(); return; }
    var b = l.splice(from, 1)[0]; l.splice(to, 0, b); paint();
    await quick(function(){ return api('/order', 'POST', {ids: l.map(function(x){ return x.id; })}); }, 'Order saved.');
  }

  function wire(){
    /* Drag a row by anywhere but its switch, number box and buttons. Only the drop
       repaints: painting mid-drag would throw away the row being dragged. */
    var dragId = null, startT = null;
    host.addEventListener('pointerdown', function(e){ startT = e.target; }, true);
    function clearOver(){ host.querySelectorAll('li.ov-a,li.ov-b').forEach(function(x){ x.classList.remove('ov-a', 'ov-b'); }); }
    host.addEventListener('dragstart', function(e){
      var li = e.target instanceof Element && e.target.closest('li[data-id]');
      if (!li || (startT instanceof Element && startT.closest('input,button,.bbr-tg'))) { e.preventDefault(); return; }
      dragId = +li.dataset.id; li.classList.add('drag');
      try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(dragId)); } catch (x) {}
    });
    host.addEventListener('dragover', function(e){
      if (dragId === null) return;
      var li = e.target instanceof Element && e.target.closest('li[data-id]'); if (!li) return;
      e.preventDefault();
      var r = li.getBoundingClientRect(), after = e.clientY > r.top + r.height / 2;
      if (!li.classList.contains(after ? 'ov-a' : 'ov-b')) { clearOver(); li.classList.add(after ? 'ov-a' : 'ov-b'); }
    });
    host.addEventListener('drop', function(e){
      if (dragId === null) return;
      var li = e.target instanceof Element && e.target.closest('li[data-id]');
      e.preventDefault();
      var id = dragId; dragId = null;
      if (!li) { paint(); return; }
      var ids = S.data.banners.map(function(b){ return b.id; }), from = ids.indexOf(id), to = ids.indexOf(+li.dataset.id);
      if (li.classList.contains('ov-a')) to++;
      if (from < to) to--;
      move(id, to);
    });
    host.addEventListener('dragend', function(){ if (dragId !== null) { dragId = null; if (live()) paint(); } });
    host.addEventListener('change', function(e){
      var t = e.target; if (!(t instanceof Element) || !t.matches('[data-pos]')) return;
      var li = t.closest('li[data-id]'), n = parseInt(t.value, 10);
      if (!li || !(n >= 1)) { paint(); return; }
      move(+li.dataset.id, n - 1);
    });
    host.addEventListener('change', async function(e){
      var t = e.target; if (!(t instanceof Element) || !t.matches('[data-mh]')) return;
      var v = Math.round(+t.value);
      if (!(v >= 40 && v <= 90)) { say('Phone height is a number from 40 to 90.'); paint(); return; }
      try { var r = await api('/switch', 'POST', {mobile_height: v}); S.data.mobile_height = r.mobile_height; say('Phone height saved: ' + r.mobile_height + '% of the screen.'); }
      catch (err) { say(why(err)); }
      if (live()) paint();
    });
    host.addEventListener('change', async function(e){
      var t = e.target; if (!(t instanceof Element) || !t.matches('[data-rnd]')) return;
      try { var r = await api('/switch', 'POST', {random: !!t.checked}); S.data.random = r.random; say(r.random ? 'Each visit now starts on a different banner.' : 'Every visit starts on your first banner.'); }
      catch (err) { say(why(err)); }
      if (live()) paint();
    });
    host.addEventListener('keydown', function(e){
      if (e.key === 'Enter' && e.target instanceof Element && e.target.matches('[data-mh]')) { e.preventDefault(); e.target.blur(); return; }
      if (e.key === 'Enter' && e.target instanceof Element && e.target.matches('[data-pos]')) { e.preventDefault(); e.target.blur(); }
    });

    host.addEventListener('click', async function(e){
      var t = e.target; if (!(t instanceof Element) || !host.contains(t)) return;
      var li = t.closest('li[data-id]');
      if (t.matches('[data-on]')) {
        var id = +li.dataset.id;
        await quick(function(){ return api('/' + id, 'PUT', {active: t.checked}); });
        return;
      }
      if (li && t.closest('[data-up],[data-dn]')) {
        var ids = S.data.banners.map(function(b){ return b.id; }), i = ids.indexOf(+li.dataset.id), j = t.closest('[data-up]') ? i - 1 : i + 1;
        if (j < 0 || j >= ids.length) return;
        await move(+li.dataset.id, j);
        return;
      }
      if (li && t.closest('[data-del]')) {
        if (!confirm('Delete this banner? This cannot be undone.')) return;
        var did = +li.dataset.id;
        if (S.sel === did) { S.sel = null; S.draft = null; S.dirty = false; }
        await quick(function(){ return api('/' + did, 'DELETE'); }, 'Banner deleted.');
        return;
      }
      if (li && !t.closest('button,input,.bbr-tg')) { pick(+li.dataset.id); return; }
      if (t.matches('[data-switch]')) {
        var want = t.checked;
        try { var r = await api('/switch', 'POST', {on: want}); S.data.on = !!r.on; say(r.on ? 'Brand banners are live on the homepage.' : 'Your usual homepage banner is back.'); }
        catch (err) { say(why(err)); }
        if (live()) paint();
        return;
      }
      var pid = t.closest('[data-pid]');
      if (pid) {
        var p = +pid.dataset.pid;
        if (S.adding === 'new') {
          S.adding = false;
          try { var c = await api('', 'POST', {product_id: p}); S.data.banners = c.banners; S.sel = c.id; S.draft = copy(find(c.id)); S.dirty = false; say('Banner added: give it a picture, words and colours, then switch it on.'); }
          catch (err2) { say(why(err2)); }
        } else if (S.adding === 'prod' && S.draft) {
          S.adding = false; S.draft.product_id = p; S.draft.product = pid.textContent; markDirty();
        }
        S.results = []; if (live()) paint(); return;
      }
      var act = t.closest('[data-act]'); if (!act) return;
      var a = act.dataset.act;
      if (a === 'add' || a === 'prod') { S.adding = S.adding === (a === 'add' ? 'new' : 'prod') ? false : (a === 'add' ? 'new' : 'prod'); S.results = []; paint(); var f = host.querySelector('[data-search]'); if (f) f.focus(); return; }
      if (a === 'allon' || a === 'alloff') {
        var v = a === 'allon';
        var todo = S.data.banners.filter(function(b){ return b.active !== v && (!v || (b.image && b.product_live)); });
        for (var k = 0; k < todo.length; k++) { try { await api('/' + todo[k].id, 'PUT', {active: v}); } catch (err3) { say(why(err3)); break; } }
        await load(); return;
      }
      if (a === 'pic' || a === 'upel') {
        if (typeof window.kbbPickMedia !== 'function') { say('The media library is not available on this page.'); return; }
        window.kbbPickMedia({folder:'banners', onPick:function(urls){
          var u = urls && urls[0]; if (!u || !S.draft) return;
          if (a === 'pic') { S.draft.image = String(u); S.draft.image_url = String(u); }
          else { S.draft.elements.push({src:String(u), url:String(u), x:30, y:60, s:14, r:0, d:10, blur:0, op:1, on:true}); }
          markDirty(); paint();
        }});
        return;
      }
      if (a === 'addel' && S.draft) {
        var pc = (S.data.pictures || [])[0]; if (!pc) return;
        S.draft.elements.push({src:pc.src, url:pc.url, x:30, y:60, s:14, r:0, d:10, blur:0, op:1, on:true});
        markDirty(); paint(); return;
      }
      if (a === 'undo' && S.draft) { var o = find(S.draft.id); S.draft = o ? copy(o) : null; S.dirty = false; S.msg = ''; paint(); return; }
      if (a === 'save' && S.draft) {
        var d = S.draft; S.busy = true; S.msg = 'Saving…'; paint();
        var body = {word:d.word, title:d.title, title_ar:d.title_ar, side:d.side, side_ar:d.side_ar, description:d.description, description_ar:d.description_ar,
          tags:d.tags, tags_ar:d.tags_ar, button_url:d.button_url, colors:d.colors, small:d.small,
          elements:d.elements.map(function(e){ return {src:e.src, x:+e.x, y:+e.y, s:+e.s, r:+e.r, d:+e.d, blur:+e.blur, op:+e.op, on:e.on !== false}; })};
        if (d.image) body.image = d.image;
        if (d.product_id) body.product_id = d.product_id;
        try { var sv = await api('/' + d.id, 'PUT', body); S.data.banners = sv.banners; S.draft = copy(find(d.id)); S.dirty = false; S.msg = 'Saved. It shows on the homepage when it is switched on.'; say('Banner saved.'); }
        catch (err4) { S.msg = why(err4); }
        S.busy = false; if (live()) paint(); return;
      }
      var x = t.closest('[data-elx]');
      if (x && S.draft) { S.draft.elements.splice(+x.dataset.elx, 1); markDirty(); paint(); }
    });

    host.addEventListener('input', function(e){
      var t = e.target; if (!(t instanceof Element) || !S.draft) return;
      if (t.matches('[data-search]')) { search(t.value); return; }
      var d = S.draft;
      if (t.dataset.f) {
        var f = t.dataset.f;
        if (f === 'small') d.small = t.checked;
        else if (f === 'tags' || f === 'tags_ar') d[f] = t.value.split(',').map(function(s){ return s.trim(); }).filter(Boolean).slice(0, 4);
        else if (f === 'word') d.word = t.value.toUpperCase();
        else d[f] = t.value;
        markDirty(); return;
      }
      if (t.dataset.ci != null) { d.colors[+t.dataset.ci] = t.value; markDirty(); return; }
      if (t.dataset.el != null) {
        var el = d.elements[+t.dataset.el]; if (!el) return;
        var k = t.dataset.k;
        if (k === 'on') el.on = t.checked;
        else if (k === 'src') { el.src = t.value; var p = (S.data.pictures || []).filter(function(x){ return x.src === t.value; })[0]; el.url = p ? p.url : el.url; var im = t.closest('.bbr-el').querySelector('img'); if (im) im.src = el.url; }
        else el[k] = t.value;
        markDirty();
      }
    });
  }

  window.kbbBrandBanners = {
    mount: function(el){
      if (!el) return;
      var fresh = host !== el; host = el;
      if (fresh) wire();
      if (!S.data) { paint(); load(); } else paint();
    },
    dirty: function(){ return S.dirty; }
  };
})();
