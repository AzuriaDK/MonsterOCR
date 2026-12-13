{
const DELAY = 5000; // ms uden rettelser før koden gemmes automatisk
const $ = id => document.getElementById(id);
const drop = $('drop'), file = $('file'), prev = $('prev'), boxes = $('boxes'), status = $('status'), again = $('again'),
      savedEl = $('saved'), timerEl = $('timer'), bar = $('bar'), tmsg = $('tmsg'), saveNow = $('savenow');
const norm = s => String(s || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
const fmt = c => c.length === 12 ? c.slice(0, 6) + ' ' + c.slice(6) : c;

let cur = null, queue = [], busy = false;
let original = '';   // hvad Gemini læste
let savedCode = '';  // hvad vi har gemt for det nuværende billede
let deadline = 0, tick = null, checkT = null, saving = null;

function setStatus(t, err) { status.textContent = t; status.className = err ? 'err' : ''; }
function badge(el, cls, txt, rest) { el.textContent = ''; el.className = ''; const b = document.createElement('span'); b.className = 'badge ' + cls; b.textContent = txt; el.append(b); if (rest) el.append(' ' + rest); }

/* ---------- bokse ---------- */
function inputs() { return [...boxes.querySelectorAll('input')]; }
function value() { return inputs().map(i => i.value).join(''); }
function complete() { return inputs().every(i => i.value); }

function build(l1, l2) {
  boxes.textContent = ''; boxes.className = '';
  const lens = [Math.max(6, l1.length), Math.max(6, l2.length)];
  const chars = [l1, l2];
  lens.forEach((n, li) => {
    const ln = document.createElement('div'); ln.className = 'ln';
    for (let i = 0; i < n; i++) {
      const inp = document.createElement('input');
      inp.autocomplete = 'off'; inp.spellcheck = false;
      inp.setAttribute('autocapitalize', 'characters'); inp.setAttribute('autocorrect', 'off');
      inp.setAttribute('aria-label', 'Linje ' + (li + 1) + ', tegn ' + (i + 1));
      inp.value = chars[li][i] || ''; inp.dataset.o = inp.value;
      ln.append(inp);
    }
    boxes.append(ln);
  });
}
function placeholder(text) {
  build('', ''); inputs().forEach(i => { i.disabled = true; i.value = ''; });
  if (text) boxes.classList.add('busy');
}

boxes.addEventListener('input', e => {
  const inp = e.target, all = inputs(), idx = all.indexOf(inp);
  const ch = norm(inp.value).slice(-1);
  inp.value = ch;
  if (ch && idx < all.length - 1) { all[idx + 1].focus(); all[idx + 1].select(); }
  changed();
});
boxes.addEventListener('keydown', e => {
  const all = inputs(), idx = all.indexOf(e.target);
  if (idx < 0) return;
  if (e.key === 'Backspace' && !e.target.value && idx > 0) { e.preventDefault(); all[idx - 1].value = ''; all[idx - 1].focus(); changed(); }
  else if (e.key === 'ArrowLeft' && idx > 0) { e.preventDefault(); all[idx - 1].focus(); all[idx - 1].select(); }
  else if (e.key === 'ArrowRight' && idx < all.length - 1) { e.preventDefault(); all[idx + 1].focus(); all[idx + 1].select(); }
  else if (e.key === 'Enter') { e.preventDefault(); submit(); }
  else if (/^[a-z0-9]$/i.test(e.key) && e.target.value && !e.ctrlKey && !e.metaKey) { e.target.value = ''; } // overskriv tegnet
});
boxes.addEventListener('focusin', e => { if (e.target.select) e.target.select(); if (pending()) restart(); });
boxes.addEventListener('paste', e => {
  const t = norm(e.clipboardData.getData('text')); if (!t) return;
  e.preventDefault();
  const all = inputs(); let idx = Math.max(0, all.indexOf(e.target));
  if (t.length >= all.length) idx = 0;
  for (const ch of t) { if (idx >= all.length) break; all[idx++].value = ch; }
  (all[Math.min(idx, all.length - 1)]).focus();
  changed();
});

function changed() {
  inputs().forEach(i => i.classList.toggle('chg', i.value !== i.dataset.o));
  boxes.classList.remove('saved');
  clearTimeout(checkT); checkT = setTimeout(checkExisting, 300);
  restart();
}

/* ---------- nedtælling ---------- */
function pending() { const v = value(); return v !== '' && v !== savedCode; }
function restart() {
  if (!pending()) { stopTimer(); return; }
  timerEl.hidden = false; saveNow.hidden = false;
  if (!complete()) { stopTick(); bar.style.width = '0'; tmsg.textContent = 'Udfyld alle felter – eller tryk “Gem nu”.'; return; }
  deadline = Date.now() + DELAY;
  if (!tick) tick = setInterval(draw, 100);
  draw();
}
function draw() {
  const left = deadline - Date.now();
  if (left <= 0) { stopTick(); submit(); return; }
  bar.style.width = (100 - left / DELAY * 100) + '%';
  tmsg.textContent = 'Gemmer om ' + Math.ceil(left / 1000) + ' s – ret et tegn for at vente.';
}
function stopTick() { clearInterval(tick); tick = null; }
function stopTimer() { stopTick(); timerEl.hidden = true; saveNow.hidden = true; }

/* ---------- gem ---------- */
function form(code) {
  const fd = new FormData(); fd.append('code', code); fd.append('original', original); if (savedCode) fd.append('replace', savedCode); return fd;
}
async function submit() {
  const code = value();
  if (!code || code === savedCode) { stopTimer(); return; }
  if (saving) await saving;
  stopTimer(); tmsg.textContent = '';
  saving = (async () => {
    savedEl.textContent = 'Gemmer …'; savedEl.className = '';
    try {
      const r = await fetch('api.php?a=submit', {method: 'POST', body: form(code)});
      const j = await r.json().catch(() => ({error: 'Serveren svarede ikke korrekt.'}));
      if (!r.ok || j.error) { badge(savedEl, 'bad', 'Ikke gemt', j.error || 'Fejl'); return; }
      savedCode = code;
      if (value() === code) boxes.classList.add('saved');
      if (j.status === 'new') badge(savedEl, '', 'Gemt', fmt(code) + (code !== original && original ? ' (rettet fra ' + fmt(original) + ')' : '') + '.');
      else badge(savedEl, 'warn', 'Allerede scannet', fmt(code) + (j.used ? ' er markeret som brugt.' : ' var gemt i forvejen og er ikke brugt.'));
    } catch (e) { badge(savedEl, 'bad', 'Ikke gemt', 'Kunne ikke kontakte serveren. Tryk “Gem nu” for at prøve igen.'); saveNow.hidden = false; }
  })();
  await saving; saving = null;
  if (pending()) restart();
}
saveNow.onclick = () => submit();

async function checkExisting() {
  const c = value(); if (!complete() || c === savedCode) return;
  try {
    const j = await (await fetch('api.php?a=check&code=' + encodeURIComponent(c))).json();
    if (value() !== c || c === savedCode) return;
    if (j.existing) badge(savedEl, 'warn', 'Allerede scannet', fmt(c) + (j.existing.used ? ' er markeret som brugt.' : ' findes i forvejen.'));
    else savedEl.textContent = '';
  } catch (e) {}
}

// Gem hvis siden lukkes, mens der venter en kode.
window.addEventListener('pagehide', () => { if (pending() && complete()) navigator.sendBeacon('api.php?a=submit', form(value())); });

/* ---------- aflæsning ---------- */
function prep(f) { return new Promise(ok => { const u = URL.createObjectURL(f), im = new Image();
  im.onload = () => { const k = Math.min(1, 1600 / Math.max(im.width, im.height)), c = document.createElement('canvas'); c.width = Math.round(im.width * k); c.height = Math.round(im.height * k); c.getContext('2d').drawImage(im, 0, 0, c.width, c.height); URL.revokeObjectURL(u); c.toBlob(b => ok({blob: b || f, url: c.toDataURL('image/jpeg', .8)}), 'image/jpeg', .9); };
  im.onerror = () => ok({blob: f, url: u}); // fx HEIC i browsere, der ikke kan vise det
  im.src = u; }); }

async function read(item) {
  busy = true; again.disabled = true; stopTimer(); savedEl.textContent = '';
  original = ''; savedCode = ''; placeholder(true); setStatus('Læser koden …');
  try {
    const fd = new FormData(); fd.append('image', item.blob, 'tap.jpg');
    const r = await fetch('api.php?a=scan', {method: 'POST', body: fd});
    const j = await r.json().catch(() => ({error: 'Serveren svarede ikke korrekt.'}));
    if (!r.ok || j.error) { placeholder(false); setStatus(j.error || 'Fejl', true); return; }
    if (!j.found) {
      build('', ''); inputs()[0].focus();
      setStatus('Kunne ikke finde en kode. ' + (j.unsure || 'Skriv den selv i felterne, eller prøv et skarpere foto.'), true);
      return;
    }
    original = j.code; build(j.line1, j.line2);
    const odd = (j.line1.length !== 6) || (j.line2.length !== 6);
    const conf = j.confidence === 'high' && !odd ? 'Sikker' : j.confidence === 'low' ? 'Usikker' : 'Nogenlunde sikker';
    badge(status, conf === 'Sikker' ? '' : 'warn', conf, [j.unsure, odd ? 'Usædvanlig længde – tjek koden.' : ''].filter(Boolean).join(' '));
    if (j.existing) badge(savedEl, 'warn', 'Allerede scannet', fmt(j.code) + (j.existing.used ? ' er markeret som brugt.' : ' findes i forvejen.'));
    restart();
  } catch (e) { placeholder(false); setStatus('Kunne ikke kontakte serveren.', true); }
  finally { busy = false; again.disabled = !cur; next(); }
}

async function take(files) {
  const imgs = [...files].filter(f => f.type.startsWith('image/') || /\.(heic|heif)$/i.test(f.name));
  if (!imgs.length) { setStatus('Det var ikke et billede.', true); return; }
  for (const f of imgs) queue.push(await prep(f));
  next();
}
async function next() {
  if (busy || !queue.length) return;
  busy = true;
  if (pending() && complete()) await submit(); // gem den forrige kode, før næste billede læses
  busy = false;
  cur = queue.shift(); prev.src = cur.url; drop.classList.add('has'); read(cur);
}

$('copy').onclick = async e => { const b = e.currentTarget, v = value(); if (!v) return; try { await navigator.clipboard.writeText(v); b.textContent = 'Kopieret ✓'; setTimeout(() => b.textContent = 'Kopiér kode', 1400); } catch (_) { setStatus('Kunne ikke kopiere.', true); } };
again.onclick = async () => { if (cur && !busy) { if (pending() && complete()) await submit(); read(cur); } };
file.onchange = () => { take(file.files); file.value = ''; };
drop.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); file.click(); } });
['dragenter', 'dragover'].forEach(n => drop.addEventListener(n, e => { e.preventDefault(); drop.classList.add('over'); }));
['dragleave', 'drop'].forEach(n => drop.addEventListener(n, e => { e.preventDefault(); drop.classList.remove('over'); }));
drop.addEventListener('drop', e => take(e.dataTransfer.files));
window.addEventListener('dragover', e => e.preventDefault());
window.addEventListener('drop', e => { if (!drop.contains(e.target)) { e.preventDefault(); take(e.dataTransfer.files); } });
window.addEventListener('paste', e => { const f = [...(e.clipboardData?.files || [])]; if (f.length) take(f); });

placeholder(false);
}
