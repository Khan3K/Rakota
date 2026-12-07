<?php
declare(strict_types=1);

namespace Ilmu\Infra\Files;

use ZipArchive;

/**
 * Extracts a bounded amount of text from documents for classification.
 * Never extracts to disk, never trusts nested archives, and caps sizes so a
 * malicious zip/document cannot exhaust memory.
 */
final class DocumentText
{
    private const MAX_FILE_BYTES = 15 * 1024 * 1024;
    private const MAX_ENTRY_BYTES = 3 * 1024 * 1024;
    private const MAX_ENTRIES = 500;
    private const MAX_CHARS = 8000;

    public static function extract(string $path, string $fileName, int $maxChars = 6000): string
    {
        if (!is_file($path) || (filesize($path) ?: 0) > self::MAX_FILE_BYTES) {
            return '';
        }
        $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
        $text = '';
        try {
            if ($ext === 'pdf') {
                // Prefer the full parser (handles more PDF generators), then the
                // dependency-free first-pages extractor as a fallback.
                try {
                    $parser = new \Smalot\PdfParser\Parser();
                    $text = (string) $parser->parseFile($path)->getText();
                } catch (\Throwable) {
                    $text = '';
                }
                if (trim($text) === '') {
                    $text = PdfFirstPages::extract((string) file_get_contents($path), 3);
                }
            } elseif (in_array($ext, ['docx', 'pptx', 'xlsx'], true)) {
                $text = self::fromOfficeZip($path, $ext);
            } elseif (in_array($ext, ['txt', 'md', 'csv'], true)) {
                $text = (string) file_get_contents($path, false, null, 0, $maxChars);
            } elseif ($ext === 'zip') {
                $text = self::fromZip($path);
            }
        } catch (\Throwable) {
            return '';
        }
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim(mb_substr($text, 0, $maxChars));
    }

    /**
     * Read text with a page/slide window. Used by the admin AI Lab so a PDF or
     * slide deck can start at page 3 (skipping the cover and agenda).
     *
     * @return array{text:string,pages_read:int,total_pages:?int,chars:int,kind:string,note:string,start_page:int}
     */
    public static function extractRange(string $path, string $fileName, int $startPage = 1, int $maxChars = 30000, int $maxPages = 25): array
    {
        $startPage = max(1, min(500, $startPage));
        $maxPages = max(1, min(50, $maxPages));
        $maxChars = max(1000, min(60000, $maxChars));
        $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
        $out = [
            'text' => '',
            'pages_read' => 0,
            'total_pages' => null,
            'chars' => 0,
            'kind' => $ext !== '' ? $ext : 'file',
            'note' => '',
            'start_page' => $startPage,
        ];
        if (!is_file($path) || (filesize($path) ?: 0) > self::MAX_FILE_BYTES) {
            $out['note'] = 'The file is empty or larger than 15 MB.';
            return $out;
        }
        try {
            if ($ext === 'pdf') {
                $out = self::fromPdf($path, $out, $startPage, $maxPages);
            } elseif ($ext === 'pptx') {
                $out = self::fromPptx($path, $out, $startPage, $maxPages);
            } else {
                $text = self::extract($path, $fileName, $maxChars);
                $out['text'] = $text;
                $out['pages_read'] = 0;
                $out['start_page'] = 1;
                $out['note'] = in_array($ext, ['docx', 'xlsx', 'csv', 'txt', 'md', 'zip'], true)
                    ? 'This file has no page numbers, so Rakota read all of its text.'
                    : '';
            }
        } catch (\Throwable) {
            $out['note'] = 'Rakota could not read this file.';
            return $out;
        }
        $text = (string) ($out['text'] ?? '');
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{4,}/u', "\n\n\n", $text) ?? $text;
        $out['text'] = trim(mb_substr($text, 0, $maxChars));
        $out['chars'] = mb_strlen($out['text']);
        return $out;
    }

