<?php
// Adatbázis-kapcsolat (PDO, MariaDB/MySQL), séma-frissítés, zárolás, és az állások tárolása,
// amelyet az admin és a nyilvános API (allasok.php, apply.php) közösen használ.
// Config: db_host, db_port, db_name, db_user, db_pass (a webgyökéren kívüli debaru-config.php-ban).
declare(strict_types=1);

require_once __DIR__ . '/schema.php';

const DB_SCHEMA_VERSION = 1;
const AUDIT_RETENTION_DAYS = 730; // a napló ennyi napig biztosan megmarad

function db_configured(array $cfg): bool
{
    return is_string($cfg['db_name'] ?? null) && $cfg['db_name'] !== '';
}

function db(?array $cfg = null): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $cfg ??= load_config();
    if (!db_configured($cfg)) {
        throw new RuntimeException('Az adatbázis nincs beállítva (config: db_name, db_user, db_pass).');
    }
    if (!extension_loaded('pdo_mysql')) {
        // érthető hiba a naplóba (különben „Undefined constant PDO::MYSQL_...” lenne)
        throw new RuntimeException('A pdo_mysql PHP-kiterjesztés nincs bekapcsolva (cPanel > Select PHP Version > Extensions: pdo_mysql).');
    }
    $dsn = 'mysql:host=' . ($cfg['db_host'] ?? 'localhost') . ';port=' . (int) ($cfg['db_port'] ?? 3306)
        . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, (string) ($cfg['db_user'] ?? ''), (string) ($cfg['db_pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::ATTR_TIMEOUT => 5,
        // egy hívásban egy utasítás (mélységi védelem); a konstans neve PHP 8.4-től változott
        (PHP_VERSION_ID >= 80400 ? \Pdo\Mysql::ATTR_MULTI_STATEMENTS : PDO::MYSQL_ATTR_MULTI_STATEMENTS) => false,
    ]);
    // UTC időzóna, szigorú mód (hibás adat nem csonkolódik csendben)
    $pdo->exec("SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    db_migrate($pdo);
    return $pdo;
}

// Lekérdezés paraméterekkel (mindig prepared statement).
function db_q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

// Tranzakció: hibánál visszagörget és továbbdobja a kivételt.
function db_tx(callable $fn): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn($pdo);
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// A GET_LOCK-nevek a MariaDB-szerver összes adatbázisának és felhasználójának közösek (osztott
// tárhelyen más ügyfeleké is). Kitalálható névvel egy idegen felhasználó lefoghatná a zárainkat
// (napló, belépés, mentés megbénítása), ezért a név a titkos admin_key-ből képzett előtagot kap.
function db_lock_name(string $name): string
{
    static $prefix = null;
    if ($prefix === null) {
        $cfg = load_config();
        $prefix = 'dbr:' . substr(hash('sha256', 'lock|' . ($cfg['db_name'] ?? '') . '|' . ($cfg['admin_key'] ?? '')), 0, 24);
    }
    return $prefix . ':' . $name;
}

// Nevesített zár (GET_LOCK) a $fn idejére: párhuzamos kérések sorban futnak.
function db_locked(string $name, callable $fn): mixed
{
    $got = (int) db_q('SELECT GET_LOCK(?, 10)', [db_lock_name($name)])->fetchColumn();
    if ($got !== 1) {
        throw new RuntimeException('Az adatbázis-zár nem szerezhető meg: ' . $name);
    }
    try {
        return $fn();
    } finally {
        db_q('SELECT RELEASE_LOCK(?)', [db_lock_name($name)]);
    }
}

// A séma-frissítés zárja (a kapcsolat még nem a db()-ből jön, ezért külön PDO-n).
function db_migrate_lock(PDO $pdo): void
{
    $st = $pdo->prepare('SELECT GET_LOCK(?, 30)');
    $st->execute([db_lock_name('migrate')]);
    if ((int) $st->fetchColumn() !== 1) {
        throw new RuntimeException('A séma-frissítés zárja nem szerezhető meg.');
    }
}

function db_migrate_unlock(PDO $pdo): void
{
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([db_lock_name('migrate')]);
}

function db_now(): string
{
    return gmdate('Y-m-d H:i:s') . sprintf('.%03d', (int) (microtime(true) * 1000) % 1000);
}

function db_state_get(string $name): ?string
{
    $v = db_q('SELECT value FROM app_state WHERE name = ?', [$name])->fetchColumn();
    return $v === false ? null : (string) $v;
}

