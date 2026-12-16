/* Halo Stack Transport AI assistant widget (landing page + portal). Works with or without an Anthropic key on the server. */
(function(){
 const H=[]; const d=document;
 const fab=d.createElement('button'); fab.id='chatfab'; fab.setAttribute('aria-label','Ask the Halo Stack Transport assistant'); fab.textContent='💬';
 const box=d.createElement('div'); box.id='chatbox'; box.innerHTML='<header><span>✨ Halo Stack Transport assistant</span><button aria-label="Close">✕</button></header><div id="cmsgs"></div><div class="cq"></div><form id="cform"><input id="cin" placeholder="Ask about prices, payments, tracking…" maxlength="500" autocomplete="off"><button class="btn sm">Send</button></form>';
 d.body.append(fab,box); const msgs=box.querySelector('#cmsgs'), q=box.querySelector('.cq');
 const add=(t,c)=>{const m=d.createElement('div'); m.className='cm '+c; m.textContent=t; msgs.append(m); msgs.scrollTop=msgs.scrollHeight; return m};
 add('Hi! I can help with pricing, payments, verification, bidding and live tracking. What would you like to know?','a');
 ['How much does it cost?','How do I get verified?','How does tracking work?','Which payment methods?'].forEach(t=>{const b=d.createElement('button'); b.type='button'; b.textContent=t; b.onclick=()=>send(t); q.append(b)});
 async function send(t){ t=t.trim(); if(!t) return; q.style.display='none'; add(t,'u'); H.push({role:'user',content:t}); const w=add('…','a');
  try{ const r=await fetch('api.php?action=ai_chat',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({messages:H})}); const j=await r.json(); w.textContent=j.reply||j.error||'Sorry, something went wrong.'; if(j.reply) H.push({role:'assistant',content:j.reply}); else H.pop(); }
  catch(e){ w.textContent='I cannot reach the server right now. Please try again.'; H.pop(); } msgs.scrollTop=msgs.scrollHeight }
 box.querySelector('#cform').onsubmit=e=>{e.preventDefault(); const i=box.querySelector('#cin'); const v=i.value; i.value=''; send(v)};
 const tog=()=>{box.classList.toggle('on'); if(box.classList.contains('on')) box.querySelector('#cin').focus()}; fab.onclick=tog; box.querySelector('header button').onclick=tog;
})();
