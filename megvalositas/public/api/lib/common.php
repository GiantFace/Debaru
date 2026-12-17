<?php
// Közös védelem + levélküldés a kapcsolat- és jelentkezési űrlaphoz.
// Védelmi rétegek (sorrendben): csak POST, Origin-ellenőrzés, honeypot, IP-alapú
// sebességkorlát, szerveroldali mezőellenőrzés, Cloudflare Turnstile (siteverify),
// fájlfeltöltés-ellenőrzés (kiterjesztés + tartalom + méret), majd hitelesített SMTP.
// Titkok (SMTP-jelszó, Turnstile secret) NEM itt vannak: a webgyökéren kívüli
// debaru-config.php-ban (minta: server/debaru-config.example.php).
declare(strict_types=1);

require_once __DIR__ . '/db.php'; // adatbázis (állások)

require_once __DIR__ . '/PHPMailer.php';
require_once __DIR__ . '/SMTP.php';
require_once __DIR__ . '/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

mb_internal_encoding('UTF-8');
ini_set('display_errors', '0'); // hibaüzenet sosem kerül a válaszba
header_remove('X-Powered-By'); // ne árulja el a PHP verzióját
date_default_timezone_set('Europe/Budapest'); // a levelekben magyar idő (a tárhely alapértelmezése lehet UTC)
error_reporting(E_ALL);

function json_out(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(int $status, string $code): never
{
    json_out($status, ['ok' => false, 'error' => $code]);
}

// Trágár szöveg az űrlapon: 400 + a hibás mezők neve (a weboldal ezeket jelöli meg).
// A Turnstile-ellenőrzés ELŐTT hívandó, hogy a captcha-token ne vesszen el.
function reject_profanity(array $fields): void
{
    require_once __DIR__ . '/profanity.php';
    $bad = profanity_fields($fields);
    if ($bad) {
        json_out(400, ['ok' => false, 'error' => 'profanity', 'fields' => $bad]);
    }
}

function load_config(): array
{
    // a webgyökéren (public_html) kívül: <home>/debaru-config.php
    $path = getenv('DEBARU_CONFIG') ?: dirname(__DIR__, 3) . '/debaru-config.php';
    if (!is_file($path)) {
        error_log('debaru: config hiányzik: ' . $path);
        fail(500, 'server');
    }
    $cfg = require $path;
    return is_array($cfg) ? $cfg : fail(500, 'server');
}

function data_dir(array $cfg): string
{
    $dir = $cfg['data_dir'] ?? dirname(__DIR__, 3) . '/debaru-data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

// Csak POST + az űrlap a saját oldalról jöhet (Origin/Referer hostja engedélyezett).
function guard_request(array $cfg): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        fail(405, 'method');
    }
    $allowed = $cfg['allowed_hosts'] ?? ['debaru.hu', 'www.debaru.hu'];
    $src = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    $host = $src !== '' ? parse_url($src, PHP_URL_HOST) : null;
    if (!is_string($host) || !in_array(strtolower($host), $allowed, true)) {
        fail(403, 'origin');
    }
    // túl nagy kérés: a PHP eldobja a törzset, ilyenkor a $_POST üres marad
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !$_POST && !$_FILES) {
        fail(413, 'too_large');
    }
}

