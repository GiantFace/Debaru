<?php
// A napló eseménytípusai: [kategória, súlyosság, felirat]. Az adatbázis admin_audit_actions
// táblája ebből frissül (db_seed), a Napló oldal szűrője és színezése is ezt használja.
declare(strict_types=1);

const AUDIT_EVENTS = [
    // belépés és munkamenet
    'login_ok' => ['belepes', 'info', 'Belépés'],
    'login_fail' => ['belepes', 'warning', 'Hibás jelszó'],
    'login_locked' => ['belepes', 'warning', 'Zárolt belépési kísérlet'],
    'totp_fail' => ['belepes', 'warning', 'Hibás kód'],
    'recovery_used' => ['belepes', 'info', 'Tartalékkóddal lépett be'],
    'logout' => ['belepes', 'info', 'Kijelentkezés'],
    'logout_all' => ['belepes', 'info', 'Kijelentkeztetés minden eszközről'],
    'session_expired' => ['belepes', 'info', 'Munkamenet lejárt'],
    'enroll_ok' => ['belepes', 'info', 'Fiók beállítva'],
    'enroll_fail' => ['belepes', 'warning', 'Hibás beállítási kísérlet'],
    'sudo_ok' => ['belepes', 'info', 'Megerősítés kóddal'],
    'sudo_fail' => ['belepes', 'warning', 'Hibás megerősítő kód'],
    'sudo_recovery' => ['belepes', 'warning', 'Megerősítés tartalékkóddal'],
    // biztonság
    'session_ua_mismatch' => ['biztonsag', 'warning', 'Munkamenet eltérő böngészőből'],
    'csrf_origin' => ['biztonsag', 'warning', 'Idegen oldalról érkező kérés'],
    'csrf_token' => ['biztonsag', 'warning', 'Hibás űrlap-token'],
    'ip_blocked' => ['biztonsag', 'warning', 'Nem engedélyezett IP'],
    'login_flood' => ['biztonsag', 'warning', 'Sok sikertelen belépés (riasztás)'],
    'denied' => ['biztonsag', 'warning', 'Jogosultság nélküli kísérlet'],
    // fiókok
    'invite_created' => ['fiokok', 'info', 'Meghívó létrehozva'],
    'invite_sent' => ['fiokok', 'info', 'Meghívó elküldve e-mailben'],
    'invite_mail_failed' => ['fiokok', 'warning', 'Meghívó levél küldése sikertelen'],
    'user_disabled' => ['fiokok', 'info', 'Fiók letiltva'],
    'user_enabled' => ['fiokok', 'info', 'Fiók engedélyezve'],
    'user_reset' => ['fiokok', 'info', 'Fiók visszaállítva (új meghívó)'],
    'user_deleted' => ['fiokok', 'info', 'Fiók törölve'],
    'user_role' => ['fiokok', 'info', 'Szerepkör módosítva'],
    'password_changed' => ['fiokok', 'info', 'Jelszócsere'],
    'recovery_regenerated' => ['fiokok', 'info', 'Új tartalékkódok'],
    // jogosultságok
    'roles_changed' => ['jogosultsagok', 'info', 'Jogosultságok módosítva'],
    // állások
    'jobs_new' => ['allasok', 'info', 'Új állás'],
    'jobs_save' => ['allasok', 'info', 'Állás mentve'],
    'jobs_toggle' => ['allasok', 'info', 'Állás elrejtve/megjelenítve'],
    'jobs_move' => ['allasok', 'info', 'Sorrend módosítva'],
    'jobs_delete' => ['allasok', 'info', 'Állás törölve'],
    'jobs_restore' => ['allasok', 'info', 'Előzmény visszaállítva'],
    'jobs_depts' => ['allasok', 'info', 'Kategóriák módosítva'],
    'jobs_import' => ['allasok', 'info', 'Állások betöltve (átállás)'],
    'jobs_export' => ['allasok', 'info', 'Állások letöltve (JSON)'],
];

const AUDIT_CATEGORIES = ['belepes' => 'Belépés', 'biztonsag' => 'Biztonság', 'fiokok' => 'Fiókok', 'jogosultsagok' => 'Jogosultságok',
    'allasok' => 'Állások', 'egyeb' => 'Egyéb'];

function audit_label(string $action): string
{
    return AUDIT_EVENTS[$action][2] ?? $action;
}

function audit_is_warn(string $action): bool
{
    return (AUDIT_EVENTS[$action][1] ?? 'info') === 'warning';
}
