<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
security_headers();
?><!DOCTYPE html>
<html lang="da">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dåsetap-scanner – MonsterOCR</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Red+Hat+Display:wght@700;800&family=Red+Hat+Mono:wght@500;600&family=Red+Hat+Text:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
<style>
.grid{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:20px}
@media(max-width:820px){.grid{grid-template-columns:minmax(0,1fr)}}
#drop{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;min-height:420px;border:3px dashed var(--line);text-align:center;cursor:pointer;position:relative;overflow:hidden;transition:border-color .15s,background .15s}
#drop.over{border-color:var(--blue);background:var(--soft)}
#drop svg{width:120px;height:auto;color:var(--blue)}
#drop b{font:800 22px "Red Hat Display",sans-serif}
#drop span{color:var(--mut)}
#drop img{max-width:100%;max-height:460px;border-radius:12px;display:none}
#drop .hint{display:flex;flex-direction:column;align-items:center;gap:10px}
#drop.has img{display:block}#drop.has .hint{display:none}
#file{position:absolute;width:1px;height:1px;opacity:0}
#res{display:flex;flex-direction:column;gap:16px}
#status{color:var(--mut);min-height:1.5em}
.code{font:600 clamp(34px,6vw,52px)/1.15 "Red Hat Mono",ui-monospace,monospace;letter-spacing:.08em;background:var(--soft);border:2px solid var(--line);border-radius:16px;padding:18px;text-align:center;white-space:pre}
.code.busy{color:var(--mut);animation:pulse 1.2s infinite}
@keyframes pulse{50%{opacity:.45}}
#saved{font-size:15px;font-weight:600;min-height:1.4em}
</style>
</head>
<body>
<header><div class="wrap">
  <div class="bar"><span class="logo">MonsterOCR</span><nav><a href="./" class="on">Scanner</a><a href="admin.php">Admin</a></nav></div>
  <h1>Dåsetap-scanner</h1>
  <p>Træk et foto af en dåsetap ind, indsæt det med Ctrl+V, eller vælg et billede. Koden bliver aflæst og gemt.</p>
</div></header>

<main class="wrap">
<div class="grid">
  <label id="drop" class="panel" tabindex="0" for="file">
    <img id="prev" alt="Valgt billede">
    <div class="hint">
      <svg viewBox="0 0 120 120" aria-hidden="true"><rect x="22" y="14" width="76" height="92" rx="34" fill="none" stroke="currentColor" stroke-width="8"/><rect x="38" y="30" width="44" height="28" rx="12" fill="currentColor" opacity=".25"/><path d="M40 106V82a20 20 0 0 1 40 0v24" fill="none" stroke="currentColor" stroke-width="8"/></svg>
      <b>Slip billedet her</b>
      <span>eller klik for at vælge – på mobilen kan du tage et foto direkte</span>
      <span class="btn prim">Vælg billede</span>
    </div>
    <input id="file" type="file" accept="image/*" multiple>
  </label>

  <section id="res" class="panel" aria-live="polite">
    <h2>Aflæst kode</h2>
    <div id="code" class="code" contenteditable="true" spellcheck="false" aria-label="Aflæst kode, kan rettes">––––––
––––––</div>
    <div id="status">Venter på et billede.</div>
    <div id="saved"></div>
    <div class="row">
      <button id="copy" class="yel" type="button">Kopiér kode</button>
      <button id="fix" class="ghost" type="button" hidden>Gem rettelse</button>
      <button id="again" class="ghost" type="button" disabled>Scan igen</button>
    </div>
    <p class="note">Ret et forkert tegn direkte i feltet og tryk “Gem rettelse”. Når du indsender en kode, gemmes den sammen med din IP-adresse og tidspunktet.</p>
  </section>
</div>
</main>