function client_ip(): string
{
    // közvetlenül az Apache-ra érkezik a kérés: csak a REMOTE_ADDR megbízható
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

// A kliens címe bináris formában; az IPv4-et IPv6-ba csomagoló alak (::ffff:1.2.3.4) IPv4-ként
// számít (különben minden ilyen látogató egy közös kulcsra esne).
function client_ip_bin(): string
{
    $bin = @inet_pton(client_ip());
    if (!is_string($bin)) {
        return "\0\0\0\0";
    }
    if (strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
        return substr($bin, 12);
    }
    return $bin;
}

// A sebességkorlát kulcsa: IPv4-nél a cím, IPv6-nál a /64 hálózat (egy előfizető tipikusan egy
// egész /64-et kap, címenként számolva korlátlanul kerülhetné meg).
function rate_client_key(): string
{
    $bin = client_ip_bin();
    return strlen($bin) === 16 ? 'v6:' . bin2hex(substr($bin, 0, 8)) : (string) inet_ntop($bin);
}

// Tágabb hálózat: IPv4 /24, IPv6 /48. Egy szolgáltató vagy bérelt szerverpark sok címét egy
// keretbe fogja (címváltogatással így sem lehet a teljes napi keretet elhasználni).
function rate_net_key(): string
{
    $bin = client_ip_bin();
    return strlen($bin) === 16 ? 'n6:' . bin2hex(substr($bin, 0, 6)) : 'n4:' . bin2hex(substr($bin, 0, 3));
}

// Ablakos számláló fájlban, zárolva. Szabályonként [ablak mp, max]. $commit: rögzíti a kérést,
// ha belefér. Visszaad: true = belefér (commitnál rögzítve), false = túllépné a keretet.
// Hiba (nem írható mappa) esetén commitnál kivételt dob: a hívó dönti el, mit tesz (fail closed).
function rate_take(array $cfg, string $name, array $rules, bool $commit): bool
{
    $dir = data_dir($cfg) . '/rate';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file = $dir . '/' . $name . '.json';
    if (!$commit && !is_file($file)) {
        return true; // csak ellenőrzésnél nem hozunk létre fájlt
    }
    $fh = @fopen($file, $commit ? 'c+' : 'r');
    if (!$fh) {
        if ($commit) {
            throw new RuntimeException('rate: nem írható: ' . $name);
        }
        return true;
    }
    flock($fh, $commit ? LOCK_EX : LOCK_SH);
    $now = time();
    $keep = max(array_map(fn ($r) => $r[0], $rules));
    $hits = array_values(array_filter((array) json_decode(stream_get_contents($fh) ?: '[]', true), fn ($t) => is_int($t) && $t > $now - $keep));
    $ok = true;
    foreach ($rules as [$window, $max]) {
        if (count(array_filter($hits, fn ($t) => $t > $now - $window)) >= $max) {
            $ok = false;
        }
    }
    if ($ok && $commit) {
        $hits[] = $now;
        ftruncate($fh, 0);
        rewind($fh);
        if (fwrite($fh, json_encode($hits)) === false) {
            flock($fh, LOCK_UN);
            fclose($fh);
            throw new RuntimeException('rate: írási hiba: ' . $name);
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $ok;
}

// Ablakos sebességkorlát. Kétlépcsős:
// - rate_limit($cfg, 'x')       a Turnstile ELŐTT: csak ellenőriz (olcsó 429), nem ír;
// - rate_limit($cfg, 'x', true) a Turnstile UTÁN: zárolva újraellenőriz és rögzíti a kérést.
// Így captcha nélkül senki nem tudja elhasználni a keretet.
// Rétegek: kliens (IPv4 cím / IPv6 /64), hálózat (/24, /48), és egy nagy, végső globális plafon.
// A napi „szokásos” globális keretet (global_daily_limit) túllépve NEM tiltunk (különben egy
// támadó mindenki elől elzárhatná az űrlapot), csak riasztunk: lásd rate_global_soft().
function rate_limit(array $cfg, string $bucket, bool $commit = false): void
{
    $salt = (string) ($cfg['rate_salt'] ?? '');
    $layers = [
        $bucket . '-' . hash('sha256', rate_client_key() . $salt) => $cfg['rate_limits'] ?? [[600, 4], [86400, 12]],
        $bucket . '-' . hash('sha256', rate_net_key() . $salt) => $cfg['rate_net_limits'] ?? [[3600, 20], [86400, 60]],
        $bucket . '-global-hard' => [[86400, (int) ($cfg['global_daily_hard'] ?? 2000)]],
    ];
    try {
        foreach ($layers as $name => $rules) { // először minden réteget ellenőrzünk (nem ír)
            if (!rate_take($cfg, $name, $rules, false)) {
                fail(429, 'rate');
            }
        }
        if ($commit) {
            foreach ($layers as $name => $rules) {
                if (!rate_take($cfg, $name, $rules, true)) {
                    fail(429, 'rate'); // közben (párhuzamos kérés) betelt
                }
            }
        }
    } catch (RuntimeException $e) {
        // a korlát nem tud írni: inkább elutasítunk, mint korlát nélkül engedünk (fail closed)
        error_log('debaru: ' . $e->getMessage());
        fail(503, 'server');
    }
    // régi, egy napnál régebben nem írt fájlok törlése (alkalmanként), hogy ne nőjön a fájlszám
    if ($commit && random_int(1, 50) === 1) {
        $now = time();
        foreach (glob(data_dir($cfg) . '/rate/*.json') ?: [] as $f) {
            if (!preg_match('/-global(-hard|-soft)?\.json$/D', $f) && @filemtime($f) < $now - 2 * 86400) {
                @unlink($f);
            }
        }
    }
}

// A „szokásos” napi globális keret (global_daily_limit, alapból 300). Rögzíti a kérést, és
// false-t ad, ha túllépte: ilyenkor a beküldés megy tovább, de nem küldünk visszaigazolást idegen
// címre (a feladó hírneve védelmében), és naponta egyszer riasztás kerül a hibanaplóba.
function rate_global_soft(array $cfg, string $bucket): bool
{
    try {
        $ok = rate_take($cfg, $bucket . '-global-soft', [[86400, (int) ($cfg['global_daily_limit'] ?? 300)]], true);
        if (!$ok && rate_take($cfg, $bucket . '-global-alert', [[86400, 1]], true)) {
            error_log('debaru: FIGYELEM: a(z) ' . $bucket . ' űrlap túllépte a napi ' . (int) ($cfg['global_daily_limit'] ?? 300) . ' beküldést (lehetséges támadás). A visszaigazolók szünetelnek.');
        }
        return $ok;
    } catch (RuntimeException $e) {
        error_log('debaru: ' . $e->getMessage());
        return false;
    }
}

// Cloudflare Turnstile: a tokent a secret key-jel a szerveren ellenőrizzük (fail closed).
// A Cloudflare nyilvános teszt-titkai (1x…: mindig átenged, 2x…: mindig elutasít, 3x…: lejárt).
function turnstile_is_test_secret(string $secret): bool
{
    return preg_match('/^[123]x0{30,}AA$/D', $secret) === 1;
}

// Csak helyi fejlesztői címek (localhost, 127.0.0.1, *.localhost, *.test).
function hosts_are_local(array $hosts): bool
{
    foreach ($hosts as $h) {
        $h = strtolower((string) $h);
        if (!in_array($h, ['localhost', '127.0.0.1', '::1'], true) && !str_ends_with($h, '.localhost') && !str_ends_with($h, '.test')) {
            return false;
        }
    }
    return $hosts !== [];
}

function verify_turnstile(array $cfg, string $token): void
{
    // Teszt-titok vagy turnstile_test csak helyi fejlesztésben: élesben ez captcha nélküli űrlapot
    // jelentene, ezért inkább semmit nem fogadunk el (és a hibanaplóban látszik, miért).
    $secret = (string) ($cfg['turnstile_secret'] ?? '');
    if ($secret === '' || ((turnstile_is_test_secret($secret) || !empty($cfg['turnstile_test'])) && !hosts_are_local($cfg['allowed_hosts'] ?? ['debaru.hu']))) {
        error_log('debaru: HIBA: hiányzó vagy teszt Turnstile-titok éles címen. Állítsd be az éles turnstile_secret-et, és vedd ki a turnstile_test-et.');
        fail(500, 'server');
    }
    if ($token === '' || strlen($token) > 2048) {
        fail(400, 'captcha');
    }
    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'secret' => $secret,
            'response' => $token,
            'remoteip' => client_ip(),
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $res = curl_exec($ch);
    $data = is_string($res) ? json_decode($res, true) : null;
    if (!is_array($data) || empty($data['success'])) {
        fail(400, 'captcha');
    }
    // éles kulccsal a token csak a saját oldalra szólhat (a teszt-kulcs example.com-ot ad)
    if (empty($cfg['turnstile_test'])) {
        $allowed = $cfg['allowed_hosts'] ?? ['debaru.hu', 'www.debaru.hu'];
        if (!in_array(strtolower((string) ($data['hostname'] ?? '')), $allowed, true)) {
            fail(400, 'captcha');
        }
    }
}

// Egysoros mező: vezérlő- és sortörés-karakterek ki (header-injection ellen is), hossz-korlát.
function clean_line(mixed $v, int $max): string
{
    $s = is_string($v) ? $v : '';
    $s = preg_replace('/[\x00-\x1F\x7F\x{2028}\x{2029}]+/u', ' ', $s) ?? '';
    // láthatatlan formázó karakterek (irányváltók, pl. U+202E, nulla szélességű jelek) ki: ezekkel
    // a levélben más szöveg látszana, mint ami valójában benne van
    $s = preg_replace('/\p{Cf}+/u', '', $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}

// Többsoros szöveg: sortörés marad, egyéb vezérlőkarakter ki.
function clean_text(mixed $v, int $max): string
{
    $s = is_string($v) ? str_replace(["\r\n", "\r"], "\n", $v) : '';
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $s) ?? '';
    $s = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200E}\x{200F}\x{061C}]+/u', '', $s) ?? ''; // irányváltók
    return mb_substr(trim($s), 0, $max);
}

// A szabvány sok furcsa címet megenged (pl. „?”, „&”, „%”, „/” a név részben), amivel egy mailto-
// link vagy a levélfejléc mást jelenthet. Űrlapon csak a hétköznapi alak: betű, szám, . _ + - '
function valid_email(string $e): bool
{
    return strlen($e) <= 254 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false
        && preg_match("/^[A-Za-z0-9._+'-]+@[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:\\.[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?)+$/D", $e) === 1;
}

// LinkedIn- / portfóliólink (a karrier@ levelébe kerül kattintható linkként). Bármely webcím
// lehet, de csak a félrevezető alakok nélkül: csak http(s), nincs „felhasználó@” rész (a
// https://linkedin.com@csalo.hu valójában a csalo.hu-ra visz), nincs IP-cím és port, a gépnév
// valódi domain.
function valid_profile_url(string $u): bool
{
    if (strlen($u) > 300 || preg_match('#^https?://[^\s<>"\'\\\\]+$#iD', $u) !== 1) {
        return false;
    }
    $p = parse_url($u);
    if (!is_array($p) || isset($p['user']) || isset($p['pass']) || isset($p['port']) || !isset($p['host'])) {
        return false;
    }
    $host = strtolower($p['host']);
    return filter_var($host, FILTER_VALIDATE_IP) === false
        && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $host) === 1;
}

