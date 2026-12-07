<?php
declare(strict_types=1);

namespace Ilmu\Infra\Pdf;

require_once __DIR__ . '/../../../vendor/setasign/fpdf/fpdf.php';
require_once __DIR__ . '/bookmark.php';

final class PdfDocument extends \PDF_Bookmark
{
}

final class PdfBuilder
{
    /**
     * @param array{name:string,code:?string} $subject
     * @param array<int,array{path:string,taken_local:?string,week:?int,date:string,title?:?string}> $photos
     * @param array{include_titles?:bool,range_label?:string,include_contents?:bool} $options
     */
    public function build(array $subject, array $photos, array $options, string $outPath): bool
    {
        $pdf = new PdfDocument('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetTitle($this->latin($subject['name'] . ($subject['code'] ? ' (' . $subject['code'] . ')' : '')));
        $pdf->SetAuthor('Rakota');
        $pdf->SetMargins(16, 16, 16);

        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 22);
        $pdf->SetTextColor(24, 32, 43);
        $pdf->MultiCell(0, 10, $this->latin($subject['name']), 0, 'L');
        if ($subject['code']) {
            $pdf->SetFont('Helvetica', '', 13);
            $pdf->SetTextColor(70, 81, 98);
            $pdf->Cell(0, 8, $this->latin($subject['code']), 0, 1);
        }
        $pdf->Ln(6);
        $pdf->SetDrawColor(213, 218, 225);
        $pdf->Line(16, $pdf->GetY(), 194, $pdf->GetY());
        $pdf->Ln(8);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->SetTextColor(70, 81, 98);
        $dates = array_values(array_filter(array_map(fn ($p) => $p['date'] ?? null, $photos)));
        $range = $dates !== [] ? min($dates) . ' – ' . max($dates) : 'No dated photos';
        $pdf->MultiCell(0, 6, $this->latin('Date range: ' . $range), 0, 'L');
        $pdf->MultiCell(0, 6, $this->latin('Photos: ' . count($photos)), 0, 'L');
        $pdf->MultiCell(0, 6, $this->latin('Exported: ' . date('j M Y, H:i')), 0, 'L');
        if (!empty($options['range_label'])) {
            $pdf->MultiCell(0, 6, $this->latin('Revision pack: ' . $options['range_label']), 0, 'L');
        }
        $pdf->Ln(10);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(91, 102, 118);
        $pdf->MultiCell(0, 5, $this->latin('Compressed copies exported from Rakota. Check each photo against the original on your phone.'), 0, 'L');

        // Optional contents page. Single-folder PDFs start photos on page 2.
        $includeContents = !array_key_exists('include_contents', $options) || !empty($options['include_contents']);
        if ($includeContents) {
            $pdf->AddPage();
            $pdf->SetFont('Helvetica', 'B', 16);
            $pdf->SetTextColor(24, 32, 43);
            $pdf->Cell(0, 8, 'Contents', 0, 1);
            $pdf->Ln(2);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->SetTextColor(70, 81, 98);
            $pdf->Bookmark('Contents', false, 0);
            $entries = [];
            $page = 3;
            foreach ($photos as $p) {
                $week = $p['week'] !== null ? 'Week ' . str_pad((string) $p['week'], 2, '0', STR_PAD_LEFT) : 'No week';
                $date = $p['date'] ?? '';
                $key = $week . '|' . $date;
                if (!isset($entries[$key])) {
                    $entries[$key] = ['week' => $week, 'date' => $date, 'pages' => []];
                }
                $entries[$key]['pages'][] = $page;
                $page++;
            }
            foreach ($entries as $entry) {
                $pdf->SetFont('Helvetica', 'B', 10);
                $pdf->Cell(0, 6, $this->latin($entry['week']), 0, 1);
                $pdf->SetFont('Helvetica', '', 10);
                $first = min($entry['pages']);
                $last = max($entry['pages']);
                $pagesText = $first === $last ? (string) $first : $first . '–' . $last;
                $pdf->Cell(0, 5, $this->latin('  ' . $entry['date'] . '   page ' . $pagesText), 0, 1);
            }
        }

        foreach ($photos as $index => $p) {
            $pdf->AddPage();
            $week = $p['week'] !== null ? 'Week ' . str_pad((string) $p['week'], 2, '0', STR_PAD_LEFT) : 'No week';
            $pdf->Bookmark($this->latin($week . ' · ' . ($p['date'] ?? '') . ' · photo ' . ($index + 1)), false, 0);
            if (empty($p['bytes']) && !is_file($p['path'])) {
                continue;
            }
            $tmp = $this->jpegForPdf($p['path'], $p['bytes'] ?? null);
            if ($tmp === null) {
                $tmp = $this->placeholderJpeg('Preview unavailable');
                if ($tmp === null) {
                    continue;
                }
            }
            $info = @getimagesize($tmp);
            $maxW = 178.0;
            $maxH = 236.0;
            $w = 160.0;
            $h = 120.0;
            if ($info !== false) {
                $w = (float) $info[0];
                $h = (float) $info[1];
                $scale = min($maxW / max(1, $w), $maxH / max(1, $h));
                $w *= $scale;
                $h *= $scale;
            }
            $x = 16 + (178 - $w) / 2;
            $pdf->Image($tmp, $x, 18, $w, $h, 'JPEG');
            @unlink($tmp);
            $pdf->SetY(18 + $h + 5);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->SetTextColor(24, 32, 43);
            $caption = trim(($p['taken_local'] ?? 'No reliable time') . ' · ' . $week);
            $pdf->Cell(0, 5, $this->latin($caption), 0, 1);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(91, 102, 118);
            if (!empty($options['include_titles']) && !empty($p['title'])) {
                $pdf->MultiCell(0, 4.5, $this->latin((string) $p['title']), 0, 'L');
            }
            $pdf->Cell(0, 4.5, $this->latin($subject['name'] . ($subject['code'] ? ' (' . $subject['code'] . ')' : '')), 0, 1);
        }

        try {
            $pdf->Output('F', $outPath);
        } catch (\Throwable) {
            return false;
        }
        return is_file($outPath) && filesize($outPath) > 0;
    }

