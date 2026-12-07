<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Domain\Sort\TimeUtil;
use Ilmu\Infra\Db\Repo;

final class TimetableService
{
    public function __construct(
        private readonly Repo $repo,
        private readonly SortService $sorter
    ) {
    }

    /**
     * @return array{ok:bool,errors:string[],warnings:string[]}
     */
    public function save(string $sessionId, array $input): array
    {
        $errors = [];
        $warnings = [];
        $start = trim((string) ($input['semester_start'] ?? ''));
        $end = trim((string) ($input['semester_end'] ?? ''));
        if (!$this->validDate($start)) {
            $errors[] = 'Enter a valid semester start date.';
        }
        if (!$this->validDate($end)) {
            $errors[] = 'Enter a valid semester end date.';
        }
        if ($errors === [] && $end <= $start) {
            $errors[] = 'The semester end date must be after the start date.';
        }
        $effective = trim((string) ($input['effective_from'] ?? $start));
        if (!$this->validDate($effective)) {
            $errors[] = 'Enter a valid effective date for this timetable.';
        }

        $names = $input['subject_name'] ?? [];
        $codes = $input['subject_code'] ?? [];
        $weekdays = $input['weekday'] ?? [];
        $starts = $input['start'] ?? [];
        $ends = $input['end'] ?? [];
        $types = $input['type'] ?? [];
        $rooms = $input['room'] ?? [];
        $sections = $input['section'] ?? [];
        if (!is_array($names)) {
            $names = [];
        }

        $subjects = [];
        $slots = [];
        foreach ($names as $i => $rawName) {
            $name = trim((string) $rawName);
            $code = trim((string) ($codes[$i] ?? ''));
            // If the student typed a code into the course field, keep the
            // timetable and folder code without asking for it twice.
            if ($code === '' && preg_match('/\b([A-Z]{2,6})\s?-?\s?(\d{3,5})([A-Z]?)\b/i', $name, $cm)) {
                $code = strtoupper($cm[1] . $cm[2] . (string) ($cm[3] ?? ''));
            }
            $weekday = (int) ($weekdays[$i] ?? 0);
            $s = trim((string) ($starts[$i] ?? ''));
            $e = trim((string) ($ends[$i] ?? ''));
            // A blank row is normal (the default editor row). Skip it instead
            // of blocking a dates-only save.
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > 80) {
                $errors[] = 'Subject names must be 80 characters or fewer.';
            }
            $startMin = TimeUtil::minutes($s);
            $endMin = TimeUtil::minutes($e);
            if ($startMin === null || $endMin === null) {
                $errors[] = 'Use a valid 24-hour time like 09:00 for ' . $name . '.';
                continue;
            }
            if ($endMin <= $startMin) {
                $errors[] = 'The end time must be after the start time for ' . $name . '.';
                continue;
            }
            if ($weekday < 1 || $weekday > 7) {
                $errors[] = 'Choose a weekday for ' . $name . '.';
                continue;
            }
            $key = mb_strtolower($name, 'UTF-8');
            if (!isset($subjects[$key])) {
                $subjects[$key] = ['name' => $name, 'code' => $code !== '' ? $code : null];
            } elseif ($code !== '') {
                $subjects[$key]['code'] = $code;
            }
            $slots[] = [
                'name_key' => $key,
                'weekday' => $weekday,
                'start_min' => $startMin,
                'end_min' => $endMin,
                'type' => trim((string) ($types[$i] ?? '')) ?: null,
                'room' => trim((string) ($rooms[$i] ?? '')) ?: null,
                'section' => trim((string) ($sections[$i] ?? '')) ?: null,
            ];
        }

        // Overlap warning (allowed).
        $byDay = [];
        foreach ($slots as $s) {
            $byDay[$s['weekday']][] = $s;
        }
        foreach ($byDay as $day => $daySlots) {
            usort($daySlots, fn ($a, $b) => $a['start_min'] <=> $b['start_min']);
            for ($i = 0; $i < count($daySlots); $i++) {
                for ($j = $i + 1; $j < count($daySlots); $j++) {
                    if ($daySlots[$j]['start_min'] < $daySlots[$i]['end_min'] && $daySlots[$j]['end_min'] > $daySlots[$i]['start_min']) {
                        $warnings[] = 'Two classes overlap on ' . TimeUtil::weekdayName((int) $day) . '. You can still save, but photos at that time may need review.';
                    }
                }
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => array_values(array_unique($errors)), 'warnings' => $warnings];
        }

