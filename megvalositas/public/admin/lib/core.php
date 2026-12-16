<?php
// Admin felület: közös biztonsági mag.
// Rétegek: (1) a cPanel mappajelszava az /admin előtt (ADMIN.md), (2) opcionális IP-szűrés,
// (3) saját belépés: jelszó (argon2id) + Google Authenticator kód (TOTP), (4) szigorú munkamenet
// (__Host- süti, Secure, HttpOnly, SameSite=Strict, tétlenségi és abszolút lejárat),
// (5) CSRF-token + Origin-ellenőrzés minden módosító kérésnél, (6) zárolás hibás próbálkozásnál,
// (7) változásnapló, (8) szigorú fejlécek (CSP: JavaScript egyáltalán nem fut az adminban).
// Minden adat a webgyökéren KÍVÜL van: <home>/debaru-data/admin/ (600/700 jogosultság).
declare(strict_types=1);

require_once __DIR__ . '/../../api/lib/common.php'; // load_config, data_dir, client_ip, jobs_file
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/../../api/lib/db.php'; // adatbázis (PDO), állások tárolása
require_once __DIR__ . '/audit_events.php'; // naplóesemény-típusok
require_once __DIR__ . '/rbac.php';  // szerepkörök, jogosultságok

date_default_timezone_set('Europe/Budapest');

const ADMIN_ISSUER = 'Debaru admin';
const ADMIN_PW_MIN = 12;
// Tiltott részletek a jelszóban (kisbetűsen vizsgálva). A szabály szövege a views.php pw_rules()-ban.
const ADMIN_PW_BANNED = ['debaru', 'jelszo', 'jelszó', 'password', '123456', 'qwertz', 'qwerty'];
const ADMIN_TOTP_WINDOW = 300;   // a jelszó után ennyi mp van a kód beírására
const ADMIN_SUDO = 600;          // érzékeny műveletekhez ennyi mpen belüli friss kód kell
const ADMIN_INVITE_TTL = 72 * 3600;

// ---------------------------------------------------------------------------
// Konfiguráció, könyvtárak

function admin_cfg(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = load_config();
    }
    return $cfg;
}

function admin_dev(): bool
{
    return !empty(admin_cfg()['admin_dev']);
}

function admin_dir(string $sub = ''): string
{
    $dir = data_dir(admin_cfg()) . '/admin' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

// 32 bájtos titkos kulcs a configból (TOTP-titkok titkosítása, kódok és meghívók HMAC-je).
function admin_key(): string
{
    $k = base64_decode((string) (admin_cfg()['admin_key'] ?? ''), true);
    if (!is_string($k) || strlen($k) !== 32) {
        error_log('debaru admin: hiányzik vagy hibás az admin_key a configban');
        admin_halt(500, 'Az admin felület nincs beállítva.');
    }
    return $k;
}

function admin_hmac(string $v): string
{
    return hash_hmac('sha256', $v, admin_key());
}

function admin_encrypt(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', admin_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) {
        admin_halt(500, 'Titkosítási hiba.');
    }
    return base64_encode($iv . $tag . $ct);
}

function admin_decrypt(string $enc): ?string
{
    $raw = base64_decode($enc, true);
    if (!is_string($raw) || strlen($raw) < 29) {
        return null;
    }
    $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', admin_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $p === false ? null : $p;
}

// ---------------------------------------------------------------------------
// Fájlok: zárolt olvasás-módosítás-írás, atomikus csere

function admin_atomic_write(string $path, string $content): void
{
    $tmp = dirname($path) . '/.' . basename($path) . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $fh = fopen($tmp, 'x');
    if (!$fh) {
        admin_halt(500, 'A mentés nem sikerült (írás).');
    }
    chmod($tmp, 0600);
    fwrite($fh, $content);
    fflush($fh);
    fclose($fh);
    if (!rename($tmp, $path)) {
        @unlink($tmp);
        admin_halt(500, 'A mentés nem sikerült (csere).');
    }
}