<script>
{
const $=id=>document.getElementById(id);
const drop=$('drop'),file=$('file'),prev=$('prev'),code=$('code'),status=$('status'),again=$('again'),savedEl=$('saved'),fixBtn=$('fix');
let cur=null,queue=[],busy=false,last=null;
const norm=s=>String(s||'').toUpperCase().replace(/[^A-Z0-9]/g,'');
const split=c=>c.length===12?c.slice(0,6)+'\n'+c.slice(6):c;

function setStatus(t,err){status.textContent=t;status.className=err?'err':''}
function badge(el,cls,txt,rest){el.textContent='';el.className='';const b=document.createElement('span');b.className='badge '+cls;b.textContent=txt;el.append(b);if(rest)el.append(' '+rest)}

function prep(f){return new Promise(ok=>{const u=URL.createObjectURL(f);const im=new Image();
  im.onload=()=>{const k=Math.min(1,1600/Math.max(im.width,im.height));const c=document.createElement('canvas');c.width=Math.round(im.width*k);c.height=Math.round(im.height*k);c.getContext('2d').drawImage(im,0,0,c.width,c.height);URL.revokeObjectURL(u);c.toBlob(b=>ok({blob:b||f,url:c.toDataURL('image/jpeg',.8)}),'image/jpeg',.9)};
  im.onerror=()=>ok({blob:f,url:u}); // fx HEIC i browsere, der ikke kan vise det – send originalen
  im.src=u})}

async function read(item){
  busy=true;again.disabled=true;fixBtn.hidden=true;savedEl.textContent='';code.classList.add('busy');code.textContent='······\n······';setStatus('Læser koden …');
  try{
    const fd=new FormData();fd.append('image',item.blob,'tap.jpg');
    const r=await fetch('api.php?a=scan',{method:'POST',body:fd});
    const j=await r.json().catch(()=>({error:'Serveren svarede ikke korrekt.'}));
    code.classList.remove('busy');
    if(!r.ok||j.error){code.textContent='––––––\n––––––';setStatus(j.error||'Fejl',true);return}
    if(!j.found){code.textContent='––––––\n––––––';setStatus('Kunne ikke finde en kode. '+(j.unsure||'Prøv et skarpere foto tæt på tappen.'),true);return}
    code.textContent=j.line2?j.line1+'\n'+j.line2:j.line1;
    const odd=(j.line1&&j.line1.length!==6)||(j.line2&&j.line2.length!==6);
    const conf=j.confidence==='high'&&!odd?'Sikker':j.confidence==='low'?'Usikker':'Nogenlunde sikker';
    badge(status,conf==='Sikker'?'':'warn',conf,[j.unsure,odd?'Usædvanlig længde – tjek koden.':''].filter(Boolean).join(' '));
    showSaved(j);last=j.code;
  }catch(e){code.classList.remove('busy');code.textContent='––––––\n––––––';setStatus('Kunne ikke kontakte serveren.',true)}
  finally{busy=false;again.disabled=!cur;next()}
}
function showSaved(j){
  if(j.status==='new')badge(savedEl,'','Gemt',j.code+' er gemt.');
  else if(j.status==='dup')badge(savedEl,'warn','Allerede scannet',j.used?'Koden er markeret som brugt.':'Koden er gemt i forvejen og ikke brugt.');
}
code.addEventListener('input',()=>{fixBtn.hidden=!last||norm(code.textContent)===last});
fixBtn.onclick=async()=>{
  const to=norm(code.textContent);if(!to)return;fixBtn.disabled=true;
  try{const fd=new FormData();fd.append('from',last);fd.append('to',to);
    const r=await fetch('api.php?a=fix',{method:'POST',body:fd});const j=await r.json();
    if(j.error){badge(savedEl,'bad','Fejl',j.error)}else{showSaved(Object.assign({code:to},j));last=to;code.textContent=split(to);fixBtn.hidden=true}}
  catch(e){badge(savedEl,'bad','Fejl','Kunne ikke gemme rettelsen.')}
  fixBtn.disabled=false};

async function take(files){
  const imgs=[...files].filter(f=>f.type.startsWith('image/')||/\.(heic|heif)$/i.test(f.name));
  if(!imgs.length){setStatus('Det var ikke et billede.',true);return}
  for(const f of imgs)queue.push(await prep(f));
  next();
}
function next(){if(busy||!queue.length)return;cur=queue.shift();prev.src=cur.url;drop.classList.add('has');read(cur)}

$('copy').onclick=async e=>{const b=e.currentTarget;try{await navigator.clipboard.writeText(norm(code.textContent));b.textContent='Kopieret ✓';setTimeout(()=>b.textContent='Kopiér kode',1400)}catch(_){setStatus('Kunne ikke kopiere – markér koden og kopiér manuelt.',true)}};
again.onclick=()=>{if(cur&&!busy)read(cur)};
file.onchange=()=>{take(file.files);file.value=''};
drop.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();file.click()}});
['dragenter','dragover'].forEach(n=>drop.addEventListener(n,e=>{e.preventDefault();drop.classList.add('over')}));
['dragleave','drop'].forEach(n=>drop.addEventListener(n,e=>{e.preventDefault();drop.classList.remove('over')}));
drop.addEventListener('drop',e=>take(e.dataTransfer.files));
window.addEventListener('dragover',e=>e.preventDefault());
window.addEventListener('drop',e=>{if(!drop.contains(e.target)){e.preventDefault();take(e.dataTransfer.files)}});
window.addEventListener('paste',e=>{const f=[...(e.clipboardData?.files||[])];if(f.length)take(f)});
}
</script>
</body>
</html>
