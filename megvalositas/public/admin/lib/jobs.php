<?php
// Állások az adminban: ugyanaz az ellenőrzés, mint a weboldalon (src/lib/jobs.js parseJobs),
// PHP-ban. Ami itt hibátlan, az a weboldalon is megjelenik. A mentés zárolt és atomikus,
// előtte a régi állapot az előzmények közé kerül (visszaállítható).
declare(strict_types=1);

// Területek: a fájl "teruletek" listájából (Kategóriák oldal); ha nincs, ez az alapértelmezés.
// Ugyanaz, mint a weboldalon (src/lib/jobs.js DEFAULT_DEPTS, parseDepts).
const JOB_DEFAULT_DEPTS = [
    ['kulcs' => 'tervezes', 'hu' => 'Tervezés', 'en' => 'Design', 'de' => 'Planung'],
    ['kulcs' => 'automatizalas', 'hu' => 'Automatizálás', 'en' => 'Automation', 'de' => 'Automatisierung'],
    ['kulcs' => 'gyartas', 'hu' => 'Gyártás', 'en' => 'Manufacturing', 'de' => 'Fertigung'],
    ['kulcs' => 'kivitelezes', 'hu' => 'Kivitelezés', 'en' => 'Installation', 'de' => 'Montage'],
    ['kulcs' => 'gyakornok', 'hu' => 'Gyakornok', 'en' => 'Internship', 'de' => 'Praktikum'],
];
const JOB_DEPT_KEY_RE = '/^[a-z][a-z0-9-]{1,30}$/D';
const JOB_MAX_DEPTS = 20;
const JOB_DEPT_NAME_MAX = 40;
const JOB_EMPLOYMENT = ['FULL_TIME' => 'Teljes munkaidő', 'PART_TIME' => 'Részmunkaidő', 'INTERN' => 'Gyakornoki', 'CONTRACTOR' => 'Vállalkozói', 'TEMPORARY' => 'Határozott idejű'];
const JOB_LANGS = ['hu' => 'Magyar', 'en' => 'Angol', 'de' => 'Német'];
const JOB_MAX = 40;
const JOB_SLUG_RE = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';
const JOB_PHOTO_RE = '/^\/kepek\/[a-z0-9][a-z0-9_-]*(?:\.[a-z0-9_-]+)*\.(?:webp|jpe?g|png|avif)$/iD';
// [mező, címke, kötelező, max. hossz]
const JOB_TEXT = [
    ['cim', 'Állás neve', true, 120],
    ['osszefoglalo', 'Összefoglaló (1-2 mondat)', true, 400],
    ['szint', 'Szint (pl. Medior / senior)', false, 60],
    ['helyszin', 'Helyszín', true, 80],
    ['munkaido', 'Munkaidő', true, 80],
    ['munkarend', 'Munkarend', true, 80],
    ['tapasztalat', 'Tapasztalat', false, 80],
    ['nyelv', 'Nyelvtudás', false, 120],
];
// [mező, címke, kötelező, max. elemszám, max. hossz / elem]
const JOB_LISTS = [
    ['attekintes', 'Áttekintés (bekezdések)', true, 6, 1200],
    ['feladatok', 'Feladatok', true, 20, 300],
    ['elvarasok', 'Elvárások', true, 20, 300],
    ['elony', 'Előnyt jelent', false, 20, 300],
    ['kinalunk', 'Amit kínálunk', false, 20, 300],
];
const JOB_HISTORY_KEEP = 1000;

function job_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d');
}

// A JS .length-ével azonos hossz (UTF-16 kódegységek)
function js_len(string $s): int
{
    return intdiv(strlen((string) mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
}

function job_valid_date(mixed $s): bool
{
    if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $s)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $s));
    return checkdate($m, $d, $y);
}

// A JS cleanText() megfelelője: vezérlőkarakterek ki, szóközök összevonva, gondolatjel -> " - ".
const JS_WS = '[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';
function job_clean(string $v): string
{
    $s = preg_replace('/[\x{0000}-\x{001F}\x{007F}\x{2028}\x{2029}]/u', ' ', $v) ?? '';
    $s = preg_replace('/' . JS_WS . '+/u', ' ', $s) ?? '';
    $s = preg_replace('/^' . JS_WS . '+|' . JS_WS . '+$/u', '', $s) ?? '';
    if (str_contains($s, '—')) {
        $s = preg_replace('/' . JS_WS . '*—' . JS_WS . '*/u', ' - ', $s) ?? '';
    }
    return $s;
}