        $pdo = $this->repo->pdo();
        $saved = false;
        // A timetable save is a short write. Retry the whole short transaction
        // if another request (for example the AI job runner) holds the lock.
        for ($attempt = 0; $attempt < 10; $attempt++) {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT id FROM timetable_versions WHERE session_id = ? AND effective_from = ?');
            $st->execute([$sessionId, $effective]);
            $existing = $st->fetchColumn();
            if ($existing !== false) {
                $pdo->prepare('DELETE FROM timetable_versions WHERE id = ?')->execute([(int) $existing]);
            }
            $st = $pdo->prepare('INSERT INTO timetable_versions(session_id, effective_from, created_at, source, active) VALUES(?,?,?,?,1)');
            $st->execute([$sessionId, $effective, time(), 'manual']);
            $versionId = (int) $pdo->lastInsertId();

            $subjectIds = [];
            $existingSubjects = $this->repo->subjects($sessionId);
            $existingByName = [];
            foreach ($existingSubjects as $s) {
                $existingByName[mb_strtolower((string) $s['name'], 'UTF-8')] = $s;
            }
            $color = count($existingSubjects);
            foreach ($subjects as $key => $subject) {
                if (isset($existingByName[$key])) {
                    $id = (int) $existingByName[$key]['id'];
                    $pdo->prepare('UPDATE subjects SET code = COALESCE(?, code), retired = 0, custom = 0 WHERE id = ?')->execute([$subject['code'], $id]);
                } else {
                    $st = $pdo->prepare('INSERT INTO subjects(session_id, name, code, color_idx, custom) VALUES(?,?,?,?,0)');
                    $st->execute([$sessionId, $subject['name'], $subject['code'], $color % 8]);
                    $id = (int) $pdo->lastInsertId();
                    $color++;
                }
                $subjectIds[$key] = $id;
            }
            foreach ($slots as $s) {
                $st = $pdo->prepare('INSERT INTO slots(version_id, subject_id, weekday, start_min, end_min, type, room, section) VALUES(?,?,?,?,?,?,?,?)');
                $st->execute([$versionId, $subjectIds[$s['name_key']], $s['weekday'], $s['start_min'], $s['end_min'], $s['type'], $s['room'], $s['section']]);
            }

            // Remove old timetable-created folders that are no longer used.
            // Keep custom student folders and any folder that still has files.
            if ($subjectIds !== []) {
                $keep = array_values(array_unique(array_values($subjectIds)));
                $ph = implode(',', array_fill(0, count($keep), '?'));
                $del = $pdo->prepare("DELETE FROM subjects WHERE session_id = ? AND custom = 0 AND id NOT IN ($ph) AND id NOT IN (SELECT subject_id FROM photos WHERE session_id = ? AND subject_id IS NOT NULL)");
                $del->execute(array_merge([$sessionId], $keep, [$sessionId]));
            }

            // Overrides are replaced as a set by the editor.
            $pdo->prepare('DELETE FROM overrides WHERE session_id = ?')->execute([$sessionId]);
            $od = $input['override_date'] ?? [];
            $ok = $input['override_kind'] ?? [];
            $os = $input['override_subject'] ?? [];
            $ost = $input['override_start'] ?? [];
            $oend = $input['override_end'] ?? [];
            if (is_array($od)) {
                foreach ($od as $i => $date) {
                    $date = trim((string) $date);
                    $kind = (string) ($ok[$i] ?? '');
                    $subjectName = trim((string) ($os[$i] ?? ''));
                    if ($date === '' || !in_array($kind, ['cancel', 'move', 'extra'], true) || $subjectName === '') {
                        continue;
                    }
                    $key = mb_strtolower($subjectName, 'UTF-8');
                    if (!isset($subjectIds[$key])) {
                        continue;
                    }
                    $sm = TimeUtil::minutes(trim((string) ($ost[$i] ?? '')));
                    $em = TimeUtil::minutes(trim((string) ($oend[$i] ?? '')));
                    if ($kind !== 'cancel' && ($sm === null || $em === null || $em <= $sm)) {
                        continue;
                    }
                    $st = $pdo->prepare('INSERT INTO overrides(session_id, on_date, kind, subject_id, start_min, end_min) VALUES(?,?,?,?,?,?)');
                    $st->execute([$sessionId, $date, $kind, $subjectIds[$key], $sm, $em]);
                }
            }

            $pdo->prepare('UPDATE sessions SET semester_start = ?, semester_end = ?, grace_min = ?, folder_depth = ? WHERE id = ?')
                ->execute([$start, $end, max(0, min(60, (int) ($input['grace_min'] ?? 10))), max(1, min(3, (int) ($input['folder_depth'] ?? 2))), $sessionId]);
            $pdo->commit();
            $saved = true;
            break;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($attempt < 3 && \Ilmu\Infra\Db\Repo::isBusy($e)) {
                usleep(150000 * (1 << $attempt));
                continue;
            }
            return ['ok' => false, 'errors' => ['Could not save the timetable. Please try again.'], 'warnings' => $warnings];
        }
        }
        if (!$saved) {
            return ['ok' => false, 'errors' => ['Could not save the timetable. Please try again.'], 'warnings' => $warnings];
        }

        $this->sorter->resortSession($sessionId);
        return ['ok' => true, 'errors' => [], 'warnings' => array_values(array_unique($warnings))];
    }

    private function validDate(string $date): bool
    {
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }
}
