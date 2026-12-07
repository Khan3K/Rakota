<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class WeekCalculator
{
    public static function week(?string $semesterStart, string $date): ?int
    {
        if ($semesterStart === null) {
            return null;
        }
        $start = strtotime($semesterStart . ' UTC');
        $d = strtotime($date . ' UTC');
        if ($start === false || $d === false || $d < $start) {
            return null;
        }
        return intdiv((int) floor(($d - $start) / 86400), 7) + 1;
    }
}
