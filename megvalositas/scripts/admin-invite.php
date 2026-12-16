<?php
// Első (vagy vészhelyzeti) admin-meghívó létrehozása parancssorból, a weben kívül.
//   php scripts/admin-invite.php <nev@debaru.hu> "<Teljes név>" [--role=super|admin|editor|viewer|<kulcs>] [--external]
//                                [--sql] [--enable] [--base=<https://debaru.hu/admin/>]
// A fiók azonosítója a céges e-mail cím, alapból csak @debaru.hu lehet (a szerver ugyanígy ellenőrzi).
// --role: a fiók szerepköre (alapból super, mert ez az első / vészhelyzeti fiók).
// --external: nem @debaru.hu cím is lehet (pl. az első super admin magáncíme). Ez a kivétel a
//   fiókhoz tartozik: ha a fiókot törlik, a cím többé nem használható.
// Meglévő fióknál új meghívó készül (jelszó és 2FA újra), a --role pedig beállítja a szerepkört.
// Letiltott fiókot csak --enable-lel engedélyez újra (enélkül hibával leáll).
// Alapból közvetlenül az adatbázisba ír (config: db_*). --sql: nem ír sehová, hanem kiírja a
// phpMyAdminban futtatandó SQL-t (SSH és távoli adatbázis-elérés nélküli tárhelyhez).
// A további adminokat a felületről kell meghívni: ott a link csak e-mailben megy ki. Ez a parancs
// csak az ELSŐ admin (vagy vészhelyzet) esetére való; aktiváláskor a szerver visszaigazoló
// levelet küld a debarus címre.
// Config: DEBARU_CONFIG vagy ~/.debaru/debaru-config.php. Az admin_key a helyi és az éles configban
// AZONOS legyen (a meghívó ujjlenyomata ezzel készül). A kiírt linket csak a meghívott kapja meg.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$args = array_values(array_filter(array_slice($argv, 1), fn ($a) => !str_starts_with($a, '--')));
$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)=(.*)$/D', $a, $m)) {
        $opts[$m[1]] = $m[2];
    } elseif (preg_match('/^--([a-z]+)$/D', $a, $m)) {
        $opts[$m[1]] = true;
    }
}
if (count($args) < 2) {
    fwrite(STDERR, "Használat: php scripts/admin-invite.php <nev@debaru.hu> \"<Teljes név>\" [--role=...] [--external] [--sql] [--base=...]\n");
    exit(1);
}
[$username, $name] = $args;
$username = strtolower($username);

putenv('DEBARU_CONFIG=' . (getenv('DEBARU_CONFIG') ?: getenv('HOME') . '/.debaru/debaru-config.php'));
$_SERVER['REMOTE_ADDR'] = 'cli';
require __DIR__ . '/../public/admin/lib/core.php';

$external = !empty($opts['external']);
if (!($external ? admin_valid_address($username) : admin_valid_username($username))) {
    fwrite(STDERR, $external ? "Érvénytelen e-mail cím.\n" : 'Csak @' . admin_email_domain() . " e-mail cím lehet (pl. kovacs.anna@" . admin_email_domain() . "), vagy add meg: --external\n");
    exit(1);
}
$role = is_string($opts['role'] ?? null) ? $opts['role'] : ROLE_SUPER;
// --sql módban nincs adatbázis-kapcsolat: csak a beépített szerepkörök választhatók
$known = !empty($opts['sql']) ? [ROLE_SUPER => 'Super admin'] + array_column(rbac_default_roles(), 'name', 'key') : rbac_role_names();
if (!isset($known[$role])) {
    fwrite(STDERR, "Ismeretlen szerepkör: $role (lehet: " . implode(', ', array_keys($known)) . ")\n");
    exit(1);
}
admin_key(); // ellenőrzi, hogy be van-e állítva
[$token, $invite] = admin_new_invite();
$base = $opts['base'] ?? (admin_cfg()['admin_base_url'] ?? 'https://debaru.hu/admin/');
$link = $base . '?a=enroll&t=' . $token;

