<?php
// Az admin oldalai (szerveroldali HTML, JavaScript nélkül). Minden kiírt érték e()-vel escape-elve.
declare(strict_types=1);

const JOB_DEFAULT_PHOTO = '/kepek/kapcsolat-hero.webp'; // a weboldal ezt mutatja, ha nincs saját kép (photos.careersHero)

// Vonalas ikonok (24x24, currentColor). Csak állandó, saját path-adatok.
const ICONS = [
    'jobs' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18"/>',
    'history' => '<path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
    'log' => '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
    'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4.1a4 4 0 0 1 0 7.8M22 21a7 7 0 0 0-4.5-6.5"/>',
    'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    'collapse' => '<path d="M11 17l-5-5 5-5M18 17l-5-5 5-5"/>',
    'expand' => '<path d="M13 17l5-5-5-5M6 17l5-5-5-5"/>',
    'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    'eyeoff' => '<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.2M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a10 10 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
    'up' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
    'down' => '<path d="M12 5v14M19 12l-7 7-7-7"/>',
    'trash' => '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v5M14 11v5"/>',
    'edit' => '<path d="M4 20h4L20 8l-4-4L4 16v4z"/>',
    'back' => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
    'check' => '<path d="M5 12l5 5L20 7"/>',
    'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
    'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>',
    'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    'tag' => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
    'copy' => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
    'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
    'spark' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
];

// Gyorsítótár-törés: a fájl módosításakor új cím, így a böngésző nem a régit használja.
function asset_v(string $f): string
{
    return (string) (@filemtime(dirname(__DIR__) . '/' . $f) ?: 0);
}

function icon(string $name): string
{
    return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . (ICONS[$name] ?? '') . '</svg>';
}

// Az aktuális oldal címe (a menü összecsukása után ide térünk vissza).
function current_ret(): string
{
    $a = is_string($_GET['a'] ?? null) ? $_GET['a'] : '';
    $id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
    if (!preg_match('/^[a-z_]{1,20}$/D', $a) || in_array($a, ['save', 'delete', 'nav'], true)) {
        return '';
    }
    return 'a=' . $a . (preg_match('/^[a-z0-9-]{1,90}$/D', $id) ? '&id=' . $id : '');
}

// $lockNav: szerkesztés közben nincs összecsukó gomb (az új oldalbetöltés elvinné a beírt adatokat).
function page(string $title, string $body, ?array $user = null, string $active = '', bool $lockNav = false): never
{
    admin_headers();
    $head = '<!doctype html><html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' · Debaru admin</title>'
        . '<link rel="icon" href="/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="admin.css?v=' . asset_v('admin.css') . '">'
        . '<script src="admin.js?v=' . asset_v('admin.js') . '" defer></script></head>';
    if (!$user) {
        echo $head . '<body class="solo"><main>' . $body . '</main></body></html>';
        exit;
    }
    $min = !empty($_SESSION['nav_min']);
    $link = fn (string $k, string $href, string $label, string $ic, string $cls = '') => '<a href="' . e($href) . '" title="' . e($label) . '" class="' . trim($cls . ($k === $active ? ' on' : '')) . '"'
        . ($k === $active ? ' aria-current="page"' : '') . '>' . icon($ic) . '<span>' . e($label) . '</span></a>';
    // a menü csak azt mutatja, amihez jog van (a szerver ettől függetlenül minden műveletnél ellenőriz)
    $nav = admin_can($user, 'jobs.view') ? '<div class="nav-group' . (in_array($active, ['allasok', 'kategoriak'], true) ? ' in' : '') . '"><div class="nav-h">' . icon('jobs') . '<span>Állások</span></div>'
        . $link('allasok', './', 'Áttekintés', 'grid', 'sub') . $link('kategoriak', './?a=depts', 'Kategóriák', 'tag', 'sub') . '</div>' : '';
    foreach (['elozmenyek' => ['./?a=history', 'Előzmények', 'history', 'history.view'], 'naplo' => ['./?a=audit', 'Napló', 'log', 'audit.view'],
        'felhasznalok' => ['./?a=users', 'Felhasználók', 'users', 'users.view'], 'jogosultsagok' => ['./?a=roles', 'Jogosultságok', 'shield', 'roles.manage'],
        'fiok' => ['./?a=account', 'Fiókom', 'user', '']] as $k => [$href, $label, $ic, $perm]) {
        if ($perm === '' || admin_can($user, $perm)) {
            $nav .= $link($k, $href, $label, $ic);
        }
    }
    $name = (string) ($user['name'] ?: $user['username']);
    $toggle = $lockNav ? '' : '<form method="post" action="./?a=nav" class="nav-toggle">' . admin_csrf_field()
        . '<input type="hidden" name="ret" value="' . e(current_ret()) . '">'
        . '<button class="iconbtn" title="' . ($min ? 'Menü kinyitása' : 'Menü összecsukása') . '" aria-label="' . ($min ? 'Menü kinyitása' : 'Menü összecsukása') . '">'
        . icon($min ? 'expand' : 'collapse') . '</button></form>';
    echo $head . '<body class="app' . ($min ? ' nav-min' : '') . '">'
        . '<input type="checkbox" id="m-nav" class="m-nav" aria-hidden="true" tabindex="-1">'
        . '<aside class="side">'
        . '<div class="side-top"><a class="brand" href="./" title="Debaru admin"><img src="/assets/debaru_logo.png" alt="Debaru" class="logo"><span class="mark" aria-hidden="true">D</span></a>' . $toggle . '</div>'
        . '<nav aria-label="Admin menü">' . $nav . '</nav>'
        . '<div class="side-foot"><span class="who" title="' . e($user['username']) . '">' . e($name) . '<small>' . e(rbac_role_names()[rbac_role_of($user)] ?? '') . '</small></span>'
        . '<form method="post" action="./?a=logout">' . admin_csrf_field() . '<button class="iconbtn" title="Kijelentkezés" aria-label="Kijelentkezés">' . icon('logout') . '</button></form></div>'
        . '</aside><label for="m-nav" class="scrim" aria-hidden="true"></label>'
        . '<div class="shell"><header class="mbar"><label for="m-nav" class="iconbtn" title="Menü">' . icon('menu') . '</label>'
        . '<img src="/assets/debaru_logo.png" alt="Debaru" class="logo"></header>'
        . '<main>' . $body . '</main></div></body></html>';
    exit;
}

function flash_html(): string
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    if (!is_array($f)) {
        return '';
    }
    // értesítés (toast) jobb alul: a siker magától eltűnik, a hiba bezárásig marad
    $err = $f[0] === 'err';
    return '<div class="toast ' . e($f[0]) . '" role="' . ($err ? 'alert' : 'status') . '" aria-live="' . ($err ? 'assertive' : 'polite') . '">'
        . icon($err ? 'alert' : 'check') . '<span>' . e($f[1]) . '</span>'
        . '<button type="button" class="toast-x" data-toast-close hidden aria-label="Értesítés bezárása">' . icon('x') . '</button></div>';
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'] = [$type, $msg];
}

function errors_html(array $errs): string
{
    if (!$errs) {
        return '';
    }
    $h = '<div class="flash err" role="alert"><strong>Nem mentettük, javítsd ezeket:</strong><ul>';
    foreach ($errs as $er) {
        $h .= '<li>' . e($er) . '</li>';
    }
    return $h . '</ul></div>';
}

function auth_card(string $title, string $inner): string
{
    return '<div class="auth"><img src="/assets/debaru_logo.png" alt="Debaru" class="auth-logo"><div class="card"><h1>' . e($title) . '</h1>' . $inner . '</div></div>';
}

// Jelszómező szem gombbal (az admin.js kapcsolja; JS nélkül sima jelszómező marad).
function pw_input(string $name, string $autocomplete, bool $new = false): string
{
    return '<span class="pw"><input type="password" name="' . e($name) . '" autocomplete="' . e($autocomplete) . '" required maxlength="200"'
        . ($new ? ' minlength="' . ADMIN_PW_MIN . '" placeholder="legalább ' . ADMIN_PW_MIN . ' karakter"' : '')
        . '><button type="button" class="pw-eye" data-pw hidden aria-pressed="false" aria-label="Jelszó megjelenítése" title="Jelszó megjelenítése">'
        . icon('eye') . icon('eyeoff') . '</button></span>';
}

// Az új jelszó szabályai, előre kiírva (ugyanaz, amit az admin_password_problem ellenőriz).
function pw_rules(): string
{
    return '<p class="pw-rules">Legalább ' . ADMIN_PW_MIN . ' karakter, legalább 6 különböző karakterrel. Nem lehet benne a neved, a felhasználóneved, '
        . 'és ezek a részletek sem: ' . e(implode(', ', ADMIN_PW_BANNED)) . '. Jó választás egy hosszabb jelmondat, pl. négy szó.</p>';
}

function view_login(string $msg = ''): never
{
    $b = ($msg ? '<p class="flash err" role="alert">' . e($msg) . '</p>' : '') . flash_html()
        . '<form method="post" action="./?a=login">' . admin_csrf_field()
        . '<label>E-mail cím<input type="email" name="username" autocomplete="username" required maxlength="80" autofocus placeholder="nev@' . e(admin_email_domain()) . '"></label>'
        . '<label>Jelszó' . pw_input('password', 'current-password') . '</label>'
        . '<button class="wide">Tovább</button></form>';
    page('Belépés', auth_card('Admin belépés', $b));
}