// Egy nyelvi blokk ellenőrzése. Visszaad: [hibák]
function job_check_lang(mixed $raw, string $lang, string $where): array
{
    if (!is_array($raw) || array_is_list($raw) && $raw !== []) {
        return ["$where: a nyelvi blokk hibás"];
    }
    $errs = [];
    if ($lang !== 'hu') {
        $slug = $raw['slug'] ?? null;
        if (!is_string($slug) || !preg_match(JOB_SLUG_RE, $slug) || js_len($slug) > 90) {
            $errs[] = "$where: a cím vége (slug) hiányzik vagy hibás (csak kisbetű, szám, kötőjel)";
        }
    }
    foreach (JOB_TEXT as [$key, $label, $req, $max]) {
        $v = $raw[$key] ?? null;
        if ($v === null || $v === '') {
            if ($req) {
                $errs[] = "$where: hiányzik: $label";
            }
            continue;
        }
        if (!is_string($v)) {
            $errs[] = "$where: $label nem szöveg";
            continue;
        }
        $c = job_clean($v);
        if (js_len($c) > $max) {
            $errs[] = "$where: $label túl hosszú (" . js_len($c) . " karakter, legfeljebb $max)";
        }
    }
    foreach (JOB_LISTS as [$key, $label, $req, $maxItems, $max]) {
        $v = $raw[$key] ?? [];
        if (!is_array($v) || !array_is_list($v)) {
            $errs[] = "$where: $label nem lista";
            continue;
        }
        $n = 0;
        foreach ($v as $item) {
            if (!is_string($item)) {
                $errs[] = "$where: $label egyik eleme nem szöveg";
                continue;
            }
            $c = job_clean($item);
            if (js_len($c) > $max) {
                $errs[] = "$where: $label egyik eleme túl hosszú (" . js_len($c) . " karakter, legfeljebb $max)";
            } elseif ($c !== '') {
                $n++;
            }
        }
        if ($req && $n === 0) {
            $errs[] = "$where: üres: $label";
        }
        if ($n > $maxItems) {
            $errs[] = "$where: $label: túl sok elem ($n, legfeljebb $maxItems)";
        }
    }
    return $errs;
}

// A területlista ellenőrzése (a weboldal parseDepts-e). Visszaad: [érvényes lista, hibák].
function job_depts_check(?array $data): array
{
    if (!is_array($data) || !array_key_exists('teruletek', $data) || $data['teruletek'] === null) {
        return [JOB_DEFAULT_DEPTS, []];
    }
    $raw = $data['teruletek'];
    if (!is_array($raw) || ($raw !== [] && !array_is_list($raw))) {
        return [JOB_DEFAULT_DEPTS, ['A "teruletek" nem lista.']];
    }
    $errs = [];
    if (count($raw) > JOB_MAX_DEPTS) {
        $errs[] = 'Túl sok terület (legfeljebb ' . JOB_MAX_DEPTS . ').';
    }
    $out = [];
    $seen = [];
    foreach (array_slice($raw, 0, JOB_MAX_DEPTS) as $i => $d) {
        $n = ($i + 1) . '. terület';
        if (!is_array($d) || ($d !== [] && array_is_list($d))) {
            $errs[] = "$n: nem objektum.";
            continue;
        }
        $k = $d['kulcs'] ?? null;
        if (!is_string($k) || !preg_match(JOB_DEPT_KEY_RE, $k)) {
            $errs[] = "$n: hibás kulcs.";
            continue;
        }
        if (isset($seen[$k])) {
            $errs[] = "$n: a(z) \"$k\" kulcs már szerepel.";
            continue;
        }
        $o = ['kulcs' => $k];
        foreach (['hu', 'en', 'de'] as $l) {
            $v = $d[$l] ?? '';
            $c = is_string($v) ? job_clean($v) : '';
            if ($c === '' || js_len($c) > JOB_DEPT_NAME_MAX) {
                $errs[] = "$n: hiányzik vagy túl hosszú a(z) $l név.";
                continue 2;
            }
            $o[$l] = $c;
        }
        $seen[$k] = true;
        $out[] = $o;
    }
    return [$out ?: JOB_DEFAULT_DEPTS, $errs];
}

function job_depts(?array $data): array
{
    return job_depts_check($data)[0];
}