function valid_phone(string $p): bool
{
    return $p === '' || preg_match('/^\+?[0-9 ()\-]{6,30}$/D', $p) === 1;
}

// Feltöltött fájlok ellenőrzése. $field: a $_FILES kulcsa (name="x[]"). A tartalmat finfo-val
// nézzük, nem hiszünk a kliens MIME-jának / kiterjesztésének. Visszatérés: [{tmp, name}, ...].
function collect_uploads(string $field, array $types, int $maxCount, int $maxFile, int &$totalBytes, int $maxTotal): array
{
    if (empty($_FILES[$field])) {
        return [];
    }
    $f = $_FILES[$field];
    $names = (array) $f['name'];
    $out = [];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($names as $i => $orig) {
        $err = (int) ((array) $f['error'])[$i];
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $tmp = (string) ((array) $f['tmp_name'])[$i];
        $size = (int) ((array) $f['size'])[$i];
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            fail(400, $err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE ? 'file_size' : 'file');
        }
        if (count($out) >= $maxCount) {
            fail(400, 'file_count');
        }
        if ($size <= 0 || $size > $maxFile) {
            fail(400, 'file_size');
        }
        $totalBytes += $size;
        if ($totalBytes > $maxTotal) {
            fail(400, 'file_size');
        }
        $ext = strtolower(pathinfo((string) $orig, PATHINFO_EXTENSION));
        if (!isset($types[$ext])) {
            fail(400, 'file_type');
        }
        $mime = (string) $finfo->file($tmp);
        $head = (string) file_get_contents($tmp, false, null, 0, 8);
        $okMime = in_array($mime, $types[$ext]['mime'], true);
        $okMagic = $types[$ext]['magic'] === null || str_starts_with($head, $types[$ext]['magic']);
        if (!$okMime || !$okMagic || ($ext === 'docx' && !is_real_docx($tmp, $mime)) || ($ext === 'zip' && !is_safe_zip($tmp))) {
            fail(400, 'file_type');
        }
        // a fájlnév: csak biztonságos karakterek, a kiterjesztés a felismert
        $base = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', pathinfo((string) $orig, PATHINFO_FILENAME)) ?? 'file';
        $out[] = ['tmp' => $tmp, 'name' => mb_substr(trim($base) ?: 'file', 0, 80) . '.' . $ext, 'size' => $size];
    }
    return $out;
}