function db_state_set(string $name, string $value): void
{
    db_q('INSERT INTO app_state (name, value, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
        [$name, $value, db_now()]);
}

// Hiányzó séma-lépések futtatása (zárolva, hogy két első kérés ne fusson egyszerre), utána a
// kódból frissülő törzsadatok (jogok, naplóesemény-típusok) és az első feltöltés.
function db_migrate(PDO $pdo): void
{
    $have = 0;
    try {
        $have = (int) $pdo->query("SELECT value FROM app_state WHERE name = 'schema_version'")->fetchColumn();
    } catch (PDOException) {
        // még nincs app_state tábla
    }
    // az admin törzsadatai (jogok, eseménytípusok) csak az admin kódjában vannak: azt csak az admin frissíti
    $needSeed = defined('PERMS') && $have >= DB_SCHEMA_VERSION
        && $pdo->query("SELECT value FROM app_state WHERE name = 'seed_version'")->fetchColumn() !== db_seed_version();
    if ($have >= DB_SCHEMA_VERSION && !$needSeed) {
        return;
    }
    db_migrate_lock($pdo);
    try {
        try {
            $have = (int) $pdo->query("SELECT value FROM app_state WHERE name = 'schema_version'")->fetchColumn();
        } catch (PDOException) {
            $have = 0;
        }
        foreach (db_schema_steps() as $ver => $sqls) {
            if ($ver <= $have) {
                continue;
            }
            foreach ($sqls as $sql) {
                $pdo->exec($sql);
            }
            $pdo->prepare("INSERT INTO app_state (name, value, updated_at) VALUES ('schema_version', ?, UTC_TIMESTAMP(3)) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)")
                ->execute([(string) $ver]);
        }
        db_seed($pdo);
    } finally {
        db_migrate_unlock($pdo);
    }
}

// A kódban rögzített törzsadatok változásakor új érték: ekkor fut újra a db_seed().
function db_seed_version(): string
{
    return substr(hash('sha256', DB_SCHEMA_VERSION . '|' . json_encode(defined('PERMS') ? PERMS : null) . '|' . json_encode(defined('AUDIT_EVENTS') ? AUDIT_EVENTS : null)), 0, 16);
}

function db_seed(PDO $pdo): void
{
    $now = gmdate('Y-m-d H:i:s');
    // jogosultságok és naplóesemény-típusok: csak az admin kódja ismeri (a nyilvános API nem tölti be)
    if (defined('PERMS')) {
        $st = $pdo->prepare('INSERT INTO admin_permissions (perm_key, group_name, label, sort_order) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE group_name = VALUES(group_name), label = VALUES(label), sort_order = VALUES(sort_order)');
        $i = 0;
        foreach (PERMS as $k => [$g, $l]) {
            $st->execute([$k, $g, $l, ++$i]);
        }
        $pdo->prepare("INSERT IGNORE INTO admin_roles (role_key, name, is_builtin, sort_order, created_at, updated_at) VALUES ('super', 'Super admin', 1, 0, ?, ?)")
            ->execute([$now, $now]);
        if ((int) $pdo->query('SELECT COUNT(*) FROM admin_roles WHERE is_builtin = 0')->fetchColumn() === 0) {
            $r = $pdo->prepare('INSERT INTO admin_roles (role_key, name, is_builtin, sort_order, created_at, updated_at) VALUES (?, ?, 0, ?, ?, ?)');
            $p = $pdo->prepare('INSERT INTO admin_role_permissions (role_key, perm_key) VALUES (?, ?)');
            foreach (rbac_default_roles() as $n => $role) {
                $r->execute([$role['key'], $role['name'], $n + 1, $now, $now]);
                foreach ($role['perms'] as $perm) {
                    $p->execute([$role['key'], $perm]);
                }
            }
        }
    }
    if (defined('AUDIT_EVENTS')) {
        $st = $pdo->prepare('INSERT INTO admin_audit_actions (action, category, severity, label) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE category = VALUES(category), severity = VALUES(severity), label = VALUES(label)');
        foreach (AUDIT_EVENTS as $a => [$cat, $sev, $label]) {
            $st->execute([$a, $cat, $sev, $label]);
        }
        // írásvédő triggerek (ha a tárhely engedi)
        try {
            foreach (db_audit_triggers(AUDIT_RETENTION_DAYS) as $sql) {
                $pdo->exec($sql);
            }
            $prot = 'trigger';
        } catch (PDOException $e) {
            $prot = 'nincs (' . substr($e->getMessage(), 0, 120) . ')';
        }
        $pdo->prepare("INSERT INTO app_state (name, value, updated_at) VALUES ('audit_write_protection', ?, UTC_TIMESTAMP(3)) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)")
            ->execute([$prot]);
    }
    // kategóriák: üres táblánál az alapértékek
    if ((int) $pdo->query('SELECT COUNT(*) FROM job_departments')->fetchColumn() === 0) {
        $st = $pdo->prepare('INSERT INTO job_departments (dept_key, sort_order, name_hu, name_en, name_de) VALUES (?, ?, ?, ?, ?)');
        foreach (JOBS_DEFAULT_DEPTS as $i => $d) {
            $st->execute([$d['kulcs'], $i + 1, $d['hu'], $d['en'], $d['de']]);
        }
    }
    jobs_legacy_import($pdo);
    if (defined('PERMS')) {
        $pdo->prepare("INSERT INTO app_state (name, value, updated_at) VALUES ('seed_version', ?, UTC_TIMESTAMP(3)) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)")
            ->execute([db_seed_version()]);
    }
}

