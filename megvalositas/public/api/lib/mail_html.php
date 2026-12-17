<?php
// HTML-levelek közös kerete, az állásjelentkezés (karrier@) és a kapcsolat-űrlap (info@) levele.
// Levelezőkliens-biztos HTML: táblázatos elrendezés, inline stílusok, külső kép nélkül
// (a logó beágyazva, cid:debaru-logo). Minden változó érték htmlspecialchars-szal megy ki.
declare(strict_types=1);

const MAIL_GREEN = '#2F8062';
const MAIL_INK = '#1c2420';
const MAIL_MUTED = '#66706a';
const MAIL_LINE = '#e6e8e4';
const MAIL_FONT = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif";

function mail_e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Magyar dátum: 2026. december 16., 17:27
function hu_datetime(?int $ts = null): string
{
    $ts ??= time();
    $m = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    return date('Y', $ts) . '. ' . $m[(int) date('n', $ts) - 1] . ' ' . date('j', $ts) . '., ' . date('H:i', $ts);
}

// A levél kerete: balra igazítva, fehér háttéren, kártya nélkül (mint egy átlagos levél),
// legfeljebb 600 px széles. $preheader: az előnézeti sor a postafiókban.
function mail_layout(string $preheader, string $inner, string $footer, string $lang = 'hu'): string
{
    return '<!DOCTYPE html><html lang="' . mail_e($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title></title></head>'
        . '<body style="margin:0;padding:0;background:#ffffff;">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">' . mail_e($preheader) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#ffffff;"><tr><td align="left" style="padding:24px 20px 32px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" align="left" style="max-width:600px;">'
        . '<tr><td style="padding:0 0 26px;"><img src="cid:debaru-logo" width="112" height="28" alt="DEBARU" style="display:block;border:0;width:112px;height:28px;font-family:' . MAIL_FONT . ';font-size:20px;font-weight:700;color:' . MAIL_GREEN . ';"></td></tr>'
        . '<tr><td style="font-family:' . MAIL_FONT . ';color:' . MAIL_INK . ';">' . $inner . '</td></tr>'
        . '<tr><td style="padding:28px 0 0;"><div style="border-top:1px solid ' . MAIL_LINE . ';padding-top:14px;font-family:' . MAIL_FONT . ';font-size:12px;line-height:18px;color:' . MAIL_MUTED . ';">' . $footer . '</div></td></tr>'
        . '</table></td></tr></table></body></html>';
}

// Egy címke-érték sor a részletek táblázatában ($valueHtml már escape-elt)
function mail_row(string $label, string $valueHtml, bool $last = false): string
{
    $b = $last ? '' : 'border-bottom:1px solid ' . MAIL_LINE . ';';
    return '<tr><td style="padding:11px 0;' . $b . 'width:128px;vertical-align:top;font-size:13px;line-height:20px;color:' . MAIL_MUTED . ';">' . mail_e($label) . '</td>'
        . '<td style="padding:11px 0;' . $b . 'vertical-align:top;font-size:14px;line-height:20px;color:' . MAIL_INK . ';">' . $valueHtml . '</td></tr>';
}

/**
 * Az állásjelentkezés levele a karrier@ címre.
 * $a: nev, email, tel, linkedin, title (pozíció), job_url, lang (HU/EN/DE), files: [[name, size, kind]]
 * Visszaad: ['html' => ..., 'text' => ...]
 */
function apply_mail(array $a): array
{
    $langs = ['HU' => 'magyar', 'EN' => 'angol', 'DE' => 'német'];
    $when = hu_datetime();
    $link = fn (string $href, string $label) => '<a href="' . mail_e($href) . '" style="color:' . MAIL_INK . ';text-decoration:underline;text-decoration-color:#c4c8c3;text-underline-offset:2px;">' . mail_e($label) . '</a>';


    // mellékletek: melyik fájl mi (maguk a fájlok a levél mellékletei)
    $docs = implode('<br>', array_map(fn ($f) => mail_e($f['kind']) . ': <span style="color:' . MAIL_MUTED . ';">' . mail_e($f['name']) . '</span>', $a['files']));
    $rows = mail_row('E-mail', $link(mailto_href($a['email']), $a['email']))
        . mail_row('Telefon', $a['tel'] !== '' ? $link('tel:' . preg_replace('/[^0-9+]/', '', $a['tel']), $a['tel']) : '<span style="color:' . MAIL_MUTED . ';">nincs megadva</span>')
        . mail_row('LinkedIn', $a['linkedin'] !== '' ? $link($a['linkedin'], preg_replace('#^https?://(www\.)?#i', '', $a['linkedin'])) : '<span style="color:' . MAIL_MUTED . ';">nincs megadva</span>')
        . mail_row('Űrlap nyelve', mail_e($langs[$a['lang']] ?? $a['lang']))
        . mail_row('Mellékletek', $docs)
        . mail_row('Beküldve', mail_e($when))
        . mail_row('Adatkezelés', 'Elfogadta az adatkezelési tájékoztatót', true);

    $inner = '<div style="font-size:13px;line-height:18px;color:' . MAIL_MUTED . ';">Új jelentkezés a karrier oldalról</div>'
        . '<h1 style="margin:6px 0 4px;font-size:26px;line-height:32px;font-weight:700;letter-spacing:-0.3px;color:' . MAIL_INK . ';">' . mail_e($a['nev']) . '</h1>'
        . '<div style="margin:0 0 22px;font-size:15px;line-height:22px;color:' . MAIL_INK . ';">jelentkezett erre az állásra: '
        . '<strong>' . mail_e($a['title']) . '</strong>'
        . ($a['job_url'] !== '' ? '<br><span style="font-size:13px;line-height:20px;">' . $link($a['job_url'], preg_replace('#^https?://(www\.)?#i', '', $a['job_url'])) . '</span>' : '') . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid ' . MAIL_LINE . ';">' . $rows . '</table>';

    $footer = 'Ez a levél a debaru.hu karrier oldalának jelentkezési űrlapjáról érkezett. Ha erre a levélre válaszolsz, a válasz közvetlenül '
        . mail_e($a['nev']) . ' címére megy (' . mail_e($a['email']) . ').';

    $text = "Új jelentkezés a karrier oldalról\n\n"
        . $a['nev'] . "\njelentkezett erre az állásra: " . $a['title'] . ($a['job_url'] !== '' ? "\n" . $a['job_url'] : '') . "\n\n"
        . 'E-mail:        ' . $a['email'] . "\n"
        . 'Telefon:       ' . ($a['tel'] ?: 'nincs megadva') . "\n"
        . 'LinkedIn:      ' . ($a['linkedin'] ?: 'nincs megadva') . "\n"
        . 'Űrlap nyelve:  ' . ($langs[$a['lang']] ?? $a['lang']) . "\n"
        . 'Beküldve:      ' . $when . "\n"
        . "Adatkezelés:   elfogadta az adatkezelési tájékoztatót\n"
        . 'Mellékletek:   ' . implode(', ', array_map(fn ($f) => $f['kind'] . ' (' . $f['name'] . ')', $a['files'])) . "\n"
        . "\nHa erre a levélre válaszolsz, a válasz közvetlenül a jelentkezőnek megy.\n";

    return ['html' => mail_layout($a['nev'] . ' jelentkezett: ' . $a['title'], $inner, $footer), 'text' => $text];
}

/**
 * A kapcsolat-űrlap levele az info@ címre (ugyanaz a keret, mint a karrier@ levélé).
 * $a: nev, ceg, email, tel, terulet, terulet_egyeb, hatarido, uzenet, lang (HU/EN/DE), files: [[name, size]]
 * Visszaad: ['html' => ..., 'text' => ...]
 */
function contact_mail(array $a): array
{
    $langs = ['HU' => 'magyar', 'EN' => 'angol', 'DE' => 'német'];
    $when = hu_datetime();
    $none = '<span style="color:' . MAIL_MUTED . ';">nincs megadva</span>';
    $link = fn (string $href, string $label) => '<a href="' . mail_e($href) . '" style="color:' . MAIL_INK . ';text-decoration:underline;text-decoration-color:#c4c8c3;text-underline-offset:2px;">' . mail_e($label) . '</a>';
    $size = fn (int $b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '') . ' MB' : max(1, (int) round($b / 1024)) . ' kB';

    $area = $a['terulet'] !== '' ? $a['terulet'] . ($a['terulet_egyeb'] !== '' ? ' (' . $a['terulet_egyeb'] . ')' : '') : '';
    $docs = $a['files']
        ? implode('<br>', array_map(fn ($f) => mail_e($f['name']) . ' <span style="color:' . MAIL_MUTED . ';">' . mail_e($size((int) ($f['size'] ?? 0))) . '</span>', $a['files']))
        : $none;
    $rows = mail_row('E-mail', $link(mailto_href($a['email']), $a['email']))
        . mail_row('Telefon', $a['tel'] !== '' ? $link('tel:' . preg_replace('/[^0-9+]/', '', $a['tel']), $a['tel']) : $none)
        . mail_row('Cég', $a['ceg'] !== '' ? mail_e($a['ceg']) : $none)
        . mail_row('Terület', $area !== '' ? mail_e($area) : $none)
        . mail_row('Határidő', $a['hatarido'] !== '' ? mail_e($a['hatarido']) : $none)
        . mail_row('Űrlap nyelve', mail_e($langs[$a['lang']] ?? $a['lang']))
        . mail_row('Mellékletek', $docs)
        . mail_row('Beküldve', mail_e($when))
        . mail_row('Adatkezelés', 'Elfogadta az adatkezelési tájékoztatót', true);

    $inner = '<div style="font-size:13px;line-height:18px;color:' . MAIL_MUTED . ';">Új üzenet a kapcsolat oldalról</div>'
        . '<h1 style="margin:6px 0 4px;font-size:26px;line-height:32px;font-weight:700;letter-spacing:-0.3px;color:' . MAIL_INK . ';">' . mail_e($a['nev']) . '</h1>'
        . ($a['ceg'] !== '' ? '<div style="margin:0 0 4px;font-size:15px;line-height:22px;color:' . MAIL_INK . ';">' . mail_e($a['ceg']) . '</div>' : '')
        . '<div style="margin:18px 0 24px;padding:14px 16px;border-left:3px solid ' . MAIL_GREEN . ';background:#f5f7f5;font-size:15px;line-height:23px;color:' . MAIL_INK . ';">'
        . nl2br(mail_e($a['uzenet']), false) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid ' . MAIL_LINE . ';">' . $rows . '</table>';

    $footer = 'Ez a levél a debaru.hu kapcsolat oldalának űrlapjáról érkezett. Ha erre a levélre válaszolsz, a válasz közvetlenül '
        . mail_e($a['nev']) . ' címére megy (' . mail_e($a['email']) . ').';

    $text = "Új üzenet a kapcsolat oldalról\n\n"
        . $a['nev'] . ($a['ceg'] !== '' ? "\n" . $a['ceg'] : '') . "\n\n"
        . "Üzenet:\n" . $a['uzenet'] . "\n\n"
        . 'E-mail:        ' . $a['email'] . "\n"
        . 'Telefon:       ' . ($a['tel'] ?: 'nincs megadva') . "\n"
        . 'Cég:           ' . ($a['ceg'] ?: 'nincs megadva') . "\n"
        . 'Terület:       ' . ($area ?: 'nincs megadva') . "\n"
        . 'Határidő:      ' . ($a['hatarido'] ?: 'nincs megadva') . "\n"
        . 'Űrlap nyelve:  ' . ($langs[$a['lang']] ?? $a['lang']) . "\n"
        . 'Mellékletek:   ' . ($a['files'] ? implode(', ', array_map(fn ($f) => $f['name'] . ' (' . $size((int) ($f['size'] ?? 0)) . ')', $a['files'])) : 'nincs') . "\n"
        . 'Beküldve:      ' . $when . "\n"
        . "Adatkezelés:   elfogadta az adatkezelési tájékoztatót\n"
        . "\nHa erre a levélre válaszolsz, a válasz közvetlenül a feladónak megy.\n";

    $pre = mb_substr(preg_replace('/\s+/u', ' ', $a['uzenet']) ?? '', 0, 110);
    return ['html' => mail_layout($a['nev'] . ': ' . $pre, $inner, $footer), 'text' => $text];
}

// A jelentkezőnek küldött visszaigazolás szövegei. A hangnem a weboldalé: magyarul magázó,
// angolul semleges, németül tegező (mint a német karrier oldal).
const APPLY_CONFIRM_TEXT = [
    'HU' => [
        'subject' => 'Megkaptuk a jelentkezését: %s',
        'pre' => 'Köszönjük, hogy jelentkezett a Debaru %s pozíciójára.',
        'eyebrow' => 'Jelentkezés visszaigazolása',
        'title' => 'Köszönjük a jelentkezését!',
        'hello' => 'Kedves %s!', 'hello_generic' => 'Kedves Jelentkező!',
        'body' => 'Megkaptuk a jelentkezését erre a pozícióra: %s. Kollégáink figyelmesen átnézik az anyagait, és hamarosan felvesszük Önnel a kapcsolatot.',
        'pos' => 'Pozíció', 'when' => 'Beküldve', 'docs' => 'Dokumentumok', 'cv' => 'önéletrajz', 'cover' => 'motivációs levél',
        'questions' => 'Ha kérdése van, vagy szeretne valamit kiegészíteni, egyszerűen válaszoljon erre a levélre.',
        'sign' => 'Üdvözlettel:',
        'footer' => 'Ezt a levelet azért kapta, mert a debaru.hu oldalon jelentkezett egy állásra. Személyes adatait az %s szerint kezeljük.',
        'privacy' => 'adatkezelési tájékoztató', 'privacy_path' => '/adatvedelem', 'html_lang' => 'hu',
    ],
    'EN' => [
        'subject' => 'We received your application: %s',
        'pre' => 'Thank you for applying for the %s position at Debaru.',
        'eyebrow' => 'Application received',
        'title' => 'Thank you for your application!',
        'hello' => 'Dear %s,', 'hello_generic' => 'Dear applicant,',
        'body' => 'We have received your application for this position: %s. Our team will review your documents carefully and get back to you soon.',
        'pos' => 'Position', 'when' => 'Submitted', 'docs' => 'Documents', 'cv' => 'CV', 'cover' => 'cover letter',
        'questions' => 'If you have any questions or would like to add anything, simply reply to this email.',
        'sign' => 'Kind regards,',
        'footer' => 'You are receiving this email because you applied for a job on debaru.hu. We handle your personal data in line with our %s.',
        'privacy' => 'privacy policy', 'privacy_path' => '/en/privacy', 'html_lang' => 'en',
    ],
    'DE' => [
        'subject' => 'Wir haben deine Bewerbung erhalten: %s',
        'pre' => 'Danke für deine Bewerbung als %s bei Debaru.',
        'eyebrow' => 'Bewerbungsbestätigung',
        'title' => 'Danke für deine Bewerbung!',
        'hello' => 'Hallo %s,', 'hello_generic' => 'Hallo,',
        'body' => 'wir haben deine Bewerbung für diese Stelle erhalten: %s. Unser Team prüft deine Unterlagen sorgfältig und meldet sich bald bei dir.',
        'pos' => 'Stelle', 'when' => 'Eingereicht', 'docs' => 'Unterlagen', 'cv' => 'Lebenslauf', 'cover' => 'Motivationsschreiben',
        'questions' => 'Wenn du Fragen hast oder etwas ergänzen möchtest, antworte einfach auf diese E-Mail.',
        'sign' => 'Viele Grüße',
        'footer' => 'Du erhältst diese E-Mail, weil du dich auf debaru.hu auf eine Stelle beworben hast. Deine personenbezogenen Daten behandeln wir gemäß unserer %s.',
        'privacy' => 'Datenschutzerklärung', 'privacy_path' => '/de/datenschutz', 'html_lang' => 'de',
    ],
];

function lang_datetime(string $lang, ?int $ts = null): string
{
    $ts ??= time();
    return match ($lang) {
        'EN' => date('j F Y, H:i', $ts),
        'DE' => date('j', $ts) . '. ' . ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int) date('n', $ts) - 1] . ' ' . date('Y, H:i', $ts),
        default => hu_datetime($ts),
    };
}