// Zárolt JSON-módosítás: $fn megkapja az adatot, és visszaadja az újat (vagy null: nincs írás).
function admin_json_update(string $path, callable $fn, array $default = []): mixed
{
    $lock = fopen($path . '.lock', 'c');
    if (!$lock) {
        admin_halt(500, 'Zárolási hiba.');
    }
    @chmod($path . '.lock', 0600);
    flock($lock, LOCK_EX);
    try {
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : $default;
        if (!is_array($data)) {
            $data = $default;
        }
        $result = null;
        $new = $fn($data, $result);
        if (is_array($new)) {
            admin_atomic_write($path, json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        }
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function admin_json_read(string $path, array $default = []): array
{
    if (!is_file($path)) {
        return $default;
    }
    $d = json_decode((string) file_get_contents($path), true);
    return is_array($d) ? $d : $default;
}

// ---------------------------------------------------------------------------
// Válasz, fejlécek

function admin_headers(): void
{
    header_remove('X-Powered-By'); // ne derüljön ki a PHP-verzió
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin'); // kifelé semmit, befelé kell az Origin-ellenőrzéshez
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    if (!admin_dev()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function admin_halt(int $status, string $msg): never
{
    http_response_code($status);
    admin_headers();
    echo '<!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Debaru admin</title><link rel="stylesheet" href="admin.css"><main class="box narrow"><h1>Debaru admin</h1><p>'
        . e($msg) . '</p><p><a href="./">Vissza</a></p></main></html>';
    exit;
}

function admin_redirect(string $query = ''): never
{
    header('Location: ./' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
}

// ---------------------------------------------------------------------------
// Belépési feltételek: HTTPS, IP-szűrés

function admin_gate(): void
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    if (!$https && !admin_dev()) {
        admin_halt(403, 'Csak HTTPS-en érhető el.');
    }
    // Az admin ugyanazon a domainen van, mint a nyilvános oldal. Ha ott valaha szkript futna
    // (XSS, feltört külső szkript), az fetch()-csel a belépett admin nevében olvashatná és küldhetné
    // az admin oldalakat. A böngésző minden kérésnél megmondja, mi indította (Sec-Fetch-*):
    // az admin csak közvetlen oldalbetöltést fogad el, szkriptes kérést, iframe-et, objektumot nem.
    // (Ablakból nyitva a Cross-Origin-Opener-Policy választja le; régi böngésző nem küldi a fejlécet.)
    $mode = $_SERVER['HTTP_SEC_FETCH_MODE'] ?? null;
    $dest = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? null;
    if (($mode !== null && $mode !== 'navigate') || ($dest !== null && $dest !== 'document')) {
        admin_halt(403, 'Ez a cím csak közvetlenül, böngészőből nyitható meg.');
    }
    $allow = admin_cfg()['admin_allowed_ips'] ?? [];
    if (is_array($allow) && $allow !== [] && !in_array(client_ip(), $allow, true)) {
        admin_audit('ip_blocked', null, []);
        admin_halt(403, 'Erről a címről az admin felület nem érhető el.');
    }
}

// ---------------------------------------------------------------------------
// Munkamenet

// Munkamenet-fájl csak akkor jön létre, ha kell (sikeres jelszó után). A névtelen látogató (belépő
// oldal, meghívó) nem kap munkamenetet: így tömeges kérésekkel sem lehet a tárhely fájlkeretét
// session-fájlokkal megtölteni. A névtelen űrlapok CSRF-tokenje aláírt, időbélyeges (állapot nélkül
// ellenőrizhető); emellett minden POST-nál kötelező a saját Origin.
function admin_session_start(): void
{
    $dev = admin_dev();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '50');
    ini_set('session.gc_maxlifetime', (string) (int) (admin_cfg()['admin_max'] ?? 28800));
    session_save_path(admin_dir('sessions'));
    session_name($dev ? 'debaru_admin' : '__Host-debaru_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !$dev, 'httponly' => true, 'samesite' => 'Strict']);

    $now = time();
    $ua = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $id = $_COOKIE[session_name()] ?? null;
    $exists = is_string($id) && preg_match('/^[A-Za-z0-9,-]{22,256}$/D', $id) === 1 && is_file(session_save_path() . '/sess_' . $id);
    if (!$exists) {
        if ($id !== null) { // lejárt / ismeretlen azonosító: a süti törlése, új fájl nem jön létre
            setcookie(session_name(), '', ['expires' => 1, 'path' => '/', 'secure' => !$dev, 'httponly' => true, 'samesite' => 'Strict']);
        }
        $_SESSION = ['created' => $now, 'last' => $now, 'ua' => $ua, 'csrf' => admin_anon_csrf()];
        return;
    }
    session_start();

    $s = &$_SESSION;
    $idle = (int) (admin_cfg()['admin_idle'] ?? 900);
    $max = (int) (admin_cfg()['admin_max'] ?? 28800);
    $expired = isset($s['created']) && (($now - (int) $s['created']) > $max || ($now - (int) ($s['last'] ?? 0)) > $idle);
    if ((isset($s['ua']) && !hash_equals($s['ua'], $ua)) || $expired) {
        if (!empty($s['uid'])) {
            admin_audit($expired ? 'session_expired' : 'session_ua_mismatch', (string) $s['uid'], []);
        }
        admin_session_reset();
    }
    $s['created'] ??= $now;
    $s['last'] = $now;
    $s['ua'] = $ua;
    $s['csrf'] ??= bin2hex(random_bytes(32));
}

// Valódi munkamenet indítása (ha még nincs): a memóriában lévő adatok átkerülnek bele.
function admin_session_ensure(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $keep = $_SESSION ?? [];
    session_start();
    $_SESSION = $keep;
}

// Névtelen űrlap CSRF-tokenje: „a.<időbélyeg>.<aláírás>”, 2 óráig érvényes, a böngészőhöz kötve.
function admin_anon_csrf(?int $ts = null): string
{
    $ts ??= time();
    return 'a.' . $ts . '.' . admin_hmac('anon-csrf:' . $ts . '|' . hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')));
}

function admin_anon_csrf_ok(string $tok): bool
{
    if (!preg_match('/^a\.(\d{10})\.[a-f0-9]{64}$/D', $tok, $m)) {
        return false;
    }
    $ts = (int) $m[1];
    return $ts <= time() + 60 && $ts > time() - 7200 && hash_equals(admin_anon_csrf($ts), $tok);
}

function admin_session_reset(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) { // nincs munkamenet: csak a memóriában
        $_SESSION = ['created' => time(), 'csrf' => admin_anon_csrf()];
        return;
    }
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['created'] = time();
}

// Bejelentkezett, teljesen hitelesített felhasználó (vagy null). Letiltott fióknál vagy
// "kijelentkeztetés mindenhonnan" után (epoch) a munkamenet érvénytelen.
function admin_user(): ?array
{
    if (($_SESSION['stage'] ?? '') !== 'full' || empty($_SESSION['uid'])) {
        return null;
    }
    $u = admin_find_user((string) $_SESSION['uid']);
    if (!$u || !empty($u['disabled']) || (int) ($u['epoch'] ?? 0) !== (int) ($_SESSION['epoch'] ?? -1)) {
        admin_session_reset();
        return null;
    }
    return $u;
}

function admin_csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf'] ?? '') . '">';
}

// Minden POST: saját oldalról jött (Origin/Referer) és érvényes CSRF-token.
// $soft: lejárt munkamenetnél (pl. 15 percig nyitva hagyott belépő oldal) nem hibaoldal jön,
// hanem false, és a hívó újra megmutatja az űrlapot. Semmit nem ír, ha false.
function admin_require_post(bool $soft = false): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        admin_halt(405, 'Hibás kérés.');
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $src = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
    $srcHost = $src !== '' ? strtolower((string) parse_url($src, PHP_URL_HOST) . (parse_url($src, PHP_URL_PORT) ? ':' . parse_url($src, PHP_URL_PORT) : '')) : '';
    if ($srcHost === '' || $srcHost !== $host) {
        admin_audit('csrf_origin', $_SESSION['uid'] ?? null, ['origin' => mb_substr($src, 0, 120)]);
        admin_halt(403, 'A kérés nem ebből a felületről jött.');
    }
    $tok = admin_post_str('csrf');
    $valid = session_status() === PHP_SESSION_ACTIVE
        ? !empty($_SESSION['csrf']) && hash_equals((string) $_SESSION['csrf'], $tok)
        : admin_anon_csrf_ok($tok);
    if (!$valid) {
        admin_audit('csrf_token', $_SESSION['uid'] ?? null, []);
        if ($soft) {
            return false;
        }
        admin_halt(403, 'Lejárt vagy hibás űrlap. Töltsd be újra az oldalt.');
    }
    return true;
}

// ---------------------------------------------------------------------------
// Zárolás hibás próbálkozásoknál
//
// A zárolás maga is fegyver lehet: ha egy kitalált admin címre bárki 5 rossz jelszót küldhetne
// és ezzel kizárhatná a valódi admint, a védelem a támadót segítené. Ezért:
// - fiókonként a hálózattal együtt számolunk (IPv4 /24, IPv6 /48): más hálózatról jövő hibák
//   nem zárják ki az admint, csak az adott hálózatot;
// - egy fiókra összesen (bármely hálózatról) nagyobb a keret (elosztott próbálgatás ellen);
// - a korábban sikeresen belépett, megbízható eszköz (aláírt süti) saját keretet kap: őt az
//   idegen hibák egyáltalán nem érintik;
// - a globális számláló nem tilt (az mindenkit kizárna), hanem riaszt;
// - a belépett admin saját kódellenőrzése (sudo, jelszócsere) külön keret, idegen nem töltheti.
// Az üzenet minden esetben azonos, létező és nem létező címnél is (nem derül ki, ki admin).

const THROTTLE_RULES = [
    'ip' => [900, 10],      // 15 perc alatt 10 hiba egy IP-ről
    'user' => [900, 5],     // 15 perc alatt 5 hiba egy fiókra egy hálózatból
    'acct' => [3600, 30],   // óránként 30 hiba egy fiókra összesen
    'dev' => [900, 5],      // megbízható eszköz + fiók
    'sudo' => [900, 5],     // belépett munkamenet kódellenőrzése
    'global' => null,       // csak számol: óránként THROTTLE_ALERT felett riasztás
];
const THROTTLE_ALERT = 60;
const ADMIN_DEVICE_TTL = 90 * 86400;

function admin_device_cookie(): string
{
    return admin_dev() ? 'debaru_admin_dev' : '__Host-debaru_admin_dev';
}

// Megbízható eszköz: sikeres teljes belépés után aláírt süti (fiókhoz és a fiók epoch-jához kötve:
// jelszócsere, „kijelentkezés mindenhonnan”, letiltás, új meghívó után érvényét veszti).
function admin_device_sign(string $id, int $exp, string $username, int $epoch): string
{
    return admin_hmac('device:' . $id . '|' . $exp . '|' . strtolower($username) . '|' . $epoch);
}

function admin_device_set(array $u): void
{
    $id = bin2hex(random_bytes(16));
    $exp = time() + ADMIN_DEVICE_TTL;
    $val = $id . '.' . $exp . '.' . admin_device_sign($id, $exp, (string) $u['username'], (int) ($u['epoch'] ?? 0));
    setcookie(admin_device_cookie(), $val, ['expires' => $exp, 'path' => '/', 'secure' => !admin_dev(), 'httponly' => true, 'samesite' => 'Strict']);
}

// A süti eszköz-azonosítója, ha érvényes erre a fiókra; különben null.
function admin_device_id(?string $username): ?string
{
    $raw = $_COOKIE[admin_device_cookie()] ?? null;
    if (!is_string($raw) || $username === null || $username === '' || !preg_match('/^([a-f0-9]{32})\.(\d{10})\.([a-f0-9]{64})$/D', $raw, $m)) {
        return null;
    }
    $u = admin_find_user($username);
    if (!$u || !empty($u['disabled']) || (int) $m[2] < time()) {
        return null;
    }
    return hash_equals(admin_device_sign($m[1], (int) $m[2], (string) $u['username'], (int) ($u['epoch'] ?? 0)), $m[3]) ? $m[1] : null;
}

// Hálózat (IPv4 /24, IPv6 /48) a fiókonkénti kerethez.
function admin_net_key(): string
{
    return rate_net_key();
}

// $kind: 'login' (jelszó és belépési kód), 'enroll' (meghívó), 'sudo' (belépett admin kódja).
function admin_throttle_keys(?string $username, string $kind = 'login'): array
{
    $user = strtolower((string) $username);
    if ($kind === 'sudo') {
        return ['sudo:' . admin_hmac($user)];
    }
    if ($kind === 'enroll' || $user === '') {
        return ['ip:' . admin_hmac(rate_client_key()), 'global'];
    }
    $dev = admin_device_id($user);
    if ($dev !== null) {
        return ['dev:' . admin_hmac($user . '|' . $dev), 'global'];
    }
    return ['ip:' . admin_hmac(rate_client_key()), 'user:' . admin_hmac($user . '|' . admin_net_key()), 'acct:' . admin_hmac($user), 'global'];
}

// Ellenőrzés és helyfoglalás EGY zárolt lépésben (párhuzamos kérésekkel sem lehet több próbát
// kicsikarni, mint a keret). Ha nincs zárolva, a próbálkozás előre „hibának” számít; a kérés végén
// automatikusan visszaadjuk, hacsak közben admin_throttle_fail() meg nem erősítette.
// Visszaad: true = zárolva (ilyenkor nem foglal).
function admin_throttled(?string $username, string $kind = 'login'): bool
{
    $keys = admin_throttle_keys($username, $kind);
    $ids = db_locked('throttle', function () use ($keys) {
        $now = time();
        db_q('DELETE FROM admin_throttle_hits WHERE hit_at < ?', [gmdate('Y-m-d H:i:s', $now - 3600)]); // 1 óránál régebbi
        foreach ($keys as $k) {
            $rule = THROTTLE_RULES[explode(':', $k)[0]];
            if ($rule !== null && (int) db_q('SELECT COUNT(*) FROM admin_throttle_hits WHERE bucket = ? AND hit_at > ?',
                [$k, gmdate('Y-m-d H:i:s', $now - $rule[0])])->fetchColumn() >= $rule[1]) {
                return null; // zárolva, nincs foglalás
            }
        }
        return admin_throttle_add($keys);
    });
    if ($ids === null) {
        admin_flood_check(true); // a zárolt kísérlet is számít a riasztásba
        return true;
    }
    $GLOBALS['admin_throttle_hold'] = ['ids' => $ids, 'failed' => false];
    register_shutdown_function('admin_throttle_release');
    return false;
}

// Próbálkozás rögzítése a megadott keretekben; visszaadja a sorok azonosítóit.
function admin_throttle_add(array $keys): array
{
    $ids = [];
    $now = db_now();
    foreach ($keys as $k) {
        db_q('INSERT INTO admin_throttle_hits (bucket, hit_at) VALUES (?, ?)', [$k, $now]);
        $ids[] = (int) db()->lastInsertId();
    }
    return $ids;
}

// A kérés végén: ha nem lett hiba, a lefoglalt próbálkozás visszajár.
function admin_throttle_release(): void
{
    $hold = $GLOBALS['admin_throttle_hold'] ?? null;
    unset($GLOBALS['admin_throttle_hold']);
    if (!$hold || $hold['failed'] || !$hold['ids']) {
        return;
    }
    db_q('DELETE FROM admin_throttle_hits WHERE id IN (' . implode(',', array_map('intval', $hold['ids'])) . ')');
}

// Riasztás, ha az összes sikertelen vagy zárolt próbálkozás óránként THROTTLE_ALERT fölé megy
// (napló + levél a működő adminoknak, 6 óránként legfeljebb egyszer). $record: a zárolt kísérletet
// is beszámítjuk (a hibás próbálkozást az admin_throttled már rögzítette).
function admin_flood_check(bool $record): void
{
    $alert = db_locked('throttle', function () use ($record) {
        $now = time();
        if ($record) {
            admin_throttle_add(['global']);
        }
        $recent = (int) db_q("SELECT COUNT(*) FROM admin_throttle_hits WHERE bucket = 'global' AND hit_at > ?", [gmdate('Y-m-d H:i:s', $now - 3600)])->fetchColumn();
        if ($recent >= THROTTLE_ALERT && (int) (db_state_get('flood_alert_at') ?? 0) < $now - 6 * 3600) {
            db_state_set('flood_alert_at', (string) $now);
            return $recent;
        }
        return 0;
    });
    if ($alert) {
        admin_audit('login_flood', null, ['hibak_1_ora' => $alert]);
        admin_notify_admins('Sok sikertelen belépési kísérlet a Debaru adminban',
            'Az elmúlt egy órában ' . $alert . " sikertelen vagy zárolt belépési, illetve kódellenőrzési kísérlet volt az admin felületen.\n\n"
            . "A fiókok zárolása hálózatonként történik, a megbízható (korábban használt) eszközödről továbbra is be tudsz lépni.\n"
            . 'Részletek: admin felület > Napló. Ha a támadás folytatódik, érdemes az admin_allowed_ips beállítással IP-címre szűkíteni (ADMIN.md).');
    }
}

// Sikertelen próbálkozás: a foglalás megmarad (hibaként számít), plusz lassítás és riasztás-ellenőrzés.
function admin_throttle_fail(?string $username, string $kind = 'login'): void
{
    if (isset($GLOBALS['admin_throttle_hold'])) {
        $GLOBALS['admin_throttle_hold']['failed'] = true;
    } else { // előzetes admin_throttled() nélkül hívták: rögzítjük most
        $keys = admin_throttle_keys($username, $kind);
        db_locked('throttle', fn () => admin_throttle_add($keys));
    }
    admin_flood_check(false);
    usleep(random_int(400000, 900000)); // lassítás
}

// ---------------------------------------------------------------------------
// Napló (admin_audit_log tábla, csak bővíthető, láncolt HMAC-ujjlenyomattal)

// Hitelesítés nélkül, tömegesen kiváltható események: IP-nként óránként legfeljebb 10, összesen
// 300 kerül a naplóba (a többit eldobjuk), hogy egy támadó ne tölthesse meg az adatbázist.
// Az ismeretlen fiókra irányuló hibás belépés és a hamis meghívó is ilyen (létező fiók hibája
// mindig bekerül: azt a fiókonkénti zárolás amúgy is korlátozza).
const AUDIT_NOISY = ['csrf_origin', 'csrf_token', 'ip_blocked', 'login_locked'];
const AUDIT_NOISY_ANON = ['login_fail', 'enroll_fail'];
const AUDIT_CHAIN_GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

// IP-cím az INET6 oszlopba (IPv4: ::ffff:a.b.c.d), érvénytelennél null.
function db_ip(string $ip): ?string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return '::ffff:' . $ip;
    }
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? (string) inet_ntop((string) inet_pton($ip)) : null;
}

// Megjelenítéshez: az IPv4-et a megszokott alakban.
function ip_show(?string $ip): string
{
    return preg_replace('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/iD', '$1', (string) $ip) ?? '';
}

function admin_request_id(): string
{
    static $id = null;
    return $id ??= bin2hex(random_bytes(8));
}

function admin_audit_allowed(string $action, ?string $user): bool
{
    if (!in_array($action, AUDIT_NOISY, true) && !(in_array($action, AUDIT_NOISY_ANON, true) && $user === null)) {
        return true;
    }
    $noisy = "(action IN ('" . implode("','", AUDIT_NOISY) . "') OR (action IN ('" . implode("','", AUDIT_NOISY_ANON) . "') AND actor_email IS NULL))";
    $since = gmdate('Y-m-d H:i:s', time() - 3600);
    $r = db_q("SELECT COUNT(*) AS total, COALESCE(SUM(ip <=> ?), 0) AS per_ip FROM admin_audit_log WHERE occurred_at > ? AND $noisy",
        [db_ip(client_ip()), $since])->fetch();
    if ($action === 'login_locked' && $user !== null) {
        // létező fiók elleni támadás: a közös óránkénti keret (amit sok IP-ről el lehet használni)
        // nem nyomhatja el, csak az IP-címenkénti
        return (int) $r['per_ip'] < 10;
    }
    return (int) $r['per_ip'] < 10 && (int) $r['total'] < 300;
}

// A lánc egy eleme: az előző ujjlenyomat és a sor adatai, a szerverkulccsal aláírva.
function admin_audit_chain(string $prev, array $row): string
{
    $fields = [$row['occurred_at'], $row['action'], $row['actor_email'], $row['subject_email'], $row['job_ref'], $row['ip'], $row['user_agent'],
        $row['request_id'], $row['detail']];
    return admin_hmac('audit:' . $prev . '|' . json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function admin_audit(string $action, ?string $user, array $detail): void
{
    try {
        if (!admin_audit_allowed($action, $user)) {
            return;
        }
        if (!isset(AUDIT_EVENTS[$action])) { // ismeretlen eseménytípus: felvesszük, ne vesszen el
            db_q("INSERT IGNORE INTO admin_audit_actions (action, category, severity, label) VALUES (?, 'egyeb', 'info', ?)", [$action, $action]);
        }
        $email = fn ($v) => is_string($v) && admin_valid_address(strtolower($v)) ? strtolower($v) : null;
        $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $row = [
            'occurred_at' => db_now(),
            'action' => $action,
            'actor_email' => $user !== null ? mb_substr(strtolower($user), 0, 80) : null,
            'subject_email' => $email($detail['kit'] ?? null) ?? $email($detail['uj'] ?? null),
            'job_ref' => is_scalar($detail['allas'] ?? null) ? mb_substr((string) $detail['allas'], 0, 90) : null,
            'ip' => db_ip(client_ip()),
            'user_agent' => $ua !== '' ? $ua : null,
            'request_id' => admin_request_id(),
            'detail' => $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ];
        db_locked('audit', function () use ($row, $ua) {
            // a sor és a láncvég együtt íródik (félbeszakadt kérés ne hagyjon hamis „hiányzó vég” riasztást)
            $write = function () use ($row, $ua) {
                $prev = db_state_get('audit_chain_tip') ?? AUDIT_CHAIN_GENESIS;
                $hash = admin_audit_chain($prev, $row);
                $uid = $row['actor_email'] !== null ? db_q('SELECT id FROM admin_users WHERE email = ?', [$row['actor_email']])->fetchColumn() : false;
                db_q('INSERT INTO admin_audit_log (occurred_at, action, actor_user_id, actor_email, subject_email, job_ref, ip, user_agent, device, request_id, detail, chain_hash)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$row['occurred_at'], $row['action'], $uid === false ? null : (int) $uid, $row['actor_email'],
                    $row['subject_email'], $row['job_ref'], $row['ip'], $row['user_agent'], $ua !== '' ? admin_ua_device($ua) : null, $row['request_id'], $row['detail'], $hash]);
                $id = (int) db()->lastInsertId();
                db_state_set('audit_chain_tip', $hash);
                return [$id, $hash];
            };
            [$id, $hash] = db()->inTransaction() ? $write() : db_tx($write);
            admin_audit_anchor_append($id, $hash);
        });
        if (random_int(1, 200) === 1) { // megőrzési időn túli sorok törlése (ritkán, mellékesen)
            db_q('DELETE FROM admin_audit_log WHERE occurred_at < ?', [gmdate('Y-m-d H:i:s', time() - (AUDIT_RETENTION_DAYS + 1) * 86400)]);
        }
    } catch (Throwable $e) {
        error_log('debaru admin: a naplóírás nem sikerült (' . $action . '): ' . $e->getMessage());
    }
}

// Külső horgony: minden naplósor azonosítója és lenyomata egy csak bővíthető fájlba is bekerül
// (webgyökéren kívül, az adatbázistól függetlenül). Aki csak az adatbázishoz fér hozzá (phpMyAdmin,
// ellopott DB-jelszó), az a napló végét törölheti és a láncvéget átírhatja, de a fájlt nem:
// az ellenőrzés így a levágott véget és a kitörölt sorokat is észreveszi.
function admin_audit_anchor_file(): string
{
    return admin_dir('') . '/audit-anchor.log';
}

function admin_audit_anchor_append(int $id, string $hash): void
{
    if ($id <= 0 || @file_put_contents(admin_audit_anchor_file(), $id . "\t" . $hash . "\t" . time() . "\n", FILE_APPEND | LOCK_EX) === false) {
        error_log('debaru admin: a napló külső horgonya nem írható (' . admin_audit_anchor_file() . ')');
    }
}

// A horgonyfájl utolsó $n bejegyzése [id => [hash, időbélyeg]] (a fájl végéből olvasva).
function admin_audit_anchor_tail(int $n): array
{
    $f = admin_audit_anchor_file();
    $size = @filesize($f);
    if (!$size) {
        return [];
    }
    $h = @fopen($f, 'rb');
    if (!$h) {
        return [];
    }
    $len = min($size, $n * 90 + 90);
    fseek($h, -$len, SEEK_END);
    $lines = explode("\n", (string) fread($h, $len));
    fclose($h);
    if ($len < $size) {
        array_shift($lines); // csonka első sor
    }
    $out = [];
    foreach (array_slice(array_filter($lines), -$n) as $l) {
        if (preg_match('/^(\d+)\t([a-f0-9]{64})\t(\d+)$/D', $l, $m)) {
            $out[(int) $m[1]] = [$m[2], (int) $m[3]];
        }
    }
    return $out;
}

// A lánc ellenőrzése a legutóbbi $limit soron (vagy mindenen, ha 0). Visszaad: null (ép) vagy
// az első hibás sor azonosítója és oka.
function admin_audit_verify(int $limit = 2000): ?array
{
    $rows = $limit > 0
        ? array_reverse(db_q('SELECT * FROM admin_audit_log ORDER BY id DESC LIMIT ' . ($limit + 1))->fetchAll())
        : db_q('SELECT * FROM admin_audit_log ORDER BY id')->fetchAll();
    if (!$rows) {
        return null;
    }
    $partial = $limit > 0 && count($rows) > $limit;
    $prev = $partial ? (string) array_shift($rows)['chain_hash'] : null;
    foreach ($rows as $r) {
        if ($prev === null) { // a legelső (vagy a megőrzés miatt legrégebbi megmaradt) sor: a láncot innen kezdjük
            $prev = (int) $r['id'] === 1 ? AUDIT_CHAIN_GENESIS : null;
            if ($prev === null) {
                $prev = (string) $r['chain_hash'];
                continue;
            }
        }
        $r['occurred_at'] = substr((string) $r['occurred_at'], 0, 23);
        if (!hash_equals(admin_audit_chain($prev, $r), (string) $r['chain_hash'])) {
            return ['id' => (int) $r['id'], 'why' => 'a sor tartalma vagy az előtte lévő sor megváltozott, illetve törlődött'];
        }
        $prev = (string) $r['chain_hash'];
    }
    $tip = db_state_get('audit_chain_tip');
    if ($tip !== null && !hash_equals($tip, $prev)) {
        return ['id' => (int) end($rows)['id'], 'why' => 'a napló vége hiányzik (az utolsó sorok törlődtek)'];
    }
    // külső horgony: minden horgonyzott sor megvan-e, változatlan lenyomattal (a megőrzési időn
    // túli, szabályosan törölt legrégebbi sorok kivételével)
    $anchors = admin_audit_anchor_tail($limit > 0 ? $limit : 100000);
    if ($anchors) {
        $min = (int) db_q('SELECT COALESCE(MIN(id), 0) FROM admin_audit_log')->fetchColumn();
        $keepFrom = time() - AUDIT_RETENTION_DAYS * 86400; // ennél újabb sort a megőrzés sem törölhetett
        $ids = array_keys(array_filter($anchors, fn ($a, $id) => $id >= $min || $a[1] > $keepFrom, ARRAY_FILTER_USE_BOTH));
        $have = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (db_q('SELECT id, chain_hash FROM admin_audit_log WHERE id IN (' . implode(',', array_map('intval', $chunk)) . ')') as $r) {
                $have[(int) $r['id']] = (string) $r['chain_hash'];
            }
        }
        foreach ($ids as $id) {
            if (!isset($have[$id])) {
                return ['id' => $id, 'why' => 'a külső horgony szerint ez a sor létezett, de az adatbázisból törölték'];
            }
            if (!hash_equals($anchors[$id][0], $have[$id])) {
                return ['id' => $id, 'why' => 'a sor lenyomata eltér a külső horgonyban rögzítettől (a láncot újraszámolták)'];
            }
        }
    }
    return null;
}

// Napló lekérdezése szűréssel és lapozással, a legújabb elöl (a szűrés az adatbázisban fut,
// indexekkel). $f: audit_filters() kimenete. Visszaad: [sorok, találatok száma].
function admin_audit_query(array $f, int $page, int $per): array
{
    $w = [];
    $p = [];
    $tz = new DateTimeZone('Europe/Budapest');
    $utc = fn (string $local) => (new DateTimeImmutable($local, $tz))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    if ($f['d1'] !== '') {
        $w[] = 'l.occurred_at >= ?';
        $p[] = $utc($f['d1'] . ' 00:00:00');
    }
    if ($f['d2'] !== '') {
        $w[] = 'l.occurred_at < ?';
        $p[] = $utc($f['d2'] . ' 00:00:00 +1 day');
    }
    if ($f['u'] === '-') {
        $w[] = 'l.actor_email IS NULL';
    } elseif ($f['u'] !== '') {
        $w[] = '(l.actor_email = ? OR l.subject_email = ?)';
        array_push($p, $f['u'], $f['u']);
    }
    if ($f['ev'] === 'warn') {
        $w[] = "a.severity = 'warning'";
    } elseif ($f['ev'] !== '') {
        $w[] = 'l.action = ?';
        $p[] = $f['ev'];
    }
    if (($f['cat'] ?? '') !== '') {
        $w[] = 'a.category = ?';
        $p[] = $f['cat'];
    }
    if ($f['ip'] !== '') {
        $w[] = 'CAST(l.ip AS CHAR) LIKE ?';
        $p[] = '%' . addcslashes($f['ip'], '%_\\') . '%';
    }
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $w[] = '(a.label LIKE ? OR l.actor_email LIKE ? OR l.subject_email LIKE ? OR l.job_ref LIKE ? OR l.detail LIKE ?)';
        array_push($p, $like, $like, $like, $like, $like);
    }
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    $from = 'FROM admin_audit_log l JOIN admin_audit_actions a ON a.action = l.action ' . $where;
    $total = (int) db_q("SELECT COUNT(*) $from", $p)->fetchColumn();
    $rows = [];
    $st = db_q("SELECT l.*, a.label, a.severity, a.category $from ORDER BY l.id DESC LIMIT " . (int) $per . ' OFFSET ' . (int) (($page - 1) * $per), $p);
    foreach ($st as $r) {
        $t = (new DateTimeImmutable((string) $r['occurred_at'], new DateTimeZone('UTC')))->setTimezone($tz);
        $rows[] = ['id' => (int) $r['id'], 't' => $t->format('Y-m-d H:i:s'), 'user' => $r['actor_email'], 'subject' => $r['subject_email'],
            'ip' => ip_show($r['ip']), 'ua' => (string) $r['user_agent'], 'device' => (string) $r['device'], 'action' => $r['action'],
            'label' => $r['label'], 'warn' => $r['severity'] === 'warning', 'request' => $r['request_id'],
            'detail' => $r['detail'] !== null ? (json_decode((string) $r['detail'], true) ?: []) : []];
    }
    return [$rows, $total];
}