    /** @param array<string,mixed> $out
     *  @return array<string,mixed>
     */
    private static function fromPdf(string $path, array $out, int $startPage, int $maxPages): array
    {
        $text = '';
        $read = 0;
        $total = null;
        try {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($path);
            $pages = $pdf->getPages();
            $total = count($pages);
            $slice = array_slice($pages, $startPage - 1, $maxPages);
            $read = count($slice);
            $parts = [];
            foreach ($slice as $page) {
                $part = trim((string) $page->getText());
                if ($part !== '') {
                    $parts[] = $part;
                }
            }
            $text = implode("\n\n", $parts);
        } catch (\Throwable) {
            $text = '';
        }
        if (trim($text) === '') {
            $text = PdfFirstPages::extractRange((string) file_get_contents($path), $startPage, $maxPages);
            $read = $read > 0 ? $read : ($text !== '' ? 1 : 0);
            $out['note'] = 'Used Rakota\'s built-in PDF reader.';
        }
        if (trim($text) === '') {
            $out['note'] = 'This PDF has no selectable text. It may be a scan, so text AI cannot read it.';
        }
        $out['text'] = $text;
        $out['pages_read'] = $read;
        $out['total_pages'] = $total;
        return $out;
    }

    /** @param array<string,mixed> $out
     *  @return array<string,mixed>
     */
    private static function fromPptx(string $path, array $out, int $startPage, int $maxPages): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $out['note'] = 'Rakota could not open this slide deck.';
            return $out;
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                $out['note'] = 'This slide deck has too many parts to read safely.';
                return $out;
            }
            $slides = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $m)) {
                    $slides[(int) $m[1]] = $name;
                }
            }
            ksort($slides);
            $total = count($slides);
            $slice = array_slice($slides, $startPage - 1, $maxPages, true);
            $parts = [];
            foreach ($slice as $name) {
                $part = trim(self::entryText($zip, $name));
                if ($part !== '') {
                    $parts[] = $part;
                }
            }
            $out['text'] = implode("\n\n", $parts);
            $out['pages_read'] = count($slice);
            $out['total_pages'] = $total;
            $out['note'] = 'Read slides ' . $startPage . ' to ' . ($startPage + max(0, count($slice) - 1)) . '.';
            return $out;
        } finally {
            $zip->close();
        }
    }

    private static function fromOfficeZip(string $path, string $ext): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return '';
            }
            $parts = [];
            if ($ext === 'docx') {
                $parts[] = self::entryText($zip, 'word/document.xml');
            } elseif ($ext === 'pptx') {
                for ($i = 1; $i <= 3; $i++) {
                    $parts[] = self::entryText($zip, 'ppt/slides/slide' . $i . '.xml');
                }
            } else {
                $parts[] = self::entryText($zip, 'xl/sharedStrings.xml');
                $parts[] = self::entryText($zip, 'xl/worksheets/sheet1.xml');
            }
            return self::xmlToText(implode("\n", array_filter($parts)));
        } finally {
            $zip->close();
        }
    }

    private static function fromZip(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return '';
            }
            $names = [];
            // Safety: never decompress inner files. A ZIP can contain a bomb or
            // unsafe executable; we only read entry names and their metadata.
            for ($i = 0; $i < $zip->numFiles && $i < 120; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($name === '') {
                    continue;
                }
                $stat = $zip->statIndex($i) ?: [];
                $size = (int) ($stat['size'] ?? 0);
                $names[] = $name . ($size > 0 ? ' (' . $size . ' bytes)' : '');
            }
            return trim(implode("\n", $names));
        } finally {
            $zip->close();
        }
    }

    private static function entryText(ZipArchive $zip, string $name): string
    {
        $index = $zip->locateName($name);
        if ($index === false) {
            return '';
        }
        $stat = $zip->statIndex($index);
        $size = (int) ($stat['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_ENTRY_BYTES) {
            return '';
        }
        $body = $zip->getFromIndex($index);
        return is_string($body) ? self::xmlToText($body) : '';
    }

    private static function xmlToText(string $xml): string
    {
        $xml = preg_replace('#</(w:p|a:p|w:tr|row)>#i', "\n", $xml) ?? $xml;
        $text = strip_tags($xml);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        return mb_substr($text, 0, self::MAX_CHARS);
    }
}
