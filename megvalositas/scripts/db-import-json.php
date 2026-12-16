<?php
// Egyszeri átállás: a régi fájlos tárolás (users.json, roles.json, audit.log*, előzmények,
// állásfájl) betöltése az adatbázisba. Csak ÜRES táblákba tölt (kétszer futtatva nem duplikál).
//   php scripts/db-import-json.php [--data=<data_dir>/admin] [--jobs=<allasok.json>] [--force]
// --force: a szerepköröket akkor is betölti, ha az adatbázisban már szerkesztett szerepkörök vannak.
// Config: DEBARU_CONFIG vagy ~/.debaru/debaru-config.php (db_*, admin_key: ugyanaz, amivel a régi
// adatok készültek, különben a 2FA-titkok és a meghívók nem olvashatók).
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)=(.*)$/D', $a, $m)) {
        $opts[$m[1]] = $m[2];
    } elseif (preg_match('/^--([a-z]+)$/D', $a, $m)) {
        $opts[$m[1]] = true;
    }
}
putenv('DEBARU_CONFIG=' . (getenv('DEBARU_CONFIG') ?: getenv('HOME') . '/.debaru/debaru-config.php'));
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require __DIR__ . '/../public/admin/lib/core.php';
require __DIR__ . '/../public/admin/lib/jobs.php';

$dir = $opts['data'] ?? admin_dir();
$count = fn (string $t) => (int) db_q("SELECT COUNT(*) FROM $t")->fetchColumn();
$read = fn (string $f) => is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
$utc = fn (?string $iso) => $iso ? gmdate('Y-m-d H:i:s', (int) strtotime($iso)) : null;

// 1. szerepkörök (ha a régi roles.json létezik és csak az alapértékek vannak az adatbázisban)
$roles = $read("$dir/roles.json");
$defaults = json_encode(rbac_clean_roles(rbac_default_roles())) === json_encode(rbac_roles());
if (is_array($roles['roles'] ?? null) && ($defaults || !empty($opts['force']))) {
    $clean = rbac_clean_roles($roles['roles']);
    rbac_store($clean, rbac_hash());
    admin_audit('roles_imported', 'cli', ['db' => count($clean)]);
    echo 'szerepkörök: ' . count($clean) . "\n";
} elseif (is_array($roles['roles'] ?? null)) {
    // újrafuttatáskor ne írja vissza csendben a régi jogosultságokat a felületen szerkesztettek fölé
    echo "szerepkörök: kihagyva (az adatbázisban már szerkesztett szerepkörök vannak; felülíráshoz: --force)\n";
}

// 2. fiókok
$users = $read("$dir/users.json");
if (is_array($users['users'] ?? null) && $count('admin_users') === 0) {
    $known = rbac_role_names();
    $list = [];
    foreach ($users['users'] as $u) {
        if (!is_array($u) || !is_string($u['username'] ?? null)) {
            continue;
        }
        $u['username'] = strtolower($u['username']);
        $u['role'] = isset($known[$u['role'] ?? '']) ? $u['role'] : ROLE_DEFAULT;
        $list[] = $u;
    }
    // ha a régi fájlban nem volt szerepkör, mindenki admin lenne: super admin nélkül a jogosultságok
    // nem szerkeszthetők és super admin sem nevezhető ki. Ilyenkor a legrégebbi működő fiók lesz az.
    if (!rbac_active_supers($list)) {
        $act = array_filter($list, fn ($u) => admin_is_active($u));
        usort($act, fn ($a, $b) => strcmp((string) ($a['created'] ?? ''), (string) ($b['created'] ?? '')));
        if ($act) {
            foreach ($list as $i => $u) {
                if ($u['username'] === $act[0]['username']) {
                    $list[$i]['role'] = ROLE_SUPER;
                    echo 'super admin (nem volt): ' . $u['username'] . "\n";
                }
            }
        }
    }
    admin_users_update(fn (array $d) => ['users' => $list]);
    admin_audit('users_imported', 'cli', ['db' => count($list)]);
    echo 'fiókok: ' . count($list) . "\n";
} else {
    echo "fiókok: kihagyva (nincs users.json, vagy a tábla nem üres)\n";
}

