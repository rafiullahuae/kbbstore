{{--
    Prices Updates (main menu): Overview · Supplier prices · Email reports · Settings.            Lane PRICES

    Supplier prices on Noon, Amazon, Chemist Warehouse and Aster against the shop's own, for the brands and
    categories the owner picks. One GET draws every screen (admin-api/prices-updates); while a check runs, a
    small status GET (two allowlisted rows) is polled every 2 s and ONLY then: it stops when the run ends, on an
    error, or the moment another screen is on show (ours()). The progress bar's width is the server's percentage
    through calc(); nothing measures layout. Every value printed is escaped; every link was checked against its
    site's own https host on the server.
--}}
@verbatim
<style>
[data-pu]{--pu-green:#16a34a;--pu-greenbg:#e9f7ee;--pu-amber:#a15c00;--pu-amberbg:#fff4dc;--pu-red:#c0262d;--pu-redbg:#fdecec;--pu-blue:#1f5fbf;--pu-bluebg:#e6f0ff;--pu-line:var(--border,#e3e7ec);--pu-soft:var(--ink-soft,#5b6470);--pu-card:var(--surface,#fff);--pu-bg:var(--surface-2,#f4f6f8);font-variant-numeric:tabular-nums}
[data-pu] .pu-card{background:var(--pu-card);border:1px solid var(--pu-line);border-radius:16px;box-shadow:0 1px 2px rgba(16,24,40,.04),0 4px 16px rgba(16,24,40,.04)}
[data-pu] .pu-pad{padding:16px}
[data-pu] .pu-sub{display:flex;gap:4px;flex-wrap:wrap;margin:0 0 14px}
[data-pu] .pu-sub button{font:600 13px/1 inherit;padding:10px 14px;border-radius:999px;border:1px solid var(--pu-line);background:var(--pu-card);color:var(--pu-soft);cursor:pointer;min-height:40px}
[data-pu] .pu-sub button[aria-current=page]{background:var(--ink,#14171c);border-color:var(--ink,#14171c);color:#fff}
[data-pu] .pu-row{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center}
[data-pu] .pu-between{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center}
[data-pu] .pu-muted{color:var(--pu-soft);font-size:13px}
[data-pu] .pu-small{font-size:12px;color:var(--pu-soft)}[data-pu] .pu-match{display:block;margin:0 0 4px;max-width:240px;line-height:1.35}
[data-pu] .pu-btn{font:600 13px/1.2 inherit;padding:9px 14px;border-radius:10px;border:1px solid var(--pu-line);background:var(--pu-card);color:inherit;cursor:pointer;min-height:40px}
[data-pu] .pu-btn.pri{background:var(--pu-green);border-color:var(--pu-green);color:#fff}
[data-pu] .pu-btn.warn{color:var(--pu-red)}
[data-pu] .pu-btn.sm{padding:6px 9px;min-height:32px;font-size:12px;border-radius:8px}
[data-pu] .pu-btn[disabled],[data-pu] .pu-btn[aria-disabled=true]{background:#e5e7eb;border-color:#e5e7eb;color:#8a929c;cursor:not-allowed}
[data-pu] .pu-msg{font-size:13px;padding:10px 12px;border-radius:10px;margin:0 0 12px}
[data-pu] .pu-msg.ok{background:var(--pu-greenbg);color:#0b6e3a}[data-pu] .pu-msg.err{background:var(--pu-redbg);color:var(--pu-red)}[data-pu] .pu-msg.info{background:var(--pu-bluebg);color:var(--pu-blue)}
[data-pu] .pu-prog{display:grid;gap:8px}[data-pu] .pu-mac{margin-top:4px}[data-pu] .pu-mac.on{color:var(--pu-green)}[data-pu] .pu-mac.off{color:var(--pu-amber)}[data-pu] .pu-mac-run{display:grid;gap:6px;margin-top:8px}
[data-pu] .pu-bar{height:10px;border-radius:99px;background:var(--pu-bg);overflow:hidden;border:1px solid var(--pu-line)}
[data-pu] .pu-bar>i{display:block;height:100%;width:calc(var(--p,0) * 1%);background:var(--pu-green);border-radius:99px;transition:width .4s}
[data-pu] .pu-pct{font-size:22px;font-weight:800}
[data-pu] .pu-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:12px 0}
[data-pu] .pu-kpi{background:var(--pu-card);border:1px solid var(--pu-line);border-radius:14px;padding:12px 14px}
[data-pu] .pu-kpi span{display:block;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--pu-soft);font-weight:700}
[data-pu] .pu-kpi b{display:block;font-size:26px;margin:4px 0 2px}
[data-pu] .pu-kpi small{font-size:12px;color:var(--pu-soft)}
[data-pu] .pu-chips{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:0 0 8px}
[data-pu] .pu-chips>em{font:700 11px/1 inherit;letter-spacing:.07em;text-transform:uppercase;color:var(--pu-soft);font-style:normal;width:86px}
[data-pu] .pu-chip{font:600 12.5px/1.2 inherit;padding:7px 11px;border-radius:999px;border:1px solid var(--pu-line);background:var(--pu-card);color:inherit;cursor:pointer;min-height:34px}
[data-pu] .pu-chip span{opacity:.6;margin-left:3px}
[data-pu] .pu-chip[aria-pressed=true]{background:var(--ink,#14171c);border-color:var(--ink,#14171c);color:#fff}
[data-pu] .pu-chip.x{display:inline-flex;gap:6px;align-items:center;cursor:default}
[data-pu] .pu-chip.x button{border:0;background:none;color:inherit;cursor:pointer;font-size:15px;line-height:1;padding:0 2px;min-width:24px;min-height:24px}
[data-pu] .pu-plat{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;padding:4px 10px;border-radius:999px;background:var(--pu-bg);border:1px solid var(--pu-line)}
[data-pu] .pu-dot{width:8px;height:8px;border-radius:50%;display:inline-block;background:#8a929c}
[data-pu] .pu-dot.ok{background:var(--pu-green)}[data-pu] .pu-dot.run{background:var(--pu-amber)}
[data-pu] .pu-search{display:flex;gap:8px;margin:0 0 10px}
[data-pu] .pu-search input,[data-pu] .pu-f input,[data-pu] .pu-f select,[data-pu] .pu-bulk select,[data-pu] .pu-bulk input,[data-pu] .pu-dlg input{font:400 14px/1.3 inherit;padding:9px 11px;border:1px solid var(--pu-line);border-radius:9px;background:var(--pu-card);color:inherit;min-height:40px}
[data-pu] .pu-search input{flex:1 1 auto}
[data-pu] .pu-scroll{overflow-x:auto;border-radius:16px}
[data-pu] table.pu-t{border-collapse:collapse;width:100%;min-width:1180px}
[data-pu] .pu-t th{font-size:11px;letter-spacing:.05em;text-transform:uppercase;color:var(--pu-soft);text-align:left;padding:10px;border-bottom:1px solid var(--pu-line);white-space:nowrap;background:var(--pu-card)}
[data-pu] .pu-t td{padding:10px;border-bottom:1px solid var(--pu-line);vertical-align:top;font-size:13px}
[data-pu] .pu-t tr.br td{background:var(--pu-bg);font-weight:700;font-size:12px;letter-spacing:.06em;text-transform:uppercase;padding:8px 12px}
[data-pu] .pu-t tr.chg td:first-child{box-shadow:inset 4px 0 0 var(--edge,#8a929c)}
[data-pu] .pu-t tr.sel td{background:#f1faf4}
[data-pu] .pu-prod{display:grid;grid-template-columns:52px minmax(0,1fr);gap:10px;width:250px}
[data-pu] .pu-th{width:52px;height:52px;border-radius:10px;border:1px solid var(--pu-line);object-fit:cover;background:var(--pu-bg)}
[data-pu] .pu-prod a{color:inherit;text-decoration:none;font-weight:600}
[data-pu] .pu-brand{font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--pu-soft)}
[data-pu] .pu-strike{text-decoration:line-through;color:#8a929c;font-size:12px;margin-left:4px}
[data-pu] .pu-c{min-width:118px}
[data-pu] .pu-c b{font-size:14px;white-space:nowrap}
[data-pu] .pu-c a{color:var(--pu-blue);font-size:12px;text-decoration:none;white-space:nowrap}
[data-pu] .pu-c .why{display:block;font-size:11.5px;color:#8a929c}
[data-pu] .pu-c .sel{display:block;font-size:11.5px;font-weight:700}
[data-pu] .pu-c .ign{display:block;font-size:11.5px;color:var(--pu-amber);font-weight:600}
[data-pu] .pu-c.best b{background:var(--pu-greenbg);border-radius:6px;padding:1px 5px;margin-left:-5px}
[data-pu] .pu-pv{display:block;font-size:12px;font-weight:700}
[data-pu] .pu-pv.up{color:var(--pu-red)}[data-pu] .pu-pv.down{color:var(--pu-green)}[data-pu] .pu-pv.same{color:#8a929c;font-weight:600}
[data-pu] .pu-tag{display:inline-block;font-size:11px;font-weight:700;padding:3px 7px;border-radius:7px;margin:0 4px 4px 0;white-space:nowrap}
[data-pu] .t-gone,[data-pu] .t-seller{background:var(--pu-amberbg);color:var(--pu-amber)}[data-pu] .t-up{background:var(--pu-redbg);color:var(--pu-red)}[data-pu] .t-down{background:var(--pu-greenbg);color:var(--pu-green)}[data-pu] .t-back{background:var(--pu-bluebg);color:var(--pu-blue)}[data-pu] .t-none{background:var(--pu-bg);color:var(--pu-soft);border:1px solid var(--pu-line)}[data-pu] .t-sug{background:var(--pu-amberbg);color:var(--pu-amber)}
[data-pu] .pu-m{font-weight:800}[data-pu] .pu-m.neg{color:var(--pu-red)}[data-pu] .pu-m.lo{color:var(--pu-amber)}[data-pu] .pu-m.pos{color:var(--pu-green)}
[data-pu] .pu-acts{display:flex;flex-direction:column;gap:4px}
[data-pu] .pu-ca{display:flex;flex-wrap:nowrap;align-items:center;gap:4px;margin-top:4px}
[data-pu] .pu-ca .pu-btn.sm{white-space:nowrap;padding:0 7px;min-height:24px;height:24px;line-height:22px;font-size:11px;border-radius:6px}
[data-pu] .pu-ca a{display:inline-flex;align-items:center;height:24px;box-sizing:border-box;padding:0 7px;border:1px solid var(--pu-line);border-radius:6px;font-size:11px;font-weight:700}
[data-pu] .t-new{background:var(--pu-bluebg);color:var(--pu-blue);font-size:10px;padding:1px 6px;margin:0 0 0 6px;vertical-align:1px}
[data-pu] .pu-mg .pu-pv{font-size:11.5px;white-space:nowrap}
[data-pu] .pu-i{flex:0 0 auto;display:block}[data-pu] .pu-ca .pu-btn.sm,[data-pu] .pu-ca a{gap:4px}[data-pu] .pu-ca .pu-btn.sm{display:inline-flex;align-items:center}
[data-pu] .pu-btn.ok{color:var(--pu-green)}[data-pu] .pu-mo,[data-pu] .pu-pl{display:none}[data-pu] .pu-sa{display:inline-flex;align-items:center;gap:8px}
[data-pu] .pu-flt>summary{display:none}
[data-pu] .t-auto{background:var(--pu-bluebg);color:var(--pu-blue)}
[data-pu] .pu-learn{margin-top:10px;padding-top:10px;border-top:1px dashed var(--pu-line)}
[data-pu] .pu-lrn{display:inline-flex;gap:4px;align-items:center;font-size:12px;padding:3px 9px;border-radius:999px;background:var(--pu-bg);border:1px solid var(--pu-line);color:var(--pu-soft)}
[data-pu] .pu-lrn b{color:var(--ink,#14171c)}[data-pu] .pu-lrn.on{background:var(--pu-greenbg);border-color:#bfe5cc;color:#0b6e3a}
/* ── computer and tablet: the table always fits its box, no sideways scroll; type, spacing and buttons shrink
   with the box (16 Dec 2026, the owner: "auto adjust the font size spacing etc. as per the screen size") ── */
@media (min-width:701px){
[data-pu] .pu-scroll{overflow-x:hidden;container-type:inline-size}
[data-pu] table.pu-t{min-width:0;table-layout:fixed}
[data-pu] .pu-t th{white-space:normal;padding:9px 6px;font-size:10.5px;font-size:clamp(9.5px,.95cqi,11px)}
[data-pu] .pu-t td{padding:9px 6px;font-size:12.5px;font-size:clamp(11px,1.15cqi,13px);overflow-wrap:break-word}
[data-pu] .pu-t th.h-x{width:30px}[data-pu] .pu-t th.h-pn{width:20%}[data-pu] .pu-t th.h-yp{width:8%}[data-pu] .pu-t th.h-by{width:8%}[data-pu] .pu-t th.h-mg{width:9.5%}[data-pu] .pu-t th.h-cg{width:10.5%}
[data-pu] .pu-c{min-width:0}[data-pu] .pu-c b,[data-pu] .pu-t td b{font-size:13px;font-size:clamp(11.5px,1.3cqi,14px)}
[data-pu] .pu-prod{width:auto;grid-template-columns:clamp(34px,4cqi,52px) minmax(0,1fr);gap:8px}[data-pu] .pu-th{width:clamp(34px,4cqi,52px);height:clamp(34px,4cqi,52px)}
[data-pu] .pu-c .why,[data-pu] .pu-c .sel,[data-pu] .pu-c .ign,[data-pu] .pu-pv,[data-pu] .pu-small{font-size:11.5px;font-size:clamp(10.5px,1.05cqi,12px)}
[data-pu] .pu-strike{display:inline-block;margin-left:2px}
[data-pu] .pu-match{max-width:none}[data-pu] .pu-t td.pu-mg .pu-pv,[data-pu] .pu-t td.pu-mg .pu-small{white-space:normal}[data-pu] .pu-t td.pu-mg .pu-tag{font-size:10.5px;padding:2px 6px}
[data-pu] .pu-t td .pu-ca{flex-wrap:nowrap;gap:3px}
[data-pu] .pu-t .pu-tag{white-space:normal}
}
/* a narrow box (a laptop with the menu open): Buy at goes -- the cheapest site is already the green cell and the
   margin is worked from it -- the brand word goes (the group heading says it), and a long listing title is cut to two lines */
@container (max-width:1000px){
[data-pu] .pu-t th.h-by,[data-pu] .pu-t td.pu-by{width:0;padding:0!important;font-size:0;overflow:hidden}[data-pu] .pu-t td.pu-by>*{display:none}
[data-pu] .pu-t th.h-pn{width:20%}[data-pu] .pu-t th.h-mg{width:11%}[data-pu] .pu-t th.h-cg{width:12%}
[data-pu] .pu-prod .pu-brand{display:none}[data-pu] .pu-prod{grid-template-columns:34px minmax(0,1fr)}[data-pu] .pu-th{width:34px;height:34px}
[data-pu] .pu-match{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
[data-pu] .pu-t td .pu-tag{font-size:9.5px;padding:2px 4px;margin-right:0;letter-spacing:-.01em}
[data-pu] .pu-t td,[data-pu] .pu-t th{padding-left:4px;padding-right:4px}[data-pu] .pu-t td.pu-c b{white-space:nowrap;font-size:11px;letter-spacing:-.01em}[data-pu] .pu-t td.pu-c.best b{padding-left:3px;padding-right:3px;margin-left:0}[data-pu] .pu-t td.pu-c .sel,[data-pu] .pu-t td.pu-c .ign,[data-pu] .pu-t td.pu-c .why,[data-pu] .pu-t td .pu-pv,[data-pu] .pu-t td .pu-small{font-size:10.5px;letter-spacing:-.01em}[data-pu] .pu-t td.pu-c .pu-strike{display:block;margin:0}
[data-pu] .pu-ca .pu-btn.sm,[data-pu] .pu-ca a{width:24px;height:24px;min-height:24px}
}
/* at every width the row's buttons are icons only, side by side; each says what it does in its hover tip (16 Dec 2026:
   "these i need only icons with tool tips, to reduce the overal row heights") */
[data-pu] .pu-ca .bl{display:none}
[data-pu] .pu-ca .pu-btn.sm,[data-pu] .pu-ca a{width:26px;height:26px;min-height:26px;padding:0;justify-content:center}
@container (max-width:1000px){[data-pu] .pu-ca .pu-btn.sm,[data-pu] .pu-ca a{width:22px;height:22px;min-height:22px}[data-pu] .pu-t td .pu-ca{gap:2px}[data-pu] .pu-ca .pu-i{width:12px;height:12px}}
[data-pu] .pu-ca .pu-btn.ok{background:var(--pu-greenbg)}[data-pu] .pu-ca .pu-btn.warn{background:var(--pu-redbg)}
/* ── phone: the top of every Prices Updates screen, tighter and calmer (16 Dec 2026) ── */
@media (max-width:700px){
[data-pu] .pu-sub{flex-wrap:nowrap;gap:4px;margin:0 0 12px}[data-pu] .pu-sub button{flex:1 1 auto;font-size:12px;padding:7px 6px;min-height:34px;white-space:nowrap}
[data-pu] .pu-pad{padding:13px}[data-pu] .pu-card{border-radius:14px}[data-pu] .pu-pad b{font-size:14px;line-height:1.35}
[data-pu] .pu-small{font-size:11.5px;line-height:1.45}[data-pu] .pu-row{gap:6px}
[data-pu] .pu-plat{font-size:11px;padding:3px 8px;gap:5px}
[data-pu] .pu-btn{min-height:38px;padding:8px 12px;font-size:12.5px}
[data-pu] .pu-kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:10px 0}[data-pu] .pu-kpi{padding:10px 12px;border-radius:12px}[data-pu] .pu-kpi span{font-size:10px}[data-pu] .pu-kpi b{font-size:20px;margin:2px 0 0}[data-pu] .pu-kpi small{display:block;font-size:11px;line-height:1.35}
[data-pu] .pu-chips{gap:5px;margin:0 0 10px}[data-pu] .pu-chips>em{font-size:10px;margin:2px 0 0}[data-pu] .pu-chip{font-size:12px;padding:5px 10px;min-height:30px}
[data-pu] .pu-search input{min-height:40px;border-radius:12px}
[data-pu] .pu-flt{padding:0}[data-pu] .pu-flt>summary{display:flex;align-items:center;gap:8px;padding:12px 13px;cursor:pointer;list-style:none}[data-pu] .pu-flt>summary::-webkit-details-marker{display:none}
[data-pu] .pu-flt>summary .pu-small{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
[data-pu] .pu-flt>summary::after{content:"";width:8px;height:8px;border-right:2px solid var(--pu-soft);border-bottom:2px solid var(--pu-soft);transform:rotate(45deg);margin:-4px 4px 0 0}[data-pu] .pu-flt[open]>summary::after{transform:rotate(-135deg);margin-top:4px}
[data-pu] .pu-flt[open]{padding:0 13px 4px}[data-pu] .pu-flt[open]>summary{padding:12px 0}
}
/* ── phone: every product is one card, nothing scrolls sideways (16 Dec 2026, the owner) ── */
@media (max-width:700px){
[data-pu] .pu-scroll{overflow:visible;background:none;border:0;box-shadow:none}
[data-pu] table.pu-t{min-width:0;display:block}[data-pu] .pu-t tbody{display:block}
[data-pu] .pu-t thead{display:block}[data-pu] .pu-t thead tr{display:flex;padding:0 2px 8px}[data-pu] .pu-t thead th{display:none;border:0;background:none}
[data-pu] .pu-t thead th:first-child{display:block;padding:0;text-transform:none;letter-spacing:0;font-size:13px;font-weight:600;color:var(--pu-soft)}
[data-pu] .pu-mo{display:block;font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--pu-soft);margin-bottom:2px}
[data-pu] .pu-sa .pu-mo{display:inline;font-size:13px;letter-spacing:0;text-transform:none;margin:0}
[data-pu] .pu-t tr.br{display:block}[data-pu] .pu-t tr.br td{display:block;background:none;border:0;padding:14px 4px 6px;color:var(--pu-soft)}
[data-pu] .pu-t tr.pu-r{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));grid-auto-flow:row dense;gap:6px;position:relative;margin:0 0 10px;padding:10px;background:var(--pu-card);border:1px solid var(--pu-line);border-radius:16px;box-shadow:0 1px 2px rgba(16,24,40,.04),0 4px 14px rgba(16,24,40,.05)}
[data-pu] .pu-t tr.pu-r.chg{border-left:4px solid var(--edge,#8a929c)}[data-pu] .pu-t tr.chg td:first-child{box-shadow:none}
[data-pu] .pu-t tr.pu-r.sel{background:#f1faf4;border-color:#bfe5cc}[data-pu] .pu-t tr.sel td{background:none}
[data-pu] .pu-t tr.pu-r>td{display:block;padding:0;border:0;min-width:0;font-size:12.5px;overflow:hidden}
[data-pu] .pu-t tr.pu-r>td.pu-x{position:absolute;top:10px;right:10px}
[data-pu] .pu-t tr.pu-r>td.pu-pn{grid-column:1/-1;order:1;padding-right:118px;min-height:44px}
[data-pu] .pu-prod .pu-brand{display:none}[data-pu] .pu-prod .pu-tag{margin:2px 0 0}[data-pu] .pu-prod{width:auto;grid-template-columns:44px minmax(0,1fr);gap:10px;align-items:center}[data-pu] .pu-th{width:44px;height:44px}
[data-pu] .pu-prod a{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:13.5px;line-height:1.3}
[data-pu] .pu-t tr.pu-r>td.pu-yp,[data-pu] .pu-t tr.pu-r>td.pu-by,[data-pu] .pu-t tr.pu-r>td.pu-mg{grid-column:span 4;order:2;background:var(--pu-bg);border-radius:10px;padding:7px 8px}
[data-pu] .pu-t tr.pu-r>td.pu-mg{order:3}[data-pu] .pu-yp b,[data-pu] .pu-by b{font-size:13.5px;white-space:nowrap}
[data-pu] .pu-yp .pu-strike{display:none}[data-pu] .pu-yp .pu-small,[data-pu] .pu-by .pu-small{font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-pu] .pu-mg .pu-ys{display:none}[data-pu] .pu-mg .pu-pv{font-size:10.5px;white-space:normal;line-height:1.25}[data-pu] .pu-mg .pu-tag{margin:0;font-size:10.5px}[data-pu] .pu-mg .pu-m{font-size:13.5px}
[data-pu] .pu-t tr.pu-r>td.pu-c{grid-column:span 6;order:4;border:1px solid var(--pu-line);border-radius:10px;padding:7px 8px;display:flex;flex-wrap:wrap;align-items:center;gap:2px 6px;align-content:flex-start}
[data-pu] .pu-t tr.pu-r>td.pu-c>*{flex:0 0 100%}[data-pu] .pu-t tr.pu-r>td.pu-c>b,[data-pu] .pu-t tr.pu-r>td.pu-c>.pu-strike{flex:0 0 auto}
[data-pu] .pu-t tr.pu-r>td.pu-c:not(.e):not(.s){grid-column:1/-1;position:relative;padding-right:84px;min-height:44px}[data-pu] .pu-t tr.pu-r>td.pu-c.s>.pu-pl,[data-pu] .pu-t tr.pu-r>td.pu-c:not(.e):not(.s)>.pu-pl{flex:0 0 auto;margin:0 2px 0 0;align-self:center}[data-pu] .pu-t tr.pu-r>td.pu-c:not(.e):not(.s)>.pu-ca{position:absolute;right:7px;top:50%;transform:translateY(-50%);margin:0;width:auto}
[data-pu] .pu-t tr.pu-r>td.pu-c.best{border-color:#9ed8b2;background:var(--pu-greenbg)}
[data-pu] .pu-t tr.pu-r>td.pu-c.s{grid-column:1/-1;border-color:#f1d29a;background:#fffaf0}[data-pu] .pu-t tr.pu-r>td.pu-c.s.l{border-color:#b9cff3;background:#f3f7ff}
[data-pu] .pu-t tr.pu-r>td.pu-c.e{grid-column:span 3;flex-wrap:nowrap;justify-content:space-between;padding:5px 5px 5px 8px;background:none;border-style:dashed}
[data-pu] .pu-t tr.pu-r>td.pu-c.e>*{flex:0 0 auto}[data-pu] .pu-t tr.pu-r>td.pu-c.e>.pu-pl{flex:1 1 auto;min-width:0}[data-pu] .pu-t tr.pu-r>td.pu-c.e{align-self:start;min-height:40px}[data-pu] .pu-t tr.pu-r>td.pu-c.e .why{display:none}[data-pu] .pu-t tr.pu-r>td.pu-c.e .pu-pl{margin:0;color:#8a929c;font-size:9.5px;letter-spacing:.02em}[data-pu] .pu-t tr.pu-r>td.pu-c.e{padding:4px 4px 4px 7px;gap:2px}
[data-pu] .pu-pl{display:block;font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--pu-soft);margin-bottom:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-pu] .pu-c .why,[data-pu] .pu-c .sel,[data-pu] .pu-c .ign,[data-pu] .pu-c .pu-pv{font-size:11px;line-height:1.3}
[data-pu] .pu-c .pu-match{max-width:none;font-size:11px}
[data-pu] .pu-t tr.pu-r>td.pu-cg{grid-column:1/-1;order:5;display:flex;flex-wrap:wrap;align-items:center;gap:4px;overflow:visible}[data-pu] .pu-t tr.pu-r>td.pu-cg.nc{height:0;margin-top:-6px}[data-pu] .pu-t tr.pu-r>td.pu-cg.nc>.pu-small{display:none}
[data-pu] .pu-cg .pu-tag{margin:0;font-size:10.5px}[data-pu] .pu-cg .pu-dt{display:none}[data-pu] .pu-cg>.pu-small{font-size:11px}
[data-pu] .pu-ca.pu-ra{position:absolute;top:10px;right:44px;margin:0}
[data-pu] .pu-ca{margin-top:4px;gap:6px}[data-pu] .pu-c.e .pu-ca{margin:0}
[data-pu] .pu-ca .bl{display:none}
[data-pu] .pu-ca .pu-btn.sm,[data-pu] .pu-ca a{width:32px;height:32px;min-height:32px;padding:0;justify-content:center;border-radius:9px;background:var(--pu-card)}
[data-pu] .pu-c.e .pu-ca .pu-btn.sm{width:28px;height:28px;min-height:28px}
[data-pu] .pu-ca .pu-i{width:16px;height:16px}
[data-pu] .pu-ca .pu-btn.ok{background:var(--pu-greenbg);border-color:#9ed8b2}[data-pu] .pu-ca .pu-btn.warn{background:var(--pu-redbg);border-color:#f3c2c4}
}[data-pu] .pu-mg .pu-small{white-space:nowrap}
[data-pu] .pu-cb{width:18px;height:18px;accent-color:var(--pu-green)}
[data-pu] .pu-bulk{margin-top:12px;background:var(--pu-card);border:2px solid var(--ink,#14171c);border-radius:14px;box-shadow:0 6px 20px rgba(16,24,40,.10);padding:12px 14px;text-align:left;white-space:normal;display:flex;flex-wrap:wrap;gap:8px 10px;align-items:center}
[data-pu] .pu-bulk input{width:92px}
/* the one-line hover tips: a mouse only (a phone has no hover), never in the way of a click (pointer-events:none), and
   the last column's tips open leftwards so the table's edge does not cut them */
@media (hover:hover) and (pointer:fine){[data-pu] [data-tip]{position:relative}
[data-pu] [data-tip]:hover::after{content:attr(data-tip);position:absolute;bottom:calc(100% + 6px);left:50%;transform:translateX(-50%);z-index:30;white-space:nowrap;padding:6px 9px;border-radius:7px;background:#14171c;color:#fff;font:500 12px/1.2 system-ui,sans-serif;letter-spacing:0;text-transform:none;box-shadow:0 4px 14px rgba(0,0,0,.18);pointer-events:none;animation:pu-tip .15s .25s both}
[data-pu] .pu-ra [data-tip]:hover::after{left:auto;right:0;transform:none}
@keyframes pu-tip{from{opacity:0}to{opacity:1}}}
[data-pu] .pu-bulk{position:relative;padding-right:54px}[data-pu] .pu-bulk>.pu-close{position:absolute;top:10px;right:10px;width:36px;height:36px;display:grid;place-items:center;border:1px solid #f3c4c6;border-radius:999px;background:var(--pu-redbg);color:var(--pu-red);cursor:pointer;padding:0}[data-pu] .pu-bulk>.pu-close:hover{background:var(--pu-red);color:#fff}[data-pu] .pu-bulk>.pu-close svg{width:18px;height:18px}
/* While the edit panel is open, everything but the product(s) being edited and the panel fades and blurs a little
   (16 Dec 2026). Pure CSS (:has), no script; a faded row comes back on hover, so ticking another one still works. A
   browser without :has() simply shows no fade. */
[data-pu]:has(tr.pu-edr)>:not(.pu-scroll),[data-pu]:has(tr.pu-edr) .pu-t thead,[data-pu]:has(tr.pu-edr) .pu-t tbody>tr:not(.sel):not(.pu-edr){opacity:.55;filter:blur(.8px);transition:opacity .18s,filter .18s}
[data-pu] .pu-t tr.pu-edr>td{padding:0 8px 14px;background:none;border-bottom:1px solid var(--pu-line)}[data-pu] .pu-t tr.pu-edr .pu-bulk{margin:0}
@media (max-width:700px){[data-pu] .pu-t tr.pu-edr{display:block;margin:-4px 0 12px}[data-pu] .pu-t tr.pu-edr>td{display:block;padding:0;border:0}}
[data-pu] .pu-man{flex:1 1 100%;order:3;display:grid;gap:6px;max-height:42vh;overflow-y:auto;padding:2px}
[data-pu] .pu-mr{display:flex;align-items:center;gap:8px 12px;flex-wrap:wrap;padding:6px 8px;border:1px solid var(--pu-line);border-radius:10px}
[data-pu] .pu-mn{flex:1 1 200px;min-width:0;font:600 13px/1.3 inherit;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
[data-pu] .pu-mr label{display:inline-flex;align-items:center;gap:6px;font:500 12px/1 inherit;color:var(--pu-soft)}
[data-pu] .pu-mr input{width:84px}
[data-pu] .pu-bulk.m .pu-btn,[data-pu] .pu-bulk.m>.pu-small{order:4}
[data-pu] .pu-seg{display:inline-flex;border:1px solid var(--pu-line);border-radius:10px;overflow:hidden}
[data-pu] .pu-seg button{font:600 13px/1 inherit;border:0;background:var(--pu-card);color:inherit;padding:8px 12px;cursor:pointer;min-height:40px}
[data-pu] .pu-seg button[aria-pressed=true]{background:var(--ink,#14171c);color:#fff}
[data-pu] .pu-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(360px,100%),1fr));gap:14px;align-items:start}
[data-pu] .pu-lst{list-style:none;margin:0;padding:0}
[data-pu] .pu-lst li{display:flex;justify-content:space-between;gap:10px;padding:9px 0;border-bottom:1px solid var(--pu-line);font-size:13.5px}
[data-pu] .pu-lst li:last-child{border:0}
[data-pu] .pu-lst a{color:var(--pu-blue);text-decoration:none}
[data-pu] .pu-f{display:grid;gap:5px;font-size:12.5px;font-weight:700;color:var(--pu-soft);margin:10px 0}
[data-pu] .pu-f small{font-weight:400}
[data-pu] .pu-ck{display:flex;gap:8px;align-items:flex-start;font-size:13.5px;margin:10px 0}
[data-pu] .pu-switch{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;background:var(--pu-bg)}
[data-pu] .pu-switch button{position:relative;width:52px;height:30px;border-radius:99px;border:0;background:#c9ced6;cursor:pointer;flex:none}
[data-pu] .pu-switch button::after{content:"";position:absolute;top:3px;left:3px;width:24px;height:24px;border-radius:50%;background:#fff;transition:left .15s}
[data-pu] .pu-switch button[aria-checked=true]{background:var(--pu-green)}
[data-pu] .pu-switch button[aria-checked=true]::after{left:25px}
[data-pu] .pu-dlgback{position:fixed;inset:0;background:rgba(10,12,16,.45);z-index:60;display:grid;place-items:center;padding:16px}
[data-pu] .pu-dlg{background:var(--pu-card);border-radius:16px;padding:18px;max-width:440px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,.25)}
[data-pu] .pu-dlg h3{margin:0 0 6px;font-size:17px}
[data-pu] .pu-dlg input{width:100%}
[data-pu] .pu-res{max-height:280px;overflow:auto;border:1px solid var(--pu-line);border-radius:10px;margin-top:8px}
[data-pu] .pu-res div{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 10px;border-bottom:1px solid var(--pu-line);font-size:13px}
[data-pu] .pu-key{font-family:ui-monospace,Menlo,monospace;font-size:12.5px;width:100%;padding:9px;border-radius:9px;border:1px solid var(--pu-line);background:var(--pu-bg)}
[data-pu] code{font-size:12px;background:var(--pu-bg);padding:1px 5px;border-radius:5px}
@media (max-width:700px){[data-pu] .pu-chips>em{width:100%}[data-pu] .pu-kpi b{font-size:22px}}
.pu-dash{margin-top:16px}
</style>
<script>
(function () {
  'use strict';
  var SCREENS = { 'prices-overview': 'Overview', 'prices-list': 'Supplier prices', 'prices-email': 'Email reports', 'prices-settings': 'Settings' };
  var ICON = '<path d="M3 17l5-5 4 4 8-8"/><path d="M15 8h5v5"/>';
  var screen = null, data = null, banner = null, seq = 0, pollT = null, busy = false, sel = {}, lastBatch = null, secretShown = null;
  var f = { plat: 'all', brand: 'all', cat: 'all', chg: 'all', show: 'all', q: '' };
  var fOpen = false; /* the phone's Filters panel; always open on a computer */
  var bulk = { kind: 'manual', op: 'increase', sop: 'out_of_stock', mode: 'pct', value: '', target: 'selling', rounding: 'whole' }, typed = {}, anchor = null;
  var CH = { gone: ['Became unavailable', 't-gone', '#a15c00'], up: ['Price up ▲', 't-up', '#c0262d'], seller: ['Seller changed', 't-seller', '#a15c00'], back: ['Became available', 't-back', '#1f5fbf'], down: ['Price down ▼', 't-down', '#16a34a'] };

  function cookie(n) { var m = document.cookie.match('(^|;)\\s*' + n + '\\s*=\\s*([^;]+)'); return m ? decodeURIComponent(m.pop()) : ''; }
  function root() { return window.location.pathname.replace(/\/+$/, '').replace(/\/[^\/]*$/, ''); }
  async function api(path, body) {
    var opts = { headers: { Accept: 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') }, credentials: 'same-origin' };
    if (body !== undefined) { opts.method = 'POST'; opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    var r = await fetch(root() + '/admin-api/prices-updates' + path, opts), p = null;
    try { p = await r.json(); } catch (e) { p = null; }
    if (!r.ok) { var err = new Error('api ' + r.status); err.status = r.status; err.body = p; throw err; }
    return p;
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function say(m) { try { window.toast(m); } catch (e) {} }
  /* a late answer never paints over another screen */
  function ours() { var c = document.querySelector('#content'); return !!c && (!c.firstElementChild || !!c.querySelector('[data-pu]')); }
  function why(e, fb) {
    if (e && e.status === 403) return 'Your role does not include Prices Updates. Ask the owner to add it in Users & Roles.';
    if (e && e.status === 404) return 'Prices Updates is not in this server\'s route table yet. Clear the route cache and reload.';
    if (e && e.status === 429) return 'Too many requests. Wait a minute and try again.';
    return (e && e.body && (e.body.message || e.body.error)) || fb;
  }
  /* small line icons for the action buttons; constant markup, sized by attribute (16 Dec 2026, "icons buttons") */
  var ICONS = { ok: '<path d="M5 12.5l4.5 4.5L19 7.5"/>', no: '<path d="M6 6l12 12M18 6L6 18"/>', open: '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>', edit: '<path d="M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4"/>',
    oos: '<circle cx="12" cy="12" r="8"/><path d="M6.5 17.5l11-11"/>' };
  function ic(n) { return '<svg class="pu-i" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[n] + '</svg>'; }
  /* every icon button says what it does in one short line on hover (16 Dec 2026) -- data-tip, drawn by CSS only */
  function ibtn(cls, attr, icon, label, tip) { return '<button type="button" class="pu-btn sm' + cls + '" ' + attr + ' data-tip="' + esc(tip || label) + '" aria-label="' + esc(tip || label) + '">' + ic(icon) + '<span class="bl">' + label + '</span></button>'; }
  function aed(f) { if (f == null) return '—'; var v = f / 100; return 'AED ' + (f % 100 === 0 ? v.toLocaleString('en-US') : v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })); }
  function when(iso, withDay) {
    if (!iso) return '—';
    var d = new Date(String(iso).replace(' ', 'T') + (/[zZ]|[+-]\d\d:?\d\d$/.test(iso) ? '' : 'Z'));
    if (isNaN(d)) return '—';
    var o = withDay === false ? { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Dubai' } : { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Dubai' };
    return d.toLocaleString('en-GB', o) + (withDay === false ? '' : ' UAE time');
  }
  function plat(k) { var p = (data.report.platforms || []).filter(function (x) { return x.key === k; })[0]; return p ? p.label : k; }
  function platsShown() { return (data.report.platforms || []).map(function (p) { return p.key; }).filter(function (k) { return f.plat === 'all' || f.plat === k; }); }

  /* ---------------------------------------------------------------- the row maths, from shown sites only */
  function rowBest(p) {
    var best = null;
    platsShown().forEach(function (k) { var c = p.platforms[k]; if (c && c.buyable && (best === null || c.price < best.price)) best = { k: k, price: c.price }; });
    return best;
  }
  /* the cheapest confirmed buy in the report before, from the same shown sites: the margin's ▲/▼ */
  function rowPrevBest(p) {
    var pb = null;
    platsShown().forEach(function (k) { var c = p.platforms[k]; if (c && c.confirmed !== false && c.prev_buyable && c.prev_price != null && (pb === null || c.prev_price < pb)) pb = c.prev_price; });
    return pb;
  }
  function rowChanges(p) { var ks = platsShown(); return (p.changes || []).filter(function (c) { return ks.indexOf(c.platform) >= 0; }); }
  function margin(p) { var b = rowBest(p); if (!b || !p.selling) return null; return Math.round((p.selling - b.price) / p.selling * 1000) / 10; }
  function showKind(p) { var m = margin(p); if (m === null) return 'notfound'; if (m < 0) return 'loss'; if (m < 15) return 'low'; return 'ok'; }
  function matches(p, skip) {
    if (skip !== 'brand' && f.brand !== 'all' && String(p.brand_id) !== f.brand) return false;
    if (skip !== 'cat' && f.cat !== 'all' && (p.category_ids || []).map(String).indexOf(f.cat) < 0) return false;
    if (skip !== 'chg' && f.chg !== 'all') { var cs = rowChanges(p); if (f.chg === 'changed' ? !cs.length : !cs.some(function (c) { return c.type === f.chg; })) return false; }
    if (skip !== 'show' && f.show !== 'all' && showKind(p) !== f.show) return false;
    if (skip !== 'q' && f.q) { var q = f.q.toLowerCase(); if ((p.name + ' ' + p.brand).toLowerCase().indexOf(q) < 0) return false; }
    return true;
  }
  function visible() { return (data.report.products || []).filter(function (p) { return matches(p); }); }

  /* ---------------------------------------------------------------- shared pieces */
  function subnav() {
    return '<div class="pu-sub" role="navigation" aria-label="Prices Updates">' + Object.keys(SCREENS).map(function (id) {
      return '<button type="button" data-pu-go="' + id + '"' + (id === screen ? ' aria-current="page"' : '') + '>' + SCREENS[id] + '</button>';
    }).join('') + '</div>';
  }
  /* Noon and Amazon are read on the owner's Mac; it asks the shop once a minute whether Start was pressed */
  function macBusy() { var r = data.report.checks.runner; return !!(r && (r.status === 'running' || r.status === 'queued')); }
  function macLine() {
    var m = data.report.checks.mac, r = data.report.checks.runner;
    if (!m || !m.key) return '<div class="pu-small pu-mac">Noon &amp; Amazon: your Mac is not set up yet (Prices Updates → Settings → Mac runner).</div>';
    var seen = m.seen_at ? 'last seen ' + esc(when(m.seen_at)) : 'not seen yet';
    if (macBusy()) return '<div class="pu-mac-run" role="status" aria-live="polite"><div class="pu-between"><span class="pu-small pu-mac on">Noon &amp; Amazon: your Mac is working now'
      + (r.total ? ' — ' + (r.processed | 0) + ' of ' + (r.total | 0) + ' searches and pages done' : ' — getting started') + '.</span><span class="pu-pct">' + (r.percent | 0) + '%</span></div>'
      + '<div class="pu-bar" role="progressbar" aria-label="Your Mac: Noon and Amazon" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + (r.percent | 0) + '"><i style="--p:' + (r.percent | 0) + '"></i></div></div>';
    if (m.waiting) return m.online
      ? '<div class="pu-small pu-mac on">Noon &amp; Amazon: your Mac starts within a minute.</div>'
      : '<div class="pu-small pu-mac off">Noon &amp; Amazon: waiting for your Mac (' + seen + '). It starts as soon as the Mac is open and online.</div>';
    return '<div class="pu-small pu-mac">Noon &amp; Amazon: your Mac is ready (' + seen + ')' + (r && r.finished_at ? ', last read ' + esc(when(r.finished_at)) : '') + '.</div>';
  }
  function progress() {
    var a = data.report.checks.active, last = data.report.checks.last, can = data.can_manage;
    if (a) {
      var trig = a.trigger === 'scheduled' ? 'the schedule' : (a.trigger === 'added' ? 'newly added products' : 'hand');
      return '<div class="pu-card pu-pad pu-prog" data-pu-prog role="status" aria-live="polite">'
        + '<div class="pu-between"><div><b>' + esc(a.message || 'A check is running.') + '</b><div class="pu-small">' + (a.status === 'queued' ? 'Waiting to start' : 'Reading ' + esc(a.platform || 'the sites')) + ' · started by ' + esc(trig) + '</div></div>'
        + '<span class="pu-pct">' + (a.percent | 0) + '%</span></div>'
        + '<div class="pu-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + (a.percent | 0) + '"><i style="--p:' + (a.percent | 0) + '"></i></div>'
        + '<div class="pu-between"><span class="pu-small">' + (a.processed | 0) + ' of ' + (a.total | 0) + ' products done</span>'
        + (can ? '<button type="button" class="pu-btn" disabled aria-disabled="true" title="A check is already running">Check in progress…</button>' : '') + '</div>' + macLine() + '</div>';
    }
    var lf = data.report.checks.last_failed;
    return '<div class="pu-card pu-pad pu-between" data-pu-prog><div><b>' + (last ? 'Last report: ' + esc(when(last.finished_at)) : 'No report yet') + '</b>'
      + '<div class="pu-small">' + (data.settings.auto ? 'Next automatic check: ' + esc(when(data.settings.next_at)) : 'Automatic checks are off (Prices Updates → Settings).') + '</div>'
      + (lf && lf.error ? '<div class="pu-small" style="color:#c0262d">' + esc(lf.error) + '</div>' : '') + macLine() + '</div>'
      + (can ? (macBusy() ? '<button type="button" class="pu-btn" disabled aria-disabled="true" title="Your Mac is still reading Noon and Amazon">Mac still working…</button>'
        : '<button type="button" class="pu-btn pri" data-pu-run>Start check</button>') : '') + '</div>';
  }
  function head(title, lede) {
    return '<div class="page-head"><div class="pu-small">Prices Updates → ' + esc(SCREENS[screen]) + '</div><h2>' + esc(title) + '</h2>' + (lede ? '<p>' + lede + '</p>' : '') + '</div>' + subnav()
      + (banner ? '<div class="pu-msg ' + (banner.kind || 'err') + '" role="status">' + esc(banner.text) + (banner.undo ? ' <button type="button" class="pu-btn sm" data-pu-undo="' + esc(banner.undo) + '">Undo</button>' : '') + '</div>' : '');
  }
  function counts() {
    var c = { products: 0, changed: 0, buyable: 0, gone: 0, up: 0, seller: 0, back: 0, down: 0, minMargin: null };
    (data.report.products || []).forEach(function (p) {
      c.products++; var cs = rowChanges(p); if (cs.length) c.changed++;
      cs.forEach(function (x) { c[x.type]++; });
      var m = margin(p); if (m !== null) { c.buyable++; if (c.minMargin === null || m < c.minMargin) c.minMargin = m; }
    });
    return c;
  }
  function kpis() {
    var c = counts(), first = !data.report.checks.previous_at;
    return '<div class="pu-kpis">'
      + '<div class="pu-kpi"><span>Products checked</span><b>' + c.products + '</b><small>' + (data.report.scope.brand.length + data.report.scope.category.length) + ' brands / categories watched</small></div>'
      + '<div class="pu-kpi"><span>Found to buy</span><b>' + c.buyable + '</b><small>' + (c.products - c.buyable) + ' not found</small></div>'
      + '<div class="pu-kpi"><span>Lowest margin</span><b>' + (c.minMargin === null ? '—' : c.minMargin + '%') + '</b><small>your price against the cheapest buy</small></div>'
      + '<div class="pu-kpi"><span>Changed since last check</span><b>' + (first && !c.changed ? '—' : c.changed) + '</b><small>' + (first && !c.changed ? 'first check' : c.up + ' up · ' + c.gone + ' gone · ' + c.down + ' down · ' + c.back + ' back') + '</small></div></div>';
  }

  /* ---------------------------------------------------------------- Overview */
  function overview() {
    var rows = (data.report.products || []).filter(function (p) { return p.changes && p.changes.length; });
    rows.sort(function (a, b) { return rank(a.changes[0].type) - rank(b.changes[0].type); });
    var hist = data.history || [];
    return head('Prices Updates', 'Your products on the UAE sites you buy from: Noon (only "Sold by noon"), Amazon (only Amazon.ae or Esthetica), Chemist Warehouse and Aster. Every price links to its page.')
      + progress() + kpis()
      + '<div class="pu-grid"><div class="pu-card pu-pad"><div class="pu-between"><b>Changed since the last report</b><button type="button" class="pu-btn sm" data-pu-go="prices-list" data-pu-only>Only changed products →</button></div>'
      + (rows.length ? '<ul class="pu-lst">' + rows.slice(0, 12).map(function (p) {
        var c = p.changes[0], link = (p.platforms[c.platform] || {}).link;
        return '<li><span><span class="pu-tag ' + CH[c.type][1] + '">' + CH[c.type][0] + '</span>' + esc(p.brand) + ' · ' + esc(p.name) + '<br><span class="pu-small">' + esc(plat(c.platform)) + ': ' + esc(aed(c.from)) + ' → ' + esc(aed(c.to)) + '</span></span>'
          + (link ? '<a href="' + esc(link) + '" target="_blank" rel="noopener noreferrer">Open ↗</a>' : '') + '</li>';
      }).join('') + '</ul>' : '<p class="pu-muted">Nothing changed since the previous report.</p>') + '</div>'
      + '<div class="pu-card pu-pad"><b>Being checked</b><p class="pu-small">Every published product in these brands and categories, new ones included on the next check.</p>' + scopeChips(false)
      + '<div class="pu-row" style="margin-top:10px"><button type="button" class="pu-btn sm" data-pu-go="prices-settings">Add brands or categories →</button></div>'
      + '<hr style="border:0;border-top:1px solid var(--pu-line);margin:14px 0"><b>Price changes made here</b>'
      + (hist.length ? '<ul class="pu-lst">' + hist.map(function (h) {
        return '<li><span>' + esc(h.summary) + ' · ' + h.products + ' product' + (h.products === 1 ? '' : 's') + '<br><span class="pu-small">' + esc(when(h.at)) + '</span></span>'
          + (h.undone ? '<span class="pu-small">Undone</span>' : (data.can_manage ? '<button type="button" class="pu-btn sm" data-pu-undo="' + esc(h.batch) + '">Undo</button>' : '')) + '</li>';
      }).join('') + '</ul>' : '<p class="pu-muted">None yet.</p>') + runnerLine() + '</div></div>';
  }
  function runnerLine() {
    var r = data.report.checks.runner;
    return '<p class="pu-small" style="margin-top:12px">Noon and Amazon are read by your Mac (they refuse servers). ' + (r ? 'Last from the Mac: ' + esc(when(r.finished_at || r.started_at)) + ' (' + esc(r.status) + ').' : 'Nothing received from the Mac yet.') + '</p>';
  }
  function rank(t) { return { gone: 0, up: 1, seller: 2, back: 3, down: 4 }[t]; }
  function scopeChips(removable) {
    var s = data.report.scope, out = [];
    s.brand.forEach(function (b) { out.push('<span class="pu-chip x">Brand · ' + esc(b.name) + (removable ? '<button type="button" aria-label="Stop checking ' + esc(b.name) + '" data-pu-rm="brand:' + b.id + '">×</button>' : '') + '</span>'); });
    s.category.forEach(function (b) { out.push('<span class="pu-chip x">Category · ' + esc(b.name) + (removable ? '<button type="button" aria-label="Stop checking ' + esc(b.name) + '" data-pu-rm="category:' + b.id + '">×</button>' : '') + '</span>'); });
    return '<div class="pu-chips">' + (out.join('') || '<span class="pu-muted">Nothing is being checked. Add a brand or a category.</span>') + '</div>';
  }

  /* ---------------------------------------------------------------- Supplier prices */
  /* what the system has learned from the owner's Confirm / Wrong match, per site (Learning::summary) */
  function learnLine(R) {
    var L = R.learning || {}, parts = (R.platforms || []).map(function (p) {
      var x = L[p.key]; if (!x) return '';
      var n = x.right + x.wrong;
      return '<span class="pu-lrn' + (x.trusted ? ' on' : '') + '"><b>' + esc(p.label) + '</b> ' + (n ? x.right + ' of ' + n + ' right' : 'no answers yet') + ' · ' + (x.trusted ? 'matches exact pages itself' : 'asks you') + '</span>';
    }).join('');
    return '<div class="pu-learn"><span class="pu-small"><b>Self-learning.</b> Every Confirm or Wrong match teaches it. After 8 or more answers with almost no wrong ones, a site\'s exact matches (same words, same size) confirm themselves; one wrong match and it asks you again.</span><div class="pu-row" style="margin-top:6px">' + parts + '</div></div>';
  }
  function fSummary(R) {
    var on = [];
    if (f.plat !== 'all') on.push(plat(f.plat));
    if (f.brand !== 'all') { var b = (R.products || []).filter(function (x) { return String(x.brand_id) === f.brand; })[0]; on.push(b ? b.brand : 'a brand'); }
    if (f.cat !== 'all') on.push('a category');
    if (f.chg !== 'all') on.push(f.chg === 'changed' ? 'changed only' : CH[f.chg][0]);
    if (f.show !== 'all') on.push('margin filter');
    return on.length ? on.join(' · ') : 'All products';
  }
  function chipRow(label, key, opts) {
    return '<div class="pu-chips"><em>' + label + '</em>' + opts.map(function (o) {
      return '<button type="button" class="pu-chip" data-pu-f="' + key + '" data-v="' + esc(o[0]) + '" aria-pressed="' + (f[key] === String(o[0])) + '">' + esc(o[1]) + (o[2] != null ? '<span>' + o[2] + '</span>' : '') + '</button>';
    }).join('') + '</div>';
  }
  function list() {
    var R = data.report, all = R.products || [], last = R.checks.last;
    var n = function (fn, skip) { return all.filter(function (p) { return matches(p, skip) && fn(p); }).length; };
    var platOpts = [['all', 'All platforms', null]].concat(R.platforms.map(function (p) {
      return [p.key, p.label, all.filter(function (x) { return x.platforms[p.key] && x.platforms[p.key].buyable; }).length];
    }));
    var brands = {}; all.forEach(function (p) { if (p.brand_id != null) brands[p.brand_id] = p.brand; });
    var brandOpts = [['all', 'All brands', n(function () { return true; }, 'brand')]].concat(Object.keys(brands).sort(function (a, b) { return brands[a].localeCompare(brands[b]); }).map(function (id) { return [id, brands[id], n(function (p) { return String(p.brand_id) === id; }, 'brand')]; }));
    var catOpts = [['all', 'All', null]].concat(R.scope.category.map(function (c) { return [String(c.id), c.name, n(function (p) { return (p.category_ids || []).indexOf(c.id) >= 0; }, 'cat')]; }));
    var chgOpts = [['all', 'All', null], ['changed', 'Only changed products', n(function (p) { return rowChanges(p).length > 0; }, 'chg')]].concat(['gone', 'up', 'seller', 'back', 'down'].map(function (t) { return [t, CH[t][0], n(function (p) { return rowChanges(p).some(function (c) { return c.type === t; }); }, 'chg')]; }));
    var showOpts = [['all', 'All', null], ['loss', 'Buying costs more than you sell', n(function (p) { return showKind(p) === 'loss'; }, 'show')], ['low', 'Margin under 15%', n(function (p) { return showKind(p) === 'low'; }, 'show')], ['notfound', 'Not found on the platforms shown', n(function (p) { return showKind(p) === 'notfound'; }, 'show')], ['ok', 'Healthy margin', n(function (p) { return showKind(p) === 'ok'; }, 'show')]];
    var rows = visible(), ks = platsShown(), nsel = Object.keys(sel).length;
    var pills = R.platforms.map(function (p) {
      var found = all.filter(function (x) { return x.platforms[p.key] && x.platforms[p.key].state === 'found'; }).length;
      return '<span class="pu-plat"><span class="pu-dot ' + (found ? 'ok' : '') + '"></span>' + esc(p.label) + ' · ' + (p.mode === 'runner' ? 'from your Mac · ' : '') + found + ' of ' + all.length + ' found</span>';
    }).join('');
    var body = '', curBrand = null, at = data.can_manage && nsel ? panelAt(rows) : null;
    rows.forEach(function (p) {
      if (p.brand !== curBrand) { curBrand = p.brand; body += '<tr class="br"><td colspan="' + (6 + ks.length) + '">' + esc(p.brand || 'No brand') + '</td></tr>'; }
      body += rowHtml(p, ks);
      /* the edit panel opens in place, right under the product that was clicked (16 Dec 2026: "i don't want bottom
         sticky. i want instant on screen place when click edit price") */
      if (at === p.id) body += '<tr class="pu-edr"><td colspan="' + (6 + ks.length) + '">' + bulkBar(nsel) + '</td></tr>';
    });
    return head('Supplier prices', null) + progress()
      + '<div class="pu-card pu-pad" style="margin-top:12px"><div class="pu-between"><div><b>' + (last ? 'Report received ' + esc(when(last.finished_at)) : 'No report yet') + '</b><div class="pu-small">' + (R.checks.previous_at ? 'Compared with the report of ' + esc(when(R.checks.previous_at)) : 'First check, so nothing to compare with yet') + '</div></div>'
      + '<div class="pu-row">' + pills + '</div></div><p class="pu-small" style="margin:10px 0 0">Seller rule: Noon counts only "Sold by noon"; Amazon only "Sold by Amazon.ae" or "Esthetica". Other sellers are shown but ignored. A suggested match is not used as a buy price until you confirm it.</p>' + learnLine(R) + '</div>'
      + kpis()
      + '<details class="pu-card pu-pad pu-flt"' + (fOpen || !window.matchMedia('(max-width:700px)').matches ? ' open' : '') + '><summary data-pu-fsum><b>Filters</b><span class="pu-small">' + esc(fSummary(R)) + '</span></summary>' + chipRow('Platform', 'plat', platOpts) + chipRow('Brand', 'brand', brandOpts) + (R.scope.category.length ? chipRow('Category', 'cat', catOpts) : '') + chipRow('Changes', 'chg', chgOpts) + chipRow('Show', 'show', showOpts) + '</details>'
      + '<div class="pu-search" style="margin-top:12px"><input type="search" data-pu-q placeholder="Search a product…" aria-label="Search a product" value="' + esc(f.q) + '"></div>'
      + '<div class="pu-card pu-scroll"><table class="pu-t"><thead><tr><th class="h-x">' + (data.can_manage ? '<label class="pu-sa"><input type="checkbox" class="pu-cb" data-pu-all aria-label="Select all shown"' + (rows.length && rows.every(function (p) { return sel[p.id]; }) ? ' checked' : '') + '><span class="pu-mo">Select all shown</span></label>' : '') + '</th><th class="h-pn">Product</th><th class="h-yp">Your price</th>'
      + ks.map(function (k) { return '<th class="h-c">' + esc(plat(k)) + '</th>'; }).join('') + '<th class="h-by">Buy at</th><th class="h-mg">Margin</th><th class="h-cg">Since last check</th></tr></thead><tbody>'
      + (body || '<tr><td colspan="' + (6 + ks.length) + '" class="pu-muted" style="padding:18px">No product matches these filters.</td></tr>') + '</tbody></table></div>'
      + (data.can_manage && nsel && at === null ? bulkBar(nsel) : '');
  }
  /* Where the panel sits: under the product last clicked (Edit price or its tick box) if it is still selected and on
     show, else under the first selected product on show; selected but all filtered away, under the table. */
  function panelAt(rows) {
    var first = null;
    for (var i = 0; i < rows.length; i++) {
      if (!sel[rows[i].id]) continue;
      if (rows[i].id === anchor) return anchor;
      if (first === null) first = rows[i].id;
    }
    return first;
  }
  function rowHtml(p, ks) {
    var cs = rowChanges(p), b = rowBest(p), m = margin(p);
    var edge = cs.length ? CH[cs[0].type][2] : null;
    var cells = ks.map(function (k) { return cellHtml(p, k, b && b.k === k); }).join('');
    var mk = m === null ? '' : (m < 0 ? 'neg' : (m < 15 ? 'lo' : 'pos'));
    return '<tr class="pu-r ' + (cs.length ? 'chg ' : '') + (sel[p.id] ? 'sel' : '') + '"' + (edge ? ' style="--edge:' + edge + '"' : '') + '>'
      + '<td class="pu-x">' + (data.can_manage ? '<input type="checkbox" class="pu-cb" data-pu-sel="' + p.id + '" aria-label="Select ' + esc(p.name) + '"' + (sel[p.id] ? ' checked' : '') + '>' : '') + '</td>'
      + '<td class="pu-pn"><div class="pu-prod">' + (p.thumb ? '<img class="pu-th" src="' + esc(p.thumb) + '" alt="" width="52" height="52" loading="lazy">' : '<span class="pu-th"></span>') + '<div><div class="pu-brand">' + esc(p.brand) + '</div><a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.name) + '</a>' + (p.is_new && data.report.checks.previous_at ? '<span class="pu-tag t-new" title="Not in the report before">New</span>' : '') + (p.variable ? '<div class="pu-small">Has options</div>' : '') + '</div></div></td>'
      + '<td class="pu-yp"><span class="pu-mo">You sell</span><b>' + esc(aed(p.selling)) + '</b>' + (p.sale_price && p.price && p.sale_price < p.price ? '<span class="pu-strike">' + esc(aed(p.price)) + '</span>' : '') + '<div class="pu-small">' + (p.stock_status === 'instock' ? 'In stock' : (p.stock_status === 'outofstock' ? 'Out of stock' : 'On backorder')) + '</div></td>'
      + cells
      + '<td class="pu-by"><span class="pu-mo">Buy at</span>' + (b ? '<b>' + esc(aed(b.price)) + '</b><div class="pu-small">' + esc(plat(b.k)) + '</div>' : '<b>—</b>') + '</td>'
      + '<td class="pu-mg"><span class="pu-mo">Margin</span>' + marginHtml(p, b, m, mk) + '</td>'
      + '<td class="pu-cg' + (cs.length ? '' : ' nc') + '">' + (cs.length ? cs.map(function (c) { return '<span class="pu-tag ' + CH[c.type][1] + '">' + CH[c.type][0] + ' · ' + esc(plat(c.platform)) + '</span>'; }).join('<br class="pu-dt">') : '<span class="pu-small">' + (data.report.checks.previous_at ? 'No change' : 'First check') + '</span>')
      + (data.can_manage ? '<div class="pu-ca pu-ra">' + ibtn('', 'data-pu-edit="' + p.id + '"', 'edit', 'Edit price', 'Edit the regular and sale price') + (p.stock_status !== 'outofstock' ? ibtn(' warn', 'data-pu-oos="' + p.id + '"', 'oos', 'Out of stock', 'Mark out of stock on your shop') : '') + '</div>' : '') + '</td></tr>';
  }
  /* our price and the margin in one place, with the margin's move since the report before (16 Dec 2026) */
  function marginHtml(p, b, m, mk) {
    var ours = p.selling ? '<div class="pu-small pu-ys">You sell ' + esc(aed(p.selling)) + '</div>' : '';
    if (m === null) return '<span class="pu-tag t-none">Not found</span>' + ours;
    var pb = rowPrevBest(p), mv = '';
    if (data.report.checks.previous_at && pb !== null) {
      var d = pb - b.price; /* the buy got cheaper by d, so the margin grew by d */
      mv = d === 0 ? '<span class="pu-pv same">= same as last report</span>' : '<span class="pu-pv ' + (d > 0 ? 'down' : 'up') + '" title="Margin last report: ' + esc(aed(p.selling - pb)) + '">' + (d > 0 ? '▲ +' : '▼ −') + esc(aed(Math.abs(d)).replace('AED ', '')) + ' · was ' + esc(aed(p.selling - pb)) + '</span>';
    }
    return '<span class="pu-m ' + mk + '">' + esc(aed(p.selling - b.price)) + '</span> <span class="pu-small" style="display:inline">' + m + '%</span>' + mv + ours;
  }
  function cellHtml(p, k, isBest) {
    var c = p.platforms[k] || { state: 'none' }, out = '';
    var open = c.link ? '<a href="' + esc(c.link) + '" target="_blank" rel="noopener noreferrer" data-tip="Open this product on ' + esc(plat(k)) + '" aria-label="Open on ' + esc(plat(k)) + '">' + ic('open') + '<span class="bl">Open</span></a>' : '';
    var edit = data.can_manage ? ibtn('', 'data-pu-link="' + p.id + ':' + k + '"', c.link ? 'edit' : 'link', c.link ? 'Change' : 'Add link', c.link ? 'Use a different ' + plat(k) + ' page' : 'Paste this product\'s ' + plat(k) + ' page') : '';
    var pn = plat(k), pl = '<span class="pu-pl" title="' + esc(pn) + '">' + esc(pn.length > 9 ? pn.split(/\s+/).map(function (w) { return w.charAt(0); }).join('') : pn) + '</span>';
    if (c.state === 'none') return '<td class="pu-c e">' + pl + '<span class="why">— no link yet</span><div class="pu-ca">' + edit + '</div></td>';
    if (c.state === 'pending') out = '<span class="why">Pending: not read yet</span>';
    else if (c.state === 'error') out = '<span class="why" title="' + esc(c.error || '') + '">Could not read the page this time' + (c.error ? ' (' + esc(c.error) + ')' : '') + '</span>';
    else if (c.state === 'unlisted') out = '<span class="why">— not listed</span>';
    else {
      out = '<b>' + esc(aed(c.price)) + '</b>' + (c.was && c.was > c.price ? '<span class="pu-strike">' + esc(aed(c.was)) + '</span>' : '');
      if (c.confirmed === false) { /* a suggestion is not compared with anything until it is confirmed */ }
      else if (c.prev_price != null && c.prev_buyable && c.price != null) {
        var d = c.price - c.prev_price;
        out += d === 0 ? '<span class="pu-pv same">= same as last report</span>' : '<span class="pu-pv ' + (d > 0 ? 'up' : 'down') + '">' + (d > 0 ? '▲ +' : '▼ −') + esc(aed(Math.abs(d)).replace('AED ', '')) + ' · was ' + esc(aed(c.prev_price)) + '</span>';
      } else if (data.report.checks.previous_at && c.prev_state) out += '<span class="pu-pv same">was not available</span>';
      out += c.in_stock === false ? '<span class="ign">Out of stock</span>' : '';
      out += c.seller ? (c.eligible ? '<span class="sel">Sold by ' + esc(c.seller) + '</span>' : '<span class="ign">Sold by ' + esc(c.seller) + ': ignored</span>') : '';
    }
    var sure = '';
    if (c.learned) {
      out += '<span class="pu-tag t-auto" title="The system matched this page itself, from what you confirmed before">Auto-matched</span>' + (c.match ? '<span class="pu-small pu-match">Their listing: ' + esc(c.match) + '</span>' : '');
      sure = data.can_manage && c.link ? ibtn(' ok', 'data-pu-confirm="' + p.id + ':' + k + '"', 'ok', 'Looks right', 'This link is correct (no price is changed)') + ibtn(' warn', 'data-pu-wrong="' + p.id + ':' + k + '"', 'no', 'Wrong match', 'Not the same product: drop this page') : '';
    } else if (c.confirmed === false) {
      out += '<span class="pu-tag t-sug">Suggested match</span>' + (c.match ? '<span class="pu-small pu-match">Their listing: ' + esc(c.match) + '</span>' : '');
      sure = data.can_manage && c.link ? ibtn(' ok', 'data-pu-confirm="' + p.id + ':' + k + '"', 'ok', 'Confirm', 'This link is correct (no price is changed)') + ibtn(' warn', 'data-pu-wrong="' + p.id + ':' + k + '"', 'no', 'Wrong match', 'Not the same product: drop this page') : '';
    }
    /* every action on one short row: Confirm · Wrong match · Open ↗ · Change (16 Dec 2026, "reduce the rows height") */
    var empty = c.state === 'unlisted' && c.confirmed !== false;
    return '<td class="pu-c' + (isBest ? ' best' : '') + (empty ? ' e' : '') + (c.confirmed === false ? ' s' : '') + (c.learned ? ' s l' : '') + '">' + pl + out + '<div class="pu-ca">' + sure + open + edit + '</div></td>';
  }
  /* How to change the price is asked first, and the answer starts on "Type the prices" (16 Dec 2026: "by default price
     change i want manual to edit sale and regular price. the system should ask by formula price or manual price edit").
     The formula (% / AED) and the stock switch are the other two choices. */
  function fAed(f) { return f == null || f <= 0 ? '' : (f % 100 === 0 ? String(f / 100) : (f / 100).toFixed(2)); }
  function typedFor(p) {
    if (!typed[p.id]) typed[p.id] = { regular: fAed(p.price), sale: p.sale_price != null && p.sale_price > 0 && p.sale_price < p.price ? fAed(p.sale_price) : '' };
    return typed[p.id];
  }
  function bulkBar(nsel) {
    var L = data.limits, k = bulk.kind;
    var kinds = '<span class="pu-seg" role="group" aria-label="How to change">' + [['manual', 'Type the prices'], ['formula', 'By formula'], ['stock', 'Stock']].map(function (o) {
      return '<button type="button" data-pu-kind="' + o[0] + '" aria-pressed="' + (k === o[0]) + '">' + o[1] + '</button>';
    }).join('') + '</span>';
    var mid = '';
    if (k === 'manual') {
      var byId = {}; (data.report.products || []).forEach(function (p) { byId[p.id] = p; });
      mid = '<div class="pu-man">' + Object.keys(sel).map(function (id) {
        var p = byId[id]; if (!p) return '';
        if (p.variable) return '<div class="pu-mr"><span class="pu-mn">' + esc(p.name) + '</span><span class="pu-small">Has options: change each option in the product editor.</span></div>';
        var t = typedFor(p);
        return '<div class="pu-mr"><span class="pu-mn" title="' + esc(p.name) + '">' + esc(p.name) + '</span>'
          + '<label>Regular<input type="text" inputmode="decimal" data-pu-ty="' + p.id + ':regular" value="' + esc(t.regular) + '" aria-label="Regular price, AED"></label>'
          + '<label>Sale<input type="text" inputmode="decimal" data-pu-ty="' + p.id + ':sale" value="' + esc(t.sale) + '" placeholder="none" aria-label="Sale price, AED (empty for no sale)"></label></div>';
      }).join('') + '</div>';
    } else if (k === 'formula') {
      mid = '<select data-pu-b="op" aria-label="Action"><option value="increase"' + (bulk.op === 'increase' ? ' selected' : '') + '>Increase price</option><option value="decrease"' + (bulk.op === 'decrease' ? ' selected' : '') + '>Decrease price</option></select>'
        + '<span class="pu-seg"><button type="button" data-pu-mode="pct" aria-pressed="' + (bulk.mode === 'pct') + '">%</button><button type="button" data-pu-mode="aed" aria-pressed="' + (bulk.mode === 'aed') + '">AED</button></span>'
        + '<input type="number" inputmode="decimal" min="0" step="0.5" max="' + (bulk.mode === 'pct' ? L.pct : L.aed) + '" data-pu-b="value" aria-label="Amount" value="' + esc(bulk.value) + '" placeholder="' + (bulk.mode === 'pct' ? '5' : '10') + '">'
        + '<select data-pu-b="target" aria-label="Which price"><option value="selling"' + (bulk.target === 'selling' ? ' selected' : '') + '>Selling price (sale price when on sale)</option><option value="both"' + (bulk.target === 'both' ? ' selected' : '') + '>Regular and sale price</option></select>'
        + '<select data-pu-b="rounding" aria-label="Rounding"><option value="whole"' + (bulk.rounding === 'whole' ? ' selected' : '') + '>Round to whole AED</option><option value="nine"' + (bulk.rounding === 'nine' ? ' selected' : '') + '>End in 9 (AED 109)</option></select>';
    } else {
      mid = '<select data-pu-b="sop" aria-label="Stock"><option value="out_of_stock"' + (bulk.sop === 'out_of_stock' ? ' selected' : '') + '>Mark out of stock</option><option value="in_stock"' + (bulk.sop === 'in_stock' ? ' selected' : '') + '>Mark in stock</option></select>';
    }
    /* the red ✕ closes the box without saving anything (16 Dec 2026) -- the same as Clear */
    return '<div class="pu-bulk' + (k === 'manual' ? ' m' : '') + '" data-pu-bulk><button type="button" class="pu-close" data-pu-clear title="Close without saving" aria-label="Close without saving">' + ic('no') + '</button><b>' + nsel + ' selected</b>' + kinds + mid
      + '<button type="button" class="pu-btn pri" data-pu-apply' + (busy ? ' disabled' : '') + '>' + (busy ? 'Applying…' : (k === 'manual' ? 'Save prices' : 'Apply')) + '</button><button type="button" class="pu-btn" data-pu-clear>Clear</button>'
      + '<span class="pu-small">Through the product editor\'s own save · up to ' + L.rows + ' products · Undo afterwards</span></div>';
  }

  /* ---------------------------------------------------------------- Email reports */
  function email() {
    var s = data.settings, rows = (data.report.products || []).filter(function (p) { return p.changes && p.changes.length; });
    rows.sort(function (a, b) { return rank(a.changes[0].type) - rank(b.changes[0].type); });
    var dis = data.can_manage ? '' : ' disabled';
    return head('Email reports', 'After every check, one email with only the products that changed, worst first: became unavailable, price up, seller changed, became available, price down. Each line links to the page.')
      + '<div class="pu-grid"><div class="pu-card pu-pad"><b>Sending</b>'
      + '<label class="pu-ck"><input type="checkbox" data-pu-s="email_on"' + (s.email_on ? ' checked' : '') + dis + '> Email the report after each check</label>'
      + '<label class="pu-ck"><input type="checkbox" data-pu-s="email_skip_empty"' + (s.email_skip_empty ? ' checked' : '') + dis + '> Skip the email when nothing changed</label>'
      + '<label class="pu-f">Send to<input type="text" data-pu-s="email_to" value="' + esc((s.email_to || []).join(', ')) + '" placeholder="' + esc((s.default_to || []).join(', ') || 'name@example.com') + '"' + dis + '><small>Up to 5 addresses, separated by commas. Empty: the shop\'s merchant email' + ((s.default_to || []).length && !(s.email_to || []).length ? ' (' + esc(s.default_to.join(', ')) + ')' : '') + '.</small></label>'
      + (data.can_manage ? '<div class="pu-row"><button type="button" class="pu-btn pri" data-pu-save="email">Save</button><button type="button" class="pu-btn" data-pu-test>Send test email</button></div>' : '') + '</div>'
      + '<div class="pu-card pu-pad"><b>What the next email would list</b>' + (rows.length ? '<ul class="pu-lst">' + rows.slice(0, 15).map(function (p) {
        return '<li><span>' + p.changes.map(function (c) { return '<span class="pu-tag ' + CH[c.type][1] + '">' + CH[c.type][0] + '</span>'; }).join('') + '<br>' + esc(p.brand) + ' · ' + esc(p.name) + '</span><a href="' + esc(p.url) + '" target="_blank" rel="noopener">Product</a></li>';
      }).join('') + '</ul>' : '<p class="pu-muted">Nothing changed since the previous report' + (s.email_skip_empty ? ', so no email would be sent.' : '.') + '</p>') + '</div></div>';
  }

  /* ---------------------------------------------------------------- Settings */
  function settings() {
    var s = data.settings, dis = data.can_manage ? '' : ' disabled';
    return head('Settings', null) + progress()
      + '<div class="pu-grid" style="margin-top:12px"><div class="pu-card pu-pad"><b>Automatic checks</b>'
      + '<div class="pu-switch" style="margin-top:10px"><button type="button" role="switch" aria-checked="' + !!s.auto + '" aria-label="Automatic checks" data-pu-auto' + dis + '></button><div><b>Automatic checks: ' + (s.auto ? 'On' : 'Off') + '</b><div class="pu-small">' + (s.auto ? 'Next: ' + esc(when(s.next_at)) : 'Only when you press Start check.') + '</div></div></div>'
      + '<label class="pu-f">How often<select data-pu-s="frequency"' + dis + '>' + Object.keys(s.frequencies).map(function (k) { return '<option value="' + esc(k) + '"' + (s.frequency === k ? ' selected' : '') + '>' + esc(s.frequencies[k]) + '</option>'; }).join('') + '</select></label>'
      + '<label class="pu-f">At (UAE time)<select data-pu-s="time"' + dis + '>' + s.times.map(function (t) { return '<option' + (s.time === t ? ' selected' : '') + '>' + esc(t) + '</option>'; }).join('') + '</select></label>'
      + (data.can_manage ? '<button type="button" class="pu-btn pri" data-pu-save="schedule">Save</button>' : '') + '</div>'
      + '<div class="pu-card pu-pad"><b>Brands and categories being checked</b><p class="pu-small">Every published product in them, de-duplicated. Products added to them later are picked up on the next check.</p>' + scopeChips(data.can_manage)
      + (data.can_manage ? '<form class="pu-search" data-pu-find style="margin-top:8px"><input type="search" data-pu-fq placeholder="Find a brand or category on the shop…" aria-label="Find a brand or category" maxlength="60"><button type="submit" class="pu-btn">Search</button></form><div data-pu-results></div>' : '') + '</div>'
      + '<div class="pu-card pu-pad"><b>Noon and Amazon: the Mac runner</b><p class="pu-small">Noon and Amazon refuse servers, so a small program on your Mac reads them (Monday and Thursday mornings, in a Chrome window kept off-screen) and sends the results here, signed with a key. See docs/PRICES-RUNNER.md.</p>'
      + '<p class="pu-small">Key: ' + (s.has_secret ? 'made' : 'not made yet') + '</p>'
      + (secretShown ? '<label class="pu-f">Copy this key into the runner now: it is not shown again<input class="pu-key" readonly value="' + esc(secretShown) + '" data-pu-keyv></label>' : '')
      + (data.can_secret ? '<button type="button" class="pu-btn" data-pu-secret>' + (s.has_secret ? 'Make a new key (the old one stops)' : 'Make the key') + '</button>' : '<p class="pu-small">Only the owner can make the key.</p>')
      + runnerLine() + '</div></div>';
  }

  /* ---------------------------------------------------------------- paint, load, poll */
  function render() {
    var c = document.querySelector('#content');
    if (!c || !ours() || !screen) return;
    if (!data) { c.innerHTML = '<div class="wrap" data-pu><div class="page-head"><h2>Prices Updates</h2><p>' + esc(banner ? banner.text : 'Loading…') + '</p></div></div>'; return; }
    var y = window.scrollY;
    c.innerHTML = '<div class="wrap" data-pu>' + (screen === 'prices-list' ? list() : screen === 'prices-email' ? email() : screen === 'prices-settings' ? settings() : overview()) + '</div>';
    window.scrollTo(0, y);
  }
  async function load() {
    var mine = ++seq; macPolls = 0;
    try { var d = await api(''); if (mine !== seq || !ours()) return; data = d; }
    catch (e) { if (mine !== seq) return; data = null; banner = { text: why(e, 'Could not load Prices Updates.') }; }
    render(); watch();
  }
  /* poll ONLY while this screen is on show and something is moving: every 2 s while a check runs, every 15 s while
     the Mac is working or about to start -- and that slow poll gives up after 10 minutes, so a Mac left shut never
     keeps this page asking */
  var macPolls = 0;
  function watch() {
    if (pollT) { clearTimeout(pollT); pollT = null; }
    if (!data) return;
    var m = data.report.checks.mac || {};
    if (data.report.checks.active) { macPolls = 0; pollT = setTimeout(poll, 2000); return; }
    if ((macBusy() || m.waiting) && macPolls < 40) { macPolls++; pollT = setTimeout(poll, 15000); }
  }
  async function poll() {
    pollT = null;
    if (!ours() || !screen || !document.querySelector('[data-pu]')) return;
    var s;
    try { s = await api('/status'); } catch (e) { banner = { text: why(e, 'Lost touch with the check. Reload to see where it is.') }; render(); return; }
    if (!ours() || !data) return;
    var was = data.report.checks.active, macWas = macBusy();
    data.report.checks.active = s.active;
    if (s.mac) data.report.checks.mac = s.mac;
    if (s.runner !== undefined) data.report.checks.runner = s.runner;
    if (!s.active && !was) {
      if (macWas && !macBusy()) { banner = { kind: 'ok', text: 'Your Mac finished reading Noon & Amazon.' }; return load(); }
      var pb = document.querySelector('[data-pu-prog]');
      if (pb) { var tt = document.createElement('div'); tt.innerHTML = progress(); pb.replaceWith(tt.firstChild); }
      return watch();
    }
    if (!s.active) {
      banner = s.last && s.last.status === 'failed' ? { text: s.last.error || 'The check stopped.' } : { kind: 'ok', text: 'Check finished: ' + (s.last ? s.last.found + ' prices found, ' + s.last.changes + ' change' + (s.last.changes === 1 ? '' : 's') + '.' : 'done.') };
      if (was) return load();
      return render();
    }
    var box = document.querySelector('[data-pu-prog]');
    if (box) { var t = document.createElement('div'); t.innerHTML = progress(); box.replaceWith(t.firstChild); } else render();
    watch();
  }

  async function run(only) {
    if (busy) return; busy = true;
    try { var r = await api('/run', only ? { only: only } : {}); banner = { kind: 'info', text: r.message }; data.report.checks.active = r.check; say(r.message); }
    catch (e) { banner = { text: why(e, 'The check did not start.') }; if (e.body && e.body.check) data.report.checks.active = e.body.check; }
    busy = false; render(); watch();
  }
  async function act(body) {
    if (busy) return; busy = true; render();
    try {
      var r = await api('/actions', body);
      lastBatch = r.batch || null;
      banner = { kind: r.ok ? 'ok' : 'err', text: r.message + (r.skipped && r.skipped.length ? ' Skipped: ' + r.skipped.slice(0, 6).map(function (s) { return s.name + ' (' + s.why + ')'; }).join('; ') + (r.skipped.length > 6 ? '…' : '') : ''), undo: lastBatch };
      if (r.ok) { sel = {}; typed = {}; }
    } catch (e) { banner = { text: why(e, 'Nothing was changed.') }; }
    busy = false; await load();
  }
  async function undo(batch) {
    if (busy) return; busy = true;
    try { var r = await api('/actions/' + encodeURIComponent(batch) + '/undo', {}); banner = { kind: r.ok ? 'ok' : 'err', text: r.message }; }
    catch (e) { banner = { text: why(e, 'Not undone.') }; }
    busy = false; await load();
  }
  async function saveSettings(which) {
    var g = function (k) { return document.querySelector('[data-pu] [data-pu-s="' + k + '"]'); }, body = {};
    if (which === 'email') { body.email_on = g('email_on').checked; body.email_skip_empty = g('email_skip_empty').checked; body.email_to = g('email_to').value; }
    else { body.frequency = g('frequency').value; body.time = g('time').value; }
    try { var r = await api('/settings', body); data.settings = r.settings; banner = { kind: 'ok', text: 'Saved.' }; say('Saved'); }
    catch (e) { banner = { text: why(e, 'Not saved.') }; }
    render();
  }

  /* the Yes / No after adding a brand or category */
  function ask(n, ids) {
    var c = document.querySelector('[data-pu]'); if (!c) return;
    var d = document.createElement('div'); d.className = 'pu-dlgback'; d.setAttribute('data-pu-dlg', '');
    d.innerHTML = '<div class="pu-dlg" role="dialog" aria-modal="true" aria-labelledby="puDlgT"><h3 id="puDlgT">Check the ' + n + ' new product' + (n === 1 ? '' : 's') + ' now?</h3><p class="pu-small">Yes reads Chemist Warehouse and Aster for them straight away. No just saves; they are included in the next scheduled check.</p>'
      + '<div class="pu-row" style="justify-content:flex-end;margin-top:12px"><button type="button" class="pu-btn" data-pu-no>No, just save</button><button type="button" class="pu-btn pri" data-pu-yes>Yes, check now</button></div></div>';
    c.appendChild(d);
    d.querySelector('[data-pu-yes]').focus();
    d.addEventListener('click', function (e) {
      if (e.target.closest('[data-pu-yes]')) { d.remove(); run(ids); }
      else if (e.target.closest('[data-pu-no]') || e.target === d) { d.remove(); }
    });
  }
  async function scopeChange(add, remove) {
    try {
      var r = await api('/scope', { add: add, remove: remove });
      data.report.scope = r.scope;
      banner = { kind: 'ok', text: 'Saved. ' + r.products + ' product' + (r.products === 1 ? '' : 's') + ' are being checked.' };
      await load();
      if (r.added_products && r.added_products.length) ask(r.added_products.length, r.added_products);
    } catch (e) { banner = { text: why(e, 'Not saved.') }; render(); }
  }
  function linkDialog(pid, k, confirmOnly) {
    var p = (data.report.products || []).filter(function (x) { return x.id === pid; })[0]; if (!p) return;
    var c = p.platforms[k] || {}, host = { noon: 'www.noon.com', amazon: 'www.amazon.ae', cw: 'www.chemistwarehouse.ae', aster: 'www.myaster.com' }[k];
    if (confirmOnly) return saveLink(pid, k, c.link, false, 'Confirmed: the system now knows this ' + plat(k) + ' link is the right product. Nothing on your shop was changed.');
    var d = document.createElement('div'); d.className = 'pu-dlgback';
    d.innerHTML = '<form class="pu-dlg" role="dialog" aria-modal="true" aria-labelledby="puLnT"><h3 id="puLnT">' + esc(p.name) + ' on ' + esc(plat(k)) + '</h3><p class="pu-small">Paste the product\'s page on https://' + host + '/ — the same size and variant as yours.</p>'
      + '<input type="url" required maxlength="500" placeholder="https://' + host + '/…" value="' + esc(c.link || '') + '" aria-label="Page address">'
      + '<div class="pu-row" style="justify-content:space-between;margin-top:12px">' + (c.link ? '<button type="button" class="pu-btn warn" data-pu-lrm>Remove link</button>' : '<span></span>') + '<span class="pu-row"><button type="button" class="pu-btn" data-pu-lx>Cancel</button><button type="submit" class="pu-btn pri">Save</button></span></div></form>';
    document.querySelector('[data-pu]').appendChild(d);
    var inp = d.querySelector('input'); inp.focus();
    d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-pu-lx]')) d.remove(); else if (e.target.closest('[data-pu-lrm]')) { d.remove(); saveLink(pid, k, null, true); } });
    d.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); d.remove(); saveLink(pid, k, inp.value, false); });
  }
  async function wrongMatch(pid, k) {
    try { await api('/links/' + pid, { platform: k, wrong: true }); banner = { kind: 'ok', text: 'Removed. That page will not be suggested for this product again.' }; await load(); }
    catch (e) { banner = { text: why(e, 'Not removed.') }; render(); }
  }
  async function saveLink(pid, k, url, remove, said) {
    try { await api('/links/' + pid, remove ? { platform: k, remove: true } : { platform: k, url: url }); banner = { kind: 'ok', text: remove ? 'Link removed.' : (said || 'Link saved. It is read on the next check.') }; await load(); }
    catch (e) { banner = { text: why(e, 'Not saved.') }; render(); }
  }

  /* ---------------------------------------------------------------- events */
  document.addEventListener('click', function (e) {
    var t = e.target; if (!t.closest) return;
    var dash = t.closest('[data-pu-dash]'); if (dash) { window.go(dash.getAttribute('data-pu-dash')); return; }
    if (!t.closest('[data-pu]') || t.closest('[data-pu-dlg]')) return;
    if (t.closest('[data-pu-fsum]')) { fOpen = !t.closest('details').open; return; }
    var g = t.closest('[data-pu-go]'); if (g) { if (g.hasAttribute('data-pu-only')) f.chg = 'changed'; window.go(g.getAttribute('data-pu-go')); return; }
    if (t.closest('[data-pu-run]')) { run(null); return; }
    var fb = t.closest('[data-pu-f]'); if (fb) { f[fb.getAttribute('data-pu-f')] = fb.getAttribute('data-v'); render(); return; }
    var u = t.closest('[data-pu-undo]'); if (u) { undo(u.getAttribute('data-pu-undo')); return; }
    var ed = t.closest('[data-pu-edit]'); if (ed) { sel = {}; sel[ed.getAttribute('data-pu-edit')] = true; anchor = +ed.getAttribute('data-pu-edit'); bulk.kind = 'manual'; render(); var bb = document.querySelector('[data-pu-bulk] ' + (bulk.kind === 'manual' ? '[data-pu-ty]' : '[data-pu-b="value"]')); if (bb) bb.focus(); return; }
    var kd = t.closest('[data-pu-kind]'); if (kd) { bulk.kind = kd.getAttribute('data-pu-kind'); render(); return; }
    var oo = t.closest('[data-pu-oos]'); if (oo) { if (window.confirm('Mark this product out of stock on the shop?')) act({ op: 'out_of_stock', ids: [+oo.getAttribute('data-pu-oos')] }); return; }
    var md = t.closest('[data-pu-mode]'); if (md) { bulk.mode = md.getAttribute('data-pu-mode'); render(); return; }
    if (t.closest('[data-pu-clear]')) { sel = {}; typed = {}; render(); return; }
    if (t.closest('[data-pu-apply]')) {
      var ids = Object.keys(sel).map(Number), n = ids.length + ' product' + (ids.length === 1 ? '' : 's');
      if (bulk.kind === 'manual') {
        var prices = {}; ids.forEach(function (id) { if (typed[id]) prices[id] = { regular: typed[id].regular, sale: typed[id].sale }; });
        if (!Object.keys(prices).length) { banner = { text: 'Type a price first.' }; render(); return; }
        if (window.confirm('Save the typed prices for ' + n + '? You can undo it afterwards.')) act({ op: 'set', prices: prices, ids: ids });
        return;
      }
      if (bulk.kind === 'stock') { if (window.confirm((bulk.sop === 'out_of_stock' ? 'Mark out of stock' : 'Mark in stock') + ' for ' + n + '? You can undo it afterwards.')) act({ op: bulk.sop, ids: ids }); return; }
      var v = parseFloat(bulk.value);
      if (!(v > 0)) { banner = { text: 'Enter the amount first.' }; render(); return; }
      if (window.confirm((bulk.op === 'increase' ? 'Increase' : 'Decrease') + ' by ' + (bulk.mode === 'pct' ? v + '%' : 'AED ' + v) + ' for ' + n + '? You can undo it afterwards.')) act({ op: bulk.op, mode: bulk.mode, value: v, target: bulk.target, rounding: bulk.rounding, ids: ids });
      return;
    }
    var lk = t.closest('[data-pu-link]'); if (lk) { var a = lk.getAttribute('data-pu-link').split(':'); linkDialog(+a[0], a[1], false); return; }
    var cf = t.closest('[data-pu-confirm]'); if (cf) { var b = cf.getAttribute('data-pu-confirm').split(':'); linkDialog(+b[0], b[1], true); return; }
    var wr = t.closest('[data-pu-wrong]'); if (wr) { var w = wr.getAttribute('data-pu-wrong').split(':'); wrongMatch(+w[0], w[1]); return; }
    var sv = t.closest('[data-pu-save]'); if (sv) { saveSettings(sv.getAttribute('data-pu-save')); return; }
    if (t.closest('[data-pu-test]')) { api('/test-email', {}).then(function (r) { banner = { kind: 'ok', text: r.message }; render(); }, function (er) { banner = { text: why(er, 'Not sent.') }; render(); }); return; }
    var au = t.closest('[data-pu-auto]'); if (au) { api('/settings', { auto: !data.settings.auto }).then(function (r) { data.settings = r.settings; banner = { kind: 'ok', text: 'Automatic checks ' + (r.settings.auto ? 'on' : 'off') + '.' }; render(); }, function (er) { banner = { text: why(er, 'Not saved.') }; render(); }); return; }
    if (t.closest('[data-pu-secret]')) { if (!window.confirm('Make a new key? The Mac runner stops working until you paste the new key into it.')) return; api('/runner-secret', {}).then(function (r) { secretShown = r.secret; data.settings.has_secret = true; banner = { kind: 'info', text: r.message }; render(); }, function (er) { banner = { text: why(er, 'No key was made.') }; render(); }); return; }
    var rm = t.closest('[data-pu-rm]'); if (rm) { var x = rm.getAttribute('data-pu-rm').split(':'); if (window.confirm('Stop checking this ' + x[0] + '? Its products drop out of the list unless another watched brand or category holds them.')) scopeChange([], [{ kind: x[0], id: +x[1] }]); return; }
    var ad = t.closest('[data-pu-add]'); if (ad) { var y = ad.getAttribute('data-pu-add').split(':'); scopeChange([{ kind: y[0], id: +y[1] }], []); return; }
  });
  /* Esc closes the edit box too, without saving */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && document.querySelector('[data-pu] [data-pu-bulk]') && !document.querySelector('[data-pu-dlg]')) { sel = {}; typed = {}; render(); }
  });
  document.addEventListener('change', function (e) {
    var t = e.target; if (!t.closest || !t.closest('[data-pu]')) return;
    if (t.hasAttribute('data-pu-sel')) { var id = t.getAttribute('data-pu-sel'); if (t.checked) { sel[id] = true; anchor = +id; } else delete sel[id]; render(); }
    else if (t.hasAttribute('data-pu-all')) { visible().forEach(function (p) { if (t.checked) sel[p.id] = true; else delete sel[p.id]; }); render(); }
    else if (t.getAttribute('data-pu-b')) { bulk[t.getAttribute('data-pu-b')] = t.value; }
  });
  document.addEventListener('input', function (e) {
    var t = e.target; if (!t.closest || !t.closest('[data-pu]')) return;
    if (t.hasAttribute('data-pu-q')) { f.q = t.value; var pos = t.selectionStart; render(); var q = document.querySelector('[data-pu-q]'); if (q) { q.focus(); try { q.setSelectionRange(pos, pos); } catch (x) {} } }
    else if (t.getAttribute('data-pu-b') === 'value') bulk.value = t.value;
    else if (t.hasAttribute('data-pu-ty')) { var ty = t.getAttribute('data-pu-ty').split(':'); if (typed[ty[0]]) typed[ty[0]][ty[1]] = t.value; }
  });
  /* the picker searches on Enter / Search, never per keystroke */
  document.addEventListener('submit', function (e) {
    var fm = e.target; if (!fm.closest || !fm.closest('[data-pu]') || !fm.hasAttribute('data-pu-find')) return;
    e.preventDefault();
    var q = fm.querySelector('[data-pu-fq]').value, box = document.querySelector('[data-pu-results]');
    api('/scope/search?q=' + encodeURIComponent(q)).then(function (r) {
      if (!box || !ours()) return;
      box.innerHTML = '<div class="pu-res">' + (r.results.length ? r.results.map(function (x) {
        return '<div><span>' + (x.kind === 'brand' ? 'Brand' : 'Category') + ' · ' + esc(x.name) + '</span>' + (x.picked ? '<span class="pu-small">Being checked</span>' : '<button type="button" class="pu-btn sm" data-pu-add="' + x.kind + ':' + x.id + '">Add</button>') + '</div>';
      }).join('') : '<div class="pu-muted">Nothing on the shop by that name.</div>') + '</div>';
    }, function (er) { if (box) box.innerHTML = '<div class="pu-msg err">' + esc(why(er, 'Search failed.')) + '</div>'; });
  });

  /* ---------------------------------------------------------------- the Dashboard card */
  function dashCard() {
    var wrap = document.getElementById('kbbDashWrap'), rev = document.getElementById('kbbRevCard');
    if (!wrap || !rev || wrap.querySelector('[data-pu-dashcard]')) return;
    var box = document.createElement('div'); box.className = 'card pad pu-dash'; box.setAttribute('data-pu-dashcard', '');
    box.innerHTML = '<b style="font-size:14px">Prices Updates</b><p style="font-size:12.5px;color:var(--ink-soft)">Loading…</p>';
    rev.parentNode.insertBefore(box, rev.nextSibling);
    api('/summary').then(function (s) {
      if (!document.body.contains(box)) return;
      var c = s.counts, l = s.checks.last, a = s.checks.active;
      box.innerHTML = '<div class="between"><b style="font-size:14px">Prices Updates</b><button type="button" class="btn ghost sm" data-pu-dash="prices-overview">Open →</button></div>'
        + '<p style="font-size:13px;margin:8px 0 4px"><b>' + s.changed + '</b> of ' + s.products + ' products changed since the last report' + (s.changed ? ': ' + c.up + ' price up, ' + c.gone + ' unavailable, ' + c.seller + ' seller changed, ' + c.back + ' available again, ' + c.down + ' price down.' : '.') + '</p>'
        + '<p style="font-size:12px;color:var(--ink-soft);margin:0">' + (a ? esc(a.message) : (l ? 'Last report ' + esc(when(l.finished_at)) : 'No report yet')) + '</p>';
    }, function () { box.remove(); /* no prices.view, or not installed: no card */ });
  }

  var previousGo = window.go;
  window.go = function (id) {
    if (!SCREENS[id]) { var r = previousGo.apply(this, arguments); if (id === 'dash') dashCard(); return r; }
    var changed = screen !== id; screen = id; if (changed) banner = null;
    document.querySelectorAll('.side .nav-item').forEach(function (b) { b.classList.toggle('on', b.dataset.go === id); });
    var group = document.querySelector('#nav .nav-group[data-sec="Prices Updates"]'); if (group) group.classList.add('open');
    var crumb = document.querySelector('#crumb'), title = document.querySelector('#ptitle');
    if (crumb) crumb.textContent = 'Prices Updates'; if (title) title.textContent = SCREENS[id];
    var side = document.querySelector('#side'); if (side) side.classList.remove('open');
    var c = document.querySelector('#content'); if (c) c.innerHTML = '';
    render(); load();
    return undefined;
  };

  function addNav() {
    if (typeof window.kbbAddNavEntry === 'function') {
      // The other three rows register in prices-updates-nav-*.blade.php, one
      // call per file, which is the shape the sidebar guard reads.
      window.kbbAddNavEntry({ screen: 'prices-overview', label: 'Overview', icon: ICON, group: 'Prices Updates', after: [] });
    }
    dashCard();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', addNav); else addNav();
})();
</script>
@endverbatim
