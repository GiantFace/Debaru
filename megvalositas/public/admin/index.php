<?php
// Debaru admin: belépés (jelszó + Google Authenticator), állások szerkesztése, előzmények,
// napló, felhasználók. Leírás és biztonsági beállítások: ADMIN.md.
declare(strict_types=1);

require_once __DIR__ . '/lib/core.php';
require_once __DIR__ . '/lib/jobs.php';
require_once __DIR__ . '/lib/views.php';

admin_gate();
admin_session_start();

$a = is_string($_GET['a'] ?? null) ? $_GET['a'] : '';
if ($a === 'enroll') {
    header('Referrer-Policy: no-referrer'); // a meghívó tokenje az URL-ben van: ne menjen tovább
}
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
// a belépő és a fiókbeállító oldal lejárt űrlapja nem hibaoldal, hanem újra az űrlap
$fresh = $post ? admin_require_post(in_array($a, ['login', 'enroll'], true)) : true;
const STALE_FORM = 'Az oldal közben lejárt (15 perc tétlenség után). Add meg újra az adatokat.';

// --- Meghívó: fiók beállítása (bejelentkezés nélkül, a meghívó tokennel) ---------------------
if ($a === 'enroll') {
    $token = ($post ? admin_post_str('t') : (is_string($_GET['t'] ?? null) ? $_GET['t'] : ''));
    if (admin_throttled(null, 'enroll')) {
        admin_halt(429, 'Túl sok próbálkozás. Próbáld újra 15 perc múlva.');
    }
    $u = admin_find_invite($token);
    // csak céges (@debaru.hu), személyes (nem csoport-) fiók aktiválható
    if (!$u || !admin_valid_username((string) $u['username']) || admin_is_group_address((string) $u['username'])) {
        admin_throttle_fail(null, 'enroll');
        admin_audit('enroll_fail', null, ['reason' => 'token']);
        admin_halt(404, 'A meghívó érvénytelen vagy lejárt. Kérj újat.');
    }
    // A titok a meghívóból származik (szerverkulccsal), így újratöltéskor és lejárt munkamenet
    // után is ugyanaz a QR-kód: a telefonon már beolvasott bejegyzés érvényes marad.
    // Új meghívó (fiók visszaállítása) új titkot ad.
    $secret = base32_encode(substr(hash_hmac('sha256', 'enroll-secret:' . (string) ($u['invite']['hash'] ?? ''), admin_key(), true), 0, 20));
    if (!$post) {
        view_enroll($u, $token, $secret);
    }
    if (!$fresh) {
        view_enroll($u, $token, $secret, STALE_FORM);
    }
    $p1 = admin_post_str('new1');
    $p2 = admin_post_str('new2');
    $problem = $p1 !== $p2 ? 'A két jelszó nem egyezik.' : admin_password_problem($p1, $u['username'], (string) ($u['name'] ?? ''));
    $step = $problem ? null : totp_verify($secret, admin_post_str('code'), 0);
    if ($problem || $step === null) {
        admin_throttle_fail(null, 'enroll');
        admin_audit('enroll_fail', $u['username'], ['reason' => $problem ? 'password' : 'code']);
        view_enroll($u, $token, $secret, $problem ?: 'A kód nem stimmel. Ellenőrizd, hogy a telefon órája pontos-e, és írd be a legfrissebb kódot.');
    }
    $codes = admin_new_recovery_codes();
    $ok = admin_update_user($u['username'], function (array $x) use ($p1, $secret, $step, $codes, $token) {
        $inv = $x['invite'] ?? null;
        if (!is_array($inv) || !hash_equals((string) $inv['hash'], admin_hmac('invite:' . $token))) {
            return null; // közben felhasználták vagy visszavonták
        }
        $x['pw'] = admin_hash_password($p1);
        $x['totp'] = admin_encrypt($secret);
        $x['totp_step'] = $step;
        $x['recovery'] = array_map(fn ($c) => admin_hmac('rc:' . admin_recovery_norm($c)), $codes);
        $x['invite'] = null;
        $x['epoch'] = (int) ($x['epoch'] ?? 0) + 1;
        return $x;
    });
    if (!$ok) {
        admin_halt(409, 'A meghívót közben felhasználták vagy visszavonták.');
    }
    admin_audit('enroll_ok', $u['username'], []);
    admin_notify_activation($u);
    admin_session_reset();
    page('Kész', auth_card('Kész', recovery_html($codes) . '<a class="btn wide" href="./">Belépés</a>'));
}

