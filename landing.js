/* Landing page: earnings calculator + trucker interest form (no inline scripts allowed by our security policy) */
(function(){ const d=document, $=s=>d.querySelector(s); let rate=1.2;
 const money=n=>'$'+Number(n||0).toLocaleString(undefined,{maximumFractionDigits:0});
 const calc=()=>{ const km=Math.max(0,+$('#cakm').value||0), n=Math.max(0,+$('#cald').value||0); $('#caout').textContent=money(km*rate*n); $('#carate').textContent='$'+rate.toFixed(2); };
 ['#cakm','#cald'].forEach(s=>$(s)&&$(s).addEventListener('input',calc));
 fetch('api.php?action=legal',{method:'POST',headers:{'Content-Type':'application/json'},body:'{}'}).then(r=>r.json()).then(c=>{ if(c.rate) rate=+c.rate; calc(); d.querySelectorAll('[data-co]').forEach(e=>{ if(c[e.dataset.co]!=null&&c[e.dataset.co]!=='') e.textContent=c[e.dataset.co]; }); if(c.group&&$('#in_g')){ $('#in_g').href=c.group; window.__grp=c.group; } }).catch(calc); calc();
 const b=$('#in_b'); if(!b) return; b.addEventListener('click',async()=>{ const E=$('#in_e'); E.textContent=''; b.disabled=true;
  try{ const r=await fetch('api.php?action=trucker_interest',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({name:$('#in_n').value,phone:$('#in_p').value,vehicle:$('#in_v').value,town:$('#in_t').value,route:$('#in_r').value,consent:$('#in_c').checked})}); const j=await r.json();
   if(j.error) E.textContent=j.error; else { $('#in_ok').textContent='Thank you! We will call you soon. You can already create your account below.'; if(window.__grp) $('#in_g').style.display='inline-block'; b.style.display='none'; } }
  catch(e){ E.textContent='Could not send. Check your connection and try again.'; } b.disabled=false; });
})();
