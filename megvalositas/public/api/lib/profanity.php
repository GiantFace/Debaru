<?php
// Trágár szavak szűrése az űrlapokon (kapcsolat, jelentkezés). A döntés itt, a szerveren születik;
// a weboldal csak kiírja az üzenetet és megjelöli a visszaküldött mezőket.
//
// Hogyan: a szöveget szavakra bontjuk, és minden szót a TELJES szóra illeszkedő mintákkal
// vetünk össze (nyelvenként). Részszöveg-keresés csak ott van, ahol nincs ártatlan egyezés,
// mert a magyar szóösszetételek tele vannak ártatlan egyezéssel (faszerkezet, faszén,
// faszilánk, szárny, Szarvas, szarufa, baszk, basszus, fickó, kúra, kurta); angolul és
// németül is (Scunthorpe, cocktail, Wankel-motor, Fick-törvény). Új szó felvétele után a
// scripts/test-profanity.php tesztjeit (tiltott + ártatlan szavak) futtatni kell.
declare(strict_types=1);

// Teljes szóra illeszkedő minták (kisbetűs, normalizált szóra; a ^...$ horgonyt a kód teszi hozzá).
const PROFANITY_WORDS = [
    // magyar
    '(?:ki|el|meg|le|fel|be|oda|sz[eé]t|r[aá]|agyon|[oö]ssze|[aá]t|bele|hozz[aá])?b[aá]sz(?!k).*', // a baszk (nép) nem
    'b[aá]szki.*', 'b[aá]zd.*', 'b[aá]zmeg.*',
    '.*kurv[aáoóeéiu].*',
    '.*geci.*',
    '.*pics[aá].*',
    '.*segg.*',
    '(?:l[oó]|kis|nagy|v[eé]n|h[uü]lye|buzi)?fasz(?:|a|[aá]t|[aá]nak|[aá]ba|[aá]ban|t|ok|om|od|on|os.*|s[aá]g.*|fej.*|kalap.*|k[oó]d.*|[eé]rt|ra|ba|ban|nak|n[aá]l|hoz|t[oó]l|b[oó]l|szop.*|i|ik|it|ija|kat|ver[oő].*|ul)',
    '(?:l[oó]|kutya|teh[eé]n|macska|mad[aá]r|kecske)?szar(?:|t|ok|os|osa|osak|osan|s[aá]g.*|h[aá]zi.*|r[aá]|ra|ul|ral|ba|b[oó]l|zs[aá]k.*|fej.*|kupac.*|ik|ni|nak|t[aá]l|j[aá]l|oz.*)',
    'pin[aá](?:|t|k|ja|j[aá]t|j[aá]ba|d|dat|m|mat|ba|ban|b[oó]l|ka|k[aá]t)',
    'buzi|buzik|buzit|buzis.*|buzizik|buzer[aá].*',
    'k[oö]cs[oö]g.*',
    'k[uú]r(?:om|lak|ni|jon|j[aá]k|jatok|ogat.*)|kúr(?:ta|tam|tak|tok)', // a kúra, kurta, kurd nem (lásd lent)
    // angol
    '.*fuck.*', 'fck.*', 'fuk(?:ing|in|er|ers)?', 'fuq.*',
    '(?:bull|horse|dip|chicken|dog|holy|bat|ape)?shit(?:s|e|es|y|ey|ty|tier|tiest|ting|ted|ter|ters|head.*|hole.*|load.*|storm.*|show.*|face.*|bag.*)?', // a brushite, Washita, shittim nem
    'cunts?', 'bitch.*', '.*asshole.*', '.*arsehole.*', '(?:jack|dumb|smart|kick)ass(?:es)?',
    'bastards?', 'cocksuck.*', 'dickhead.*', 'whores?', 'sluts?|slutty', 'wank(?:er|ers|ing|s|ed)?', 'twats?',
    'pussy|pussies', 'bollocks', 'motherf(?:ucker.*|ing|in)?|mofo', 'nigg(?:a|as|az|ah)|nigger.*', 'fag(?:s|got|gots)?', 'dildos?',
    // német
    '(?:ge|ab|rum|ver)?fick(?:en|t|st|te|er|ers|erei|dich)', // a Fick (név, Fick-törvény) és a fickó nem
    '.*schei(?:ß|ss).*', 'arsch(?:loch.*|l[oö]cher|geige.*|kriecher.*)?', 'fotzen?.*',
    '.*wichs.*', 'hurensohn.*', 'huren?', 'schlampen?', 'missgeburt.*', 'schwuchtel.*', 'kanaken?', 'spastis?',
];