    /**
     * @param array<int,array{name:string,code:?string,photos:array<int,array{path:string,taken_local:?string,week:?int,date:string,title?:?string}>}> $sections
     */
    public function buildCombined(array $sections, array $options, string $outPath): bool
    {
        $pdf = new PdfDocument('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetTitle('Rakota revision pack');
        $pdf->SetAuthor('Rakota');
        $pdf->SetMargins(16, 16, 16);
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 22);
        $pdf->SetTextColor(24, 32, 43);
        $pdf->Cell(0, 10, 'Revision pack', 0, 1);
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->SetTextColor(70, 81, 98);
        if (!empty($options['range_label'])) {
            $pdf->Cell(0, 7, $this->latin((string) $options['range_label']), 0, 1);
        }
        $pdf->Cell(0, 7, $this->latin('Exported: ' . date('j M Y, H:i')), 0, 1);
        $pdf->Ln(4);

        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->SetTextColor(24, 32, 43);
        $pdf->Cell(0, 8, 'Contents', 0, 1);
        $pdf->Bookmark('Contents', false, 0);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(70, 81, 98);
        $page = 3;
        foreach ($sections as $section) {
            $pdf->Cell(0, 6, $this->latin($section['name'] . ($section['code'] ? ' (' . $section['code'] . ')' : '') . '  — page ' . $page), 0, 1);
            $page += 1 + count($section['photos']);
        }

        foreach ($sections as $section) {
            $pdf->AddPage();
            $pdf->Bookmark($this->latin($section['name']), false, 0);
            $pdf->SetFont('Helvetica', 'B', 18);
            $pdf->SetTextColor(24, 32, 43);
            $pdf->Cell(0, 9, $this->latin($section['name']), 0, 1);
            if ($section['code']) {
                $pdf->SetFont('Helvetica', '', 11);
                $pdf->SetTextColor(70, 81, 98);
                $pdf->Cell(0, 6, $this->latin($section['code']), 0, 1);
            }
            foreach ($section['photos'] as $index => $p) {
                $pdf->AddPage();
                $week = $p['week'] !== null ? 'Week ' . str_pad((string) $p['week'], 2, '0', STR_PAD_LEFT) : 'No week';
                $pdf->Bookmark($this->latin($week . ' · ' . ($p['date'] ?? '') . ' · photo ' . ($index + 1)), false, 1);
                if (!is_file($p['path'])) {
                    continue;
                }
                $tmp = $this->jpegForPdf($p['path']);
                if ($tmp === null) {
                    $tmp = $this->placeholderJpeg('Preview unavailable');
                    if ($tmp === null) {
                        continue;
                    }
                }
                $info = @getimagesize($tmp);
                $maxW = 178.0;
                $maxH = 236.0;
                $w = 160.0;
                $h = 120.0;
                if ($info !== false) {
                    $w = (float) $info[0];
                    $h = (float) $info[1];
                    $scale = min($maxW / max(1, $w), $maxH / max(1, $h));
                    $w *= $scale;
                    $h *= $scale;
                }
                $x = 16 + (178 - $w) / 2;
                $pdf->Image($tmp, $x, 18, $w, $h, 'JPEG');
                @unlink($tmp);
                $pdf->SetY(18 + $h + 5);
                $pdf->SetFont('Helvetica', 'B', 10);
                $pdf->SetTextColor(24, 32, 43);
                $pdf->Cell(0, 5, $this->latin(($p['taken_local'] ?? 'No reliable time') . ' · ' . $week), 0, 1);
                $pdf->SetFont('Helvetica', '', 9);
                $pdf->SetTextColor(91, 102, 118);
                if (!empty($options['include_titles']) && !empty($p['title'])) {
                    $pdf->MultiCell(0, 4.5, $this->latin((string) $p['title']), 0, 'L');
                }
            }
        }
        try {
            $pdf->Output('F', $outPath);
        } catch (\Throwable) {
            return false;
        }
        return is_file($outPath) && filesize($outPath) > 0;
    }