function view_totp(string $msg = '', string $action = 'totp', string $intro = ''): never
{
    $b = ($msg ? '<p class="flash err" role="alert">' . e($msg) . '</p>' : '')
        . '<p class="muted">' . e($intro ?: 'A Google Authenticatorban látható 6 jegyű kód.') . '</p>'
        . '<form method="post" action="./?a=' . e($action) . '">' . admin_csrf_field()
        . '<label class="sr">Kód<input name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="12" autofocus class="code" placeholder="000000"></label>'
        . '<button class="wide">' . ($action === 'sudo' ? 'Megerősítés' : 'Belépés') . '</button></form>'
        . '<details class="help"><summary>Nincs nálam a telefon</summary><p>Írd be valamelyik tartalékkódodat (pl. <code>ABCDE-FGHJK</code>) a kód helyére.</p></details>'
        . ($action === 'totp' ? '<form method="post" action="./?a=logout" class="center">' . admin_csrf_field() . '<button class="link">Mégse</button></form>' : '');
    if ($action === 'sudo' && ($u = admin_user())) {
        page('Megerősítés', '<div class="narrow-wrap"><div class="card"><h1>Megerősítés</h1>' . $b . '</div></div>', $u, '', true);
    }
    page('Kód', auth_card('Kétlépcsős azonosítás', $b));
}

function status_badge(string $st): string
{
    $map = ['lathato' => ['ok', 'Látható'], 'rejtett' => ['muted', 'Rejtett'], 'lejart' => ['warn', 'Lejárt'], 'hibas' => ['err', 'Hibás']];
    [$c, $l] = $map[$st] ?? ['muted', $st];
    return '<span class="badge ' . $c . '">' . e($l) . '</span>';
}

function job_thumb(mixed $kep): string
{
    $src = is_string($kep) && $kep !== '' && preg_match(JOB_PHOTO_RE, $kep) && !str_contains($kep, '..') ? $kep : JOB_DEFAULT_PHOTO;
    return '<img src="' . e($src) . '" alt="" class="thumb" loading="lazy" width="96" height="64">';
}

function view_dashboard(array $user, array $loaded): never
{
    $count = is_array($loaded['data']['allasok'] ?? null) ? count($loaded['data']['allasok']) : 0;
    $b = '<div class="head"><h1>Állások <span class="count">' . $count . '</span></h1>' . '<a class="btn ghost" href="./?a=export" title="A teljes állapot (rejtett állások is) a data/allasok.json formátumában, a build előtti egyeztetéshez">' . icon('download') . 'Letöltés (JSON)</a>'
        . (admin_can($user, 'jobs.create') ? '<a class="btn" href="./?a=edit">' . icon('plus') . 'Új állás</a>' : '') . '</div>' . flash_html();
    if ($loaded['raw_error']) {
        $b .= '<p class="flash err">Az állásfájl hibás. Az Előzmények oldalon visszaállíthatsz egy korábbi állapotot.</p>';
        page('Állások', $b, $user, 'allasok');
    }
    $list = $loaded['data']['allasok'];
    $errs = jobs_check($list, array_column(job_depts_current(), 'kulcs'));
    $deptNames = array_column(job_depts_current(), 'hu', 'kulcs');
    $n = count($list);
    $can = ['publish' => admin_can($user, 'jobs.publish'), 'order' => admin_can($user, 'jobs.order'), 'delete' => admin_can($user, 'jobs.delete')];
    $b .= '<div class="jobs">';
    foreach ($list as $i => $j) {
        $id = is_array($j) && is_string($j['azonosito'] ?? null) ? $j['azonosito'] : '#' . ($i + 1);
        $bad = isset($errs['#' . $i]);
        $st = $bad ? 'hibas' : job_status($j);
        $title = is_string($j['hu']['cim'] ?? null) ? $j['hu']['cim'] : $id;
        $href = './?a=edit&amp;id=' . e(rawurlencode($id));
        $langs = '';
        foreach (JOB_LANGS as $l => $ln) {
            if (isset($j[$l]) && is_array($j[$l])) {
                $langs .= '<span class="lang' . (isset($errs['#' . $i . ':' . $l]) ? ' bad' : '') . '" title="' . e($ln) . '">' . strtoupper($l) . '</span>';
            }
        }
        $notes = '';
        foreach ($errs['#' . $i] ?? [] as $er) {
            $notes .= '<small class="errtxt">' . e($er) . '</small>';
        }
        foreach (JOB_LANGS as $l => $ln) {
            foreach ($errs['#' . $i . ':' . $l] ?? [] as $er) {
                $notes .= '<small class="warntxt">' . e($ln) . ': ' . e($er) . '</small>';
            }
        }
        $dl = is_array($j) && is_string($j['hatarido'] ?? null) ? $j['hatarido'] : '';
        $dept = is_array($j) && is_string($j['terulet'] ?? null) ? ($deptNames[$j['terulet']] ?? '') : '';
        $form = fn (string $act, string $ic, string $label, string $cls = '') => '<form method="post" action="./?a=' . $act . '">' . admin_csrf_field()
            . '<input type="hidden" name="i" value="' . $i . '"><input type="hidden" name="base" value="' . e($loaded['hash']) . '">'
            . '<button class="iconbtn ' . $cls . '" title="' . e($label) . '" aria-label="' . e($label . ': ' . $title) . '">' . icon($ic) . '</button></form>';
        $acts = '';
        if (!$bad && is_array($j) && $can['publish']) {
            $hidden = ($j['aktiv'] ?? true) === false;
            $acts .= $form('toggle', $hidden ? 'eye' : 'eyeoff', $hidden ? 'Megjelenítés' : 'Elrejtés');
        }
        if ($can['order']) {
            $acts .= $i > 0 ? $form('up', 'up', 'Feljebb') : '<span class="iconbtn ghostslot"></span>';
            $acts .= $i < $n - 1 ? $form('down', 'down', 'Lejjebb') : '<span class="iconbtn ghostslot"></span>';
        }
        if ($can['delete']) {
            $acts .= '<form method="post" action="./?a=delete">' . admin_csrf_field()
                . '<input type="hidden" name="i" value="' . $i . '"><input type="hidden" name="base" value="' . e($loaded['hash']) . '">'
                . '<button class="iconbtn danger-ic" title="Törlés" aria-label="' . e('Törlés: ' . $title) . '"'
                . confirm_attrs('Törlöd ezt az állást?', '„' . $title . '” törlődik. Az Előzmények oldalon visszaállítható. Ha csak ideiglenesen nem kell, inkább rejtsd el.', 'Törlés')
                . '>' . icon('trash') . '</button></form>';
        }
        $b .= '<article class="job-row' . ($st !== 'lathato' ? ' dim' : '') . '">'
            . '<a href="' . $href . '" class="job-main">' . job_thumb(is_array($j) ? ($j['kep'] ?? null) : null)
            . '<span class="job-txt"><strong>' . e($title) . '</strong><span class="meta">' . e($dept)
            . ($dl !== '' ? ' · határidő ' . e(str_replace('-', '.', $dl)) . '.' : '') . '</span>' . $notes . '</span></a>'
            . '<span class="job-side">' . status_badge($st) . '<span class="langs">' . $langs . '</span></span>'
            . '<span class="acts">' . $acts . '</span></article>';
    }
    if ($n === 0) {
        $b .= '<p class="empty">Még nincs állás.</p>';
    }
    $b .= '</div>';
    page('Állások', $b, $user, 'allasok');
}

function field_text(string $name, string $label, string $val, bool $req, int $max, string $placeholder = '', string $type = 'text'): string
{
    return '<label>' . e($label) . ($req ? ' <span class="req">*</span>' : '') . '<input type="' . $type . '" name="' . e($name) . '" value="' . e($val) . '" maxlength="' . ($max * 2) . '"'
        . ($placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '') . '></label>';
}

function photo_picker(string $cur): string
{
    $opts = ['' => [JOB_DEFAULT_PHOTO, 'Alapértelmezett']];
    foreach (job_photos() as $p) {
        $opts[$p] = [$p, preg_replace('/\.[a-z]+$/i', '', basename($p))];
    }
    if ($cur !== '' && !isset($opts[$cur])) {
        $opts[$cur] = [$cur, basename($cur) . ' (nem található)'];
    }
    $h = '<fieldset class="card photos"><legend>Fejléckép</legend><div class="pick-grid">';
    foreach ($opts as $v => [$src, $label]) {
        $h .= '<label class="pick" title="' . e($label) . '"><input type="radio" name="kep" value="' . e($v) . '"' . ($v === $cur ? ' checked' : '') . '>'
            . '<img src="' . e($src) . '" alt="" loading="lazy" width="160" height="100"><span class="tick" aria-hidden="true">' . icon('check') . '</span>'
            . '<span class="cap">' . e($label) . '</span></label>';
    }
    return $h . '</div></fieldset>';
}

// Felsorolás szerkesztése elemenként (a weboldalon is így, pontokba szedve jelenik meg).
function list_editor(string $l, string $k, string $label, bool $req, int $maxItems, int $max, array $items): string
{
    $para = $k === 'attekintes';
    $items = array_values(array_filter($items, 'is_string')) ?: [''];
    $h = '<div class="lst' . ($para ? ' para' : '') . '" data-max="' . $maxItems . '"><div class="lst-lbl">' . e($label) . ($req ? ' <span class="req">*</span>' : '') . '</div><ol class="lst-items">';
    foreach ($items as $it) {
        $name = e($l . '[' . $k . '][]');
        $aria = ' aria-label="' . e($label) . '"';
        $field = $para
            ? '<textarea name="' . $name . '" rows="2" maxlength="' . ($max * 2) . '" placeholder="Bekezdés"' . $aria . '>' . e($it) . '</textarea>'
            : '<input name="' . $name . '" value="' . e($it) . '" maxlength="' . ($max * 2) . '" placeholder="Új elem"' . $aria . '>';
        $h .= '<li class="lst-item"><span class="bullet" aria-hidden="true"></span>' . $field . '<span class="lst-acts">'
            . '<button type="button" class="iconbtn sm" data-act="up" title="Feljebb" aria-label="Feljebb">' . icon('up') . '</button>'
            . '<button type="button" class="iconbtn sm" data-act="down" title="Lejjebb" aria-label="Lejjebb">' . icon('down') . '</button>'
            . '<button type="button" class="iconbtn sm danger-ic" data-act="del" title="Elem törlése" aria-label="Elem törlése">' . icon('x') . '</button></span></li>';
    }
    return $h . '</ol><button type="button" class="add" data-act="add">' . icon('plus') . ($para ? 'Új bekezdés' : 'Új elem') . '</button></div>';
}

