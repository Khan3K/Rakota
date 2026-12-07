<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Infra\Db\Repo;

/**
 * Class attendance. Photos taken during a class are evidence of attendance:
 * when a photo lands in a subject folder via the timetable, that class is
 * marked "present" automatically. Students can also mark manually.
 */
final class AttendanceService
{
    public function __construct(private readonly Repo $repo)
    {
    }

    public function enabled(string $sessionId): bool
    {
        $st = $this->repo->pdo()->prepare('SELECT attendance_on FROM sessions WHERE id = ?');
        $st->execute([$sessionId]);
        $v = $st->fetchColumn();
        return $v !== false && (int) $v === 1;
    }

    public function setEnabled(string $sessionId, bool $on): void
    {
        $st = $this->repo->pdo()->prepare('UPDATE sessions SET attendance_on = ? WHERE id = ?');
        $st->execute([$on ? 1 : 0, $sessionId]);
    }

    /**
     * Auto-mark attendance from a classified photo (called after sorting).
     * Only counts when the photo was placed BY TIME into a subject that ran
     * on that date — a real photo of that class.
     */
    public function markFromPhoto(string $sessionId, string $date, ?int $subjectId): void
    {
        if ($subjectId === null || $date === '' || !$this->enabled($sessionId)) {
            return;
        }
        $st = $this->repo->pdo()->prepare('SELECT id FROM attendance WHERE session_id = ? AND on_date = ? AND subject_id = ?');
        $st->execute([$sessionId, $date, $subjectId]);
        if ($st->fetchColumn()) {
            return; // already recorded
        }
        $st = $this->repo->pdo()->prepare('INSERT INTO attendance(session_id, on_date, subject_id, status, marked_by, created_at) VALUES(?,?,?,?,?,?)');
        $st->execute([$sessionId, $date, $subjectId, 'present', 'auto', time()]);
    }

    /** Manual mark (present/missed/late) — overrides auto records. */
    public function mark(string $sessionId, string $date, int $subjectId, string $status): bool
    {
        if (!in_array($status, ['present', 'missed', 'late', 'cancelled'], true)) {
            return false;
        }
        $st = $this->repo->pdo()->prepare('INSERT INTO attendance(session_id, on_date, subject_id, status, marked_by, created_at) VALUES(?,?,?,?,?,?) ON CONFLICT(session_id, on_date, subject_id) DO UPDATE SET status = excluded.status, marked_by = excluded.marked_by');
        $st->execute([$sessionId, $date, $subjectId, $status, 'student', time()]);
        return true;
    }

    public function clear(string $sessionId, string $date, int $subjectId): void
    {
        $st = $this->repo->pdo()->prepare('DELETE FROM attendance WHERE session_id = ? AND on_date = ? AND subject_id = ?');
        $st->execute([$sessionId, $date, $subjectId]);
    }

    /**
     * Attendance stats per subject: attended / total classes that had any record.
     * @return array<int,array{subject:string,attended:int,missed:int,late:int,total:int,rate:float}>
     */
    public function summary(string $sessionId): array
    {
        $out = [];
        foreach ($this->repo->subjects($sessionId) as $sub) {
            $st = $this->repo->pdo()->prepare("SELECT status, COUNT(*) n FROM attendance WHERE session_id = ? AND subject_id = ? GROUP BY status");
            $st->execute([$sessionId, (int) $sub['id']]);
            $attended = 0; $missed = 0; $late = 0;
            foreach ($st->fetchAll() as $r) {
                if ($r['status'] === 'present') $attended += (int) $r['n'];
                if ($r['status'] === 'missed') $missed += (int) $r['n'];
                if ($r['status'] === 'late') $late += (int) $r['n'];
            }
            $total = $attended + $missed + $late;
            $out[(int) $sub['id']] = [
                'subject' => (string) $sub['name'],
                'attended' => $attended,
                'missed' => $missed,
                'late' => $late,
                'total' => $total,
                'rate' => $total > 0 ? round(($attended + $late * 0.5) / $total, 2) : null,
            ];
        }
        return $out;
    }

    /** Which subjects ran on a date (from the timetable) + their attendance status. */
    public function dayDetail(string $sessionId, string $date): array
    {
        $subjects = $this->repo->subjects($sessionId);
        $map = [];
        foreach ($subjects as $s) {
            $map[(int) $s['id']] = $s;
        }
        $st = $this->repo->pdo()->prepare('SELECT * FROM attendance WHERE session_id = ? AND on_date = ?');
        $st->execute([$sessionId, $date]);
        $recorded = [];
        foreach ($st->fetchAll() as $r) {
            $recorded[(int) $r['subject_id']] = $r;
        }
        $out = [];
        $versions = (new SortService($this->repo))->versions($sessionId);
        $latest = $versions !== [] ? $versions[count($versions) - 1] : null;
        if ($latest === null) {
            return [];
        }
        $weekday = (int) date('N', strtotime($date . ' UTC'));
        foreach ($latest->slots as $slot) {
            if ($slot->weekday !== $weekday) continue;
            $sid = $slot->subjectId;
            if (!isset($map[$sid]) || isset($out[$sid])) continue;
            $rec = $recorded[$sid] ?? null;
            $out[$sid] = [
                'subject_id' => $sid,
                'subject' => (string) $slot->subjectName,
                'start' => sprintf('%02d:%02d', intdiv($slot->startMin, 60), $slot->startMin % 60),
                'end' => sprintf('%02d:%02d', intdiv($slot->endMin, 60), $slot->endMin % 60),
                'status' => $rec !== null ? (string) $rec['status'] : null,
                'marked_by' => $rec !== null ? (string) $rec['marked_by'] : null,
            ];
        }
        ksort($out);
        return array_values($out);
    }

    /**
     * Dates with any attendance record, with a status dot for the calendar:
     * green (all present), red (missed), amber (mixed/partial).
     * @return array<string,string>
     */
    public function calendarMarkers(string $sessionId): array
    {
        $st = $this->repo->pdo()->prepare("SELECT on_date, COUNT(*) total, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) attended FROM attendance WHERE session_id = ? GROUP BY on_date");
        $st->execute([$sessionId]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(string) $r['on_date']] = ((int) $r['attended'] === (int) $r['total']) ? 'ok' : (((int) $r['attended'] === 0) ? 'missed' : 'mixed');
        }
        return $out;
    }
}