// ---------------------------------------------------------------------------
// Állások. A program a teljes állapotot egyben kezeli: ['allasok' => [...], 'teruletek' => [...]]
// (ugyanaz a szerkezet, mint a régi állásfájlé), az adatbázisban normalizált táblákban van.

const JOBS_DEFAULT_DEPTS = [
    ['kulcs' => 'tervezes', 'hu' => 'Tervezés', 'en' => 'Design', 'de' => 'Planung'],
    ['kulcs' => 'automatizalas', 'hu' => 'Automatizálás', 'en' => 'Automation', 'de' => 'Automatisierung'],
    ['kulcs' => 'gyartas', 'hu' => 'Gyártás', 'en' => 'Manufacturing', 'de' => 'Fertigung'],
    ['kulcs' => 'kivitelezes', 'hu' => 'Kivitelezés', 'en' => 'Installation', 'de' => 'Montage'],
    ['kulcs' => 'gyakornok', 'hu' => 'Gyakornok', 'en' => 'Internship', 'de' => 'Praktikum'],
];
const JOBS_LANGS = ['hu', 'en', 'de'];
const JOBS_TEXT_COLS = ['slug' => 90, 'cim' => 255, 'osszefoglalo' => 65535, 'szint' => 255, 'helyszin' => 255, 'munkaido' => 255,
    'munkarend' => 255, 'tapasztalat' => 255, 'nyelv' => 255];
const JOBS_LIST_COLS = ['attekintes', 'feladatok', 'elvarasok', 'elony', 'kinalunk'];