// A weboldal állásoldalának feliratai (src/i18n/*.json careers.detail), az előnézethez.
const PV_LABELS = [
    'hu' => ['crumb' => 'Karrier', 'about' => 'A pozícióról', 'overview' => 'Áttekintés', 'resp' => 'Főbb feladatok', 'req' => 'Amit elvárunk', 'nice' => 'Előnyt jelent',
        'facts' => 'Pozíció adatai', 'apply' => 'Jelentkezem', 'offerE' => 'Amit kínálunk', 'offerH' => 'Miért érdemes csatlakozni?', 'path' => '/karrier/',
        'f' => ['helyszin' => 'Helyszín', 'munkaido' => 'Munkaidő', 'munkarend' => 'Munkarend', 'nyelv' => 'Nyelv', 'tapasztalat' => 'Tapasztalat'], 'dept' => 'Terület'],
    'en' => ['crumb' => 'Careers', 'about' => 'About the role', 'overview' => 'Overview', 'resp' => 'Key responsibilities', 'req' => 'What we expect', 'nice' => 'Nice to have',
        'facts' => 'Position details', 'apply' => 'Apply', 'offerE' => 'What we offer', 'offerH' => 'Why join us?', 'path' => '/en/careers/',
        'f' => ['helyszin' => 'Location', 'munkaido' => 'Working hours', 'munkarend' => 'Work arrangement', 'nyelv' => 'Language', 'tapasztalat' => 'Experience'], 'dept' => 'Area'],
    'de' => ['crumb' => 'Karriere', 'about' => 'Über die Stelle', 'overview' => 'Überblick', 'resp' => 'Hauptaufgaben', 'req' => 'Was wir erwarten', 'nice' => 'Von Vorteil',
        'facts' => 'Eckdaten der Stelle', 'apply' => 'Jetzt bewerben', 'offerE' => 'Was wir bieten', 'offerH' => 'Warum lohnt sich der Einstieg bei uns?', 'path' => '/de/karriere/',
        'f' => ['helyszin' => 'Standort', 'munkaido' => 'Arbeitszeit', 'munkarend' => 'Arbeitsmodell', 'nyelv' => 'Sprache', 'tapasztalat' => 'Erfahrung'], 'dept' => 'Bereich'],
];
const PV_PH = ['cim' => 'Állás neve', 'osszefoglalo' => 'Összefoglaló', 'helyszin' => '-', 'munkaido' => '-', 'munkarend' => '-'];

function pv_text(string $key, string $val, string $tag = 'span', string $cls = ''): string
{
    $ph = PV_PH[explode(':', $key)[1] ?? ''] ?? '';
    return '<' . $tag . ' class="' . trim($cls . ($val === '' ? ' ph' : '')) . '" data-p="' . e($key) . '" data-ph="' . e($ph) . '">' . e($val !== '' ? $val : $ph) . '</' . $tag . '>';
}

function pv_list(string $key, array $items, string $tag = 'li', string $cls = 'pv-check'): string
{
    $h = '<' . ($tag === 'li' ? 'ul' : 'div') . ' class="' . $cls . '" data-l="' . e($key) . '" data-tag="' . $tag . '">';
    foreach ($items as $it) {
        $h .= '<' . $tag . '>' . e($it) . '</' . $tag . '>';
    }
    return $h . '</' . ($tag === 'li' ? 'ul' : 'div') . '>';
}

// A weboldal állásoldalának kicsinyített mása. Az admin.js gépelés közben frissíti (textContent).
function job_preview(array $j): string
{
    $kep = is_string($j['kep'] ?? null) && $j['kep'] !== '' && preg_match(JOB_PHOTO_RE, $j['kep']) ? $j['kep'] : JOB_DEFAULT_PHOTO;
    $dept = is_string($j['terulet'] ?? null) ? $j['terulet'] : '';
    $depts = [];
    foreach (PV_LABELS as $l => $L) {
        $depts[$l] = array_column(job_depts_current(), $l, 'kulcs') ?: new stdClass();
    }
    $h = '<aside class="preview" id="preview" aria-label="Előnézet" data-default-photo="' . e(JOB_DEFAULT_PHOTO) . '" data-depts="' . e((string) json_encode($depts, JSON_UNESCAPED_UNICODE)) . '">';
    foreach (JOB_LANGS as $l => $_) {
        $h .= '<input type="radio" name="pvlang" id="pv-' . $l . '" value="' . $l . '" class="pv-radio"' . ($l === 'hu' ? ' checked' : '') . '>';
    }
    $h .= '<div class="pv-bar"><strong>Előnézet</strong><span class="pv-tabs">';
    foreach (JOB_LANGS as $l => $ln) {
        $h .= '<label for="pv-' . $l . '" title="' . e($ln) . '">' . strtoupper($l) . '</label>';
    }
    $h .= '</span><span class="pv-flag" data-flag="hidden"' . (($j['aktiv'] ?? true) !== false ? ' hidden' : '') . '>Rejtett</span></div><div class="pv-frame">';
    foreach (PV_LABELS as $l => $L) {
        $b = is_array($j[$l] ?? null) ? $j[$l] : [];
        $v = fn (string $k) => is_string($b[$k] ?? null) ? $b[$k] : '';
        $lst = fn (string $k) => is_array($b[$k] ?? null) ? array_values(array_filter($b[$k], fn ($x) => is_string($x) && $x !== '')) : [];
        $slug = $l === 'hu' ? (is_string($j['azonosito'] ?? null) ? $j['azonosito'] : '') : $v('slug');
        $empty = true;
        foreach ($b as $k => $x) {
            if ($k !== 'slug' && $x !== '' && $x !== []) {
                $empty = false;
            }
        }
        $deptName = $depts[$l][$dept] ?? $L['dept'];
        $sec = fn (string $k, string $inner, string $cls = 'pv-sec') => '<div class="' . $cls . '" data-sec="' . $l . ':' . $k . '"' . ($lst($k) === [] && $v($k) === '' ? ' hidden' : '') . '>' . $inner . '</div>';
        $h .= '<div class="pv" data-lang="' . $l . '">'
            . '<div class="pv-url"><span class="dots" aria-hidden="true"></span>debaru.hu' . e($L['path']) . '<span data-url="' . $l . '">' . e($slug) . '</span></div>'
            . ($l !== 'hu' ? '<p class="pv-off" data-off="' . $l . '"' . ($empty ? '' : ' hidden') . '>Ezen a nyelven nincs szöveg, ezért az állás ' . ($l === 'en' ? 'angolul' : 'németül') . ' nem jelenik meg.</p>' : '')
            . '<div class="pv-hero"><img src="' . e($kep) . '" alt="" data-photo><span class="pv-scrim"></span><div class="pv-hero-in">'
            . '<div class="pv-crumb">Debaru / ' . e($L['crumb']) . ' / ' . pv_text($l . ':cim', $v('cim')) . '</div>'
            . '<span class="pv-tag" data-dept="' . $l . '">' . e($deptName) . '</span>'
            . pv_text($l . ':cim', $v('cim'), 'h1') . pv_text($l . ':osszefoglalo', $v('osszefoglalo'), 'p', 'pv-lede') . '</div></div>'
            . '<div class="pv-body"><div class="pv-main">'
            . '<div class="pv-eyebrow">' . e($L['about']) . '</div><h2>' . e($L['overview']) . '</h2>' . pv_list($l . ':attekintes', $lst('attekintes'), 'p', 'pv-pars')
            . '<div class="pv-eyebrow">' . e($L['resp']) . '</div>' . pv_list($l . ':feladatok', $lst('feladatok'))
            . '<div class="pv-eyebrow">' . e($L['req']) . '</div>' . pv_list($l . ':elvarasok', $lst('elvarasok'))
            . $sec('elony', '<div class="pv-eyebrow">' . e($L['nice']) . '</div>' . pv_list($l . ':elony', $lst('elony')))
            . '</div><div class="pv-facts"><div class="pv-fh">' . e($L['facts']) . '</div>'
            . '<div class="pv-fact"><span>' . e($L['dept']) . '</span><b data-dept="' . $l . '">' . e($deptName) . '</b></div>';
        foreach ($L['f'] as $k => $fl) {
            $row = '<span>' . e($fl) . '</span>' . pv_text($l . ':' . $k, $v($k), 'b');
            $h .= in_array($k, ['nyelv', 'tapasztalat'], true) ? $sec($k, $row, 'pv-fact') : '<div class="pv-fact">' . $row . '</div>';
        }
        $h .= '<span class="pv-btn">' . e($L['apply']) . '</span></div></div>'
            . $sec('kinalunk', '<div class="pv-eyebrow">' . e($L['offerE']) . '</div><h2>' . e($L['offerH']) . '</h2>' . pv_list($l . ':kinalunk', $lst('kinalunk')), 'pv-offer')
            . '</div>';
    }
    return $h . '</div></aside>';
}

