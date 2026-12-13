<?php
// MonsterOCR – fælles opsætning for alle sider.
declare(strict_types=1);

const APP_NAME = 'MonsterOCR';
const DEFAULT_PASSWORD = '2026';          // bruges kun første gang databasen oprettes
const DEFAULT_MODEL = 'gemini-3.5-flash';
const MAX_UPLOAD_BYTES = 8 * 1024 * 1024; // 8 MB
const SCAN_LIMIT_PER_HOUR = 60;           // pr. IP, beskytter din gratis Gemini-kvote

// Sæt til true, hvis serveren står bag en proxy/Cloudflare, så den rigtige IP læses fra X-Forwarded-For.
const TRUST_PROXY = false;

// Databasens mappe. Kan flyttes uden for webroden med miljøvariablen MONSTEROCR_DATA.
define('DATA_DIR', getenv('MONSTEROCR_DATA') ?: __DIR__ . '/../data');
define('DB_FILE', DATA_DIR . '/monsterocr.sqlite');

ini_set('display_errors', '0');
error_reporting(E_ALL);

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0775, true);
    $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
    $pdo->exec('CREATE TABLE IF NOT EXISTS codes (
        code TEXT PRIMARY KEY,
        created_at INTEGER NOT NULL,
        ip TEXT,
        used INTEGER NOT NULL DEFAULT 0,
        used_at INTEGER
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        t INTEGER NOT NULL,
        ip TEXT,
        ua TEXT,
        code TEXT,
        kind TEXT NOT NULL,
        detail TEXT
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS log_t ON log(t)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS log_ip_t ON log(ip, t)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    if (setting('password_hash') === null) {
        set_setting('password_hash', password_hash(DEFAULT_PASSWORD, PASSWORD_DEFAULT));
    }
    return $pdo;
}

function setting(string $k): ?string {
    $s = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $s->execute([$k]);
    $v = $s->fetchColumn();
    return $v === false ? null : $v;
}

function set_setting(string $k, ?string $v): void {
    if ($v === null) {
        db()->prepare('DELETE FROM settings WHERE k = ?')->execute([$k]);
        return;
    }
    db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')->execute([$k, $v]);
}

function api_key(): string {
    $k = setting('gemini_key');
    if ($k) return $k;
    return (string)(getenv('GEMINI_API_KEY') ?: '');
}

function model(): string {
    return setting('gemini_model') ?: DEFAULT_MODEL;
}

function client_ip(): string {
    if (TRUST_PROXY) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $h) {
            if (!empty($_SERVER[$h])) {
                $ip = trim(explode(',', $_SERVER[$h])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? 'ukendt';
}

function user_agent(): string {
    return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
}

function norm_code(string $s): string {
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
}

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('monsterocr');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Strict',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function is_admin(): bool {
    start_session();
    return !empty($_SESSION['admin']);
}

function csrf(): string {
    start_session();
    return $_SESSION['csrf'];
}

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function json_out($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function log_event(string $kind, ?string $code, ?string $detail = null): void {
    db()->prepare('INSERT INTO log (t, ip, ua, code, kind, detail) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([time(), client_ip(), user_agent(), $code, $kind, $detail]);
}

function security_headers(): void {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
}
