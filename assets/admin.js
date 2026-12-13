{
const $ = id => document.getElementById(id);
const CSRF = document.querySelector('meta[name=csrf]').content;
const norm = s => String(s || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
const fmt = c => c.length === 12 ? c.slice(0, 6) + ' ' + c.slice(6) : c;
const dt = (t, sec) => new Date(t * 1000).toLocaleString('da-DK', {dateStyle: 'short', timeStyle: sec ? 'medium' : 'short'});
let rows = [], filt = 'all', tab = 'codes';

async function api(a, data, isGet) {
  const opt = isGet ? {} : {method: 'POST', headers: {'X-CSRF': CSRF}, body: data instanceof FormData ? data : Object.entries(data || {}).reduce((f, [k, v]) => (f.append(k, v), f), new FormData())};
  const r = await fetch('api.php?a=' + a + (isGet && data ? '&' + new URLSearchParams(data) : ''), opt);
  const j = await r.json().catch(() => ({error: 'Serveren svarede ikke korrekt.'}));
  if (r.status === 401) { location.reload(); throw new Error('Ikke logget ind'); }
  if (!r.ok || j.error) throw new Error(j.error || 'Fejl');
  return j;
}
function say(el, t, bad) { el.className = 'msg' + (bad ? ' err' : ''); el.textContent = t; }
async function copy(t, btn) {
  try { await navigator.clipboard.writeText(t); const o = btn.textContent; btn.textContent = 'Kopieret ✓'; setTimeout(() => btn.textContent = o, 1400); }
  catch (e) { say($('msg'), 'Kunne ikke kopiere – markér teksten og kopiér manuelt.', true); }
}

/* ---------- faner ---------- */
document.querySelectorAll('.tabs button').forEach(b => b.onclick = () => {
  tab = b.dataset.tab;
  document.querySelectorAll('.tabs button').forEach(x => x.classList.toggle('on', x === b));
  ['codes', 'log', 'test', 'settings'].forEach(n => $('t-' + n).hidden = n !== tab);
  if (tab === 'codes') loadCodes();
  if (tab === 'log') loadLog();
  if (tab === 'settings') loadStatus();
});

/* ---------- koder ---------- */
async function loadCodes() {
  try { rows = (await api('codes', null, true)).codes; draw(); }
  catch (e) { say($('msg'), 'Kunne ikke hente koder: ' + e.message, true); }
}
function shown() {
  const q = $('q').value.trim(), qn = norm(q);
  return rows.filter(r => (filt === 'all' || (filt === 'used') === !!r.used) && (!q || (qn && r.code.includes(qn)) || (r.ip || '').includes(q)));
}
function draw() {
  const used = rows.filter(r => r.used).length;
  $('sAll').textContent = rows.length; $('sUsed').textContent = used; $('sFree').textContent = rows.length - used;
  $('none').hidden = rows.length > 0;
  const L = $('tbl'), keep = new Map([...L.children].map(li => [li.dataset.id, li])), list = shown(), order = [];
  for (const r of list) {
    let li = keep.get(r.code); keep.delete(r.code);
    if (!li) {
      li = document.createElement('li'); li.dataset.id = r.code;
      const cb = document.createElement('input'); cb.type = 'checkbox'; cb.setAttribute('aria-label', 'Brugt: ' + r.code); cb.onchange = () => toggle(r.code, cb);
      const d = document.createElement('div'), c = document.createElement('div'), t = document.createElement('div');
      c.className = 'c'; c.textContent = fmt(r.code); t.className = 't'; d.append(c, t);
      const a = document.createElement('div'); a.className = 'a';
      const b1 = document.createElement('button'); b1.className = 'ghost'; b1.type = 'button'; b1.textContent = 'Kopiér'; b1.onclick = () => copy(r.code, b1);
      const b2 = document.createElement('button'); b2.className = 'ghost'; b2.type = 'button'; b2.textContent = 'Slet'; b2.onclick = () => del(r.code, b2);
      a.append(b1, b2); li.append(cb, d, a);
    }
    const cb = li.querySelector('input'); if (!cb.disabled) cb.checked = !!r.used;
    li.classList.toggle('used', !!r.used);
    li.querySelector('.t').textContent = 'Scannet ' + dt(r.created_at) + (r.ip ? ' fra ' + r.ip : '') + (r.used && r.used_at ? ' · brugt ' + dt(r.used_at) : '');
    order.push(li);
  }
  keep.forEach(li => li.remove());
  order.forEach((li, i) => { if (L.children[i] !== li) L.insertBefore(li, L.children[i] || null); });
}
async function toggle(code, cb) {
  cb.disabled = true;
  try { const j = await api('toggle', {code, used: cb.checked ? 1 : 0}); const r = rows.find(x => x.code === code); if (r) { r.used = j.used; r.used_at = j.used_at; } }
  catch (e) { cb.checked = !cb.checked; say($('msg'), 'Kunne ikke gemme: ' + e.message, true); }
  cb.disabled = false; draw();
}
async function del(code, btn) {
  if (btn.dataset.sure !== '1') { btn.dataset.sure = '1'; btn.textContent = 'Sikker?'; btn.classList.add('yel'); setTimeout(() => { btn.dataset.sure = ''; btn.textContent = 'Slet'; btn.classList.remove('yel'); }, 3000); return; }
  btn.disabled = true;
  try { await api('delete', {code}); rows = rows.filter(r => r.code !== code); draw(); }
  catch (e) { btn.disabled = false; say($('msg'), 'Kunne ikke slette: ' + e.message, true); }
}
$('q').addEventListener('input', draw);
document.querySelectorAll('.seg button').forEach(b => b.onclick = () => { filt = b.dataset.f; document.querySelectorAll('.seg button').forEach(x => x.classList.toggle('on', x === b)); draw(); });
$('cpAll').onclick = e => { const l = shown().map(r => r.code); if (!l.length) return say($('msg'), 'Der er ingen koder at kopiere.', true); copy(l.join('\n'), e.currentTarget); };
setInterval(() => { if (tab === 'codes' && !document.hidden) loadCodes(); }, 15000);

/* ---------- IP-log ---------- */
const KIND = {read: ['Aflæst', 'info'], new: ['Ny kode', ''], dup: ['Dublet', 'warn'], fix: ['Rettet', 'info'], fail: ['Ingen kode', 'warn'], error: ['Fejl', 'bad'], limit: ['Spærret (for mange)', 'bad'], deleted: ['Slettet', 'info'], login: ['Admin-login', 'info'], login_fail: ['Forkert login', 'bad'], password: ['Ny adgangskode', 'info']};
let lt = null;
async function loadLog() {
  try {
    const q = $('lq').value.trim();
    const j = await api('log', q ? {q} : null, true);
    const ib = $('ipt').tBodies[0]; ib.textContent = '';
    for (const r of j.ips) {
      const tr = ib.insertRow();
      [r.ip, r.n, r.nyt, r.dub, dt(+r.sidst)].forEach((v, i) => { const c = tr.insertCell(); c.textContent = v ?? ''; if (i === 0) { c.className = 'mono'; c.style.cursor = 'pointer'; c.title = 'Filtrér på denne IP'; c.onclick = () => { $('lq').value = r.ip; loadLog(); }; } });
    }
    const lb = $('logt').tBodies[0]; lb.textContent = '';
    $('logn').textContent = j.log.length >= 500 ? '(seneste 500)' : '(' + j.log.length + ')';
    for (const r of j.log) {
      const tr = lb.insertRow();
      tr.insertCell().textContent = dt(+r.t, true);
      const ip = tr.insertCell(); ip.className = 'mono'; ip.textContent = r.ip || ''; ip.title = r.ua || '';
      const c = tr.insertCell(); c.className = 'mono'; c.textContent = r.code ? fmt(r.code) : '';
      const k = KIND[r.kind] || [r.kind, 'info']; const s = document.createElement('span'); s.className = 'badge ' + k[1]; s.textContent = k[0]; tr.insertCell().append(s);
      const d = tr.insertCell(); d.className = 'd'; d.textContent = r.detail || '';
    }
  } catch (e) { $('logn').textContent = 'Kunne ikke hente loggen: ' + e.message; }
}
$('lref').onclick = loadLog;
$('lq').addEventListener('input', () => { clearTimeout(lt); lt = setTimeout(loadLog, 300); });

/* ---------- test ---------- */
const tq = []; let tbusy = false, tn = 0, thit = 0, tchecked = 0;
function prep(f) { return new Promise(ok => { const u = URL.createObjectURL(f), im = new Image();
  im.onload = () => { const k = Math.min(1, 1600 / Math.max(im.width, im.height)), c = document.createElement('canvas'); c.width = Math.round(im.width * k); c.height = Math.round(im.height * k); c.getContext('2d').drawImage(im, 0, 0, c.width, c.height); c.toBlob(b => ok({blob: b || f, url: u}), 'image/jpeg', .9); };
  im.onerror = () => ok({blob: f, url: ''}); im.src = u; }); }
function summary() { const rows = [...$('tres').tBodies[0].rows]; let n = 0, h = 0; rows.forEach(r => { if (r.dataset.res === 'hit') { n++; h++; } else if (r.dataset.res === 'miss') n++; }); say($('tsum'), rows.length + ' billeder testet' + (n ? ' · ' + h + ' af ' + n + ' med rigtig kode ramt' : '') + '.'); }
async function runTest() {
  if (tbusy || !tq.length) return; tbusy = true;
  const {item, tr} = tq.shift();
  try {
    const fd = new FormData(); fd.append('image', item.blob, 'test.jpg');
    const j = await api('test', fd);
    tr.cells[1].textContent = j.code ? fmt(j.code) : '(ingen)'; tr.dataset.code = j.code || '';
    const conf = {high: 'Sikker', medium: 'Nogenlunde', low: 'Usikker'}[j.confidence] || j.confidence;
    tr.cells[4].textContent = conf + (j.unsure ? ' – ' + j.unsure : '');
    tr.cells[5].textContent = (j.ms / 1000).toFixed(1) + ' s';
    compare(tr);
  } catch (e) { tr.cells[1].textContent = '–'; tr.cells[4].textContent = e.message; tr.cells[4].className = 'err'; }
  tbusy = false; summary(); runTest();
}
function compare(tr) {
  const exp = norm(tr.querySelector('input').value), got = tr.dataset.code;
  const c = tr.cells[3]; c.textContent = ''; c.className = ''; delete tr.dataset.res;
  if (got === undefined) return;
  if (!exp) { c.textContent = '–'; return; }
  const ok = exp === got; tr.dataset.res = ok ? 'hit' : 'miss'; c.className = ok ? 'hit' : 'miss';
  if (ok) c.textContent = '✓ Rigtig';
  else { const diff = [...exp].map((ch, i) => got[i] === ch ? '' : (i + 1)).filter(Boolean); c.textContent = '✗ Forkert' + (diff.length && exp.length === got.length ? ' (tegn ' + diff.join(', ') + ')' : ''); }
}
async function addTests(files) {
  for (const f of [...files].filter(f => f.type.startsWith('image/') || /\.(heic|heif)$/i.test(f.name))) {
    const item = await prep(f);
    const tr = $('tres').tBodies[0].insertRow();
    const ic = tr.insertCell(); if (item.url) { const im = document.createElement('img'); im.src = item.url; im.alt = f.name; ic.append(im); } else ic.textContent = f.name;
    const k = tr.insertCell(); k.className = 'k'; k.textContent = 'Læser …';
    const ec = tr.insertCell(); const inp = document.createElement('input'); inp.placeholder = 'fx C7WN5PCWRM9N'; inp.setAttribute('aria-label', 'Rigtig kode for ' + f.name); inp.oninput = () => { compare(tr); summary(); }; ec.append(inp);
    tr.insertCell(); tr.insertCell(); tr.insertCell();
    tq.push({item, tr});
  }
  runTest();
}
$('tfile').onchange = e => { addTests(e.target.files); e.target.value = ''; };
const td = $('tdrop');
['dragenter', 'dragover'].forEach(n => td.addEventListener(n, e => { e.preventDefault(); td.classList.add('over'); }));
['dragleave', 'drop'].forEach(n => td.addEventListener(n, e => { e.preventDefault(); td.classList.remove('over'); }));
td.addEventListener('drop', e => addTests(e.dataTransfer.files));

/* ---------- indstillinger ---------- */
async function loadStatus() {
  try { const j = await api('status', null, true); $('curkey').textContent = j.key ? j.key + (j.key_source === 'env' ? ' (fra miljøvariabel)' : '') : 'ingen'; $('model').value = j.model; $('exposed').hidden = !j.db_exposed; }
  catch (e) { say($('smsg'), e.message, true); }
}
$('sf').addEventListener('submit', async e => {
  e.preventDefault();
  try { await api('settings', {key: $('key').value.trim(), model: $('model').value.trim()}); $('key').value = ''; say($('smsg'), 'Gemt.'); loadStatus(); }
  catch (err) { say($('smsg'), err.message, true); }
});
$('testkey').onclick = async e => {
  const b = e.currentTarget; b.disabled = true; say($('smsg'), 'Tester nøglen mod ' + ($('model').value.trim() || 'standardmodellen') + ' …');
  try { const j = await api('testkey', {key: $('key').value.trim(), model: $('model').value.trim()}); say($('smsg'), '✓ Nøglen virker med ' + j.model + ' (' + (j.ms / 1000).toFixed(1) + ' s' + (j.reply ? ', svar: ' + j.reply : '') + ').' + (j.tested === 'ny' ? ' Husk at trykke Gem.' : '')); }
  catch (err) { say($('smsg'), '✗ ' + err.message, true); }
  b.disabled = false;
};
$('clrkey').onclick = async () => { try { await api('settings', {clear_key: 1}); say($('smsg'), 'Nøglen er fjernet.'); loadStatus(); } catch (e) { say($('smsg'), e.message, true); } };
$('pwf').addEventListener('submit', async e => {
  e.preventDefault();
  const a = $('pw0').value, b = $('pw1').value, c = $('pw2').value;
  if (b !== c) return say($('pmsg'), 'De to nye adgangskoder er ikke ens.', true);
  try { await api('password', {current: a, new: b}); ['pw0', 'pw1', 'pw2'].forEach(i => $(i).value = ''); say($('pmsg'), 'Adgangskoden er ændret.'); }
  catch (err) { say($('pmsg'), err.message, true); }
});

loadCodes(); loadStatus();
}