// ---------------------------------------------------------------------------
// Felhasználók (admin_users + admin_recovery_codes táblák). A program a fiókokat tömbként
// kezeli (username, name, role, pw, totp, totp_step, recovery[], epoch, disabled, external,
// invite{hash, expires}, created, created_by, last_login, last_ip); a leképezés itt van.

function admin_user_from_row(array $r, array $codes): array
{
    $ts = fn ($v) => $v === null ? null : (int) strtotime($v . ' UTC');
    return [
        'id' => (int) $r['id'], 'username' => $r['email'], 'name' => $r['name'], 'role' => $r['role_key'],
        'pw' => $r['password_hash'], 'totp' => $r['totp_secret_enc'], 'totp_step' => (int) $r['totp_last_step'],
        'recovery' => $codes, 'epoch' => (int) $r['session_epoch'], 'disabled' => (bool) $r['is_disabled'], 'external' => (bool) $r['is_external'],
        'invite' => $r['invite_hash'] !== null ? ['hash' => $r['invite_hash'], 'expires' => $ts($r['invite_expires_at'])] : null,
        'created' => $r['created_at'] !== null ? date('c', $ts($r['created_at'])) : null, 'created_by' => $r['created_by'],
        'last_login' => $ts($r['last_login_at']), 'last_ip' => $r['last_login_ip'] !== null ? ip_show($r['last_login_ip']) : null,
    ];
}

