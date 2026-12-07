<?php
declare(strict_types=1);

namespace Ilmu\Domain\Timetable;

use Ilmu\Domain\Sort\TimeUtil;

final class IcsParser
{
    /** @return array{rows:array<int,array<string,mixed>>,warnings:string[]} */
    public function parse(string $ics): array
    {
        $ics = str_replace(["\r\n", "\r"], "\n", $ics);
        $ics = preg_replace("/\n[ \t]/", '', $ics) ?? $ics;
        $lines = explode("\n", $ics);
        $events = [];
        $current = null;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === 'BEGIN:VEVENT') {
                $current = [];
            } elseif ($line === 'END:VEVENT') {
                if ($current !== null) {
                    $events[] = $current;
                }
                $current = null;
            } elseif ($current !== null && str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $key = strtoupper(explode(';', $key, 2)[0]);
                $current[$key] = $value;
            }
        }
        $rows = [];
        $warnings = [];
        $dayMap = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
        foreach ($events as $event) {
            $summary = trim((string) ($event['SUMMARY'] ?? ''));
            $start = (string) ($event['DTSTART'] ?? '');
            $end = (string) ($event['DTEND'] ?? '');
            if ($summary === '' || strlen($start) < 13 || strlen($end) < 13) {
                continue;
            }
            $startTime = substr($start, 9, 4);
            $endTime = substr($end, 9, 4);
            $startMin = (int) substr($startTime, 0, 2) * 60 + (int) substr($startTime, 2, 2);
            $endMin = (int) substr($endTime, 0, 2) * 60 + (int) substr($endTime, 2, 2);
            if ($endMin <= $startMin) {
                continue;
            }
            $weekdays = [];
            $rrule = (string) ($event['RRULE'] ?? '');
            if (preg_match('/BYDAY=([A-Z,]+)/', $rrule, $m)) {
                foreach (explode(',', $m[1]) as $d) {
                    if (isset($dayMap[trim($d)])) {
                        $weekdays[] = $dayMap[trim($d)];
                    }
                }
            }
            if ($weekdays === []) {
                $date = substr($start, 0, 8);
                $dt = \DateTimeImmutable::createFromFormat('Ymd', $date);
                if ($dt !== false) {
                    $weekdays[] = (int) $dt->format('N');
                }
            }
            $code = null;
            if (preg_match('/\b([A-Z]{2,5}\s?-?\d{3,5}[A-Z]?)\b/', $summary, $cm)) {
                $code = preg_replace('/\s+/', '', $cm[1]);
            }
            $name = trim(preg_replace('/\[[^\]]*\]|\([^)]*\)/', '', $summary) ?? $summary);
            if ($name === '') {
                $name = $summary;
            }
            foreach (array_unique($weekdays) as $weekday) {
                $rows[] = [
                    'subject_name' => mb_substr($name, 0, 80),
                    'subject_code' => $code,
                    'weekday' => $weekday,
                    'start' => TimeUtil::hhmm($startMin),
                    'end' => TimeUtil::hhmm($endMin),
                    'room' => isset($event['LOCATION']) ? mb_substr(trim((string) $event['LOCATION']), 0, 40) : null,
                    'source_line' => mb_substr($summary . ' ' . $start . '-' . $end, 0, 180),
                    'confidence' => 0.95,
                    'selected' => true,
                    'flags' => [],
                ];
                if (count($rows) >= 60) {
                    $warnings[] = 'Only the first 60 events were kept.';
                    break 2;
                }
            }
        }
        if ($rows === []) {
            $warnings[] = 'No weekly classes were found in this .ics file.';
        }
        return ['rows' => $rows, 'warnings' => $warnings];
    }
}