// A név csak akkor kerül az idegen címre menő levélbe, ha személynévnek látszik: betűk, szóköz,
// kötőjel, aposztróf, pont (pl. „Dr. Kiss-Nagy Anna”), legfeljebb 6 szó, és nincs benne webcím-
// szerű rész (betű.betű). Más esetben semleges megszólítás: így a név mezőbe írt reklám vagy link
// nem jut el egy harmadik félhez a Debaru nevében.
function mail_plain_name(string $n): bool
{
    return mb_strlen($n) <= 60
        && preg_match("/^\\p{L}[\\p{L}\\p{M} .'\\-]{1,59}$/uD", $n) === 1
        && preg_match('/\\p{L}\\.\\p{L}/u', $n) !== 1
        && count(preg_split('/\\s+/u', trim($n)) ?: []) <= 6;
}

// mailto-link: a cím helyi része kódolva (a valid_email már kiszűri a ?, &, % jeleket, ez a
// második védővonal, hogy a link sose kaphasson tárgyat vagy szöveget).
function mailto_href(string $email): string
{
    $at = strrpos($email, '@');
    return $at === false ? 'mailto:' : 'mailto:' . rawurlencode(substr($email, 0, $at)) . '@' . rawurlencode(substr($email, $at + 1));
}

/**
 * Visszaigazolás a jelentkezőnek, a jelentkezés nyelvén.
 * $a: nev, title (a pozíció neve a jelentkező nyelvén), job_url, lang, site_url, cv (db), cover (db)
 * Szándékosan csak a nevet és a pozíciót tartalmazza a beküldött adatokból (más beírt szöveg
 * nem kerül idegen címre menő levélbe), így az űrlap nem használható kéretlen levelek küldésére.
 * Visszaad: ['subject', 'html', 'text']
 */
