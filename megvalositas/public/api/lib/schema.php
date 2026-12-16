<?php
// Adatbázis-séma (MariaDB 10.6+ / MySQL 8), verziózott migrációkkal. A db_migrate() (db.php)
// az első kapcsolódáskor magától lefuttatja a hiányzó lépéseket, így a tárhelyen nem kell SSH:
// elég a cPanelben létrehozni az adatbázist és a felhasználót, és beírni a configba.
//
// Elvek:
// - minden tábla InnoDB, utf8mb4 (ékezetek, emoji), idegen kulcsokkal összekötve;
// - minden időpont UTC (DATETIME), a felület alakítja helyi időre;
// - IP-cím natív INET6 típusban (IPv4 is, ::ffff:1.2.3.4 alakban), phpMyAdminban olvasható;
// - a napló csak bővíthető: a sorok láncolt HMAC-ujjlenyomatot kapnak (utólagos módosítás vagy
//   törlés kimutatható), és ahol a tárhely engedi, trigger is tiltja a módosítást.
declare(strict_types=1);

const DB_TABLE_OPTS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

// [verzió => [sql, ...]]. Csak hozzáfűzni szabad, a meglévő lépéseket módosítani nem.
function db_schema_steps(): array
{
    $o = DB_TABLE_OPTS;
    return [
        1 => [
            "CREATE TABLE IF NOT EXISTS app_state (
                name VARCHAR(64) NOT NULL,
                value TEXT NOT NULL,
                updated_at DATETIME(3) NOT NULL COMMENT 'UTC',
                PRIMARY KEY (name)
            ) $o COMMENT='Belső állapot: séma-verzió, riasztások ideje, napló-lánc vége'",

            // --- jogosultságok ---
            "CREATE TABLE IF NOT EXISTS admin_roles (
                role_key VARCHAR(30) NOT NULL,
                name VARCHAR(40) NOT NULL,
                is_builtin TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: Super admin (minden jog, nem szerkeszthető)',
                sort_order SMALLINT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL COMMENT 'UTC',
                updated_at DATETIME NOT NULL COMMENT 'UTC',
                PRIMARY KEY (role_key),
                UNIQUE KEY uq_role_name (name)
            ) $o COMMENT='Szerepkörök'",
            "CREATE TABLE IF NOT EXISTS admin_permissions (
                perm_key VARCHAR(40) NOT NULL,
                group_name VARCHAR(40) NOT NULL,
                label VARCHAR(120) NOT NULL,
                sort_order SMALLINT NOT NULL DEFAULT 0,
                PRIMARY KEY (perm_key)
            ) $o COMMENT='Jogosultságok listája (a kódból frissül)'",
            "CREATE TABLE IF NOT EXISTS admin_role_permissions (
                role_key VARCHAR(30) NOT NULL,
                perm_key VARCHAR(40) NOT NULL,
                PRIMARY KEY (role_key, perm_key),
                KEY ix_perm (perm_key),
                CONSTRAINT fk_rp_role FOREIGN KEY (role_key) REFERENCES admin_roles (role_key) ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT fk_rp_perm FOREIGN KEY (perm_key) REFERENCES admin_permissions (perm_key) ON UPDATE CASCADE ON DELETE CASCADE
            ) $o COMMENT='Melyik szerepkör mit tehet (a Super adminé nincs itt: neki minden jár)'",

            // --- fiókok ---
            "CREATE TABLE IF NOT EXISTS admin_users (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                email VARCHAR(80) NOT NULL COMMENT 'belépési azonosító, kisbetűs',
                name VARCHAR(80) NOT NULL DEFAULT '',
                role_key VARCHAR(30) NOT NULL,
                password_hash VARCHAR(255) NULL COMMENT 'argon2id; NULL: még nincs aktiválva',
                totp_secret_enc VARCHAR(255) NULL COMMENT 'Google Authenticator titok, AES-256-GCM (kulcs: config admin_key)',
                totp_last_step BIGINT NOT NULL DEFAULT 0 COMMENT 'utoljára elfogadott kód (újrahasználás ellen)',
                session_epoch INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'növelése minden munkamenetet és megbízható eszközt érvénytelenít',
                is_disabled TINYINT(1) NOT NULL DEFAULT 0,
                is_external TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'nem @debaru.hu cím (parancssorból, --external)',
                invite_hash CHAR(64) NULL COMMENT 'a meghívó link ujjlenyomata (a link maga nincs tárolva)',
                invite_expires_at DATETIME NULL COMMENT 'UTC',
                created_at DATETIME NOT NULL COMMENT 'UTC',
                created_by VARCHAR(80) NULL,
                last_login_at DATETIME NULL COMMENT 'UTC',
                last_login_ip INET6 NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_email (email),
                UNIQUE KEY uq_invite (invite_hash),
                KEY ix_role (role_key),
                CONSTRAINT fk_user_role FOREIGN KEY (role_key) REFERENCES admin_roles (role_key) ON UPDATE CASCADE ON DELETE RESTRICT
            ) $o COMMENT='Admin fiókok'",
            "CREATE TABLE IF NOT EXISTS admin_recovery_codes (
                user_id INT UNSIGNED NOT NULL,
                code_hash CHAR(64) NOT NULL COMMENT 'HMAC; a kód maga nincs tárolva',
                PRIMARY KEY (user_id, code_hash),
                CONSTRAINT fk_rc_user FOREIGN KEY (user_id) REFERENCES admin_users (id) ON DELETE CASCADE
            ) $o COMMENT='Fel nem használt tartalékkódok'",

            // --- napló ---
            "CREATE TABLE IF NOT EXISTS admin_audit_actions (
                action VARCHAR(40) NOT NULL,
                category VARCHAR(20) NOT NULL COMMENT 'belepes, biztonsag, fiokok, jogosultsagok, allasok, egyeb',
                severity ENUM('info','warning') NOT NULL DEFAULT 'info',
                label VARCHAR(80) NOT NULL,
                PRIMARY KEY (action),
                KEY ix_severity (severity)
            ) $o COMMENT='Naplóesemény-típusok (a kódból frissül)'",
            "CREATE TABLE IF NOT EXISTS admin_audit_log (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                occurred_at DATETIME(3) NOT NULL COMMENT 'UTC',
                action VARCHAR(40) NOT NULL,
                actor_user_id INT UNSIGNED NULL COMMENT 'NULL: nincs belépve, parancssor, vagy azóta törölt fiók',
                actor_email VARCHAR(80) NULL COMMENT 'a végző fiók (törlés után is megmarad)',
                subject_email VARCHAR(80) NULL COMMENT 'az érintett fiók (meghívás, letiltás, törlés, szerepkör)',
                job_ref VARCHAR(90) NULL COMMENT 'az érintett állás azonosítója',
                ip INET6 NULL,
                user_agent VARCHAR(255) NULL,
                device VARCHAR(40) NULL COMMENT 'böngésző · rendszer',
                request_id CHAR(16) NOT NULL COMMENT 'az egy kéréshez tartozó események közös azonosítója',
                detail JSON NULL,
                chain_hash CHAR(64) NOT NULL COMMENT 'HMAC(előző sor chain_hash | e sor adatai): utólagos módosítás kimutatható',
                PRIMARY KEY (id),
                KEY ix_time (occurred_at),
                KEY ix_action_time (action, occurred_at),
                KEY ix_actor_time (actor_email, occurred_at),
                KEY ix_subject_time (subject_email, occurred_at),
                KEY ix_ip_time (ip, occurred_at),
                KEY ix_request (request_id),
                KEY ix_actor_user (actor_user_id),
                CONSTRAINT fk_log_action FOREIGN KEY (action) REFERENCES admin_audit_actions (action) ON UPDATE CASCADE ON DELETE RESTRICT,
                CONSTRAINT fk_log_user FOREIGN KEY (actor_user_id) REFERENCES admin_users (id) ON DELETE SET NULL
            ) $o COMMENT='Biztonsági és változásnapló (csak bővíthető)'",
            "CREATE OR REPLACE VIEW v_admin_audit AS
                SELECT l.id, l.occurred_at AS occurred_at_utc, CONVERT_TZ(l.occurred_at, '+00:00', 'SYSTEM') AS occurred_at_local,
                       a.category, a.severity, a.label AS event, l.action, l.actor_email, l.subject_email, l.job_ref,
                       l.ip, l.device, l.request_id, l.detail
                FROM admin_audit_log l JOIN admin_audit_actions a ON a.action = l.action",

            // --- belépési korlátok ---
            "CREATE TABLE IF NOT EXISTS admin_throttle_hits (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                bucket VARCHAR(100) NOT NULL COMMENT 'pl. ip:<hmac>, user:<hmac>, global',
                hit_at DATETIME(3) NOT NULL COMMENT 'UTC',
                PRIMARY KEY (id),
                KEY ix_bucket_time (bucket, hit_at),
                KEY ix_time (hit_at)
            ) $o COMMENT='Sikertelen próbálkozások (1 óra után törlődnek)'",

            // --- állások ---
            "CREATE TABLE IF NOT EXISTS job_departments (
                dept_key VARCHAR(31) NOT NULL,
                sort_order SMALLINT NOT NULL DEFAULT 0,
                name_hu VARCHAR(80) NOT NULL,
                name_en VARCHAR(80) NOT NULL,
                name_de VARCHAR(80) NOT NULL,
                PRIMARY KEY (dept_key)
            ) $o COMMENT='Állás-kategóriák (területek)'",
            "CREATE TABLE IF NOT EXISTS jobs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                azonosito VARCHAR(90) NOT NULL COMMENT 'a magyar cím vége (/karrier/<azonosito>)',
                sort_order SMALLINT NOT NULL DEFAULT 0,
                dept_key VARCHAR(31) NULL,
                foglalkoztatas VARCHAR(20) NULL,
                kulfoldi TINYINT(1) NULL,
                kep VARCHAR(200) NULL,
                meghirdetve DATE NULL,
                hatarido DATE NULL,
                aktiv TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: rejtve a weboldalon',
                extra JSON NULL COMMENT 'ismeretlen vagy nem szabványos mezők, változatlanul megőrizve',
                updated_at DATETIME(3) NOT NULL COMMENT 'UTC',
                updated_by VARCHAR(80) NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_azonosito (azonosito),
                KEY ix_sort (sort_order),
                KEY ix_dept (dept_key),
                CONSTRAINT fk_job_dept FOREIGN KEY (dept_key) REFERENCES job_departments (dept_key) ON UPDATE CASCADE ON DELETE RESTRICT
            ) $o COMMENT='Állások (nyelvfüggetlen adatok)'",
            "CREATE TABLE IF NOT EXISTS job_translations (
                job_id INT UNSIGNED NOT NULL,
                lang CHAR(2) NOT NULL COMMENT 'hu, en, de',
                slug VARCHAR(90) NULL COMMENT 'a cím vége az adott nyelven (a magyarnál üres: az azonosító)',
                cim VARCHAR(255) NULL,
                osszefoglalo TEXT NULL,
                szint VARCHAR(255) NULL,
                helyszin VARCHAR(255) NULL,
                munkaido VARCHAR(255) NULL,
                munkarend VARCHAR(255) NULL,
                tapasztalat VARCHAR(255) NULL,
                nyelv VARCHAR(255) NULL,
                attekintes JSON NULL COMMENT 'bekezdések listája',
                feladatok JSON NULL,
                elvarasok JSON NULL,
                elony JSON NULL,
                kinalunk JSON NULL,
                extra JSON NULL,
                PRIMARY KEY (job_id, lang),
                UNIQUE KEY uq_lang_slug (lang, slug),
                CONSTRAINT fk_tr_job FOREIGN KEY (job_id) REFERENCES jobs (id) ON DELETE CASCADE
            ) $o COMMENT='Állások szövegei nyelvenként'",
            "CREATE TABLE IF NOT EXISTS job_history (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                created_at DATETIME(3) NOT NULL COMMENT 'UTC',
                actor_email VARCHAR(80) NULL,
                action VARCHAR(20) NOT NULL COMMENT 'new, save, toggle, move, delete, depts, restore, import',
                detail JSON NULL,
                state_before LONGTEXT NOT NULL COMMENT 'a módosítás ELŐTTI teljes állapot (JSON), ebből lehet visszavonni',
                state_hash CHAR(64) NOT NULL COMMENT 'sha256(state_before)',
                PRIMARY KEY (id),
                KEY ix_time (created_at),
                KEY ix_actor (actor_email)
            ) $o COMMENT='Az állások módosításainak előzményei'",
        ],
    ];
}

// Írásvédelem a naplóra (best effort: megosztott tárhelyen a trigger létrehozása jogosultság
// hiányában elmaradhat; a láncolt ujjlenyomat ettől függetlenül kimutatja a módosítást).
// Törölni csak a megőrzési időn túli sort lehet.
function db_audit_triggers(int $retentionDays): array
{
    return [
        'DROP TRIGGER IF EXISTS trg_audit_no_update',
        "CREATE TRIGGER trg_audit_no_update BEFORE UPDATE ON admin_audit_log FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A napló nem módosítható'",
        'DROP TRIGGER IF EXISTS trg_audit_no_delete',
        "CREATE TRIGGER trg_audit_no_delete BEFORE DELETE ON admin_audit_log FOR EACH ROW
            IF OLD.occurred_at > UTC_TIMESTAMP() - INTERVAL $retentionDays DAY THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A napló megőrzési időn belüli sora nem törölhető';
            END IF",
    ];
}