// Fordítás AI-val: a prompt a magyar mezőkből készül (admin.js), a választ az angol és német mezőkbe tölti.
function ai_helper(): string
{
    $lim = [];
    foreach (JOB_TEXT as [$k, , , $max]) {
        $lim[$k] = $max;
    }
    foreach (JOB_LISTS as [$k, , , $maxItems, $max]) {
        $lim[$k] = [$maxItems, $max];
    }
    return '<section class="card ai" id="ai" data-limits="' . e((string) json_encode($lim)) . '">'
        . '<div class="ai-head">' . icon('spark') . '<strong>Fordítás AI-val</strong><span class="muted">angol és német</span></div>'
        . '<div class="ai-row"><button type="button" class="small" data-ai="copy">' . icon('copy') . 'Prompt másolása</button>'
        . '<textarea data-ai="in" rows="1" aria-label="Az AI válasza" placeholder="Ide jön az AI válasza"></textarea>'
        . '<button type="button" class="small" data-ai="fill">' . icon('check') . 'Kitöltés</button></div>'
        . '<p class="ai-msg" role="status" aria-live="polite" hidden></p>'
        . '<textarea class="ai-prompt" data-ai="prompt" readonly rows="6" aria-label="Prompt" hidden></textarea></section>';
}

// Webcím mező: a nyelv címelőtagjával, az állás nevéből automatikusan (admin.js), foglaltság-jelzéssel.
// A már megjelent állás webcíme zárolt: a módosítás a régi linket megszünteti.
function slug_field(string $name, string $lang, string $val, bool $locked): string
{
    $id = 'slug-' . $lang;
    $hint = $locked
        ? 'A megjelent hirdetés címe. Ha módosítod, a régi link (megosztások, keresőtalálatok) nem fog működni.'
        : 'Az állás nevéből készül automatikusan. Átírhatod: ékezet nélkül, kisbetűvel, kötőjellel marad meg.';
    return '<div class="slug" data-slug="' . $lang . '"' . ($locked ? ' data-locked' : '') . '>'
        . '<label for="' . $id . '">Webcím</label>'
        . '<div class="slug-row"><span class="slug-pre" aria-hidden="true">debaru.hu' . e(PV_LABELS[$lang]['path']) . '</span>'
        . '<input id="' . $id . '" type="text" name="' . e($name) . '" value="' . e($val) . '" maxlength="180" autocomplete="off" autocapitalize="off" spellcheck="false"'
        . ' aria-describedby="' . $id . '-msg" placeholder="az állás nevéből"' . ($locked ? ' readonly' : '') . '>'
        . ($locked ? '<button type="button" class="small ghost" data-slug-edit hidden>' . icon('edit') . 'Módosítás</button>' : '') . '</div>'
        . '<small class="slug-msg" id="' . $id . '-msg" data-slug-msg data-hint="' . e($hint) . '">' . e($hint) . '</small></div>';
}

