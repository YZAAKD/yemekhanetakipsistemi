<?php
/**
 * YemekKart - Saf PHP QR Kod Üretici (ISO/IEC 18004)
 * İnternet veya harici kütüphane gerektirmeden taranabilir SVG QR kodu üretir.
 * Destek: Byte mode, Version 1–5 (en fazla 84 UTF-8 bayt), ECC Level M.
 */

class SimpleQR
{
    /**
     * ECC Level M için sürüm tanımları:
     * [version => [totalData, eccPerBlock, numBlocks, alignmentCenters]]
     */
    private const VERSIONS = [
        1 => [16, 10, 1, []],
        2 => [28, 16, 1, [6, 18]],
        3 => [44, 26, 1, [6, 22]],
        4 => [64, 18, 2, [6, 26]],
        5 => [86, 24, 2, [6, 30]],
    ];

    /**
     * Verilen metin için QR kod SVG çıktısı üretir.
     */
    public static function svg(string $text, int $size = 200, int $margin = 2, string $fg = '#0f172a', string $bg = '#ffffff'): string
    {
        $matrix = self::encode($text);
        $count = count($matrix);
        $viewSize = $count + ($margin * 2);

        $paths = [];
        for ($r = 0; $r < $count; $r++) {
            for ($c = 0; $c < $count; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $margin;
                    $y = $r + $margin;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);
        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" width="%2$d" height="%2$d" shape-rendering="crispEdges" role="img" aria-label="QR Kod">'
            . '<rect width="%1$d" height="%1$d" fill="%3$s"/>'
            . '<path d="%4$s" fill="%5$s"/>'
            . '</svg>',
            $viewSize,
            $size,
            htmlspecialchars($bg, ENT_QUOTES, 'UTF-8'),
            $d,
            htmlspecialchars($fg, ENT_QUOTES, 'UTF-8')
        );
    }

    /**
     * Metni 2D boolean QR matrisine dönüştürür.
     */
    public static function encode(string $text): array
    {
        if ($text === '') {
            $text = ' ';
        }
        $unpacked = unpack('C*', $text);
        $bytes = is_array($unpacked) ? array_values($unpacked) : [32];
        $len = count($bytes);

        $version = 0;
        foreach (self::VERSIONS as $v => $spec) {
            // Byte mode header: 4 bit mode + 8 bit count = 12 bit -> 2 bayt yük
            if ($len <= $spec[0] - 2) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            // Maksimum kapasiteyi aşarsa kırp
            $version = 5;
            $bytes = array_slice($bytes, 0, self::VERSIONS[5][0] - 2);
            $len = count($bytes);
        }

        [$totalData, $eccPerBlock, $numBlocks, $align] = self::VERSIONS[$version];
        $dim = 17 + 4 * $version;

        // 1) Veri bit dizisi oluştur (Byte mode: 0100)
        $bits = '0100' . str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }

