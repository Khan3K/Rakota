<?php
declare(strict_types=1);

namespace Ilmu\Domain\Sort;

final class Sorter
{
    public function sort(SortContext $ctx): SortResult
    {
        $reasons = [];
        $multiplier = 1.0;

        if ($ctx->timeTrust === 'medium') {
            $multiplier = 0.8;
            $reasons[] = 'Time read from the file name.';
        }

        if ($ctx->timeTrust === 'none') {
            $reasons[] = 'This photo has no timestamp. Rakota will read the slide text.';
            return new SortResult('review', null, 'ai', null, false, $reasons, $ctx->timeTrust);
        }
        if ($ctx->timeTrust === 'low') {
            // We have a rough time (file modified date). Still try the timetable:
            // if it lands in exactly one class, place it there but flag it as
            // uncertain so the student can double-check — much better than a
            // dead-end in Unclassified.
            $reasons[] = 'No exact time on this photo — using the file date as a guide.';
            $multiplier = 0.6;
        }

        $date = $ctx->localDate;
        if ($ctx->semesterStart !== null && $date < $ctx->semesterStart) {
            $reasons[] = 'The photo is before the semester started.';
            return new SortResult('personal', null, 'time', 0.90, false, $reasons, $ctx->timeTrust);
        }
        if ($ctx->semesterEnd !== null && $date > $ctx->semesterEnd) {
            $reasons[] = 'The photo is after the semester ended.';
            return new SortResult('personal', null, 'time', 0.90, false, $reasons, $ctx->timeTrust);
        }

        $version = $this->versionFor($date, $ctx->versions);
        if ($version === null) {
            $reasons[] = 'There is no timetable version for this date.';
            return new SortResult('personal', null, 'time', 0.90, false, $reasons, $ctx->timeTrust);
        }

        $weekday = (int) date('N', strtotime($date . ' UTC'));
        $slots = [];
        foreach ($version->slots as $slot) {
            if ($slot->weekday === $weekday) {
                $slots[] = $slot;
            }
        }

        $cancelled = false;
        foreach ($ctx->overrides as $override) {
            if ($override->onDate !== $date) {
                continue;
            }
            if ($override->kind === 'cancel') {
                $slots = array_values(array_filter($slots, fn (Slot $s) => $s->subjectId !== $override->subjectId));
                $cancelled = true;
            } elseif ($override->kind === 'move') {
                $slots = array_values(array_filter($slots, fn (Slot $s) => $s->subjectId !== $override->subjectId));
                if ($override->startMin !== null && $override->endMin !== null) {
                    $slots[] = $this->overrideSlot($ctx, $override, $weekday);
                }
            } elseif ($override->kind === 'extra') {
                if ($override->startMin !== null && $override->endMin !== null) {
                    $slots[] = $this->overrideSlot($ctx, $override, $weekday);
                }
            }
        }

        if ($slots === []) {
            $reasons[] = $cancelled ? 'The class was cancelled on this date.' : 'There are no classes on this day.';
            return new SortResult('personal', null, 'time', 0.90, false, $reasons, $ctx->timeTrust);
        }

        $minute = $ctx->minute;
        $exact = array_values(array_filter($slots, fn (Slot $s) => $minute >= $s->startMin && $minute < $s->endMin));
        if (count($exact) === 1) {
            $slot = $exact[0];
            $reasons[] = $this->slotReason($slot, $ctx->localDate);
            $reasons[] = 'Placed by time.';
            return new SortResult('subject', $slot->subjectId, 'time', round(0.97 * $multiplier, 2), false, $reasons, $ctx->timeTrust);
        }
        if (count($exact) > 1) {
            $reasons[] = 'Two or more classes fit this time.';
            return new SortResult('review', null, 'ai', null, false, $reasons, $ctx->timeTrust);
        }

        $near = array_values(array_filter($slots, function (Slot $s) use ($minute, $ctx): bool {
            $before = $minute < $s->startMin && ($s->startMin - $minute) <= $ctx->graceMin;
            $after = $minute >= $s->endMin && ($minute - $s->endMin) <= $ctx->graceMin;
            return $before || $after;
        }));
        if (count($near) === 1) {
            $slot = $near[0];
            $reasons[] = $this->slotReason($slot, $ctx->localDate);
            $reasons[] = 'Near the class edge, within the ' . $ctx->graceMin . '-minute grace period.';
            return new SortResult('subject', $slot->subjectId, 'time', round(0.80 * $multiplier, 2), true, $reasons, $ctx->timeTrust);
        }
        if (count($near) > 1) {
            $reasons[] = 'More than one class is within the grace period.';
            return new SortResult('review', null, 'ai', null, false, $reasons, $ctx->timeTrust);
        }

        $reasons[] = 'Outside class hours.';
        return new SortResult('personal', null, 'time', 0.90, false, $reasons, $ctx->timeTrust);
    }

    /** @param TimetableVersion[] $versions */
    private function versionFor(string $date, array $versions): ?TimetableVersion
    {
        $best = null;
        foreach ($versions as $version) {
            if ($version->effectiveFrom <= $date) {
                if ($best === null || $version->effectiveFrom > $best->effectiveFrom) {
                    $best = $version;
                }
            }
        }
        return $best;
    }

    private function overrideSlot(SortContext $ctx, Override $override, int $weekday): Slot
    {
        $subject = $ctx->subjects[$override->subjectId] ?? ['name' => 'Subject', 'code' => null];
        return new Slot(
            0,
            $override->subjectId,
            $subject['name'],
            $subject['code'],
            $weekday,
            (int) $override->startMin,
            (int) $override->endMin
        );
    }

    private function slotReason(Slot $slot, string $date): string
    {
        $day = TimeUtil::weekdayName($slot->weekday);
        $name = $slot->subjectName . ($slot->subjectCode ? ' (' . $slot->subjectCode . ')' : '');
        return $name . ' runs ' . TimeUtil::hhmm($slot->startMin) . '-' . TimeUtil::hhmm($slot->endMin) . ' on ' . $day . 's.';
    }
}
