<?php
declare(strict_types=1);

namespace Ilmu\Infra\Db;

use PDO;

final class Repo
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** True for the transient SQLite lock errors that are safe to retry. */
    public static function isBusy(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());
        return str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked')
            || str_contains($message, 'sqlite_busy')
            || str_contains($message, 'sqlstate[hy000]: general error: 5');
    }

    /**
     * Run a short write transaction with exponential backoff on SQLite locks.
     * Callers must keep the closure to database work only — never an AI call.
     *
     * @template T
     * @param callable(PDO):T $work
     * @return T
     */
    public function transaction(callable $work, int $attempts = 5): mixed
    {
        $last = null;
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            // Shared hosting can expose SQLite's WAL lock as an immediate
            // SQLITE_BUSY instead of waiting for busy_timeout. An OS-level
            // writer lock makes two browser tabs queue instead of collide.
            try {
                $lock = $this->acquireWriteLock();
            } catch (\Throwable $lockError) {
                $last = $lockError;
                if ($attempt < $attempts - 1 && self::isBusy($lockError)) {
                    usleep(200000 * (1 << $attempt));
                    continue;
                }
                throw $lockError;
            }
            $started = false;
            try {
                // BEGIN IMMEDIATE takes the write lock before any read. A
                // deferred BEGIN can fail with SQLITE_BUSY_SNAPSHOT instantly
                // when another tab committed after our earlier SELECT.
                $this->pdo->exec('PRAGMA busy_timeout=30000');
                $this->pdo->exec('BEGIN IMMEDIATE');
                $started = true;
                $result = $work($this->pdo);
                $this->pdo->exec('COMMIT');
                $started = false;
                return $result;
            } catch (\Throwable $e) {
                if ($started) {
                    try {
                        $this->pdo->exec('ROLLBACK');
                    } catch (\Throwable) {
                    }
                }
                $last = $e;
                if ($attempt < $attempts - 1 && self::isBusy($e)) {
                    if ($lock !== null) {
                        @flock($lock, LOCK_UN);
                        @fclose($lock);
                        $lock = null;
                    }
                    // 200ms, 400ms, 800ms, 1600ms, 3200ms.
                    usleep(200000 * (1 << $attempt));
                    continue;
                }
                throw $e;
            } finally {
                if ($lock !== null) {
                    @flock($lock, LOCK_UN);
                    @fclose($lock);
                }
            }
        }
        throw $last ?? new \RuntimeException('Database write failed');
    }

    /**
     * Run short autocommit writes under the cross-process writer lock. This is
     * deliberately transaction-free: shared-host SQLite can leave a writer
     * lock behind when two BEGIN IMMEDIATE statements overlap, but individual
     * INSERT/UPDATE statements release the lock immediately.
     *
     * @template T
     * @param callable(PDO):T $work
     * @return T
     */
    public function locked(callable $work, int $attempts = 8): mixed
    {
        $last = null;
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $lock = null;
            try {
                $lock = $this->acquireWriteLock();
                $this->pdo->exec('PRAGMA busy_timeout=30000');
                return $work($this->pdo);
            } catch (\Throwable $e) {
                $last = $e;
                if ($attempt < $attempts - 1 && self::isBusy($e)) {
                    if ($lock !== null) {
                        @flock($lock, LOCK_UN);
                        @fclose($lock);
                        $lock = null;
                    }
                    usleep(200000 * (1 << min(4, $attempt)));
                    continue;
                }
                throw $e;
            } finally {
                if ($lock !== null) {
                    @flock($lock, LOCK_UN);
                    @fclose($lock);
                }
            }
        }
        throw $last ?? new \RuntimeException('Database write failed');
    }

    /** @return resource|null */
    private function acquireWriteLock()
    {
        try {
            $st = $this->pdo->query('PRAGMA database_list');
            $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
            $path = (string) ($row['file'] ?? '');
            if ($path === '') {
                return null;
            }
            $handle = @fopen($path . '.writelock', 'c');
            if ($handle === false) {
                return null;
            }
            $deadline = microtime(true) + 20.0;
            while (!@flock($handle, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    @fclose($handle);
                    throw new \RuntimeException('database is locked');
                }
                usleep(50000);
            }
            return $handle;
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getMessage() === 'database is locked') {
                throw $e;
            }
            return null;
        }
    }

    public function session(string $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM sessions WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function createSession(array $data): void
    {
        $st = $this->pdo->prepare('INSERT INTO sessions(id, csrf_token, created_at, expires_at, locale, timezone, is_sample, is_test, grace_min, ip_hash, ua_class, name, workspace_id, is_semester, last_opened_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([
            $data['id'], $data['csrf_token'], $data['created_at'], $data['expires_at'],
            $data['locale'], $data['timezone'], $data['is_sample'], $data['is_test'],
            $data['grace_min'], $data['ip_hash'], $data['ua_class'],
            $data['name'] ?? 'My semester', $data['workspace_id'] ?? null, $data['is_semester'] ?? 1, $data['last_opened_at'] ?? time(),
        ]);
    }

    public function updateSession(string $id, array $fields): void
    {
        $allowed = ['consent_at', 'reviewed_at', 'exported_at', 'semester_start', 'semester_end', 'grace_min', 'folder_depth', 'locale', 'timezone', 'clock_shift_dismissed', 'name', 'workspace_id', 'is_semester', 'last_opened_at'];
        $sets = [];
        $vals = [];
        foreach ($fields as $k => $v) {
            if (in_array($k, $allowed, true)) {
                $sets[] = $k . ' = ?';
                $vals[] = $v;
            }
        }
        if ($sets === []) {
            return;
        }
        $vals[] = $id;
        $st = $this->pdo->prepare('UPDATE sessions SET ' . implode(', ', $sets) . ' WHERE id = ?');
        $st->execute($vals);
    }

    /** @return array<int,array<string,mixed>> */
    public function semesters(string $workspaceId): array
    {
        $st = $this->pdo->prepare('SELECT s.*,
            (SELECT COUNT(*) FROM photos p WHERE p.session_id = s.id) photos,
            (SELECT COUNT(*) FROM photos p WHERE p.session_id = s.id AND p.bucket = \'review\') review,
            (SELECT COUNT(*) FROM subjects su WHERE su.session_id = s.id AND su.retired = 0) subjects
            FROM sessions s WHERE s.workspace_id = ? AND s.is_semester = 1
            ORDER BY COALESCE(s.last_opened_at, s.created_at) DESC');
        $st->execute([$workspaceId]);
        return $st->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public function folderPhotos(string $sessionId, string $bucket, ?int $subjectId, int $limit = 500): array
    {
        if ($bucket === 'subject' && $subjectId !== null) {
            return $this->photos($sessionId, 'subject', $subjectId, $limit);
        }
        return $this->photos($sessionId, $bucket, null, $limit);
    }

    /** @return array<int,int> */
    public function coverPhotoIds(string $sessionId, int $limit = 3): array
    {
        $st = $this->pdo->prepare('SELECT id FROM photos WHERE session_id = ? AND set_aside = 0 ORDER BY COALESCE(taken_utc, created_at) DESC LIMIT ' . max(1, min(6, $limit)));
        $st->execute([$sessionId]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function deleteSession(string $id): void
    {
        $st = $this->pdo->prepare('DELETE FROM sessions WHERE id = ?');
        $st->execute([$id]);
    }

    public function expiredSessions(): array
    {
        $st = $this->pdo->query('SELECT id FROM sessions WHERE expires_at < ' . time());
        return $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    public function subjects(string $sessionId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM subjects WHERE session_id = ? ORDER BY color_idx, name');
        $st->execute([$sessionId]);
        return $st->fetchAll();
    }

    public function subjectMap(string $sessionId): array
    {
        $out = [];
        foreach ($this->subjects($sessionId) as $s) {
            $out[(int) $s['id']] = ['name' => $s['name'], 'code' => $s['code']];
        }
        return $out;
    }

    public function versions(string $sessionId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM timetable_versions WHERE session_id = ? ORDER BY effective_from');
        $st->execute([$sessionId]);
        $versions = $st->fetchAll();
        $slotSt = $this->pdo->prepare('SELECT sl.*, su.name AS subject_name, su.code AS subject_code FROM slots sl JOIN subjects su ON su.id = sl.subject_id JOIN timetable_versions tv ON tv.id = sl.version_id WHERE tv.session_id = ? ORDER BY sl.weekday, sl.start_min');
        $slotSt->execute([$sessionId]);
        $slots = $slotSt->fetchAll();
        foreach ($versions as &$v) {
            $v['slots'] = array_values(array_filter($slots, fn ($s) => (int) $s['version_id'] === (int) $v['id']));
        }
        return $versions;
    }

    public function overrides(string $sessionId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM overrides WHERE session_id = ? ORDER BY on_date, start_min');
        $st->execute([$sessionId]);
        return $st->fetchAll();
    }

    public function photos(string $sessionId, ?string $bucket = null, ?int $subjectId = null, int $limit = 500, int $offset = 0): array
    {
        $sql = 'SELECT p.*, s.name AS subject_name, s.code AS subject_code, s.color_idx FROM photos p LEFT JOIN subjects s ON s.id = p.subject_id WHERE p.session_id = ?';
        $args = [$sessionId];
        if ($bucket !== null) {
            $sql .= ' AND p.bucket = ?';
            $args[] = $bucket;
        }
        if ($subjectId !== null) {
            $sql .= ' AND p.subject_id = ?';
            $args[] = $subjectId;
        }
        $sql .= ' AND p.set_aside = 0 ORDER BY COALESCE(p.taken_utc, p.created_at) ASC, p.id ASC LIMIT ' . max(1, min(1000, $limit)) . ' OFFSET ' . max(0, $offset);
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }

    /** Files in the Recycle Bin, newest deletion first. */
    public function photosTrashed(string $sessionId, int $limit = 500): array
    {
        $sql = 'SELECT p.*, s.name AS subject_name, s.code AS subject_code, s.color_idx FROM photos p LEFT JOIN subjects s ON s.id = p.subject_id WHERE p.session_id = ? AND p.set_aside = 1 ORDER BY COALESCE(p.trashed_at, p.created_at) DESC, p.id DESC LIMIT ' . max(1, min(1000, $limit));
        $st = $this->pdo->prepare($sql);
        $st->execute([$sessionId]);
        return $st->fetchAll();
    }

    public function photo(string $sessionId, int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT p.*, s.name AS subject_name, s.code AS subject_code FROM photos p LEFT JOIN subjects s ON s.id = p.subject_id WHERE p.session_id = ? AND p.id = ?');
        $st->execute([$sessionId, $id]);
        return $st->fetch() ?: null;
    }

    public function photoById(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT p.*, s.name AS subject_name, s.code AS subject_code FROM photos p LEFT JOIN subjects s ON s.id = p.subject_id WHERE p.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function photoCount(string $sessionId): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM photos WHERE session_id = ? AND set_aside = 0');
        $st->execute([$sessionId]);
        return (int) $st->fetchColumn();
    }

    public function counts(string $sessionId): array
    {
        $st = $this->pdo->prepare("SELECT bucket, method, COUNT(*) AS n FROM photos WHERE session_id = ? AND set_aside = 0 GROUP BY bucket, method");
        $st->execute([$sessionId]);
        $out = ['total' => 0, 'subject_time' => 0, 'subject_ai' => 0, 'personal' => 0, 'documents' => 0, 'review' => 0, 'manual' => 0, 'trash' => 0];
        foreach ($st->fetchAll() as $row) {
            $n = (int) $row['n'];
            $out['total'] += $n;
            if ($row['bucket'] === 'subject') {
                $out[$row['method'] === 'time' ? 'subject_time' : 'subject_ai'] += $n;
            } elseif ($row['bucket'] === 'personal') {
                $out['personal'] += $n;
            } elseif ($row['bucket'] === 'documents') {
                $out['documents'] += $n;
            } else {
                $out['review'] += $n;
            }
            if ($row['method'] === 'manual') {
                $out['manual'] += $n;
            }
        }
        $trash = $this->pdo->prepare('SELECT COUNT(*) FROM photos WHERE session_id = ? AND set_aside = 1');
        $trash->execute([$sessionId]);
        $out['trash'] = (int) $trash->fetchColumn();
        return $out;
    }

    public function insertPhoto(array $p): int
    {
        $params = [
            $p['session_id'], $p['sha1'], $p['bytes'], $p['mime'] ?? null, $p['w'] ?? null, $p['h'] ?? null,
            $p['file_path'] ?? null, $p['thumb_path'] ?? null, $p['phash'] ?? null, $p['blur_score'] ?? null, $p['title'] ?? null,
            $p['taken_utc'] ?? null, $p['tz_offset_min'] ?? null, $p['time_trust'], $p['source_kind'],
            $p['bucket'], $p['subject_id'] ?? null, $p['method'], $p['confidence'] ?? null,
            !empty($p['near_edge']) ? 1 : 0, json_encode($p['reasons'] ?? []), $p['evidence'] ?? null,
            $p['week_no'] ?? null, $p['doc_kind'] ?? null, $p['doc_date'] ?? null, $p['orig_name'] ?? null,
            $p['created_at'] ?? time(),
        ];
        for ($attempt = 0; $attempt < 6; $attempt++) {
            try {
                $st = $this->pdo->prepare('INSERT INTO photos(session_id, sha1, bytes, mime, w, h, file_path, thumb_path, phash, blur_score, title, taken_utc, tz_offset_min, time_trust, source_kind, bucket, subject_id, method, confidence, near_edge, reasons_json, evidence, week_no, doc_kind, doc_date, orig_name, created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute($params);
                return (int) $this->pdo->lastInsertId();
            } catch (\PDOException $e) {
                if ($attempt < 5 && self::isBusy($e)) { usleep(150000 * (1 << $attempt)); continue; }
                throw $e;
            }
        }
        throw new \RuntimeException('Could not insert photo');
    }

    public function updatePhoto(int $id, array $fields): void
    {
        $allowed = ['bucket', 'subject_id', 'method', 'confidence', 'near_edge', 'reasons_json', 'evidence', 'verify_state', 'set_aside', 'trashed_at', 'dup_group', 'blur_score', 'time_trust', 'source_kind', 'taken_utc', 'tz_offset_min', 'file_path', 'thumb_path', 'phash', 'title', 'dropbox_synced', 'mime', 'week_no', 'doc_kind', 'doc_date', 'orig_name', 'name_base', 'extension', 'category', 'week_source', 'date_source', 'subject_source', 'source_provider', 'source_path', 'pages_total', 'pages_read', 'text_chars', 'ai_model', 'ai_status', 'meta_json', 'text_preview'];
        $sets = [];
        $vals = [];
        foreach ($fields as $k => $v) {
            if (in_array($k, $allowed, true)) {
                $sets[] = $k . ' = ?';
                $vals[] = $v;
            }
        }
        if ($sets === []) {
            return;
        }
        $vals[] = $id;
        for ($attempt = 0; $attempt < 6; $attempt++) {
            try {
                $st = $this->pdo->prepare('UPDATE photos SET ' . implode(', ', $sets) . ' WHERE id = ?');
                $st->execute($vals);
                return;
            } catch (\PDOException $e) {
                if ($attempt < 5 && self::isBusy($e)) { usleep(150000 * (1 << $attempt)); continue; }
                throw $e;
            }
        }
    }

    public function addEvent(string $sessionId, int $photoId, string $actor, array $before, array $after): void
    {
        $st = $this->pdo->prepare('INSERT INTO photo_events(session_id, photo_id, at, actor, before_json, after_json, undone) VALUES(?,?,?,?,?,?,0)');
        $st->execute([$sessionId, $photoId, time(), $actor, json_encode($before), json_encode($after)]);
    }

    public function lastEvent(string $sessionId, bool $includeUndone = false): ?array
    {
        $sql = 'SELECT * FROM photo_events WHERE session_id = ?' . ($includeUndone ? '' : ' AND undone = 0') . ' ORDER BY id DESC LIMIT 1';
        $st = $this->pdo->prepare($sql);
        $st->execute([$sessionId]);
        return $st->fetch() ?: null;
    }

    public function markEventUndone(int $id, int $undone): void
    {
        $st = $this->pdo->prepare('UPDATE photo_events SET undone = ? WHERE id = ?');
        $st->execute([$undone, $id]);
    }

    public function setting(string $key, ?string $default = null): ?string
    {
        $st = $this->pdo->prepare('SELECT value FROM settings WHERE key = ?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : (string) $v;
    }

    public function setSetting(string $key, string $value): void
    {
        $st = $this->pdo->prepare('INSERT INTO settings(key, value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
        $st->execute([$key, $value]);
    }

    public function addEventLog(?string $sessionId, string $name, int $n = 1): void
    {
        $st = $this->pdo->prepare('INSERT INTO events(ts, session_id, name, n) VALUES(?,?,?,?)');
        $st->execute([time(), $sessionId, $name, $n]);
    }

    public function addBenchmarkRun(array $r): int
    {
        $st = $this->pdo->prepare('INSERT INTO benchmark_runs(ts, label, n, correct, wrong, review, ms) VALUES(?,?,?,?,?,?,?)');
        $st->execute([time(), $r['label'] ?? '', $r['n'] ?? 0, $r['correct'] ?? 0, $r['wrong'] ?? 0, $r['review'] ?? 0, $r['ms'] ?? 0]);
        return (int) $this->pdo->lastInsertId();
    }

    public function addBenchmarkItem(int $runId, string $key, string $truth, string $predicted, string $method): void
    {
        $st = $this->pdo->prepare('INSERT INTO benchmark_items(run_id, item_key, truth, predicted, method) VALUES(?,?,?,?,?)');
        $st->execute([$runId, $key, $truth, $predicted, $method]);
    }
}