if (!empty($opts['sql'])) {
    // SSH nélkül: phpMyAdminban (SQL fül) lefuttatható utasítás. A meghívó ujjlenyomata a configban
    // lévő admin_key-jel készül, ezért ennek a helyi és az éles configban azonosnak kell lennie.
    $q = fn (?string $v) => $v === null ? 'NULL' : "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $v) . "'";
    $exp = gmdate('Y-m-d H:i:s', (int) $invite['expires']);
    echo "-- Futtasd a cPanel > phpMyAdmin > (adatbázis) > SQL fülön. Meglévő fióknál új meghívót ad.\n";
    echo 'INSERT INTO admin_users (email, name, role_key, is_external, invite_hash, invite_expires_at, created_at, created_by) VALUES ('
        . $q($username) . ', ' . $q($name) . ', ' . $q($role) . ', ' . ($external ? 1 : 0) . ', ' . $q($invite['hash']) . ', ' . $q($exp) . ", UTC_TIMESTAMP(), 'cli')\n"
        . "  ON DUPLICATE KEY UPDATE password_hash = NULL, totp_secret_enc = NULL, totp_last_step = 0, is_disabled = " . (!empty($opts['enable']) ? '0' : 'is_disabled') . ", role_key = VALUES(role_key),\n"
        . '  is_external = GREATEST(is_external, VALUES(is_external)), invite_hash = VALUES(invite_hash), invite_expires_at = VALUES(invite_expires_at), session_epoch = session_epoch + 1;' . "\n"
        . "DELETE rc FROM admin_recovery_codes rc JOIN admin_users u ON u.id = rc.user_id WHERE u.email = " . $q($username) . ";\n\n";
    echo "-- Meghívó link (72 óráig, egyszer használható; csak a meghívott kapja meg):\n-- $link\n";
    exit(0);
}

$res = admin_users_update(function (array $d, &$res) use ($username, $name, $invite, $role, $external, $opts) {
    foreach ($d['users'] as $i => $x) {
        if (strtolower($x['username']) === $username) {
            if (!empty($x['disabled']) && empty($opts['enable'])) {
                $res = 'disabled'; // letiltott fiókot csak kifejezett kérésre (--enable) engedélyezünk újra
                return null;
            }
            // meglévő fiók: új meghívó (jelszó és kód újra), minden munkamenete megszűnik
            $d['users'][$i] = array_merge($x, ['pw' => null, 'totp' => null, 'totp_step' => 0, 'recovery' => [], 'invite' => $invite,
                'disabled' => false, 'role' => $role, 'epoch' => (int) ($x['epoch'] ?? 0) + 1] + ($external ? ['external' => true] : []));
            $res = 'reset';
            return $d;
        }
    }
    $d['users'][] = ['username' => $username, 'name' => $name, 'role' => $role] + ($external ? ['external' => true] : []) + ['pw' => null,
        'totp' => null, 'totp_step' => 0, 'recovery' => [], 'epoch' => 0, 'disabled' => false, 'created' => date('c'), 'created_by' => 'cli', 'invite' => $invite];
    $res = 'new';
    return $d;
});
if ($res === 'disabled') {
    fwrite(STDERR, "Ez a fiók le van tiltva. Ha tényleg újra engedélyezed, futtasd újra ezzel: --enable\n");
    exit(1);
}
admin_audit('invite_created', 'cli', ['uj' => $username, 'mod' => $res, 'szerep' => rbac_role_names()[$role]]);

echo ($res === 'new' ? 'Új felhasználó' : 'Meglévő felhasználó, új meghívó') . ": $username (" . rbac_role_names()[$role] . ($external ? ', külső cím' : '') . ")\n";
echo "Meghívó link (72 óráig, egyszer használható):\n" . $link . "\n";