// A megengedett típusok: kiterjesztés => [mime-ok, kezdő bájtok]. A "zip" és a .docx tartalma
// zip-konténer: a „PK” fejléc bármilyen ZIP-re igaz, ezért a belsejét is megnézzük.
// A régi .doc (OLE) formátumot nem fogadjuk: makrót rejthet, és szerveroldalon nem ellenőrizhető.

const ZIP_MAX_ENTRIES = 2000;
const ZIP_MAX_UNPACKED = 200 * 1024 * 1024; // kicsomagolva legfeljebb 200 MB (zip-bomba ellen)
// Futtatható, szkript-, makrós Office- és lemezkép-fájlok, valamint beágyazott archívumok
// (azok belsejét már nem látnánk).
const ZIP_BLOCKED_EXT = '/\.(exe|dll|scr|com|pif|cpl|msi|msp|msc|bat|cmd|ps1|psm1|vbs|vbe|js|jse|mjs|wsf|wsh|hta|lnk|url|scf|inf|reg|jar|sh|bash|zsh|py|pl|rb|php\d?|phtml|app|dmg|pkg|apk|iso|img|vhdx?|chm|hlp|docm|dotm|xlsm|xltm|xlam|pptm|potm|ppam|sldm|one|zip|rar|7z|gz|tgz|bz2|xz|tar|cab|arj|lz|lzh|ace)$/iD';