// A kérésben érvényes területlista (index.php állítja be a fájl betöltése után; a nézetek ezt használják).
function job_depts_current(?array $set = null): array
{
    static $cur = null;
    if ($set !== null) {
        $cur = $set;
    }
    return $cur ?? JOB_DEFAULT_DEPTS;
}

// Kulcs a magyar névből: ékezetek nélkül, kisbetű, kötőjel. Ütközésnél -2, -3...
function job_dept_key(string $name, array $taken): string
{
    $s = mb_strtolower($name);
    $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u', 'ä' => 'a', 'ß' => 'ss']);
    $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    if (!preg_match('/^[a-z]/', $s)) {
        $s = 'terulet' . ($s !== '' ? '-' . $s : '');
    }
    $s = rtrim(substr($s, 0, 26), '-');
    if (strlen($s) < 2) {
        $s = 'terulet';
    }
    $k = $s;
    for ($n = 2; in_array($k, $taken, true); $n++) {
        $k = $s . '-' . $n;
    }
    return $k;
}

// kulcs => név az adott nyelven
function job_dept_labels(?array $data, string $lang = 'hu'): array
{
    return array_column(job_depts($data), $lang, 'kulcs');
}

// A teljes lista ellenőrzése, állásonként. Visszaad: ['#<index>' => [hibák]] (az állás nem jelenik
// meg) és ['#<index>:<nyelv>' => [hibák]] (csak azon a nyelven nem jelenik meg). Az elfogadás
// pontosan a weboldalé (parseJobs).
function jobs_check(array $list, ?array $deptKeys = null): array
{
    $deptKeys ??= array_column(JOB_DEFAULT_DEPTS, 'kulcs');
    $byJob = [];
    $seen = ['hu' => [], 'en' => [], 'de' => []];
    foreach (array_slice($list, 0, JOB_MAX) as $i => $raw) {
        $key = '#' . $i;
        if (!is_array($raw) || array_is_list($raw)) {
            $byJob[$key] = ['A bejegyzés nem állás.'];
            continue;
        }
        $id = $raw['azonosito'] ?? null;
        if (!is_string($id) || !preg_match(JOB_SLUG_RE, $id) || js_len($id) > 90) {
            $byJob[$key] = ['Az azonosító hiányzik vagy hibás (csak kisbetű, szám, kötőjel).'];
            continue;
        }
        $errs = [];
        if (isset($seen['hu'][$id])) {
            $errs[] = 'Ez az azonosító már szerepel egy korábbi állásnál.';
        }
        if (!in_array($raw['terulet'] ?? null, $deptKeys, true)) {
            $errs[] = 'Hibás terület.';
        }
        if (!isset(JOB_EMPLOYMENT[$raw['foglalkoztatas'] ?? ''])) {
            $errs[] = 'Hibás foglalkoztatási forma.';
        }
        if (array_key_exists('aktiv', $raw) && $raw['aktiv'] !== null && !is_bool($raw['aktiv'])) {
            $errs[] = 'Az "aktiv" értéke true vagy false legyen.';
        }
        if (array_key_exists('kulfoldi', $raw) && $raw['kulfoldi'] !== null && !is_bool($raw['kulfoldi'])) {
            $errs[] = 'A "kulfoldi" értéke true vagy false legyen.';
        }
        $kep = $raw['kep'] ?? null;
        if ($kep !== null && $kep !== '' && (!is_string($kep) || !preg_match(JOB_PHOTO_RE, $kep) || str_contains($kep, '..'))) {
            $errs[] = 'A kép csak a /kepek/ mappából lehet.';
        }
        if (!job_valid_date($raw['meghirdetve'] ?? null)) {
            $errs[] = 'A meghirdetés dátuma hiányzik vagy hibás.';
        }
        $dl = $raw['hatarido'] ?? '';
        if ($dl !== '' && !job_valid_date($dl)) {
            $errs[] = 'A határidő üres vagy ÉÉÉÉ-HH-NN dátum legyen.';
        }
        $langOk = [];
        foreach (JOB_LANGS as $l => $lname) {
            if (!array_key_exists($l, $raw) || $raw[$l] === null) {
                continue;
            }
            $le = job_check_lang($raw[$l], $l, $lname);
            if ($l !== 'hu' && !$le && isset($seen[$l][$raw[$l]['slug']])) {
                $le[] = "$lname: a cím vége (slug) már szerepel egy korábbi állásnál";
            }
            if ($l === 'hu') {
                $errs = array_merge($errs, $le);
            } elseif ($le) {
                $byJob[$key . ':' . $l] = $le; // a hibás angol/német blokk csak azon a nyelven hiányzik
            } else {
                $langOk[$l] = $raw[$l]['slug'];
            }
        }
        if (!isset($raw['hu']) || !is_array($raw['hu'])) {
            $errs[] = 'A magyar szöveg kötelező.';
        }
        if ($errs) {
            $byJob[$key] = $errs;
            continue;
        }
        $seen['hu'][$id] = true;
        foreach ($langOk as $l => $slug) {
            $seen[$l][$slug] = true;
        }
    }
    if (count($list) > JOB_MAX) {
        $byJob['_'] = ['Legfeljebb ' . JOB_MAX . ' állás lehet, a többi nem jelenik meg.'];
    }
    return $byJob;
}