function view_edit(array $user, array $j, ?int $index, string $base, array $errs = [], array $all = []): never
{
    $isNew = $index === null;
    $ro = !admin_can($user, $isNew ? 'jobs.create' : 'jobs.edit'); // csak megtekintés
    $pub = admin_can($user, 'jobs.publish');
    $title = is_string($j['hu']['cim'] ?? null) && $j['hu']['cim'] !== '' ? $j['hu']['cim'] : 'Új állás';
    $b = '<div class="head"><a class="iconbtn" href="./" title="Vissza" aria-label="Vissza a listához">' . icon('back') . '</a><h1>' . e($isNew ? 'Új állás' : $title) . '</h1></div>'
        . errors_html($errs) . flash_html() . ($ro ? '<p class="flash note">Csak megtekintés: ehhez az álláshoz nincs szerkesztési jogod.</p>' : '');
    $b .= '<div class="edit-layout"><form method="post" action="./?a=save" class="job" id="jobform">' . admin_csrf_field() . ($ro ? '<fieldset class="ro" disabled>' : '')
        . '<input type="hidden" name="base" value="' . e($base) . '">'
        . '<input type="hidden" name="i" value="' . ($isNew ? '' : $index) . '">';
    // a többi állás webcímei (foglaltság jelzése gépelés közben) és ennek az állásnak a mentett webcímei
    $taken = ['hu' => [], 'en' => [], 'de' => []];
    $orig = $index !== null && is_array($all[$index] ?? null) ? $all[$index] : [];
    foreach ($all as $k => $o) {
        if ($k === $index || !is_array($o)) {
            continue;
        }
        $name = is_string($o['hu']['cim'] ?? null) ? $o['hu']['cim'] : '';
        if (is_string($o['azonosito'] ?? null)) {
            $taken['hu'][$o['azonosito']] = $name;
        }
        foreach (['en', 'de'] as $l) {
            if (is_string($o[$l]['slug'] ?? null)) {
                $taken[$l][$o[$l]['slug']] = $name;
            }
        }
    }
    $b .= '<script type="application/json" id="slug-taken">' . json_encode($taken, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    $b .= '<section class="card"><div class="grid2">';
    $sel = function (string $name, string $label, array $opts, string $cur): string {
        $h = '<label>' . e($label) . ' <span class="req">*</span><select name="' . e($name) . '"><option value="">Válassz…</option>';
        foreach ($opts as $v => $l) {
            $h .= '<option value="' . e($v) . '"' . ($v === $cur ? ' selected' : '') . '>' . e($l) . '</option>';
        }
        return $h . '</select></label>';
    };
    $b .= $sel('terulet', 'Kategória', array_column(job_depts_current(), 'hu', 'kulcs'), (string) ($j['terulet'] ?? ''));
    $b .= $sel('foglalkoztatas', 'Foglalkoztatás', JOB_EMPLOYMENT, (string) ($j['foglalkoztatas'] ?? ''));
    $b .= '<div class="grid2 tight">' . field_text('meghirdetve', 'Meghirdetve', (string) ($j['meghirdetve'] ?? job_today()), true, 10, '', 'date')
        . field_text('hatarido', 'Határidő', (string) ($j['hatarido'] ?? ''), false, 10, '', 'date') . '</div>';
    $b .= '</div><div class="checks"><label class="check"' . ($pub ? '' : ' title="Megjelenítési jog nélkül nem változtatható; az új állás rejtve jön létre."') . '><input type="checkbox" name="aktiv" value="1"'
        . (($j['aktiv'] ?? true) !== false && ($pub || !$isNew) ? ' checked' : '') . ($pub ? '' : ' disabled') . '> Látható a weboldalon</label>';
    $b .= '<label class="check"><input type="checkbox" name="kulfoldi" value="1"' . (!empty($j['kulfoldi']) ? ' checked' : '') . '> Külföldi munka</label></div></section>';
    $b .= photo_picker((string) ($j['kep'] ?? ''));

    foreach (JOB_LANGS as $l => $lname) {
        $blk = is_array($j[$l] ?? null) ? $j[$l] : [];
        $open = $l === 'hu' || $blk !== [];
        if ($l === 'en') {
            $b .= ai_helper();
        }
        $b .= '<details class="card lang" data-lang="' . $l . '"' . ($open ? ' open' : '') . '><summary><span class="flag">' . strtoupper($l) . '</span>' . e($lname)
            . ($l === 'hu' ? '' : ' <span class="opt">elhagyható</span>') . '</summary><div class="grid2">';
        // az állás neve teljes szélességben, alatta a webcíme; utána a többi mező két oszlopban
        [, $cimLabel, $cimReq, $cimMax] = JOB_TEXT[0];
        $slugName = $l === 'hu' ? 'azonosito' : $l . '[slug]';
        $slugVal = (string) ($l === 'hu' ? ($j['azonosito'] ?? '') : ($blk['slug'] ?? ''));
        $origSlug = (string) ($l === 'hu' ? ($orig['azonosito'] ?? '') : ($orig[$l]['slug'] ?? ''));
        $b = substr($b, 0, -strlen('<div class="grid2">')) . '<div class="title-block">'
            . field_text($l . '[cim]', $cimLabel, is_string($blk['cim'] ?? null) ? $blk['cim'] : '', $cimReq, $cimMax)
            . slug_field($slugName, $l, $slugVal, $origSlug !== '' && $slugVal === $origSlug) . '</div><div class="grid2">';
        foreach (array_slice(JOB_TEXT, 1) as [$k, $label, $req, $max]) {
            $b .= field_text($l . '[' . $k . ']', $label, is_string($blk[$k] ?? null) ? $blk[$k] : '', $req, $max);
        }
        $b .= '</div><div class="lists">';
        foreach (JOB_LISTS as [$k, $label, $req, $maxItems, $max]) {
            $b .= list_editor($l, $k, $label, $req, $maxItems, $max, is_array($blk[$k] ?? null) ? $blk[$k] : []);
        }
        $b .= '</div></details>';
    }
    $b .= $ro ? '</fieldset><div class="savebar"><a class="btn ghost" href="./">' . icon('back') . 'Vissza</a></div></form>'
        : '<div class="savebar"><span class="dirty-note">Nem mentett módosítás</span><a class="btn ghost" href="./">Mégse</a><button>' . icon('check') . 'Mentés</button></div></form>';
    $b .= job_preview($j) . '</div>';
    page($isNew ? 'Új állás' : 'Szerkesztés', $b, $user, 'allasok', true);
}

// Megerősítő oldal visszafordíthatatlan műveletekhez. A szerver megerősítés (confirm=1) nélkül nem
// hajtja végre a műveletet, hanem ezt az oldalt adja; böngészőben az admin.js ugyanezt felugró
// ablakban kérdezi meg (data-confirm), és csak OK után küldi el a kérést confirm=1-gyel.
function view_confirm(array $user, string $active, string $title, string $text, string $action, array $fields, string $ok, string $cancelHref): never
{
    $h = '';
    foreach ($fields + ['confirm' => '1'] as $k => $v) {
        $h .= '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">';
    }
    $b = '<div class="narrow-wrap"><div class="card"><h1>' . e($title) . '</h1><p class="muted">' . e($text) . '</p>'
        . '<form method="post" action="./?a=' . e($action) . '">' . admin_csrf_field() . $h
        . '<div class="actions"><a class="btn ghost" href="' . e($cancelHref) . '">Mégse</a><button class="danger">' . e($ok) . '</button></div></form></div></div>';
    page($title, $b, $user, $active);
}

// data-confirm attribútumok egy gombhoz (cím, magyarázat, OK-gomb felirata)
function confirm_attrs(string $title, string $text, string $ok): string
{
    return ' data-confirm="' . e($title) . '" data-confirm-text="' . e($text) . '" data-confirm-ok="' . e($ok) . '"';
}

function view_delete(array $user, array $j, int $i, string $base): never
{
    $title = is_string($j['hu']['cim'] ?? null) ? $j['hu']['cim'] : (string) ($j['azonosito'] ?? '#' . ($i + 1));
    $b = '<div class="narrow-wrap"><div class="card"><h1>Törlöd?</h1><div class="del-job">' . job_thumb($j['kep'] ?? null) . '<strong>' . e($title) . '</strong></div>'
        . '<p class="muted">Az Előzményekből visszaállítható. Ha csak ideiglenesen nem kell, rejtsd el.</p>'
        . '<form method="post" action="./?a=delete">' . admin_csrf_field() . '<input type="hidden" name="i" value="' . $i . '"><input type="hidden" name="base" value="' . e($base) . '"><input type="hidden" name="confirm" value="1">'
        . '<div class="actions"><a class="btn ghost" href="./">Mégse</a><button class="danger">' . icon('trash') . 'Törlés</button></div></form></div></div>';
    page('Törlés', $b, $user, 'allasok');
}

// Kategóriák: a területek listája, soronként szerkeszthető HU/EN/DE névvel.
function view_depts(array $user, array $loaded, string $err = '', array $draft = []): never
{
    $b = '<div class="head"><h1>Kategóriák <span class="count">' . count(job_depts_current()) . '</span></h1></div>'
        . ($err !== '' ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . flash_html();
    if ($loaded['raw_error'] || !is_array($loaded['data'])) {
        page('Kategóriák', $b . '<p class="flash err">Az állásfájl hibás. Az Előzmények oldalon visszaállíthatsz egy korábbi állapotot.</p>', $user, 'kategoriak');
    }
    $use = [];
    foreach ($loaded['data']['allasok'] as $j) {
        if (is_array($j) && is_string($j['terulet'] ?? null)) {
            $use[$j['terulet']] = ($use[$j['terulet']] ?? 0) + 1;
        }
    }
    [, $fileErrs] = job_depts_check($loaded['data']);
    foreach ($fileErrs as $fe) {
        $b .= '<p class="flash err">A fájlban: ' . e($fe) . '</p>';
    }
    $depts = job_depts_current();
    $n = count($depts);
    $hidden = admin_csrf_field() . '<input type="hidden" name="base" value="' . e($loaded['hash']) . '">';
    $in = fn (string $l, string $v, string $label) => '<input name="' . $l . '" value="' . e($v) . '" maxlength="' . JOB_DEPT_NAME_MAX . '" required aria-label="' . e($label) . '" placeholder="' . e($label) . '">';
    $manage = admin_can($user, 'depts.manage');
    $b .= ($manage ? '' : '<fieldset class="ro" disabled>') . '<div class="card depts"><div class="dept-row dept-head"><span>Magyar</span><span>Angol</span><span>Német</span><span class="right">Állás</span><span></span></div>';
    foreach ($depts as $i => $d) {
        $c = $use[$d['kulcs']] ?? 0;
        $b .= '<form method="post" action="./?a=dept" class="dept-row">' . $hidden . '<input type="hidden" name="k" value="' . e($d['kulcs']) . '" data-key>'
            . $in('hu', $d['hu'], 'Magyar név') . $in('en', $d['en'], 'Angol név') . $in('de', $d['de'], 'Német név')
            . '<span class="right"><span class="count' . ($c ? '' : ' zero') . '" title="' . $c . ' állás">' . $c . '</span></span><span class="dept-acts">'
            . '<button class="iconbtn save-ic" name="op" value="save" title="Mentés" aria-label="Mentés: ' . e($d['hu']) . '" data-row-save>' . icon('check') . '</button>'
            . '<button class="iconbtn" name="op" value="up" title="Feljebb" aria-label="Feljebb: ' . e($d['hu']) . '"' . ($i === 0 ? ' disabled' : '') . ' formnovalidate>' . icon('up') . '</button>'
            . '<button class="iconbtn" name="op" value="down" title="Lejjebb" aria-label="Lejjebb: ' . e($d['hu']) . '"' . ($i === $n - 1 ? ' disabled' : '') . ' formnovalidate>' . icon('down') . '</button>'
            . '<button class="iconbtn danger-ic" name="op" value="del" title="' . ($c ? 'Használatban, nem törölhető' : 'Törlés') . '" aria-label="Törlés: ' . e($d['hu']) . '"' . ($c || $n <= 1 ? ' disabled' : '') . ' formnovalidate'
            . confirm_attrs('Törlöd ezt a kategóriát?', '„' . $d['hu'] . '” kategória törlődik (magyar, angol és német névvel együtt).', 'Törlés') . '>' . icon('trash') . '</button>'
            . '</span></form>';
    }
    if ($n < JOB_MAX_DEPTS && $manage) {
        $b .= '<form method="post" action="./?a=dept" class="dept-row dept-new">' . $hidden . '<input type="hidden" name="op" value="add">'
            . $in('hu', (string) ($draft['hu'] ?? ''), 'Új kategória (magyar)') . $in('en', (string) ($draft['en'] ?? ''), 'Angol név') . $in('de', (string) ($draft['de'] ?? ''), 'Német név')
            . '<span></span><span class="dept-acts"><button class="small">' . icon('plus') . 'Hozzáadás</button></span></form>';
    }
    $b .= '</div>' . ($manage ? '' : '</fieldset>') . '<p class="muted small">A szűrő és az állásoldal ezeket a neveket mutatja. Használatban lévő kategória nem törölhető.'
        . ($manage ? '' : ' A kategóriák módosításához nincs jogod.') . '</p>';
    page('Kategóriák', $b, $user, 'kategoriak');
}


const HISTORY_PER_PAGE = 30;
const HISTORY_DETAIL_MAX = 300_000; // egy sor részleteinek felső mérete (bájt)

// Az előzmény-fájlnévben a felhasználó e-mail címe írásjelek nélkül szerepel; a megjelenítéshez a nevét keressük meg.
function history_who(string $raw): string
{
    $u = $raw !== '' ? admin_find_user($raw) : null;
    return $u ? (string) (($u['name'] ?? '') !== '' ? $u['name'] : $u['username']) : $raw;
}

// A visszavonás megerősítő szövege: hány módosítás vész el, és melyik az első.
function history_undo_text(int $n, array $changes): string
{
    $what = $changes[0] . (count($changes) > 1 ? ' (és még ' . (count($changes) - 1) . ' változás)' : '');
    return ($n > 1
        ? 'Ez a módosítás („' . $what . '”) és az utána következő ' . ($n - 1) . ' módosítás is visszavonódik: az állások a módosítás előtti állapotra állnak vissza.'
        : 'Ez a módosítás („' . $what . '”) visszavonódik: az állások a módosítás előtti állapotra állnak vissza.')
        . ' A mostani állapot is bekerül az előzmények közé, így ez is visszavonható.';
}

// Szövegek szavankénti különbsége: törölt rész <del>, új rész <ins>.
function diff_words_html(string $old, string $new): string
{
    $tok = fn (string $x) => preg_split('/(\s+)/u', $x, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $html = '';
    $cur = null;
    $buf = '';
    $close = function () use (&$html, &$cur, &$buf) {
        if ($buf !== '') {
            $html .= $cur === '-' ? '<del>' . e($buf) . '</del>' : ($cur === '+' ? '<ins>' . e($buf) . '</ins>' : e($buf));
        }
        $buf = '';
    };
    foreach (diff_seq($tok($old), $tok($new)) as [$op, $t]) {
        if ($op !== $cur) {
            $close();
            $cur = $op;
        }
        $buf .= $t;
    }
    $close();
    return $html;
}

// Egy módosítás mezőnkénti részletei (lenyitható blokk tartalma).
function change_rows_html(array $rows): string
{
    $h = '';
    foreach ($rows as $r) {
        $h .= '<div class="df"><div class="df-label">' . e($r['label']) . '</div>';
        if ($r['type'] === 'value') {
            $h .= '<div class="df-val"><del>' . e($r['old']) . '</del> → <ins>' . e($r['new']) . '</ins></div>';
        } elseif ($r['type'] === 'text') {
            $h .= '<div class="df-text">' . ($r['old'] === '' ? '<ins>' . e($r['new']) . '</ins>' : ($r['new'] === '' ? '<del>' . e($r['old']) . '</del>' : diff_words_html($r['old'], $r['new']))) . '</div>';
        } else {
            $h .= '<ul class="df-list">';
            $ops = diff_list($r['old'], $r['new']);
            for ($i = 0, $n = count($ops); $i < $n; $i++) {
                $op = $ops[$i];
                if ($op[0] === '=') {
                    // a változatlan sorokból csak a változások melletti látszik, a többi összevonva
                    $run = 0;
                    while ($i + $run < $n && $ops[$i + $run][0] === '=') {
                        $run++;
                    }
                    $head = $i > 0;              // közvetlenül egy változás után: az első látszik
                    $tail = $i + $run < $n;      // közvetlenül egy változás előtt: az utolsó látszik
                    $shown = (int) $head + (int) $tail;
                    if ($run <= $shown + 1) {
                        for ($k = 0; $k < $run; $k++) {
                            $h .= '<li class="same">' . e($ops[$i + $k][1]) . '</li>';
                        }
                    } else {
                        $h .= ($head ? '<li class="same">' . e($op[1]) . '</li>' : '')
                            . '<li class="skip">… ' . ($run - $shown) . ' változatlan sor</li>'
                            . ($tail ? '<li class="same">' . e($ops[$i + $run - 1][1]) . '</li>' : '');
                    }
                    $i += $run - 1;
                } elseif ($op[0] === '-') {
                    $h .= '<li class="rm"><del>' . e($op[1]) . '</del></li>';
                } elseif ($op[0] === '+') {
                    $h .= '<li class="add"><ins>' . e($op[1]) . '</ins></li>';
                } else {
                    $h .= '<li class="mod">' . diff_words_html($op[1], $op[2]) . '</li>';
                }
            }
            $h .= '</ul>';
        }
        $h .= '</div>';
    }
    return $h;
}

function view_history(array $user, array $loaded): never
{
    $b = '<div class="head"><h1>Előzmények</h1></div>' . flash_html();
    $h = jobs_history();
    if (!$h) {
        page('Előzmények', $b . '<p class="empty">Még nincs előzmény.</p>', $user, 'elozmenyek');
    }
    $pages = max(1, (int) ceil(count($h) / HISTORY_PER_PAGE));
    $page = min($pages, max(1, (int) (is_string($_GET['p'] ?? null) ? $_GET['p'] : 1)));
    $from = ($page - 1) * HISTORY_PER_PAGE;
    $rows = array_slice($h, $from, HISTORY_PER_PAGE);

    $b .= '<p class="muted hist-help">Minden sor egy módosítás, a legújabb van felül. A <strong>Visszavonás</strong> az adott módosítást és az összes utána következőt visszavonja.</p>'
        . '<div class="tablewrap"><table class="list hist"><thead><tr><th>Időpont</th><th>Ki</th><th>Mi változott</th><th></th></tr></thead><tbody>';
    // az i. módosítás utáni állapot: az eggyel újabb előzmény, a legújabbnál a mostani fájl
    $after = $from === 0 ? $loaded['data'] : jobs_history_read($h[$from - 1]['file']);
    foreach ($rows as $k => $r) {
        $i = $from + $k;
        $before = jobs_history_read($r['file']);
        $items = jobs_changes($before, $after);
        $changes = array_column($items, 'text');
        $same = hash_equals($loaded['hash'], (string) $r['hash']);
        $b .= '<tr><td class="nowrap">' . e(substr($r['date'], 0, 16)) . '</td><td>' . e(history_who($r['user'])) . '</td><td><ul class="chg">';
        foreach ($changes as $n => $c) {
            $b .= '<li>' . ($n === 0 && $r['action'] === 'restore' ? '<span class="badge muted">Visszavonás miatt</span> ' : '') . e($c) . '</li>';
        }
        $b .= '</ul>';
        $more = '';
        foreach ($items as $it) {
            if ($it['rows']) {
                $more .= (count($items) > 1 ? '<div class="df-job">' . e(strtok($it['text'], ':')) . '</div>' : '') . change_rows_html($it['rows']);
            }
        }
        if (strlen($more) > HISTORY_DETAIL_MAX) { // óriási módosítás: ne legyen több MB-os az oldal
            $more = '<p class="muted small">Ez a módosítás túl nagy a részletes megjelenítéshez. Az összefoglaló fent látható.</p>';
        }
        if ($more !== '') {
            $b .= '<details class="chg-more"><summary>Részletek</summary>' . $more . '</details>';
        }
        $b .= '</td><td class="right nowrap">';
        if ($same) {
            $b .= '<span class="muted small" title="Ez az állapot megegyezik a mostanival, nincs mit visszavonni.">Egyezik a mostanival</span>';
        } elseif ($before !== null && admin_can($user, 'history.restore')) {
            $b .= '<form method="post" action="./?a=restore">' . admin_csrf_field() . '<input type="hidden" name="file" value="' . e($r['file']) . '">'
                . '<input type="hidden" name="base" value="' . e($loaded['hash']) . '">'
                . '<button class="small ghost"' . confirm_attrs('Visszavonod ezt a módosítást?', history_undo_text($i + 1, $changes), 'Visszavonás') . '>'
                . icon('history') . 'Visszavonás</button></form>';
        }
        $b .= '</td></tr>';
        $after = $before;
    }
    $b .= '</tbody></table></div>';
    if ($pages > 1) {
        $url = fn (int $n) => './?a=history' . ($n > 1 ? '&p=' . $n : '');
        $nav = '<nav class="pager" aria-label="Lapozás">';
        $nav .= $page > 1 ? '<a class="btn small ghost" href="' . e($url($page - 1)) . '" rel="prev">‹ Újabbak</a>' : '<span class="btn small ghost off">‹ Újabbak</span>';
        for ($n = 1; $n <= $pages; $n++) {
            $nav .= $n === $page ? '<span class="pg cur" aria-current="page">' . $n . '</span>' : '<a class="pg" href="' . e($url($n)) . '">' . $n . '</a>';
        }
        $nav .= $page < $pages ? '<a class="btn small ghost" href="' . e($url($page + 1)) . '" rel="next">Régebbiek ›</a>' : '<span class="btn small ghost off">Régebbiek ›</span>';
        $b .= $nav . '</nav>';
    }
    page('Előzmények', $b, $user, 'elozmenyek');
}

const AUDIT_DETAIL_KEYS = ['jog' => 'jog', 'szerep' => 'szerepkör', 'nev' => 'név', 'regi' => 'régi', 'hibak_1_ora' => 'hibák az elmúlt órában', 'maradt' => 'maradt', 'reason' => 'ok', 'tried' => 'próbált név', 'uj' => 'új', 'kit' => 'kit', 'mod' => 'mód', 'origin' => 'honnan', 'id' => 'állás', 'file' => 'fájl', 'terulet' => 'kategória', 'muvelet' => 'művelet'];
const AUDIT_DETAIL_VALUES = ['password' => 'gyenge jelszó', 'code' => 'hibás kód', 'token' => 'érvénytelen meghívó', 'new' => 'új fiók', 'reset' => 'új meghívó',
    'add' => 'hozzáadás', 'save' => 'mentés', 'up' => 'feljebb', 'down' => 'lejjebb', 'del' => 'törlés'];

const AUDIT_PER_PAGE = 50;

// A napló szűrői a GET-paraméterekből, szerveroldalon ellenőrizve (ami nem érvényes, az üres).
function audit_filters(): array
{
    $g = fn (string $k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $date = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : '';
    $ev = $g('ev');
    $u = strtolower($g('u'));
    return [
        'd1' => $date($g('d1')),
        'd2' => $date($g('d2')),
        'u' => $u === '-' || $u === 'cli' || admin_valid_address($u) ? $u : '', // törölt fiók is szűrhető
        'ev' => $ev === 'warn' || isset(AUDIT_EVENTS[$ev]) ? $ev : '',
        'cat' => isset(AUDIT_CATEGORIES[$g('cat')]) ? $g('cat') : '',
        'q' => mb_substr(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $g('q')) ?? '', 0, 80),
        'ip' => mb_substr(preg_replace('/[^0-9a-fA-F:.]/', '', $g('ip')) ?? '', 0, 45),
    ];
}

function audit_detail_text(array $r): string
{
    $det = [];
    foreach ((is_array($r['detail'] ?? null) ? $r['detail'] : []) as $k => $v) {
        $v = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
        $det[] = (AUDIT_DETAIL_KEYS[$k] ?? $k) . ': ' . (AUDIT_DETAIL_VALUES[$v] ?? $v);
    }
    return implode(', ', $det);
}

function view_audit(array $user): never
{
    $f = audit_filters();
    $page = max(1, min(100000, (int) (is_string($_GET['p'] ?? null) ? $_GET['p'] : 1)));
    [$rows, $total] = admin_audit_query($f, $page, AUDIT_PER_PAGE);
    $pages = max(1, (int) ceil($total / AUDIT_PER_PAGE));
    if ($page > $pages) {
        [$rows, $total] = admin_audit_query($f, $page = $pages, AUDIT_PER_PAGE);
    }
    $active = array_filter($f, fn ($v) => $v !== '');
    $url = fn (int $p) => './?' . http_build_query(['a' => 'audit'] + $active + ($p > 1 ? ['p' => $p] : []));

    // szűrősor a táblázat fejlécében (a mezők a táblázat előtti űrlaphoz tartoznak: form="af")
    $opt = fn (string $v, string $l, string $cur) => '<option value="' . e($v) . '"' . ($v === $cur ? ' selected' : '') . '>' . e($l) . '</option>';
    $users = '<select name="u" form="af" aria-label="Szűrés: ki">' . $opt('', 'Mindenki', $f['u']);
    foreach (admin_users() as $u) {
        $users .= $opt(strtolower((string) $u['username']), (string) $u['username'], $f['u']);
    }
    $users .= $opt('cli', 'cli (parancssor)', $f['u']) . $opt('-', '(nincs belépve)', $f['u']) . '</select>';
    $cats = '<select name="cat" form="af" aria-label="Szűrés: kategória">' . $opt('', 'Minden kategória', $f['cat']);
    foreach (AUDIT_CATEGORIES as $k => $l) {
        $cats .= $opt($k, $l, $f['cat']);
    }
    $cats .= '</select>';
    $events = '<select name="ev" form="af" aria-label="Szűrés: esemény">' . $opt('', 'Minden esemény', $f['ev']) . $opt('warn', 'Csak figyelmeztetések', $f['ev']);
    foreach (AUDIT_CATEGORIES as $ck => $cl) {
        $grp = array_filter(AUDIT_EVENTS, fn ($e) => $e[0] === $ck);
        if (!$grp) {
            continue;
        }
        uasort($grp, fn ($x, $y) => strcoll($x[2], $y[2]));
        $events .= '<optgroup label="' . e($cl) . '">';
        foreach ($grp as $k => $ev) {
            $events .= $opt($k, $ev[2], $f['ev']);
        }
        $events .= '</optgroup>';
    }
    $events .= '</select>';
    $filters = '<tr class="filters">'
        . '<th><span class="dr"><input type="date" name="d1" form="af" value="' . e($f['d1']) . '" aria-label="Dátumtól (nem kötelező)" title="Dátumtól (nem kötelező)">'
        . '<span class="dash" aria-hidden="true">–</span><input type="date" name="d2" form="af" value="' . e($f['d2']) . '" aria-label="Dátumig (nem kötelező)" title="Dátumig (nem kötelező)"></span></th>'
        . '<th>' . $users . '</th><th class="ev-filters">' . $cats . $events . '</th>'
        . '<th><input type="search" name="q" form="af" value="' . e($f['q']) . '" placeholder="Keresés a részletekben" aria-label="Keresés"></th>'
        . '<th><input type="search" name="ip" form="af" value="' . e($f['ip']) . '" placeholder="IP" aria-label="Szűrés: IP" inputmode="decimal"></th></tr>';

    $from = $total ? ($page - 1) * AUDIT_PER_PAGE + 1 : 0;
    // a láncolt ujjlenyomat ellenőrzése (a legutóbbi 2000 soron): utólagos módosítás vagy törlés kimutatható
    $bad = admin_audit_verify(2000);
    $seal = $bad === null
        ? '<span class="badge ok" title="A naplósorok láncolt ujjlenyomata ép: utólag egyik sort sem módosították vagy törölték (a legutóbbi 2000 soron ellenőrizve).">' . icon('check') . 'Sértetlen</span>'
        : '<span class="badge err" title="' . e('#' . $bad['id'] . ': ' . $bad['why']) . '">' . icon('alert') . 'Módosítás nyoma a #' . $bad['id'] . '. sornál</span>';
    $b = '<div class="head"><h1>Napló</h1>' . $seal . '</div>'
        . '<form id="af" method="get" action="./" class="audit-bar"><input type="hidden" name="a" value="audit">'
        . '<span class="muted">' . ($total ? $from . '-' . ($from + count($rows) - 1) . ' / ' . $total . ' bejegyzés' : 'Nincs találat') . ($active ? ' (szűrve)' : '') . '</span>'
        . '<span class="audit-bar-acts">' . ($active ? '<a class="btn small ghost" href="./?a=audit">Szűrők törlése</a>' : '')
        . '<button class="small">' . icon('search') . 'Szűrés</button></span></form>'
        . '<div class="tablewrap"><table class="list audit"><thead><tr><th>Időpont</th><th>Ki</th><th>Esemény</th><th>Részlet</th><th>IP</th></tr>' . $filters . '</thead><tbody>';
    foreach ($rows as $r) {
        $act = (string) ($r['action'] ?? '');
        $b .= '<tr' . (!empty($r['warn']) ? ' class="warnrow"' : '') . '><td class="nowrap">' . e(substr((string) ($r['t'] ?? ''), 0, 16)) . '</td><td>' . e($r['user'] ?? '') . '</td><td>'
            . e($r['label'] ?? audit_label($act)) . '</td><td class="muted">' . e(audit_detail_text($r)) . '</td><td class="muted ipcell">' . e($r['ip'] ?? '')
            . (($dev = (string) ($r['device'] ?? '')) !== '' ? '<small>' . e($dev) . '</small>' : '') . '</td></tr>';
    }
    if (!$rows) {
        $b .= '<tr><td colspan="5" class="noresult">' . ($active ? 'Nincs a szűrésnek megfelelő bejegyzés.' : 'A napló üres.') . '</td></tr>';
    }
    $b .= '</tbody></table></div>';

    // lapozó: első, előző, a környező oldalszámok, következő, utolsó
    if ($pages > 1) {
        $nav = '<nav class="pager" aria-label="Lapozás">';
        $nav .= $page > 1 ? '<a class="btn small ghost" href="' . e($url($page - 1)) . '" rel="prev">‹ Előző</a>' : '<span class="btn small ghost off">‹ Előző</span>';
        $nums = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages], fn ($n) => $n >= 1 && $n <= $pages));
        sort($nums);
        $prev = 0;
        foreach ($nums as $n) {
            if ($n - $prev > 1) {
                $nav .= '<span class="gap">…</span>';
            }
            $nav .= $n === $page ? '<span class="pg cur" aria-current="page">' . $n . '</span>' : '<a class="pg" href="' . e($url($n)) . '">' . $n . '</a>';
            $prev = $n;
        }
        $nav .= $page < $pages ? '<a class="btn small ghost" href="' . e($url($page + 1)) . '" rel="next">Következő ›</a>' : '<span class="btn small ghost off">Következő ›</span>';
        $b .= $nav . '</nav>';
    }
    page('Napló', $b, $user, 'naplo');
}

