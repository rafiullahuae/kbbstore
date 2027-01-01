
(function(){
  let CS=null, CSED=null, CSQ=null, CSTRY=null;
  const base=()=>ssBase().replace(/site-search$/,'search-boosts');
  /* Its own escaper: the console's escHtml() leaves quotes alone, and this
     screen prints shopper-typed searches inside attributes. */
  const H=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const PL={mixed:['Mixed in','Your products alternate with the ones the search finds. The best match stays first.'],
            first:['Added first','Your products come first, in your order, then the rest.'],
            after:['Added after','The found products come first, then yours.']};
  function csOurs(){ return typeof SSTAB!=='undefined' && SSTAB==='custom' && !!document.querySelector('#content [data-cs]'); }
  async function api(path,opt){
    opt=opt||{}; const h={Accept:'application/json'};
    if(opt.body){ h['Content-Type']='application/json'; h['X-XSRF-TOKEN']=uToken(); }
    const r=await fetch(base()+path,{credentials:'same-origin',method:opt.method||'GET',headers:h,body:opt.body?JSON.stringify(opt.body):undefined,signal:opt.signal});
    let j={}; try{ j=await r.json(); }catch(e){}
    if(r.status===404 && !j.error) j.error='Custom Search is not reachable yet (404). Clear the route cache: Platform → Cache → Clear all caches.';
    else if(r.status===403 && !j.error) j.error='Your role cannot change Custom Search.';
    else if(!r.ok && !j.error) j.error='The server answered '+r.status+'.';
    return j;
  }
  function thumb(p){ return p&&p.image?`<img src="${H(p.image)}" alt="" loading="lazy" width="38" height="38">`:`<span class="cs-ph"></span>`; }
  function badges(p){ return (p.missing?'<span class="cs-badge off">Deleted</span>':'')+(p.live===false?'<span class="cs-badge off">Hidden</span>':'')+(p.in_stock===false?'<span class="cs-badge oos">Sold out</span>':''); }

  window.kbbCustomSearch={ paint: async function(tabs){
    $('#content').innerHTML=`<div class="wrap ecwrap mmwrap" data-cs>
      <div class="echd"><h2 style="margin:0 0 3px;font-size:20px;letter-spacing:-.015em">Site Search</h2>
        <p class="mdesc" style="margin:0">The header search box, its suggestion panel, and how it matches a query.</p></div>
      ${tabs}<div id="csBody"><div class="cs-card">Loading…</div></div></div>`;
    await load();
  }};

  async function load(){
    const j=await api('');
    if(!csOurs()) return;
    if(!Array.isArray(j.rules)){ $('#csBody').innerHTML=`<div class="cs-card">${H(j.error||'Could not load Custom Search.')} <button class="btn small" id="csRetry">Retry</button></div>`; return; }
    CS=j; CSED=null; paint();
  }

  function paint(){
    if(!csOurs()) return;
    if(CSED){ paintEditor(); return; }
    const on=CS.rules.filter(r=>r.enabled).length;
    $('#csBody').innerHTML=`<div class="cs-wrap">
      <div class="cs-top">
        <div class="cs-card">
          <div class="cs-hd"><div><h3>Custom Search</h3>
            <p>Choose a search phrase and the products it should also show. When a shopper's search contains the phrase, your products are added to the results and mixed in: in the suggestion panel and on the results page.</p></div>
            <button class="btn primary" id="csNew">+ New rule</button></div>
          <div class="cs-how">
            <div><b>Long searches count</b>"hair serum" also fires on "best hair serum" and "hair serums for dry hair".</div>
            <div><b>Your products, mixed in</b>The search's own best match stays on top; yours join it.</div>
            <div><b>Always safe</b>Hidden, deleted or drafted products never show, even if a rule names them.</div>
          </div>
          ${CS.suggestions.length?`<div style="margin-top:16px"><b style="font-size:13px">Searched often, few results</b>
            <span class="cs-muted"> · last 30 days. Click one to start a rule.</span>
            <div class="cs-sugg">${CS.suggestions.map(s=>`<button class="cs-chip" data-cssugg="${H(s.term)}">${H(s.term)} <i>${s.searches}× · ${s.results} found</i></button>`).join('')}</div></div>`:''}
        </div>
        <div class="cs-card cs-try"><div class="cs-hd"><div><h3>Try a search</h3><p>Exactly what the search panel shows a shopper, live.</p></div></div>
          <input type="text" id="csTry" placeholder="e.g. best hair serum" maxlength="60" autocomplete="off" value="${H(CSQ||'')}">
          <div class="cs-res" id="csTryRes"><span class="cs-muted">Type a search to see the results.</span></div></div>
      </div>
      <div class="cs-hd" style="margin:4px 2px 0"><div><h3>Rules <span class="cs-muted">· ${on} on, ${CS.rules.length-on} off</span></h3></div></div>
      <div class="cs-list">${CS.rules.length?CS.rules.map(ruleCard).join(''):`<div class="cs-card cs-empty"><b>No rules yet</b>Start with a search shoppers make, like "hair serum", and pick the products it should show.<div style="margin-top:12px"><button class="btn primary" id="csNew2">+ New rule</button></div></div>`}</div>
    </div>`;
    if(CSQ) tryNow();
  }

  function ruleCard(r){
    const ps=r.products.slice(0,10);
    return `<div class="cs-rule${r.enabled?'':' off'}">
      <span class="ectog${r.enabled?' on':''}" data-cstog="${+r.id}" role="switch" aria-checked="${r.enabled}" tabindex="0" title="${r.enabled?'On':'Off'}"></span>
      <div style="min-width:0">
        ${r.name?`<div style="font-weight:700;font-size:14px;margin-bottom:6px">${H(r.name)}</div>`:''}
        <div class="cs-terms">${r.terms.map(t=>`<span class="cs-term">${H(t)}</span>`).join('')}</div>
        <div class="cs-thumbs">${ps.map(p=>p.missing?'<span class="cs-ph" title="Deleted product"></span>':`<span title="${H(p.brand+' '+p.name)}">${p.image?`<img src="${H(p.image)}" alt="" loading="lazy" width="34" height="34">`:'<span class="cs-ph"></span>'}</span>`).join('')}${r.products.length>10?`<span class="cs-muted">+${r.products.length-10}</span>`:''}</div>
        <div class="cs-meta"><span><b>${r.products.length}</b> product${r.products.length===1?'':'s'}</span><span><b>${H(PL[r.placement]?PL[r.placement][0]:r.placement)}</b></span>
          <span>${r.match==='exact'?'<b>Exact search only</b>':'Fires when the search <b>contains</b> a phrase'}</span>
          <span><b>${r.searches_30d}</b> matching searches in 30 days</span></div>
      </div>
      <div class="cs-acts"><button class="btn small" data-csedit="${+r.id}">Edit</button><button class="btn small" data-csdel="${+r.id}">Delete</button></div>
    </div>`;
  }

  /* ---------- editor ---------- */
  function openEditor(r,term){
    CSED=r?{id:r.id,name:r.name,terms:r.terms.slice(),products:r.products.filter(p=>!p.missing).map(p=>Object.assign({},p)),placement:r.placement,match:r.match,enabled:r.enabled}
           :{id:null,name:'',terms:term?[term]:[],products:[],placement:'mixed',match:'contains',enabled:true};
    CSED.found=[]; CSED.err='';
    paintEditor();
  }
  function examples(){
    const t=CSED.terms[0]; if(!t) return '';
    const ex=CSED.match==='exact'?[[t,1],['best '+t,0],[t+' for dry skin',0]]:[[t,1],['best '+t,1],[t+'s',1],[t.replace(/\s+/g,''),t.indexOf(' ')>0?0:1]];
    const seen={}; return `<div class="cs-ex">${ex.filter(([s])=>!seen[s]&&(seen[s]=1)).map(([s,y])=>`<span class="${y?'y':'n'}">${H(s)}</span>`).join('')}</div>`;
  }
  function paintEditor(){
    if(!csOurs()) return;
    const e=CSED;
    $('#csBody').innerHTML=`<div class="cs-card cs-ed">
      <div class="cs-hd"><div><h3>${e.id?'Edit rule':'New rule'}</h3><p>Shoppers who search one of these phrases will also see the products you pick.</p></div></div>
      <div class="cs-f"><label class="cs-l" for="csTagIn">Search phrases</label>
        <div class="cs-tagbox" id="csTagBox">${e.terms.map((t,i)=>`<span class="cs-term">${H(t)}<button type="button" data-csrmterm="${i}" aria-label="Remove">&times;</button></span>`).join('')}
          <input type="text" id="csTagIn" placeholder="${e.terms.length?'Add another…':'e.g. hair serum — press Enter'}" maxlength="60"></div>
        <div class="cs-help">Press Enter or comma after each phrase. Add other ways people write it too, e.g. "hair oil", "serum for hair", "سيروم الشعر".</div>${examples()}</div>
      <div class="cs-f"><label class="cs-l">When does it fire?</label><div class="cs-seg two">
        ${[['contains','When the search contains the phrase','Recommended. "hair serum" fires on "best hair serum" too.'],['exact','Only on the exact search','Fires only when the whole search is the phrase.']].map(([k,b,s])=>`<button type="button" class="cs-opt${e.match===k?' on':''}" data-csmatch="${k}"><b>${b}</b><span>${s}</span></button>`).join('')}</div></div>
      <div class="cs-f"><label class="cs-l">Where do your products go?</label><div class="cs-seg">
        ${Object.entries(PL).map(([k,[b,s]])=>`<button type="button" class="cs-opt${e.placement===k?' on':''}" data-csplace="${k}"><b>${b}</b><span>${s}</span>
          <div class="cs-dots">${(k==='mixed'?'0101010':k==='first'?'1110000':'0000111').split('').map(c=>`<i class="${c==='1'?'p':''}"></i>`).join('')}</div></button>`).join('')}</div>
        <div class="cs-help">Pink is your products. On the results page, placement applies while the shopper keeps the default sort.</div></div>
      <div class="cs-f"><label class="cs-l" for="csFind">Products to add <span class="cs-muted">· ${e.products.length} of ${CS.limits.products}</span></label>
        <div class="cs-pick">
          <div><input type="text" id="csFind" placeholder="Search products by name, brand or SKU" maxlength="60" autocomplete="off">
            <div class="cs-box" id="csFound" style="margin-top:8px">${foundRows()}</div></div>
          <div><div class="cs-muted" style="margin:10px 0 8px">Selected · drag to reorder</div>
            <div class="cs-box cs-sel" id="csSel">${selRows()}</div></div>
        </div></div>
      <div class="cs-f"><label class="cs-l" for="csName">Name <span class="cs-muted">· optional, only you see it</span></label>
        <input type="text" id="csName" maxlength="80" value="${H(e.name)}" placeholder="e.g. Hair serums"></div>
      <div class="cs-foot"><span class="cs-err" id="csErr">${H(e.err)}</span>
        <button class="btn" id="csCancel">Cancel</button><button class="btn primary" id="csSave">${e.id?'Save changes':'Create rule'}</button></div>
    </div>`;
  }
  function foundRows(){
    const e=CSED; if(!e.found.length) return `<span class="cs-muted">${e.q&&e.q.length>=2?'No products found.':'Type at least 2 letters.'}</span>`;
    const have={}; e.products.forEach(p=>have[p.id]=1);
    return e.found.map(p=>`<div class="cs-row">${thumb(p)}<div class="cs-nm"><b>${H(p.name)}</b><span>${H(p.brand)} · ${H(p.price)}</span></div>${badges(p)}
      ${have[p.id]?'<span class="cs-badge add">Added</span>':`<button class="cs-ib" data-csadd="${+p.id}" title="Add" aria-label="Add">+</button>`}</div>`).join('');
  }
  function selRows(){
    const e=CSED; if(!e.products.length) return `<span class="cs-muted">No products yet. Find them on the left.</span>`;
    return e.products.map((p,i)=>`<div class="cs-row" draggable="true" data-csi="${i}"><span class="cs-n">${i+1}</span>${thumb(p)}
      <div class="cs-nm"><b>${H(p.name)}</b><span>${H(p.brand)}</span></div>${badges(p)}
      <button class="cs-ib" data-csup="${i}" title="Move up" aria-label="Move up">↑</button><button class="cs-ib" data-csdown="${i}" title="Move down" aria-label="Move down">↓</button>
      <button class="cs-ib" data-csrm="${i}" title="Remove" aria-label="Remove">×</button></div>`).join('');
  }
  function refreshPick(){ const f=$('#csFound'), s=$('#csSel'); if(f) f.innerHTML=foundRows(); if(s) s.innerHTML=selRows();
    const l=document.querySelector('label[for=csFind] .cs-muted'); if(l) l.textContent=`· ${CSED.products.length} of ${CS.limits.products}`; }
  function addTerm(v){
    v=String(v||'').replace(/\s+/g,' ').trim().slice(0,60); if(!v) return false;
    if(CSED.terms.some(t=>t.toLowerCase()===v.toLowerCase())) return false;
    if(CSED.terms.length>=CS.limits.terms){ CSED.err=`At most ${CS.limits.terms} phrases.`; return true; }
    CSED.terms.push(v); return true;
  }
  function keepName(){ const n=$('#csName'); if(n&&CSED) CSED.name=n.value; }

  let findT=null, findAbort=null, tryT=null, tryAbort=null;
  async function find(q){
    CSED.q=q; if(findAbort) findAbort.abort();
    if(q.length<2){ CSED.found=[]; refreshPick(); return; }
    findAbort=new AbortController();
    try{ const j=await api('/products?q='+encodeURIComponent(q),{signal:findAbort.signal});
      if(!csOurs()||!CSED||CSED.q!==q) return; CSED.found=j.products||[]; refreshPick(); }catch(e){}
  }
  async function tryNow(){
    const q=CSQ||''; const box=$('#csTryRes'); if(!box) return;
    if(tryAbort) tryAbort.abort();
    if(!q.trim()){ box.innerHTML='<span class="cs-muted">Type a search to see the results.</span>'; return; }
    tryAbort=new AbortController();
    try{ const j=await api('/preview?q='+encodeURIComponent(q),{signal:tryAbort.signal});
      if(!csOurs()||CSED||CSQ!==q) return; const b=$('#csTryRes'); if(!b) return;
      const fired=(j.rules||[]).map(id=>{const r=CS.rules.find(x=>x.id===id);return r?(r.name||r.terms[0]):'';}).filter(Boolean);
      b.innerHTML=(fired.length?`<div class="cs-muted" style="margin-bottom:4px">Rule fired: <b style="color:#2a2228">${fired.map(H).join(', ')}</b> · ${H(PL[j.placement]?PL[j.placement][0]:'')}</div>`:`<div class="cs-muted" style="margin-bottom:4px">No rule fires on this search.</div>`)
        +((j.products||[]).length?j.products.map(p=>`<div class="cs-row">${thumb(p)}<div class="cs-nm"><b>${H(p.label)}</b><span>${H(p.meta)} · ${H(p.price)}</span></div>${p.added?'<span class="cs-badge add">Added</span>':''}</div>`).join(''):'<span class="cs-muted">No products in the panel.</span>');
    }catch(e){}
  }

  document.addEventListener('input', e=>{
    if(!csOurs()) return;
    if(e.target.id==='csFind'){ clearTimeout(findT); const q=e.target.value.trim(); findT=setTimeout(()=>find(q),250); }
    else if(e.target.id==='csTry'){ clearTimeout(tryT); CSQ=e.target.value; tryT=setTimeout(tryNow,300); }
    else if(e.target.id==='csTagIn' && e.target.value.indexOf(',')>=0){ keepName(); const parts=e.target.value.split(','); parts.slice(0,-1).forEach(addTerm); paintEditor(); const i=$('#csTagIn'); if(i){ i.value=parts[parts.length-1]; i.focus(); } }
  });
  document.addEventListener('keydown', e=>{
    if(!csOurs()) return;
    if(e.target.id==='csTagIn'){
      if(e.key==='Enter'){ e.preventDefault(); keepName(); if(addTerm(e.target.value)){ paintEditor(); $('#csTagIn')?.focus(); } }
      else if(e.key==='Backspace' && !e.target.value && CSED.terms.length){ keepName(); CSED.terms.pop(); paintEditor(); $('#csTagIn')?.focus(); }
    } else if(e.target.id==='csFind' && e.key==='Enter'){ e.preventDefault(); }
    else if(e.target.matches && e.target.matches('.ectog[data-cstog]') && (e.key===' '||e.key==='Enter')){ e.preventDefault(); e.target.click(); }
  });
  document.addEventListener('click', async e=>{
    if(!csOurs()) return;
    const t=e.target;
    if(t.id==='csRetry'){ load(); return; }
    if(t.id==='csNew'||t.id==='csNew2'){ openEditor(null); return; }
    const sg=t.closest('[data-cssugg]'); if(sg){ openEditor(null, sg.dataset.cssugg); return; }
    const ed=t.closest('[data-csedit]'); if(ed){ const r=CS.rules.find(x=>x.id===+ed.dataset.csedit); if(r) openEditor(r); return; }
    const dl=t.closest('[data-csdel]'); if(dl){ const r=CS.rules.find(x=>x.id===+dl.dataset.csdel); if(!r) return;
      if(!confirm(`Delete the rule for "${r.terms.join(', ')}"? Searches go back to their own results.`)) return;
      const j=await api('/'+r.id,{method:'DELETE',body:{}}); if(j.ok){ await load(); } else alert(j.error||'Could not delete.'); return; }
    const tg=t.closest('[data-cstog]'); if(tg){ const r=CS.rules.find(x=>x.id===+tg.dataset.cstog); if(!r) return;
      const to=!r.enabled; const j=await api('/'+r.id+'/toggle',{method:'POST',body:{enabled:to}});
      if(j.ok){ r.enabled=to; paint(); } else alert(j.error||'Could not change it.'); return; }
    if(!CSED) return;
    if(t.id==='csTagBox'){ $('#csTagIn')?.focus(); return; }
    const rt=t.closest('[data-csrmterm]'); if(rt){ keepName(); CSED.terms.splice(+rt.dataset.csrmterm,1); paintEditor(); return; }
    const mt=t.closest('[data-csmatch]'); if(mt){ keepName(); CSED.match=mt.dataset.csmatch; paintEditor(); return; }
    const pl=t.closest('[data-csplace]'); if(pl){ keepName(); CSED.placement=pl.dataset.csplace; paintEditor(); return; }
    const ad=t.closest('[data-csadd]'); if(ad){ const p=CSED.found.find(x=>x.id===+ad.dataset.csadd);
      if(p && !CSED.products.some(x=>x.id===p.id)){ if(CSED.products.length>=CS.limits.products){ CSED.err=`At most ${CS.limits.products} products.`; $('#csErr').textContent=CSED.err; return; } CSED.products.push(Object.assign({},p)); refreshPick(); } return; }
    const rm=t.closest('[data-csrm]'); if(rm){ CSED.products.splice(+rm.dataset.csrm,1); refreshPick(); return; }
    const up=t.closest('[data-csup]'); if(up){ const i=+up.dataset.csup; if(i>0){ const a=CSED.products; [a[i-1],a[i]]=[a[i],a[i-1]]; refreshPick(); } return; }
    const dn=t.closest('[data-csdown]'); if(dn){ const i=+dn.dataset.csdown, a=CSED.products; if(i<a.length-1){ [a[i+1],a[i]]=[a[i],a[i+1]]; refreshPick(); } return; }
    if(t.id==='csCancel'){ CSED=null; paint(); return; }
    if(t.id==='csSave'){
      keepName(); const pend=$('#csTagIn'); if(pend&&pend.value.trim()) addTerm(pend.value);
      const e2=CSED; t.disabled=true;
      const body={name:e2.name,terms:e2.terms,product_ids:e2.products.map(p=>p.id),placement:e2.placement,match:e2.match,enabled:e2.enabled};
      const j=await api(e2.id?'/'+e2.id:'',{method:e2.id?'PUT':'POST',body});
      if(!csOurs()) return;
      if(j.ok){ if(!CSQ && e2.terms[0]) CSQ='best '+e2.terms[0]; await load(); }
      else { e2.err=j.error||'Could not save.'; t.disabled=false; $('#csErr').textContent=e2.err; }
    }
  });
  /* Drag to reorder the selected products: native drag events, no library. */
  let dragI=null;
  document.addEventListener('dragstart', e=>{ const r=e.target.closest && e.target.closest('#csSel .cs-row'); if(!r||!csOurs()) return; dragI=+r.dataset.csi; r.classList.add('drag'); e.dataTransfer.effectAllowed='move'; });
  document.addEventListener('dragover', e=>{ if(dragI===null) return; if(e.target.closest && e.target.closest('#csSel')) e.preventDefault(); });
  document.addEventListener('drop', e=>{ if(dragI===null||!CSED) return; const r=e.target.closest && e.target.closest('#csSel .cs-row'); e.preventDefault();
    const to=r?+r.dataset.csi:CSED.products.length-1; const a=CSED.products; const [m]=a.splice(dragI,1); a.splice(to,0,m); dragI=null; refreshPick(); });
  document.addEventListener('dragend', ()=>{ dragI=null; document.querySelectorAll('#csSel .cs-row.drag').forEach(x=>x.classList.remove('drag')); });
})();