function job_status(array $j): string
{
    if (($j['aktiv'] ?? true) === false) {
        return 'rejtett';
    }
    $dl = is_string($j['hatarido'] ?? null) ? $j['hatarido'] : '';
    return ($dl !== '' && $dl < job_today()) ? 'lejart' : 'lathato';
}

// ---------------------------------------------------------------------------
// Fájl: olvasás (teljes tartalom + ujjlenyomat), mentés előzménnyel

function jobs_load(): array
{
    try {
        $data = jobs_db_load();
    } catch (Throwable $e) {
        error_log('debaru admin: az állások nem tölthetők be: ' . $e->getMessage());
        admin_halt(503, 'Az adatbázis most nem érhető el. Próbáld újra pár perc múlva.');
    }
    return ['data' => $data, 'hash' => jobs_state_hash($data), 'raw_error' => false];
}


// Mentés: zárolva, ujjlenyomat-egyezéssel (ha közben más módosított, nem írunk felül),
// a régi állapot az előzményekbe, az új atomikusan a helyére. Visszaad: null vagy hibaüzenet.
function jobs_save(array $data, string $baseHash, string $user, string $action, array $detail): ?string
{
    try {
        $err = db_locked('jobs', function () use ($data, $baseHash, $user, $action, $detail) {
            $cur = jobs_db_load();
            if (!hash_equals(jobs_state_hash($cur), $baseHash)) {
                return 'Közben valaki más módosította az állásokat. Töltsd be újra az oldalt, és ismételd meg a módosítást.';
            }
            jobs_db_write($data, $user, function (PDO $pdo) use ($cur, $user, $action, $detail) {
                $json = jobs_json($cur);
                $pdo->prepare('INSERT INTO job_history (created_at, actor_email, action, detail, state_before, state_hash) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([db_now(), $user, $action, $detail ? jobs_json($detail) : null, $json, hash('sha256', $json)]);
                $pdo->exec('DELETE FROM job_history WHERE id <= (SELECT id FROM (SELECT id FROM job_history ORDER BY id DESC LIMIT 1 OFFSET ' . JOB_HISTORY_KEEP . ') t)');
            });
            return null;
        });
    } catch (Throwable $e) {
        error_log('debaru admin: az állások mentése nem sikerült: ' . $e->getMessage());
        return 'A mentés nem sikerült (adatbázis-hiba). Semmi nem változott, próbáld újra.';
    }
    if ($err === null) {
        admin_audit('jobs_' . $action, $user, $detail);
    }
    return $err;
}

function jobs_history(): array
{
    $out = [];
    $tz = new DateTimeZone('Europe/Budapest');
    foreach (db_q('SELECT id, created_at, actor_email, action, state_hash FROM job_history ORDER BY id DESC') as $r) {
        $t = (new DateTimeImmutable((string) $r['created_at'], new DateTimeZone('UTC')))->setTimezone($tz);
        $out[] = ['file' => (string) $r['id'], 'date' => $t->format('Y-m-d H:i:s'), 'user' => (string) $r['actor_email'], 'action' => $r['action'], 'hash' => $r['state_hash']];
    }
    return $out;
}

// Egy előzmény-fájl tartalma (null, ha hibás). A fájlnév formátumát a hívó ellenőrzi.
function jobs_history_read(string $file): ?array
{
    if (!ctype_digit($file)) {
        return null;
    }
    $raw = db_q('SELECT state_before FROM job_history WHERE id = ?', [(int) $file])->fetchColumn();
    $d = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($d) && is_array($d['allasok'] ?? null) ? $d : null;
}

// Két sorozat különbsége (leghosszabb közös részsorozat). Visszaad: [['=', x] | ['-', x] | ['+', x], ...].
// Költségkorlát: egy hívás legfeljebb 250 000, egy oldalbetöltés összesen DIFF_BUDGET cellát
// számolhat (különben egy hosszú, sokszor módosított szöveg percekig foglalná a szervert); e fölött
// a különbség durva: a teljes régi rész törölve, a teljes új beszúrva.
const DIFF_BUDGET = 3_000_000;

function diff_seq(array $a, array $b): array
{
    static $spent = 0;
    // közös eleje és vége: olcsó, és a legtöbb módosításnál a táblázat így kicsi marad
    $a = array_values($a);
    $b = array_values($b);
    $na = count($a);
    $nb = count($b);
    $p = 0;
    while ($p < $na && $p < $nb && $a[$p] === $b[$p]) {
        $p++;
    }
    $q = 0;
    while ($q < $na - $p && $q < $nb - $p && $a[$na - 1 - $q] === $b[$nb - 1 - $q]) {
        $q++;
    }
    $pre = array_map(fn ($x) => ['=', $x], array_slice($a, 0, $p));
    $post = array_map(fn ($x) => ['=', $x], array_slice($a, $na - $q));
    $a = array_slice($a, $p, $na - $p - $q);
    $b = array_slice($b, $p, $nb - $p - $q);
    $n = count($a);
    $m = count($b);
    if ($n * $m > 250000 || $spent + $n * $m > DIFF_BUDGET) {
        return array_merge($pre, array_map(fn ($x) => ['-', $x], $a), array_map(fn ($x) => ['+', $x], $b), $post);
    }
    $spent += $n * $m;
    $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $L[$i][$j] = $a[$i] === $b[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
        }
    }
    $out = $pre;
    $i = $j = 0;
    while ($i < $n && $j < $m) {
        if ($a[$i] === $b[$j]) {
            $out[] = ['=', $a[$i++]];
            $j++;
        } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
            $out[] = ['-', $a[$i++]];
        } else {
            $out[] = ['+', $b[$j++]];
        }
    }
    while ($i < $n) {
        $out[] = ['-', $a[$i++]];
    }
    while ($j < $m) {
        $out[] = ['+', $b[$j++]];
    }
    return array_merge($out, $post);
}