function admin_users_load(bool $forUpdate = false): array
{
    $codes = [];
    foreach (db_q('SELECT user_id, code_hash FROM admin_recovery_codes' . ($forUpdate ? ' FOR UPDATE' : '')) as $c) {
        $codes[(int) $c['user_id']][] = $c['code_hash'];
    }
    $out = [];
    foreach (db_q('SELECT * FROM admin_users ORDER BY id' . ($forUpdate ? ' FOR UPDATE' : '')) as $r) {
        $out[] = admin_user_from_row($r, $codes[(int) $r['id']] ?? []);
    }
    return $out;
}

function admin_users(): array
{
    return admin_users_load();
}

function admin_find_user(string $username): ?array
{
    $r = db_q('SELECT * FROM admin_users WHERE email = ?', [strtolower($username)])->fetch();
    if (!$r) {
        return null;
    }
    $codes = db_q('SELECT code_hash FROM admin_recovery_codes WHERE user_id = ?', [(int) $r['id']])->fetchAll(PDO::FETCH_COLUMN);
    return admin_user_from_row($r, $codes);
}

// Fiókok zárolt módosítása egy tranzakcióban. $fn(array ['users' => [...]], &$result): az új
// adat (vagy null: nincs írás). Visszaadja a $result értékét.
function admin_users_update(callable $fn): mixed
{
    return db_locked('users', fn () => db_tx(function () use ($fn) {
        $old = admin_users_load(true);
        $result = null;
        $new = $fn(['users' => $old], $result);
        if (is_array($new)) {
            admin_users_store($old, is_array($new['users'] ?? null) ? $new['users'] : []);
        }
        return $result;
    }));
}

