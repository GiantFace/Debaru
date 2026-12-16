<?php
// Szerepkörök és jogosultságok (admin_roles, admin_permissions, admin_role_permissions táblák).
//
// - A Super admin beépített szerepkör: minden jog az övé, nem szerkeszthető, nem törölhető.
//   Csak super admin vehet fel, módosíthat, tilthat le vagy törölhet super admint.
//   Az UTOLSÓ működő super admin nem törölhető, nem tiltható le, és nem fokozható le.
// - A többi szerepkör (alapból Admin, Szerkesztő, Megtekintő) jogai a Jogosultságok oldalon
//   egyenként állíthatók; új szerepkör is felvehető.
// - Jogkiterjesztés ellen: aki nem super admin, csak olyan jogot adhat tovább (szerepkörnek vagy
//   felhasználónak), ami neki is megvan, és a saját szerepkörét nem módosíthatja.
// - A régi (szerepkör nélküli) fiókok Admin szerepkörűek.
declare(strict_types=1);

const ROLE_SUPER = 'super';
const ROLE_DEFAULT = 'admin';  // szerepkör nélküli (régi) fiók
const ROLE_MAX = 20;
const ROLE_NAME_MAX = 40;

// Jogosultság => [csoport, felirat]. A sorrend a mátrix sorrendje.
const PERMS = [
    'jobs.view' => ['Állások', 'Állások és kategóriák megtekintése'],
    'jobs.create' => ['Állások', 'Új állás létrehozása'],
    'jobs.edit' => ['Állások', 'Állás szerkesztése'],
    'jobs.publish' => ['Állások', 'Megjelenítés / elrejtés a weboldalon'],
    'jobs.order' => ['Állások', 'Sorrend módosítása'],
    'jobs.delete' => ['Állások', 'Állás törlése'],
    'depts.manage' => ['Állások', 'Kategóriák kezelése'],
    'history.view' => ['Előzmények', 'Előzmények megtekintése'],
    'history.restore' => ['Előzmények', 'Módosítás visszavonása'],
    'audit.view' => ['Napló', 'Biztonsági napló megtekintése'],
    'users.view' => ['Felhasználók', 'Felhasználók megtekintése'],
    'users.invite' => ['Felhasználók', 'Új felhasználó meghívása'],
    'users.reset' => ['Felhasználók', 'Új meghívó (jelszó és 2FA visszaállítása)'],
    'users.disable' => ['Felhasználók', 'Letiltás / engedélyezés'],
    'users.delete' => ['Felhasználók', 'Felhasználó törlése'],
    'users.role' => ['Felhasználók', 'Szerepkör kiosztása'],
    'roles.manage' => ['Jogosultságok', 'Szerepkörök és jogosultságok szerkesztése'],
];

// Az első indításkor létrejövő szerepkörök (utána a Jogosultságok oldalon szerkeszthetők).
function rbac_default_roles(): array
{
    $all = array_keys(PERMS);
    return [
        ['key' => 'admin', 'name' => 'Admin', 'perms' => array_values(array_diff($all, ['roles.manage']))],
        ['key' => 'editor', 'name' => 'Szerkesztő', 'perms' => ['jobs.view', 'jobs.create', 'jobs.edit', 'jobs.publish', 'jobs.order', 'depts.manage', 'history.view']],
        ['key' => 'viewer', 'name' => 'Megtekintő', 'perms' => ['jobs.view', 'history.view']],
    ];
}

// A szerepkörök mentése, ha közben más nem módosította ($base: a betöltéskori ujjlenyomat).
function rbac_store(array $roles, string $base): bool
{
    return (bool) db_locked('roles', fn () => db_tx(function () use ($roles, $base) {
        $GLOBALS['rbac_dirty'] = true;
        if (!hash_equals(rbac_hash(), $base)) {
            return false;
        }
        $now = gmdate('Y-m-d H:i:s');
        $keys = array_column($roles, 'key');
        // a megmaradók nevét előbb ideiglenesre (a névcsere két szerepkör között ne ütközzön)
        foreach ($keys as $k) {
            db_q("UPDATE admin_roles SET name = CONCAT('~', role_key) WHERE role_key = ? AND is_builtin = 0", [$k]);
        }
        $del = db_q('SELECT role_key FROM admin_roles WHERE is_builtin = 0')->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_diff($del, $keys) as $k) {
            db_q('DELETE FROM admin_roles WHERE role_key = ?', [$k]); // a fiókok idegen kulcsa véd: használt szerepkör nem törlődik
        }
        foreach (array_values($roles) as $i => $r) {
            db_q('INSERT INTO admin_roles (role_key, name, is_builtin, sort_order, created_at, updated_at) VALUES (?, ?, 0, ?, ?, ?)
                ON DUPLICATE KEY UPDATE name = VALUES(name), sort_order = VALUES(sort_order), updated_at = VALUES(updated_at)', [$r['key'], $r['name'], $i + 1, $now, $now]);
            db_q('DELETE FROM admin_role_permissions WHERE role_key = ?', [$r['key']]);
            foreach ($r['perms'] as $p) {
                db_q('INSERT INTO admin_role_permissions (role_key, perm_key) VALUES (?, ?)', [$r['key'], $p]);
            }
        }
        $GLOBALS['rbac_dirty'] = true;
        return true;
    }));
}