// Listaelemek különbsége: az egymás melletti törölt + új elemekből "módosított" pár lesz.
// Visszaad: [['=', x] | ['-', x] | ['+', x] | ['~', régi, új], ...]
function diff_list(array $a, array $b): array
{
    $out = [];
    $del = $ins = [];
    $flush = function () use (&$out, &$del, &$ins) {
        $k = min(count($del), count($ins));
        for ($i = 0; $i < $k; $i++) {
            $out[] = ['~', $del[$i], $ins[$i]];
        }
        foreach (array_slice($del, $k) as $x) {
            $out[] = ['-', $x];
        }
        foreach (array_slice($ins, $k) as $x) {
            $out[] = ['+', $x];
        }
        $del = $ins = [];
    };
    foreach (diff_seq($a, $b) as $op) {
        if ($op[0] === '-') {
            $del[] = $op[1];
        } elseif ($op[0] === '+') {
            $ins[] = $op[1];
        } else {
            $flush();
            $out[] = $op;
        }
    }
    $flush();
    return $out;
}

function job_field_label(string $f): string
{
    foreach (array_merge(JOB_TEXT, JOB_LISTS) as $d) {
        if ($d[0] === $f) {
            return trim((string) preg_replace('/\s*\(.*\)$/', '', $d[1]));
        }
    }
    return $f === 'slug' ? 'Webcím' : $f;
}

// Mi változott két állapot között, állásonként és mezőnként.
// Visszaad: [['text' => egysoros összefoglaló, 'rows' => [['label', 'type' => value|text|list, 'old', 'new'], ...]], ...]
// Hibatűrő változat: egy kézzel elrontott (pl. rossz típusú mezőt tartalmazó) előzményfájl ne
// döntse le az Előzmények oldalt.
function jobs_changes(?array $before, ?array $after): array
{
    try {
        return jobs_changes_raw($before, $after);
    } catch (\Throwable $e) {
        error_log('debaru admin: előzmény-összehasonlítás hiba: ' . $e->getMessage());
        return [['text' => 'Nem sikerült összehasonlítani (hibás formátumú állapot)', 'rows' => []]];
    }
}