// A régi és az új lista különbségének kiírása (új, módosult és törölt fiókok).
function admin_users_store(array $old, array $new): void
{
    $dt = fn ($ts) => $ts === null ? null : gmdate('Y-m-d H:i:s', (int) $ts);
    $byOld = [];
    foreach ($old as $u) {
        $byOld[strtolower((string) $u['username'])] = $u;
    }
    $seen = [];
    foreach ($new as $u) {
        $email = strtolower((string) $u['username']);
        $seen[$email] = true;
        $inv = is_array($u['invite'] ?? null) ? $u['invite'] : null;
        $cols = [
            'name' => (string) ($u['name'] ?? ''), 'role_key' => rbac_role_of($u), 'password_hash' => $u['pw'] ?? null, 'totp_secret_enc' => $u['totp'] ?? null,
            'totp_last_step' => (int) ($u['totp_step'] ?? 0), 'session_epoch' => (int) ($u['epoch'] ?? 0), 'is_disabled' => (int) !empty($u['disabled']),
            'is_external' => (int) !empty($u['external']), 'invite_hash' => $inv['hash'] ?? null, 'invite_expires_at' => $inv ? $dt($inv['expires'] ?? null) : null,
            'created_by' => $u['created_by'] ?? null, 'last_login_at' => $dt($u['last_login'] ?? null),
            'last_login_ip' => isset($u['last_ip']) && is_string($u['last_ip']) ? db_ip($u['last_ip']) : null,
        ];
        $prev = $byOld[$email] ?? null;
        if ($prev === null) {
            $cols['email'] = $email;
            $cols['created_at'] = isset($u['created']) && is_string($u['created']) ? gmdate('Y-m-d H:i:s', (int) strtotime($u['created'])) : gmdate('Y-m-d H:i:s');
            db_q('INSERT INTO admin_users (' . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($cols));
            $id = (int) db()->lastInsertId();
            $before = [];
        } else {
            $id = (int) $prev['id'];
            db_q('UPDATE admin_users SET ' . implode(' = ?, ', array_keys($cols)) . ' = ? WHERE id = ?', array_merge(array_values($cols), [$id]));
            $before = $prev['recovery'] ?? [];
        }
        $after = array_values(array_unique(array_map('strval', is_array($u['recovery'] ?? null) ? $u['recovery'] : [])));
        foreach (array_diff($before, $after) as $h) {
            db_q('DELETE FROM admin_recovery_codes WHERE user_id = ? AND code_hash = ?', [$id, $h]);
        }
        foreach (array_diff($after, $before) as $h) {
            db_q('INSERT INTO admin_recovery_codes (user_id, code_hash) VALUES (?, ?)', [$id, $h]);
        }
    }
    foreach ($byOld as $email => $u) {
        if (!isset($seen[$email])) {
            db_q('DELETE FROM admin_users WHERE id = ?', [(int) $u['id']]);
        }
    }
}