function apply_confirm_mail(array $a): array
{
    $t = APPLY_CONFIRM_TEXT[$a['lang']] ?? APPLY_CONFIRM_TEXT['HU'];
    $when = lang_datetime($a['lang']);
    $hello = mail_plain_name($a['nev']) ? sprintf($t['hello'], $a['nev']) : $t['hello_generic'];
    $link = fn (string $href, string $label) => '<a href="' . mail_e($href) . '" style="color:' . MAIL_INK . ';text-decoration:underline;text-decoration-color:#c4c8c3;text-underline-offset:2px;">' . mail_e($label) . '</a>';
    $docs = implode(', ', array_filter([$a['cv'] ? $t['cv'] : '', $a['cover'] ? $t['cover'] : '']));
    $privacyUrl = rtrim($a['site_url'], '/') . $t['privacy_path'];
    $p = fn (string $html, string $m = '0 0 14px') => '<p style="margin:' . $m . ';font-size:15px;line-height:23px;color:' . MAIL_INK . ';">' . $html . '</p>';

    $rows = mail_row($t['pos'], $a['job_url'] !== '' ? $link($a['job_url'], $a['title']) : mail_e($a['title']))
        . mail_row($t['when'], mail_e($when))
        . mail_row($t['docs'], mail_e(mb_strtoupper(mb_substr($docs, 0, 1)) . mb_substr($docs, 1)), true);

    $inner = '<div style="font-size:13px;line-height:18px;color:' . MAIL_MUTED . ';">' . mail_e($t['eyebrow']) . '</div>'
        . '<h1 style="margin:6px 0 18px;font-size:24px;line-height:30px;font-weight:700;letter-spacing:-0.3px;color:' . MAIL_INK . ';">' . mail_e($t['title']) . '</h1>'
        . $p(mail_e($hello))
        . $p(sprintf(mail_e($t['body']), '<strong>' . mail_e($a['title']) . '</strong>'), '0 0 20px')
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid ' . MAIL_LINE . ';border-bottom:1px solid ' . MAIL_LINE . ';margin:0 0 20px;">' . $rows . '</table>'
        . $p(mail_e($t['questions']), '0 0 20px')
        . $p(mail_e($t['sign']) . '<br><strong>Debaru Kft.</strong>', '0');

    $footer = sprintf(mail_e($t['footer']), $link($privacyUrl, $t['privacy']));

    $text = $hello . "\n\n"
        . sprintf($t['body'], $a['title']) . "\n\n"
        . $t['pos'] . ': ' . $a['title'] . ($a['job_url'] !== '' ? ' (' . $a['job_url'] . ')' : '') . "\n"
        . $t['when'] . ': ' . $when . "\n"
        . $t['docs'] . ': ' . $docs . "\n\n"
        . $t['questions'] . "\n\n"
        . $t['sign'] . "\nDebaru Kft.\n\n--\n"
        . sprintf($t['footer'], $t['privacy'] . ' (' . $privacyUrl . ')') . "\n";

    return [
        'subject' => sprintf($t['subject'], $a['title']),
        'html' => mail_layout(sprintf($t['pre'], $a['title']), $inner, $footer, $t['html_lang']),
        'text' => $text,
    ];
}