function jobs_json(mixed $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

// Az állapot ujjlenyomata (ütközésfigyelés, előzmények összevetése).
function jobs_state_hash(array $state): string
{
    return hash('sha256', jobs_json($state));
}

// Első indulás: a régi állásfájl (<home>/debaru-allasok.json, ha van) egyszer átkerül az
// adatbázisba. Csak amíg az adatbázisban még nincs állás, nem volt átvétel, és az adminban sem
// mentettek (üres előzmények), így egy később ott hagyott fájl a szerkesztett adatokat nem írja
// felül. A migráció mellett az üres állapot betöltése is megpróbálja (ha a fájl később került fel).
function jobs_legacy_import(PDO $pdo): bool
{
    if (!function_exists('jobs_file') || !is_file(jobs_file()) || $pdo->inTransaction()) {
        return false;
    }
    $pending = fn () => (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn() === 0
        && (int) $pdo->query('SELECT COUNT(*) FROM job_history')->fetchColumn() === 0
        && $pdo->query("SELECT value FROM app_state WHERE name = 'jobs_imported'")->fetchColumn() === false;
    if (!$pending()) {
        return false;
    }
    $chk = $pdo->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
    $chk->execute([db_lock_name('migrate')]);
    $own = (int) $chk->fetchColumn() === 1;
    if (!$own) {
        db_migrate_lock($pdo);
    }
    try {
        $legacy = json_decode((string) file_get_contents(jobs_file()), true);
        if (!$pending() || !is_array($legacy) || !is_array($legacy['allasok'] ?? null)) {
            return false;
        }
        unset($legacy['_utmutato']);
        jobs_db_write(['allasok' => $legacy['allasok'], 'teruletek' => is_array($legacy['teruletek'] ?? null) ? $legacy['teruletek'] : JOBS_DEFAULT_DEPTS], 'atallas');
        $pdo->prepare("INSERT INTO app_state (name, value, updated_at) VALUES ('jobs_imported', ?, UTC_TIMESTAMP(3))")->execute([jobs_file()]);
        return true;
    } finally {
        if (!$own) {
            db_migrate_unlock($pdo);
        }
    }
}

function jobs_db_load(): array
{
    if ((int) db_q('SELECT COUNT(*) FROM jobs')->fetchColumn() === 0) {
        jobs_legacy_import(db());
    }
    $depts = [];
    foreach (db_q('SELECT dept_key, name_hu, name_en, name_de FROM job_departments ORDER BY sort_order, dept_key') as $d) {
        $depts[] = ['kulcs' => $d['dept_key'], 'hu' => $d['name_hu'], 'en' => $d['name_en'], 'de' => $d['name_de']];
    }
    $tr = [];
    foreach (db_q('SELECT * FROM job_translations') as $t) {
        $tr[(int) $t['job_id']][$t['lang']] = $t;
    }
    $jobs = [];
    foreach (db_q('SELECT * FROM jobs ORDER BY sort_order, id') as $r) {
        $j = ['azonosito' => $r['azonosito'], 'aktiv' => (bool) $r['aktiv']];
        foreach (['dept_key' => 'terulet', 'foglalkoztatas' => 'foglalkoztatas', 'kep' => 'kep', 'meghirdetve' => 'meghirdetve', 'hatarido' => 'hatarido'] as $col => $k) {
            if ($r[$col] !== null) {
                $j[$k] = (string) $r[$col];
            }
        }
        if ($r['kulfoldi'] !== null) {
            $j['kulfoldi'] = (bool) $r['kulfoldi'];
        }
        $extra = $r['extra'] !== null ? json_decode((string) $r['extra'], true) : [];
        $j = array_merge($j, is_array($extra) ? $extra : []);
        if (!empty($j['_aktiv_hianyzik'])) { // az eredetiben nem volt „aktiv” mező
            unset($j['aktiv'], $j['_aktiv_hianyzik']);
        }
        foreach (JOBS_LANGS as $l) {
            $t = $tr[(int) $r['id']][$l] ?? null;
            if ($t === null) {
                continue;
            }
            $b = [];
            foreach (JOBS_TEXT_COLS as $c => $_) {
                if ($t[$c] !== null) {
                    $b[$c] = (string) $t[$c];
                }
            }
            foreach (JOBS_LIST_COLS as $c) {
                if ($t[$c] !== null) {
                    $b[$c] = json_decode((string) $t[$c], true);
                }
            }
            $ex = $t['extra'] !== null ? json_decode((string) $t['extra'], true) : [];
            $j[$l] = is_array($ex) && array_key_exists('_nyers', $ex) ? $ex['_nyers'] : array_merge($b, is_array($ex) ? $ex : []);
        }
        $jobs[] = $j;
    }
    return ['allasok' => $jobs, 'teruletek' => $depts];
}

// Egy érték a típusos oszlopba, vagy (ha nem illik bele) az extra mezőbe kerül: így semmi nem vész el.
function jobs_split(array $src, array $typed, array &$extra): array
{
    $cols = [];
    foreach ($src as $k => $v) {
        if (array_key_exists($k, $typed) && $typed[$k]($v)) {
            $cols[$k] = $v;
        } else {
            $extra[$k] = $v;
        }
    }
    return $cols;
}

// A teljes állapot kiírása egy tranzakcióban (a hívó tartja a 'jobs' zárat).
function jobs_db_write(array $state, ?string $user, ?callable $inTx = null): void
{
    $isDate = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4));
    $str = fn (int $max) => fn ($v) => is_string($v) && mb_strlen($v) <= $max;
    $list = fn ($v) => is_array($v) && array_is_list($v);
    db_tx(function (PDO $pdo) use ($state, $user, $isDate, $str, $list, $inTx) {
        if ($inTx) {
            $inTx($pdo); // pl. az előzmény-sor: ugyanabban a tranzakcióban
        }
        $now = db_now();
        $depts = is_array($state['teruletek'] ?? null) ? $state['teruletek'] : [];
        $up = $pdo->prepare('INSERT INTO job_departments (dept_key, sort_order, name_hu, name_en, name_de) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order), name_hu = VALUES(name_hu), name_en = VALUES(name_en), name_de = VALUES(name_de)');
        $keys = [];
        foreach (array_values($depts) as $i => $d) {
            $up->execute([(string) $d['kulcs'], $i + 1, (string) $d['hu'], (string) $d['en'], (string) $d['de']]);
            $keys[] = (string) $d['kulcs'];
        }

        $ids = [];
        foreach ($pdo->query('SELECT id, azonosito FROM jobs') as $r) {
            $ids[$r['azonosito']] = (int) $r['id'];
        }
        $keep = [];
        $jobs = array_values(is_array($state['allasok'] ?? null) ? $state['allasok'] : []);
        $typedJob = ['terulet' => $str(31), 'foglalkoztatas' => $str(20), 'kep' => $str(200), 'meghirdetve' => $isDate, 'hatarido' => $isDate,
            'kulfoldi' => 'is_bool', 'aktiv' => 'is_bool'];
        $typedTr = array_map($str, JOBS_TEXT_COLS) + array_fill_keys(JOBS_LIST_COLS, $list);
        // a szövegek előbb törlődnek (a nyelvenként egyedi cím-végek cseréje így nem ütközik)
        $pdo->exec('DELETE FROM job_translations');
        $insTr = $pdo->prepare('INSERT INTO job_translations (job_id, lang, ' . implode(', ', array_keys(JOBS_TEXT_COLS)) . ', ' . implode(', ', JOBS_LIST_COLS)
            . ', extra) VALUES (?, ?' . str_repeat(', ?', count(JOBS_TEXT_COLS) + count(JOBS_LIST_COLS)) . ', ?)');
        foreach ($jobs as $i => $j) {
            if (!is_array($j) || !is_string($j['azonosito'] ?? null) || $j['azonosito'] === '') {
                throw new RuntimeException('Azonosító nélküli állás nem menthető (#' . ($i + 1) . ').');
            }
            $extra = [];
            $base = array_diff_key($j, array_flip(array_merge(['azonosito'], JOBS_LANGS)));
            $c = jobs_split($base, $typedJob, $extra);
            $vals = [$i + 1, $c['terulet'] ?? null, $c['foglalkoztatas'] ?? null, isset($c['kulfoldi']) ? (int) $c['kulfoldi'] : null, $c['kep'] ?? null,
                $c['meghirdetve'] ?? null, $c['hatarido'] ?? null, (int) ($c['aktiv'] ?? true), $extra ? jobs_json($extra) : null, $now, $user];
            if (!array_key_exists('aktiv', $j)) { // hiányzó „aktiv” = látható; ezt is megőrizzük
                $extra['_aktiv_hianyzik'] = true;
                $vals[8] = jobs_json($extra);
            }
            if (isset($ids[$j['azonosito']])) {
                $id = $ids[$j['azonosito']];
                $pdo->prepare('UPDATE jobs SET sort_order = ?, dept_key = ?, foglalkoztatas = ?, kulfoldi = ?, kep = ?, meghirdetve = ?, hatarido = ?, aktiv = ?, extra = ?, updated_at = ?, updated_by = ? WHERE id = ?')
                    ->execute(array_merge($vals, [$id]));
            } else {
                $pdo->prepare('INSERT INTO jobs (sort_order, dept_key, foglalkoztatas, kulfoldi, kep, meghirdetve, hatarido, aktiv, extra, updated_at, updated_by, azonosito) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute(array_merge($vals, [$j['azonosito']]));
                $id = (int) $pdo->lastInsertId();
            }
            $keep[] = $id;
            foreach (JOBS_LANGS as $l) {
                if (!array_key_exists($l, $j)) {
                    continue;
                }
                $ex = [];
                $blk = $j[$l];
                if (!is_array($blk) || ($blk !== [] && array_is_list($blk))) { // nem objektum: változatlanul az extrába
                    $ex['_nyers'] = $blk;
                    $blk = [];
                }
                $t = jobs_split($blk, $typedTr, $ex);
                $row = [$id, $l];
                foreach (JOBS_TEXT_COLS as $col => $_) {
                    $row[] = $t[$col] ?? null;
                }
                foreach (JOBS_LIST_COLS as $col) {
                    $row[] = isset($t[$col]) ? jobs_json($t[$col]) : null;
                }
                $row[] = $ex ? jobs_json($ex) : null;
                $insTr->execute($row);
            }
        }
        $gone = array_diff(array_values($ids), $keep);
        if ($gone) {
            $pdo->exec('DELETE FROM jobs WHERE id IN (' . implode(',', array_map('intval', $gone)) . ')');
        }
        if ($keys) {
            $pdo->prepare('DELETE FROM job_departments WHERE dept_key NOT IN (' . implode(',', array_fill(0, count($keys), '?')) . ')')->execute($keys);
        }
    });
}
