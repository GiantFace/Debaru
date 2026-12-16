<?php
// Minimális QR-kód készítő (bájt mód, M hibajavítás, 1-10. verzió), SVG kimenettel.
// Csak a kétlépcsős azonosítás beállításához kell (otpauth:// cím a Google Authenticatornak).
// Szándékosan saját kód: a titok nem megy semmilyen külső szolgáltatáshoz vagy JS-könyvtárhoz.
// Az algoritmus a szabványt követi (ISO/IEC 18004), a szerkezet Project Nayuki
// "QR Code generator" leírása alapján (MIT).
declare(strict_types=1);

final class Qr
{
    // M szint, 1-10. verzió: hibajavító kódszó / blokk és a blokkok száma
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    private const NUM_BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
    private const ECC_FORMAT_M = 0;

    private int $size;
    /** @var array<int, array<int, bool>> */
    private array $mod = [];
    /** @var array<int, array<int, bool>> */
    private array $fn = [];

    public static function svg(string $text, int $scale = 6): string
    {
        $q = new self($text);
        return $q->toSvg($scale);
    }

    private function __construct(string $data)
    {
        $len = strlen($data);
        $ver = 0;
        for ($v = 1; $v <= 10; $v++) {
            $capBits = self::numDataCodewords($v) * 8;
            $need = 4 + ($v <= 9 ? 8 : 16) + $len * 8;
            if ($need <= $capBits) {
                $ver = $v;
                break;
            }
        }
        if ($ver === 0) {
            throw new RuntimeException('QR: túl hosszú szöveg');
        }
        $this->size = $ver * 4 + 17;
        for ($y = 0; $y < $this->size; $y++) {
            $this->mod[$y] = array_fill(0, $this->size, false);
            $this->fn[$y] = array_fill(0, $this->size, false);
        }

        // adatbitek: mód (0100) + hossz + bájtok + lezárás + kitöltés
        $bits = [];
        $put = function (int $val, int $n) use (&$bits): void {
            for ($i = $n - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };
        $put(4, 4);
        $put($len, $ver <= 9 ? 8 : 16);
        for ($i = 0; $i < $len; $i++) {
            $put(ord($data[$i]), 8);
        }
        $cap = self::numDataCodewords($ver) * 8;
        $put(0, min(4, $cap - count($bits)));
        $put(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $cap; $pad ^= 0xEC ^ 0x11) {
            $put($pad, 8);
        }
        $codewords = [];
        foreach (array_chunk($bits, 8) as $byte) {
            $b = 0;
            foreach ($byte as $bit) {
                $b = ($b << 1) | $bit;
            }
            $codewords[] = $b;
        }

        $this->drawFunctionPatterns($ver);
        $all = self::addEccAndInterleave($ver, $codewords);
        $this->drawCodewords($all);

        // a legjobb maszk (legkisebb büntetőpont)
        $best = 0;
        $bestScore = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->applyMask($m);
            $this->drawFormatBits($m);
            $score = $this->penalty();
            if ($score < $bestScore) {
                $best = $m;
                $bestScore = $score;
            }
            $this->applyMask($m); // vissza (XOR)
        }
        $this->applyMask($best);
        $this->drawFormatBits($best);
    }

