<?php
declare(strict_types=1);

namespace Ilmu\Infra\Files;

use ZipArchive;

/** Reads a document's own created/modified date (PDF or Office metadata). */
final class DocumentDates
{
    public static function extract(string $path, string $fileName): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
        try {
            if ($ext === 'pdf') {
                return self::pdfDate($path);
            }
            if (in_array($ext, ['docx', 'pptx', 'xlsx'], true)) {
                return self::officeDate($path);
            }
        } catch (\Throwable) {
            return null;
        }
        return null;
    }

    /** Find a real date written in the document text (weekday + month + day, d/m/Y, etc.). */
    public static function fromText(string $text, ?string $fallbackYear = null): ?string
    {
        $year = $fallbackYear !== null && preg_match('/^\d{4}$/', $fallbackYear) ? (int) $fallbackYear : (int) date('Y');
        $months = [
            'jan' => 1, 'january' => 1, 'feb' => 2, 'february' => 2, 'mar' => 3, 'march' => 3,
            'apr' => 4, 'april' => 4, 'may' => 5, 'jun' => 6, 'june' => 6, 'jul' => 7, 'july' => 7,
            'aug' => 8, 'august' => 8, 'sep' => 9, 'sept' => 9, 'september' => 9, 'oct' => 10, 'october' => 10,
            'nov' => 11, 'november' => 11, 'dec' => 12, 'december' => 12,
        ];
        // Monday December 7 / Monday, 7 December 2026 / Mon Dec 7 2026
        if (preg_match('/\b(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*[,\s]+(?:([a-z]+)\.?\s+(\d{1,2})(?:,?\s+(\d{4}))?|(\d{1,2})[\s-]+([a-z]+)\.?(?:,?\s+(\d{4}))?)/i', $text, $m)) {
            $monthName = $m[1] !== '' ? strtolower($m[1]) : strtolower((string) ($m[5] ?? ''));
            $day = $m[1] !== '' ? (int) $m[2] : (int) ($m[4] ?? 0);
            $y = $m[1] !== '' ? (int) ($m[3] ?: $year) : (int) (($m[6] ?? '') ?: $year);
            if (isset($months[$monthName])) {
                $mo = $months[$monthName];
                if (checkdate($mo, $day, $y)) {
                    return sprintf('%04d-%02d-%02d', $y, $mo, $day);
                }
            }
        }
        // December 7, 2026
        if (preg_match('/\b([a-z]+)\.?\s+(\d{1,2}),?\s+(\d{4})\b/i', $text, $m)) {
            $monthName = strtolower($m[1]);
            if (isset($months[$monthName]) && checkdate($months[$monthName], (int) $m[2], (int) $m[3])) {
                return sprintf('%04d-%02d-%02d', (int) $m[3], $months[$monthName], (int) $m[2]);
            }
        }
        // 07/12/2026 (day/month/year) or 2026-12-07
        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return $m[1] . '-' . $m[2] . '-' . $m[3];
            }
        }
        if (preg_match('/\b(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})\b/', $text, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }
        return null;
    }

    private static function pdfDate(string $path): ?string
    {
        try {
            $parser = new \Smalot\PdfParser\Parser();
            $details = $parser->parseFile($path)->getDetails();
        } catch (\Throwable) {
            return null;
        }
        foreach (['CreationDate', 'ModDate', 'creationdate', 'moddate'] as $key) {
            if (!empty($details[$key]) && is_string($details[$key])) {
                $date = self::parseDate($details[$key]);
                if ($date !== null) {
                    return $date;
                }
            }
        }
        return null;
    }

    private static function officeDate(string $path): ?string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        try {
            $index = $zip->locateName('docProps/core.xml');
            if ($index === false) {
                return null;
            }
            $stat = $zip->statIndex($index);
            if ((int) ($stat['size'] ?? 0) > 1024 * 1024) {
                return null;
            }
            $xml = (string) $zip->getFromIndex($index);
            if (preg_match('/<dcterms:(created|modified)[^>]*>([^<]+)</i', $xml, $m)) {
                return self::parseDate(html_entity_decode($m[2], ENT_QUOTES | ENT_XML1, 'UTF-8'));
            }
        } finally {
            $zip->close();
        }
        return null;
    }

    private static function parseDate(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/D:(\d{4})(\d{2})(\d{2})/', $value, $m)) {
            $y = (int) $m[1]; $mo = (int) $m[2]; $d = (int) $m[3];
            if (checkdate($mo, $d, $y) && $y >= 2000 && $y <= 2100) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        $y = (int) date('Y', $ts);
        return $y >= 2000 && $y <= 2100 ? date('Y-m-d', $ts) : null;
    }
}
