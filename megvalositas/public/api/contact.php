<?php
// Kapcsolat-űrlap végpont: POST /api/contact.php (multipart/form-data).
declare(strict_types=1);

require_once __DIR__ . '/lib/common.php';

const MSG_MAX = 5000;
const MAX_FILES = 6;
const MAX_FILE = 10 * 1024 * 1024;   // 10 MB / fájl
const MAX_TOTAL = 15 * 1024 * 1024;  // 15 MB összesen (a Gmail 25 MB-os korlátja base64-gyel)

$cfg = load_config();
guard_request($cfg);

// honeypot: botnak "sikert" mutatunk, de nem küldünk semmit
if (!empty($_POST['company_url'])) {
    json_out(200, ['ok' => true]);
}

rate_limit($cfg, 'contact'); // csak ellenőrzés, nem ír

$nev = clean_line($_POST['nev'] ?? '', 120);
$ceg = clean_line($_POST['ceg'] ?? '', 160);
$email = clean_line($_POST['email'] ?? '', 254);
$tel = clean_line($_POST['tel'] ?? '', 30);
$terulet = clean_line($_POST['terulet'] ?? '', 120);
$teruletEgyeb = clean_line($_POST['teruletEgyeb'] ?? '', 100);
$hatarido = clean_line($_POST['hatarido'] ?? '', 120);
$uzenet = clean_text($_POST['uzenet'] ?? '', MSG_MAX);
$lang = in_array($_POST['lang'] ?? '', ['HU', 'EN', 'DE'], true) ? $_POST['lang'] : 'HU';

if (mb_strlen($nev) < 2 || !valid_email($email) || !valid_phone($tel) || $uzenet === '' || ($_POST['gdpr'] ?? '') !== '1') {
    fail(400, 'invalid');
}

reject_profanity([
    'nev' => $nev, 'ceg' => $ceg, 'email' => str_replace('@', ' ', $email),
    'teruletEgyeb' => $teruletEgyeb, 'hatarido' => $hatarido, 'uzenet' => $uzenet,
]);

verify_turnstile($cfg, (string) ($_POST['captcha'] ?? ''));
rate_limit($cfg, 'contact', true); // csak sikeres captcha után számít bele a keretbe
rate_global_soft($cfg, 'contact');  // a napi szokásos keret felett riasztás a hibanaplóba

$total = 0;
$files = collect_uploads('files', upload_types(['pdf', 'png', 'jpg', 'jpeg', 'dwg', 'zip']), MAX_FILES, MAX_FILE, $total, MAX_TOTAL);

$body = "Új ajánlatkérés / üzenet a debaru.hu kapcsolat űrlapról\n"
    . "============================================================\n\n"
    . "Név:       $nev\n"
    . 'Cég:       ' . ($ceg ?: '-') . "\n"
    . "E-mail:    $email\n"
    . 'Telefon:   ' . ($tel ?: '-') . "\n"
    . 'Terület:   ' . ($terulet ?: '-') . ($teruletEgyeb ? " ($teruletEgyeb)" : '') . "\n"
    . 'Határidő:  ' . ($hatarido ?: '-') . "\n"
    . "Nyelv:     $lang\n"
    . 'Mellékletek: ' . count($files) . " db\n\n"
    . "Üzenet:\n------------------------------------------------------------\n"
    . $uzenet . "\n"
    . "------------------------------------------------------------\n"
    . 'Elfogadta az adatkezelési tájékoztatót: igen. Beküldve: ' . date('Y-m-d H:i') . "\n";

$sent = send_mail(
    $cfg,
    $cfg['mail_to_contact'] ?? 'info@debaru.hu',
    $email,
    $nev,
    'Weboldal üzenet: ' . $nev . ($ceg ? " ($ceg)" : ''),
    $body,
    $files
);

$sent ? json_out(200, ['ok' => true]) : fail(502, 'send');