function view_users(array $user, string $err = ''): never
{
    $names = rbac_role_names();
    $grantable = array_filter($names, fn ($k) => rbac_can_grant($user, (string) $k), ARRAY_FILTER_USE_KEY);
    $canRole = admin_can($user, 'users.role');
    $b = '<div class="head"><h1>Felhasználók</h1></div>' . flash_html() . ($err ? '<p class="flash err">' . e($err) . '</p>' : '');
    $b .= '<div class="tablewrap"><table class="list users"><thead><tr><th>Név</th><th>E-mail</th><th>Szerepkör</th><th>Állapot</th><th>Utolsó belépés</th><th></th></tr></thead><tbody>';
    $users = admin_users();
    foreach ($users as $u) {
        $st = !empty($u['disabled']) ? '<span class="badge err">Letiltva</span>'
            : (!empty($u['invite']) ? '<span class="badge warn">Meghívó függőben</span>' : '<span class="badge ok">Aktív</span>');
        $role = rbac_role_of($u);
        $self = strtolower((string) $u['username']) === strtolower((string) $user['username']);
        $manage = rbac_can_manage($user, $u);
        // az utolsó működő super admin védett (nem törölhető, nem tiltható le, nem fokozható le)
        $lastSuper = rbac_is_super($u) && admin_is_active($u) && rbac_active_supers($users, (string) $u['username']) < 1;
        $hidden = admin_csrf_field() . '<input type="hidden" name="username" value="' . e($u['username']) . '">';
        if ($canRole && $manage && !$lastSuper) {
            $opts = '';
            foreach ($grantable + [$role => $names[$role] ?? $role] as $k => $l) {
                $opts .= '<option value="' . e((string) $k) . '"' . ($k === $role ? ' selected' : '') . '>' . e($l) . '</option>';
            }
            $roleCell = '<form method="post" action="./?a=user_role" class="role-form">' . $hidden . '<select name="role" aria-label="' . e('Szerepkör: ' . $u['username']) . '">' . $opts . '</select>'
                . '<button class="small ghost">Mentés</button></form>';
        } else {
            $roleCell = '<span class="badge ' . ($role === ROLE_SUPER ? 'ok' : 'muted') . '">' . e($names[$role] ?? $role) . '</span>'
                . ($lastSuper ? ' <small class="muted" title="Az utolsó működő super admin nem törölhető, nem tiltható le és nem fokozható le.">védett</small>' : '');
        }
        $b .= '<tr><td><strong>' . e($u['name'] ?? '') . '</strong>' . (!empty($u['external']) ? ' <small class="muted" title="Nem @' . e(admin_email_domain()) . ' cím (parancssorból felvett fiók)">külső cím</small>' : '') . '</td>'
            . '<td class="muted">' . e($u['username']) . '</td><td>' . $roleCell . '</td><td>' . $st . '</td><td class="muted">'
            . e(!empty($u['last_login']) ? date('Y.m.d. H:i', (int) $u['last_login']) : '-') . '</td><td class="right acts-inline">';
        if ($self) {
            $b .= '<span class="muted">te</span>';
        } elseif ($manage) {
            $act = fn (string $a, string $l, string $cls = 'small ghost', string $conf = '') => '<form method="post" action="./?a=' . $a . '">' . $hidden
                . '<button class="' . $cls . '"' . $conf . '>' . e($l) . '</button></form>';
            $who = ($u['name'] ?? '') !== '' ? $u['name'] . ' (' . $u['username'] . ')' : $u['username'];
            if (admin_can($user, 'users.reset')) {
                $b .= $act('user_reset', 'Új meghívó', 'small ghost', confirm_attrs('Új meghívót küldesz?', $who . ' jelenlegi jelszava, 2FA-kódja és tartalékkódjai azonnal érvényüket vesztik, minden eszközön kijelentkezik. Az új meghívót e-mailben kapja meg.', 'Új meghívó küldése'));
            }
            if (admin_can($user, 'users.disable') && !$lastSuper) {
                $b .= empty($u['disabled'])
                    ? $act('user_disable', 'Letiltás', 'small danger', confirm_attrs('Letiltod ezt a fiókot?', $who . ' nem tud többé belépni, és minden eszközön azonnal kijelentkezik. Később újra engedélyezhető.', 'Letiltás'))
                    : $act('user_enable', 'Engedélyezés');
            }
            if (admin_can($user, 'users.delete') && !$lastSuper) {
                $b .= $act('user_delete', 'Törlés', 'small danger', confirm_attrs('Véglegesen törlöd ezt a fiókot?', $who . ' fiókja végleg törlődik: nem tud belépni, és nem állítható vissza (újra meghívni lehet). A neve a naplóban és az előzményekben megmarad.', 'Végleges törlés'));
            }
        }
        $b .= '</td></tr>';
    }
    $b .= '</tbody></table></div>';
    if (admin_can($user, 'users.invite') && $grantable) {
        $opts = '<option value="">Válassz…</option>';
        foreach ($grantable as $k => $l) {
            $opts .= '<option value="' . e((string) $k) . '">' . e($l) . '</option>';
        }
        $b .= '<section class="card"><h2>Új felhasználó</h2><form method="post" action="./?a=user_invite" class="inline">' . admin_csrf_field()
            . '<label>Név<input name="name" required maxlength="80" placeholder="Kovács Anna"></label>'
            . '<label>E-mail cím<input type="email" name="username" required maxlength="80" autocomplete="off" pattern="[^@\s]+@' . e(preg_quote(admin_email_domain(), '/')) . '" placeholder="kovacs.anna@' . e(admin_email_domain()) . '"></label>'
            . '<label>Szerepkör<select name="role" required>' . $opts . '</select></label>'
            . '<button>' . icon('plus') . 'Meghívó küldése</button></form>'
            . '<p class="pw-rules">Csak @' . e(admin_email_domain()) . ' cím lehet. A meghívó link e-mailben megy a megadott címre (a képernyőn nem jelenik meg), 72 óráig érvényes, egyszer használható. Aktiváláskor a meghívott és te is visszaigazoló levelet kaptok.'
            . (rbac_is_super($user) ? '' : ' Csak olyan szerepkört adhatsz, amelynek minden joga neked is megvan.') . '</p></section>';
    }
    page('Felhasználók', $b, $user, 'felhasznalok');
}