// 3. napló (időrendben, láncolva; az eredeti időpontokkal)
if ($count('admin_audit_log') === 0) {
    $lines = [];
    foreach (['.5', '.4', '.3', '.2', '.1', ''] as $suf) {
        $f = "$dir/audit.log$suf";
        if (is_file($f)) {
            foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
                $d = json_decode($l, true);
                if (is_array($d) && is_string($d['action'] ?? null)) {
                    $lines[] = $d;
                }
            }
        }
    }
    $prev = AUDIT_CHAIN_GENESIS;
    $email = fn ($v) => is_string($v) && admin_valid_address(strtolower($v)) ? strtolower($v) : null;
    $ids = array_column(db_q('SELECT id, email FROM admin_users')->fetchAll(), 'id', 'email');
    $reqs = [];
    foreach ($lines as $d) {
        if (!isset(AUDIT_EVENTS[$d['action']])) {
            db_q("INSERT IGNORE INTO admin_audit_actions (action, category, severity, label) VALUES (?, 'egyeb', 'info', ?)", [$d['action'], $d['action']]);
        }
        $detail = is_array($d['detail'] ?? null) ? $d['detail'] : [];
        $ua = mb_substr((string) ($d['ua'] ?? ''), 0, 255);
        $row = [
            'occurred_at' => $utc((string) ($d['t'] ?? '')) . '.000',
            'action' => $d['action'],
            'actor_email' => isset($d['user']) && is_string($d['user']) ? mb_substr(strtolower($d['user']), 0, 80) : null,
            'subject_email' => $email($detail['kit'] ?? null) ?? $email($detail['uj'] ?? null),
            'job_ref' => is_scalar($detail['allas'] ?? null) ? mb_substr((string) $detail['allas'], 0, 90) : null,
            'ip' => db_ip((string) ($d['ip'] ?? '')),
            'user_agent' => $ua !== '' ? $ua : null,
            'request_id' => bin2hex(random_bytes(8)),
            'detail' => $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ];
        $hash = admin_audit_chain($prev, $row);
        db_q('INSERT INTO admin_audit_log (occurred_at, action, actor_user_id, actor_email, subject_email, job_ref, ip, user_agent, device, request_id, detail, chain_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$row['occurred_at'], $row['action'], $ids[$row['actor_email'] ?? ''] ?? null, $row['actor_email'],
            $row['subject_email'], $row['job_ref'], $row['ip'], $row['user_agent'], $ua !== '' ? admin_ua_device($ua) : null, $row['request_id'], $row['detail'], $hash]);
        $prev = $hash;
    }
    db_state_set('audit_chain_tip', $prev);
    echo 'naplósorok: ' . count($lines) . "\n";
} else {
    echo "napló: kihagyva (a tábla nem üres)\n";
}

// 4. állások (ha a tábla üres) és előzmények (a fájlnevekből: dátum, ki, művelet)
$jobsFile = $opts['jobs'] ?? jobs_file();
$jobs = $read($jobsFile);
if (is_array($jobs['allasok'] ?? null) && $count('jobs') === 0) {
    unset($jobs['_utmutato']);
    jobs_db_write(['allasok' => $jobs['allasok'], 'teruletek' => is_array($jobs['teruletek'] ?? null) ? $jobs['teruletek'] : JOBS_DEFAULT_DEPTS], 'atallas');
    db_state_set('jobs_imported', $jobsFile);
    echo 'állások: ' . count($jobs['allasok']) . "\n";
}
$hdir = "$dir/allasok-elozmenyek";
if (is_dir($hdir) && $count('job_history') === 0) {
    $files = glob("$hdir/*.json") ?: [];
    sort($files);
    $n = 0;
    foreach ($files as $f) {
        if (!preg_match('/^(\d{8})-(\d{6})-([a-z0-9._-]*)-([a-z_]+)\.json$/D', basename($f), $m)) {
            continue;
        }
        $state = json_decode((string) file_get_contents($f), true);
        if (!is_array($state) || !is_array($state['allasok'] ?? null)) {
            continue;
        }
        unset($state['_utmutato']);
        $json = jobs_json($state);
        $local = DateTimeImmutable::createFromFormat('YmdHis', $m[1] . $m[2], new DateTimeZone('Europe/Budapest'));
        $who = $m[3];
        foreach (array_keys(array_column(db_q('SELECT email FROM admin_users')->fetchAll(), 'email', 'email')) as $e) {
            if (preg_replace('/[^a-z0-9._-]/', '', $e) === $m[3]) {
                $who = $e;
            }
        }
        db_q('INSERT INTO job_history (created_at, actor_email, action, detail, state_before, state_hash) VALUES (?, ?, ?, NULL, ?, ?)',
            [$local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v'), $who, $m[4], $json, hash('sha256', $json)]);
        $n++;
    }
    echo "előzmények: $n\n";
}
echo "kész\n";
