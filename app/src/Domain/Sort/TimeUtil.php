<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class TimeUtil
{
    public static function localFromUtc(int $utc, int $offsetMin): array
    {
        $shifted = $utc + $offsetMin * 60;
        return [
            'date' => gmdate('Y-m-d', $shifted),
            'minute' => (int) gmdate('G', $shifted) * 60 + (int) gmdate('i', $shifted),
            'time' => gmdate('H:i', $shifted),
        ];
    }

    public static function utcFromLocal(string $local, int $offsetMin): ?int
    {
        $ts = strtotime($local . ' UTC');
        if ($ts === false) {
            return null;
        }
        return $ts - $offsetMin * 60;
    }

    public static function minutes(string $hhmm): ?int
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m)) {
            return null;
        }
        return (int) $m[1] * 60 + (int) $m[2];
    }

    public static function hhmm(int $minutes): string
    {
        $minutes = max(0, min(1439, $minutes));
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function weekdayName(int $weekday, string $locale = 'en'): string
    {
        $en = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        $ms = [1 => 'Isnin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Khamis', 5 => 'Jumaat', 6 => 'Sabtu', 7 => 'Ahad'];
        return ($locale === 'ms' ? $ms : $en)[$weekday] ?? '';
    }

    public static function shortWeekdayName(int $weekday, string $locale = 'en'): string
    {
        return substr(self::weekdayName($weekday, $locale), 0, 3);
    }
}