// Jogosultsági mátrix: sorok a jogok, oszlopok a szerepkörök. A Super admin oszlopa rögzített.
function view_roles(array $user, string $err = ''): never
{
    $roles = rbac_roles();
    $isSuper = rbac_is_super($user);
    $mine = rbac_role_perms(rbac_role_of($user));
    $count = [];
    foreach (admin_users() as $u) {
        if (is_array($u)) {
            $count[rbac_role_of($u)] = ($count[rbac_role_of($u)] ?? 0) + 1;
        }
    }
    // nem super admin csak a nála nem több jogú, nem saját szerepkört szerkesztheti
    $editable = fn (array $r) => $isSuper || ($r['key'] !== rbac_role_of($user) && !array_diff($r['perms'], $mine));
    $b = '<div class="head"><h1>Jogosultságok</h1></div>' . flash_html() . ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '')
        . '<p class="muted hist-help">Oszloponként egy szerepkör: pipáld be, mihez férjen hozzá. A <strong>Super admin</strong> mindenhez hozzáfér, ez nem módosítható. '
        . 'Csak super admin vehet fel, módosíthat vagy törölhet super admint, és az utolsó működő super admin védett.</p>'
        . '<form method="post" action="./?a=roles" class="roles-form">' . admin_csrf_field() . '<input type="hidden" name="base" value="' . e(rbac_hash()) . '">'
        . '<button class="mx-default" tabindex="-1" aria-hidden="true">Mentés</button>' // Enter = mentés (nem az első törlés gomb)
        . '<div class="tablewrap"><table class="list matrix"><thead><tr><th>Jogosultság</th><th class="mx-col"><span class="mx-name fixed">Super admin</span><small>' . (int) ($count[ROLE_SUPER] ?? 0) . ' fő</small></th>';
    foreach ($roles as $r) {
        $ed = $editable($r);
        $b .= '<th class="mx-col"><input class="mx-name" name="name[' . e($r['key']) . ']" value="' . e($r['name']) . '" maxlength="' . ROLE_NAME_MAX . '" required aria-label="Szerepkör neve"' . ($ed ? '' : ' disabled') . '>'
            . '<small>' . (int) ($count[$r['key']] ?? 0) . ' fő'
            . ($ed && empty($count[$r['key']]) ? ' <button class="linkbtn danger-txt" name="del" value="' . e($r['key']) . '" formnovalidate'
                . confirm_attrs('Törlöd ezt a szerepkört?', '„' . $r['name'] . '” szerepkör törlődik. Egyik felhasználó sem használja.', 'Törlés') . '>törlés</button>' : '')
            . '</small></th>';
    }
    $b .= '</tr></thead><tbody>';
    $group = '';
    foreach (PERMS as $p => [$g, $label]) {
        if ($g !== $group) {
            $b .= '<tr class="mx-group"><th colspan="' . (count($roles) + 2) . '">' . e($g) . '</th></tr>';
            $group = $g;
        }
        $b .= '<tr><td>' . e($label) . '</td><td class="mx-cell"><input type="checkbox" checked disabled aria-label="' . e('Super admin: ' . $label) . '"></td>';
        foreach ($roles as $r) {
            $on = in_array($p, $r['perms'], true);
            $ed = $editable($r) && ($isSuper || in_array($p, $mine, true) || !$on);
            $b .= '<td class="mx-cell"><input type="checkbox" name="perm[' . e($r['key']) . '][]" value="' . e($p) . '"' . ($on ? ' checked' : '')
                . ($ed && ($isSuper || in_array($p, $mine, true)) ? '' : ' disabled') . ' aria-label="' . e($r['name'] . ': ' . $label) . '">'
                // letiltott, de bejelölt doboz nem küldődik el: rejtett mezővel megmarad
                . (!($ed && ($isSuper || in_array($p, $mine, true))) && $on ? '<input type="hidden" name="perm[' . e($r['key']) . '][]" value="' . e($p) . '">' : '') . '</td>';
        }
        $b .= '</tr>';
    }
    $b .= '</tbody></table></div>'
        . '<div class="roles-foot">' . (count($roles) < ROLE_MAX ? '<label class="new-role">Új szerepkör<input name="new_name" maxlength="' . ROLE_NAME_MAX . '" placeholder="pl. HR munkatárs"></label>' : '')
        . '<button>' . icon('check') . 'Mentés</button></div></form>';
    page('Jogosultságok', $b, $user, 'jogosultsagok');
}

