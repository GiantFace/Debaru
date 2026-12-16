<?php
// MINTA. Másold a tárhelyen a webgyökéren KÍVÜLRE, <home>/debaru-config.php néven
// (pl. /home/debaruhu/debaru-config.php, a public_html MELLÉ, nem bele), és töltsd ki.
// Ez a fájl titkokat tartalmaz: soha ne kerüljön a webgyökérbe vagy a gitbe.
// chmod 600.
return [
    // SMTP (Google Workspace). Két mód:
    // a) smtp.gmail.com: smtp_user = egy valódi felhasználói fiók, smtp_pass = annak alkalmazásjelszava.
    // b) smtp-relay.gmail.com (SMTP relay): ha a relay hitelesítést kér, ugyanígy felhasználó +
    //    alkalmazásjelszó; ha csak IP-alapú, mindkettő '' (osztott tárhelyen NEM ajánlott).
    // Port: 465 (SSL) vagy 587 (STARTTLS).
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 465,
    'smtp_user' => 'info@debaru.hu',
    'smtp_pass' => 'IDE-AZ-ALKALMAZASJELSZO',
    'from_email' => '', // a feladó címe (pl. karrier@debaru.hu); üresen: smtp_user
    'from_name' => 'Debaru weboldal',
    'helo_host' => 'debaru.hu',

    // Címzettek
    'mail_to_contact' => 'info@debaru.hu',
    'mail_to_jobs' => 'info@debaru.hu',

    // Cloudflare Turnstile titkos kulcs (a DEBARU saját Cloudflare-fiókjából).
    // Fejlesztéshez a hivatalos teszt-secret: 1x0000000000000000000000000000000AA (mindig sikeres)
    'turnstile_secret' => 'IDE-A-TURNSTILE-SECRET',
    // true: a hostname-ellenőrzés kimarad. Csak helyi fejlesztésben működik (localhost, *.test):
    // éles címen a szerver teszt-titokkal vagy turnstile_test-tel egy űrlapot sem fogad el.
    'turnstile_test' => false,

    // Honnan fogadhat űrlapot (Origin/Referer hostja)
    'allowed_hosts' => ['debaru.hu', 'www.debaru.hu'],

    // Sebességkorlát: [ablak másodpercben, max kérés]
    // - rate_limits: egy kliens (IPv4 cím / IPv6 /64)
    // - rate_net_limits: egy hálózat (IPv4 /24, IPv6 /48), címváltogatás ellen
    // - global_daily_limit: szokásos napi összes; felette NEM tilt (különben egy támadó mindenki
    //   elől elzárhatná az űrlapot), csak riaszt a hibanaplóban, és nem megy visszaigazoló levél
    // - global_daily_hard: végső napi plafon, felette 429
    'rate_limits' => [[600, 4], [86400, 12]],
    'rate_net_limits' => [[3600, 20], [86400, 60]],
    'global_daily_limit' => 300,
    'global_daily_hard' => 2000,
    'rate_salt' => 'IDE-EGY-HOSSZU-VELETLEN-SZOVEG',

    // ADATBÁZIS (MariaDB, cPanel > MySQL Databases; lásd DEPLOY-cpanel.md 2. pont).
    // Itt vannak az állások, az admin fiókok, szerepkörök, a napló és az előzmények. A táblák
    // az első kéréskor maguktól létrejönnek (és verzióváltáskor frissülnek). A cPanel a nevek elé
    // teszi a fiók nevét: debaruhu_site, debaruhu_app.
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'debaruhu_site',
    'db_user' => 'debaruhu_app',
    'db_pass' => 'IDE-AZ-ADATBAZIS-JELSZO',

    // Állapot-könyvtár (sebességkorlát). Alapból <home>/debaru-data, a webgyökéren kívül.
    // 'data_dir' => '/home/debaruhu/debaru-data',

    // ADMIN FELÜLET (/admin, lásd ADMIN.md)
    // 32 bájtos titkos kulcs base64-ben: a Google Authenticator-titkok titkosítása és a kódok
    // ujjlenyomata. Generálás: php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
    // Ha elveszik vagy megváltozik, minden admin fiókot újra be kell állítani (új meghívó).
    'admin_key' => 'IDE-A-GENERALT-KULCS',
    // Csak ezekről az IP-címekről érhető el (üres lista: bárhonnan, a többi védelem mellett).
    'admin_allowed_ips' => [],
    // Tétlenség után / legkésőbb ennyi másodperc múlva kijelentkeztet.
    'admin_idle' => 900,
    'admin_max' => 28800,
    // A meghívó linkek eleje (e-mailben megy ki, ezért fix érték, nem a kérésből számolt).
    'admin_base_url' => 'https://debaru.hu/admin/',
    // Admin fiók csak ilyen domainű e-mail címmel lehet (belépés, meghívás, aktiválás).
    'admin_email_domain' => 'debaru.hu',
    // Közös postafiókok, amelyekre nem lehet admin fiókot meghívni (a beépített lista mellé:
    // info, karrier, hr, office, iroda, support, noreply stb., és a feladó/címzett címek).
    // 'admin_blocked_locals' => ['projekt'],
    // Kivételként engedélyezett külső (nem @debaru.hu) admin címek, a felületről is meghívhatók.
    // Egyszeri esetre inkább a parancssori --external kapcsoló (lásd ADMIN.md).
    // 'admin_extra_emails' => [],
    // CSAK helyi fejlesztéshez: HTTP is engedélyezett, a süti nem __Host-. Élesben false!
    'admin_dev' => false,

    // Csak fejlesztéshez: true esetén a levél nem megy ki, .eml fájlba kerül a data_dir-be.
    'dry_run' => false,
];