    private function jpegForPdf(string $path, ?string $bytes = null): ?string
    {
        $data = $bytes;
        if ($data === null && is_file($path)) {
            $data = (string) file_get_contents($path);
        }
        if ($data === null || $data === '') {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'ilmu-pdf');
        if ($tmp === false) {
            return null;
        }
        if (class_exists(\Imagick::class)) {
            try {
                $im = new \Imagick();
                $im->readImageBlob($data);
                $im->autoOrient();
                $im->thumbnailImage(1400, 1400, true);
                $im->setImageFormat('jpeg');
                $im->setImageCompressionQuality(82);
                $im->writeImage($tmp);
                $im->clear();
                return $tmp;
            } catch (\Throwable) {
            }
        }
        $img = @imagecreatefromstring($data);
        if ($img === false) {
            @unlink($tmp);
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, 1400 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $canvas = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($canvas, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        imagejpeg($canvas, $tmp, 82);
        imagedestroy($canvas);
        return $tmp;
    }

    private function placeholderJpeg(string $text): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'ilmu-pdf');
        if ($tmp === false) {
            return null;
        }
        $img = imagecreatetruecolor(1200, 800);
        $bg = imagecolorallocate($img, 244, 246, 249);
        imagefill($img, 0, 0, $bg);
        $fg = imagecolorallocate($img, 70, 81, 98);
        $font = 5;
        $tw = imagefontwidth($font) * strlen($text);
        imagestring($img, $font, (int) ((1200 - $tw) / 2), 380, $text, $fg);
        imagejpeg($img, $tmp, 85);
        imagedestroy($img);
        return $tmp;
    }

    private function latin(string $text): string
    {
        $out = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '', $text) : $out;
    }
}
