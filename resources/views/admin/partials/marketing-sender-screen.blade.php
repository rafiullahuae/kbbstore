{{--
    Growth & Marketing -> Marketing Emails -> Sender (the owner, 2 January
    2027): the separate bulk email server campaigns send through, apart from
    Google Workspace. Drawn into the Marketing Emails screen's own tab strip
    (marketing-emails-screens.blade.php calls window.kbbBulkSender.mount()).
    API: routes/bulk-sender-admin.php (owner only). The password is sent,
    never shown. Every value printed goes through H(). A late answer never
    paints over another screen: mine() checks #mkbs is still on show.
--}}
<style>
.mkbs{display:grid;gap:16px;min-width:0}
.mkbs *{box-sizing:border-box}
.mkbs a{color:#c13e63}
.mkbs-hero{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:16px;align-items:center;border-radius:16px;padding:20px 22px;background:linear-gradient(135deg,#fff5f8,#fdf9ff);border:1px solid #f0e2ea}
.mkbs-hero.on{background:linear-gradient(135deg,#eefaf3,#f6fbff);border-color:#cfeedd}
.mkbs-st{display:inline-flex;align-items:center;gap:7px;font-size:11.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;padding:5px 11px;border-radius:99px;background:#f3eef1;color:#7a6f75}
.mkbs-st i{width:8px;height:8px;border-radius:50%;background:currentColor}
.mkbs-st.ok{background:#dff5e8;color:#1f7a4d}.mkbs-st.warn{background:#fff1dc;color:#9a5a00}
.mkbs-hero h3{margin:10px 0 4px;font-size:19px;letter-spacing:-.01em}
.mkbs-hero p{margin:0;color:#6f6670;font-size:13px;line-height:1.55}
.mkbs-facts{display:flex;flex-wrap:wrap;gap:8px 18px;margin-top:12px;font-size:12.5px;color:#6f6670}
.mkbs-facts b{color:#2a2228}
.mkbs-sw{display:flex;flex-direction:column;align-items:center;gap:6px;font-size:12px;color:#6f6670;font-weight:600}
.mkbs-tog{width:52px;height:30px;border-radius:99px;background:#d9d2d6;position:relative;border:0;cursor:pointer;transition:background .2s}
.mkbs-tog::after{content:"";position:absolute;top:3px;left:3px;width:24px;height:24px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.2);transition:transform .2s}
.mkbs-tog.on{background:#1f9d5b}.mkbs-tog.on::after{transform:translateX(22px)}
.mkbs-two{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:16px;align-items:start}
@media(max-width:1000px){.mkbs-two{grid-template-columns:minmax(0,1fr)}.mkbs-hero{grid-template-columns:minmax(0,1fr)}.mkbs-sw{flex-direction:row;justify-self:start}}
.mkbs-step{display:flex;align-items:center;gap:10px;margin:0 0 12px}
.mkbs-step b{width:24px;height:24px;border-radius:50%;background:#2a2228;color:#fff;display:grid;place-items:center;font-size:12px;flex:0 0 24px}
.mkbs-step h3{margin:0!important}
.mkbs-presets{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:6px}
@media(max-width:640px){.mkbs-presets{grid-template-columns:repeat(2,minmax(0,1fr))}}
.mkbs-pr{border:1.5px solid #e9e1e5;border-radius:12px;padding:11px 12px;background:#fff;cursor:pointer;text-align:left;font:inherit;font-size:13px;font-weight:600;color:#2a2228;min-width:0}
.mkbs-pr span{display:block;font-weight:400;font-size:11.5px;color:#8c828a;margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.mkbs-pr.on{border-color:#c13e63;background:#fff6f9;box-shadow:0 0 0 3px rgba(193,62,99,.08)}
.mkbs-g{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:0 12px}
@media(max-width:640px){.mkbs-g{grid-template-columns:minmax(0,1fr)}}
.mkbs-acts{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:4px}
.mkbs-msg{font-size:12.5px;line-height:1.5;border-radius:10px;padding:10px 12px;margin-top:10px}
.mkbs-msg.ok{background:#e8f6ee;color:#1f6b44}.mkbs-msg.bad{background:#fdecec;color:#a12622}
.mkbs-dns{display:grid;gap:8px}
.mkbs-d{border:1px solid #eee6ea;border-radius:12px;padding:10px 12px;background:#fff;min-width:0}
.mkbs-d .t{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.mkbs-d .t b{font-size:13px}.mkbs-d .t code{font-size:11.5px;color:#7a6f75;overflow-wrap:anywhere}
.mkbs-chip{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;padding:3px 8px;border-radius:99px;margin-left:auto}
.mkbs-chip.ok{background:#dff5e8;color:#1f7a4d}.mkbs-chip.missing,.mkbs-chip.problem{background:#fdecec;color:#a12622}.mkbs-chip.unknown{background:#f1eef0;color:#7a6f75}
.mkbs-d .f{font-size:12px;color:#5e545a;margin-top:6px;line-height:1.5;overflow-wrap:anywhere}
.mkbs-d .v{font-size:11.5px;color:#8c828a;margin-top:4px;font-family:ui-monospace,Menlo,monospace;overflow-wrap:anywhere}
.mkbs-list{margin:0;padding:0;list-style:none;display:grid;gap:8px}
.mkbs-list li{display:flex;gap:9px;font-size:12.5px;line-height:1.5;color:#4f464c}
.mkbs-list li i{flex:0 0 18px;height:18px;border-radius:50%;display:grid;place-items:center;font-style:normal;font-size:11px;font-weight:700;background:#dff5e8;color:#1f7a4d;margin-top:1px}
.mkbs-list li i.n{background:#fff1dc;color:#9a5a00}
</style>
@verbatim
<script>
(function () {
  var B = null, MSG = {}, DNS = null, BUSY = {};
  function H(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function root() { return window.location.pathname.replace(/\/+$/, '').replace(/\/[^\/]*$/, ''); }
  function xsrf() { var m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/); return m ? decodeURIComponent(m[1]) : ''; }
  function mine() { return document.getElementById('mkbs'); }
  async function api(method, path, body) {
    var o = { method: method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() } };
    if (body !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    var r = await fetch(root() + '/admin-api/bulk-sender' + path, o), j = {};
    try { j = await r.json(); } catch (e) {}
    if (r.status === 403) j.message = 'Only the owner can change the sender.';
    else if (r.status === 404) j.message = 'Not reachable yet (404). Clear the route cache: Platform → Cache → Clear all caches.';
    else if (r.status === 429) j.message = 'Too many tries in one minute. Wait a moment.';
    else if (!r.ok && !j.message) j.message = 'The server answered ' + r.status + '.';
    j._status = r.status;
    return j;
  }
  function preset(k) { return (B.presets || []).filter(function (p) { return p.key === k; })[0] || B.presets[B.presets.length - 1]; }
  function val(id) { var e = document.getElementById(id); return e ? e.value : ''; }
  function form() {
    var s = B.sender;
    return { enabled: s.enabled, preset: s.preset, region: val('mkbsRegion') || s.region, host: val('mkbsHost'), port: +val('mkbsPort') || 0,
      encryption: val('mkbsEnc'), username: val('mkbsUser'), password: val('mkbsPass'), from_name: val('mkbsFromName'), from_email: val('mkbsFrom'),
      reply_to: val('mkbsReply'), rate: +val('mkbsRate') || 0, cap: +val('mkbsCap') || 0, dkim_selector: val('mkbsSel') };
  }
  function keep() { if (!B || !mine()) return; var f = form(); ['region','host','port','encryption','username','from_name','from_email','reply_to','rate','cap','dkim_selector'].forEach(function (k) { if (document.getElementById(idOf(k))) B.sender[k] = f[k]; }); B._pass = val('mkbsPass'); }
  function idOf(k) { return { region: 'mkbsRegion', host: 'mkbsHost', port: 'mkbsPort', encryption: 'mkbsEnc', username: 'mkbsUser', from_name: 'mkbsFromName', from_email: 'mkbsFrom', reply_to: 'mkbsReply', rate: 'mkbsRate', cap: 'mkbsCap', dkim_selector: 'mkbsSel' }[k]; }
  function msg(key) { var m = MSG[key]; return m ? '<div class="mkbs-msg ' + (m.ok ? 'ok' : 'bad') + '">' + H(m.text) + '</div>' : ''; }
  function num(n) { return Number(n || 0).toLocaleString('en-US'); }

  function paint() {
    var h = mine(); if (!h) return;
    if (!B) { h.innerHTML = '<div class="mke-card">Loading…</div>'; return; }
    if (B._error) { h.innerHTML = '<div class="mke-note">' + H(B._error) + '</div>'; return; }
    var s = B.sender, p = preset(s.preset), lt = s.last_test;
    var state = s.active ? ['ok', 'Sending through this server'] : (s.enabled ? ['warn', 'Switched on, not ready'] : ['', 'Switched off']);
    var hero = '<div class="mkbs-hero' + (s.active ? ' on' : '') + '"><div style="min-width:0">'
      + '<span class="mkbs-st ' + state[0] + '"><i></i>' + H(state[1]) + '</span>'
      + '<h3>' + (s.active ? H(s.from_name || 'Your campaigns') + ' &lt;' + H(s.from_email) + '&gt;' : 'Send campaigns through your own bulk email server') + '</h3>'
      + '<p>' + (s.active
          ? 'Every marketing campaign now leaves through <b>' + H(p.key === 'custom' ? s.host : p.label) + '</b>. Order emails and password resets stay on the store mailer' + (B.store_from ? ' (' + H(B.store_from) + ')' : '') + ', so bulk sending never touches them.'
          : (s.enabled ? 'Still needed: ' + H((s.missing || []).join(', ')) + '. Until then campaigns keep using the store mailer.'
            : 'While this is off, campaigns go out through the store mailer' + (B.store_from ? ' (' + H(B.store_from) + ')' : '') + ', exactly as before. Connect a bulk service, test it, then switch it on.')) + '</p>'
      + '<div class="mkbs-facts"><span>Speed <b>' + num(s.rate) + '/min</b></span><span>Daily limit <b>' + num(s.cap) + '</b></span>'
      + (lt ? '<span>Last test <b style="color:' + (lt.ok ? '#1f7a4d' : '#a12622') + '">' + (lt.ok ? 'passed' : 'failed') + '</b>' + (lt.ok ? ' · ' + num(lt.ms) + ' ms' : '') + '</span>' : '<span>Not tested yet</span>') + '</div></div>'
      + '<div class="mkbs-sw"><button type="button" class="mkbs-tog' + (s.enabled ? ' on' : '') + '" data-mkbs="toggle" role="switch" aria-checked="' + (s.enabled ? 'true' : 'false') + '" aria-label="Use this sender for campaigns"></button>' + (s.enabled ? 'On' : 'Off') + '</div></div>'
      + msg('toggle');

    var presets = '<div class="mkbs-presets">' + B.presets.map(function (x) {
      return '<button type="button" class="mkbs-pr' + (x.key === s.preset ? ' on' : '') + '" data-mkbs-preset="' + H(x.key) + '">' + H(x.label) + '<span>' + H(x.key === 'custom' ? 'Any SMTP server' : x.host.replace('{region}', '…')) + '</span></button>';
    }).join('') + '</div>';
    var hostBox = s.preset === 'custom'
      ? '<label class="mke-f"><span class="mke-l">Server (host)</span><input class="mke-in" id="mkbsHost" value="' + H(s.host) + '" placeholder="smtp.yourserver.com" maxlength="190" autocomplete="off"></label>'
      : (s.preset === 'ses' ? '<label class="mke-f"><span class="mke-l">Region</span><select class="mke-in" id="mkbsRegion">' + B.regions.map(function (r) { return '<option' + (r === s.region ? ' selected' : '') + '>' + H(r) + '</option>'; }).join('') + '</select><span class="mke-h">me-central-1 is the UAE region.</span></label>'
        : '<label class="mke-f"><span class="mke-l">Server</span><input class="mke-in" value="' + H(p.host) + '" disabled></label>');
    var conn = '<div class="mke-card"><div class="mkbs-step"><b>1</b><h3>Connect your sending service</h3></div>'
      + '<p class="d">Pick the service you signed up with. Its SMTP details are in that service\'s dashboard (usually under SMTP or API keys).</p>' + presets
      + '<div class="mkbs-g" style="margin-top:12px">' + hostBox
      + '<label class="mke-f"><span class="mke-l">Port</span><input class="mke-in" id="mkbsPort" type="number" min="1" max="65535" value="' + H(s.port) + '"></label>'
      + '<label class="mke-f"><span class="mke-l">Encryption</span><select class="mke-in" id="mkbsEnc"><option value="tls"' + (s.encryption === 'tls' ? ' selected' : '') + '>TLS (STARTTLS) · port 587</option><option value="ssl"' + (s.encryption === 'ssl' ? ' selected' : '') + '>SSL · port 465</option></select></label>'
      + '<label class="mke-f"><span class="mke-l">Username</span><input class="mke-in" id="mkbsUser" value="' + H(s.username || p.user) + '" maxlength="255" autocomplete="off"></label>'
      + '<label class="mke-f" style="grid-column:1/-1"><span class="mke-l">Password / API key</span><input class="mke-in" id="mkbsPass" type="password" value="' + H(B._pass || '') + '" placeholder="' + (s.has_password ? '•••••••• saved — type only to replace it' : 'Paste the SMTP password or API key') + '" maxlength="512" autocomplete="new-password">'
      + '<span class="mke-h">Stored encrypted. It is never shown again, not even to you.' + (s.has_password ? ' <a href="#" data-mkbs="forget">Remove it</a>' : '') + '</span></label></div>'
      + '<div class="mkbs-acts"><button type="button" class="btn" data-mkbs="save">Save</button><button type="button" class="btn ghost" data-mkbs="test">' + (BUSY.test ? 'Testing…' : 'Save & test connection') + '</button></div>' + msg('save') + msg('test') + '</div>';

    var who = '<div class="mke-card"><div class="mkbs-step"><b>2</b><h3>Who the email is from</h3></div>'
      + '<p class="d">Use an address on your own domain, ideally a subdomain only for campaigns, e.g. <b>news@mail.kbeautybliss.com</b>. Bulk sending then never affects the reputation of your order emails.</p>'
      + '<div class="mkbs-g"><label class="mke-f"><span class="mke-l">From name</span><input class="mke-in" id="mkbsFromName" value="' + H(s.from_name) + '" placeholder="K-Beauty Bliss" maxlength="80"></label>'
      + '<label class="mke-f"><span class="mke-l">From email</span><input class="mke-in" id="mkbsFrom" type="email" value="' + H(s.from_email) + '" placeholder="news@mail.kbeautybliss.com" maxlength="190"></label>'
      + '<label class="mke-f" style="grid-column:1/-1"><span class="mke-l">Reply-To <span style="font-weight:400;color:#8c828a">· optional</span></span><input class="mke-in" id="mkbsReply" type="email" value="' + H(s.reply_to) + '" placeholder="' + H(B.store_from || 'info@kbeautybliss.com') + '" maxlength="190"><span class="mke-h">Where customer replies go. Blank: the store\'s usual Reply-To. Replies are a strong "this is wanted mail" signal to Gmail.</span></label></div></div>';

    var speed = '<div class="mke-card"><div class="mkbs-step"><b>3</b><h3>Speed</h3></div>'
      + '<div class="mkbs-g"><label class="mke-f"><span class="mke-l">Emails per minute</span><input class="mke-in" id="mkbsRate" type="number" min="1" max="' + B.limits.rate_max + '" value="' + H(s.rate) + '"><span class="mke-h">Up to ' + num(B.limits.rate_max) + '. Keep within your plan\'s sending rate.</span></label>'
      + '<label class="mke-f"><span class="mke-l">Emails per day</span><input class="mke-in" id="mkbsCap" type="number" min="1" max="' + B.limits.cap_max + '" value="' + H(s.cap) + '"><span class="mke-h">New domain? Warm it up: about 500 the first day, then roughly double each day.</span></label></div>'
      + '<div class="mkbs-acts"><button type="button" class="btn" data-mkbs="save2">Save</button></div>' + msg('save2') + '</div>';

    var dns = '<div class="mke-card"><div class="mkbs-step"><b>4</b><h3>Inbox check (DNS)</h3></div>'
      + '<p class="d">Gmail, Yahoo and Outlook put bulk mail in spam unless the From domain proves it is yours. This reads your DNS live and says exactly what to add.</p>'
      + '<label class="mke-f"><span class="mke-l">DKIM selector <span style="font-weight:400;color:#8c828a">· from your service\'s domain setup</span></span><input class="mke-in" id="mkbsSel" value="' + H(s.dkim_selector) + '" placeholder="e.g. s1, mail, brevo1" maxlength="63"></label>'
      + '<div class="mkbs-acts"><button type="button" class="btn ghost" data-mkbs="dns">' + (BUSY.dns ? 'Checking…' : 'Check DNS now') + '</button></div>'
      + (DNS ? (DNS.domain ? '<div class="mkbs-dns" style="margin-top:12px">' + DNS.records.map(function (r) {
          return '<div class="mkbs-d"><div class="t"><b>' + H(r.record) + '</b><code>' + H(r.host) + '</code><span class="mkbs-chip ' + H(r.status) + '">' + H(r.status === 'ok' ? 'OK' : r.status) + '</span></div>'
            + (r.found ? '<div class="v">' + H(r.found) + '</div>' : '') + (r.fix ? '<div class="f">' + H(r.fix) + '</div>' : '') + '</div>';
        }).join('') + '</div>' : '<div class="mkbs-msg bad">Save a From email first.</div>') : '') + '</div>';

    var test = '<div class="mke-card"><h3>Send a test email</h3><p class="d">A short real email through this server, before you switch it on.</p>'
      + '<div class="mkbs-acts" style="flex-wrap:nowrap"><input class="mke-in" id="mkbsTo" type="email" placeholder="you@gmail.com" maxlength="190" style="flex:1"><button type="button" class="btn" data-mkbs="send">' + (BUSY.send ? 'Sending…' : 'Send') + '</button></div>' + msg('send') + '</div>';

    var safe = '<div class="mke-card"><h3>Already built in, on every campaign</h3><ul class="mkbs-list" style="margin-top:10px">'
      + '<li><i>✓</i><span><b>One-click unsubscribe</b> (List-Unsubscribe-Post, RFC 8058): what Gmail and Yahoo require of bulk senders.</span></li>'
      + '<li><i>✓</i><span><b>Plain-text copy</b> with every HTML email.</span></li>'
      + '<li><i>✓</i><span><b>Feedback-ID</b> per campaign for Gmail Postmaster Tools.</span></li>'
      + '<li><i>✓</i><span><b>Bounces and unsubscribes are never mailed again</b>, so the list stays clean.</span></li>'
      + '<li><i>✓</i><span><b>Steady pacing</b> at your per-minute rate, never a burst.</span></li>'
      + '<li><i class="n">!</i><span><b>Yours to do:</b> SPF, DKIM and DMARC on the From domain (step 4), and keep spam complaints under 0.3%. Send to people who opted in.</span></li></ul></div>';

    h.innerHTML = '<div class="mkbs">' + hero + '<div class="mkbs-two"><div class="mkbs" style="gap:16px">' + conn + who + speed + '</div><div class="mkbs" style="gap:16px">' + dns + test + safe + '</div></div></div>';
  }

  async function load() {
    var j = await api('GET', '');
    if (!mine()) return;
    if (!j.sender) { B = { _error: j.message || 'Could not load the sender.' }; paint(); return; }
    B = j; paint();
  }
  function take(j) { if (j && j.sender) { var pass = ''; B.sender = j.sender; B._pass = pass; } }
  async function save(key, extra) {
    keep(); var body = form(); Object.assign(body, extra || {});
    var j = await api('POST', '', body); if (!mine()) return j;
    take(j); MSG = {}; MSG[key] = { ok: !!j.ok, text: j.message || (j.ok ? 'Saved.' : 'Not saved.') }; paint(); return j;
  }

  document.addEventListener('click', async function (e) {
    if (!mine()) return;
    var t = e.target.closest('[data-mkbs],[data-mkbs-preset]'); if (!t || !B || !B.sender) return;
    var pr = t.getAttribute('data-mkbs-preset');
    if (pr) { keep(); var p = preset(pr); B.sender.preset = pr; B.sender.port = p.port; B.sender.encryption = p.enc; if (p.user && !B.sender.username) B.sender.username = p.user; paint(); return; }
    var a = t.getAttribute('data-mkbs'); e.preventDefault();
    if (a === 'save' || a === 'save2') { await save(a); return; }
    if (a === 'toggle') { await save('toggle', { enabled: !B.sender.enabled }); return; }
    if (a === 'forget') { if (!confirm('Remove the saved password? The sender is switched off until a new one is saved.')) return; var f = await api('POST', '/forget-password', {}); if (!mine()) return; take(f); MSG = { save: { ok: !!f.ok, text: f.message } }; paint(); return; }
    if (a === 'test') {
      if (BUSY.test) return; BUSY.test = 1; paint();
      var sv = await save('save'); if (!mine()) { BUSY = {}; return; }
      if (!sv.ok) { BUSY = {}; paint(); return; }
      var r = await api('POST', '/test', {}); BUSY = {}; if (!mine()) return; take(r);
      MSG = { test: { ok: !!r.ok, text: r.message || 'No answer.' } }; paint(); return;
    }
    if (a === 'dns') {
      if (BUSY.dns) return; keep(); BUSY.dns = 1; paint();
      await save('dnssave'); if (!mine()) { BUSY = {}; return; }
      var d = await api('GET', '/dns'); BUSY = {}; if (!mine()) return; DNS = d.records ? d : { domain: '', records: [] }; delete MSG.dnssave; paint(); return;
    }
    if (a === 'send') {
      var to = val('mkbsTo'); if (BUSY.send) return; keep(); BUSY.send = 1; paint(); var i = document.getElementById('mkbsTo'); if (i) i.value = to;
      var s = await api('POST', '/test-email', { to: to }); BUSY = {}; if (!mine()) return;
      MSG = { send: { ok: !!s.ok, text: s.message || 'No answer.' } }; paint(); var i2 = document.getElementById('mkbsTo'); if (i2) i2.value = to; return;
    }
  });

  window.kbbBulkSender = {
    html: function () { return '<div id="mkbs" data-mkbs-root></div>'; },
    mount: function () { if (!mine()) return; if (B && B.sender) { paint(); return; } paint(); load(); }
  };
})();
</script>
@endverbatim
