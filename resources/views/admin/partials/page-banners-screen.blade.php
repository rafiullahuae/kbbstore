{{--
    Pages → Page banners.                                              Lane SS

    Pulled into resources/views/admin/app.blade.php below the last screen
    partial, so this runs once the console's own script has defined window.go,
    toast() and the Media Library picker (window.kbbPickMedia). It wraps
    window.go for one id, 'pagebanners'; the sidebar row is a static entry in
    the Pages group of NAV, beside Store pages and User pages, so this file
    registers no row of its own. docs/SS-SUPER-SALE-AND-PAGE-BANNERS.md carries
    the exact console lines.

    ── WHAT THIS SCREEN IS FOR ──────────────────────────────────────────────

    The owner: "i need a custom banner including image and thin strip with
    content, only image, and beneath, and give facility to update this banner
    content. such custom banners we will need for custom pages. not for
    products or category." Three tabs:

      Banners             the library: a desktop picture and a phone picture
                          from the Media Library, alt text and a link, and the
                          strip of ticks beneath with its colours and sizes
      Where they show     one select per custom page — the four curated
                          listings and every routed content page
      Super Sale products which products /super-sale/ lists
      Super Sale banner   the live banner on /super-sale/ (Lane SSB): on/off,
                          its words in English and Arabic, the coupon code,
                          the model picture and which free gifts it shows

    ── THE PREVIEW IS THE SHOP'S OWN MARKUP AND CSS ─────────────────────────

    The endpoint sends PageBanners::CSS and ICON — the constants the storefront
    partial prints — and stage() writes the markup partials/page-banner writes,
    class for class, so what is drawn here is what the shop draws. It is built
    in the browser from data the page already has: no request per keystroke.
    The stage sets the desktop custom properties to the device being
    previewed, because the stylesheet's media query answers to the console's
    window, not to the stage's width.

    ── NOTHING BELOW MAY NAME BLADE'S RAW-BLOCK DIRECTIVES ──────────────────

    EVERY CLASS IS PREFIXED pbs- AND EVERY data- ATTRIBUTE data-pbs-, because
    app.blade.php binds delegated listeners on `document` that claim bare
    attribute names. The storefront's own .kbb-pb classes appear only inside
    the stage.
--}}
@verbatim
<style>
.pbs-wrap{display:grid;gap:14px;min-width:0;grid-template-columns:minmax(0,1fr)}
.pbs-wrap > *{min-width:0}
.pbs-card{background:var(--surface,#fff);border:1px solid var(--border,#e6e6e6);border-radius:var(--r,12px);padding:16px;min-width:0}
.pbs-title{font-weight:650;font-size:15px}
.pbs-sub{color:var(--ink-soft,#6b7280);font-size:12.5px;line-height:1.55;margin:4px 0 0;max-width:80ch}
.pbs-sub b{color:inherit}
.pbs-tabs{display:flex;flex-wrap:wrap;gap:6px;min-width:0;margin-top:12px}
.pbs-tab,.pbs-btn{padding:7px 12px;border:1px solid var(--border,#e6e6e6);border-radius:9px;background:transparent;color:inherit;font:inherit;font-size:12.5px;cursor:pointer;max-width:100%}
.pbs-tab[aria-selected="true"],.pbs-btn[aria-pressed="true"]{border-color:var(--accent,#15a85a);color:var(--accent,#15a85a);font-weight:650}
.pbs-btn.is-primary{border-color:var(--accent,#15a85a);background:var(--accent,#15a85a);color:#fff;font-weight:650}
.pbs-btn.is-danger{border-color:#b4443c;color:#b4443c}
.pbs-btn[disabled]{opacity:.45;cursor:default}
.pbs-bar{display:flex;flex-wrap:wrap;gap:6px;align-items:center;min-width:0;margin-top:10px}
.pbs-grid{display:grid;gap:14px;grid-template-columns:minmax(0,1fr)}
@media (min-width:1100px){.pbs-grid{grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:start}.pbs-sticky{position:sticky;top:12px}}
.pbs-sec{border-top:1px solid var(--border,#e6e6e6);margin-top:14px;padding-top:12px;display:grid;gap:12px;min-width:0}
.pbs-sec h4{margin:0;font-size:13px;font-weight:650}
.pbs-f{display:grid;gap:5px;min-width:0}
.pbs-f > label,.pbs-lbl{font-size:12.5px;font-weight:650;min-width:0;overflow-wrap:anywhere}
.pbs-help{font-size:11.5px;color:var(--ink-soft,#6b7280);line-height:1.5;margin:0;max-width:80ch}
.pbs-in{width:100%;min-width:0;box-sizing:border-box;padding:8px 10px;font:inherit;font-size:13px;border:1px solid var(--border,#e6e6e6);border-radius:9px;background:transparent;color:inherit}
.pbs-in.is-bad{border-color:#b4443c}
.pbs-two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;min-width:0}
.pbs-three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;min-width:0}
.pbs-pic{display:grid;gap:8px;border:1px dashed var(--border,#d9d9d9);border-radius:11px;padding:10px;min-width:0}
.pbs-thumb{display:flex;align-items:center;justify-content:center;min-height:70px;background:rgba(127,127,127,.07);border-radius:8px;font-size:12px;color:var(--ink-soft,#6b7280);text-align:center;padding:6px;overflow:hidden}
.pbs-thumb img{display:block;max-width:100%;max-height:120px;height:auto}
.pbs-item{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) minmax(0,.9fr) auto;gap:6px;align-items:center;min-width:0}
.pbs-item .pbs-mini{display:flex;gap:4px}
.pbs-mini button{padding:6px 8px;border:1px solid var(--border,#e6e6e6);border-radius:8px;background:transparent;color:inherit;font:inherit;font-size:12px;cursor:pointer}
.pbs-colour{display:flex;gap:6px;align-items:center;min-width:0}
.pbs-colour input[type=color]{width:38px;height:34px;padding:0;border:1px solid var(--border,#e6e6e6);border-radius:8px;background:transparent;flex:none}
.pbs-range{display:grid;gap:4px;min-width:0}
.pbs-range .pbs-fh{display:flex;justify-content:space-between;gap:8px;font-size:12px;font-weight:650}
.pbs-range input{width:100%;margin:0;accent-color:var(--accent,#15a85a)}
.pbs-val{color:var(--accent,#15a85a);font-variant-numeric:tabular-nums}
.pbs-list{display:flex;flex-wrap:wrap;gap:6px}
.pbs-stage{margin:12px auto 0;border:1px solid var(--border,#e6e6e6);border-radius:12px;overflow:hidden;background:#fff;color:#2A2228;max-width:100%}
.pbs-stage[data-pbs-dev="m"]{width:390px}
.pbs-stage[data-pbs-dev="d"]{width:100%}
.pbs-stage[data-pbs-dev="m"] .kbb-pb-strip{gap:4px 18px}
.pbs-fake{padding:14px;display:grid;grid-template-columns:repeat(2,1fr);gap:10px}
.pbs-stage[data-pbs-dev="d"] .pbs-fake{grid-template-columns:repeat(5,1fr)}
.pbs-fake i{display:block;height:70px;border-radius:8px;background:#F7EEF1}
.pbs-slot{display:flex;align-items:center;justify-content:center;aspect-ratio:3/1;background:repeating-linear-gradient(45deg,#faf3f5 0 12px,#f4e7eb 12px 24px);color:#8a6f78;font-size:12.5px;text-align:center;padding:10px}
.pbs-table{width:100%;border-collapse:collapse;font-size:13px}
.pbs-table th,.pbs-table td{text-align:left;padding:8px 6px;border-bottom:1px solid var(--border,#eee);vertical-align:middle}
.pbs-table th{font-size:11.5px;font-weight:650;color:var(--ink-soft,#6b7280);text-transform:uppercase;letter-spacing:.04em}
.pbs-table td a{color:inherit;overflow-wrap:anywhere}
.pbs-note{border:1px solid #b4443c;color:#b4443c;border-radius:10px;padding:10px 12px;font-size:12.5px;line-height:1.5}
.pbs-ok{border:1px solid var(--accent,#15a85a);border-radius:10px;padding:10px 12px;font-size:12.5px;line-height:1.5}
.pbs-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px;min-width:0}
.pbs-empty{padding:22px 10px;text-align:center;color:var(--ink-soft,#6b7280);font-size:13px}
@media (max-width:640px){.pbs-card{padding:13px}.pbs-three{grid-template-columns:repeat(2,minmax(0,1fr))}.pbs-item{grid-template-columns:minmax(0,1fr)}.pbs-stage[data-pbs-dev="m"]{width:100%}.pbs-table td,.pbs-table th{padding:7px 4px}.pbs-table th:nth-child(2),.pbs-table td:nth-child(2){display:none}.pbs-table select{min-width:140px}}
</style>

<script>
(function () {
  'use strict';

  var SCREEN = 'pagebanners';
  var TITLE = 'Page banners';

  var data = null, cur = 0, open = 'banners', dev = 'm', banner = null, busy = false, seq = 0, bad = {}, cssIn = false;

  if (window.kbbDrafts) window.kbbDrafts.track({
    id: SCREEN, screen: SCREEN, label: 'Pages → Page banners',
    values: function () { return data ? { state: JSON.stringify(state()) } : null; },
    set: function (k, v) { if (k === 'state' && data) { try { var s = JSON.parse(v); data.banners = s.banners; data.assign = s.assign; data.super_sale.source = s.super_sale_source; if (s.super_sale_banner && data.sale_banner) data.sale_banner.config = s.super_sale_banner; } catch (e) {} } },
    render: function () { render(); },
    save: function () { save(); }
  });

  function cookie(n) {
    var m = document.cookie.match('(^|;)\\s*' + n + '\\s*=\\s*([^;]+)');
    return m ? decodeURIComponent(m.pop()) : '';
  }
  function root() { return window.location.pathname.replace(/\/+$/, '').replace(/\/[^\/]*$/, ''); }

  async function api(body) {
    var opts = { headers: { Accept: 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') }, credentials: 'same-origin' };
    if (body !== undefined) { opts.method = 'POST'; opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    var r = await fetch(root() + '/admin-api/page-banners', opts);
    var payload = null;
    try { payload = await r.json(); } catch (e) { payload = null; }
    if (!r.ok) { var err = new Error('page-banners ' + r.status); err.status = r.status; err.body = payload; throw err; }
    return payload;
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function say(m) { try { window.toast(m); } catch (e) {} }
  function explain(e, fallback) {
    if (e && e.status === 404) return 'The Page banners endpoints are not in this server\'s compiled route table yet. Clear the route cache and reload.';
    if (e && e.status === 403) return 'Your role cannot change page banners. An owner, manager or editor can.';
    return (e && e.body && e.body.error) ? e.body.error : fallback;
  }

  /* Same test PageBanners::linkIsSafe() makes; the server makes it again. */
  function linkOk(v) {
    v = String(v || '').trim();
    if (v === '') return true;
    if (v.length > 500 || /[\x00-\x20\x7f"'<>`\\]/.test(v)) return false;
    if (v.charAt(0) === '/' && v.charAt(1) !== '/') return true;
    return /^https?:\/\/[^\/?#@\s]/i.test(v);
  }
  function picOk(v) {
    v = String(v || '').trim();
    return v === '' || (v.length <= 500 && !/[\x00-\x20"'<>`\\]/.test(v) && (/^https?:\/\//i.test(v) || (v.charAt(0) === '/' && v.charAt(1) !== '/')));
  }

  var previousGo = window.go;
  window.go = function (id) {
    if (id !== SCREEN) return previousGo.apply(this, arguments);
    document.querySelectorAll('.side .nav-item').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-go') === SCREEN); });
    var group = document.querySelector('#nav .nav-group[data-sec="Pages"]');
    if (group) group.classList.add('open');
    var crumb = document.querySelector('#crumb'), title = document.querySelector('#ptitle');
    if (crumb) crumb.textContent = 'Pages';
    if (title) title.textContent = TITLE;
    var side = document.querySelector('#side');
    if (side) side.classList.remove('open');
    render();
    load();
    return undefined;
  };

  function state() {
    var out = { banners: data.banners, assign: data.assign, super_sale_source: data.super_sale.source };
    if (data.sale_banner) out.super_sale_banner = data.sale_banner.config;
    return out;
  }

  function take(body) {
    data = body;
    if (Array.isArray(data.assign)) data.assign = {};
    if (cur >= data.banners.length) cur = Math.max(0, data.banners.length - 1);
  }

  async function load() {
    var mine = ++seq;
    busy = true; banner = null; render();
    try {
      var body = await api();
      if (mine !== seq) return;
      take(body); bad = {};
    } catch (e) {
      if (mine !== seq) return;
      banner = explain(e, 'The page banners could not be read.');
    } finally {
      if (mine === seq) { busy = false; render(); if (data && !banner && window.kbbDrafts) window.kbbDrafts.ready(SCREEN); }
    }
  }

  async function save() {
    if (busy || !data) return;
    busy = true; bad = {}; banner = null; render();
    try {
      var body = await api(state());
      take(body);
      if (window.kbbDrafts) window.kbbDrafts.saved(SCREEN);
      say('Page banners saved. They are on the shop now.');
    } catch (e) {
      banner = explain(e, 'That could not be saved.');
      ((e && e.body && e.body.rejected) || []).forEach(function (k) { bad[k] = true; });
    } finally {
      busy = false; render();
    }
  }

  function b() { return data && data.banners[cur]; }

  /* ── THE PREVIEW: partials/page-banner.blade.php, built here ───────────── */

  function stage() {
    var x = b();
    if (!x) return '<div class="pbs-empty">No banner selected.</div>';
    var m = dev === 'm';
    var src = m ? (x.img_m || x.img_d) : (x.img_d || x.img_m);
    var style = '--pb-bg:' + x.bg + ';--pb-ink:' + x.ink + ';--pb-ic:' + x.icon
      + ';--pb-hd:' + (m ? x.sh_m : x.sh_d) + 'px;--pb-hm:' + x.sh_m + 'px'
      + ';--pb-fd:' + (m ? x.fs_m : x.fs_d) + 'px;--pb-fm:' + x.fs_m + 'px'
      + ';--pb-id:' + (m ? x.ic_m : x.ic_d) + 'px;--pb-im:' + x.ic_m + 'px';
    var img = src && picOk(src)
      ? '<div class="kbb-pb-img"><img src="' + esc(src) + '" alt="' + esc(x.alt) + '"></div>'
      : '<div class="pbs-slot">No ' + (m ? 'phone' : 'desktop') + ' picture yet — the shop draws no picture here, only the strip. Choose one under Banners → Picture.</div>';
    /* An item for one device only is left out of the other's preview, as the
       shop's .kbb-pb-d / .kbb-pb-m rules leave it out. (Lane PH) */
    var items = x.strip && x[m ? 'strip_m' : 'strip_d'] !== false ? (x.items || []).filter(function (i) { return String(i.en || '').trim() !== '' && (i.dev || 'both') !== (m ? 'd' : 'm'); }) : [];
    var strip = items.length ? '<ul class="kbb-pb-strip">' + items.map(function (i) {
      return '<li>' + (data.icon || '') + '<span>' + esc(i.en) + '</span></li>';
    }).join('') + '</ul>' : '';
    return '<div class="pbs-stage" data-pbs-dev="' + dev + '"><div class="kbb-pb" style="' + esc(style) + '">' + img + strip + '</div>'
      + '<div class="pbs-fake"><i></i><i></i><i></i><i></i><i></i></div></div>';
  }

  function drawStage() {
    var host = document.querySelector('[data-pbs-stagehost]');
    if (host) host.innerHTML = stage();
  }

  /* ── THE CONTROLS ─────────────────────────────────────────────────────── */

  function badCls(k) { return bad['banners.' + cur + '.' + k] ? ' is-bad' : ''; }

  function textIn(k, label, help, max, ph) {
    var x = b();
    return '<div class="pbs-f"><label for="pbs-' + k + '">' + esc(label) + '</label>'
      + '<input class="pbs-in' + badCls(k) + '" id="pbs-' + k + '" data-pbs-k="' + k + '" maxlength="' + max + '" value="' + esc(x[k]) + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '') + '>'
      + (help ? '<p class="pbs-help">' + help + '</p>' : '') + '</div>';
  }

  function picBox(k, label, help) {
    var x = b(), v = x[k];
    return '<div class="pbs-pic"><div class="pbs-lbl">' + esc(label) + '</div>'
      + '<div class="pbs-thumb">' + (v && picOk(v) ? '<img src="' + esc(v) + '" alt="">' : 'No picture — nothing is drawn') + '</div>'
      + '<div class="pbs-bar" style="margin-top:0"><button type="button" class="pbs-btn" data-pbs-pick="' + k + '">Choose from Media Library</button>'
      + (v ? '<button type="button" class="pbs-btn" data-pbs-unpick="' + k + '">Remove</button>' : '') + '</div>'
      + '<p class="pbs-help">' + help + '</p></div>';
  }

  function bannersTab() {
    var x = b();
    var list = '<div class="pbs-list">' + data.banners.map(function (y, i) {
      return '<button type="button" class="pbs-btn" data-pbs-pickb="' + i + '" aria-pressed="' + (i === cur) + '">' + esc(y.name) + '</button>';
    }).join('') + '<button type="button" class="pbs-btn" data-pbs-add' + (data.banners.length >= data.limits.banners ? ' disabled' : '') + '>+ New banner</button></div>';
    if (!x) return list + '<p class="pbs-help" style="margin-top:10px">No banners yet. Add one, then choose where it shows.</p>';

    var used = data.pages.filter(function (p) { return data.assign[p.key] === x.id; }).map(function (p) { return p.label; });

    var items = (x.items || []).map(function (it, i) {
      return '<div class="pbs-item">'
        + '<input class="pbs-in" data-pbs-item="' + i + '" data-pbs-lang="en" maxlength="' + data.limits.text + '" value="' + esc(it.en) + '" aria-label="Item ' + (i + 1) + ' text">'
        + '<input class="pbs-in" dir="rtl" lang="ar" data-pbs-item="' + i + '" data-pbs-lang="ar" maxlength="' + data.limits.text + '" value="' + esc(it.ar) + '" placeholder="Arabic (optional)" aria-label="Item ' + (i + 1) + ' Arabic">'
        + '<select class="pbs-in" data-pbs-idev="' + i + '" aria-label="Item ' + (i + 1) + ' shows on">' + (data.devices || []).map(function (d) {
          return '<option value="' + esc(d.value) + '"' + ((it.dev || 'both') === d.value ? ' selected' : '') + '>' + esc(d.label) + '</option>';
        }).join('') + '</select>'
        + '<span class="pbs-mini"><button type="button" data-pbs-move="-1" data-pbs-i="' + i + '" aria-label="Move up"' + (i === 0 ? ' disabled' : '') + '>↑</button>'
        + '<button type="button" data-pbs-move="1" data-pbs-i="' + i + '" aria-label="Move down"' + (i === x.items.length - 1 ? ' disabled' : '') + '>↓</button>'
        + '<button type="button" data-pbs-del="' + i + '" aria-label="Remove item">✕</button></span></div>';
    }).join('');

    var colours = data.colours.map(function (c) {
      return '<div class="pbs-f"><label for="pbs-c-' + c.key + '">' + esc(c.label) + '</label><div class="pbs-colour">'
        + '<input type="color" data-pbs-colour="' + c.key + '" value="' + esc(x[c.key]) + '" aria-label="' + esc(c.label) + ' picker">'
        + '<input class="pbs-in' + badCls(c.key) + '" id="pbs-c-' + c.key + '" data-pbs-k="' + c.key + '" maxlength="7" value="' + esc(x[c.key]) + '"></div></div>';
    }).join('');

    var ranges = data.numbers.map(function (n) {
      return '<div class="pbs-range"><div class="pbs-fh"><label for="pbs-n-' + n.key + '">' + esc(n.label) + '</label><span class="pbs-val" data-pbs-val="' + n.key + '">' + esc(x[n.key]) + 'px</span></div>'
        + '<input type="range" id="pbs-n-' + n.key + '" data-pbs-num="' + n.key + '" min="' + n.min + '" max="' + n.max + '" step="1" value="' + esc(x[n.key]) + '"></div>';
    }).join('');

    return list
      + '<div class="pbs-sec"><div class="pbs-two">' + textIn('name', 'Banner name', 'Only you see this; it names the banner in the lists.', 60)
      + '<div class="pbs-f"><span class="pbs-lbl">Shows on</span><p class="pbs-help" style="padding-top:8px">' + (used.length ? esc(used.join(' · ')) : 'No page yet — choose under <b>Where they show</b>.') + '</p></div></div></div>'
      + '<div class="pbs-sec"><h4>Picture</h4>'
      + '<p class="pbs-help">The whole picture, words and all, exactly as you upload it — it is not cropped. Use a wide picture for desktop and a taller one for phones; with only one, it is used on both.</p>'
      + '<div class="pbs-two">' + picBox('img_d', 'Desktop picture', 'Wider than ' + data.breakpoint + 'px. About 1920 × 600 works well.')
      + picBox('img_m', 'Phone picture', data.breakpoint + 'px and narrower. About 1080 × 720 works well.') + '</div>'
      + textIn('alt', 'Alt text', 'What the picture says, for screen readers and search — for example “Super Sale, coupon code GLOW”.', 160)
      + textIn('link', 'Link (optional)', 'Where a tap on the picture goes: a page on this shop like <code>/shop/</code>, or a full https:// address. Empty = the picture is not a link.', 500, '/shop/')
      + '</div>'
      + '<div class="pbs-sec"><h4>Strip beneath the picture</h4>'
      + '<label class="pbs-f" style="display:flex;gap:8px;align-items:center"><input type="checkbox" data-pbs-strip' + (x.strip ? ' checked' : '') + '> <span class="pbs-lbl">Show the strip</span></label>'
      + '<div class="pbs-f" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap"><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" data-pbs-sdev="strip_d"' + (x.strip_d !== false ? ' checked' : '') + '> <span>On desktop</span></label>'
      + '<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" data-pbs-sdev="strip_m"' + (x.strip_m !== false ? ' checked' : '') + '> <span>On mobile</span></label></div>'
      + items
      + '<div class="pbs-bar" style="margin-top:0"><button type="button" class="pbs-btn" data-pbs-additem' + ((x.items || []).length >= data.limits.items ? ' disabled' : '') + '>+ Add an item</button></div>'
      + '<p class="pbs-help">Each item is a tick and a line of text, spread evenly across the strip. Up to ' + data.limits.items + '. The Arabic line is used on the Arabic shop; empty = the English line. <b>Shows on</b> puts an item on desktop only or phone only — for example a third line on desktop while a phone keeps two.</p>'
      + '<div class="pbs-three">' + colours + '</div>'
      + '<div class="pbs-two">' + ranges + '</div>'
      + '</div>'
      + '<div class="pbs-actions" style="margin-top:12px"><button type="button" class="pbs-btn" data-pbs-reset>Reset the strip to defaults</button>'
      + '<button type="button" class="pbs-btn is-danger" data-pbs-remove>Delete this banner</button></div>';
  }

  function pagesTab() {
    var opts = function (sel) {
      return '<option value="">No banner</option>' + data.banners.map(function (y) {
        return '<option value="' + esc(y.id) + '"' + (sel === y.id ? ' selected' : '') + '>' + esc(y.name) + '</option>';
      }).join('');
    };
    return '<p class="pbs-sub" style="margin-top:0">Custom pages only — product, category and brand pages have their own banners. A page with “No banner” is exactly as it was.</p>'
      + '<table class="pbs-table"><thead><tr><th>Page</th><th>Address</th><th>Banner</th></tr></thead><tbody>'
      + data.pages.map(function (p) {
        return '<tr><td>' + esc(p.label) + '</td><td><a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.path) + '</a></td>'
          + '<td><select class="pbs-in' + (bad['assign.' + p.key] ? ' is-bad' : '') + '" data-pbs-assign="' + esc(p.key) + '" aria-label="Banner on ' + esc(p.label) + '">' + opts(data.assign[p.key] || '') + '</select></td></tr>';
      }).join('') + '</tbody></table>';
  }

  // (2.60.388) The old site's exact order, copied by the server in one click.
  function copiedHTML(s) {
    var c = s.copied || { count: 0 };
    var note = c.count
      ? '<div class="pbs-ok"><b>' + esc(c.count) + '</b> products are in the old site\'s exact order' + (c.at ? ' (copied ' + esc(String(c.at).slice(0, 10)) + ')' : '') + '. Products it does not list follow after them, in the Reorder order.'
        + (c.missing_total ? '<br>Not in this shop yet (' + esc(c.missing_total) + '): ' + c.missing.map(esc).join(', ') + (c.missing_total > c.missing.length ? '…' : '') : '') + '</div>'
      : '<p class="pbs-help">Not copied yet: /super-sale/ uses the Reorder order.</p>';
    return '<div class="pbs-f" style="margin-top:14px"><label>Order from the old site</label>' + note
      + '<div class="pbs-actions" style="margin-top:8px"><button type="button" class="pbs-btn is-primary" data-pbs-copyorder' + (copying ? ' disabled' : '') + '>' + (copying ? 'Copying…' : 'Copy the order from kbeautybliss.com/super-sale/') + '</button>'
      + (c.count ? '<button type="button" class="pbs-btn" data-pbs-clearorder' + (copying ? ' disabled' : '') + '>Use the Reorder order instead</button>' : '') + '</div>'
      + '<p class="pbs-help">The server reads the old page and puts the same products in the same places here. Only /super-sale/ changes; every other page keeps its order.</p></div>';
  }

  var copying = false;
  async function copyOrder(action) {
    if (copying) return;
    copying = true; render();
    try {
      var opts = { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') }, credentials: 'same-origin', body: JSON.stringify({ action: action }) };
      var r = await fetch(root() + '/admin-api/page-banners/super-sale-order', opts);
      var body = null; try { body = await r.json(); } catch (e) {}
      if (!r.ok) { say((body && body.message) || 'The order could not be copied.'); return; }
      if (body && body.super_sale && data) data.super_sale = body.super_sale;
      say(action === 'copy' ? 'Copied: ' + (body.copied || 0) + ' products in the old order.' : '/super-sale/ uses the Reorder order again.');
    } catch (e) {
      say('The order could not be copied.');
    } finally {
      copying = false; render();
    }
  }

  function saleTab() {
    var s = data.super_sale;
    var status = s.source === 'on_sale'
      ? '<div class="pbs-ok">/super-sale/ lists every reduced product, biggest discount first.</div>'
      : (s.falls_back
        ? '<div class="pbs-note">' + (s.category_found ? 'The category has no visible product yet' : 'There is no category slugged <b>super-sale</b> yet') + ', so /super-sale/ is listing every reduced product until it has some. Create or fill it, then reload this tab.</div>'
        : '<div class="pbs-ok"><b>' + esc(s.products) + '</b> product' + (s.products === 1 ? '' : 's') + ' on /super-sale/, in the category\'s Reorder order — the order the old site used.</div>');
    return '<div class="pbs-f"><label for="pbs-source">Products on /super-sale/</label>'
      + '<select class="pbs-in' + (bad.super_sale_source ? ' is-bad' : '') + '" id="pbs-source" data-pbs-source>' + s.options.map(function (o) {
        return '<option value="' + esc(o.value) + '"' + (o.value === s.source ? ' selected' : '') + '>' + esc(o.label) + '</option>';
      }).join('') + '</select></div>'
      + '<div style="margin-top:10px">' + status + '</div>'
      + copiedHTML(s)
      + '<p class="pbs-help" style="margin-top:10px"><b>Running the campaign.</b> Add or remove a product: <b>Catalog → Product editor → Categories</b>, tick or untick <b>Super Sale</b>. Change the order: <b>Catalog → Catalog → Reorder</b>, choose <b>Super Sale</b>, drag, Save. That order is Super Sale\'s own: saving it moves no other category or brand page, and theirs never move it.</p>';
  }

  /* ── (Lane SSB) THE LIVE SUPER SALE BANNER ──────────────────────────────
     Every control the on-page "Edit banner" has -- the words, each text
     element's size, colour, weight, offset and visibility per device and
     per language, the pictures, the gifts -- from ONE module,
     resources/js/kbb/admin/super-sale-banner-editor.js, imported by its
     manifest address as Pages → Page header imports its own. It edits
     data.sale_banner.config in place, which state() saves with the rest; its
     preview is built in the browser from the payload: no request until Save. */
  var ssbMod = null, ssbUi = { lang: 'en', dev: 'd' };

  function ssbTab() {
    var sb = data.sale_banner;
    if (!sb) return '<p class="pbs-help">This server does not have the live Super Sale banner yet.</p>';
    return '<p class="pbs-sub" style="margin-top:0">The live banner at the top of <a href="' + esc(sb.url) + '" target="_blank" rel="noopener">/super-sale/</a> (and <a href="' + esc(sb.url_ar) + '" target="_blank" rel="noopener">/ar/super-sale/</a>), in the place of the header picture. The same controls are on the page itself: open it signed in and press <b>Edit banner</b>.</p>'
      + '<div data-pbs-ssbhost style="margin-top:12px"><div class="pbs-empty">Loading the banner controls…</div></div>'
      + csbList() + bsbList();
  }

  /* (Lane MCB) Category sale banners: the same banner on a category page,
     each with its own config (App\Support\CategorySaleBanner). Edited on the
     page itself -- open it signed in and press Edit banner. Every name and
     address is escaped; the address is the server's own. */
  function csbList() {
    var rows = Array.isArray(data.category_sale_banners) ? data.category_sale_banners : [];
    var body = rows.length
      ? '<ul style="margin:6px 0 0;padding-inline-start:18px">' + rows.map(function (r) {
          return '<li><a href="' + esc(r.url) + '" target="_blank" rel="noopener">' + esc(r.name) + '</a> · ' + esc(r.template) + ' · ' + (r.on ? '<b>On</b>' : 'Off') + '</li>';
        }).join('') + '</ul>'
      : '<p class="pbs-help" style="margin:6px 0 0">None yet.</p>';
    var add = Array.isArray(data.category_sale_addable) ? data.category_sale_addable : [];
    return '<div class="pbs-card" style="margin-top:14px"><div class="pbs-title">Category sale banners</div>'
      + '<p class="pbs-sub">This banner, gifts strip included, on a category page, with its own words, template and pictures. To change one, open the category page signed in and press <b>Edit banner</b> (top-left of the banner).</p>'
      + body
      + (add.length ? '<div class="pbs-actions" style="margin-top:10px"><select data-pbs-csbpick aria-label="Category"><option value="">Add one to a category…</option>'
        + add.map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.name) + '</option>'; }).join('')
        + '</select><button type="button" class="pbs-btn" data-pbs-csbadd' + (csbBusy ? ' disabled' : '') + '>' + (csbBusy ? 'Adding…' : 'Add') + '</button></div>'
        + '<p class="pbs-help">Starts as this banner with your Super Sale coupon, on. Then open the category page and press Edit banner to make it its own.</p>' : '')
      + '</div>';
  }

  /* (Lane MBB) Brand sale banners: the same, on a brand page
     (App\Support\BrandSaleBanner), saved with ?brand=<id>. */
  function bsbList() {
    var rows = Array.isArray(data.brand_sale_banners) ? data.brand_sale_banners : [];
    var body = rows.length
      ? '<ul style="margin:6px 0 0;padding-inline-start:18px">' + rows.map(function (r) {
          return '<li><a href="' + esc(r.url) + '" target="_blank" rel="noopener">' + esc(r.name) + '</a> · ' + esc(r.template) + ' · ' + (r.on ? '<b>On</b>' : 'Off') + '</li>';
        }).join('') + '</ul>'
      : '<p class="pbs-help" style="margin:6px 0 0">None yet.</p>';
    var add = Array.isArray(data.brand_sale_addable) ? data.brand_sale_addable : [];
    return '<div class="pbs-card" style="margin-top:14px"><div class="pbs-title">Brand sale banners</div>'
      + '<p class="pbs-sub">This banner, gifts strip included, on a brand page, in place of the brand header. To change one, open the brand page signed in and press <b>Edit banner</b> (top-left of the banner).</p>'
      + body
      + (add.length ? '<div class="pbs-actions" style="margin-top:10px"><select data-pbs-bsbpick aria-label="Brand"><option value="">Add one to a brand…</option>'
        + add.map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.name) + '</option>'; }).join('')
        + '</select><button type="button" class="pbs-btn" data-pbs-bsbadd' + (csbBusy ? ' disabled' : '') + '>' + (csbBusy ? 'Adding…' : 'Add') + '</button></div>'
        + '<p class="pbs-help">Starts as this banner with your Super Sale coupon, on. Then open the brand page and press Edit banner to make it its own.</p>' : '')
      + '</div>';
  }

  var csbBusy = false;
  async function csbAdd(kind) {
    kind = kind === 'brand' ? 'brand' : 'category';
    var pick = document.querySelector(kind === 'brand' ? '[data-pbs-bsbpick]' : '[data-pbs-csbpick]');
    var id = pick ? String(pick.value) : '';
    if (csbBusy || !/^[1-9]\d{0,9}$/.test(id) || !data || !data.sale_banner) return;
    csbBusy = true; render();
    try {
      var opts = { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') }, credentials: 'same-origin',
        body: JSON.stringify({ super_sale_banner: { on: true, code: String(data.sale_banner.config.code || '') } }) };
      var r = await fetch(root() + '/admin-api/page-banners?' + kind + '=' + id, opts);
      var body = null; try { body = await r.json(); } catch (e) {}
      if (!r.ok) { say((body && (body.message || body.error)) || 'The sale banner could not be added.'); return; }
      say('Added. Open the ' + kind + ' page and press Edit banner.');
    } catch (e) {
      say('The sale banner could not be added.');
    } finally {
      csbBusy = false;
      load();
    }
  }

  function mountSsb() {
    var hostEl = document.querySelector('[data-pbs-ssbhost]');
    if (!hostEl || !data || !data.sale_banner) return;
    var go = function () {
      hostEl.__ssb = ssbUi;
      ssbMod.mountConsole(hostEl, data.sale_banner, function () { return { 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') }; }, function () {});
    };
    if (ssbMod) { go(); return; }
    var ed = data.sale_banner.editor;
    if (!ed || ed.charAt(0) !== '/' || ed.charAt(1) === '/') { hostEl.textContent = 'The banner controls are not built on this server yet (run the asset build).'; return; }
    import(ed).then(function (m) {
      ssbMod = m;
      if (document.querySelector('[data-pbs-ssbhost]') === hostEl) go();
    }).catch(function () { hostEl.textContent = 'The banner controls could not load. Reload the page and try again.'; });
  }

  function render() {
    var host = document.querySelector('#content');
    if (!host || (document.querySelector('#ptitle') || {}).textContent !== TITLE) return;

    if (busy && !data) { host.innerHTML = '<div class="pbs-wrap"><div class="pbs-card"><div class="pbs-empty">Loading…</div></div></div>'; return; }
    if (!data) {
      host.innerHTML = '<div class="pbs-wrap"><div class="pbs-card"><div class="pbs-title">' + TITLE + '</div><p class="pbs-sub">' + esc(banner || 'Nothing to show yet.') + '</p>'
        + '<div class="pbs-actions"><button type="button" class="pbs-btn" data-pbs-reload>Retry</button></div></div></div>';
      return;
    }
    if (data.css && !cssIn) {
      var st = document.createElement('style'); st.id = 'pbs-shop-css'; st.textContent = data.css; document.head.appendChild(st); cssIn = true;
    }

    var tabs = [['banners', 'Banners'], ['pages', 'Where they show'], ['sale', 'Super Sale products'], ['ssb', 'Super Sale banner']];
    var body = open === 'pages' ? pagesTab() : (open === 'sale' ? saleTab() : (open === 'ssb' ? ssbTab() : bannersTab()));

    host.innerHTML = '<div class="pbs-wrap"><div class="pbs-card">'
      + '<div class="pbs-title">' + TITLE + '</div>'
      + '<p class="pbs-sub">A promo picture with a thin strip of ticks beneath it, for the custom pages — /super-sale/ and the content pages. Nothing reaches the shop until you press Save.</p>'
      + (banner ? '<div class="pbs-note" style="margin-top:10px">' + esc(banner) + '</div>' : '')
      + '<div class="pbs-tabs" role="tablist">' + tabs.map(function (t) {
        return '<button type="button" class="pbs-tab" role="tab" data-pbs-tab="' + t[0] + '" aria-selected="' + (open === t[0]) + '">' + t[1] + '</button>';
      }).join('') + '</div>'
      + '<p class="ectabs-hint pbs-help" style="margin-top:8px"><b>Banners</b> is the pictures and strips themselves; <b>Where they show</b> puts one on a page; <b>Super Sale products</b> chooses what /super-sale/ lists; <b>Super Sale banner</b> is the live banner at its top. One Save stores them all.</p>'
      + '</div>'
      + (open === 'ssb' ? '<div class="pbs-card">' : '<div class="pbs-grid"><div class="pbs-card">') + body
      + '<div class="pbs-actions"><button type="button" class="pbs-btn is-primary" data-pbs-save' + (busy ? ' disabled' : '') + '>' + (busy ? 'Saving…' : 'Save') + '</button>'
      + '<button type="button" class="pbs-btn" data-pbs-reload' + (busy ? ' disabled' : '') + '>Reload</button></div></div>'
      + (open === 'ssb' ? '</div>' : '<div class="pbs-card pbs-sticky"><div class="pbs-title">Preview</div><p class="pbs-sub">The shop\'s own markup and stylesheet' + (b() ? ' for “' + esc(b().name) + '”' : '') + '.</p>'
      + '<div class="pbs-bar"><button type="button" class="pbs-btn" data-pbs-dev="m" aria-pressed="' + (dev === 'm') + '">Phone</button><button type="button" class="pbs-btn" data-pbs-dev="d" aria-pressed="' + (dev === 'd') + '">Desktop</button></div>'
      + '<div data-pbs-stagehost></div></div></div></div>');

    drawStage();
    if (open === 'ssb') mountSsb();
  }


  document.addEventListener('input', function (e) {
    if (!data || !e.target.closest) return;
    var x = b(), el;
    if ((el = e.target.closest('[data-pbs-k]')) && x) {
      var k = el.getAttribute('data-pbs-k');
      x[k] = el.value;
      if (/^(bg|ink|icon)$/.test(k) && /^#[0-9a-f]{6}$/i.test(el.value)) { var p = document.querySelector('[data-pbs-colour="' + k + '"]'); if (p) p.value = el.value; }
      if (k === 'link') el.classList.toggle('is-bad', !linkOk(el.value));
      drawStage(); return;
    }
    if ((el = e.target.closest('[data-pbs-colour]')) && x) {
      var c = el.getAttribute('data-pbs-colour');
      x[c] = el.value.toUpperCase();
      var t = document.querySelector('[data-pbs-k="' + c + '"]'); if (t) t.value = x[c];
      drawStage(); return;
    }
    if ((el = e.target.closest('[data-pbs-num]')) && x) {
      var n = el.getAttribute('data-pbs-num');
      x[n] = Number(el.value);
      var o = document.querySelector('[data-pbs-val="' + n + '"]'); if (o) o.textContent = el.value + 'px';
      drawStage(); return;
    }
    if ((el = e.target.closest('[data-pbs-item]')) && x) {
      x.items[Number(el.getAttribute('data-pbs-item'))][el.getAttribute('data-pbs-lang') === 'ar' ? 'ar' : 'en'] = el.value;
      drawStage();
    }
  });

  document.addEventListener('change', function (e) {
    if (!data || !e.target.closest) return;
    var el;
    if ((el = e.target.closest('[data-pbs-assign]'))) { data.assign[el.getAttribute('data-pbs-assign')] = el.value; return; }
    if ((el = e.target.closest('[data-pbs-source]'))) { data.super_sale.source = el.value; return; }
    if ((el = e.target.closest('[data-pbs-strip]')) && b()) { b().strip = el.checked; drawStage(); return; }
    if ((el = e.target.closest('[data-pbs-sdev]')) && b()) { b()[el.getAttribute('data-pbs-sdev') === 'strip_m' ? 'strip_m' : 'strip_d'] = el.checked; drawStage(); return; }
    if ((el = e.target.closest('[data-pbs-idev]')) && b()) { b().items[Number(el.getAttribute('data-pbs-idev'))].dev = el.value; drawStage(); }
  });

  function newId() {
    var n = 1, ids = data.banners.map(function (y) { return y.id; });
    while (ids.indexOf('banner-' + n) !== -1) n++;
    return 'banner-' + n;
  }

  document.addEventListener('click', function (e) {
    if (!e.target.closest) return;
    var el;
    if ((el = e.target.closest('[data-pbs-tab]'))) { open = el.getAttribute('data-pbs-tab'); render(); return; }
    if ((el = e.target.closest('button[data-pbs-dev]'))) { dev = el.getAttribute('data-pbs-dev') === 'd' ? 'd' : 'm'; render(); return; }
    if (e.target.closest('[data-pbs-save]')) { save(); return; }
    if (e.target.closest('[data-pbs-reload]')) { load(); return; }
    if (e.target.closest('[data-pbs-copyorder]')) { copyOrder('copy'); return; }
    if (e.target.closest('[data-pbs-clearorder]')) { copyOrder('clear'); return; }
    if (e.target.closest('[data-pbs-csbadd]')) { csbAdd(); return; }
    if (e.target.closest('[data-pbs-bsbadd]')) { csbAdd('brand'); return; }
    if (!data) return;
    var x = b();
    if ((el = e.target.closest('[data-pbs-pickb]'))) { cur = Number(el.getAttribute('data-pbs-pickb')); render(); return; }
    if (e.target.closest('[data-pbs-add]')) {
      if (data.banners.length >= data.limits.banners) return;
      var y = JSON.parse(JSON.stringify(data.blank)); y.id = newId(); y.name = 'Banner ' + (data.banners.length + 1);
      data.banners.push(y); cur = data.banners.length - 1; open = 'banners'; render(); return;
    }
    if (!x) return;
    if ((el = e.target.closest('[data-pbs-pick]'))) {
      var k = el.getAttribute('data-pbs-pick');
      if (typeof window.kbbPickMedia !== 'function') { say('The Media Library is not available on this page.'); return; }
      window.kbbPickMedia({ title: k === 'img_d' ? 'Desktop banner picture' : 'Phone banner picture', note: 'The whole picture is shown, words and all — it is not cropped.', folder: 'appearance', onPick: function (urls) {
        if (!urls || !urls[0]) return;
        x[k] = String(urls[0]); render();
      } });
      return;
    }
    if ((el = e.target.closest('[data-pbs-unpick]'))) { x[el.getAttribute('data-pbs-unpick')] = ''; render(); return; }
    if (e.target.closest('[data-pbs-additem]')) { if (x.items.length < data.limits.items) { x.items.push({ en: '', ar: '', dev: 'both' }); render(); } return; }
    if ((el = e.target.closest('[data-pbs-del]'))) { x.items.splice(Number(el.getAttribute('data-pbs-del')), 1); render(); return; }
    if ((el = e.target.closest('[data-pbs-move]'))) {
      var i = Number(el.getAttribute('data-pbs-i')), j = i + Number(el.getAttribute('data-pbs-move'));
      if (j < 0 || j >= x.items.length) return;
      var tmp = x.items[i]; x.items[i] = x.items[j]; x.items[j] = tmp; render(); return;
    }
    if (e.target.closest('[data-pbs-reset]')) {
      ['strip', 'strip_d', 'strip_m', 'items'].concat(data.colours.map(function (c) { return c.key; }), data.numbers.map(function (n) { return n.key; })).forEach(function (k2) {
        x[k2] = JSON.parse(JSON.stringify(data.blank[k2]));
      });
      render(); say('The strip is back to its shipped look. Nothing is saved until you press Save.'); return;
    }
    if (e.target.closest('[data-pbs-remove]')) {
      if (!window.confirm('Delete “' + x.name + '”? Pages showing it go back to no banner when you Save.')) return;
      Object.keys(data.assign).forEach(function (p) { if (data.assign[p] === x.id) data.assign[p] = ''; });
      data.banners.splice(cur, 1); cur = Math.max(0, cur - 1); render();
    }
  });
})();
</script>
@endverbatim
