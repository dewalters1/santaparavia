<?php

/**
 * app/Services/QrCodeService.php
 *
 * Pure-PHP QR Code generator — no dependencies, no network calls.
 * Produces a base64-encoded SVG data URI.
 *
 * Supports: Byte mode, ECC level M, versions 1-10.
 * Based directly on ISO/IEC 18004:2015 specification.
 */

declare(strict_types=1);

namespace App\Services;

class QrCodeService
{
    private const CAPACITY = [
        1=>16, 2=>28, 3=>44, 4=>64, 5=>86,
        6=>108, 7=>124, 8=>154, 9=>182, 10=>216,
    ];

    // [ec_per_block, [g1_blocks, g1_data], [g2_blocks, g2_data]]
    private const ECC = [
        1  => [10, [1,16],  [0, 0]],
        2  => [16, [1,28],  [0, 0]],
        3  => [26, [1,44],  [0, 0]],
        4  => [18, [2,32],  [0, 0]],
        5  => [24, [2,43],  [0, 0]],
        6  => [16, [4,27],  [0, 0]],
        7  => [18, [4,31],  [0, 0]],
        8  => [22, [2,38],  [2,39]],
        9  => [22, [3,36],  [2,37]],
        10 => [26, [4,43],  [1,43]],
    ];

    private const REMAINDER = [
        1=>0,2=>7,3=>7,4=>7,5=>7,6=>7,7=>0,8=>0,9=>0,10=>0,
    ];

    // Format info strings for ECC=M, masks 0-7 (after XOR with mask pattern 101010000010010)
    // Bit order: bit14..bit0 (i.e. index 0 = bit 14 = most significant)
    private const FORMAT_INFO = [
        0 => '101010000010010',
        1 => '101000100100101',
        2 => '101111001111100',
        3 => '101101101001011',
        4 => '100010111111001',
        5 => '100000011001110',
        6 => '100111110010111',
        7 => '100101010100000',
    ];

    private const ALIGN_POS = [
        1=>[],        2=>[6,18],    3=>[6,22],    4=>[6,26],
        5=>[6,30],    6=>[6,34],    7=>[6,22,38], 8=>[6,24,42],
        9=>[6,26,46], 10=>[6,28,50],
    ];

    private static ?array $GF_EXP = null;
    private static ?array $GF_LOG = null;

    private static function gfInit(): void
    {
        if (self::$GF_EXP !== null) return;
        self::$GF_EXP = array_fill(0, 512, 0);
        self::$GF_LOG = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$GF_EXP[$i] = $x;
            self::$GF_LOG[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) $x ^= 0x11D;
        }
        for ($i = 255; $i < 512; $i++) {
            self::$GF_EXP[$i] = self::$GF_EXP[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) return 0;
        return self::$GF_EXP[(self::$GF_LOG[$a] + self::$GF_LOG[$b]) % 255];
    }

    private static function gfPoly(int $n): array
    {
        $g = [1];
        for ($i = 0; $i < $n; $i++) {
            $ng = array_fill(0, count($g) + 1, 0);
            $ai = self::$GF_EXP[$i];
            foreach ($g as $j => $c) {
                $ng[$j]   ^= $c;
                $ng[$j+1] ^= self::gfMul($c, $ai);
            }
            $g = $ng;
        }
        return $g;
    }

    private static function rsEncode(array $data, int $n): array
    {
        self::gfInit();
        $gen = self::gfPoly($n);
        $msg = array_merge($data, array_fill(0, $n, 0));
        $dl  = count($data);
        for ($i = 0; $i < $dl; $i++) {
            $c = $msg[$i];
            if ($c !== 0) {
                for ($j = 1; $j <= $n; $j++) {
                    $msg[$i+$j] ^= self::gfMul($gen[$j], $c);
                }
            }
        }
        return array_slice($msg, $dl);
    }

    // =========================================================================
    // Public API
    // =========================================================================