// A zip megnyitása és a bejegyzések ellenőrzése. $check(string $name): bool további feltétel
// bejegyzésenként. Visszaad: a nyitott ZipArchive vagy null (hibás / tiltott / titkosított tartalom).
function zip_open_checked(string $tmp, ?callable $check = null): ?ZipArchive
{
    if (!class_exists('ZipArchive')) {
        // tartalom-ellenőrzés nélkül nem engedünk át zip-alapú fájlt (fail closed)
        error_log('debaru: HIBA: a PHP zip kiterjesztése hiányzik, ezért .docx / .zip nem tölthető fel. Kapcsold be a cPanelben (Select PHP Version > zip).');
        return null;
    }
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::RDONLY) !== true || $zip->numFiles < 1 || $zip->numFiles > ZIP_MAX_ENTRIES) {
        return null;
    }
    $unpacked = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        $name = is_array($st) ? (string) $st['name'] : '';
        $unpacked += is_array($st) ? (int) $st['size'] : 0;
        if ($name === '' || !empty($st['encryption_method']) // jelszavas: a tartalma nem ellenőrizhető
            || $unpacked > ZIP_MAX_UNPACKED
            || preg_match(ZIP_BLOCKED_EXT, rtrim($name, '/')) === 1
            || ($check !== null && !$check($name))) {
            $zip->close();
            return null;
        }
    }
    return $zip;
}