// --- Belépés: 1. jelszó ----------------------------------------------------------------------
if ($a === 'login' && $post) {
    if (!$fresh) {
        view_login(STALE_FORM);
    }
    $username = strtolower(trim(admin_post_str('username')));
    $password = admin_post_str('password');
    $u = admin_valid_username($username) ? admin_find_user($username) : null;
    if (admin_throttled($username)) {
        // csak létező fiók kerül a naplóba szereplőként (a mezőbe gépelt szöveg nem: lehet benne jelszó)
        admin_audit('login_locked', $u ? $u['username'] : null, $u ? [] : admin_login_tried($username));
        view_login('Túl sok sikertelen próbálkozás. Próbáld újra 15 perc múlva.');
    }
    $usable = $u && empty($u['disabled']) && empty($u['invite']) && !empty($u['pw']) && !empty($u['totp']);
    // nem létező felhasználónál is lefut egy jelszó-ellenőrzés (azonos válaszidő, nem derül ki, létezik-e)
    $hash = $usable ? (string) $u['pw'] : admin_dummy_hash();
    $good = password_verify($password, $hash) && $usable;
    if (!$good) {
        admin_throttle_fail($username);
        admin_audit('login_fail', $u ? $u['username'] : null, $u ? [] : admin_login_tried($username));
        view_login('Hibás e-mail cím vagy jelszó.');
    }
    if (password_needs_rehash($u['pw'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
        admin_update_user($u['username'], function (array $x) use ($password) {
            $x['pw'] = admin_hash_password($password);
            return $x;
        });
    }
    admin_session_ensure(); // munkamenet-fájl csak a helyes jelszó után jön létre
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['stage'] = 'pw';
    $_SESSION['pending'] = $u['username'];
    $_SESSION['pw_at'] = time();
    admin_redirect('a=totp');
}

// --- Belépés: 2. Google Authenticator kód (vagy tartalékkód) ---------------------------------
// Visszaad: 'totp' | 'recovery' | null. Siker esetén a felhasznált időablakot/kódot rögzíti.
function admin_check_second_factor(array $u, string $code): ?string
{
    $secret = admin_decrypt((string) ($u['totp'] ?? ''));
    if ($secret === null) {
        return null;
    }
    $digits = preg_replace('/\D+/', '', $code) ?? '';
    if (strlen($digits) === TOTP_DIGITS && strlen(trim($code)) <= 8) {
        $step = totp_verify($secret, $digits, (int) ($u['totp_step'] ?? 0));
        if ($step === null) {
            return null;
        }
        // a visszajátszás elleni védelem: a felhasznált időablak rögzítése (zárolva, újraellenőrizve)
        $ok = admin_update_user($u['username'], function (array $x) use ($step) {
            if ((int) ($x['totp_step'] ?? 0) >= $step) {
                return null;
            }
            $x['totp_step'] = $step;
            return $x;
        });
        return $ok ? 'totp' : null;
    }
    $norm = admin_recovery_norm($code);
    if (strlen($norm) !== 10) {
        return null;
    }
    $h = admin_hmac('rc:' . $norm);
    $ok = admin_update_user($u['username'], function (array $x) use ($h) {
        $list = $x['recovery'] ?? [];
        foreach ($list as $i => $stored) {
            if (hash_equals((string) $stored, $h)) {
                unset($list[$i]);
                $x['recovery'] = array_values($list);
                return $x;
            }
        }
        return null;
    });
    return $ok ? 'recovery' : null;
}

if ($a === 'totp') {
    if (($_SESSION['stage'] ?? '') !== 'pw' || (time() - (int) ($_SESSION['pw_at'] ?? 0)) > ADMIN_TOTP_WINDOW) {
        admin_session_reset();
        flash('err', 'A belépés ideje lejárt, kezdd újra.');
        admin_redirect();
    }
    $u = admin_find_user((string) $_SESSION['pending']);
    if (!$post) {
        view_totp();
    }
    if (!$u || !empty($u['disabled']) || admin_throttled($u['username'])) {
        admin_session_reset();
        view_login('Túl sok sikertelen próbálkozás. Próbáld újra 15 perc múlva.');
    }
    $kind = admin_check_second_factor($u, admin_post_str('code'));
    if ($kind === null) {
        admin_throttle_fail($u['username']);
        admin_audit('totp_fail', $u['username'], []);
        view_totp('A kód nem stimmel vagy már felhasználták. Várd meg a következőt.');
    }
    session_regenerate_id(true);
    $_SESSION['stage'] = 'full';
    $_SESSION['uid'] = $u['username'];
    $_SESSION['epoch'] = (int) ($u['epoch'] ?? 0);
    $_SESSION['sudo_at'] = time();
    $_SESSION['created'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION['pending'], $_SESSION['pw_at']);
    admin_update_user($u['username'], function (array $x) {
        $x['last_login'] = time();
        $x['last_ip'] = client_ip();
        return $x;
    });
    admin_device_set($u); // megbízható eszköz: idegen hibás próbálkozások nem zárják ki

    if ($kind === 'recovery') {
        admin_mail($u['username'], 'Belépés tartalékkóddal a Debaru adminba', "Valaki tartalékkóddal lépett be a fiókodba (" . $u['username'] . ").\n\n"
            . 'Időpont: ' . date('Y.m.d. H:i') . "\nIP-cím: " . client_ip() . "\nEszköz: " . admin_ua_device((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) . "\n\nHa te voltál, minden rendben, de érdemes új tartalékkódokat kérni (Fiókom).\n"
            . 'Ha nem te voltál: azonnal szólj egy másik adminnak, aki letiltja a fiókot.');
    }
    admin_audit($kind === 'recovery' ? 'recovery_used' : 'login_ok', $u['username'], $kind === 'recovery' ? ['maradt' => count(admin_find_user($u['username'])['recovery'] ?? [])] : []);
    if ($kind === 'recovery') {
        flash('warn', 'Tartalékkóddal léptél be. Ha a telefonod elveszett, kérj egy másik admintól új meghívót, és a Fiókom oldalon készíts új tartalékkódokat.');
    }
    admin_redirect();
}

if ($a === 'logout' && $post) {
    admin_audit('logout', $_SESSION['uid'] ?? ($_SESSION['pending'] ?? null), []);
    admin_session_reset();
    flash('ok', 'Kijelentkeztél.');
    admin_redirect();
}

// --- Innentől csak teljesen hitelesített felhasználónak -------------------------------------
$user = admin_user();
if (!$user) {
    view_login();
}
$me = $user['username'];

// Érzékeny műveletek előtt friss kód kell (10 percen belül), akkor is, ha be van lépve.
function require_sudo(array $user, string $returnTo): void
{
    if ((time() - (int) ($_SESSION['sudo_at'] ?? 0)) <= ADMIN_SUDO) {
        return;
    }
    $_SESSION['sudo_return'] = $returnTo;
    view_totp('', 'sudo', 'Ehhez a művelethez erősítsd meg a belépést: írd be a Google Authenticator kódját.');
}

if ($a === 'sudo' && $post) {
    if (admin_throttled($me, 'sudo')) {
        admin_halt(429, 'Túl sok sikertelen próbálkozás. Próbáld újra 15 perc múlva.');
    }
    $kind = admin_check_second_factor($user, admin_post_str('code'));
    if ($kind === null) {
        admin_throttle_fail($me, 'sudo');
        admin_audit('sudo_fail', $me, []);
        view_totp('A kód nem stimmel vagy már felhasználták.', 'sudo', 'Ehhez a művelethez erősítsd meg a belépést.');
    }
    $_SESSION['sudo_at'] = time();
    admin_audit($kind === 'recovery' ? 'sudo_recovery' : 'sudo_ok', $me, $kind === 'recovery' ? ['maradt' => count(admin_find_user($me)['recovery'] ?? [])] : []);
    if ($kind === 'recovery') {
        admin_mail($me, 'Tartalékkódot használtál a Debaru adminban', 'Egy érzékeny művelet előtti megerősítéshez tartalékkódot használtak a fiókodban (' . $me . ").\n\n"
            . admin_event_where() . "\n\nHa te voltál, minden rendben, de érdemes új tartalékkódokat kérni (Fiókom).\n"
            . 'Ha nem te voltál: azonnal szólj egy másik adminnak, aki letiltja a fiókot.');
    }
    $ret = (string) ($_SESSION['sudo_return'] ?? '');
    unset($_SESSION['sudo_return']);
    admin_redirect(preg_match('/^a=[a-z_]+$/D', $ret) ? $ret : '');
}

// Jogosultság: ha hiányzik, a művelet nem fut le (a menü és a gombok is eszerint látszanak,
// de a döntés mindig itt, a szerveren születik).
function need(array $user, string $perm): void
{
    if (admin_can($user, $perm)) {
        return;
    }
    admin_audit('denied', $user['username'], ['jog' => $perm]);
    flash('err', 'Ehhez nincs jogosultságod.');
    admin_redirect(rbac_home($user));
}

// Oldalmenü összecsukása / kinyitása (csak megjelenítési beállítás, a munkamenetben).
if ($a === 'nav' && $post) {
    $_SESSION['nav_min'] = empty($_SESSION['nav_min']);
    $ret = admin_post_str('ret');
    admin_redirect(preg_match('/^a=[a-z_]{1,20}(&id=[a-z0-9-]{1,90})?$/D', $ret) ? $ret : '');
}

// --- Állások ------------------------------------------------------------------------------------
$loaded = jobs_load();
job_depts_current(job_depts($loaded['data']));

function jobs_or_fail(array $loaded): array
{
    if ($loaded['raw_error'] || !is_array($loaded['data'])) {
        flash('err', 'Az állásfájl hibás, előbb állíts vissza egy korábbi állapotot az Előzmények oldalon.');
        admin_redirect();
    }
    return $loaded['data'];
}

// Ütközés: az űrlap betöltése óta valaki más módosított (pl. a sorrendet) -> semmit nem írunk.
function check_base(array $loaded): void
{
    if (!hash_equals($loaded['hash'], admin_post_str('base'))) {
        flash('err', 'Közben valaki más módosította az állásokat, ezért nem mentettük. Nézd át a listát, és ismételd meg a módosítást.');
        admin_redirect();
    }
}

function post_index(array $list): int
{
    $i = filter_var($_POST['i'] ?? ($_GET['i'] ?? null), FILTER_VALIDATE_INT);
    if ($i === false || $i === null || $i < 0 || $i >= count($list)) {
        flash('err', 'Ez az állás már nem létezik (közben valaki módosíthatta a listát).');
        admin_redirect();
    }
    return $i;
}

function save_or_back(array $data, string $me, string $action, array $detail, string $okMsg): never
{
    $err = jobs_save($data, admin_post_str('base'), $me, $action, $detail);
    flash($err ? 'err' : 'ok', $err ?: $okMsg);
    admin_redirect();
}

// Fiókművelet ellenőrzése a zárolt, friss users.json alapján: a végző még működik, megvan a
// joga, és kezelheti a célfiókot; a művelet után is marad működő admin és működő super admin.
// null: rendben; különben az ok kódja (users_guard_fail írja ki).
function users_guard(array $users, string $me, string $target, string $perm, bool $removesActive, ?string $newRole = null): ?string
{
    $actor = $t = null;
    foreach ($users as $x) {
        $n = strtolower((string) ($x['username'] ?? ''));
        if ($n === $me) {
            $actor = $x;
        }
        if ($n === $target) {
            $t = $x;
        }
    }
    if (!$actor || !admin_is_active($actor) || !admin_can($actor, $perm)) {
        return 'actor';
    }
    if (!$t) {
        return 'missing';
    }
    if (!rbac_can_manage($actor, $t) || ($newRole !== null && !rbac_can_grant($actor, $newRole))) {
        return 'forbidden';
    }
    if (rbac_is_super($t) && ($removesActive || ($newRole !== null && $newRole !== ROLE_SUPER)) && rbac_active_supers($users, $target) < 1) {
        return 'lastsuper';
    }
    if ($removesActive) {
        $left = 0;
        foreach ($users as $x) {
            $left += admin_is_active($x) && strtolower((string) $x['username']) !== $target ? 1 : 0;
        }
        if ($left < 1) {
            return 'last';
        }
    }
    return null;
}

function users_guard_fail(?string $why): void
{
    if ($why === null) {
        return;
    }
    if ($why === 'actor') { // közben letiltották vagy elvették a jogát (párhuzamos kérés)
        admin_redirect();
    }
    flash('err', [
        'missing' => 'Nincs ilyen felhasználó.',
        'forbidden' => 'Ezt a fiókot nem kezelheted: super admint csak super admin, nálad több jogú fiókot csak super admin kezelhet.',
        'lastsuper' => 'Az utolsó működő super admin nem tiltható le, nem törölhető és nem fokozható le. Előbb legyen egy másik, már aktivált super admin.',
        'last' => 'Az utolsó működő admin nem tiltható le és nem törölhető.',
    ][$why] ?? 'A művelet nem sikerült.');
    admin_redirect('a=users');
}

switch ($a) {
    case '':
        if (!admin_can($user, 'jobs.view')) {
            admin_redirect(rbac_home($user));
        }
        view_dashboard($user, $loaded);

    case 'edit':
        need($user, 'jobs.view');
        $data = jobs_or_fail($loaded);
        $id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
        if ($id === '') {
            need($user, 'jobs.create');
            view_edit($user, ['aktiv' => true, 'meghirdetve' => job_today()], null, $loaded['hash'], [], $loaded['data']['allasok'] ?? []);
        }
        foreach ($data['allasok'] as $i => $j) {
            if (is_array($j) && ($j['azonosito'] ?? null) === $id) {
                view_edit($user, $j, $i, $loaded['hash'], [], $loaded['data']['allasok'] ?? []);
            }
        }
        flash('err', 'Nincs ilyen állás.');
        admin_redirect();

    case 'save':
        if (!$post) {
            admin_redirect();
        }
        $data = jobs_or_fail($loaded);
        check_base($loaded);
        $list = $data['allasok'];
        $isNew = ($_POST['i'] ?? '') === '';
        need($user, $isNew ? 'jobs.create' : 'jobs.edit');
        $i = $isNew ? count($list) : post_index($list);
        $job = job_from_post($_POST);
        if (!admin_can($user, 'jobs.publish')) {
            // megjelenítési jog nélkül a láthatóság nem változik (az új állás rejtve jön létre)
            $job['aktiv'] = $isNew ? false : (is_array($list[$i]) ? ($list[$i]['aktiv'] ?? true) !== false : true);
        }
        if (!$isNew) {
            // a kézzel a fájlba írt, az admin által nem ismert mezők megmaradnak
            $job = array_merge(array_diff_key(is_array($list[$i]) ? $list[$i] : [], array_flip(['hu', 'en', 'de'])), $job);
            foreach (JOB_LANGS as $l => $_) {
                if (!isset($job[$l])) {
                    unset($job[$l]);
                }
            }
        }
        $list[$i] = $job;
        $errs = jobs_check($list, array_column(job_depts_current(), 'kulcs'));
        // a mentett állásnak minden nyelven hibátlannak kell lennie (a hibás angol/német blokk
        // a weboldalon csendben kimaradna, ezért az adminban nem engedjük elmenteni)
        $mine = array_merge($errs['#' . $i] ?? [], $errs['#' . $i . ':en'] ?? [], $errs['#' . $i . ':de'] ?? []);
        if ($isNew && count($list) > JOB_MAX) {
            $mine[] = 'Legfeljebb ' . JOB_MAX . ' állás lehet.';
        }
        if ($mine) {
            view_edit($user, $job, $isNew ? null : $i, admin_post_str('base'), $mine, $loaded['data']['allasok'] ?? []);
        }
        $data['allasok'] = $list;
        save_or_back($data, $me, $isNew ? 'new' : 'save', ['allas' => $job['azonosito']], $isNew ? 'Az új állás elmentve.' : 'Mentve.');

    case 'toggle':
        if (!$post) {
            admin_redirect();
        }
        need($user, 'jobs.publish');
        $data = jobs_or_fail($loaded);
        check_base($loaded);
        $i = post_index($data['allasok']);
        $now = ($data['allasok'][$i]['aktiv'] ?? true) === false;
        $data['allasok'][$i]['aktiv'] = $now;
        save_or_back($data, $me, 'toggle', ['allas' => $data['allasok'][$i]['azonosito'] ?? $i, 'lathato' => $now], $now ? 'Az állás újra látható.' : 'Az állás elrejtve.');

    case 'up':
    case 'down':
        if (!$post) {
            admin_redirect();
        }
        need($user, 'jobs.order');
        $data = jobs_or_fail($loaded);
        check_base($loaded);
        $i = post_index($data['allasok']);
        $k = $a === 'up' ? $i - 1 : $i + 1;
        if ($k < 0 || $k >= count($data['allasok'])) {
            admin_redirect();
        }
        [$data['allasok'][$i], $data['allasok'][$k]] = [$data['allasok'][$k], $data['allasok'][$i]];
        save_or_back($data, $me, 'move', ['allas' => $data['allasok'][$k]['azonosito'] ?? $k, 'irany' => $a === 'up' ? 'fel' : 'le'], 'Sorrend módosítva.');

    case 'delete':
        need($user, 'jobs.delete');
        $data = jobs_or_fail($loaded);
        $i = post_index($data['allasok']);
        if (!$post || admin_post_str('confirm') !== '1') { // megerősítés nélkül csak a megerősítő oldal
            view_delete($user, is_array($data['allasok'][$i]) ? $data['allasok'][$i] : [], $i, $loaded['hash']);
        }
        check_base($loaded);
        $gone = $data['allasok'][$i]['azonosito'] ?? $i;
        array_splice($data['allasok'], $i, 1);
        save_or_back($data, $me, 'delete', ['allas' => $gone], 'Az állás törölve. Az Előzmények oldalon visszaállítható.');

    // --- Kategóriák (területek) ----------------------------------------------------------------
    case 'depts':
        need($user, 'jobs.view');
        view_depts($user, $loaded);

    case 'dept':
        if (!$post) {
            admin_redirect('a=depts');
        }
        need($user, 'depts.manage');
        $data = jobs_or_fail($loaded);
        if (!hash_equals($loaded['hash'], admin_post_str('base'))) {
            flash('err', 'Közben valaki más módosította az állásokat, ezért nem mentettük. Ismételd meg a módosítást.');
            admin_redirect('a=depts');
        }
        $depts = job_depts($data);
        $keys = array_column($depts, 'kulcs');
        $op = admin_post_str('op');
        $k = admin_post_str('k');
        $at = array_search($k, $keys, true);
        $names = [];
        foreach (['hu', 'en', 'de'] as $l) {
            $names[$l] = job_clean(is_string($_POST[$l] ?? null) ? $_POST[$l] : '');
        }
        $used = 0;
        foreach ($data['allasok'] as $j) {
            $used += (is_array($j) && ($j['terulet'] ?? null) === $k) ? 1 : 0;
        }
        $fail = function (string $msg) use ($user, $loaded, $op, $names): never {
            view_depts($user, $loaded, $msg, $op === 'add' ? $names : []);
        };
        if (in_array($op, ['add', 'save'], true)) {
            foreach (['hu' => 'magyar', 'en' => 'angol', 'de' => 'német'] as $l => $ln) {
                if ($names[$l] === '') {
                    $fail("Add meg a(z) $ln nevet is.");
                }
                if (js_len($names[$l]) > JOB_DEPT_NAME_MAX) {
                    $fail("A(z) $ln név legfeljebb " . JOB_DEPT_NAME_MAX . ' karakter lehet.');
                }
            }
        }
        if ($op !== 'add' && $at === false) {
            $fail('Ez a kategória már nem létezik (közben valaki módosíthatta).');
        }
        switch ($op) {
            case 'add':
                if (count($depts) >= JOB_MAX_DEPTS) {
                    $fail('Legfeljebb ' . JOB_MAX_DEPTS . ' kategória lehet.');
                }
                if (in_array(mb_strtolower($names['hu']), array_map('mb_strtolower', array_column($depts, 'hu')), true)) {
                    $fail('Ilyen nevű kategória már van.');
                }
                $k = job_dept_key($names['hu'], $keys);
                $depts[] = ['kulcs' => $k] + $names;
                $msg = 'Kategória hozzáadva: ' . $names['hu'] . '.';
                break;
            case 'save':
                $depts[$at] = ['kulcs' => $k] + $names;
                $msg = 'Kategória mentve.';
                break;
            case 'up':
            case 'down':
                $to = $at + ($op === 'up' ? -1 : 1);
                if ($to < 0 || $to >= count($depts)) {
                    admin_redirect('a=depts');
                }
                [$depts[$at], $depts[$to]] = [$depts[$to], $depts[$at]];
                $msg = 'Sorrend módosítva.';
                break;
            case 'del':
                if ($used > 0) {
                    $fail('Ezt a kategóriát ' . $used . ' állás használja. Előbb tedd át őket másik kategóriába.');
                }
                if (count($depts) <= 1) {
                    $fail('Legalább egy kategória kell.');
                }
                if (admin_post_str('confirm') !== '1') { // megerősítés nélkül csak a megerősítő oldal
                    view_confirm($user, 'kategoriak', 'Törlöd ezt a kategóriát?', '„' . $depts[$at]['hu'] . '” kategória törlődik (magyar, angol és német névvel együtt).',
                        'dept', ['base' => $loaded['hash'], 'k' => $k, 'op' => 'del'], 'Törlés', './?a=depts');
                }
                array_splice($depts, $at, 1);
                $msg = 'Kategória törölve.';
                break;
            default:
                admin_redirect('a=depts');
        }
        $data['teruletek'] = $depts;
        $err = jobs_save($data, $loaded['hash'], $me, 'depts', ['terulet' => $k, 'muvelet' => $op]);
        flash($err ? 'err' : 'ok', $err ?: $msg);
        admin_redirect('a=depts');

    case 'export':
        // a teljes állapot a forráskód data/allasok.json formátumában (a build előtti check-jobs ehhez
        // veti össze az élő oldalt); a rejtett állások is benne vannak, ezért csak megtekintési joggal
        need($user, 'jobs.view');
        $data = jobs_or_fail($loaded);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $json = preg_replace_callback('/^( {4})+/m', fn ($m) => str_repeat('  ', intdiv(strlen($m[0]), 4)), $json) . "\n";
        admin_audit('jobs_export', $me, ['allasok' => count($data['allasok'] ?? [])]);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="allasok.json"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $json;
        exit;

    case 'history':
        need($user, 'history.view');
        view_history($user, $loaded);

    case 'restore':
        if (!$post) {
            admin_redirect('a=history');
        }
        need($user, 'history.restore');
        // a visszavonás a teljes állapotot írja vissza (láthatóság, törlés, kategóriák is): csak az
        // kaphatja meg, aki ezeket egyenként is megtehetné
        foreach (['jobs.create', 'jobs.edit', 'jobs.publish', 'jobs.delete', 'jobs.order', 'depts.manage'] as $p) {
            need($user, $p);
        }
        require_sudo($user, 'a=history');
        $file = admin_post_str('file');
        $data = jobs_history_read($file);
        if ($data === null) {
            flash('err', 'Ez az előzmény hibás fájl, nem állítható vissza.');
            admin_redirect('a=history');
        }
        if (!hash_equals($loaded['hash'], admin_post_str('base'))) {
            // a lista betöltése óta valaki módosított: a visszavonás mást jelentene, mint amit láttál
            flash('err', 'Közben valaki más módosította az állásokat, ezért nem vontuk vissza. Nézd át újra az előzményeket.');
            admin_redirect('a=history');
        }
        if (admin_post_str('confirm') !== '1') {
            $all = array_column(jobs_history(), 'file');
            $n = array_search($file, $all, true);
            $afterState = $n === 0 ? $loaded['data'] : jobs_history_read($all[(int) $n - 1]);
            view_confirm($user, 'elozmenyek', 'Visszavonod ezt a módosítást?', history_undo_text((int) $n + 1, jobs_change_summary($data, $afterState)),
                'restore', ['file' => $file, 'base' => $loaded['hash']], 'Visszavonás', './?a=history');
        }
        $err = jobs_save($data, $loaded['hash'], $me, 'restore', ['elozmeny' => $file]);
        flash($err ? 'err' : 'ok', $err ?: 'Visszavonva. Az előtte lévő állapot is bekerült az előzmények közé, így ez is visszavonható.');
        admin_redirect($err ? 'a=history' : '');

    case 'audit':
        need($user, 'audit.view');
        view_audit($user);

    // --- Felhasználók (friss kóddal) ----------------------------------------------------------
    case 'users':
        need($user, 'users.view');
        require_sudo($user, 'a=users');
        view_users($user);

    case 'user_invite':
    case 'user_reset':
        if (!$post) {
            admin_redirect('a=users');
        }
        need($user, $a === 'user_invite' ? 'users.invite' : 'users.reset');
        require_sudo($user, 'a=users');
        $username = strtolower(trim(admin_post_str('username')));
        if ($a === 'user_invite') {
            if (!admin_valid_username($username)) { // szerveroldali ellenőrzés, a böngészős minta csak segítség
                view_users($user, 'Csak @' . admin_email_domain() . ' e-mail cím lehet (pl. kovacs.anna@' . admin_email_domain() . ').');
            }
            if (admin_is_group_address($username)) {
                view_users($user, $username . ' közös postafiók (több ember is olvashatja), ezért admin fiók nem lehet rajta. Személyes címet adj meg.');
            }
            $role = admin_post_str('role');
            if (!rbac_can_grant($user, $role)) {
                view_users($user, 'Ezt a szerepkört nem adhatod ki (csak olyat, amelynek minden joga neked is megvan; super admint csak super admin).');
            }
        } else {
            $target = admin_find_user($username);
            if (!$target || !rbac_can_manage($user, $target)) {
                admin_redirect('a=users');
            }
            if (admin_post_str('confirm') !== '1') { // megerősítés nélkül csak a megerősítő oldal
                view_confirm($user, 'felhasznalok', 'Új meghívót küldesz?', $username . ' jelenlegi jelszava, 2FA-kódja és tartalékkódjai azonnal érvényüket vesztik, minden eszközön kijelentkezik. Az új meghívót e-mailben kapja meg.',
                    'user_reset', ['username' => $username], 'Új meghívó küldése', './?a=users');
            }
        }
        [$token, $invite] = admin_new_invite();
        if ($a === 'user_invite') {
            $name = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', admin_post_str('name')) ?? '');
            $name = mb_substr($name, 0, 80);
            $created = admin_users_update(function (array $d, &$res) use ($username, $name, $invite, $me, $role) {
                $res = 'exists';
                $actor = null;
                foreach ($d['users'] ?? [] as $x) {
                    if (strtolower($x['username']) === $username) {
                        return null;
                    }
                    if (strtolower($x['username']) === $me) {
                        $actor = $x;
                    }
                }
                if (!$actor || !admin_is_active($actor) || !admin_can($actor, 'users.invite') || !rbac_can_grant($actor, $role)) {
                    $res = 'actor';
                    return null;
                }
                $d['users'][] = ['username' => $username, 'name' => $name, 'role' => $role, 'pw' => null, 'totp' => null, 'totp_step' => 0, 'recovery' => [],
                    'epoch' => 0, 'disabled' => false, 'created' => date('c'), 'created_by' => $me, 'invite' => $invite];
                $res = 'ok';
                return $d;
            });
            if ($created === 'actor') {
                admin_redirect();
            }
            if ($created !== 'ok') {
                view_users($user, 'Ezzel az e-mail címmel már van fiók.');
            }
            admin_audit('invite_created', $me, ['uj' => $username, 'szerep' => $role]);
        } else {
            $why = admin_users_update(function (array $d, &$why) use ($username, $me, $invite) {
                $why = users_guard($d['users'] ?? [], $me, $username, 'users.reset', true);
                if ($why !== null) {
                    return null;
                }
                foreach ($d['users'] as $i => $x) {
                    if (strtolower((string) $x['username']) === $username) {
                        $d['users'][$i] = array_merge($x, ['pw' => null, 'totp' => null, 'totp_step' => 0, 'recovery' => [], 'invite' => $invite,
                            'epoch' => (int) ($x['epoch'] ?? 0) + 1]); // minden munkamenete megszűnik
                    }
                }
                return $d;
            });
            users_guard_fail($why);
            admin_audit('user_reset', $me, ['kit' => $username]);
        }
        // minden működő admin értesül (a meghívó és a meghívott kivételével)
        $target = admin_find_user($username);
        $roleName = rbac_role_names()[rbac_role_of($target ?? [])] ?? '';
        $who = ($user['name'] ?: $me) . ' (' . $me . ')';
        admin_notify_admins($a === 'user_invite' ? 'Új admin meghívás a Debaru adminban' : 'Admin fiók visszaállítva a Debaru adminban',
            $who . ($a === 'user_invite' ? ' új admint hívott meg: ' : ' új meghívót küldött (a régi jelszó és 2FA érvénytelen): ') . $username
            . ' (szerepkör: ' . $roleName . ").\n\n"
            . admin_event_where() . "\n\nHa ez nem várt esemény, nézd meg a Felhasználók oldalt, és szükség esetén tiltsd le a fiókot.", [$me, $username]);
        // a link CSAK e-mailben megy ki, a meghívott saját címére (így csak az aktiválhatja,
        // aki a postafiókhoz hozzáfér); a képernyőn senki nem látja
        $sent = admin_mail($username, 'Meghívó a Debaru admin felületére',
            'Szia ' . ($target['name'] ?? '') . "!\n\n" . ($user['name'] ?: $me) . ' (' . $me . ") meghívott a debaru.hu admin felületére"
            . ($a === 'user_reset' ? ' (új meghívó: a korábbi jelszavad és kódod ezzel érvényét vesztette)' : '') . '. Szerepköröd: ' . $roleName . ".\n\n"
            . "A fiókod beállítása (72 óráig érvényes, egyszer használható):\n" . admin_invite_link($token) . "\n\n"
            . "Kell hozzá a Google Authenticator alkalmazás a telefonodon.\n"
            . 'Ha nem számítottál erre a levélre, ne nyisd meg a linket, és írj a(z) ' . $me . ' címre.');
        admin_audit($sent ? 'invite_sent' : 'invite_mail_failed', $me, ['kit' => $username]);
        flash($sent ? 'ok' : 'err', $sent
            ? 'Meghívó elküldve: ' . $username . '. A link 72 óráig érvényes.'
            : 'A meghívó levelet nem sikerült elküldeni (' . $username . '). Próbáld újra az „Új meghívó” gombbal.');
        admin_redirect('a=users');

    case 'user_disable':
    case 'user_enable':
    case 'user_delete':
        if (!$post) {
            admin_redirect('a=users');
        }
        need($user, $a === 'user_delete' ? 'users.delete' : 'users.disable');
        require_sudo($user, 'a=users');
        $username = strtolower(trim(admin_post_str('username')));
        $target = admin_find_user($username);
        if (!$target || !rbac_can_manage($user, $target)) {
            admin_redirect('a=users');
        }
        $who = ($target['name'] ?? '') !== '' ? $target['name'] . ' (' . $username . ')' : $username;
        if ($a !== 'user_enable' && admin_post_str('confirm') !== '1') { // megerősítés nélkül csak a megerősítő oldal
            if ($a === 'user_delete') {
                view_confirm($user, 'felhasznalok', 'Véglegesen törlöd ezt a fiókot?', $who . ' fiókja végleg törlődik: nem tud belépni, és nem állítható vissza (újra meghívni lehet). '
                    . 'A neve a naplóban és az előzményekben megmarad.', 'user_delete', ['username' => $username], 'Végleges törlés', './?a=users');
            }
            view_confirm($user, 'felhasznalok', 'Letiltod ezt a fiókot?', $username . ' nem tud többé belépni, és minden eszközön azonnal kijelentkezik. Később újra engedélyezhető.',
                'user_disable', ['username' => $username], 'Letiltás', './?a=users');
        }
        // Zárolva, egy lépésben: a műveletet végző admin még működik és kezelheti a fiókot (két admin
        // nem tilthatja ki egymást egyszerre), és utána is marad működő admin és super admin.
        $why = admin_users_update(function (array $d, &$why) use ($username, $a, $me) {
            $why = users_guard($d['users'] ?? [], $me, $username, $a === 'user_delete' ? 'users.delete' : 'users.disable', $a !== 'user_enable');
            if ($why !== null) {
                return null;
            }
            foreach ($d['users'] as $i => $x) {
                if (strtolower((string) $x['username']) === $username) {
                    if ($a === 'user_delete') {
                        array_splice($d['users'], $i, 1);
                    } else {
                        $d['users'][$i]['disabled'] = $a === 'user_disable';
                        $d['users'][$i]['epoch'] = (int) ($x['epoch'] ?? 0) + 1;
                    }
                    return $d;
                }
            }
            return null;
        });
        users_guard_fail($why);
        $roleName = rbac_role_names()[rbac_role_of($target)] ?? '';
        admin_audit(['user_disable' => 'user_disabled', 'user_enable' => 'user_enabled', 'user_delete' => 'user_deleted'][$a], $me,
            ['kit' => $username] + ($a === 'user_delete' ? ['nev' => (string) ($target['name'] ?? ''), 'szerep' => $roleName] : []));
        $actor = ($user['name'] ?: $me) . ' (' . $me . ')';
        [$subj, $verb] = [
            'user_disable' => ['Admin fiók letiltva a Debaru adminban', ' letiltotta ezt a fiókot: '],
            'user_enable' => ['Admin fiók újra engedélyezve a Debaru adminban', ' újra engedélyezte ezt a fiókot: '],
            'user_delete' => ['Admin fiók törölve a Debaru adminban', ' véglegesen törölte ezt a fiókot: '],
        ][$a];
        $body = $actor . $verb . $who . ' (szerepkör: ' . $roleName . ").\n\n" . admin_event_where() . "\n\nHa ez nem várt esemény, szólj a többi adminnak.";
        admin_notify_admins($subj, $body, [$me, $username]);
        if ($a !== 'user_enable') {
            admin_mail($username, $subj, $body, $a === 'user_delete'); // az érintett is tudjon róla
        }
        flash('ok', ['user_disable' => 'A fiók letiltva, minden munkamenete megszűnt.', 'user_enable' => 'A fiók újra engedélyezve.',
            'user_delete' => 'A fiók véglegesen törölve.'][$a]);
        admin_redirect('a=users');

    case 'user_role':
        if (!$post) {
            admin_redirect('a=users');
        }
        need($user, 'users.role');
        require_sudo($user, 'a=users');
        $username = strtolower(trim(admin_post_str('username')));
        $role = admin_post_str('role');
        $target = admin_find_user($username);
        if (!$target || !rbac_can_manage($user, $target)) {
            admin_redirect('a=users');
        }
        $old = rbac_role_of($target);
        if ($role === $old) {
            admin_redirect('a=users');
        }
        if (!rbac_can_grant($user, $role)) {
            view_users($user, 'Ezt a szerepkört nem adhatod ki (csak olyat, amelynek minden joga neked is megvan; super admint csak super admin).');
        }
        $why = admin_users_update(function (array $d, &$why) use ($username, $me, $role) {
            $why = users_guard($d['users'] ?? [], $me, $username, 'users.role', false, $role);
            if ($why !== null) {
                return null;
            }
            foreach ($d['users'] as $i => $x) {
                if (strtolower((string) $x['username']) === $username) {
                    $d['users'][$i]['role'] = $role;
                }
            }
            return $d;
        });
        users_guard_fail($why);
        $names = rbac_role_names();
        admin_audit('user_role', $me, ['kit' => $username, 'regi' => $names[$old] ?? $old, 'uj' => $names[$role]]);
        $who = ($target['name'] ?? '') !== '' ? $target['name'] . ' (' . $username . ')' : $username;
        $body = ($user['name'] ?: $me) . ' (' . $me . ') módosította ' . $who . ' szerepkörét: ' . ($names[$old] ?? $old) . ' -> ' . $names[$role] . ".\n\n"
            . admin_event_where() . "\n\nHa ez nem várt esemény, szólj a többi adminnak.";
        admin_notify_admins('Szerepkör módosítva a Debaru adminban', $body, [$me, $username]);
        admin_mail($username, 'Módosult a szerepköröd a Debaru adminban', $body);
        flash('ok', 'Szerepkör módosítva: ' . $who . ' mostantól ' . $names[$role] . '.');
        admin_redirect('a=users');

    // --- Jogosultságok (szerepkörök mátrixa) ---------------------------------------------------
    case 'roles':
        need($user, 'roles.manage');
        require_sudo($user, 'a=roles');
        if (!$post) {
            view_roles($user);
        }
        if (!hash_equals(rbac_hash(), admin_post_str('base'))) {
            flash('err', 'Közben valaki más módosította a jogosultságokat, ezért nem mentettük. Nézd át, és ismételd meg.');
            admin_redirect('a=roles');
        }
        $roles = rbac_roles();
        $mine = rbac_role_perms(rbac_role_of($user));
        $myRole = rbac_role_of($user);
        $isSuper = rbac_is_super($user);
        $del = admin_post_str('del');
        if ($del !== '') {
            $at = array_search($del, array_column($roles, 'key'), true);
            if ($at === false) {
                admin_redirect('a=roles');
            }
            $usedBy = array_filter(admin_users(), fn ($x) => is_array($x) && rbac_role_of($x) === $del);
            if ($usedBy) {
                view_roles($user, '„' . $roles[$at]['name'] . '” szerepkört ' . count($usedBy) . ' felhasználó használja. Előbb tedd át őket másik szerepkörbe.');
            }
            if (!$isSuper && ($del === $myRole || array_diff($roles[$at]['perms'], $mine))) {
                view_roles($user, 'Ezt a szerepkört nem törölheted (a sajátodat, vagy nálad több jogú szerepkört csak super admin).');
            }
            if (admin_post_str('confirm') !== '1') {
                view_confirm($user, 'jogosultsagok', 'Törlöd ezt a szerepkört?', '„' . $roles[$at]['name'] . '” szerepkör törlődik. Egyik felhasználó sem használja.',
                    'roles', ['base' => rbac_hash(), 'del' => $del], 'Törlés', './?a=roles');
            }
            $gone = $roles[$at]['name'];
            array_splice($roles, $at, 1);
            $msg = 'Szerepkör törölve: ' . $gone . '.';
            $detail = ['szerep' => $gone, 'muvelet' => 'del'];
        } else {
            $names = is_array($_POST['name'] ?? null) ? $_POST['name'] : [];
            $perms = is_array($_POST['perm'] ?? null) ? $_POST['perm'] : [];
            $clean = fn ($v) => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', is_string($v) ? $v : '') ?? ''), 0, ROLE_NAME_MAX);
            $changed = [];
            foreach ($roles as $i => $r) {
                if (!array_key_exists($r['key'], $names)) {
                    continue; // nem szerkeszthető (letiltott) vagy hiányzó oszlop: marad, ahogy volt
                }
                $nm = $clean($names[$r['key']]);
                $want = array_values(array_intersect(array_keys(PERMS), is_array($perms[$r['key']] ?? null) ? $perms[$r['key']] : []));
                if ($nm === $r['name'] && $want === $r['perms']) {
                    continue;
                }
                // jogkiterjesztés ellen: nem super admin a saját és a nála több jogú szerepkört nem
                // módosíthatja, és csak olyan jogot adhat, ami neki is megvan
                if (!$isSuper && ($r['key'] === $myRole || array_diff($r['perms'], $mine) || array_diff($want, $mine))) {
                    view_roles($user, '„' . $r['name'] . '” szerepkört nem módosíthatod (a sajátodat és a nálad több jogút csak super admin, és csak olyan jogot adhatsz, ami neked is megvan).');
                }
                if ($nm === '') {
                    view_roles($user, 'A szerepkör neve nem lehet üres.');
                }
                $roles[$i]['name'] = $nm;
                $roles[$i]['perms'] = $want;
                $changed[] = $nm;
            }
            $new = $clean($_POST['new_name'] ?? '');
            if ($new !== '') {
                if (count($roles) >= ROLE_MAX) {
                    view_roles($user, 'Legfeljebb ' . ROLE_MAX . ' szerepkör lehet.');
                }
                $roles[] = ['key' => 'r-' . bin2hex(random_bytes(4)), 'name' => $new, 'perms' => []];
                $changed[] = $new . ' (új)';
            }
            $all = array_map(fn ($r) => mb_strtolower($r['name']), $roles);
            if (in_array('super admin', $all, true) || count($all) !== count(array_unique($all))) {
                view_roles($user, 'Két szerepkörnek nem lehet ugyanaz a neve (és a „Super admin” név foglalt).');
            }
            if (!$changed) {
                flash('ok', 'Nem volt változás.');
                admin_redirect('a=roles');
            }
            $msg = $new !== '' ? 'Mentve. Az új szerepkör („' . $new . '”) jogait most jelöld be.' : 'Jogosultságok mentve.';
            $detail = ['szerep' => implode(', ', $changed), 'muvelet' => 'save'];
        }
        // a döntés óta nem fokozták-e le / tiltották-e le a szereplőt (friss adatból)
        $now = admin_find_user($me);
        if (!$now || !admin_is_active($now) || !admin_can($now, 'roles.manage') || rbac_role_of($now) !== $myRole) {
            admin_audit('denied', $me, ['jog' => 'roles.manage']);
            flash('err', 'Ehhez nincs jogosultságod.');
            admin_redirect();
        }
        if (!rbac_store($roles, admin_post_str('base'))) {
            flash('err', 'Közben valaki más módosította a jogosultságokat, ezért nem mentettük. Nézd át, és ismételd meg.');
            admin_redirect('a=roles');
        }
        admin_audit('roles_changed', $me, $detail);
        admin_notify_admins('Jogosultságok módosítva a Debaru adminban', ($user['name'] ?: $me) . ' (' . $me . ') módosította a szerepköröket: ' . $detail['szerep'] . ".\n\n"
            . admin_event_where() . "\n\nHa ez nem várt esemény, nézd meg a Jogosultságok oldalt.", [$me]);
        flash('ok', $msg);
        admin_redirect('a=roles');

    // --- Saját fiók -----------------------------------------------------------------------------
    case 'account':
        view_account($user);

    case 'password':
        if (!$post) {
            admin_redirect('a=account');
        }
        require_sudo($user, 'a=account');
        if (admin_throttled($me, 'sudo')) {
            view_account($user, 'Túl sok sikertelen próbálkozás. Próbáld újra 15 perc múlva.');
        }
        if (!password_verify(admin_post_str('current'), (string) $user['pw'])) {
            admin_throttle_fail($me, 'sudo');
            view_account($user, 'A jelenlegi jelszó hibás.');
        }
        $p1 = admin_post_str('new1');
        $problem = $p1 !== admin_post_str('new2') ? 'A két új jelszó nem egyezik.' : admin_password_problem($p1, $me, (string) ($user['name'] ?? ''));
        if ($problem) {
            view_account($user, $problem);
        }
        $epoch = 0;
        admin_update_user($me, function (array $x) use ($p1, &$epoch) {
            $x['pw'] = admin_hash_password($p1);
            $x['epoch'] = $epoch = (int) ($x['epoch'] ?? 0) + 1;
            return $x;
        });
        $_SESSION['epoch'] = $epoch; // ez a munkamenet marad, a többi megszűnik
        session_regenerate_id(true);
        admin_device_set(admin_find_user($me) ?? $user); // ez az eszköz megbízható marad
        admin_audit('password_changed', $me, []);
        admin_mail($me, 'Megváltozott a Debaru admin jelszavad', 'A jelszavad megváltozott: ' . date('Y.m.d. H:i') . ', IP-cím: ' . client_ip() . ', eszköz: ' . admin_ua_device((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))
            . ".\nMinden más eszközön kijelentkeztél.\n\nHa nem te voltál: azonnal szólj egy másik adminnak, aki letiltja a fiókot.");
        flash('ok', 'A jelszó megváltozott. Minden más eszközön kijelentkeztél.');
        admin_redirect('a=account');

    case 'recovery':
        if (!$post) {
            admin_redirect('a=account');
        }
        require_sudo($user, 'a=account');
        $codes = admin_new_recovery_codes();
        admin_update_user($me, function (array $x) use ($codes) {
            $x['recovery'] = array_map(fn ($c) => admin_hmac('rc:' . admin_recovery_norm($c)), $codes);
            return $x;
        });
        admin_audit('recovery_regenerated', $me, []);
        admin_mail($me, 'Új tartalékkódok a Debaru adminban', 'Új tartalékkódokat kértél: ' . date('Y.m.d. H:i') . ', IP-cím: ' . client_ip() . ', eszköz: ' . admin_ua_device((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))
            . ".\nA régi kódok érvényüket vesztették.\n\nHa nem te voltál: azonnal szólj egy másik adminnak.");
        view_account(admin_find_user($me) ?? $user, '', $codes);

    case 'logout_all':
        if (!$post) {
            admin_redirect('a=account');
        }
        admin_update_user($me, function (array $x) {
            $x['epoch'] = (int) ($x['epoch'] ?? 0) + 1;
            return $x;
        });
        admin_audit('logout_all', $me, []);
        admin_session_reset();
        flash('ok', 'Minden eszközről kijelentkeztél.');
        admin_redirect();

    default:
        admin_redirect();
}