// Egy felhasználó módosítása zárolva. $fn(array $u): ?array (null: nincs változás).
function admin_update_user(string $username, callable $fn): bool
{
    return (bool) admin_users_update(function (array $data, &$ok) use ($username, $fn) {
        $ok = false;
        foreach ($data['users'] as $i => $u) {
            if (strtolower((string) $u['username']) === strtolower($username)) {
                $new = $fn($u);
                if (is_array($new)) {
                    $data['users'][$i] = $new;
                    $ok = true;
                    return $data;
                }
                return null;
            }
        }
        return null;
    });
}

// Böngésző és rendszer a naplózott User-Agentből (pl. „Chrome · macOS”), csak megjelenítéshez.
function admin_ua_device(string $ua): string
{
    if ($ua === '') {
        return '';
    }
    $browser = match (true) {
        str_contains($ua, 'Edg/') => 'Edge',
        str_contains($ua, 'OPR/') => 'Opera',
        str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
        str_contains($ua, 'Safari/') => 'Safari',
        str_starts_with($ua, 'curl/') => 'curl',
        default => '',
    };
    $os = match (true) {
        str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
        str_contains($ua, 'Android') => 'Android',
        str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
        str_contains($ua, 'Linux') => 'Linux',
        default => '',
    };
    return implode(' · ', array_filter([$browser, $os])) ?: 'ismeretlen eszköz';
}