        $totalBits = $totalData * 8;
        $terminatorLen = min(4, $totalBits - strlen($bits));
        $bits .= str_repeat('0', $terminatorLen);

        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }

        $dataCodewords = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCodewords[] = bindec(substr($bits, $i, 8));
        }

        $pads = [0xEC, 0x11];
        $pIdx = 0;
        while (count($dataCodewords) < $totalData) {
            $dataCodewords[] = $pads[$pIdx % 2];
            $pIdx++;
        }

        // 2) Reed-Solomon ECC blokları ve serpiştirme (interleaving)
        $blockSize = intdiv($totalData, $numBlocks);
        $dataBlocks = [];
        $eccBlocks = [];
        for ($b = 0; $b < $numBlocks; $b++) {
            $slice = array_slice($dataCodewords, $b * $blockSize, $blockSize);
            $dataBlocks[] = $slice;
            $eccBlocks[] = self::rsEncode($slice, $eccPerBlock);
        }

        $finalCodewords = [];
        for ($i = 0; $i < $blockSize; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalCodewords[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalCodewords[] = $eccBlocks[$b][$i];
            }
        }

        $finalBits = '';
        foreach ($finalCodewords as $cw) {
            $finalBits .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        // 3) Matris ve fonksiyon desenlerini kur
        $matrix = array_fill(0, $dim, array_fill(0, $dim, false));
        $reserved = array_fill(0, $dim, array_fill(0, $dim, false));

        // Bulucu (finder) desenleri ve ayırıcılar
        self::placeFinder($matrix, $reserved, 0, 0, $dim);
        self::placeFinder($matrix, $reserved, 0, $dim - 7, $dim);
        self::placeFinder($matrix, $reserved, $dim - 7, 0, $dim);

        // Zamanlama (timing) desenleri
        for ($i = 8; $i < $dim - 8; $i++) {
            $dark = ($i % 2 === 0);
            $matrix[6][$i] = $dark;
            $reserved[6][$i] = true;
            $matrix[$i][6] = $dark;
            $reserved[$i][6] = true;
        }

        // Hizalama (alignment) desenleri
        if (!empty($align)) {
            $last = end($align);
            foreach ($align as $r) {
                foreach ($align as $c) {
                    if (($r === 6 && $c === 6) || ($r === 6 && $c === $last) || ($r === $last && $c === 6)) {
                        continue;
                    }
                    self::placeAlignment($matrix, $reserved, $r, $c);
                }
            }
        }

        // Format bilgi alanlarını rezerve et
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $dim - 8; $i < $dim; $i++) {
            $reserved[8][$i] = true;
        }
        for ($i = $dim - 7; $i < $dim; $i++) {
            $reserved[$i][8] = true;
        }
        // Sabit koyu modül
        $matrix[$dim - 8][8] = true;
        $reserved[$dim - 8][8] = true;

        // 4) Veri bitlerini zig-zag yerleştir
        $bitIdx = 0;
        $bitLen = strlen($finalBits);
        $up = true;
        for ($col = $dim - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col = 5;
            }
            for ($step = 0; $step < $dim; $step++) {
                $row = $up ? ($dim - 1 - $step) : $step;
                for ($offset = 0; $offset < 2; $offset++) {
                    $cc = $col - $offset;
                    if (!$reserved[$row][$cc]) {
                        $matrix[$row][$cc] = ($bitIdx < $bitLen && $finalBits[$bitIdx] === '1');
                        $bitIdx++;
                    }
                }
            }
            $up = !$up;
        }

        // 5) En iyi maskeyi seç (0..7)
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $matrix;
            for ($r = 0; $r < $dim; $r++) {
                for ($c = 0; $c < $dim; $c++) {
                    if (!$reserved[$r][$c] && self::maskBit($mask, $r, $c)) {
                        $candidate[$r][$c] = !$candidate[$r][$c];
                    }
                }
            }
            self::placeFormatInfo($candidate, $dim, $mask);
            $score = self::penaltyScore($candidate, $dim);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        return $bestMatrix;
    }

    private static function placeFinder(array &$m, array &$res, int $top, int $left, int $dim): void
    {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $rr = $top + $r;
                $cc = $left + $c;
                if ($rr < 0 || $rr >= $dim || $cc < 0 || $cc >= $dim) {
                    continue;
                }
                $inFinder = ($r >= 0 && $r <= 6 && $c >= 0 && $c <= 6);
                if ($inFinder) {
                    $dark = ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4));
                } else {
                    $dark = false;
                }
                $m[$rr][$cc] = $dark;
                $res[$rr][$cc] = true;
            }
        }
    }

    private static function placeAlignment(array &$m, array &$res, int $centerR, int $centerC): void
    {
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $dark = (max(abs($r), abs($c)) !== 1);
                $m[$centerR + $r][$centerC + $c] = $dark;
                $res[$centerR + $r][$centerC + $c] = true;
            }
        }
    }

    private static function placeFormatInfo(array &$m, int $dim, int $mask): void
    {
        // ECC Level M = 00
        $data = $mask & 0x07;
        $rem = $data << 10;
        for ($i = 0; $i < 5; $i++) {
            if (($rem >> (14 - $i)) & 1) {
                $rem ^= (0x537 << (4 - $i));
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Sol-üst bulucu çevresi
        $pos1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        // Alt-sol ve üst-sağ bulucu çevresi
        $pos2 = [
            [$dim - 1, 8], [$dim - 2, 8], [$dim - 3, 8], [$dim - 4, 8],
            [$dim - 5, 8], [$dim - 6, 8], [$dim - 7, 8],
            [8, $dim - 8], [8, $dim - 7], [8, $dim - 6], [8, $dim - 5],
            [8, $dim - 4], [8, $dim - 3], [8, $dim - 2], [8, $dim - 1],
        ];

        for ($i = 0; $i < 15; $i++) {
            $bit = (($bits >> (14 - $i)) & 1) === 1;
            $m[$pos1[$i][0]][$pos1[$i][1]] = $bit;
            $m[$pos2[$i][0]][$pos2[$i][1]] = $bit;
        }
    }

    private static function maskBit(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => ($r + $c) % 2 === 0,
            1 => $r % 2 === 0,
            2 => $c % 3 === 0,
            3 => ($r + $c) % 3 === 0,
            4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
            5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
            6 => ((($r * $c) % 2) + (($r * $c) % 3)) % 2 === 0,
            7 => ((($r + $c) % 2) + (($r * $c) % 3)) % 2 === 0,
            default => false,
        };
    }

    private static function penaltyScore(array $m, int $dim): int
    {
        $score = 0;

        // Satır / sütun ardışık aynı renk modüller
        for ($i = 0; $i < $dim; $i++) {
            $runR = 1;
            $runC = 1;
            for ($j = 1; $j < $dim; $j++) {
                if ($m[$i][$j] === $m[$i][$j - 1]) {
                    $runR++;
                } else {
                    if ($runR >= 5) {
                        $score += 3 + ($runR - 5);
                    }
                    $runR = 1;
                }
                if ($m[$j][$i] === $m[$j - 1][$i]) {
                    $runC++;
                } else {
                    if ($runC >= 5) {
                        $score += 3 + ($runC - 5);
                    }
                    $runC = 1;
                }
            }
            if ($runR >= 5) {
                $score += 3 + ($runR - 5);
            }
            if ($runC >= 5) {
                $score += 3 + ($runC - 5);
            }
        }

        // 2x2 bloklar
        for ($r = 0; $r < $dim - 1; $r++) {
            for ($c = 0; $c < $dim - 1; $c++) {
                $v = $m[$r][$c];
                if ($m[$r][$c + 1] === $v && $m[$r + 1][$c] === $v && $m[$r + 1][$c + 1] === $v) {
                    $score += 3;
                }
            }
        }

        // Koyu modül oranı dengesi
        $dark = 0;
        for ($r = 0; $r < $dim; $r++) {
            for ($c = 0; $c < $dim; $c++) {
                if ($m[$r][$c]) {
                    $dark++;
                }
            }
        }
        $total = $dim * $dim;
        $pct = ($dark * 100) / $total;
        $score += (int) (floor(abs($pct - 50) / 5) * 10);

        return $score;
    }

    /**
     * GF(256) Reed-Solomon kodlayıcı (ilkel polinom 0x11d).
     */
    private static function rsEncode(array $data, int $ecCount): array
    {
        $gen = [1];
        $alpha = 1;
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            for ($j = 0; $j < count($gen); $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= self::gfMul($gen[$j], $alpha);
            }
            $gen = $next;
            $alpha = self::gfMul($alpha, 2);
        }

        $rem = array_fill(0, $ecCount, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $rem[0];
            array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $ecCount; $i++) {
                $rem[$i] ^= self::gfMul($gen[$i + 1], $factor);
            }
        }

        return $rem;
    }

    private static function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hi = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hi) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }
        return $res;
    }
}
