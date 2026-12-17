<?php
// Állásjelentkezési végpont: POST /api/apply.php (multipart/form-data).
declare(strict_types=1);

require_once __DIR__ . '/lib/common.php';
require_once __DIR__ . '/lib/mail_html.php';

const MAX_PER_FIELD = 2;
const MAX_FILE = 10 * 1024 * 1024;   // 10 MB / fájl
const MAX_TOTAL = 15 * 1024 * 1024;  // 15 MB összesen

$cfg = load_config();
guard_request($cfg);

if (!empty($_POST['company_url'])) {
    json_out(200, ['ok' => true]);
}

rate_limit($cfg, 'apply'); // csak ellenőrzés, nem ír

$nev = clean_line($_POST['nev'] ?? '', 120);
$email = clean_line($_POST['email'] ?? '', 254);
$tel = clean_line($_POST['tel'] ?? '', 30);
$linkedin = clean_line($_POST['linkedin'] ?? '', 300);
$pozicio = clean_line($_POST['pozicio'] ?? '', 200);
$lang = in_array($_POST['lang'] ?? '', ['HU', 'EN', 'DE'], true) ? $_POST['lang'] : 'HU';

if (mb_strlen($nev) < 2 || !valid_email($email) || !valid_phone($tel) || $pozicio === '' || ($_POST['gdpr'] ?? '') !== '1') {
    fail(400, 'invalid');
}
if ($linkedin !== '' && !valid_profile_url($linkedin)) {
    fail(400, 'invalid');
}

// A pozíció a központi állásfájlból (lib/common.php: read_jobs_file): csak létező, látható
// (aktív, nem lejárt) állásra lehet jelentkezni, és a levélbe a fájlban lévő magyar cím kerül,
// nem a böngésző által küldött szöveg. Ha a fájl épp nem olvasható (pl. elgépelés a
// szerkesztéskor), a jelentkezés ne vesszen el: ilyenkor a küldött (megtisztított) pozíciónév marad.
$allas = (string) ($_POST['allas'] ?? '');
$jobsAll = read_jobs_file();
$jobRow = null; // az állás a fájlból (a visszaigazoláshoz)
if ($jobsAll !== null) {
    $found = null;
    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $allas) === 1 && strlen($allas) <= 90) {
        foreach ($jobsAll as $j) {
            if (!is_array($j) || ($j['azonosito'] ?? null) !== $allas) {
                continue;
            }
            $title = is_string($j['hu']['cim'] ?? null) ? clean_line($j['hu']['cim'], 150) : '';
            if (job_is_open($j) && $title !== '') {
                $found = $title;
                $jobRow = $j;
            }
            break;
        }
    }
    if ($found === null) {
        fail(400, 'invalid');
    }
    $pozicio = $found;
}

reject_profanity(['nev' => $nev, 'email' => str_replace('@', ' ', $email), 'linkedin' => $linkedin]);

verify_turnstile($cfg, (string) ($_POST['captcha'] ?? ''));
rate_limit($cfg, 'apply', true); // csak sikeres captcha után számít bele a keretbe
$underDaily = rate_global_soft($cfg, 'apply'); // a napi szokásos keret felett nincs visszaigazoló levél

$types = upload_types(['pdf', 'docx']);
$total = 0;
$cv = collect_uploads('cv', $types, MAX_PER_FIELD, MAX_FILE, $total, MAX_TOTAL);
$cover = collect_uploads('cover', $types, MAX_PER_FIELD, MAX_FILE, $total, MAX_TOTAL);
if (!$cv) {
    fail(400, 'invalid'); // az önéletrajz kötelező
}
// a két mező fájlnevei ne ütközzenek a levélben (csak ütközéskor kap előtagot)
$cvNames = array_map('strtolower', array_column($cv, 'name'));
foreach ($cover as &$c) {
    if (in_array(strtolower($c['name']), $cvNames, true)) {
        $c['name'] = 'Motivacios_level_' . $c['name'];
    }
}
unset($c);

// a levélben az állás oldala (ha a pozíció a fájlból jött)
$jobUrl = $jobsAll !== null ? rtrim((string) ($cfg['site_url'] ?? 'https://debaru.hu'), '/') . '/karrier/' . $allas : '';
$files = array_merge(
    array_map(fn ($f) => $f + ['kind' => 'Önéletrajz'], $cv),
    array_map(fn ($f) => $f + ['kind' => 'Motivációs levél'], $cover)
);
$m = apply_mail(['nev' => $nev, 'email' => $email, 'tel' => $tel, 'linkedin' => $linkedin, 'title' => $pozicio,
    'job_url' => $jobUrl, 'lang' => $lang, 'files' => $files]);

$sent = send_mail(
    $cfg,
    $cfg['mail_to_jobs'] ?? 'info@debaru.hu',
    $email,
    $nev,
    'Jelentkezés: ' . $pozicio . ' - ' . $nev,
    $m['text'],
    array_merge($cv, $cover),
    $m['html']
);

// Visszaigazolás a jelentkezőnek, a jelentkezés nyelvén. Csak ha a karrier@ levél elment, és a
// pozíció a fájlból jött (így a levélben csak a mi szövegünk van, a név is csak akkor, ha valódi
// névnek látszik). Egy címre naponta legfeljebb egy megy (így a beírt idegen címet sem lehet
// elárasztani), és a napi szokásos globális keret felett egy sem. Ha nem megy el, a jelentkezés
// attól még sikeres.
$confirmOk = false;
if ($sent && $jobRow !== null && $underDaily) {
    try {
        $confirmOk = rate_take($cfg, 'confirm-' . hash('sha256', strtolower($email) . ($cfg['rate_salt'] ?? '')), [[86400, 1]], true);
    } catch (RuntimeException $e) {
        error_log('debaru: ' . $e->getMessage());
    }
}
if ($confirmOk) {
    $lc = strtolower($lang);
    $local = $lc !== 'hu' && is_array($jobRow[$lc] ?? null) && is_string($jobRow[$lc]['cim'] ?? null) && $jobRow[$lc]['cim'] !== '';
    $slug = $local && is_string($jobRow[$lc]['slug'] ?? null) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $jobRow[$lc]['slug']) === 1 ? $jobRow[$lc]['slug'] : '';
    $site = rtrim((string) ($cfg['site_url'] ?? 'https://debaru.hu'), '/');
    $c = apply_confirm_mail([
        'nev' => $nev,
        'lang' => $lang,
        'title' => $local ? clean_line($jobRow[$lc]['cim'], 150) : $pozicio,
        'job_url' => $lang === 'HU' ? $jobUrl : ($slug !== '' ? $site . ($lang === 'EN' ? '/en/careers/' : '/de/karriere/') . $slug : ''),
        'site_url' => $site,
        'cv' => count($cv),
        'cover' => count($cover),
    ]);
    send_mail($cfg, $email, (string) ($cfg['mail_to_jobs'] ?? 'karrier@debaru.hu'), 'Debaru karrier', $c['subject'], $c['text'], [], $c['html'], 'Debaru karrier');
}

$sent ? json_out(200, ['ok' => true]) : fail(502, 'send');
