<?php
// Az űrlapok titkainak ellenőrzése LEVÉLKÜLDÉS NÉLKÜL.
//   php scripts/check-mail-config.php            (alapból: ~/.debaru/debaru-config.php)
//   DEBARU_CONFIG=/út/config.php php scripts/check-mail-config.php
// - SMTP: CSAK kapcsolódás (+ bejelentkezés, ha van jelszó), majd bontás. Feladót,
//   címzettet, levelet nem ad meg (nincs MAIL FROM / RCPT TO / DATA). Az IP-alapú relay
//   engedélye így nem derül ki: azt az első, a Debaru által a felületről küldött levél mutatja.
// - Turnstile: a titkos kulcsot egy szándékosan érvénytelen tokennel küldi a Cloudflare-nek;
//   a válaszból kiderül, hogy a KULCS jó-e (a token úgyis elbukik).
// Titkot nem ír ki. A tárhelyen ugyanez futtatható SSH-n, ha van.

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

require __DIR__ . '/../public/api/lib/common.php'; // smtp_setup(), mail_from()

$path = getenv('DEBARU_CONFIG') ?: (getenv('HOME') . '/.debaru/debaru-config.php');
$ok = true;
$say = function (bool $good, string $msg) use (&$ok): void {
    if (!$good) $ok = false;
    echo ($good ? '  OK    ' : '  HIBA  ') . $msg . PHP_EOL;
};

echo "Config: $path" . PHP_EOL;
if (!is_file($path)) {
    echo "  HIBA  a fájl nem létezik" . PHP_EOL;
    exit(1);
}
$perm = fileperms($path) & 0777;
$say($perm === 0600, sprintf('jogosultság %o (600 kell)', $perm));
$cfg = require $path;
if (!is_array($cfg)) {
    echo "  HIBA  a fájl nem tömböt ad vissza" . PHP_EOL;
    exit(1);
}

// 1. kitöltöttség
$placeholder = fn ($v) => !is_string($v) || $v === '' || str_starts_with($v, 'IDE-');
echo PHP_EOL . "Kitöltés" . PHP_EOL;
$relayNoAuth = str_contains((string) ($cfg['smtp_host'] ?? ''), 'smtp-relay') && ($cfg['smtp_user'] ?? '') === '' && ($cfg['smtp_pass'] ?? '') === '';
if ($relayNoAuth) {
    echo "  INFO  IP-alapú relay, felhasználó és jelszó nélkül" . PHP_EOL;
}
foreach (array_merge($relayNoAuth ? [] : ['smtp_user', 'smtp_pass'], ['mail_to_contact', 'mail_to_jobs', 'turnstile_secret', 'rate_salt']) as $k) {
    $say(!$placeholder($cfg[$k] ?? null), $k . ($placeholder($cfg[$k] ?? null) ? ' üres vagy minta-érték' : ''));
}
foreach (['smtp_user', 'from_email', 'mail_to_contact', 'mail_to_jobs'] as $k) {
    if (!$placeholder($cfg[$k] ?? null)) {
        $say((bool) filter_var($cfg[$k], FILTER_VALIDATE_EMAIL), "$k e-mail-cím formátuma");
    }
}
if (!$placeholder($cfg['smtp_pass'] ?? null) && str_contains($cfg['smtp_pass'], ' ')) {
    $say(false, 'smtp_pass szóközt tartalmaz: a Google alkalmazásjelszót szóközök nélkül, egyben írd be (16 betű)');
}
$say(empty($cfg['dry_run']), 'dry_run kikapcsolva (élesben false kell)');
$say(empty($cfg['turnstile_test']), 'turnstile_test kikapcsolva (élesben false kell)');

// 2. SMTP: csak kapcsolódás (+ bejelentkezés). Levél, feladó, címzett: nincs.
echo PHP_EOL . "SMTP ({$cfg['smtp_host']}:{$cfg['smtp_port']})" . PHP_EOL;
if (!$relayNoAuth && ($placeholder($cfg['smtp_user'] ?? null) || $placeholder($cfg['smtp_pass'] ?? null))) {
    $say(false, 'kihagyva: hiányzó felhasználó vagy jelszó');
} else {
    $m = new PHPMailer(true);
    smtp_setup($m, $cfg);
    try {
        $say($m->smtpConnect(), 'kapcsolódás' . ($m->SMTPAuth ? ' és bejelentkezés (' . $cfg['smtp_user'] . ')' : ''));
    } catch (MailException $e) {
        $msg = $e->getMessage();
        $hint = stripos($msg, 'authenticate') !== false
            ? ' (rossz jelszó, vagy nem alkalmazásjelszó; a fióknál kell a 2 lépéses azonosítás)'
            : (stripos($msg, 'connect') !== false ? ' (a hálózat nem engedi ki a kapcsolatot erre a portra)' : '');
        $say(false, 'sikertelen' . $hint);
    } finally {
        $m->smtpClose();
    }
}

// 3. Turnstile titkos kulcs
echo PHP_EOL . "Cloudflare Turnstile" . PHP_EOL;
if ($placeholder($cfg['turnstile_secret'] ?? null)) {
    $say(false, 'kihagyva: hiányzó titkos kulcs');
} elseif (str_starts_with($cfg['turnstile_secret'], '1x0000') || str_starts_with($cfg['turnstile_secret'], '2x0000') || str_starts_with($cfg['turnstile_secret'], '3x0000')) {
    $say(false, 'ez a Cloudflare TESZT-kulcsa, élesben a Debaru saját kulcsa kell');
} else {
    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['secret' => $cfg['turnstile_secret'], 'response' => 'szandekosan-ervenytelen']),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $res = curl_exec($ch);
    $data = is_string($res) ? json_decode($res, true) : null;
    $codes = is_array($data) ? ($data['error-codes'] ?? []) : [];
    if (!is_array($data)) {
        $say(false, 'a Cloudflare nem érhető el');
    } elseif (in_array('invalid-input-secret', $codes, true)) {
        $say(false, 'a titkos kulcs érvénytelen');
    } else {
        $say(true, 'a titkos kulcsot a Cloudflare elfogadta');
    }
}

$hosts = $cfg['allowed_hosts'] ?? [];
echo PHP_EOL . 'Engedélyezett oldalak (allowed_hosts): ' . implode(', ', $hosts) . PHP_EOL;
echo PHP_EOL . ($ok ? 'Minden rendben.' : 'Van javítanivaló (lásd fent).') . PHP_EOL;
exit($ok ? 0 : 1);