// A tárolt szerepkörök (a Super admin nélkül), sorrendben. Kérésenként egyszer olvassuk
// (a mentés után újra).
function rbac_roles(): array
{
    static $cache = null;
    if ($cache !== null && empty($GLOBALS['rbac_dirty'])) {
        return $cache;
    }
    $GLOBALS['rbac_dirty'] = false;
    $perms = [];
    foreach (db_q('SELECT rp.role_key, rp.perm_key FROM admin_role_permissions rp JOIN admin_permissions p ON p.perm_key = rp.perm_key ORDER BY p.sort_order') as $r) {
        $perms[$r['role_key']][] = $r['perm_key'];
    }
    $out = [];
    foreach (db_q('SELECT role_key, name FROM admin_roles WHERE is_builtin = 0 ORDER BY sort_order, role_key') as $r) {
        $out[] = ['key' => $r['role_key'], 'name' => $r['name'], 'perms' => array_values(array_intersect(array_keys(PERMS), $perms[$r['role_key']] ?? []))];
    }
    return $cache = $out;
}

function rbac_clean_roles(array $raw): array
{
    $out = [];
    foreach ($raw as $r) {
        if (!is_array($r) || !is_string($r['key'] ?? null) || !preg_match('/^[a-z0-9-]{1,30}$/D', $r['key']) || $r['key'] === ROLE_SUPER || isset($out[$r['key']])) {
            continue;
        }
        $perms = array_values(array_intersect(array_keys(PERMS), is_array($r['perms'] ?? null) ? $r['perms'] : []));
        $out[$r['key']] = ['key' => $r['key'], 'name' => mb_substr(is_string($r['name'] ?? null) ? $r['name'] : $r['key'], 0, ROLE_NAME_MAX), 'perms' => $perms];
    }
    return array_values($out);
}

// Tartalom-hash: a mátrix űrlapja ezzel ellenőrzi, hogy közben más nem módosított-e.
function rbac_hash(): string
{
    return hash('sha256', json_encode(rbac_roles(), JSON_UNESCAPED_UNICODE));
}

// Szerepkör-kulcs => megjelenő név (a Super adminnal együtt, elöl).
function rbac_role_names(): array
{
    return [ROLE_SUPER => 'Super admin'] + array_column(rbac_roles(), 'name', 'key');
}

function rbac_role_of(array $u): string
{
    return is_string($u['role'] ?? null) && $u['role'] !== '' ? $u['role'] : ROLE_DEFAULT;
}

function rbac_is_super(array $u): bool
{
    return rbac_role_of($u) === ROLE_SUPER;
}

function rbac_role_perms(string $key): array
{
    if ($key === ROLE_SUPER) {
        return array_keys(PERMS);
    }
    foreach (rbac_roles() as $r) {
        if ($r['key'] === $key) {
            return $r['perms'];
        }
    }
    return []; // ismeretlen szerepkör: semmi
}

function admin_can(array $u, string $perm): bool
{
    return in_array($perm, rbac_role_perms(rbac_role_of($u)), true);
}

// Kiadhatja-e $actor ezt a szerepkört (meghívásnál, szerepkör-váltásnál)? Super adminit csak super
// admin; más szerepkört csak az, akinek a szerepkör minden joga megvan.
function rbac_can_grant(array $actor, string $role): bool
{
    if (!isset(rbac_role_names()[$role])) {
        return false;
    }
    if (rbac_is_super($actor)) {
        return true;
    }
    return $role !== ROLE_SUPER && !array_diff(rbac_role_perms($role), rbac_role_perms(rbac_role_of($actor)));
}

// Kezelheti-e $actor a $target fiókot (meghívó, letiltás, törlés, szerepkör)? Saját magát nem,
// super admint csak super admin, más pedig csak olyat, akinek a jogai az övéinek szűkebb részhalmaza.
function rbac_can_manage(array $actor, array $target): bool
{
    if (strtolower((string) $actor['username']) === strtolower((string) $target['username'])) {
        return false;
    }
    if (rbac_is_super($actor)) {
        return true;
    }
    // csak a nála SZŰKEBB jogkörű fiókot: két egyenrangú admin nem tilthatja le / törölheti egymást
    // (egy feltört admin fiók így nem zárhatja ki a többi admint); egyenrangút a super admin kezel
    $t = rbac_role_perms(rbac_role_of($target));
    $a = rbac_role_perms(rbac_role_of($actor));
    return !rbac_is_super($target) && !array_diff($t, $a) && array_diff($a, $t);
}

// Működő super adminok száma a $users listában ($without kihagyásával).
function rbac_active_supers(array $users, ?string $without = null): int
{
    $n = 0;
    foreach ($users as $x) {
        if (is_array($x) && rbac_is_super($x) && admin_is_active($x) && strtolower((string) $x['username']) !== strtolower((string) $without)) {
            $n++;
        }
    }
    return $n;
}

// Az első oldal, amit a felhasználó láthat (a jogaitól függ).
function rbac_home(array $u): string
{
    foreach (['jobs.view' => '', 'history.view' => 'a=history', 'audit.view' => 'a=audit', 'users.view' => 'a=users', 'roles.manage' => 'a=roles'] as $p => $q) {
        if (admin_can($u, $p)) {
            return $q;
        }
    }
    return 'a=account';
}