function jobs_changes_raw(?array $before, ?array $after): array
{
    if ($before === null || $after === null) {
        return [['text' => 'Az állapot nem olvasható.', 'rows' => []]];
    }
    $name = fn (array $j) => is_string($j['hu']['cim'] ?? null) && $j['hu']['cim'] !== '' ? $j['hu']['cim'] : (string) ($j['azonosito'] ?? '?');
    $index = function (array $list): array {
        $o = [];
        foreach ($list as $j) {
            if (is_array($j)) {
                $o[(string) ($j['azonosito'] ?? '#' . count($o))] = $j;
            }
        }
        return $o;
    };
    $b = $index($before['allasok']);
    $a = $index($after['allasok']);
    $out = [];
    $renamed = null;
    $renamedFrom = '';

    $added = array_diff_key($a, $b);
    $removed = array_diff_key($b, $a);
    // egy állás azonosítója változott (mentés): ugyanaz az állás, nem törlés + új
    if (count($added) === 1 && count($removed) === 1) {
        $renamed = (string) array_key_first($added);
        $renamedFrom = (string) array_key_first($removed);
        $b = $index(array_map(fn ($j) => is_array($j) && (string) ($j['azonosito'] ?? '') === $renamedFrom ? ['azonosito' => $renamed] + $j : $j, $before['allasok']));
        $added = $removed = [];
    }
    foreach ($added as $j) {
        $out[] = ['text' => 'Új állás: ' . $name($j), 'rows' => []];
    }
    foreach ($removed as $j) {
        $out[] = ['text' => 'Állás törölve: ' . $name($j), 'rows' => []];
    }

    $deptOld = job_dept_labels($before);
    $deptNew = job_dept_labels($after);
    $none = fn ($v) => $v === null || $v === '' ? 'nincs' : (string) $v;
    $fmt = [
        'terulet' => ['Kategória', fn ($v, $old) => $none(($old ? $deptOld : $deptNew)[$v] ?? $v)],
        'foglalkoztatas' => ['Foglalkoztatás', fn ($v) => $none(JOB_EMPLOYMENT[$v] ?? $v)],
        'kulfoldi' => ['Külföldi munka', fn ($v) => $v ? 'igen' : 'nem'],
        'kep' => ['Kép', fn ($v) => is_string($v) && $v !== '' ? basename($v) : 'nincs'],
        'meghirdetve' => ['Meghirdetés dátuma', fn ($v) => $none($v)],
        'hatarido' => ['Határidő', fn ($v) => $none($v)],
    ];
    foreach (array_intersect_key($a, $b) as $k => $j) {
        $old = $b[$k];
        if (($old['aktiv'] ?? true) !== ($j['aktiv'] ?? true)) {
            $out[] = ['text' => $name($j) . ': ' . (($j['aktiv'] ?? true) === false ? 'elrejtve' : 'megjelenítve'), 'rows' => []];
        }
        $parts = [];
        $rows = [];
        if ($k === $renamed) {
            $parts[] = 'webcím: ' . $renamedFrom . ' → ' . $renamed;
            $rows[] = ['label' => 'Webcím (magyar)', 'type' => 'value', 'old' => $renamedFrom, 'new' => $renamed];
        }
        foreach ($fmt as $f => [$label, $show]) {
            if (($old[$f] ?? null) != ($j[$f] ?? null)) {
                $o = $show($old[$f] ?? null, true);
                $n = $show($j[$f] ?? null, false);
                $parts[] = mb_strtolower($label) . ': ' . $o . ' → ' . $n;
                $rows[] = ['label' => $label, 'type' => 'value', 'old' => $o, 'new' => $n];
            }
        }
        foreach (JOB_LANGS as $lang => $langName) {
            $lo = is_array($old[$lang] ?? null) ? $old[$lang] : null;
            $ln = is_array($j[$lang] ?? null) ? $j[$lang] : null;
            $lc = mb_strtolower($langName);
            if ($lo === null && $ln === null) {
                continue;
            }
            if ($lo === null || $ln === null) {
                $parts[] = $lc . ' változat ' . ($lo === null ? 'hozzáadva' : 'törölve');
                continue;
            }
            $fields = [];
            foreach (array_unique(array_merge(['slug'], array_column(JOB_TEXT, 0), array_column(JOB_LISTS, 0), array_keys($lo), array_keys($ln))) as $f) {
                $vo = $lo[$f] ?? null;
                $vn = $ln[$f] ?? null;
                if ($vo === $vn) {
                    continue;
                }
                $label = job_field_label((string) $f);
                if (is_array($vo) || is_array($vn)) {
                    $lo2 = array_values(array_map('strval', array_filter(is_array($vo) ? $vo : [], 'is_scalar')));
                    $ln2 = array_values(array_map('strval', array_filter(is_array($vn) ? $vn : [], 'is_scalar')));
                    $ops = diff_list($lo2, $ln2);
                    $c = ['+' => 0, '-' => 0, '~' => 0];
                    foreach ($ops as $op) {
                        if ($op[0] !== '=') {
                            $c[$op[0]]++;
                        }
                    }
                    $cnt = array_filter([$c['+'] ? '+' . $c['+'] . ' sor' : '', $c['-'] ? '−' . $c['-'] . ' sor' : '', $c['~'] ? $c['~'] . ' sor módosítva' : '']);
                    $fields[] = $label . ($cnt ? ' (' . implode(', ', $cnt) . ')' : ' (sorrend)');
                    $rows[] = ['label' => $langName . ' · ' . $label, 'type' => 'list', 'old' => $lo2, 'new' => $ln2];
                } else {
                    $fields[] = $label;
                    $rows[] = ['label' => $langName . ' · ' . $label, 'type' => 'text', 'old' => is_scalar($vo) ? (string) $vo : '', 'new' => is_scalar($vn) ? (string) $vn : ''];
                }
            }
            if ($fields) {
                $parts[] = $lc . ': ' . implode(', ', $fields);
            }
        }
        if ($parts) {
            $out[] = ['text' => $name($j) . ': ' . implode('; ', $parts), 'rows' => $rows];
        }
    }

    // sorrend: csak a mindkét állapotban meglévő állások relatív sorrendje számít
    $ob = array_values(array_filter(array_keys($b), fn ($k) => isset($a[$k])));
    $oa = array_values(array_filter(array_keys($a), fn ($k) => isset($b[$k])));
    if ($ob !== $oa) {
        $moved = array_keys(array_filter($oa, fn ($k, $i) => $ob[$i] !== $k, ARRAY_FILTER_USE_BOTH));
        $out[] = ['text' => count($moved) === 2
            ? 'Sorrend: ' . $name($a[$oa[$moved[0]]]) . ' és ' . $name($a[$oa[$moved[1]]]) . ' helyet cserélt'
            : 'Állások sorrendje módosítva', 'rows' => []];
    }

    // kategóriák
    $db = [];
    foreach (job_depts($before) as $d) {
        $db[$d['kulcs']] = $d;
    }
    $da = [];
    foreach (job_depts($after) as $d) {
        $da[$d['kulcs']] = $d;
    }
    foreach (array_diff_key($da, $db) as $d) {
        $out[] = ['text' => 'Új kategória: ' . $d['hu'] . ' (' . $d['en'] . ', ' . $d['de'] . ')', 'rows' => []];
    }
    foreach (array_diff_key($db, $da) as $d) {
        $out[] = ['text' => 'Kategória törölve: ' . $d['hu'], 'rows' => []];
    }
    foreach (array_intersect_key($da, $db) as $k => $d) {
        $ch = [];
        foreach (['hu' => 'magyar', 'en' => 'angol', 'de' => 'német'] as $l => $ln) {
            if ($db[$k][$l] !== $d[$l]) {
                $ch[] = $ln . ': ' . $db[$k][$l] . ' → ' . $d[$l];
            }
        }
        if ($ch) {
            $out[] = ['text' => 'Kategória (' . $d['hu'] . ') átnevezve, ' . implode('; ', $ch), 'rows' => []];
        }
    }
    $kb = array_values(array_filter(array_keys($db), fn ($k) => isset($da[$k])));
    $ka = array_values(array_filter(array_keys($da), fn ($k) => isset($db[$k])));
    if ($kb !== $ka) {
        $out[] = ['text' => 'Kategóriák sorrendje módosítva', 'rows' => []];
    }
    return $out ?: [['text' => 'Nincs látható változás', 'rows' => []]];
}

