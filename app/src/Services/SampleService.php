<?php
declare(strict_types=1);

namespace Ilmu\Services;

use Ilmu\Domain\Image\ImageTools;
use Ilmu\Http\Request;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Files\FileStore;

final class SampleService
{
    public function __construct(
        private readonly Repo $repo,
        private readonly FileStore $files,
        private readonly SessionService $sessions
    ) {
    }

    public function create(Request $request): array
    {
        $session = $this->sessions->create($request, true, ['name' => 'Sample semester', 'days' => 30]);
        $sessionId = (string) $session['id'];
        $pdo = $this->repo->pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE sessions SET semester_start = ?, semester_end = ?, grace_min = 10, folder_depth = 2, consent_at = ? WHERE id = ?')
                ->execute(['2026-09-07', '2026-12-18', time(), $sessionId]);
            $st = $pdo->prepare('INSERT INTO timetable_versions(session_id, effective_from, created_at, source, active) VALUES(?,?,?,?,1)');
            $st->execute([$sessionId, '2026-09-07', time(), 'sample']);
            $versionId = (int) $pdo->lastInsertId();

            $subjects = [
                ['Data Structures', 'CSC2103', 0],
                ['Database Systems', 'CSC2201', 1],
                ['Computer Networks', 'CSC2301', 2],
                ['Mathematics', 'MA2101', 3],
                ['Software Engineering', 'CSC2401', 4],
            ];
            $subjectIds = [];
            foreach ($subjects as [$name, $code, $color]) {
                $st = $pdo->prepare('INSERT INTO subjects(session_id, name, code, color_idx) VALUES(?,?,?,?)');
                $st->execute([$sessionId, $name, $code, $color]);
                $subjectIds[$name] = (int) $pdo->lastInsertId();
            }
            $slots = [
                ['Data Structures', 1, 540, 660],
                ['Database Systems', 1, 660, 780],
                ['Computer Networks', 1, 840, 900],
                ['Mathematics', 1, 910, 960],
                ['Software Engineering', 3, 600, 720],
            ];
            foreach ($slots as [$name, $weekday, $start, $end]) {
                $st = $pdo->prepare('INSERT INTO slots(version_id, subject_id, weekday, start_min, end_min, type) VALUES(?,?,?,?,?,?)');
                $st->execute([$versionId, $subjectIds[$name], $weekday, $start, $end, 'lecture']);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../seed/sample/manifest.json'), true);
        if (!is_array($manifest)) {
            $manifest = [];
        }
        $this->files->sessionDir($sessionId);
        $map = [];
        foreach ($this->repo->subjects($sessionId) as $s) {
            $map[(string) $s['name']] = (int) $s['id'];
        }
        foreach ($manifest as $i => $item) {
            $seed = __DIR__ . '/../../seed/sample/' . (string) ($item['file'] ?? '');
            if (!is_file($seed)) {
                continue;
            }
            $bytes = (string) file_get_contents($seed);
            $photoPath = $this->files->storePhoto($sessionId, $bytes);
            try {
                $thumb = ImageTools::thumbnail($bytes, 320);
                $thumbPath = $this->files->storeThumb($sessionId, $thumb['bytes']);
            } catch (\Throwable) {
                $thumbPath = null;
            }
            $kind = (string) $item['kind'];
            $subjectName = (string) $item['subject'];
            $subjectId = $map[$subjectName] ?? null;
            if ($kind === 'personal') {
                $subjectId = null;
                $bucket = 'personal';
                $method = 'time';
                $confidence = 0.90;
            } elseif ($kind === 'review') {
                $subjectId = null;
                $bucket = 'review';
                $method = 'ai';
                $confidence = null;
            } else {
                $bucket = 'subject';
                $method = $kind === 'ai' ? 'ai' : 'time';
                $confidence = $kind === 'ai' ? 0.95 : 0.97;
            }
            $takenUtc = null;
            if (!empty($item['time']) && !empty($item['date'])) {
                $takenUtc = strtotime($item['date'] . ' ' . $item['time'] . ' UTC');
                if ($takenUtc !== false) {
                    $takenUtc -= 480 * 60;
                } else {
                    $takenUtc = null;
                }
            }
            $reasons = [];
            if ($takenUtc !== null) {
                $reasons[] = 'Taken ' . date('D j M', $takenUtc + 480 * 60) . ', ' . $item['time'] . ' by a camera.';
            }
            if ($kind === 'time') {
                $reasons[] = $subjectName . ' (' . $item['code'] . ') runs on ' . $item['day'] . 's.';
                $reasons[] = 'Placed by time.';
            } elseif ($kind === 'ai') {
                $reasons[] = 'No reliable time on this photo.';
                $evidence = trim((string) $item['body']);
                if (mb_strlen($evidence) > 110) {
                    $evidence = mb_substr($evidence, 0, 110) . '…';
                }
                $reasons[] = 'Read from the photo: "' . $evidence . '".';
                $reasons[] = 'Matched course code ' . $item['code'] . '.';
            } elseif ($kind === 'review') {
                $reasons[] = (string) $item['body'];
                $reasons[] = 'Needs review before it can be placed.';
            } else {
                $reasons[] = (string) $item['body'];
                $reasons[] = 'Outside class hours.';
            }
            $evidence = $kind === 'ai' ? trim((string) $item['body']) : null;
            $this->repo->insertPhoto([
                'session_id' => $sessionId,
                'sha1' => hash('sha1', $bytes . $i),
                'bytes' => strlen($bytes),
                'w' => 1000,
                'h' => 750,
                'file_path' => $photoPath,
                'thumb_path' => $thumbPath,
                'taken_utc' => $takenUtc,
                'tz_offset_min' => 480,
                'time_trust' => $takenUtc !== null ? 'high' : 'none',
                'source_kind' => $kind === 'ai' ? 'messaging' : 'camera',
                'bucket' => $bucket,
                'subject_id' => $subjectId,
                'method' => $method,
                'confidence' => $confidence,
                'near_edge' => 0,
                'reasons' => $reasons,
                'evidence' => $evidence,
                'created_at' => time() - (40 - $i) * 60,
            ]);
        }
        return $this->repo->session($sessionId) ?? [];
    }
}
