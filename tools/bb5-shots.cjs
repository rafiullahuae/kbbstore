// Brand banners, five more: each new banner at 1280 and 390 on the preview homepage.
const {chromium}=require('playwright');const U=process.argv[2]||'http://127.0.0.1:8960/';
(async()=>{const b=await chromium.launch();
for(const w of [1280,390]){const p=await b.newPage({viewport:{width:w,height:w>500?800:844},deviceScaleFactor:1});const errs=[];p.on('pageerror',e=>errs.push(e.message));p.on('console',m=>m.type()==='error'&&errs.push(m.text()));
await p.goto(U,{waitUntil:'networkidle'});
const n=await p.evaluate(()=>{const s=document.querySelector('.kbbb');s.classList.add('bb-hold');s.querySelectorAll('img[data-src]').forEach(x=>{if(x.dataset.srcset){x.srcset=x.dataset.srcset};x.src=x.dataset.src});return s.querySelectorAll('.bb-sl').length});
for(let k=0;k<n;k++){await p.evaluate(k=>{const s=document.querySelectorAll('.kbbb .bb-sl');s.forEach((x,i)=>x.classList.toggle('bb-on',i===k));const sec=document.querySelector('.kbbb');const N=['bg','wd','ink','ac','b1','b2','sh1','sh2','ln','ln2'];let c=[];try{c=JSON.parse(s[k].getAttribute('data-c'))}catch(e){};for(let j=0;j<N.length&&j<c.length;j++)sec.style.setProperty('--'+N[j],c[j])},k);
 await p.waitForTimeout(1500);const el=p.locator('.kbbb');await el.screenshot({path:`docs/lane-bb5/bb5-${w}-${k+1}.png`});}
console.log(w,n,'slides; scrollWidth',await p.evaluate(()=>document.documentElement.scrollWidth),'errors',errs.length,errs.slice(0,3));await p.close()}
await b.close()})();
