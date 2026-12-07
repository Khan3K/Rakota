<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Domain\Sort\Override;
use Ilmu\Domain\Sort\Slot;
use Ilmu\Domain\Sort\Sorter;
use Ilmu\Domain\Sort\SortContext;
use Ilmu\Domain\Sort\TimeUtil;
use Ilmu\Domain\Sort\TimetableVersion;
use Ilmu\Infra\Db\Repo;

final class SortService
{
    public function __construct(private readonly Repo $repo)
    {
    }

    /** @return TimetableVersion[] */
    public function versions(string $sessionId): array
    {
        $out = [];
        foreach ($this->repo->versions($sessionId) as $v) {
            $slots = [];
            foreach ($v['slots'] as $s) {
                $slots[] = new Slot(
                    (int) $s['id'],
                    (int) $s['subject_id'],
                    (string) $s['subject_name'],
                    $s['subject_code'],
                    (int) $s['weekday'],
                    (int) $s['start_min'],
                    (int) $s['end_min'],
                    $s['type'],
                    $s['room'],
                    $s['section']
                );
            }
            $out[] = new TimetableVersion((int) $v['id'], (string) $v['effective_from'], $slots);
        }
        return $out;
    }

    /** @return Override[] */
    public function overrides(string $sessionId): array
    {
        $out = [];
        foreach ($this->repo->overrides($sessionId) as $o) {
            $out[] = new Override(
                (string) $o['on_date'],
                (string) $o['kind'],
                (int) $o['subject_id'],
                $o['start_min'] !== null ? (int) $o['start_min'] : null,
                $o['end_min'] !== null ? (int) $o['end_min'] : null
            );
        }
        return $out;
    }

    public function sortPhoto(array $session, array $photo, bool $useTrust = true): \Ilmu\Domain\Sort\SortResult
    {
        $taken = $photo['taken_utc'] !== null ? (int) $photo['taken_utc'] : null;
        $offset = $photo['tz_offset_min'] !== null ? (int) $photo['tz_offset_min'] : 480;
        if ($taken === null) {
            $localDate = '1970-01-01';
            $minute = 0;
        } else {
            $local = TimeUtil::localFromUtc($taken, $offset);
            $localDate = $local['date'];
            $minute = $local['minute'];
        }
        $ctx = new SortContext(
            $localDate,
            $minute,
            $useTrust ? (string) $photo['time_trust'] : 'high',
            (string) $photo['source_kind'],
            $session['semester_start'],
            $session['semester_end'],
            $this->versions((string) $session['id']),
            $this->overrides((string) $session['id']),
            (int) $session['grace_min'],
            $this->repo->subjectMap((string) $session['id'])
        );
        return (new Sorter())->sort($ctx);
    }

    public function applyToPhoto(array $session, array $photo, ?\Ilmu\Services\AttendanceService $attendance = null): array
    {
        $result = $this->sortPhoto($session, $photo);
        // Attendance signal: a photo placed BY TIME into a subject = the student
        // was in that class (auto attendance). Only for time-based placements.
        if ($attendance !== null && $result->bucket === 'subject' && $result->subjectId !== null && $result->method === 'time' && $photo['taken_utc'] !== null) {
            $local = \Ilmu\Domain\Sort\TimeUtil::localFromUtc((int) $photo['taken_utc'], (int) ($photo['tz_offset_min'] ?? 480));
            $attendance->markFromPhoto((string) $session['id'], $local['date'], $result->subjectId);
        }
        $reasons = $result->reasons;
        $takenLine = $this->takenLine($photo);
        if ($takenLine !== null) {
            array_unshift($reasons, $takenLine);
        }
        $this->repo->updatePhoto((int) $photo['id'], [
            'bucket' => $result->bucket,
            'subject_id' => $result->subjectId,
            'method' => $result->method,
            'confidence' => $result->confidence,
            'near_edge' => $result->nearEdge ? 1 : 0,
            'reasons_json' => json_encode($reasons, JSON_UNESCAPED_UNICODE),
            'time_trust' => $result->timeTrust,
        ]);
        return ['result' => $result, 'reasons' => $reasons];
    }

    public function resortSession(string $sessionId, bool $autoOnly = true): int
    {
        $session = $this->repo->session($sessionId);
        if ($session === null) {
            return 0;
        }
        $n = 0;
        foreach ($this->repo->photos($sessionId, null, null, 1000) as $photo) {
            if ($autoOnly && $photo['method'] === 'manual') {
                continue;
            }
            $this->applyToPhoto($session, $photo);
            $n++;
        }
        return $n;
    }

    private function takenLine(array $photo): ?string
    {
        if ($photo['taken_utc'] === null) {
            return null;
        }
        $offset = $photo['tz_offset_min'] !== null ? (int) $photo['tz_offset_min'] : 480;
        $local = TimeUtil::localFromUtc((int) $photo['taken_utc'], $offset);
        $ts = strtotime($local['date'] . ' ' . $local['time'] . ' UTC');
        $day = $ts !== false ? date('D j M', $ts) : $local['date'];
        $source = match ($photo['source_kind']) {
            'camera' => 'a camera',
            'screenshot' => 'a screenshot',
            'messaging' => 'a messaging app',
            'edited' => 'an edited photo',
            default => 'this photo',
        };
        return 'Taken ' . $day . ', ' . $local['time'] . ' by ' . $source . '.';
    }
}
