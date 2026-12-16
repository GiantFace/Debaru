<?php
// TOTP (RFC 6238): Google Authenticator és minden szabványos hitelesítő alkalmazás.
// SHA-1, 6 számjegy, 30 másodperc. Elfogadjuk az előző és a következő időablakot is (óraeltérés),
// de egy már felhasznált időablakot soha többé (visszajátszás ellen: users.json "totp_step").
declare(strict_types=1);

const TOTP_PERIOD = 30;
const TOTP_DIGITS = 6;

function base32_encode(string $bin): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alpha[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
    }
    return $out;
}

function base32_decode(string $b32): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(preg_replace('/[\s=]+/', '', $b32) ?? '');
    $bits = '';
    foreach (str_split($b32) as $c) {
        $i = strpos($alpha, $c);
        if ($i === false) {
            return '';
        }
        $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

// 160 bites véletlen titok (a Google Authenticator ajánlása), base32-ben
function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));
}

function totp_code(string $secretB32, int $step): string
{
    $key = base32_decode($secretB32);
    $msg = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
    $h = hash_hmac('sha1', $msg, $key, true);
    $o = ord($h[19]) & 0x0F;
    $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % (10 ** TOTP_DIGITS)), TOTP_DIGITS, '0', STR_PAD_LEFT);
}

// A beírt kód ellenőrzése. Siker esetén az elfogadott időablak sorszáma, különben null.
// $lastStep: a felhasználó utoljára elfogadott időablaka; ennél régebbi vagy azonos nem jó.
function totp_verify(string $secretB32, string $code, int $lastStep, ?int $now = null): ?int
{
    $code = preg_replace('/\D+/', '', $code) ?? '';
    if (strlen($code) !== TOTP_DIGITS) {
        return null;
    }
    $cur = intdiv($now ?? time(), TOTP_PERIOD);
    $hit = null;
    foreach ([-1, 0, 1] as $d) { // mindhármat kiszámoljuk (egyenletes futásidő)
        $step = $cur + $d;
        if (hash_equals(totp_code($secretB32, $step), $code) && $step > $lastStep) {
            $hit = $step;
        }
    }
    return $hit;
}

function totp_uri(string $secretB32, string $account, string $issuer): string
{
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
        . '?secret=' . $secretB32 . '&issuer=' . rawurlencode($issuer)
        . '&algorithm=SHA1&digits=' . TOTP_DIGITS . '&period=' . TOTP_PERIOD;
}
