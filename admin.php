<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
security_headers();
start_session();

$loginError = '';
if (isset($_GET['logout']) && hash_equals(csrf(), (string)($_GET['t'] ?? ''))) {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: admin.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    $s = db()->prepare("SELECT COUNT(*) FROM log WHERE ip = ? AND kind = 'login_fail' AND t > ?");
    $s->execute([client_ip(), time() - 900]);
    if ((int)$s->fetchColumn() >= 10) {
        $loginError = 'For mange forkerte forsøg. Vent 15 minutter.';
    } elseif (password_verify((string)$_POST['password'], (string)setting('password_hash'))) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        log_event('login', null, 'Admin logget ind');
        header('Location: admin.php');
        exit;
    } else {
        log_event('login_fail', null, 'Forkert admin-adgangskode');
        $loginError = 'Forkert adgangskode.';
    }
}
$admin = is_admin();
?><!DOCTYPE html>
<html lang="da">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Admin – MonsterOCR</title>
<meta name="csrf" content="<?= h(csrf()) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Red+Hat+Display:wght@700;800&family=Red+Hat+Mono:wght@500;600&family=Red+Hat+Text:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
<style>
#login{max-width:440px;display:flex;flex-direction:column;gap:14px}
.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:18px}
.tabs button{background:transparent;border:2px solid var(--line)}
.tabs button.on{background:var(--deep);color:#fff;border-color:var(--deep)}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:18px}
.stat{border-radius:16px;padding:14px 16px;background:var(--soft)}
.stat b{display:block;font:800 clamp(28px,5vw,40px)/1 "Red Hat Display",sans-serif}
.stat span{font-size:14px;color:var(--mut)}
.stat.u b{color:var(--blue)}
.tools{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.tools input[type=search]{flex:1 1 200px}
.seg{display:flex;border:2px solid var(--line);border-radius:12px;overflow:hidden}
.seg button{border-radius:0;min-height:40px;background:transparent}
.seg button.on{background:var(--deep);color:#fff}
#tbl{list-style:none;margin:0;padding:0;display:grid;gap:6px}
#tbl li{display:grid;grid-template-columns:44px minmax(0,1fr) auto;gap:10px;align-items:center;padding:6px 8px;border-radius:12px;border:1px solid var(--line)}
#tbl li.used{background:var(--soft)}
#tbl li.used .c{text-decoration:line-through;color:var(--mut)}
#tbl input[type=checkbox]{width:26px;height:26px;min-height:0;accent-color:var(--blue);margin:9px;cursor:pointer}
#tbl .c{font:600 19px "Red Hat Mono",monospace;letter-spacing:.05em;overflow-wrap:anywhere}
#tbl .t{font-size:13px;color:var(--mut)}
#tbl .a{display:flex;gap:6px}
#tbl .a button{min-height:40px;padding:0 12px;font-size:14px}
.msg{min-height:1.4em;font-size:15px;margin:10px 0}
.form{display:flex;flex-direction:column;gap:10px;max-width:520px}
.form h3{font-size:20px;margin-top:10px}
#ipt td,#logt td{white-space:nowrap}
#logt td.d{white-space:normal;min-width:200px;color:var(--mut);font-size:14px}
#tdrop{border:3px dashed var(--line);border-radius:16px;padding:28px;text-align:center;cursor:pointer;display:block}
#tdrop.over{border-color:var(--blue)}
#tres td.k{font:600 17px "Red Hat Mono",monospace;letter-spacing:.04em}
#tres img{width:64px;height:64px;object-fit:cover;border-radius:8px}
#tres input{width:17ch;font-family:"Red Hat Mono",monospace}
.hit{color:var(--ok);font-weight:700}.miss{color:var(--bad);font-weight:700}
@media(max-width:600px){#logt td.d{min-width:160px}}
</style>
</head>
<body>
<header><div class="wrap">
  <div class="bar"><span class="logo">MonsterOCR</span><nav><a href="./">Scanner</a><a href="admin.php" class="on">Admin</a><?php if ($admin): ?><a href="admin.php?logout=1&amp;t=<?= h(csrf()) ?>">Log ud</a><?php endif; ?></nav></div>
  <h1>Admin</h1>
  <p>Alle scannede koder samlet ét sted. Sæt hak, når en kode er brugt.</p>
</div></header>

<main class="wrap">
<?php if (!$admin): ?>
  <form id="login" class="panel" method="post" autocomplete="off">
    <h2>Log ind som admin</h2>
    <label for="pw">Adgangskode</label>
    <input id="pw" name="password" type="password" autofocus autocomplete="current-password">
    <button class="prim" type="submit">Log ind</button>
    <?php if ($loginError): ?><div class="err"><?= h($loginError) ?></div><?php endif; ?>
  </form>
<?php else: ?>
<div id="exposed" class="panel err" style="margin-bottom:16px;border:3px solid var(--bad)" hidden><b>Advarsel:</b> Databasefilen i mappen <span class="mono">data/</span> kan hentes direkte fra nettet. Det sker typisk på nginx, som ignorerer <span class="mono">.htaccess</span>. Se README for, hvordan du lukker den.</div>
<div class="panel">
  <div class="tabs" role="tablist">
    <button type="button" data-tab="codes" class="on">Koder</button>
    <button type="button" data-tab="log">IP-log</button>
    <button type="button" data-tab="test">Test aflæsning</button>
    <button type="button" data-tab="settings">Indstillinger</button>
  </div>

  <section id="t-codes">
    <div class="stats">
      <div class="stat"><b id="sAll">0</b><span>i alt</span></div>
      <div class="stat u"><b id="sFree">0</b><span>ikke brugt</span></div>
      <div class="stat"><b id="sUsed">0</b><span>brugt</span></div>
    </div>
    <div class="tools">
      <input id="q" type="search" placeholder="Søg efter kode eller IP" aria-label="Søg">
      <div class="seg" role="group" aria-label="Filter">
        <button type="button" data-f="all" class="on">Alle</button><button type="button" data-f="free">Ikke brugt</button><button type="button" data-f="used">Brugt</button>
      </div>
      <button id="cpAll" class="yel" type="button">Kopiér viste koder</button>
    </div>
    <div id="msg" class="msg" aria-live="polite"></div>
    <ul id="tbl"></ul>
    <p id="none" class="note" hidden>Ingen koder endnu. Scan en dåsetap, så dukker den op her.</p>
  </section>

  <section id="t-log" hidden>
    <div class="tools"><input id="lq" type="search" placeholder="Filtrér på IP eller kode" aria-label="Filtrér log"><button id="lref" class="ghost" type="button">Opdatér</button></div>
    <h3 style="font-size:20px;margin:6px 0 10px">Pr. IP</h3>
    <div class="scroll"><table id="ipt"><thead><tr><th>IP</th><th>Indsendelser</th><th>Nye</th><th>Dubletter</th><th>Senest</th></tr></thead><tbody></tbody></table></div>
    <h3 style="font-size:20px;margin:24px 0 10px">Alle hændelser <span class="note" id="logn"></span></h3>
    <div class="scroll"><table id="logt"><thead><tr><th>Tidspunkt</th><th>IP</th><th>Kode</th><th>Hændelse</th><th>Detaljer</th></tr></thead><tbody></tbody></table></div>
  </section>

  <section id="t-test" hidden>
    <p class="note" style="margin-bottom:12px">Kør dine testbilleder igennem Gemini uden at gemme noget. Skriv den rigtige kode ud for hvert billede, så ser du med det samme, om aflæsningen rammer.</p>
    <label id="tdrop" for="tfile"><b>Slip testbilleder her</b><br><span class="note">eller klik for at vælge flere</span><input id="tfile" type="file" accept="image/*" multiple hidden></label>
    <div id="tsum" class="msg"></div>
    <div class="scroll"><table id="tres"><thead><tr><th>Billede</th><th>Aflæst</th><th>Rigtig kode</th><th>Resultat</th><th>Sikkerhed</th><th>Tid</th></tr></thead><tbody></tbody></table></div>
  </section>

  <section id="t-settings" hidden>
    <form id="sf" class="form">
      <h3>Gemini</h3>
      <div class="note">Nuværende nøgle: <span id="curkey" class="mono">–</span></div>
      <label for="key">Ny API-nøgle (lad stå tom for at beholde den nuværende)</label>
      <input id="key" type="password" autocomplete="off" placeholder="AIza…">
      <label for="model">Model</label>
      <input id="model" list="models" autocomplete="off">
      <datalist id="models"><option value="gemini-3.5-flash"><option value="gemini-3.6-flash"><option value="gemini-3.5-flash-lite"></datalist>
      <div class="row"><button class="prim" type="submit">Gem</button><button id="testkey" class="ghost" type="button">Test nøgle</button><button id="clrkey" class="ghost" type="button">Fjern nøgle</button></div>
      <p class="note">“Test nøgle” sender et lille kald til Gemini med nøglen i feltet (eller den gemte, hvis feltet er tomt) og den valgte model. Intet bliver gemt.</p>
      <div id="smsg" class="msg"></div>
    </form>
    <form id="pwf" class="form" style="margin-top:20px">
      <h3>Skift adgangskode</h3>
      <label for="pw0">Nuværende adgangskode</label><input id="pw0" type="password" autocomplete="current-password">
      <label for="pw1">Ny adgangskode</label><input id="pw1" type="password" autocomplete="new-password">
      <label for="pw2">Gentag ny adgangskode</label><input id="pw2" type="password" autocomplete="new-password">
      <button class="prim" type="submit">Gem ny adgangskode</button>
      <div id="pmsg" class="msg"></div>
    </form>
  </section>
</div>
<script src="assets/admin.js"></script>
<?php endif; ?>
</main>
</body>
</html>
