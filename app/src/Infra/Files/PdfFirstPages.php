<?php
declare(strict_types=1);

namespace Ilmu\Infra\Files;

/**
 * Extracts text from the first pages of a PDF WITHOUT external libraries.
 * Handles the common cases: FlateDecode streams with Tj/TJ text operators
 * (what most generators produce). Best-effort: returns whatever it finds.
 */
final class PdfFirstPages
{
    /**
     * @return string concatenated text of the first N pages (best-effort)
     */
    public static function extract(string $bytes, int $pages = 3): string
    {
        return self::extractRange($bytes, 1, $pages);
    }

    /**
     * Best-effort text from a page window. PDF streams do not always map 1:1
     * to pages, so this is a fallback for PDFs the full parser cannot read.
     */
    public static function extractRange(string $bytes, int $startPage = 1, int $maxPages = 25): string
    {
        if (!str_starts_with($bytes, '%PDF')) {
            return '';
        }
        $startPage = max(1, $startPage);
        $maxPages = max(1, min(50, $maxPages));
        preg_match_all('/stream\r?\n(.*?)endstream/s', $bytes, $streams);
        $out = [];
        foreach ($streams[1] as $raw) {
            $data = $raw;
            // try FlateDecode
            $inflated = @gzinflate($raw);
            if ($inflated !== false && (str_contains($inflated, 'Tj') || str_contains($inflated, 'TJ'))) {
                $data = $inflated;
            }
            $text = self::decodeTextOps($data);
            if ($text !== '') {
                $out[] = $text;
            }
            // A few streams per page; stop once this window is comfortably full.
            if (count($out) >= ($startPage + $maxPages) * 3) {
                break;
            }
        }
        return implode("\n", array_slice($out, $startPage - 1, $maxPages));
    }

    private static function decodeTextOps(string $data): string
    {
        // (text) Tj  and  [(a) -120 (b)] TJ
        preg_match_all('/\((?:[^()\\]|\\.)*\)\s*Tj|\[([^\]]*)\]\s*TJ/', $data, $ops);
        $parts = [];
        foreach ($ops[0] as $op) {
            preg_match_all('/\((?:[^()\\]|\\.)*\)/', $op, $strs);
            foreach ($strs[0] as $sx) {
                $val = substr($sx, 1, -1);
                $val = str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $val);
                $parts[] = $val;
            }
        }
        return implode(' ', $parts);
    }
}
