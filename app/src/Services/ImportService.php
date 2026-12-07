<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Domain\Sort\TimeUtil;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Ilmu\AiException;

final class ImportService
{
    public function __construct(
        private readonly Repo $repo,
        private readonly TimetableService $timetable,
        private readonly AiService $ai
    ) {
    }

    /**
     * Deterministic pasted-text parser. It is deliberately conservative:
     * it only accepts lines it can read with a day and a time range.
     *
     * @return array{rows:array<int,array<string,mixed>>,warnings:string[],extracted:int}
     */
    public function parseText(string $text): array
    {
        $dayMap = [
            'mon' => 1, 'monday' => 1, 'isnin' => 1, 'isn' => 1, '星期一' => 1, '周一' => 1,
            'tue' => 2, 'tuesday' => 2, 'tues' => 2, 'selasa' => 2, '星期二' => 2, '周二' => 2,
            'wed' => 3, 'wednesday' => 3, 'rabu' => 3, '星期三' => 3, '周三' => 3,
            'thu' => 4, 'thursday' => 4, 'thur' => 4, 'khamis' => 4, '星期四' => 4, '周四' => 4,
            'fri' => 5, 'friday' => 5, 'jumaat' => 5, '星期五' => 5, '周五' => 5,
            'sat' => 6, 'saturday' => 6, 'sabtu' => 6, '星期六' => 6, '周六' => 6,
            'sun' => 7, 'sunday' => 7, 'ahad' => 7, '星期日' => 7, '星期天' => 7, '周日' => 7,
        ];
        $rows = [];
        $warnings = [];
        $extracted = 0;
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $lineNo => $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || mb_strlen($line) > 500) {
                continue;
            }
            $lower = mb_strtolower($line, 'UTF-8');
            if (preg_match('/^(no|bil|week|minggu|time|masa|day|hari|subject|subjek|course|kod)\b/u', $lower)) {
                continue;
            }
            $weekday = null;
            foreach ($dayMap as $token => $day) {
                if (preg_match('/(?<![a-z])' . preg_quote($token, '/') . '(?![a-z])/iu', $line)) {
                    $weekday = $day;
                    $line = preg_replace('/(?<![a-z])' . preg_quote($token, '/') . '(?![a-z])/iu', ' ', $line, 1) ?? $line;
                    break;
                }
            }
            if ($weekday === null) {
                continue;
            }
            $line = str_replace(['–', '—', '−'], '-', $line);
            // PDF extractors and OCR often split "09:00" into "09 : 00".
            $line = preg_replace('/\s*:\s*/u', ':', $line) ?? $line;
            $line = preg_replace('/(\d)\s*-\s*(\d)/u', '$1-$2', $line) ?? $line;
            // 0900-1100 -> 09:00-11:00
            $line = preg_replace('/(?<!\d)([01]\d|2[0-3])([0-5]\d)\s*-\s*([01]\d|2[0-3])([0-5]\d)(?!\d)/u', '$1:$2-$3:$4', $line) ?? $line;
            $timeFlags = [];
            $timeToken = '';
            $sh = $sm = $eh = $em = 0;
            $startAmPm = $endAmPm = '';
            // Optional minutes and AM/PM: 9-11, 9am-11am, 9.00-11.00, 9:00-11:00.
            if (preg_match('/(?<!\d)([01]?\d|2[0-3])(?:[:.](\d{2}))?\s*(am|pm)?\s*(?:-|to|until|hingga|\|)\s*([01]?\d|2[0-3])(?:[:.](\d{2}))?\s*(am|pm)?/i', $line, $m)) {
                $sh = (int) $m[1];
                $sm = (int) ($m[2] ?? 0);
                $startAmPm = strtolower((string) ($m[3] ?? ''));
                $eh = (int) $m[4];
                $em = (int) ($m[5] ?? 0);
                $endAmPm = strtolower((string) ($m[6] ?? ''));
                $timeToken = $m[0];
            } elseif (preg_match('/(?<!\d)([01]?\d|2[0-3])(?:[:.](\d{2}))?\s*(am|pm)?\s*(?:,|\||-)?\s*(?:for\s*)?(\d{1,3})\s*(hours?|hrs?|h|jam|minutes?|mins?|min)\b/i', $line, $dm)) {
                // A start time plus an explicit duration.
                $sh = (int) $dm[1];
                $sm = (int) ($dm[2] ?? 0);
                $startAmPm = strtolower((string) ($dm[3] ?? ''));
                $duration = (int) $dm[4];
                $unit = strtolower((string) $dm[5]);
                $add = (str_starts_with($unit, 'h') || $unit === 'jam') ? $duration * 60 : $duration;
                $eh = intdiv($sh * 60 + $sm + $add, 60);
                $em = ($sh * 60 + $sm + $add) % 60;
                $timeToken = $dm[0];
                $timeFlags[] = 'End time estimated from duration — check it';
            } elseif (preg_match('/(?<!\d)([01]?\d|2[0-3])[:.](\d{2})\s*(am|pm)(?![a-z])/i', $line, $sm2)) {
                // A lone start time (often a time-grid cell); assume one hour
                // rather than dropping the whole class.
                $sh = (int) $sm2[1];
                $sm = (int) $sm2[2];
                $startAmPm = strtolower((string) ($sm2[3] ?? ''));
                $eh = min(23, $sh + 1);
                $em = $eh === 23 && $sh + 1 > 23 ? 59 : $sm;
                $timeToken = $sm2[0];
                $timeFlags[] = 'End time not visible — assumed 1 hour';
            } elseif (preg_match('/(?<!\d)([01]?\d|2[0-3])[:.](\d{2})(?![.:\d])/i', $line, $sm3)) {
                $sh = (int) $sm3[1];
                $sm = (int) $sm3[2];
                $eh = min(23, $sh + 1);
                $em = $eh === 23 && $sh + 1 > 23 ? 59 : $sm;
                $timeToken = $sm3[0];
                $timeFlags[] = 'End time not visible — assumed 1 hour';
            } else {
                continue;
            }
            if ($startAmPm === 'pm' && $sh < 12) {
                $sh += 12;
            }
            if ($startAmPm === 'am' && $sh === 12) {
                $sh = 0;
            }
            if ($endAmPm === 'pm' && $eh < 12) {
                $eh += 12;
            }
            if ($endAmPm === 'am' && $eh === 12) {
                $eh = 0;
            }
            if ($startAmPm === '' && $endAmPm !== '') {
                if ($endAmPm === 'pm' && $eh < 12) {
                    $eh += 12;
                }
                if ($endAmPm === 'am' && $eh === 12) {
                    $eh = 0;
                }
            }
            if ($startAmPm === '' && $endAmPm === '' && $sh <= 7 && $eh <= 7) {
                // A row like 2.00-4.00 almost always means afternoon.
                $sh += 12;
                $eh += 12;
            }
            $startMin = $sh * 60 + $sm;
            $endMin = $eh * 60 + $em;
            if ($endMin <= $startMin) {
                if ($startMin >= 8 * 60 && $endMin + 12 * 60 > $startMin) {
                    $endMin += 12 * 60;
                    $timeFlags[] = 'End time read as PM — check it';
                } else {
                    $endMin = $startMin + 60;
                    $timeFlags[] = 'End time looked wrong — assumed 1 hour';
                }
            }
            $line = str_replace($timeToken, ' ', $line);
            $code = null;
            if (preg_match('/\b([A-Z]{2,5}\s?-?\s?\d{3,5}[A-Z]?)\b/', $line, $cm)) {
                $code = preg_replace('/\s+/', '', $cm[1]);
                $line = str_replace($cm[0], ' ', $line);
            }
            $line = preg_replace('/^\s*[|•·:;\t,\-]+\s*/u', '', $line) ?? $line;
            $line = preg_replace('/\s*[|•·:;\t,\-]+\s*$/u', '', $line) ?? $line;
            $line = preg_replace('/\s*[|•·:;\t]+\s*/u', ' ', $line) ?? $line;
            $line = trim($line);
            $room = null;
            if (preg_match('/(?:room|bilik|block|blok|lab|tutorial|lecture)\s*[:\-]?\s*([A-Za-z0-9 .\/-]{1,30})/i', $line, $rm)) {
                $room = trim($rm[1]);
                $line = trim(str_replace($rm[0], ' ', $line));
            }
            $name = trim($line);
            if ($name === '') {
                $name = $code ?? '';
            }
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > 80) {
                $name = mb_substr($name, 0, 80);
            }
            $flags = $timeFlags;
            if ($endMin <= $startMin) {
                $flags[] = 'Time looks unusual';
            }
            if ($endMin - $startMin > 240) {
                $flags[] = 'Longer than 4 hours';
            }
            $rows[] = [
                'subject_name' => $name,
                'subject_code' => $code,
                'weekday' => $weekday,
                'start' => TimeUtil::hhmm($startMin),
                'end' => TimeUtil::hhmm($endMin),
                'room' => $room,
                'source_line' => mb_substr(trim($rawLine), 0, 180),
                'confidence' => 0.82,
                'selected' => $flags === [],
                'flags' => $flags,
            ];
            $extracted++;
            if ($extracted >= 60) {
                $warnings[] = 'Only the first 60 rows were read.';
                break;
            }
        }
        // OCR often puts the day, time and subject in separate cells/lines.
        // Try a grouped pass before giving up.
        if ($rows === []) {
            $grouped = $this->parseGroupedRows($text);
            if ($grouped !== []) {
                $rows = $grouped;
                $extracted = count($rows);
                $warnings = [];
            }
        }
        // Add a readable warning for lines that looked like classes but were not parsed.
        if ($rows === []) {
            $warnings[] = 'No class rows were found. Paste one class per line, for example: Mon 09:00-11:00 Data Structures CSC2103.';
        }
        return ['rows' => $rows, 'warnings' => $warnings, 'extracted' => $extracted];
    }

    /**
     * Second-pass reader for OCR/PDF output where a class is spread over
     * several lines:
     *   Monday
     *   09:00 | 11:00 | Data Structures | CSC2103 | B203
     *
     * @return array<int,array<string,mixed>>
     */
    private function parseGroupedRows(string $text): array
    {
        $days = [
            'mon' => 1, 'monday' => 1, 'isnin' => 1, 'isn' => 1, '星期一' => 1, '周一' => 1,
            'tue' => 2, 'tuesday' => 2, 'tues' => 2, 'selasa' => 2, '星期二' => 2, '周二' => 2,
            'wed' => 3, 'wednesday' => 3, 'rabu' => 3, '星期三' => 3, '周三' => 3,
            'thu' => 4, 'thursday' => 4, 'thur' => 4, 'khamis' => 4, '星期四' => 4, '周四' => 4,
            'fri' => 5, 'friday' => 5, 'jumaat' => 5, '星期五' => 5, '周五' => 5,
            'sat' => 6, 'saturday' => 6, 'sabtu' => 6, '星期六' => 6, '周六' => 6,
            'sun' => 7, 'sunday' => 7, 'ahad' => 7, '星期日' => 7, '星期天' => 7, '周日' => 7,
        ];
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line) ?? $line);
            if ($line !== '' && mb_strlen($line) <= 300) {
                $lines[] = $line;
            }
        }
        $blocks = [];
        $current = null;
        foreach ($lines as $line) {
            $foundDay = null;
            foreach ($days as $token => $day) {
                if (preg_match('/(?<![a-z])' . preg_quote($token, '/') . '(?![a-z])/iu', $line)) {
                    $foundDay = $day;
                    break;
                }
            }
            if ($foundDay !== null) {
                if ($current !== null) {
                    $blocks[] = $current;
                }
                $current = ['day' => $foundDay, 'lines' => [$line]];
            } elseif ($current !== null) {
                $current['lines'][] = $line;
                if (count($current['lines']) >= 6) {
                    $blocks[] = $current;
                    $current = null;
                }
            }
        }
        if ($current !== null) {
            $blocks[] = $current;
        }
        $rows = [];
        foreach ($blocks as $block) {
            $joined = implode(' | ', $block['lines']);
            $flat = str_replace(['–', '—', '−', "\t"], ['-', '-', '-', ' | '], $joined);
            $flat = preg_replace('/(?<!\d)([01]\d|2[0-3])([0-5]\d)\s*-\s*([01]\d|2[0-3])([0-5]\d)(?!\d)/u', '$1:$2-$3:$4', $flat) ?? $flat;
            $flat = preg_replace('/\s*:\s*/u', ':', $flat) ?? $flat;
            $times = null;
            if (preg_match('/(?<!\d)([01]?\d|2[0-3])(?:[:.](\d{2}))?\s*(am|pm)?\s*(?:-|to|until|hingga|\|)\s*([01]?\d|2[0-3])(?:[:.](\d{2}))?\s*(am|pm)?/i', $flat, $m)) {
                $times = $m;
            } elseif (preg_match('/(?<!\d)([01]?\d|2[0-3])(?:[:.](\d{2}))?\s*\|?\s*([01]?\d|2[0-3])(?:[:.](\d{2}))?/i', $flat, $m2)) {
                $times = [$m2[0], $m2[1], $m2[2] ?? '', '', $m2[3], $m2[4] ?? '', ''];
            }
            if ($times === null) {
                continue;
            }
            $sh = (int) $times[1]; $sm = (int) ($times[2] ?? 0); $eh = (int) $times[4]; $em = (int) ($times[5] ?? 0);
            $sap = strtolower((string) ($times[3] ?? '')); $eap = strtolower((string) ($times[6] ?? ''));
            if ($sap === 'pm' && $sh < 12) $sh += 12;
            if ($sap === 'am' && $sh === 12) $sh = 0;
            if ($eap === 'pm' && $eh < 12) $eh += 12;
            if ($eap === 'am' && $eh === 12) $eh = 0;
            if ($sap === '' && $eap === '' && $sh <= 7 && $eh <= 7) { $sh += 12; $eh += 12; }
            $startMin = $sh * 60 + $sm; $endMin = $eh * 60 + $em;
            if ($endMin <= $startMin || $endMin - $startMin > 240) {
                continue;
            }
            $code = null;
            if (preg_match('/\b([A-Z]{2,5}\s?-?\s?\d{3,5}[A-Z]?)\b/', $flat, $cm)) {
                $code = preg_replace('/\s+/', '', $cm[1]);
            }
            $room = null;
            if (preg_match('/(?:room|bilik|block|blok|lab|tutorial|lecture)\s*[:\-]?\s*([A-Za-z0-9 .\/-]{1,30})/i', $flat, $rm)) {
                $room = trim($rm[1]);
            }
            $subject = $flat;
            $subject = preg_replace('/(?<![a-z])(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*(?![a-z])/iu', ' ', $subject) ?? $subject;
            $subject = str_replace($times[0], ' ', $subject);
            if ($code !== null) $subject = str_replace($code, ' ', $subject);
            if ($room !== null) $subject = str_replace($room, ' ', $subject);
            $subject = preg_replace('/\b(?:room|bilik|block|blok|lab|tutorial|lecture)\b/iu', ' ', $subject) ?? $subject;
            $subject = preg_replace('/\s*[|•·:;\t,\-]+\s*/u', ' ', $subject) ?? $subject;
            $subject = trim($subject);
            if ($subject === '' || mb_strlen($subject) > 90) {
                $subject = $code ?? '';
            }
            if ($subject === '') {
                continue;
            }
            $rows[] = [
                'subject_name' => mb_substr($subject, 0, 80),
                'subject_code' => $code,
                'weekday' => (int) $block['day'],
                'start' => TimeUtil::hhmm($startMin),
                'end' => TimeUtil::hhmm($endMin),
                'room' => $room,
                'source_line' => mb_substr($joined, 0, 180),
                'confidence' => 0.68,
                'selected' => true,
                'flags' => [],
            ];
            if (count($rows) >= 60) break;
        }
        return $rows;
    }


    /** @param array{name?:string,type?:string,tmp_name?:string,size?:int,error?:int} $file
     *  @return array{importId:int,rows:array<int,array<string,mixed>>,rawText:string,warnings:string[],semesterStart:?string,semesterEnd:?string}
     */
    public function importFile(string $sessionId, array $file): array
    {
        $probeTmp = (string) ($file['tmp_name'] ?? '');
        $probeMime = $probeTmp !== '' && is_file($probeTmp) ? ((new \finfo(FILEINFO_MIME_TYPE))->file($probeTmp) ?: '') : '';
        if (!$this->ai->enabled()) {
            // No API key: text PDFs can still be parsed locally. An image
            // still opens a review screen with an explanation instead of a
            // dead end, so the student can add the rows by hand.
            if ($probeMime === 'application/pdf') {
                return $this->importPdfWithoutAi($sessionId, $file);
            }
            return $this->fallbackImport($sessionId, 'image_manual', 'The AI reader is switched off, so Rakota could not read this image. Add the classes by hand below, or paste the timetable text.');
        }
        $session = $this->repo->session($sessionId);
        if ($session === null) {
            throw new AiException('E_SESSION_EXPIRED', 'Session expired');
        }
        // Imports are unlimited by default. Even if an admin sets a counter,
        // a reached counter must not dead-end the student: the AI/local parser
        // still runs and the review screen is always reachable.
        $st = $this->repo->pdo()->prepare("SELECT COUNT(*) FROM imports WHERE session_id = ? AND status = 'saved'");
        $st->execute([$sessionId]);
        $st->fetchColumn();
        $st->closeCursor();
        unset($st);
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmp === '' || !is_file($tmp) || $size <= 0) {
            throw new AiException('E_IMPORT_UNREADABLE', 'No file');
        }
        if ($size > 25 * 1024 * 1024) {
            throw new AiException('E_UPLOAD_TOO_LARGE', 'File too large');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        $sourceType = 'image_ocr';
        $rawText = '';

        // A timetable is a grid. Read the grid visually first so the end time
        // is the bottom of the class block, not a guess. Text extraction is a
        // fallback for list-style PDFs.
        $inferEnds = false;
        if ($mime === 'application/pdf') {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($tmp);
            $rawText = (string) $pdf->getText();
            $sourceType = 'pdf_text';
            $isScan = mb_strlen(trim($rawText)) < 200;
            // A list-style PDF prints only the start time. That is common on
            // student portal printouts; infer the end from the next class or
            // the usual 2-hour block.
            $hasEndTimes = preg_match('/(?:[01]?\d|2[0-3])[:.][0-5]\d\s*(?:am|pm)?\s*(?:-|–|—|to|until|hingga|\|)\s*(?:[01]?\d|2[0-3])[:.][0-5]\d/i', $rawText) === 1;
            $inferEnds = !$hasEndTimes;
            $pageCount = count($pdf->getPages());
            $maxPages = min(3, max(1, $pageCount));
            $allRows = [];
            $allWarnings = [];
            $semester = ['start' => null, 'end' => null];
            for ($pageIndex = 0; $pageIndex < $maxPages; $pageIndex++) {
                $page = $this->pdfPageJpeg($tmp, $pageIndex);
                if ($page === null) {
                    break;
                }
                try {
                    $structured = $this->ai->structureTimetableImage($page, $sessionId, 'image/jpeg', $inferEnds);
                    $rows = $structured['rows'] ?? [];
                    if ($rows !== []) {
                        $allRows = $this->mergeTimetableRows($allRows, $rows);
                        $allWarnings = array_merge($allWarnings, $structured['warnings'] ?? []);
                        if ($semester['start'] === null && ($structured['semester']['start'] ?? null) !== null) {
                            $semester['start'] = $structured['semester']['start'];
                        }
                        if ($semester['end'] === null && ($structured['semester']['end'] ?? null) !== null) {
                            $semester['end'] = $structured['semester']['end'];
                        }
                        if (count($allRows) >= 12) {
                            break;
                        }
                    }
                } catch (AiException) {
                    // try the next page; text fallback follows
                }
            }
            if ($this->rowsLookLikeTimetable($allRows)) {
                $rawText = $this->rowsAsText($allRows);
                $importId = $this->createImport($sessionId, $allRows, 'pdf_vision', $rawText, $allWarnings, $semester['start'], $semester['end']);
                $this->setImportModel($importId, 'Rakota vision grid reader', 'v3');
                return [
                    'importId' => $importId,
                    'rows' => $allRows,
                    'rawText' => $rawText,
                    'warnings' => array_values(array_unique($allWarnings)),
                    'semesterStart' => $semester['start'],
                    'semesterEnd' => $semester['end'],
                ];
            }
            if ($isScan) {
                return $this->fallbackImport(
                    $sessionId,
                    'pdf_manual',
                    'This PDF looks like a scan and the AI reader could not read its grid. Add the classes by hand below, or upload a clearer screenshot of the timetable.'
                );
            }
        } elseif (in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/heic', 'image/heif'], true)) {
            try {
                $structured = $this->ai->structureTimetableImage((string) file_get_contents($tmp), $sessionId, $mime, false);
                if (count($structured['rows'] ?? []) >= 2) {
                    $rawText = $this->rowsAsText($structured['rows']);
                    $importId = $this->createImport($sessionId, $structured['rows'], 'image_vision', $rawText, $structured['warnings'] ?? [], $structured['semester']['start'] ?? null, $structured['semester']['end'] ?? null);
                    $this->setImportModel($importId, 'Rakota vision grid reader', 'v2');
                    return [
                        'importId' => $importId,
                        'rows' => $structured['rows'],
                        'rawText' => $rawText,
                        'warnings' => $structured['warnings'],
                        'semesterStart' => $structured['semester']['start'],
                        'semesterEnd' => $structured['semester']['end'],
                    ];
                }
            } catch (AiException) {
                // Use the OCR + text-structure fallback below.
            }
            try {
                $rawText = $this->ai->ocrTimetable((string) file_get_contents($tmp), $sessionId, $mime);
            } catch (AiException $e) {
                return $this->fallbackImport(
                    $sessionId,
                    'image_manual',
                    'The AI reader could not finish this image. Add the classes by hand below, or try a clearer screenshot. ' . $this->shortAiReason($e)
                );
            }
        } else {
            throw new AiException('E_IMPORT_NOT_TIMETABLE', 'Unsupported file');
        }
        $rawText = $this->redact($rawText);
        if (mb_strlen(trim($rawText)) < 10) {
            return $this->fallbackImport($sessionId, $sourceType, 'Rakota could not read enough text from this file. Add the classes by hand below, or try a clearer photo.');
        }
        if (!$this->looksLikeTimetable($rawText)) {
            throw new AiException('E_IMPORT_IS_SLIDE', 'This looks like a lecture slide, not a timetable');
        }
        try {
            $structured = $this->ai->structureTimetable($rawText, $sessionId, $inferEnds);
        } catch (AiException $e) {
            if ($mime === 'application/pdf') {
                try {
                    return $this->importPdfWithoutAi($sessionId, $file);
                } catch (AiException) {
                    // fall through to the manual review
                }
            }
            return $this->fallbackImport(
                $sessionId,
                $sourceType,
                'The AI reader could not turn this text into classes. The text is shown below — add the rows by hand. ' . $this->shortAiReason($e),
                $rawText
            );
        }
        if ($structured['rows'] === []) {
            return $this->fallbackImport(
                $sessionId,
                $sourceType,
                'Rakota read the text but could not find class rows. The text is shown below — add the rows by hand.',
                $rawText
            );
        }
        $importId = $this->createImport($sessionId, $structured['rows'], $sourceType, $rawText, $structured['warnings'] ?? [], $structured['semester']['start'] ?? null, $structured['semester']['end'] ?? null);
        $this->setImportModel($importId, 'Rakota vision+text', 'v2');
        return [
            'importId' => $importId,
            'rows' => $structured['rows'],
            'rawText' => $rawText,
            'warnings' => $structured['warnings'],
            'semesterStart' => $structured['semester']['start'],
            'semesterEnd' => $structured['semester']['end'],
        ];
    }

    /** Best-effort model label; a lock here must never fail the import. */
    private function setImportModel(int $importId, string $model, string $version): void
    {
        try {
            $this->repo->locked(function (\PDO $pdo) use ($importId, $model, $version): bool {
                $pdo->prepare('UPDATE imports SET model = ?, prompt_version = ? WHERE id = ?')
                    ->execute([$model, $version, $importId]);
                return true;
            }, 4);
        } catch (\Throwable) {
        }
    }

    /**
     * Never dead-end an import. Create a review with no guessed rows and a
     * clear warning so the student can add classes by hand.
     *
     * @return array{importId:int,rows:array<int,array<string,mixed>>,rawText:string,warnings:string[],semesterStart:?string,semesterEnd:?string}
     */
    private function fallbackImport(string $sessionId, string $sourceType, string $message, string $rawText = ''): array
    {
        $warnings = array_values(array_unique(array_filter([
            $message,
            'Nothing was guessed. Check the rows and press Save timetable when it looks right.',
        ])));
        $importId = $this->createImport($sessionId, [], $sourceType, $rawText, $warnings);
        $this->setImportModel($importId, 'manual-fallback', 'v1');
        return [
            'importId' => $importId,
            'rows' => [],
            'rawText' => $rawText,
            'warnings' => $warnings,
            'semesterStart' => null,
            'semesterEnd' => null,
        ];
    }

    private function shortAiReason(AiException $e): string
    {
        return match ($e->errorCode) {
            'E_AI_LIMIT' => 'The free AI readers are used up for now.',
            'E_AI_TIMEOUT' => 'The AI reader took too long.',
            'E_AI_OFF' => 'The AI reader is switched off.',
            'E_AI_BUDGET' => 'The AI budget for this session is used up.',
            'E_AI_AUTH', 'E_AI_CREDITS' => 'The AI reader is not available right now.',
            default => '',
        };
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function mergeTimetableRows(array $existing, array $incoming): array
    {
        $out = [];
        foreach (array_merge($existing, $incoming) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = implode('|', [
                (string) ($row['weekday'] ?? ''),
                (string) ($row['start'] ?? ''),
                (string) ($row['end'] ?? ''),
                (string) ($row['subject_code'] ?? ''),
                (string) ($row['subject_name'] ?? ''),
                (string) ($row['section'] ?? ''),
                strtolower((string) ($row['room'] ?? '')),
                (string) ($row['type'] ?? ''),
            ]);
            $out[$key] = $row;
        }
        return array_values($out);
    }

    /** A real timetable has at least two classes spread over days, or 3+ in one day. */
    private function rowsLookLikeTimetable(array $rows): bool
    {
        if (count($rows) < 2) {
            return false;
        }
        $days = [];
        $timed = 0;
        foreach ($rows as $row) {
            $days[(int) ($row['weekday'] ?? 0)] = true;
            if (($row['start'] ?? '') !== '' && ($row['end'] ?? '') !== '') {
                $timed++;
            }
        }
        return $timed >= 2 && (count($days) >= 2 || count($rows) >= 3);
    }

    /** Build a compact readable text copy for the review screen. */
    private function rowsAsText(array $rows): string
    {
        $lines = [];
        foreach ($rows as $row) {
            $src = trim((string) ($row['source_line'] ?? ''));
            if ($src !== '') {
                $lines[] = $src;
                continue;
            }
            $parts = array_filter([
                (string) ($row['subject_code'] ?? ''),
                (string) ($row['subject_name'] ?? ''),
                (string) ($row['type'] ?? ''),
                trim((string) ($row['start'] ?? '') . '-' . (string) ($row['end'] ?? '')),
                (string) ($row['room'] ?? ''),
            ], static fn ($v) => trim($v) !== '');
            if ($parts !== []) {
                $lines[] = implode(' · ', $parts);
            }
        }
        return implode("\n", $lines);
    }

    /** Render a PDF page to JPEG so the grid reader can see block heights. */
    private function pdfPageJpeg(string $path, int $page = 0): ?string
    {
        if (!extension_loaded('imagick') || !class_exists('Imagick')) {
            return null;
        }
        try {
            $im = new \Imagick();
            $im->setResolution(200, 200);
            $im->readImage($path . '[' . max(0, $page) . ']');
            $im->setImageBackgroundColor('white');
            $im->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            $flat = $im->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            $flat->thumbnailImage(2800, 2800, true);
            $flat->setImageFormat('jpeg');
            $flat->setImageCompressionQuality(90);
            $out = $flat->getImageBlob();
            $flat->clear();
            $im->clear();
            return $out !== '' ? $out : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Local fallback for text-based PDFs. No AI key is required: Smalot reads
     * the PDF text and the deterministic parser turns it into class rows.
     * Scanned PDFs and images are handled client-side by Tesseract.js.
     */
    public function importPdfWithoutAi(string $sessionId, array $file): array
    {
        $session = $this->repo->session($sessionId);
        if ($session === null) {
            throw new AiException('E_SESSION_EXPIRED', 'Session expired');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmp === '' || !is_file($tmp) || $size <= 0) {
            throw new AiException('E_IMPORT_UNREADABLE', 'No file');
        }
        if ($size > 25 * 1024 * 1024) {
            throw new AiException('E_UPLOAD_TOO_LARGE', 'File too large');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if ($mime !== 'application/pdf') {
            // Images never reach this branch when JavaScript is available.
            throw new AiException('E_AI_OFF', 'Images are read in the browser');
        }
        $rawText = '';
        try {
            $parser = new \Smalot\PdfParser\Parser();
            $rawText = (string) $parser->parseFile($tmp)->getText();
        } catch (\Throwable) {
            throw new AiException('E_IMPORT_UNREADABLE', 'Could not read this PDF');
        }
        if (mb_strlen(trim($rawText)) < 20) {
            throw new AiException('E_IMPORT_PDF_SCAN', 'This PDF is a scan');
        }
        $rawText = $this->redact($rawText);
        if (!$this->looksLikeTimetable($rawText)) {
            throw new AiException('E_IMPORT_IS_SLIDE', 'This looks like a lecture slide, not a timetable');
        }
        $parsed = $this->parseText($rawText);
        if ($parsed['rows'] === []) {
            throw new AiException('E_IMPORT_NOT_TIMETABLE', 'No class rows found');
        }
        $importId = $this->createImport($sessionId, $parsed['rows'], 'pdf_text', $rawText, $parsed['warnings'] ?? []);
        $this->setImportModel($importId, 'local-pdf-parser', 'v1');
        return [
            'importId' => $importId,
            'rows' => $parsed['rows'],
            'rawText' => $rawText,
            'warnings' => $parsed['warnings'],
            'semesterStart' => null,
            'semesterEnd' => null,
        ];
    }

    /**
     * A timetable has repeated day names and time ranges. A lecture slide or
     * notes page usually has one date, a title and no weekday grid. This check
     * stops a slide from being half-read as a timetable and saves an AI call.
     */
    private function looksLikeTimetable(string $text): bool
    {
        $low = mb_strtolower($text, 'UTF-8');
        $days = preg_match_all('/\b(?:mon|monday|tue|tuesday|tues|wed|wednesday|thu|thursday|thur|fri|friday|sat|saturday|sun|sunday|isnin|selasa|rabu|khamis|jumaat|sabtu|ahad)\b/iu', $low);
        $days += preg_match_all('/星期[一二三四五六日天]|周[一二三四五六日天]/u', $text);
        $ranges = preg_match_all('/\b(?:[01]?\d|2[0-3])[:.][0-5]\d\s*(?:-|–|—|to|until|hingga|\|)\s*(?:[01]?\d|2[0-3])[:.][0-5]\d\b/iu', $low);
        $keywords = preg_match('/\b(timetable|jadual|schedule|class\s*(?:schedule|timetable)|kelas|lecture\s*hall|bilik)\b/iu', $low);
        $slideWords = preg_match('/\b(lecture\s*slide|slide\s*\d|binary\s+search|chapter\s+\d|learning\s+outcomes?|references?|thank\s+you)\b/iu', $low);
        if ($days >= 2) {
            return true;
        }
        if ($days >= 1 && ($ranges >= 1 || $keywords)) {
            return true;
        }
        if ($ranges >= 2 && !$slideWords) {
            return true;
        }
        return $keywords && $ranges >= 1 && !$slideWords;
    }

    private function redact(string $text): string
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (preg_match('/\b(name|nama|matric|no\.?\s*(pelajar|matrik))\b/i', $line)) {
                continue;
            }
            $line = preg_replace('/\b\d{8,}\b/u', '[redacted]', $line) ?? $line;
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    /**
     * OCR often confuses I/L and 0/O. If a new code is one character away from
     * an existing course code in this semester, keep the known code.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function normaliseCourseCodes(string $sessionId, array $rows): array
    {
        $known = [];
        foreach ($this->repo->subjects($sessionId) as $subject) {
            $code = $this->cleanCode((string) ($subject['code'] ?? ''));
            if ($code !== '') {
                $known[$code] = true;
            }
        }
        foreach ($rows as $row) {
            $code = $this->cleanCode((string) ($row['subject_code'] ?? ''));
            if ($code !== '') {
                $known[$code] = true;
            }
        }
        foreach ($rows as &$row) {
            $original = $this->cleanCode((string) ($row['subject_code'] ?? ''));
            if ($original === '') {
                continue;
            }
            $fixed = $original;
            $source = (string) ($row['source_line'] ?? '') . ' ' . (string) ($row['subject_name'] ?? '');
            // "Al6213" in OCR is almost always "AI6213" (lower-case l for I).
            if (preg_match('/\bA[l1]\s?(\d{3,5})\b/i', $source, $m)) {
                $candidate = 'AI' . $m[1];
                if (isset($known[$candidate])) {
                    $fixed = $candidate;
                }
            }
            foreach (array_keys($known) as $candidate) {
                if ($candidate === $fixed) {
                    $fixed = $candidate;
                    break;
                }
                if ($this->sameShapeCode($candidate, $fixed)) {
                    $fixed = $candidate;
                    break;
                }
            }
            if ($fixed !== $original) {
                $row['subject_code'] = $fixed;
                if ((string) ($row['subject_name'] ?? '') === $original) {
                    $row['subject_name'] = $fixed;
                }
            }
        }
        unset($row);
        return $rows;
    }

    private function cleanCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /** True when two codes differ by one common OCR-confusable character. */
    private function sameShapeCode(string $a, string $b): bool
    {
        if (strlen($a) !== strlen($b) || $a === $b) {
            return false;
        }
        $pairs = ['IL', 'LI', '0O', 'O0', '1I', 'I1', '5S', 'S5', '8B', 'B8', '2Z', 'Z2', '6G', 'G6'];
        $diff = 0;
        for ($i = 0; $i < strlen($a); $i++) {
            if ($a[$i] === $b[$i]) {
                continue;
            }
            $diff++;
            if ($diff > 1) {
                return false;
            }
            if (!in_array($a[$i] . $b[$i], $pairs, true)) {
                return false;
            }
        }
        return $diff === 1;
    }

    /** @param array<int,array<string,mixed>> $rows */
    public function createImport(string $sessionId, array $rows, string $sourceType, string $rawText = '', array $warnings = [], ?string $semesterStart = null, ?string $semesterEnd = null): int
    {
        $rows = $this->normaliseCourseCodes($sessionId, $rows);
        // The slow AI reader has already finished. Save with short autocommit
        // writes under one writer lock, so two tabs queue instead of hitting a
        // SQLite snapshot lock. A partial save is removed before a retry.
        return $this->repo->locked(function (\PDO $pdo) use ($sessionId, $rows, $sourceType, $rawText, $warnings, $semesterStart, $semesterEnd): int {
            $importId = 0;
            try {
                $st = $pdo->prepare('INSERT INTO imports(session_id, source_type, status, rows_extracted, model, prompt_version, raw_text, warnings_json, semester_start, semester_end, created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$sessionId, $sourceType, 'reviewing', count($rows), 'deterministic-parser', 'v1', mb_substr($rawText, 0, 20000), json_encode(array_values($warnings), JSON_UNESCAPED_UNICODE), $semesterStart, $semesterEnd, time()]);
                $importId = (int) $pdo->lastInsertId();
                $rowSt = $pdo->prepare('INSERT INTO import_rows(import_id, row_json, flags_json, selected) VALUES(?,?,?,?)');
                foreach ($rows as $row) {
                    $rowSt->execute([$importId, json_encode($row, JSON_UNESCAPED_UNICODE), json_encode($row['flags'] ?? []), !empty($row['selected']) ? 1 : 0]);
                }
                return $importId;
            } catch (\Throwable $e) {
                if ($importId > 0) {
                    try {
                        $pdo->prepare('DELETE FROM import_rows WHERE import_id = ?')->execute([$importId]);
                        $pdo->prepare('DELETE FROM imports WHERE id = ?')->execute([$importId]);
                    } catch (\Throwable) {
                    }
                }
                throw $e;
            }
        }, 8);
    }

    /** @param array<string,mixed> $input */
    public function saveImport(string $sessionId, int $importId, array $input): array
    {
        $st = $this->repo->pdo()->prepare('SELECT id FROM imports WHERE id = ? AND session_id = ?');
        $st->execute([$importId, $sessionId]);
        if (!$st->fetchColumn()) {
            return ['ok' => false, 'errors' => ['This import expired. Start again.'], 'warnings' => []];
        }
        $result = $this->timetable->save($sessionId, $input);
        $rows = is_array($input['subject_name'] ?? null) ? count($input['subject_name']) : 0;
        $unchanged = 0;
        foreach ($input['subject_name'] ?? [] as $i => $name) {
            if (trim((string) $name) !== '' && !empty($input['row_unchanged'][$i])) {
                $unchanged++;
            }
        }
        $st = $this->repo->pdo()->prepare('UPDATE imports SET status = ?, rows_unchanged = ?, rows_extracted = rows_extracted WHERE id = ?');
        $st->execute([$result['ok'] ? 'saved' : 'reviewing', $unchanged, $importId]);
        return $result;
    }
}