// Valódi, makrómentes Word-dokumentum: van [Content_Types].xml és word/document.xml, nincs benne
// makró (vbaProject), beágyazott objektum / ActiveX, és nem tölt be külső sablont vagy objektumot
// (a külső hivatkozás csak sima link lehet, pl. a LinkedIn-profil).
function is_real_docx(string $tmp, string $mime): bool
{
    $zip = zip_open_checked($tmp, fn (string $n) => preg_match('#(^|/)(vbaProject|vbaData)\.(bin|xml)$|(^|/)(activeX|embeddings)/#i', $n) !== 1);
    if ($zip === null) {
        return false;
    }
    $ok = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false;
    $types = $ok ? (string) $zip->getFromName('[Content_Types].xml', 1048576) : '';
    if ($ok && preg_match('/macroEnabled|vbaProject|activeX|oleObject/i', $types) === 1) {
        $ok = false;
    }
    for ($i = 0; $ok && $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (!str_ends_with($name, '.rels')) {
            continue;
        }
        $rels = (string) $zip->getFromIndex($i, 1048576);
        // minden külső cél csak hivatkozás (hyperlink) lehet
        if (preg_match_all('/<Relationship\b[^>]*>/i', $rels, $m)) {
            foreach ($m[0] as $tag) {
                if (stripos($tag, 'TargetMode="External"') !== false && preg_match('#Type="[^"]*/hyperlink"#i', $tag) !== 1) {
                    $ok = false;
                }
            }
        }
    }
    $zip->close();
    return $ok;
}

// Kapcsolati űrlap .zip: nem titkosított, nincs benne futtatható / szkript / makrós / további
// archívum, és nem zip-bomba.
function is_safe_zip(string $tmp): bool
{
    $zip = zip_open_checked($tmp);
    if ($zip === null) {
        return false;
    }
    $zip->close();
    return true;
}