function view_account(array $user, string $err = '', ?array $codes = null): never
{
    $b = '<div class="head"><h1>Fiókom</h1></div>' . flash_html() . ($err ? '<p class="flash err">' . e($err) . '</p>' : '');
    if ($codes) {
        $b .= recovery_html($codes);
    }
    $left = count($user['recovery'] ?? []);
    $b .= '<div class="grid-cards"><section class="card"><h2>Jelszócsere</h2><form method="post" action="./?a=password">' . admin_csrf_field()
        . '<label>Jelenlegi jelszó' . pw_input('current', 'current-password') . '</label>'
        . '<label>Új jelszó' . pw_input('new1', 'new-password', true) . '</label>' . pw_rules()
        . '<label>Új jelszó még egyszer' . pw_input('new2', 'new-password') . '</label>'
        . '<button>Mentés</button></form></section>';
    $b .= '<div class="stack"><section class="card"><h2>Tartalékkódok</h2><p class="big">' . $left . ' <span class="muted">/ 10 felhasználatlan</span></p>'
        . '<form method="post" action="./?a=recovery">' . admin_csrf_field() . '<button class="ghost">Új kódok</button></form></section>';
    $b .= '<section class="card"><h2>Minden eszköz</h2><form method="post" action="./?a=logout_all">' . admin_csrf_field() . '<button class="danger">' . icon('logout') . 'Kijelentkeztetés mindenhonnan</button></form></section></div></div>';
    page('Fiókom', $b, $user, 'fiok');
}

function recovery_html(array $codes): string
{
    $h = '<div class="flash ok rc"><div class="rc-head"><strong>Tartalékkódok</strong>'
        . '<button type="button" class="small ghost" data-copy-codes hidden>' . icon('copy') . '<span>Másolás</span></button></div>'
        . '<p>Ha elveszik a telefonod, ezekkel tudsz belépni (a 6 jegyű kód helyett). Csak most látszanak, mindegyik egyszer használható: '
        . 'mentsd el jelszókezelőbe, vagy írd le, és tedd biztos helyre.</p><ol class="codes">';
    foreach ($codes as $c) {
        $h .= '<li><span class="code-v">' . e($c) . '</span></li>';
    }
    return $h . '</ol></div>';
}

function view_enroll(array $u, string $token, string $secret, string $err = ''): never
{
    $uri = totp_uri($secret, $u['username'], ADMIN_ISSUER);
    require_once __DIR__ . '/qr.php';
    $b = '<p class="muted">Szia ' . e($u['name'] ?: $u['username']) . '! A fiókod: <strong>' . e($u['username']) . '</strong></p>'
        . ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '')
        . '<h2><span class="step">1</span>Olvasd be a Google Authenticatorral</h2>'
        . '<div class="qr">' . Qr::svg($uri, 5) . '</div>'
        . '<details class="help"><summary>Nem tudom beolvasni</summary><p><em>Beállítókulcs megadása</em>, fiók: <strong>' . e(ADMIN_ISSUER . ' (' . $u['username'] . ')') . '</strong>, időalapú, kulcs:</p><p class="mono">'
        . e(trim(chunk_split($secret, 4, ' '))) . '</p></details>'
        . '<h2><span class="step">2</span>Jelszó és kód</h2><form method="post" action="./?a=enroll">' . admin_csrf_field()
        . '<input type="hidden" name="t" value="' . e($token) . '">'
        . '<input type="text" name="username" value="' . e($u['username']) . '" autocomplete="username" hidden>'
        . '<label>Új jelszó' . pw_input('new1', 'new-password', true) . '</label>' . pw_rules()
        . '<label>Jelszó még egyszer' . pw_input('new2', 'new-password') . '</label>'
        . '<label>6 jegyű kód<input name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="8" class="code" placeholder="000000"></label>'
        . '<button class="wide">Beállítás befejezése</button></form>';
    page('Fiók beállítása', auth_card('Fiók beállítása', $b));
}