    private static function numRawDataModules(int $ver): int
    {
        $r = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $na = intdiv($ver, 7) + 2;
            $r -= (25 * $na - 10) * $na - 55;
            if ($ver >= 7) {
                $r -= 36;
            }
        }
        return $r;
    }

    private static function numDataCodewords(int $ver): int
    {
        return intdiv(self::numRawDataModules($ver), 8) - self::ECC_PER_BLOCK[$ver] * self::NUM_BLOCKS[$ver];
    }

    /** @return int[] */
    private static function alignmentPositions(int $ver): array
    {
        if ($ver === 1) {
            return [];
        }
        $na = intdiv($ver, 7) + 2;
        $step = intdiv($ver * 4 + $na * 2 + 1, $na * 2 - 2) * 2;
        $res = [6];
        for ($pos = $ver * 4 + 17 - 7; count($res) < $na; $pos -= $step) {
            array_splice($res, 1, 0, [$pos]);
        }
        return $res;
    }

    private function setFn(int $x, int $y, bool $dark): void
    {
        $this->mod[$y][$x] = $dark;
        $this->fn[$y][$x] = true;
    }

    private function drawFunctionPatterns(int $ver): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) {
            $this->setFn(6, $i, $i % 2 === 0);
            $this->setFn($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $d = max(abs($dx), abs($dy));
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $s && $y >= 0 && $y < $s) {
                        $this->setFn($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $pos = self::alignmentPositions($ver);
        $n = count($pos);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->setFn($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0); // helyfoglalás, a maszk után felülírjuk
        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $s - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->setFn($a, $b, $bit);
                $this->setFn($b, $a, $bit);
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (self::ECC_FORMAT_M << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = fn (int $i): bool => (($bits >> $i) & 1) === 1;
        $s = $this->size;
        for ($i = 0; $i <= 5; $i++) {
            $this->setFn(8, $i, $g($i));
        }
        $this->setFn(8, 7, $g(6));
        $this->setFn(8, 8, $g(7));
        $this->setFn(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFn(14 - $i, 8, $g($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFn($s - 1 - $i, 8, $g($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFn(8, $s - 15 + $i, $g($i));
        }
        $this->setFn(8, $s - 8, true);
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    /** @return int[] */
    private static function rsDivisor(int $degree): array
    {
        $r = array_fill(0, $degree, 0);
        $r[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $r[$j] = self::gfMul($r[$j], $root);
                if ($j + 1 < $degree) {
                    $r[$j] ^= $r[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $r;
    }

    /** @param int[] $data @param int[] $div @return int[] */
    private static function rsRemainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($div as $i => $coef) {
                $r[$i] ^= self::gfMul($coef, $factor);
            }
        }
        return $r;
    }

    /** @param int[] $data @return int[] */
    private static function addEccAndInterleave(int $ver, array $data): array
    {
        $numBlocks = self::NUM_BLOCKS[$ver];
        $eccLen = self::ECC_PER_BLOCK[$ver];
        $raw = intdiv(self::numRawDataModules($ver), 8);
        $numShort = $numBlocks - $raw % $numBlocks;
        $shortLen = intdiv($raw, $numBlocks);
        $div = self::rsDivisor($eccLen);
        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $n = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $n);
            $k += $n;
            $ecc = self::rsRemainder($dat, $div);
            if ($i < $numShort) {
                $dat[] = 0;
            }
            $blocks[] = array_merge($dat, $ecc);
        }
        $out = [];
        $blen = count($blocks[0]);
        for ($i = 0; $i < $blen; $i++) {
            foreach ($blocks as $j => $blk) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $out[] = $blk[$i];
                }
            }
        }
        return $out;
    }

    /** @param int[] $data */
    private function drawCodewords(array $data): void
    {
        $s = $this->size;
        $total = count($data) * 8;
        $i = 0;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $s; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $up = (($right + 1) & 2) === 0;
                    $y = $up ? $s - 1 - $vert : $vert;
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $m): void
    {
        $s = $this->size;
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                if ($this->fn[$y][$x]) {
                    continue;
                }
                $inv = match ($m) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($inv) {
                    $this->mod[$y][$x] = !$this->mod[$y][$x];
                }
            }
        }
    }

    // Egyszerűsített büntetőpontozás (sorozatok, 2x2 blokkok, keresőminta-szerű részek, arány).
    private function penalty(): int
    {
        $s = $this->size;
        $p = 0;
        $dark = 0;
        $lines = [];
        for ($y = 0; $y < $s; $y++) {
            $row = '';
            $col = '';
            for ($x = 0; $x < $s; $x++) {
                $row .= $this->mod[$y][$x] ? '1' : '0';
                $col .= $this->mod[$x][$y] ? '1' : '0';
                if ($this->mod[$y][$x]) {
                    $dark++;
                }
            }
            $lines[] = $row;
            $lines[] = $col;
        }
        foreach ($lines as $l) {
            if (preg_match_all('/0{5,}|1{5,}/', $l, $mm)) {
                foreach ($mm[0] as $run) {
                    $p += 3 + strlen($run) - 5;
                }
            }
            $p += 40 * (substr_count('0000' . $l . '0000', '00001011101') + substr_count('0000' . $l . '0000', '10111010000'));
        }
        for ($y = 0; $y < $s - 1; $y++) {
            for ($x = 0; $x < $s - 1; $x++) {
                $c = $this->mod[$y][$x];
                if ($c === $this->mod[$y][$x + 1] && $c === $this->mod[$y + 1][$x] && $c === $this->mod[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        $total = $s * $s;
        $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
        return $p + max(0, $k) * 10;
    }

    private function toSvg(int $scale): string
    {
        $q = 4;
        $n = $this->size + 2 * $q;
        $path = '';
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->mod[$y][$x]) {
                    $path .= 'M' . ($x + $q) . ',' . ($y + $q) . 'h1v1h-1z';
                }
            }
        }
        $px = $n * $scale;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" width="' . $px . '" height="' . $px
            . '" shape-rendering="crispEdges" role="img" aria-label="QR-kód"><rect width="100%" height="100%" fill="#fff"/>'
            . '<path d="' . $path . '" fill="#000"/></svg>';
    }
}