function jobs_change_summary(?array $before, ?array $after): array
{
    return array_column(jobs_changes($before, $after), 'text');
}

// A választható képek: csak a weboldal saját /kepek/ mappájából
function job_photos(): array
{
    $dir = dirname(__DIR__, 2) . '/kepek';
    $out = [];
    foreach (glob($dir . '/*') ?: [] as $f) {
        $p = '/kepek/' . basename($f);
        if (is_file($f) && preg_match(JOB_PHOTO_RE, $p)) {
            $out[] = $p;
        }
    }
    sort($out);
    return $out;
}

// Ékezetes betűk ékezet nélkül (magyar, német és a szomszédos nyelvek). Az admin.js-ben ugyanez.
const JOB_SLUG_MAP = [
    'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'ā' => 'a', 'ą' => 'a', 'ă' => 'a',
    'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ě' => 'e', 'ę' => 'e',
    'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i',
    'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'ő' => 'o', 'õ' => 'o', 'ø' => 'o', 'ō' => 'o',
    'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ű' => 'u', 'ů' => 'u', 'ū' => 'u',
    'ý' => 'y', 'ÿ' => 'y', 'ç' => 'c', 'č' => 'c', 'ć' => 'c', 'š' => 's', 'ś' => 's', 'ș' => 's', 'ş' => 's',
    'ž' => 'z', 'ź' => 'z', 'ż' => 'z', 'ň' => 'n', 'ń' => 'n', 'ñ' => 'n', 'ř' => 'r', 'ť' => 't', 'ț' => 't', 'ţ' => 't',
    'ď' => 'd', 'đ' => 'd', 'ľ' => 'l', 'ĺ' => 'l', 'ł' => 'l', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe',
];