// Több szóból álló fordulatok, ahol az egyes szavak önmagukban ártatlanok.
const PROFANITY_PHRASES = [
    'k[uú]rd\s+meg', 'halt\s+die\s+fresse', 'leck\s+mich\s+am',
];

// Más írásrendszerből vett, latin betűnek látszó karakterek (cirill homoglifák).
const PROFANITY_HOMOGLYPHS = ['а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'у' => 'y', 'х' => 'x', 'к' => 'k', 'і' => 'i', 'ѕ' => 's', 'ԁ' => 'd', 'ց' => 'g'];

// Számmal / jellel írt betűk (f4sz, sh1t, $hit) - csak betűt is tartalmazó szavon belül.
const PROFANITY_LEET = ['4' => 'a', '@' => 'a', '0' => 'o', '1' => 'i', '!' => 'i', '3' => 'e', '5' => 's', '$' => 's', '7' => 't', '€' => 'e'];

// A szöveg szavai normalizálva: NFKC, kisbetű, láthatatlan és kombináló jelek ki, homoglifák,
// betűnként szétírt szavak összevonása (f u c k, f.a.s.z), f*ck / f#ck jelek ki, leet, 3+ ismétlés egyre.
function profanity_words(string $text): array
{
    if (class_exists('Normalizer')) {
        $text = \Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text;
    }
    // intl nélkül is: teljes szélességű ASCII-jelek (ｆａｓｚ) -> normál betűk
    $text = preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', fn ($m) => chr(mb_ord($m[0], 'UTF-8') - 0xFEE0), $text) ?? $text;
    $s = mb_strtolower($text, 'UTF-8');
    $s = preg_replace('/[\p{Cf}\p{Mn}]+/u', '', $s) ?? '';
    $s = strtr($s, PROFANITY_HOMOGLYPHS);
    // legalább 3 egybetűs „szó” szóközzel / ponttal / kötőjellel / aláhúzással / csillaggal elválasztva
    $s = preg_replace_callback(
        '/(?<![\p{L}\d@$])[\p{L}@$](?:[\s.\-_*]+[\p{L}@$]){2,}(?![\p{L}\d@$])/u',
        fn ($m) => preg_replace('/[\s.\-_*]+/u', '', $m[0]) ?? $m[0],
        $s
    ) ?? '';
    $s = preg_replace('/(?<=\p{L})[*#]+(?=\p{L})/u', '', $s) ?? ''; // f*ck -> fck
    $out = [];
    foreach (preg_split('/[^\p{L}\d@$!€]+/u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
        if (!preg_match('/\p{L}/u', $w)) {
            continue; // csak szám vagy jel (évszám, dátum, felkiáltójel)
        }
        $w = strtr(trim($w, '!'), PROFANITY_LEET);
        $w = preg_replace('/(\p{L})\1{2,}/u', '$1', $w) ?? $w;
        foreach (preg_split('/[^\p{L}]+/u', $w, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $out[] = $part;
        }
    }
    return $out;
}

// Van-e trágár szó / fordulat a szövegben?
function profanity_found(string $text): bool
{
    if (trim($text) === '') {
        return false;
    }
    static $word = null;
    static $phrase = null;
    $word ??= '/^(?:' . implode('|', PROFANITY_WORDS) . ')$/u';
    $phrase ??= '/(?<!\p{L})(?:' . implode('|', PROFANITY_PHRASES) . ')(?!\p{L})/u';
    $words = profanity_words($text);
    foreach ($words as $w) {
        if (preg_match($word, $w) === 1) {
            return true;
        }
    }
    return preg_match($phrase, implode(' ', $words)) === 1;
}

// A trágár szöveget tartalmazó mezők nevei (üres tömb: rendben).
function profanity_fields(array $fields): array
{
    $bad = [];
    foreach ($fields as $name => $value) {
        if (is_string($value) && profanity_found($value)) {
            $bad[] = (string) $name;
        }
    }
    return $bad;
}