// Egy POST-mező szövegként; tömböt vagy hiányzó mezőt üres szövegnek vesz (nincs PHP-figyelmeztetés).
function admin_post_str(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

// A fiók azonosítója a céges e-mail cím: csak @debaru.hu (configban: admin_email_domain).
function admin_email_domain(): string
{
    return strtolower((string) (admin_cfg()['admin_email_domain'] ?? 'debaru.hu'));
}

// Közös (csoport-) postafiókok: ezekhez több ember is hozzáfér, ezért admin fiók nem lehet rajtuk
// (a meghívó linkjét bárki aktiválhatná, aki a csoport leveleit olvassa). Bővíthető a configban:
// admin_blocked_locals => ['iroda', ...].
const ADMIN_GROUP_LOCALS = ['info', 'karrier', 'jobs', 'hr', 'office', 'iroda', 'support',
    'sales', 'ertekesites', 'marketing', 'noreply', 'no-reply', 'postmaster', 'abuse', 'webmaster', 'hostmaster', 'security', 'billing', 'szamlazas'];

function admin_is_group_address(string $u): bool
{
    $local = strtolower((string) strstr($u, '@', true));
    $local = explode('+', $local, 2)[0]; // karrier+valami@ is a karrier@ postafiókba érkezik
    $extra = admin_cfg()['admin_blocked_locals'] ?? [];
    $from = strtolower((string) strstr(mail_from(admin_cfg()), '@', true));
    return in_array($local, array_merge(ADMIN_GROUP_LOCALS, is_array($extra) ? array_map('strtolower', $extra) : [], [$from]), true)
        || in_array(strtolower($u), array_map('strtolower', [(string) (admin_cfg()['mail_to_jobs'] ?? ''), (string) (admin_cfg()['mail_to_contact'] ?? '')]), true);
}

// Ismeretlen fiókra tett belépési kísérlet a naplóba: a beírt szöveg csak akkor, ha e-mail címnek
// látszik (a cím mezőbe véletlenül beírt jelszó így nem marad meg 2 évig olvashatóan).
function admin_login_tried(string $typed): array
{
    if ($typed === '') {
        return [];
    }
    return admin_valid_address($typed) ? ['tried' => $typed] : ['tried_hossz' => mb_strlen($typed)];
}

// Formailag rendes (kisbetűs) e-mail cím.
function admin_valid_address(string $u): bool
{
    if (strlen($u) > 80 || str_contains($u, '..') || substr_count($u, '@') !== 1) {
        return false;
    }
    [$local, $dom] = explode('@', $u);
    return (bool) preg_match('/^[a-z0-9](?:[a-z0-9._+-]{0,62}[a-z0-9])?$/D', $local)
        && (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/D', $dom);
}

// Admin fiók címe lehet: @debaru.hu cím; a configban kivételként engedélyezett külső cím
// (admin_extra_emails); vagy parancssorból, külső címként (--external) létrehozott fiók. Ez utóbbi
// a fiók törlésével megszűnik, a felületről külső címre nem lehet meghívót küldeni.
function admin_valid_username(string $u): bool
{
    // „+címke” nem lehet: a karrier+x@ cím a közös postafiókba érkezne (a tiltás megkerülése), és
    // egy postafiókhoz így több fiók is tartozhatna
    if (!admin_valid_address($u) || str_contains($u, '+')) {
        return false;
    }
    if (str_ends_with($u, '@' . admin_email_domain())) {
        return true;
    }
    $extra = admin_cfg()['admin_extra_emails'] ?? [];
    if (is_array($extra) && in_array($u, array_map(fn ($x) => strtolower((string) $x), $extra), true)) {
        return true;
    }
    $x = admin_find_user($u);
    return $x !== null && !empty($x['external']);
}

// Visszaigazolás aktiváláskor: a fiók tulajdonosa és a meghívó admin is levelet kap.
function admin_notify_activation(array $u): void
{
    $when = date('Y.m.d. H:i') . ', IP-cím: ' . client_ip() . ', eszköz: ' . admin_ua_device((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    admin_mail((string) $u['username'], 'Aktiváltad a Debaru admin fiókodat',
        'Szia ' . ($u['name'] ?? '') . "!\n\nA Debaru admin fiókod (" . $u['username'] . ") beállítása megtörtént: " . $when . ".\n"
        . "Belépés: e-mail cím + jelszó + a Google Authenticator 6 jegyű kódja.\n\n"
        . 'Ha nem te voltál: azonnal szólj egy másik adminnak, aki letiltja a fiókot.');
    $by = (string) ($u['created_by'] ?? '');
    if ($by !== '' && $by !== $u['username'] && admin_valid_username($by)) {
        admin_mail($by, 'A meghívottad aktiválta a Debaru admin fiókját',
            ($u['name'] ?? '') . ' (' . $u['username'] . ') aktiválta az admin fiókját: ' . $when . ".\n\n"
            . 'Ha ez nem várt esemény, tiltsd le a fiókot (Felhasználók).');
    }
}

// Működő admin: nincs letiltva, és be is állította a fiókját (jelszó + 2FA).
function admin_is_active(array $u): bool
{
    return empty($u['disabled']) && !empty($u['pw']) && !empty($u['totp']);
}

// Hány működő admin marad, ha $without letiltódik / új meghívót kap.
function admin_active_count(?string $without = null): int
{
    $n = 0;
    foreach (admin_users() as $u) {
        if (is_array($u) && admin_is_active($u) && strtolower((string) $u['username']) !== strtolower((string) $without)) {
            $n++;
        }
    }
    return $n;
}

// Értesítés minden működő, a felhasználókat látó adminnak (a $skip címeket kivéve): fiókműveletekről (meghívás, letiltás,
// új meghívó) mindenki tud, így egy átvett fiókkal sem lehet csendben új admint felvenni vagy a
// többieket kizárni.
function admin_notify_admins(string $subject, string $body, array $skip = []): void
{
    $skip = array_map('strtolower', $skip);
    foreach (admin_users() as $u) {
        if (is_array($u) && admin_is_active($u) && admin_can($u, 'users.view') && !in_array(strtolower((string) $u['username']), $skip, true)) {
            admin_mail((string) $u['username'], $subject, $body);
        }
    }
}

// Ki, mikor, honnan (az értesítő levelekbe).
function admin_event_where(): string
{
    return 'Időpont: ' . date('Y.m.d. H:i') . "\nIP-cím: " . client_ip() . "\nEszköz: " . admin_ua_device((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

// Értesítő / meghívó levél a fiók saját (debarus) címére. Sikeres küldésnél true.
// Fejlesztéskor (dry_run) a levél .eml fájlba kerül a data_dir-be, nem megy ki.
// $known: a cím egy épp törölt fiókhoz tartozott (a törlés után már nem érvényes admin cím,
// de a törlésről még értesítjük).
function admin_mail(string $to, string $subject, string $body, bool $known = false): bool
{
    if (!($known ? admin_valid_address($to) : admin_valid_username($to)) || admin_is_group_address($to)) {
        return false;
    }
    $cfg = admin_cfg();
    $body .= "\n\n-- \nDebaru admin, automatikus értesítés. Erre a levélre nem kell válaszolni.\n";
    return send_mail($cfg, $to, mail_from($cfg), 'Debaru admin', $subject, $body, []);
}

function admin_hash_password(string $pw): string
{
    return password_hash($pw, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

// Álhash a nem létező / be nem fejezett fiókokhoz: ugyanazzal az algoritmussal készül, mint a valódi
// jelszavak, egyszer, és el van tárolva. Így az ismeretlen felhasználónál is pontosan EGY
// password_verify fut (nem hash + verify), a válaszidőből nem derül ki, létezik-e a fiók.
function admin_dummy_hash(): string
{
    $h = (string) (db_state_get('dummy_hash') ?? '');
    if ($h === '' || password_needs_rehash($h, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
        $h = admin_hash_password(bin2hex(random_bytes(16)));
        db_state_set('dummy_hash', $h);
    }
    return $h;
}

// Jelszószabály. Hibaüzenet vagy null.
function admin_password_problem(string $pw, string $username, string $name): ?string
{
    $len = mb_strlen($pw);
    if ($len < ADMIN_PW_MIN) {
        return 'A jelszó legalább ' . ADMIN_PW_MIN . ' karakter legyen (jelmondat is lehet, pl. négy szó).';
    }
    if ($len > 200) {
        return 'A jelszó legfeljebb 200 karakter lehet.';
    }
    if (count(array_unique(mb_str_split($pw))) < 6) {
        return 'A jelszó túl egyszerű (túl kevés különböző karakter).';
    }
    $low = mb_strtolower($pw);
    $own = [[mb_strtolower($username), 'az e-mail címed']];
    foreach (preg_split('/[._+-]+/', strstr(mb_strtolower($username), '@', true) ?: '', -1, PREG_SPLIT_NO_EMPTY) as $part) {
        $own[] = [$part, 'az e-mail címed egy része'];
    }
    foreach (preg_split('/[\s.,-]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY) as $part) {
        $own[] = [$part, 'a neved'];   // a teljes név minden része külön is (pl. „Kovács Ferenc” → „ferenc”)
    }
    foreach ($own as [$bad, $what]) {
        if (mb_strlen($bad) >= 3 && str_contains($low, $bad)) {
            return 'A jelszóban benne van ' . $what . ' („' . $bad . '”). Válassz olyat, amiben nincs.';
        }
    }
    foreach (ADMIN_PW_BANNED as $bad) {
        if (str_contains($low, $bad)) {
            return 'A jelszóban szerepel ez a közismert részlet: „' . $bad . '”. A jelszótörők ezt próbálják elsőként, válassz olyat, amiben nincs.';
        }
    }
    return null;
}

// Egyszer használatos tartalékkódok (ha a telefon elveszik). Csak HMAC-juk tárolódik.
function admin_new_recovery_codes(): array
{
    $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $codes = [];
    for ($i = 0; $i < 10; $i++) {
        $c = '';
        for ($j = 0; $j < 10; $j++) {
            $c .= $alpha[random_int(0, strlen($alpha) - 1)];
        }
        $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
    }
    return $codes;
}

function admin_recovery_norm(string $c): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c) ?? '');
}

// Meghívó: véletlen token, csak a HMAC-je tárolódik; 72 óráig érvényes, egyszer használható.
function admin_new_invite(): array
{
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    return [$token, ['hash' => admin_hmac('invite:' . $token), 'expires' => time() + ADMIN_INVITE_TTL]];
}

function admin_find_invite(string $token): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/D', $token)) {
        return null;
    }
    $id = db_q('SELECT email FROM admin_users WHERE invite_hash = ? AND invite_expires_at >= ? AND is_disabled = 0',
        [admin_hmac('invite:' . $token), gmdate('Y-m-d H:i:s')])->fetchColumn();
    return $id === false ? null : admin_find_user((string) $id);
}

function admin_invite_link(string $token): string
{
    // a linket e-mailben küldjük: SOHA nem a kérés Host fejlécéből (azt a támadó adja meg),
    // hanem a configból; ennek hiányában élesben a fix éles cím
    $base = (string) (admin_cfg()['admin_base_url'] ?? '');
    if ($base === '') {
        $base = admin_dev() ? 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/admin/' : 'https://debaru.hu/admin/';
    }
    return $base . '?a=enroll&t=' . $token;
}
