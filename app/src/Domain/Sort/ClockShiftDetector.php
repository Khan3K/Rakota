<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class ClockShiftDetector
{
    /**
     * @param array<int,array{taken_utc:?int,tz_offset_min:?int,time_trust:string,source_kind:string}> $photos
     * @param TimetableVersion[] $versions
     * @return array{shift:int,best:int,current:int,n:int}|null
     */
    public static function detect(array $photos, array $versions, ?string $semesterStart, ?string $semesterEnd, int $grace): ?array
    {
        $eligible = array_values(array_filter($photos, fn ($p) => $p['taken_utc'] !== null && in_array($p['time_trust'], ['high', 'medium'], true)));
        $n = count($eligible);
        if ($n < 10) {
            return null;
        }
        $sorter = new Sorter();
        $counts = [];
        for ($shift = -12; $shift <= 12; $shift++) {
            $count = 0;
            foreach ($eligible as $p) {
                $offset = (int) ($p['tz_offset_min'] ?? 480);
                $local = TimeUtil::localFromUtc((int) $p['taken_utc'] + $shift * 3600, $offset);
                $ctx = new SortContext(
                    $local['date'],
                    $local['minute'],
                    'high',
                    (string) ($p['source_kind'] ?? 'unknown'),
                    $semesterStart,
                    $semesterEnd,
                    $versions,
                    [],
                    $grace,
                    []
                );
                $result = $sorter->sort($ctx);
                if ($result->bucket === 'subject' && $result->method === 'time' && ($result->confidence ?? 0) >= 0.96) {
                    $count++;
                }
            }
            $counts[$shift] = $count;
        }
        $current = $counts[0] ?? 0;
        $bestShift = 0;
        $best = $current;
        $unique = true;
        foreach ($counts as $shift => $count) {
            if ($count > $best) {
                $best = $count;
                $bestShift = $shift;
                $unique = true;
            } elseif ($count === $best && $shift !== $bestShift) {
                $unique = false;
            }
        }
        if ($bestShift === 0 || !$unique) {
            return null;
        }
        $threshold = max(5, (int) ceil($n * 0.25));
        if ($best < $current + $threshold) {
            return null;
        }
        if ($current > 0 && $best < $current * 1.3) {
            return null;
        }
        return ['shift' => $bestShift, 'best' => $best, 'current' => $current, 'n' => $n];
    }
}