function upload_types(array $exts): array
{
    $all = [
        'pdf'  => ['mime' => ['application/pdf'], 'magic' => '%PDF'],
        'png'  => ['mime' => ['image/png'], 'magic' => "\x89PNG"],
        'jpg'  => ['mime' => ['image/jpeg'], 'magic' => "\xFF\xD8\xFF"],
        'jpeg' => ['mime' => ['image/jpeg'], 'magic' => "\xFF\xD8\xFF"],
        'zip'  => ['mime' => ['application/zip', 'application/x-zip-compressed'], 'magic' => 'PK'],
        'dwg'  => ['mime' => ['image/vnd.dwg', 'application/acad', 'application/x-acad', 'application/octet-stream'], 'magic' => 'AC10'],
        'docx' => ['mime' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'], 'magic' => 'PK'],
    ];
    return array_intersect_key($all, array_flip($exts));
}

// SMTP-beállítás (a check-mail-config.php is ezt használja).
// - smtp.gmail.com + felhasználó + alkalmazásjelszó, vagy
// - smtp-relay.gmail.com (Google Workspace SMTP relay): felhasználó/jelszó üresen hagyható,
//   ha a relay IP-alapú; ha a relay hitelesítést kér, felhasználó + alkalmazásjelszó.
// 465: SSL, 587: STARTTLS. A HELO-név a saját domain (a Google relay nem fogad el "localhost"-ot).
function smtp_setup(PHPMailer $mail, array $cfg): void
{
    $mail->isSMTP();
    $mail->Host = $cfg['smtp_host'] ?? 'smtp.gmail.com';
    $mail->Port = (int) ($cfg['smtp_port'] ?? 465);
    $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPAutoTLS = true;
    $mail->Hostname = $cfg['helo_host'] ?? 'debaru.hu';
    $user = (string) ($cfg['smtp_user'] ?? '');
    $pass = (string) ($cfg['smtp_pass'] ?? '');
    $mail->SMTPAuth = $user !== '' && $pass !== '';
    if ($mail->SMTPAuth) {
        $mail->Username = $user;
        $mail->Password = $pass;
    }
    $mail->Timeout = 15;
    $mail->SMTPOptions = ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]];
    // Fejlesztés: helyi levélfogó (Mailpit) titkosítás nélkül. Csak a gépen belüli címre
    // érvényes, így éles configban véletlenül sem kapcsolhatja ki a TLS-t.
    if (!empty($cfg['smtp_local_plain']) && in_array($mail->Host, ['127.0.0.1', '::1', 'localhost'], true)) {
        $mail->SMTPSecure = '';
        $mail->SMTPAutoTLS = false;
        $mail->SMTPAuth = false;
    }
}

// A feladó címe: from_email (pl. karrier@debaru.hu), ennek hiányában a belépő fiók.
function mail_from(array $cfg): string
{
    return (string) ($cfg['from_email'] ?? '') ?: ((string) ($cfg['smtp_user'] ?? '') ?: 'info@debaru.hu');
}

// Levél küldése hitelesített SMTP-n (Google Workspace: info@debaru.hu + alkalmazásjelszó).
// "dry_run" a configban: a levél .eml-ként a data_dir-be kerül, SMTP nélkül (fejlesztéshez).
// $html: ha meg van adva, a levél HTML, a $body a szöveges változata (AltBody). A HTML-ben
// a cid:debaru-logo hivatkozásra a beágyazott logó kerül.
function send_mail(array $cfg, string $to, string $replyEmail, string $replyName, string $subject, string $body, array $attachments, string $html = '', string $fromName = ''): bool
{
    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = 'UTF-8';
        $mail->Encoding = 'base64';
        if (empty($cfg['dry_run'])) {
            smtp_setup($mail, $cfg);
        }
        // a feladó a saját domain címe (SPF/DMARC), a látogató a Reply-To-ban
        $mail->setFrom(mail_from($cfg), $fromName !== '' ? $fromName : ($cfg['from_name'] ?? 'Debaru weboldal'));
        $mail->addAddress($to);
        $mail->addReplyTo($replyEmail, $replyName);
        $mail->Subject = $subject;
        if ($html !== '') {
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $body;
            if (str_contains($html, 'cid:debaru-logo')) {
                $mail->addEmbeddedImage(__DIR__ . '/mail-logo.png', 'debaru-logo', 'debaru.png', PHPMailer::ENCODING_BASE64, 'image/png');
            }
        } else {
            $mail->isHTML(false);
            $mail->Body = $body;
        }
        foreach ($attachments as $a) {
            $mail->addAttachment($a['tmp'], $a['name']);
        }
        if (!empty($cfg['dry_run'])) {
            $mail->preSend();
            file_put_contents(data_dir($cfg) . '/mail-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml', $mail->getSentMIMEMessage());
            return true;
        }
        return $mail->send();
    } catch (MailException $e) {
        // személyes adat nélkül naplózunk (a PHPMailer üzenete tartalmazhatja a címzett címét)
        error_log('debaru: levélküldés hiba: ' . preg_replace('/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/', '[cím]', $e->getMessage()));
        return false;
    }
}

