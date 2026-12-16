/* Runs first. If the portal script fails to load or crashes, show the reason instead of a blank page. */
window.__ready=false;
function __fail(m){ if(window.__ready) return; var e=document.getElementById('main'); if(e) e.innerHTML='<div class="card"><h3>The portal could not start</h3><p class="err">'+String(m).replace(/</g,'&lt;')+'</p><p>Try a hard refresh (Ctrl+F5). If it persists, contact support.</p></div>'; }
window.addEventListener('error',function(ev){ if(ev.target&&ev.target!==window){ if(/app\.js/.test(ev.target.src||'')) __fail('app.js could not be loaded (file missing or blocked). Re-upload app.js next to app.html.'); return; } __fail(ev.message||'Script error'); },true);
setTimeout(function(){ if(!window.__ready) __fail('The portal is taking too long to start. Check your connection, then refresh.'); },12000);
