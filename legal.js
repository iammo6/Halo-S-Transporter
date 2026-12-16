/* Fills company details (from config.php) into legal pages and footers */
fetch('api.php?action=legal',{method:'POST',headers:{'Content-Type':'application/json'},body:'{}'}).then(r=>r.json()).then(c=>{ document.querySelectorAll('[data-co]').forEach(e=>{ e.textContent=c[e.dataset.co]||'(not set yet)' }); }).catch(()=>{});
document.querySelectorAll('[data-year]').forEach(e=>e.textContent=new Date().getFullYear());
