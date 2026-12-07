<?php
declare(strict_types=1);

namespace Ilmu\Domain\Image;

final class ImageFlags
{
    public static function dhash(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return null;
        }
        $w = 9;
        $h = 8;
        $small = imagecreatetruecolor($w, $h);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $w, $h, imagesx($img), imagesy($img));
        imagedestroy($img);
        $bits = '';
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w - 1; $x++) {
                $left = imagecolorat($small, $x, $y) & 0xFF;
                $right = imagecolorat($small, $x + 1, $y) & 0xFF;
                $bits .= $left > $right ? '1' : '0';
            }
        }
        imagedestroy($small);
        $hex = '';
        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex(bindec($nibble));
        }
        return $hex;
    }

    public static function hamming(string $a, string $b): int
    {
        if (strlen($a) !== strlen($b)) {
            return 999;
        }
        $dist = 0;
        for ($i = 0; $i < strlen($a); $i++) {
            $x = hexdec($a[$i]) ^ hexdec($b[$i]);
            $dist += (int) (($x & 1) + (($x >> 1) & 1) + (($x >> 2) & 1) + (($x >> 3) & 1));
        }
        return $dist;
    }

    /**
     * Cheap content signal for photos with no OCR text. Real personal photos
     * (people, food, outdoors) have much warmer/skin-like or greener pixels
     * than slides, whiteboards and documents.
     *
     * @return array{skin:float,green:float,sat:float}
     */
    public static function personalSignal(string $bytes): array
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return ['skin' => 0.0, 'green' => 0.0, 'sat' => 0.0];
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, 96 / max(1, max($w, $h)));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $small = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $n = 0;
        $skin = 0.0;
        $green = 0.0;
        $sat = 0.0;
        for ($y = 0; $y < $nh; $y++) {
            for ($x = 0; $x < $nw; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                $r = ($rgb >> 16) & 255;
                $g = ($rgb >> 8) & 255;
                $b = $rgb & 255;
                $max = max($r, $g, $b);
                $min = min($r, $g, $b);
                $sat += $max > 0 ? ($max - $min) / $max : 0.0;
                if ($r > 95 && $g > 40 && $b > 20 && ($max - $min) > 15 && $r > $g && $g > $b && ($r - $g) > 15) {
                    $skin++;
                }
                if ($g > $r + 8 && $g > $b + 8) {
                    $green++;
                }
                $n++;
            }
        }
        imagedestroy($small);
        if ($n === 0) {
            return ['skin' => 0.0, 'green' => 0.0, 'sat' => 0.0];
        }
        return ['skin' => $skin / $n, 'green' => $green / $n, 'sat' => $sat / $n];
    }

    public static function blurScore(string $bytes): ?float
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, 256 / max($w, $h));
        $nw = max(3, (int) round($w * $scale));
        $nh = max(3, (int) round($h * $scale));
        $small = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $gray = [];
        for ($y = 0; $y < $nh; $y++) {
            for ($x = 0; $x < $nw; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                $gray[$y][$x] = (($rgb >> 16) & 255) * 0.299 + (($rgb >> 8) & 255) * 0.587 + ($rgb & 255) * 0.114;
            }
        }
        imagedestroy($small);
        $values = [];
        for ($y = 1; $y < $nh - 1; $y++) {
            for ($x = 1; $x < $nw - 1; $x++) {
                $lap = 4 * $gray[$y][$x] - $gray[$y - 1][$x] - $gray[$y + 1][$x] - $gray[$y][$x - 1] - $gray[$y][$x + 1];
                $values[] = $lap;
            }
        }
        if ($values === []) {
            return 0.0;
        }
        $mean = array_sum($values) / count($values);
        $var = 0.0;
        foreach ($values as $v) {
            $var += ($v - $mean) ** 2;
        }
        return round($var / count($values), 2);
    }
}
