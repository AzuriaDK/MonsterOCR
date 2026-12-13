<?php
// MonsterOCR – JSON-API til scanner og admin.
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/gemini.php';
security_headers();

$a = $_GET['a'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

try {
    switch ($a) {

    // ---------- offentlige ----------
    case 'scan': {
        // Aflæser koden med Gemini, men gemmer IKKE. Gemning sker via 'submit', når brugeren er færdig.
        if (!$post) json_out(['error' => 'Kun POST.'], 405);
        if (recent_count(['read', 'fail', 'error']) >= SCAN_LIMIT_PER_HOUR) {
            log_event('limit', null, 'Over ' . SCAN_LIMIT_PER_HOUR . ' aflæsninger i timen');
            json_out(['error' => 'Du har scannet mange taps på kort tid. Vent lidt og prøv igen.'], 429);
        }
        [$bytes, $mime] = read_upload();
        try {
            $r = gemini_read($bytes, $mime);
        } catch (RuntimeException $e) {
            log_event('error', null, $e->getMessage());
            throw $e;
        }
        if ($r['code'] === '') {
            log_event('fail', null, $r['unsure'] ?: 'Ingen kode fundet');
            json_out(['ok' => true, 'found' => false] + $r);
        }
        log_event('read', $r['code'], 'Aflæst (' . $r['confidence'] . ')' . ($r['unsure'] ? ' – ' . $r['unsure'] : ''));
        json_out(['ok' => true, 'found' => true, 'existing' => existing($r['code'])] + $r);
    }

    case 'check': {
        // Findes koden allerede? Bruges mens brugeren retter.
        $c = norm_code((string)($_GET['code'] ?? ''));
        json_out(['existing' => $c === '' ? null : existing($c)]);
    }

    case 'submit': {
        // Gemmer den endelige kode. original = hvad Gemini læste, replace = kode denne klient allerede har gemt for samme billede.
        if (!$post) json_out(['error' => 'Kun POST.'], 405);
        $code = norm_code((string)($_POST['code'] ?? ''));
        $orig = norm_code((string)($_POST['original'] ?? ''));
        $replace = norm_code((string)($_POST['replace'] ?? ''));
        if ($code === '' || strlen($code) > 32) json_out(['error' => 'Ugyldig kode.'], 400);
        if (recent_count(['new', 'dup', 'fix']) >= SCAN_LIMIT_PER_HOUR) json_out(['error' => 'For mange indsendelser på kort tid. Vent lidt.'], 429);
        if ($replace !== '' && $replace !== $code) {
            // Fjern kun den tidligere gemte kode, hvis den netop er oprettet fra samme IP og ikke er brugt.
            db()->prepare('DELETE FROM codes WHERE code = ? AND ip = ? AND used = 0 AND created_at > ?')
                ->execute([$replace, client_ip(), time() - 1800]);
        }
        $res = save_code($code);
        $from = $replace !== '' ? $replace : $orig;
        if ($from !== '' && $from !== $code) {
            log_event('fix', $code, 'Rettet fra ' . $from . ($res['status'] === 'dup' ? ' (fandtes allerede)' : ''));
        } else {
            log_event($res['status'], $code, $res['status'] === 'dup' ? 'Fandtes allerede' : null);
        }
        json_out(['ok' => true, 'code' => $code] + $res);
    }

    // ---------- admin ----------
    default:
        if (!is_admin()) json_out(['error' => 'Ikke logget ind.'], 401);
        if ($post && !hash_equals(csrf(), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) json_out(['error' => 'Ugyldig session – genindlæs siden.'], 403);

        switch ($a) {
        case 'codes':
            $rows = db()->query('SELECT code, created_at, ip, used, used_at FROM codes ORDER BY created_at DESC')->fetchAll();
            foreach ($rows as &$r) { $r['used'] = (int)$r['used']; $r['created_at'] = (int)$r['created_at']; $r['used_at'] = $r['used_at'] ? (int)$r['used_at'] : null; }
            json_out(['codes' => $rows]);

        case 'toggle': {
            $code = norm_code((string)($_POST['code'] ?? ''));
            $used = !empty($_POST['used']) && $_POST['used'] !== '0';
            db()->prepare('UPDATE codes SET used = ?, used_at = ? WHERE code = ?')->execute([$used ? 1 : 0, $used ? time() : null, $code]);
            json_out(['ok' => true, 'used' => $used ? 1 : 0, 'used_at' => $used ? time() : null]);
        }

        case 'delete': {
            $code = norm_code((string)($_POST['code'] ?? ''));
            db()->prepare('DELETE FROM codes WHERE code = ?')->execute([$code]);
            log_event('deleted', $code, 'Slettet af admin');
            json_out(['ok' => true]);
        }

        case 'log': {
            $q = trim((string)($_GET['q'] ?? ''));
            if ($q !== '') {
                $s = db()->prepare('SELECT * FROM log WHERE ip LIKE ? OR code LIKE ? ORDER BY id DESC LIMIT 500');
                $like = '%' . $q . '%';
                $s->execute([$like, '%' . norm_code($q) . '%']);
            } else {
                $s = db()->query('SELECT * FROM log ORDER BY id DESC LIMIT 500');
            }
            $ips = db()->query("SELECT ip, SUM(kind IN ('new','dup','fix')) n, SUM(kind='new') nyt, SUM(kind='dup') dub, MAX(t) sidst FROM log WHERE kind IN ('new','dup','fix','fail','read') GROUP BY ip ORDER BY n DESC LIMIT 50")->fetchAll();
            json_out(['log' => $s->fetchAll(), 'ips' => $ips]);
        }

        case 'status': {
            $k = api_key();
            json_out([
                'model' => model(),
                'key' => $k === '' ? '' : (substr($k, 0, 4) . str_repeat('•', 8) . substr($k, -4)),
                'key_source' => setting('gemini_key') ? 'admin' : ($k ? 'env' : ''),
                'db_exposed' => db_exposed(),
            ]);
        }

        case 'settings': {
            if (isset($_POST['model'])) {
                $m = trim((string)$_POST['model']);
                if (!preg_match('/^[a-z0-9.\-]{3,60}$/', $m)) json_out(['error' => 'Ugyldigt modelnavn.'], 400);
                set_setting('gemini_model', $m);
            }
            if (!empty($_POST['clear_key'])) set_setting('gemini_key', null);
            $k = clean_key((string)($_POST['key'] ?? ''));
            if ($k !== '') {
                if (!valid_key($k)) json_out(['error' => 'Nøglen indeholder ugyldige tegn – tjek at den er kopieret korrekt.'], 400);
                set_setting('gemini_key', $k);
            }
            json_out(['ok' => true]);
        }

        case 'testkey': {
            // Tester en ny (ikke gemt) nøgle, eller den gemte, hvis feltet er tomt.
            $k = clean_key((string)($_POST['key'] ?? ''));
            if ($k === '') $k = api_key();
            if ($k === '') json_out(['error' => 'Der er ingen nøgle at teste. Indsæt en nøgle i feltet.'], 400);
            if (!valid_key($k)) json_out(['error' => 'Nøglen indeholder ugyldige tegn – tjek at den er kopieret korrekt.'], 400);
            $m = trim((string)($_POST['model'] ?? '')) ?: model();
            if (!preg_match('/^[a-z0-9.\-]{3,60}$/', $m)) json_out(['error' => 'Ugyldigt modelnavn.'], 400);
            $r = gemini_ping($k, $m);
            json_out($r + ['model' => $m, 'tested' => (clean_key((string)($_POST['key'] ?? '')) !== '' ? 'ny' : 'gemt')]);
        }

        case 'password': {
            $cur = (string)($_POST['current'] ?? '');
            $new = (string)($_POST['new'] ?? '');
            if (!password_verify($cur, (string)setting('password_hash'))) json_out(['error' => 'Den nuværende adgangskode er forkert.'], 400);
            if (strlen($new) < 4) json_out(['error' => 'Den nye adgangskode skal være mindst 4 tegn.'], 400);
            set_setting('password_hash', password_hash($new, PASSWORD_DEFAULT));
            log_event('password', null, 'Admin-adgangskode ændret');
            json_out(['ok' => true]);
        }

        case 'test': {
            [$bytes, $mime] = read_upload();
            $r = gemini_read($bytes, $mime);
            $exists = null;
            if ($r['code'] !== '') {
                $s = db()->prepare('SELECT used FROM codes WHERE code = ?');
                $s->execute([$r['code']]);
                $u = $s->fetchColumn();
                $exists = $u === false ? null : (int)$u;
            }
            json_out(['ok' => true, 'exists' => $exists] + $r);
        }

        default:
            json_out(['error' => 'Ukendt handling.'], 404);
        }
    }
} catch (RuntimeException $e) {
    json_out(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('MonsterOCR: ' . $e);
    json_out(['error' => 'Serverfejl. Tjek at mappen data/ er skrivbar for PHP.'], 500);
}

/** Tjekker om databasefilen kan hentes direkte over HTTP (fx på nginx, hvor .htaccess ignoreres). */
function db_exposed(): bool {
    if (!str_starts_with(realpath(DATA_DIR) ?: '', realpath(__DIR__) ?: '-')) return false; // ligger uden for webroden
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $url = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/data/' . basename(DB_FILE);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_SSL_VERIFYPEER => false]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return $code === 200;
}

function recent_count(array $kinds): int {
    $in = implode(',', array_fill(0, count($kinds), '?'));
    $s = db()->prepare("SELECT COUNT(*) FROM log WHERE ip = ? AND t > ? AND kind IN ($in)");
    $s->execute(array_merge([client_ip(), time() - 3600], $kinds));
    return (int)$s->fetchColumn();
}

/** null hvis koden ikke findes, ellers ['used'=>0|1] */
function existing(string $code): ?array {
    $s = db()->prepare('SELECT used FROM codes WHERE code = ?');
    $s->execute([$code]);
    $u = $s->fetchColumn();
    return $u === false ? null : ['used' => (int)$u];
}

/** @return array{status:string,used:int} */
function save_code(string $code): array {
    $ins = db()->prepare('INSERT OR IGNORE INTO codes (code, created_at, ip) VALUES (?, ?, ?)');
    $ins->execute([$code, time(), client_ip()]);
    if ($ins->rowCount() === 1) return ['status' => 'new', 'used' => 0];
    $s = db()->prepare('SELECT used FROM codes WHERE code = ?');
    $s->execute([$code]);
    return ['status' => 'dup', 'used' => (int)$s->fetchColumn()];
}
