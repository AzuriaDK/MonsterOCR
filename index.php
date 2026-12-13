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
#boxes{display:flex;flex-direction:column;gap:10px;align-items:center;padding:16px 8px;background:var(--soft);border:2px solid var(--line);border-radius:16px}
#boxes .ln{display:flex;gap:clamp(4px,1.2vw,8px)}
#boxes input{width:clamp(38px,7vw,54px);height:clamp(50px,9vw,66px);padding:0;text-align:center;font:600 clamp(24px,4.5vw,34px) "Red Hat Mono",ui-monospace,monospace;text-transform:uppercase;border-radius:10px;caret-color:var(--blue)}
#boxes input.chg{border-color:var(--hot);background:#fff8dc;color:#1b1400}
#boxes input:focus{outline:3px solid var(--blue);outline-offset:1px}
#boxes.busy input{color:transparent;animation:pulse 1.2s infinite}
#boxes.saved input{border-color:#7fc99a}
@keyframes pulse{50%{opacity:.45}}
.timer{display:flex;flex-direction:column;gap:6px}
.track{height:8px;border-radius:99px;background:var(--line);overflow:hidden}
.track i{display:block;height:100%;width:0;background:var(--blue)}
#tmsg{font-size:15px;font-weight:600;min-height:1.4em}
#status{color:var(--mut);min-height:1.5em}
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
    <div id="boxes" aria-label="Aflæst kode – ét felt pr. tegn"></div>
    <div id="status">Venter på et billede.</div>
    <div class="timer" id="timer" hidden>
      <div class="track"><i id="bar"></i></div>
      <div id="tmsg"></div>
    </div>
    <div id="saved" aria-live="polite"></div>
    <div class="row">
      <button id="savenow" class="prim" type="button" hidden>Gem nu</button>
      <button id="copy" class="yel" type="button">Kopiér kode</button>
      <button id="again" class="ghost" type="button" disabled>Scan igen</button>
    </div>
    <p class="note">Ret et forkert tegn ved at klikke i feltet og skrive det rigtige. Koden gemmes automatisk, når du ikke har rettet i 5 sekunder. Når du indsender en kode, gemmes den sammen med din IP-adresse og tidspunktet.</p>
  </section>
</div>
</main>

<script src="assets/scan.js"></script>
</body>
</html>