    public static function generateDataUri(string $data, int $mod = 8): string
    {
        $version = 0;
        foreach (self::CAPACITY as $v => $cap) {
            if (strlen($data) <= $cap) { $version = $v; break; }
        }
        if ($version === 0) {
            return 'data:image/svg+xml;base64,' . base64_encode(
                '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20">'
              . '<rect width="20" height="20" fill="red"/></svg>'
            );
        }

        $matrix = self::buildQr($data, $version);
        $size   = count($matrix);
        $quiet  = 4;  // 4-module quiet zone per spec
        $dim    = ($size + $quiet * 2) * $mod;

        // Use GD for PNG output — much better scanner compatibility than SVG
        if (extension_loaded('gd') || extension_loaded('gd2')) {
            $img = imagecreatetruecolor($dim, $dim);
            $white = imagecolorallocate($img, 255, 255, 255);
            $black = imagecolorallocate($img, 0, 0, 0);
            imagefill($img, 0, 0, $white);
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if ($matrix[$r][$c] === 1) {
                        $x = ($c + $quiet) * $mod;
                        $y = ($r + $quiet) * $mod;
                        imagefilledrectangle($img, $x, $y, $x+$mod-1, $y+$mod-1, $black);
                    }
                }
            }
            ob_start();
            imagepng($img);
            $png = ob_get_clean();
            imagedestroy($img);
            return 'data:image/png;base64,' . base64_encode($png);
        }

        // SVG fallback (no GD)
        return 'data:image/svg+xml;base64,' . base64_encode(self::generateSvg($data, $mod));
    }

    public static function generateSvg(string $data, int $mod = 4): string
    {
        $version = 0;
        foreach (self::CAPACITY as $v => $cap) {
            if (strlen($data) <= $cap) { $version = $v; break; }
        }
        if ($version === 0) {
            return '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20">'
                 . '<rect width="20" height="20" fill="red"/>'
                 . '<text x="2" y="14" font-size="10" fill="white">ERR</text></svg>';
        }

        $matrix = self::buildQr($data, $version);
        $size   = count($matrix);
        $dim    = $size * $mod;

        $rects = '';
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $rects .= '<rect x="'.($c*$mod).'" y="'.($r*$mod).'"'
                            . ' width="'.$mod.'" height="'.$mod.'"/>';
                }
            }
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
             . '<svg xmlns="http://www.w3.org/2000/svg"'
             . ' viewBox="0 0 '.$dim.' '.$dim.'"'
             . ' width="'.$dim.'" height="'.$dim.'"'
             . ' shape-rendering="crispEdges">'
             . '<rect width="'.$dim.'" height="'.$dim.'" fill="#ffffff"/>'
             . '<g fill="#000000">'.$rects.'</g>'
             . '</svg>';
    }

    // =========================================================================
    // QR builder
    // =========================================================================

    private static function buildQr(string $data, int $version): array
    {
        $size = $version * 4 + 17;

        $codewords = self::makeCodewords($data, $version);

        $bits = '';
        foreach ($codewords as $b) $bits .= sprintf('%08b', $b);
        $bits .= str_repeat('0', self::REMAINDER[$version]);

        // Matrix: functional cells >= 2 (2=reserved-light, 3=reserved-dark)
        //         data cells = 0 or 1
        //         unfilled = -1
        $matrix = self::makeBaseMatrix($version, $size);
        self::placeData($matrix, $bits, $size);

        $bestMask    = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $m = self::applyMask($matrix, $mask, $size);
            self::applyFormatInfo($m, $mask, $size);
            $p = self::penalty($m, $size);
            if ($p < $bestPenalty) { $bestPenalty = $p; $bestMask = $mask; }
        }

        $final = self::applyMask($matrix, $bestMask, $size);
        self::applyFormatInfo($final, $bestMask, $size);

        // Normalise: functional cells -> 0 or 1
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                $v = $final[$r][$c];
                $final[$r][$c] = ($v === 1 || $v === 3) ? 1 : 0;
            }
        }
        return $final;
    }

    // =========================================================================
    // Codeword building
    // =========================================================================

    private static function makeCodewords(string $data, int $version): array
    {
        $ecc   = self::ECC[$version];
        $ecPer = $ecc[0];
        [$nb1, $db1] = $ecc[1];
        [$nb2, $db2] = $ecc[2];
        $totalDataBytes = $nb1*$db1 + $nb2*$db2;

        $bits  = '0100';
        $bits .= sprintf('%08b', strlen($data));
        foreach (str_split($data) as $ch) $bits .= sprintf('%08b', ord($ch));
        $bits .= '0000';

        $cap = $totalDataBytes * 8;
        if (strlen($bits) > $cap) $bits = substr($bits, 0, $cap);
        while (strlen($bits) % 8) $bits .= '0';
        $pi = 0;
        while (strlen($bits) < $cap) $bits .= ($pi++ % 2 === 0) ? '11101100' : '00010001';

        $bytes = [];
        for ($i = 0; $i < strlen($bits); $i += 8)
            $bytes[] = (int)bindec(substr($bits, $i, 8));

        $dataBlocks = $eccBlocks = [];
        $off = 0;
        for ($b = 0; $b < $nb1; $b++) { $dataBlocks[] = array_slice($bytes, $off, $db1); $off += $db1; }
        for ($b = 0; $b < $nb2; $b++) { $dataBlocks[] = array_slice($bytes, $off, $db2); $off += $db2; }
        foreach ($dataBlocks as $blk) $eccBlocks[] = self::rsEncode($blk, $ecPer);

        $result = [];
        $maxD = max($db1, $db2 > 0 ? $db2 : 0);
        for ($i = 0; $i < $maxD; $i++)
            foreach ($dataBlocks as $blk)
                if (isset($blk[$i])) $result[] = $blk[$i];
        for ($i = 0; $i < $ecPer; $i++)
            foreach ($eccBlocks as $blk)
                $result[] = $blk[$i];

        return $result;
    }

    // =========================================================================
    // Base matrix
    // =========================================================================

    // Version information bit strings for versions 7-10
    // 18-bit string: version (6 bits) + BCH(18,6) error correction (12 bits)
    private const VERSION_INFO = [
        7  => '000111110010010100',
        8  => '001000010110111100',
        9  => '001001101010011001',
        10 => '001010010011010011',
    ];

    private static function makeBaseMatrix(int $version, int $size): array
    {
        $m = array_fill(0, $size, array_fill(0, $size, -1));

        self::putFinder($m, 0, 0);
        self::putFinder($m, 0, $size-7);
        self::putFinder($m, $size-7, 0);
        self::putTiming($m, $size);
        self::putDark($m, $version);
        self::putAlignments($m, $version);
        if ($version >= 7) {
            self::putVersionInfo($m, $version, $size);
        }
        self::reserveFormat($m, $size);

        return $m;
    }

    private static function putVersionInfo(array &$m, int $version, int $size): void
    {
        $bits = self::VERSION_INFO[$version] ?? null;
        if ($bits === null) return;
        // 18 bits, placed as a 6×3 block in two locations:
        // Top-right: rows 0-5, cols (size-11)..(size-9)  [bit i: row=i%6, col=size-11+(i/6)]
        // Bottom-left: rows (size-11)..(size-9), cols 0-5 [transposed]
        for ($i = 0; $i < 18; $i++) {
            $b   = (int)$bits[$i];
            $row = $i % 6;
            $col = (int)($i / 6);
            $m[$row][$size - 11 + $col] = $b ? 3 : 2;
            $m[$size - 11 + $col][$row] = $b ? 3 : 2;
        }
    }

    private static function putFinder(array &$m, int $r, int $c): void
    {
        $pat = [
            [1,1,1,1,1,1,1],
            [1,0,0,0,0,0,1],
            [1,0,1,1,1,0,1],
            [1,0,1,1,1,0,1],
            [1,0,1,1,1,0,1],
            [1,0,0,0,0,0,1],
            [1,1,1,1,1,1,1],
        ];
        $size = count($m);
        for ($dr = 0; $dr < 7; $dr++)
            for ($dc = 0; $dc < 7; $dc++)
                $m[$r+$dr][$c+$dc] = $pat[$dr][$dc] ? 3 : 2;

        // Separator
        for ($i = -1; $i <= 7; $i++) {
            if ($r+$i >= 0 && $r+$i < $size && $c-1 >= 0)         $m[$r+$i][$c-1] = 2;
            if ($r+$i >= 0 && $r+$i < $size && $c+7 < $size)      $m[$r+$i][$c+7] = 2;
            if ($c+$i >= 0 && $c+$i < $size && $r-1 >= 0)         $m[$r-1][$c+$i] = 2;
            if ($c+$i >= 0 && $c+$i < $size && $r+7 < $size)      $m[$r+7][$c+$i] = 2;
        }
    }

    private static function putTiming(array &$m, int $size): void
    {
        for ($i = 8; $i < $size-8; $i++) {
            $v = ($i % 2 === 0) ? 3 : 2;
            if ($m[6][$i] === -1) $m[6][$i] = $v;
            if ($m[$i][6] === -1) $m[$i][6] = $v;
        }
    }

    private static function putDark(array &$m, int $version): void
    {
        $m[$version*4+9][8] = 3;
    }

    private static function putAlignments(array &$m, int $version): void
    {
        $pos = self::ALIGN_POS[$version];
        if (empty($pos)) return;
        foreach ($pos as $cr) {
            foreach ($pos as $cc) {
                // Only skip if center overlaps a finder pattern or separator (value 2 or 3
                // set by putFinder). Timing strip cells (also 2/3) must NOT cause a skip —
                // alignment patterns overwrite timing when their centers coincide with row/col 6.
                // Finder/separator cells are set before timing, so we detect finder overlap by
                // checking whether the cell was set before timing ran — but since we can't
                // distinguish, we check all three finder corner positions directly.
                $finderCorners = [[0,0],[0,$size-7],[$size-7,0]];
                $inFinder = false;
                foreach ($finderCorners as [$fr, $fc]) {
                    if ($cr >= $fr-1 && $cr <= $fr+7 && $cc >= $fc-1 && $cc <= $fc+7) {
                        $inFinder = true; break;
                    }
                }
                if ($inFinder) continue;
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $dark = (abs($dr) === 2 || abs($dc) === 2 || ($dr===0 && $dc===0));
                        $m[$cr+$dr][$cc+$dc] = $dark ? 3 : 2;
                    }
                }
            }
        }
    }

    private static function reserveFormat(array &$m, int $size): void
    {
        for ($i = 0; $i <= 8; $i++) {
            if ($m[8][$i] === -1) $m[8][$i] = 2;
            if ($m[$i][8] === -1) $m[$i][8] = 2;
        }
        for ($i = $size-8; $i < $size; $i++) if ($m[8][$i] === -1) $m[8][$i] = 2;
        for ($i = $size-7; $i < $size; $i++) if ($m[$i][8] === -1) $m[$i][8] = 2;
    }

    // =========================================================================
    // Data placement — ISO 18004 §7.7.3
    // =========================================================================

    private static function placeData(array &$m, string $bits, int $size): void
    {
        $bi   = 0;
        $blen = strlen($bits);
        $up   = true;
        $col  = $size - 1;

        while ($col > 0) {
            if ($col === 6) $col--;
            for ($i = 0; $i < $size; $i++) {
                $r = $up ? ($size-1-$i) : $i;
                for ($d = 0; $d <= 1; $d++) {
                    $c = $col - $d;
                    if ($m[$r][$c] === -1) {
                        $m[$r][$c] = ($bi < $blen) ? (int)$bits[$bi++] : 0;
                    }
                }
            }
            $up   = !$up;
            $col -= 2;
        }
    }

    // =========================================================================
    // Masking — ISO 18004 §7.8
    // =========================================================================

    private static function applyMask(array $m, int $mask, int $size): array
    {
        $out = $m;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                $v = $out[$r][$c];
                if ($v >= 2 || $v < 0) continue; // skip functional/empty
                $flip = match ($mask) {
                    0 => ($r+$c) % 2 === 0,
                    1 => $r % 2 === 0,
                    2 => $c % 3 === 0,
                    3 => ($r+$c) % 3 === 0,
                    4 => (intdiv($r,2) + intdiv($c,3)) % 2 === 0,
                    5 => ($r*$c)%2 + ($r*$c)%3 === 0,
                    6 => (($r*$c)%2 + ($r*$c)%3) % 2 === 0,
                    7 => (($r+$c)%2 + ($r*$c)%3) % 2 === 0,
                    default => false,
                };
                if ($flip) $out[$r][$c] ^= 1;
            }
        }
        return $out;
    }

    // =========================================================================
    // Format information — ISO 18004 §7.9
    // Cell order follows the spec exactly.
    // =========================================================================

    private static function applyFormatInfo(array &$m, int $mask, int $size): void
    {
        $f = self::FORMAT_INFO[$mask]; // 15 chars, index 0 = bit 14 (MSB)

        // ── Copy around top-left finder ───────────────────────────────────────
        // Horizontal part: row 8, left to right skipping col 6 (timing)
        // Bit positions (spec table): cols 0,1,2,3,4,5 -> bits 0,1,2,3,4,5
        //                             col 7             -> bit 6
        //                             col 8             -> bit 7
        $hCols = [0,1,2,3,4,5,7,8];
        foreach ($hCols as $i => $c) $m[8][$c] = (int)$f[$i];

        // Vertical part: col 8, top to bottom skipping row 6 (timing)
        // rows 7,5,4,3,2,1,0 -> bits 8,9,10,11,12,13,14
        $vRows = [7,5,4,3,2,1,0];
        foreach ($vRows as $i => $r) $m[$r][8] = (int)$f[8+$i];

        // ── Copy at top-right and bottom-left ─────────────────────────────────
        // Bottom-left copy: col 8, rows size-7..size-1 (7 cells)
        // Spec: row size-7 = bit 6, row size-6 = bit 5, ..., row size-1 = bit 0 (REVERSED)
        for ($i = 0; $i < 7; $i++) $m[$size-7+$i][8] = (int)$f[6-$i];

        // Top-right copy: row 8, cols size-8..size-1 (8 cells), bits 7..14
        for ($i = 0; $i < 8; $i++) $m[8][$size-8+$i] = (int)$f[7+$i];
    }

    // =========================================================================
    // Penalty scoring — ISO 18004 §7.8.3
    // =========================================================================

    private static function penalty(array $m, int $size): int
    {
        // Normalise to 0/1
        $g = [];
        for ($r = 0; $r < $size; $r++) {
            $g[$r] = [];
            for ($c = 0; $c < $size; $c++) {
                $v = $m[$r][$c];
                $g[$r][$c] = ($v === 1 || $v === 3) ? 1 : 0;
            }
        }

        $p = 0;

        // N1: runs of 5+
        for ($r = 0; $r < $size; $r++) {
            foreach ([true,false] as $horiz) {
                $run = 1;
                for ($c = 1; $c < $size; $c++) {
                    $cur  = $horiz ? $g[$r][$c]   : $g[$c][$r];
                    $prev = $horiz ? $g[$r][$c-1] : $g[$c-1][$r];
                    if ($cur === $prev) { $run++; if ($run===5) $p+=3; elseif ($run>5) $p++; }
                    else $run = 1;
                }
            }
        }

        // N2: 2×2 blocks
        for ($r = 0; $r < $size-1; $r++)
            for ($c = 0; $c < $size-1; $c++) {
                $v = $g[$r][$c];
                if ($v===$g[$r][$c+1] && $v===$g[$r+1][$c] && $v===$g[$r+1][$c+1]) $p+=3;
            }

        // N3: finder-like patterns
        $a = [1,0,1,1,1,0,1,0,0,0,0];
        $b = [0,0,0,0,1,0,1,1,1,0,1];
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c <= $size-11; $c++) {
                $row = array_slice($g[$r], $c, 11);
                $col = []; for ($i=0;$i<11;$i++) $col[]=$g[$c+$i][$r];
                if ($row===$a||$row===$b) $p+=40;
                if ($col===$a||$col===$b) $p+=40;
            }
        }

        // N4: dark ratio
        $dark = 0;
        for ($r=0;$r<$size;$r++) foreach ($g[$r] as $v) if ($v===1) $dark++;
        $pct   = $dark * 100.0 / ($size * $size);
        $prev5 = (int)(floor($pct/5)*5);
        $next5 = $prev5 + 5;
        $p    += (int)(min(abs($prev5-50), abs($next5-50)) / 5) * 10;

        return $p;
    }
}