// ---------------------------------------------------------------------------
// Állások: a központi állásfájl a webgyökéren KÍVÜL van (<home>/debaru-allasok.json, a
// public_html mellett), így a weben közvetlenül nem érhető el. A böngésző az
// api/allasok.php-tól kapja meg, de abból csak a LÁTHATÓ állások és csak az ismert mezők.
// Útmutató: ALLASOK.md.

const JOB_FIELDS = ['azonosito', 'terulet', 'foglalkoztatas', 'kulfoldi', 'kep', 'meghirdetve', 'hatarido'];
const JOB_LANG_FIELDS = ['slug', 'cim', 'osszefoglalo', 'szint', 'helyszin', 'munkaido', 'munkarend',
    'tapasztalat', 'nyelv', 'attekintes', 'feladatok', 'elvarasok', 'elony', 'kinalunk'];

function jobs_file(): string
{
    return getenv('DEBARU_JOBS') ?: dirname(__DIR__, 3) . '/debaru-allasok.json';
}

// A fájl állásai (a teljes lista), vagy null, ha a fájl hiányzik / hibás JSON.
function read_jobs_file(): ?array
{
    $data = read_jobs_data();
    return $data === null ? null : $data['allasok'];
}

// A teljes állásfájl (állások + területek), vagy null.
function read_jobs_data(): ?array
{
    $cfg = load_config();
    if (db_configured($cfg)) { // adatbázis (élesben mindig)
        try {
            return jobs_db_load();
        } catch (Throwable $e) {
            error_log('debaru: az állások nem olvashatók az adatbázisból: ' . $e->getMessage());
            return null;
        }
    }
    $path = jobs_file(); // adatbázis nélkül (helyi fejlesztés): a régi állásfájl
    if (!is_file($path) || !is_readable($path) || filesize($path) > 1048576) {
        error_log('debaru: az állásfájl nem olvasható: ' . $path);
        return null;
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data) || !isset($data['allasok']) || !is_array($data['allasok'])) {
        error_log('debaru: az állásfájl hibás JSON: ' . json_last_error_msg());
        return null;
    }
    return $data;
}

// A területek nyilvános nézete (a weboldal publicView-jával azonos): objektumonként csak a
// kulcs és a három név, ebben a sorrendben. Az ellenőrzést a weboldal végzi (parseDepts).
const DEPT_FIELDS = ['kulcs', 'hu', 'en', 'de'];
function public_depts(array $list): array
{
    $out = [];
    foreach ($list as $d) {
        if (!is_array($d) || ($d !== [] && array_is_list($d))) {
            continue;
        }
        $o = [];
        foreach (DEPT_FIELDS as $k) {
            if (array_key_exists($k, $d)) {
                $o[$k] = $d[$k];
            }
        }
        $out[] = (object) $o;
    }
    return $out;
}

// Látható-e az állás: nincs kikapcsolva, és nem járt le (a határidő napja még érvényes).
function job_is_open(array $j): bool
{
    $deadline = is_string($j['hatarido'] ?? null) ? $j['hatarido'] : '';
    $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d');
    return ($j['aktiv'] ?? true) !== false && ($deadline === '' || $deadline >= $today);
}

// A nyilvános nézet: csak a látható állások, csak az ismert mezőkkel (a belső megjegyzés,
// a rejtett és a lejárt állás nem kerül ki). A mezők részletes ellenőrzését a weboldal végzi.
function public_jobs(array $jobs): array
{
    $out = [];
    foreach ($jobs as $j) {
        if (!is_array($j) || !job_is_open($j)) {
            continue;
        }
        $o = array_intersect_key($j, array_flip(JOB_FIELDS));
        foreach (['hu', 'en', 'de'] as $l) {
            if (isset($j[$l]) && is_array($j[$l])) {
                $o[$l] = array_intersect_key($j[$l], array_flip(JOB_LANG_FIELDS));
            }
        }
        $out[] = $o;
    }
    return $out;
}