// Webcím (slug) szövegből: ékezet nélkül, kisbetű, szám, kötőjel, legfeljebb 90 karakter, szóhatáron
// vágva. Németben ä/ö/ü/ß → ae/oe/ue/ss (a szokásos német írásmód), máshol csak az ékezet tűnik el.
// Pontosan ugyanez fut a böngészőben is (admin.js slugify).
function job_slugify(string $s, string $lang = 'hu'): string
{
    $s = mb_strtolower($s, 'UTF-8');
    if ($lang === 'de') {
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    }
    $s = strtr($s, JOB_SLUG_MAP);
    $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    if (strlen($s) > 90) {
        $s = substr($s, 0, 90);
        $cut = strrpos($s, '-');
        $s = rtrim($cut !== false && $cut > 40 ? substr($s, 0, $cut) : $s, '-');
    }
    return $s;
}

// Űrlapból állás. A szövegek tisztítva kerülnek a fájlba (pontosan az, ami megjelenik).
// A webcím tisztítva kerül be; üresen a nyelv állásnevéből készül.
function job_from_post(array $p): array
{
    $str = fn ($k) => is_string($p[$k] ?? null) ? (string) $p[$k] : '';
    $j = [
        'azonosito' => job_slugify($str('azonosito')),
        'aktiv' => !empty($p['aktiv']),
        'terulet' => $str('terulet'),
        'foglalkoztatas' => $str('foglalkoztatas'),
        'kulfoldi' => !empty($p['kulfoldi']),
        'kep' => $str('kep'),
        'meghirdetve' => trim($str('meghirdetve')),
        'hatarido' => trim($str('hatarido')),
    ];
    foreach (JOB_LANGS as $l => $_) {
        $in = is_array($p[$l] ?? null) ? $p[$l] : [];
        $s = fn ($k) => is_string($in[$k] ?? null) ? (string) $in[$k] : '';
        $block = [];
        if ($l !== 'hu') {
            $block['slug'] = job_slugify($s('slug'), $l);
        }
        foreach (JOB_TEXT as [$k]) {
            $block[$k] = job_clean($s($k));
        }
        foreach (JOB_LISTS as [$k]) {
            // listaszerkesztő: elemenként külön mező (hu[feladatok][]); régi forma: soronként egy elem
            $raw = $in[$k] ?? '';
            $items = is_array($raw) ? array_filter($raw, 'is_string') : (is_string($raw) ? (preg_split('/\R/u', $raw) ?: []) : []);
            $block[$k] = array_values(array_filter(array_map('job_clean', $items), fn ($x) => $x !== ''));
        }
        $empty = true;
        foreach ($block as $k => $v) {
            if ($k !== 'slug' && $v !== '' && $v !== []) {
                $empty = false;
            }
        }
        if ($l === 'hu' || !$empty) {
            if ($l !== 'hu' && $block['slug'] === '') {
                $block['slug'] = job_slugify($block['cim'], $l);
            }
            $j[$l] = $block;
        }
    }
    if ($j['azonosito'] === '') {
        $j['azonosito'] = job_slugify((string) ($j['hu']['cim'] ?? ''));
    }
    return $j;
}
