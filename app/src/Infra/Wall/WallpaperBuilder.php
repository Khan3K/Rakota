<?php
declare(strict_types=1);

namespace Ilmu\Infra\Wall;

/**
 * Generates 4K phone wallpapers (2160x3840) from the user's real timetable.
 * Multiple visual styles; subject colors match the app palette.
 */
final class WallpaperBuilder
{
    public const W = 2160;
    public const H = 3840;

    private const PALETTE = [
        [47, 99, 171],   // blue
        [192, 94, 42],   // orange
        [33, 133, 92],   // green
        [124, 85, 169],  // purple
        [150, 112, 10],  // gold
        [15, 127, 146],  // teal
        [178, 63, 98],   // rose
        [95, 107, 124],  // slate
    ];

    /**
     * @param array<int,array{subject:string,weekday:int,start_min:int,end_min:int,room?:string,color_idx:int}> $slots
     * @return array{bytes:string,w:int,h:int}
     */
    public function build(array $slots, string $style, string $title, string $sub): array
    {
        $img = imagecreatetruecolor(self::W, self::H);
        $bg = [12, 16, 24];
        $this->fillBg($img, $style, $bg);
        $this->drawHeader($img, $title, $sub, $style);
        $this->drawGrid($img, $slots, $style);
        $this->drawFooter($img, $style);
        ob_start();
        imagejpeg($img, null, 92);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);
        return ['bytes' => $bytes, 'w' => self::W, 'h' => self::H];
    }

    private function fillBg($img, string $style, array $bg): void
    {
        [$r, $g, $b] = $bg;
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
        switch ($style) {
            case 'aurora':
                $this->auroraBg($img);
                break;
            case 'mesh':
                $this->meshBg($img);
                break;
            case 'minimal':
                // plain dark with a subtle vignette
                $this->vignette($img);
                break;
            case 'grid':
                $this->gridBg($img);
                break;
        }
    }

    private function auroraBg($img): void
    {
        $cols = [[47, 99, 171], [124, 85, 169], [15, 127, 146]];
        for ($i = 0; $i < 3; $i++) {
            $c = $cols[$i];
            $alpha = 0.14;
            $this->glow($img, (int) (self::W * (0.25 + 0.25 * $i)), (int) (self::H * (0.2 + 0.3 * $i)), 1400, $c, $alpha);
        }
    }

    private function meshBg($img): void
    {
        for ($i = 0; $i < 5; $i++) {
            $c = self::PALETTE[$i % 8];
            $this->glow($img, random_int(200, self::W - 200), random_int(400, self::H - 400), 1100, $c, 0.10);
        }
    }

    private function gridBg($img): void
    {
        $line = imagecolorallocate($img, 38, 48, 66);
        $minor = imagecolorallocate($img, 28, 36, 50);
        for ($x = 0; $x <= self::W; $x += 120) {
            imageline($img, $x, 0, $x, self::H, $x % 600 === 0 ? $line : $minor);
        }
        for ($y = 0; $y <= self::H; $y += 120) {
            imageline($img, 0, $y, self::W, $y, $y % 600 === 0 ? $line : $minor);
        }
    }

    private function vignette($img): void
    {
        $this->glow($img, (int) (self::W / 2), (int) (self::H / 2), 2400, [30, 40, 60], 0.12);
    }

    private function drawHeader($img, string $title, string $sub, string $style): void
    {
        $white = imagecolorallocate($img, 255, 255, 255);
        $muted = imagecolorallocate($img, 150, 160, 178);
        // big title (rough letter-spacing via chunks)
        $font = 5; // built-in; large sizes drawn manually below
        $this->bigText($img, strtoupper(mb_substr($title, 0, 18)), 160, 420, 66, $white);
        $this->bigText($img, mb_substr($sub, 0, 30), 160, 560, 34, $muted);
        // accent line
        $accent = imagecolorallocate($img, ...self::PALETTE[0]);
        imagefilledrectangle($img, 160, 380, 160 + 240, 392, $accent);
    }

    private function drawGrid($img, array $slots, string $style): void
    {
        if ($slots === []) {
            $muted = imagecolorallocate($img, 150, 160, 178);
            $this->bigText($img, 'No classes yet', 160, 1200, 40, $muted);
            return;
        }
        $days = [1 => 'MON', 2 => 'TUE', 3 => 'WED', 4 => 'THU', 5 => 'FRI', 6 => 'SAT', 7 => 'SUN'];
        $gridX = 160;
        $gridY = 800;
        $gridW = self::W - 320;
        $gridH = 2500;
        $dayW = (int) ($gridW / 5); // weekdays only (SAT/SUN omitted for phone wallpaper clarity)
        $white = imagecolorallocate($img, 235, 240, 248);
        $line = imagecolorallocate($img, 50, 62, 84);

        // day labels
        foreach ($days as $d => $label) {
            if ($d > 5) break;
            $x = $gridX + ($d - 1) * $dayW + (int) ($dayW / 2);
            $this->bigText($img, $label, (int) ($x - 40), $gridY - 70, 30, $white);
        }
        // hour labels (8:00-18:00)
        for ($h = 8; $h <= 18; $h += 2) {
            $y = $gridY + (int) (($h - 8) / 10 * $gridH);
            $this->bigText($img, sprintf('%02d', $h), $gridX - 90, $y + 8, 22, $line);
            imageline($img, $gridX, $y, $gridX + $gridW, $y, $line);
        }
        // slots
        foreach ($slots as $s) {
            $d = (int) $s['weekday'];
            if ($d > 5) continue;
            $x = $gridX + ($d - 1) * $dayW + 14;
            $w = $dayW - 28;
            $y1 = $gridY + (int) ((($s['start_min'] / 60) - 8) / 10 * $gridH);
            $y2 = $gridY + (int) ((($s['end_min'] / 60) - 8) / 10 * $gridH);
            $y1 = max($y1, $gridY);
            $y2 = min($y2, $gridY + $gridH);
            if ($y2 <= $y1) continue;
            $c = self::PALETTE[((int) $s['color_idx']) % 8];
            $this->roundedRect($img, $x, $y1, $x + $w, $y2, 28, $c, 0.85);
            // subject label (wrapped, white)
            $name = mb_substr((string) $s['subject'], 0, 14);
            $room = trim(mb_substr((string) ($s['room'] ?? ''), 0, 16));
            $hhmm = sprintf('%02d:%02d', intdiv((int) $s['start_min'], 60), (int) $s['start_min'] % 60);
            if ($y2 - $y1 > 150) {
                $timeLine = $hhmm . ($room !== '' ? '  ·  ' . $room : '');
                $this->bigText($img, $timeLine, $x + 18, (int) ($y1 + 24), 22, $white);
                $this->bigTextWrapped($img, $name, $x + 18, (int) ($y1 + 70), (int) ($w - 36), 24, 2, $white);
                if ($room !== '') {
                    $this->bigText($img, 'ROOM ' . $room, $x + 18, (int) ($y2 - 44), 20, $white);
                }
            } else {
                $label = $hhmm . ' ' . $name . ($room !== '' ? ' · ' . $room : '');
                $this->bigText($img, $label, $x + 16, (int) ($y1 + 14), 20, $white);
            }
        }
    }

    private function drawFooter($img, string $style): void
    {
        $muted = imagecolorallocate($img, 110, 120, 140);
        $this->bigText($img, 'MY WEEK', 160, self::H - 220, 26, $muted);
        $this->bigText($img, 'made with Rakota', self::W - 560, self::H - 220, 22, $muted);
    }

    /** soft radial glow using layered transparent ellipses */
    private function glow($img, int $cx, int $cy, int $r, array $rgb, float $alpha): void
    {
        $layers = 18;
        for ($i = $layers; $i >= 1; $i--) {
            $rr = (int) ($r * $i / $layers);
            $a = (int) (127 * $alpha * ($layers - $i + 1) / $layers);
            $a = max(0, min(127, $a));
            $col = imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], 127 - $a);
            imagefilledellipse($img, $cx, $cy, $rr * 2, $rr * 2, $col);
        }
    }

    /** rounded rectangle with alpha */
    private function roundedRect($img, int $x1, int $y1, int $x2, int $y2, int $r, array $rgb, float $alpha): void
    {
        $a = (int) ((1 - $alpha) * 127);
        $col = imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $a);
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $col);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $col);
        imagefilledellipse($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $col);
        imagefilledellipse($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $col);
        imagefilledellipse($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $col);
        imagefilledellipse($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $col);
    }

    /** draw large text from built-in font scaled up (crisp blocky render) */
    private function bigText($img, string $text, int $x, int $y, int $size, int $color): void
    {
        // built-in font is 5 (15px wide). Scale by nearest-neighbor copy.
        $tmp = imagecreatetruecolor((strlen($text) + 1) * 9 + 4, 18);
        $bg = imagecolorallocate($tmp, 0, 0, 0);
        imagecolortransparent($tmp, $bg);
        imagestring($tmp, 5, 2, 2, $text, imagecolorallocate($tmp, 255, 255, 255));
        $scale = max(1, (int) round($size / 15));
        $w = imagesx($tmp) * $scale;
        $h = imagesy($tmp) * $scale;
        $out = imagecreatetruecolor($w, $h);
        imagecopyresized($out, $tmp, 0, 0, 0, 0, $w, $h, imagesx($tmp), imagesy($tmp));
        imagedestroy($tmp);
        imagecolortransparent($out, imagecolorallocate($out, 0, 0, 0));
        // recolor: multiply the white text into $color
        $tr = ($color >> 16) & 0xFF; $tg = ($color >> 8) & 0xFF; $tb = $color & 0xFF;
        for ($yy = 0; $yy < $h; $yy++) {
            for ($xx = 0; $xx < $w; $xx++) {
                $px = imagecolorat($out, $xx, $yy);
                $alpha = ($px >> 24) & 0x7F;
                if ($alpha > 0) continue; // transparent
                $l = min(255, max(1, (int) (($px >> 16) & 0xFF)));
                imagesetpixel($out, $xx, $yy, imagecolorallocatealpha($out, (int) ($tr * $l / 255), (int) ($tg * $l / 255), (int) ($tb * $l / 255), 0));
            }
        }
        imagecopymerge($img, $out, $x, $y, 0, 0, $w, $h, 100);
        imagedestroy($out);
    }

    private function bigTextWrapped($img, string $text, int $x, int $y, int $maxW, int $size, int $maxLines, int $color): void
    {
        $words = explode(' ', $text);
        $lines = [];
        $cur = '';
        $cw = 9 * $size / 15; // approx char width at this size
        foreach ($words as $w) {
            if (strlen($cur . ' ' . $w) * $cw > $maxW) {
                if ($cur !== '') $lines[] = $cur;
                $cur = $w;
                if (count($lines) >= $maxLines) break;
            } else {
                $cur = $cur === '' ? $w : $cur . ' ' . $w;
            }
        }
        if ($cur !== '' && count($lines) < $maxLines) $lines[] = $cur;
        $lh = (int) ($size * 1.35);
        foreach ($lines as $i => $ln) {
            $this->bigText($img, $ln, $x, $y + $i * $lh, $size, $color);
        }
    }
}
