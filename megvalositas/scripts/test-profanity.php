<?php
// A trágárság-szűrő tesztje: php scripts/test-profanity.php  (0 = minden rendben)
declare(strict_types=1);
require __DIR__ . '/../public/api/lib/profanity.php';

$bad = [
    // magyar
    'Ez egy kurva jó cég', 'baszd meg', 'bazdmeg', 'B A S Z D M E G', 'kibaszott határidő', 'elbaszták', 'baszki',
    'te fasz', 'faszom', 'Faszság az egész', 'lófasz', 'f4sz', 'f.a.s.z', 'FASZ!!!', 'faaaasz',
    'szar a szolgáltatás', 'szarság', 'kutyaszar', 'szarházi', 'geci', 'gecire', 'picsába', 'seggfej', 'Seggem',
    'buzi', 'köcsög', 'kúrlak', 'kurd meg', 'pina', "k\u{200B}urva",
    "kurv\u{0430}", // cirill a
    'ｆａｓｚ',      // teljes szélességű betűk
    // angol
    'fuck', 'FUCKING hell', 'f*ck you', 'motherfucker', 'sh1t', '$hit', 'bullshit', 'shitty', 'shite', 'asshole', 'bitch', 'cunt',
    'dickhead', 'wanker', 'f u c k', 'fuuuuck', 'nigger', 'faggot',
    // német
    'Scheiße', 'scheisse', 'Arschloch', 'ficken', 'fickt euch', 'Hurensohn', 'Hure', 'Fotze', 'wichser', 'halt die Fresse',
];
$good = [
    // magyar szóösszetételek és rokon alakú szavak
    'faszerkezet', 'faszén', 'faszálka', 'faszobor', 'faszilánk', 'faszeg', 'faszín', 'faszállítás', 'faszag',
    'szárny', 'Szarvas', 'szarvasmarha', 'szarka', 'szarufa', 'szaruhártya', 'szarkazmus', 'szarkofág', 'Szarajevó',
    'baszk', 'Baszkföld', 'basszus', 'basszusgitár', 'pinakotéka', 'kúra', 'kúrát', 'kurta', 'kurd', 'kurátor',
    'fickó', 'Buzás', 'Buzinkai', 'köcsögkalap', // a köcsög edény is: tudatosan tiltott, lásd lent
    'Szeged', 'segély', 'gépészet', 'picsányi',
    'PLC-S7 rendszer', '2025. 03. 14.', 'Ár: 1 500 000 Ft', 'A, B és C terv', 'a b c', 'Mobil: +36 30 123 4567',
    'Kedves Kovács Péter! Köszönöm!', 'Az irányítástechnikai rendszerünk korszerűsítése',
    // angol
    'Scunthorpe', 'class', 'assessment', 'cocktail', 'Dickens', 'shiitake', 'flame retardant', 'Wankel engine',
    'Hitachi', 'brushite', 'Washita', 'shittim', 'niggard', 'passion', 'assist', 'bass', 'grasshopper', 'Essex', 'cockpit',
    // német
    'Fick-Gesetz', 'Fick', 'Marsch', 'Schwanzflosse', 'Scheibe', 'Scheich', 'Kasse', 'Schlamm',
];
// tudatos (ritka) téves pozitívak, hogy ne legyen meglepetés
$knownFalsePositive = ['köcsögkalap', 'picsányi'];

$fails = 0;
foreach ($bad as $t) {
    if (!profanity_found($t)) { echo "MISS (át kellett volna szűrni): $t\n"; $fails++; }
}
foreach ($good as $t) {
    $hit = profanity_found($t);
    if (in_array($t, $knownFalsePositive, true)) { continue; }
    if ($hit) { echo "FALSE POSITIVE: $t\n"; $fails++; }
}
$ok = count($bad) + count($good) - count($knownFalsePositive) - $fails;
echo "ok: $ok, hiba: $fails\n";
exit($fails ? 1 : 0);
