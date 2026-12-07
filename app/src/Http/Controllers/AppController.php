<?php
declare(strict_types=1);

namespace Ilmu\Http\Controllers;

use Ilmu\Config;
use Ilmu\Domain\Sort\ClockShiftDetector;
use Ilmu\Domain\Timetable\IcsParser;
use Ilmu\Domain\Sort\SortResult;
use Ilmu\Domain\Sort\TimeUtil;
use Ilmu\Domain\Sort\WeekCalculator;
use Ilmu\Domain\Image\ImageTools;
use Ilmu\Http\Request;
use Ilmu\Http\Response;
use Ilmu\Http\View;
use Ilmu\I18n;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Files\FileStore;
use Ilmu\Infra\Files\DocumentText;
use Ilmu\Services\ExportService;
use Ilmu\Services\ImportService;
use Ilmu\Services\AiService;
use Ilmu\Services\AuthService;
use Ilmu\Infra\Dbx\DropboxAuthException;
use Ilmu\Infra\Dbx\DropboxClient;
use Ilmu\Infra\Ilmu\AiException;
use Ilmu\Services\SampleService;
use Ilmu\Services\SessionService;
use Ilmu\Services\SortCascade;
use Ilmu\Services\SortService;
use Ilmu\Services\TimetableService;
use Ilmu\Services\UploadService;

final class AppController
{
    public function __construct(
        private readonly Repo $repo,
        private readonly FileStore $files,
        private readonly SessionService $sessions,
        private readonly SortService $sorter,
        private readonly TimetableService $timetable,
        private readonly UploadService $uploader,
        private readonly ExportService $exporter,
        private readonly SampleService $sample,
        private readonly ImportService $importer,
        private readonly AiService $ai
    ) {
    }

    public function landing(Request $request): void
    {
        $workspace = $this->sessions->workspaceId($request);
        $semesters = $this->repo->semesters($workspace);
        $currentId = (string) ($_COOKIE[SessionService::COOKIE] ?? '');
        foreach ($semesters as &$sem) {
            $sem['cover_ids'] = $this->repo->coverPhotoIds((string) $sem['id'], 3);
            $sem['is_current'] = hash_equals((string) $sem['id'], $currentId);
        }
        unset($sem);
        $flash = null;
        if ($request->query['deleted'] ?? false) {
            $flash = ['type' => 'success', 'message' => View::t('home.deleted')];
        } elseif ($request->query['expired'] ?? false) {
            $flash = ['type' => 'info', 'message' => 'Your session ended. Pick a semester below to continue — or start a new one in a tap.'];
        } elseif ($request->query['notfound'] ?? false) {
            $flash = ['type' => 'error', 'message' => 'That semester is not available on this device. Create a new one.'];
        }
        $current = $this->sessions->current($request);
        // First-time visitors (no semesters yet) get the marketing landing page
        // with the product mockup; returning users get their semester dashboard.
        $view = ($semesters === [] && $current === null) || empty($GLOBALS['current_user']) ? 'landing' : 'home';
        $folders = $current !== null ? $this->semesterFolders((string) $current['id']) : [];
        View::render($view, ['title' => View::t('home.title'), 'session' => null, 'step' => 0, 'flash' => $flash, 'semesters' => $semesters, 'currentSession' => $current, 'currentCounts' => $current !== null ? $this->repo->counts((string) $current['id']) : null, 'folders' => $folders, 'dbxAccount' => (new DropboxClient($this->repo->pdo()))->account($workspace)]);
    }

    public function createSession(Request $request): void
    {
        if (empty($GLOBALS['current_user'])) {
            if ($request->wantsJson()) {
                Response::error('E_AUTH_REQUIRED', 'err.auth_required', 401);
            } else {
                Response::redirect('/auth/login?next=/');
            }
            return;
        }
        $this->throttleSession($request);
        $name = trim((string) ($request->post['name'] ?? $request->json()['name'] ?? 'My semester'));
        $name = $name !== '' ? mb_substr($name, 0, 80) : 'My semester';
        $session = $this->sessions->create($request, false, ['name' => $name, 'days' => 30]);
        $start = trim((string) ($request->post['semester_start'] ?? ''));
        $end = trim((string) ($request->post['semester_end'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) && $start < $end) {
            $this->repo->updateSession((string) $session['id'], ['semester_start' => $start, 'semester_end' => $end]);
            $session['semester_start'] = $start;
            $session['semester_end'] = $end;
        }
        if ($request->wantsJson()) {
            Response::json(['session' => ['id' => $session['id'], 'csrf' => $session['csrf_token'], 'expires_at' => (int) $session['expires_at'], 'name' => $session['name']]]);
        } else {
            Response::redirect('/semester');
        }
    }

    public function sampleSession(Request $request): void
    {
        if (empty($GLOBALS['current_user'])) {
            if ($request->wantsJson()) {
                Response::error('E_AUTH_REQUIRED', 'err.auth_required', 401);
            } else {
                Response::redirect('/auth/login?next=/');
            }
            return;
        }
        $this->throttleSession($request);
        $this->sample->create($request);
        if ($request->wantsJson()) {
            Response::json(['ok' => true]);
        } else {
            Response::redirect('/semester');
        }
    }

    public function openSemester(Request $request, array $params): void
    {
        $session = $this->sessions->open($request, (string) ($params['id'] ?? ''));
        if ($session === null) {
            Response::redirect('/?notfound=1');
            return;
        }
        Response::redirect('/semester');
    }

    public function semester(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $this->renderSemester($session, $request);
    }

    public function updateSemester(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $name = trim((string) ($request->post['name'] ?? ''));
        $start = trim((string) ($request->post['semester_start'] ?? ''));
        $end = trim((string) ($request->post['semester_end'] ?? ''));
        $errors = [];
        if ($name === '') {
            $errors[] = 'Give the semester a name.';
        } elseif (mb_strlen($name) > 80) {
            $errors[] = 'Keep the semester name to 80 characters or fewer.';
        }
        if ($start !== '' && !$this->validDate($start)) {
            $errors[] = 'Enter a valid semester start date, or leave it empty.';
        }
        if ($end !== '' && !$this->validDate($end)) {
            $errors[] = 'Enter a valid semester end date, or leave it empty.';
        }
        if ($start !== '' && $end !== '' && $start >= $end) {
            $errors[] = 'The end date must be after the start date.';
        }
        if ($errors !== []) {
            $this->renderSemester($this->repo->session((string) $session['id']) ?? $session, $request, $errors);
            return;
        }
        $this->repo->updateSession((string) $session['id'], [
            'name' => mb_substr($name, 0, 80),
            'semester_start' => $start !== '' ? $start : null,
            'semester_end' => $end !== '' ? $end : null,
        ]);
        $this->sorter->resortSession((string) $session['id']);
        Response::redirect('/semester?saved=1');
    }

    public function deleteSemester(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $this->sessions->purge((string) $session['id']);
        $this->sessions->clearCookie();
        Response::redirect('/?deleted=1');
    }

    private function renderSemester(array $session, Request $request, array $errors = []): void
    {
        $sessionId = (string) $session['id'];
        $counts = $this->repo->counts($sessionId);
        $folders = $this->semesterFolders($sessionId);
        View::render('semester', [
            'title' => (string) ($session['name'] ?: 'Semester'),
            'session' => $session,
            'step' => 0,
            'counts' => $counts,
            'folders' => $folders,
            'uploaded' => (int) ($request->query['uploaded'] ?? 0),
            'saved' => (bool) ($request->query['saved'] ?? false),
            'errors' => $errors,
            'flash' => null,
        ]);
    }

    private function validDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    public function calendar(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $sessionId = (string) $session['id'];
        $rawPhotos = $this->repo->photos($sessionId, null, null, 1000);
        $photos = [];
        $latestMonth = date('Y-m');
        foreach ($rawPhotos as $p) {
            $p = $this->decorate($p, $session['semester_start'] ?? null);
            $p['local_date'] = $p['taken_local'] !== null ? substr((string) $p['taken_local'], 0, 10) : 'undated';
            if ($p['local_date'] !== 'undated' && $p['local_date'] > $latestMonth) {
                $latestMonth = substr($p['local_date'], 0, 7);
            }
            $photos[] = $p;
        }
        // Default to the month of the newest photo when there is one.
        $newest = null;
        $newestDate = null;
        foreach ($photos as $p) {
            if ($p['taken_utc'] !== null && ($newest === null || (int) $p['taken_utc'] > $newest)) {
                $newest = (int) $p['taken_utc'];
                $newestDate = $p['local_date'];
            }
        }
        if ($newestDate !== null && $newestDate !== 'undated') {
            $latestMonth = substr($newestDate, 0, 7);
        }
        $month = (string) ($request->query['month'] ?? $latestMonth);
        if (!preg_match('/^\d{4}-\d{2}$/', $month) || !checkdate((int) substr($month, 5, 2), 1, (int) substr($month, 0, 4))) {
            $month = $latestMonth;
        }
        $folders = $this->semesterFolders($sessionId);
        $filter = (string) ($request->query['subject'] ?? 'all');
        $validFilters = ['all', 'personal', 'review'];
        foreach ($folders as $f) {
            if ($f['type'] === 'subject') {
                $validFilters[] = $f['key'];
            }
        }
        if (!in_array($filter, $validFilters, true)) {
            $filter = 'all';
        }
        $filtered = array_values(array_filter($photos, function ($p) use ($filter) {
            if ($filter === 'all') return true;
            if ($filter === 'personal') return $p['bucket'] === 'personal';
            if ($filter === 'review') return $p['bucket'] === 'review';
            return $p['bucket'] === 'subject' && 'subject-' . (int) $p['subject_id'] === $filter;
        }));
        $byDate = [];
        $undated = [];
        foreach ($filtered as $p) {
            if ($p['local_date'] === 'undated') {
                $undated[] = $p;
            } else {
                $byDate[$p['local_date']][] = $p;
            }
        }
        $selected = (string) ($request->query['date'] ?? '');
        if ($selected !== '' && $selected !== 'undated') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selected) || !checkdate((int) substr($selected, 5, 2), (int) substr($selected, 8, 2), (int) substr($selected, 0, 4))) {
                $selected = '';
            } else {
                $month = substr($selected, 0, 7);
            }
        }
        $first = new \DateTimeImmutable($month . '-01');
        $start = $first->modify('-' . ((int) $first->format('N') - 1) . ' days');
        $grid = [];
        for ($i = 0; $i < 42; $i++) {
            $d = $start->modify('+' . $i . ' days');
            $date = $d->format('Y-m-d');
            $dayPhotos = $byDate[$date] ?? [];
            $dots = [];
            foreach ($dayPhotos as $dp) {
                if ($dp['bucket'] === 'subject' && $dp['subject_id'] !== null) {
                    $color = null;
                    foreach ($folders as $f) {
                        if ($f['type'] === 'subject' && (int) $f['subject_id'] === (int) $dp['subject_id']) {
                            $color = 'var(--c' . (((int) $f['color_idx'] % 8) + 1) . ')';
                            break;
                        }
                    }
                    $dots[] = $color ?: 'var(--c1)';
                } elseif ($dp['bucket'] === 'review') {
                    $dots[] = 'var(--warning)';
                } else {
                    $dots[] = 'var(--c8)';
                }
            }
            $grid[] = [
                'date' => $date,
                'day' => (int) $d->format('j'),
                'in_month' => $d->format('Y-m') === $month,
                'count' => count($dayPhotos),
                'dots' => array_slice(array_values(array_unique($dots)), 0, 3),
            ];
        }
        $monthTotal = 0;
        foreach ($grid as $cell) {
            if ($cell['in_month']) {
                $monthTotal += $cell['count'];
            }
        }
        $selectedPhotos = [];
        if ($selected === 'undated') {
            $selectedPhotos = $undated;
        } elseif ($selected !== '') {
            $selectedPhotos = $byDate[$selected] ?? [];
        }
        View::render('calendar', [
            'title' => 'Photo calendar',
            'session' => $session,
            'step' => 0,
            'folders' => $folders,
            'month' => $month,
            'monthLabel' => $first->format('F Y'),
            'prevMonth' => $first->modify('-1 month')->format('Y-m'),
            'nextMonth' => $first->modify('+1 month')->format('Y-m'),
            'grid' => $grid,
            'filter' => $filter,
            'selected' => $selected,
            'selectedPhotos' => $selectedPhotos,
            'undated' => $undated,
            'total' => count($photos),
            'filteredTotal' => count($filtered),
            'monthTotal' => $monthTotal,
            'flash' => null,
        ]);
    }

    public function folder(Request $request, array $params): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $key = (string) ($params['key'] ?? '');
        $folder = $this->folderData((string) $session['id'], $key);
        if ($folder === null) {
            Response::redirect('/semester');
            return;
        }
        View::render('folder', [
            'title' => $folder['name'],
            'session' => $session,
            'step' => 0,
            'folder' => $folder,
            'folders' => $this->semesterFolders((string) $session['id']),
            'uploaded' => (int) ($request->query['uploaded'] ?? 0),
            'renamed' => isset($request->query['renamed']) ? (string) $request->query['renamed'] : null,
            'flash' => null,
        ]);
    }

    public function uploadFolder(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $target = (string) ($request->post['target'] ?? '');
        $files = $request->files['photos'] ?? $request->files;
        if (!is_array($files) || !isset($files['name'])) {
            if ($request->wantsJson() || (string) ($request->post['_json'] ?? '') === '1') {
                Response::json(['ok' => false, 'error' => ['code' => 'E_NO_FILES', 'message' => 'Choose at least one file.']], 422);
            } else {
                Response::redirect('/semester');
            }
            return;
        }
        $names = is_array($files['name']) ? $files['name'] : [$files['name']];
        $fullPaths = is_array($files['full_path'] ?? null) ? $files['full_path'] : [];
        $meta = [];
        foreach ($names as $idx => $name) {
            $folder = '';
            if (isset($fullPaths[$idx]) && str_contains((string) $fullPaths[$idx], '/')) {
                $folder = dirname((string) $fullPaths[$idx]);
            }
            // Classify the name the same way the advanced uploader does, so a
            // Chrome screenshot is treated as a screenshot (not a camera photo).
            $nameClass = 'unknown';
            if (preg_match('/screen[\s_-]?shot|screenshot/i', (string) $name)) {
                $nameClass = 'screenshot';
            } elseif (preg_match('/whatsapp|IMG-\d{8}-WA/i', (string) $name)) {
                $nameClass = 'messaging';
            } elseif (preg_match('/^(IMG|DSC|PXL|MVIMG|VID)[_-]/i', (string) $name)) {
                $nameClass = 'camera';
            }
            $meta[] = ['path' => 'b', 'sha1' => '', 'offset_min' => 480, 'name_class' => $nameClass, 'last_modified' => 0, 'orig_name' => (string) $name, 'folder' => $folder];
        }
                $this->enableDropboxStorageIfAvailable($this->sessions->workspaceId($request));
        $sessionId = (string) $session['id'];
        $result = $this->uploader->handle($sessionId, ['photos' => $files], json_encode($meta), $target);
        $this->repo->updateSession($sessionId, ['consent_at' => $session['consent_at'] ?: time()]);
        $uploadedIds = [];
        foreach ($result['uploaded'] as $row) {
            if (isset($row['id']) && (int) $row['id'] > 0) {
                $uploadedIds[] = (int) $row['id'];
            }
        }
        $queued = 0;
        try {
            $queued = $this->ai->enqueuePhotoJobs($sessionId, $uploadedIds);
        } catch (\Throwable) {
        }
        $n = count($result['uploaded']);
        $wantsJson = $request->wantsJson()
            || str_contains(strtolower($request->header('Accept')), 'application/json')
            || (string) ($request->post['_json'] ?? '') === '1';
        if ($wantsJson) {
            $ids = [];
            foreach ($result['uploaded'] as $row) {
                if (isset($row['id']) && (int) $row['id'] > 0) {
                    $ids[] = (int) $row['id'];
                }
            }
            Response::json([
                'ok' => true,
                'uploaded' => $n,
                'ids' => $ids,
                'duplicates' => (int) ($result['duplicates'] ?? 0),
                'errors' => array_values($result['errors'] ?? []),
                'counts' => $result['counts'] ?? $this->repo->counts($sessionId),
                'queued' => $queued,
                'ai' => $this->ai->enabled(),
            ]);
            return;
        }
        $back = $target !== '' && $target !== 'review' ? '/folder/' . rawurlencode($target) : '/semester';
        Response::redirect($back . '?uploaded=' . $n);
    }

    public function createFolder(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $name = trim((string) ($request->post['name'] ?? ''));
        $code = trim((string) ($request->post['code'] ?? ''));
        $topics = trim((string) ($request->post['topics'] ?? ''));
        if ($name === '') {
            $this->renderSemester($session, $request, ['Give the folder a name.']);
            return;
        }
        $color = max(0, min(7, (int) ($request->post['color_idx'] ?? 0)));
        try {
            $st = $this->repo->pdo()->prepare('INSERT INTO subjects(session_id, name, code, short_name, color_idx, retired, custom, topics) VALUES(?,?,?,?,?,0,1,?)');
            $st->execute([(string) $session['id'], mb_substr($name, 0, 80), $code !== '' ? mb_substr($code, 0, 20) : null, null, $color, $topics !== '' ? mb_substr($topics, 0, 300) : null]);
        } catch (\Throwable) {
            $this->renderSemester($session, $request, ['A folder with that name already exists.']);
            return;
        }
        $back = $this->safeReturnTo((string) ($request->post['return_to'] ?? ''));
        Response::redirect(($back !== '' ? $back : '/semester') . (str_contains($back, '?') ? '&' : '?') . 'created=1');
    }

    /** Only allow an internal path to be used as a post-action redirect. */
    private function safeReturnTo(string $path): string
    {
        $path = trim($path);
        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '';
        }
        return $path;
    }

    public function renameFolder(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $id = (int) ($request->post['folder_id'] ?? 0);
        $name = trim((string) ($request->post['name'] ?? ''));
        $code = trim((string) ($request->post['code'] ?? ''));
        $topics = trim((string) ($request->post['topics'] ?? ''));
        if ($id <= 0 || $name === '') {
            Response::redirect('/semester');
            return;
        }
        $st = $this->repo->pdo()->prepare('UPDATE subjects SET name = ?, code = ?, topics = ? WHERE id = ? AND session_id = ?');
        $back = $this->safeReturnTo((string) ($request->post['return_to'] ?? ''));
        try {
            $st->execute([mb_substr($name, 0, 80), $code !== '' ? mb_substr($code, 0, 20) : null, $topics !== '' ? mb_substr($topics, 0, 300) : null, $id, (string) $session['id']]);
        } catch (\Throwable) {
            Response::redirect($back !== '' ? $back : ('/folder/subject-' . $id . '?renamed=0'));
            return;
        }
        Response::redirect($back !== '' ? $back : ('/folder/subject-' . $id . '?renamed=1'));
    }

    public function deleteFolder(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $id = (int) ($request->post['folder_id'] ?? 0);
        $sessionId = (string) $session['id'];
        $valid = false;
        foreach ($this->repo->subjects($sessionId) as $subject) {
            if ((int) $subject['id'] === $id) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            Response::redirect('/semester');
            return;
        }
        // Keep the files: deleting a folder moves its files to the Recycle
        // Bin, where the student can restore them or empty the bin.
        $this->repo->pdo()->prepare("UPDATE photos SET set_aside = 1, trashed_at = ?, bucket = 'documents', subject_id = NULL, reasons_json = ? WHERE session_id = ? AND subject_id = ? AND set_aside = 0")
            ->execute([time(), json_encode(['Course folder deleted. File moved to the Recycle Bin.']), $sessionId, $id]);
        $this->repo->pdo()->prepare('DELETE FROM subjects WHERE id = ? AND session_id = ?')->execute([$id, $sessionId]);
        $back = $this->safeReturnTo((string) ($request->post['return_to'] ?? ''));
        Response::redirect(($back !== '' ? $back : '/semester') . (str_contains($back, '?') ? '&' : '?') . 'deleted=1');
    }

    private function semesterFolders(string $sessionId): array
    {
        $counts = $this->repo->counts($sessionId);
        $subjects = $this->repo->subjects($sessionId);
        $photos = $this->repo->photos($sessionId, null, null, 1000);
        $byFolder = [];
        foreach ($photos as $p) {
            $key = $p['bucket'] === 'subject' && $p['subject_id'] !== null ? 'subject-' . $p['subject_id'] : $p['bucket'];
            $byFolder[$key][] = $p;
        }
        $folders = [];
        foreach ($subjects as $s) {
            $key = 'subject-' . (int) $s['id'];
            $list = $byFolder[$key] ?? [];
            $folders[] = [
                'key' => $key,
                'type' => 'subject',
                'subject_id' => (int) $s['id'],
                'name' => (string) $s['name'],
                'code' => $s['code'],
                'topics' => (string) ($s['topics'] ?? ''),
                'color_idx' => (int) $s['color_idx'],
                'count' => count($list),
                'covers' => array_slice(array_map(fn ($p) => (int) $p['id'], $list), 0, 3),
            ];
        }
        $folders[] = ['key' => 'documents', 'type' => 'documents', 'subject_id' => null, 'name' => 'Documents & notes', 'code' => null, 'color_idx' => 6, 'count' => (int) ($counts['documents'] ?? 0), 'covers' => array_slice(array_map(fn ($p) => (int) $p['id'], $byFolder['documents'] ?? []), 0, 3)];
        $folders[] = ['key' => 'review', 'type' => 'review', 'subject_id' => null, 'name' => 'Unsorted', 'code' => null, 'color_idx' => 7, 'count' => $counts['review'], 'covers' => array_slice(array_map(fn ($p) => (int) $p['id'], $byFolder['review'] ?? []), 0, 3)];
        $folders[] = ['key' => 'personal', 'type' => 'personal', 'subject_id' => null, 'name' => 'Personal', 'code' => null, 'color_idx' => 7, 'count' => $counts['personal'], 'covers' => array_slice(array_map(fn ($p) => (int) $p['id'], $byFolder['personal'] ?? []), 0, 3)];
        $folders[] = ['key' => 'trash', 'type' => 'trash', 'subject_id' => null, 'name' => 'Recycle Bin', 'code' => null, 'color_idx' => 7, 'count' => (int) ($counts['trash'] ?? 0), 'covers' => []];
        return $folders;
    }

    private function folderData(string $sessionId, string $key): ?array
    {
        $sessionRow = $this->repo->session($sessionId);
        $subjects = $this->repo->subjects($sessionId);
        $subject = null;
        if (str_starts_with($key, 'subject-')) {
            $id = (int) substr($key, 8);
            foreach ($subjects as $s) {
                if ((int) $s['id'] === $id) {
                    $subject = $s;
                    break;
                }
            }
            if ($subject === null) {
                return null;
            }
            $photos = $this->repo->photos($sessionId, 'subject', $id, 1000);
            $name = (string) $subject['name'];
            $type = 'subject';
        } elseif ($key === 'personal') {
            $photos = $this->repo->photos($sessionId, 'personal', null, 1000);
            $name = 'Personal';
            $type = 'personal';
        } elseif ($key === 'documents') {
            $photos = $this->repo->photos($sessionId, 'documents', null, 1000);
            $name = 'Documents & notes';
            $type = 'documents';
        } elseif ($key === 'review') {
            $photos = $this->repo->photos($sessionId, 'review', null, 1000);
            $name = 'Unsorted';
            $type = 'review';
        } elseif ($key === 'trash') {
            $photos = $this->repo->photosTrashed($sessionId, 1000);
            $name = 'Recycle Bin';
            $type = 'trash';
        } else {
            return null;
        }
        $photos = array_map(fn ($p) => $this->decorate($p, $sessionRow['semester_start'] ?? null), $photos);
        $ids = array_values(array_filter(array_map(fn ($p) => (int) $p['id'], $photos)));
        if ($ids !== []) {
            try {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $st = $this->repo->pdo()->prepare('SELECT a.asset_id, s.name FROM asset_subjects a JOIN subjects s ON s.id = a.subject_id WHERE a.asset_id IN (' . $ph . ") AND a.role = 'secondary' ORDER BY s.name");
                $st->execute($ids);
                $also = [];
                foreach ($st->fetchAll() as $row) {
                    $also[(int) $row['asset_id']][] = (string) $row['name'];
                }
                foreach ($photos as &$phRow) {
                    $phRow['also_relevant'] = $also[(int) $phRow['id']] ?? [];
                }
                unset($phRow);
            } catch (\Throwable) {
            }
        }
        return [
            'key' => $key,
            'type' => $type,
            'subject_id' => $subject !== null ? (int) $subject['id'] : null,
            'name' => $name,
            'code' => $subject['code'] ?? null,
            'topics' => $subject !== null ? (string) ($subject['topics'] ?? '') : '',
            'color_idx' => $subject !== null ? (int) ($subject['color_idx'] ?? 7) : 7,
            'count' => count($photos),
            'photos' => $photos,
        ];
    }

    public function deleteSession(Request $request): void
    {
        $session = $this->sessions->current($request);
        if ($session !== null) {
            $this->sessions->purge((string) $session['id']);
        }
        $this->sessions->clearCookie();
        if ($request->wantsJson()) {
            Response::json(['ok' => true]);
        } else {
            Response::redirect('/?deleted=1');
        }
    }

    public function timetable(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $this->renderTimetable($session, $request);
    }

    public function saveTimetable(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $result = $this->timetable->save((string) $session['id'], $request->post);
        if (!$result['ok']) {
            $this->renderTimetable($this->repo->session((string) $session['id']) ?? $session, $request, $result['errors'], $result['warnings']);
            return;
        }
        Response::redirect('/timetable?saved=1');
    }

    public function subjectColor(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $id = (int) ($request->post['subject_id'] ?? 0);
        $color = max(0, min(7, (int) ($request->post['color_idx'] ?? 0)));
        $st = $this->repo->pdo()->prepare('UPDATE subjects SET color_idx = ? WHERE id = ? AND session_id = ?');
        $st->execute([$color, $id, (string) $session['id']]);
        Response::json(['ok' => $st->rowCount() > 0, 'color_idx' => $color]);
    }

    public function importTimetable(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $text = trim((string) ($request->post['pasted_text'] ?? ''));
        if ($text !== '') {
            $parsed = $this->importer->parseText($text);
            $forceAi = (string) ($request->post['engine'] ?? '') === 'ai';
            $aiTried = false;
            $aiWarnings = [];
            $aiAttempts = [];
            $aiError = null;
            $aiSemester = ['start' => null, 'end' => null];
            if (($forceAi || $parsed['rows'] === []) && $this->ai->enabled()) {
                $aiTried = true;
                try {
                    $structured = $this->ai->structureTimetable($text, (string) $session['id']);
                    $aiWarnings = $structured['warnings'] ?? [];
                    $aiSemester = $structured['semester'] ?? $aiSemester;
                    if (($structured['rows'] ?? []) !== []) {
                        $importId = $this->importer->createImport((string) $session['id'], $structured['rows'], 'pasted_text', $text, $aiWarnings, $aiSemester['start'] ?? null, $aiSemester['end'] ?? null);
                        $this->repo->pdo()->prepare('UPDATE imports SET model = ?, prompt_version = ? WHERE id = ?')
                            ->execute([$this->ai->lastModel() ?: 'big-pickle', 'v1', $importId]);
                        $this->renderImportReview($session, $importId, $aiWarnings, $aiSemester['start'] ?? null, $aiSemester['end'] ?? null);
                        return;
                    }
                } catch (AiException $e) {
                    $aiError = $e->getMessage();
                    $aiAttempts = $this->ai->attempts();
                }
            }
            if ($parsed['rows'] !== []) {
                $importId = $this->importer->createImport((string) $session['id'], $parsed['rows'], 'pasted_text', $text, $parsed['warnings'] ?? []);
                $warnings = $parsed['warnings'];
                if ($aiError !== null) {
                    $warnings[] = 'The AI reader could not help, so ILMU used its local reader. ' . $this->aiFailureReason($aiError);
                }
                $this->renderImportReview($session, $importId, $warnings);
                return;
            }
            // Keep the text the user/OCR produced so they can correct it
            // instead of hitting a dead end.
            $warnings = ['We read the text but could not spot the class rows. It is shown below — edit it or press “Read with AI”.'];
            if ($aiError !== null) {
                $warnings[] = 'The AI reader could not read it: ' . $this->aiFailureReason($aiError);
            } elseif ($aiTried) {
                $warnings[] = 'The AI reader read the text but did not find class rows. Check that each row has a day, a time range and a subject.';
            }
            $warnings = array_merge($warnings, $parsed['warnings'], $aiWarnings);
            $this->renderTimetable($session, $request, $warnings, [], $text, $aiAttempts ?? []);
            return;
        }
        if (isset($request->files['timetable']) && (int) ($request->files['timetable']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $res = $this->importer->importFile((string) $session['id'], $request->files['timetable']);
                if ($request->wantsJson()) {
                    Response::json(['ok' => true, 'import_id' => $res['importId'], 'redirect' => '/timetable/import/review/' . $res['importId']]);
                    return;
                }
                View::render('import_review', [
                    'title' => View::t('timetable.import.title'),
                    'session' => $session,
                    'step' => 1,
                    'rows' => $res['rows'],
                    'importId' => $res['importId'],
                    'rawText' => $res['rawText'],
                    'warnings' => $res['warnings'],
                    'semesterStart' => $res['semesterStart'],
                    'semesterEnd' => $res['semesterEnd'],
                    'flash' => null,
                ]);
            } catch (AiException $e) {
                // If the AI quota is exhausted, text PDFs can still be read
                // locally. Do not dead-end the user.
                $tmp = (string) ($request->files['timetable']['tmp_name'] ?? '');
                $mime = $tmp !== '' && is_file($tmp) ? ((new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '') : '';
                if ($mime === 'application/pdf' && in_array($e->errorCode, ['E_AI_LIMIT', 'E_AI_OFF', 'E_AI_TIMEOUT', 'E_AI_AUTH', 'E_AI_CREDITS'], true)) {
                    try {
                        $res = $this->importer->importPdfWithoutAi((string) $session['id'], $request->files['timetable']);
                        if ($request->wantsJson()) {
                            Response::json(['ok' => true, 'import_id' => $res['importId'], 'redirect' => '/timetable/import/review/' . $res['importId']]);
                            return;
                        }
                        View::render('import_review', [
                            'title' => View::t('timetable.import.title'),
                            'session' => $session,
                            'step' => 1,
                            'rows' => $res['rows'],
                            'importId' => $res['importId'],
                            'rawText' => $res['rawText'],
                            'warnings' => array_merge($res['warnings'], ['The AI reader was unavailable, so ILMU used its local PDF reader.']),
                            'semesterStart' => $res['semesterStart'],
                            'semesterEnd' => $res['semesterEnd'],
                            'flash' => null,
                        ]);
                        return;
                    } catch (AiException) {
                        // fall through to the normal message
                    }
                }
                $messages = [
                    'E_AI_OFF' => View::t('timetable.import.needs.ai'),
                    'E_AI_BUDGET' => 'ILMU has reached the import budget for this session. Add the classes by hand.',
                    'E_AI_TIMEOUT' => 'ILMU took too long to read this file. Try a clearer image or add the classes by hand.',
                    'E_AI_LIMIT' => 'The AI reader has reached its free limit on every free model. Edit the text and use the local reader, or add classes by hand.',
                    'E_AI_AUTH' => 'The OpenCode API key was rejected. Check it in Admin → AI settings.',
                    'E_AI_CREDITS' => 'The OpenCode account has no balance for this model. Use a free model or top up.',
                    'E_IMPORT_PDF_SCAN' => 'This PDF is a scan. Upload a screenshot or photo instead.',
                    'E_IMPORT_NOT_TIMETABLE' => 'This does not look like a timetable. Add class rows by hand or use a clearer timetable.',
                    'E_IMPORT_IS_SLIDE' => 'This looks like a lecture slide, not a timetable. Add it from Upload or Folders instead.',
                    'E_IMPORT_UNREADABLE' => 'We could not read this. Try a clearer screenshot or add classes by hand.',
                ];
                $message = $messages[$e->errorCode] ?? 'We could not read this timetable. Try a clearer file.';
                if ($request->wantsJson()) {
                    Response::json(['ok' => false, 'message' => $message, 'code' => $e->errorCode], 422);
                    return;
                }
                $this->renderTimetable($session, $request, [$message], []);
            } catch (\Throwable $e) {
                $this->logTimetableImportFailure($e);
                $busy = Repo::isBusy($e);
                $message = $busy
                    ? 'The timetable database was busy for a moment. Your file is still selected — tap Import again.'
                    : 'We could not finish this timetable import. Your file is still selected — tap Import to try again, or paste the classes by hand.';
                if ($request->wantsJson()) {
                    Response::json([
                        'ok' => false,
                        'code' => $busy ? 'E_DB_BUSY' : 'E_IMPORT_FAILED',
                        'message' => $message,
                        'request_id' => $GLOBALS['request_id'] ?? '',
                    ], $busy ? 503 : 500);
                    return;
                }
                $this->renderTimetable($session, $request, [$message], []);
            }
            return;
        }
        $this->renderTimetable($session, $request, [View::t('timetable.import.paste.first')], []);
    }

    /** Write the real exception to storage/logs so "server busy" is never blind. */
    private function logTimetableImportFailure(\Throwable $e): void
    {
        $line = json_encode([
            'ts' => date('c'),
            'request_id' => $GLOBALS['request_id'] ?? '',
            'route' => '/api/timetable/import',
            'status' => 500,
            'busy' => Repo::isBusy($e),
            'error' => $e->getMessage(),
            'file' => basename($e->getFile()) . ':' . $e->getLine(),
            'trace' => explode("\n", $e->getTraceAsString())[0] ?? '',
        ], JSON_UNESCAPED_SLASHES);
        @file_put_contents(dirname(__DIR__, 4) . '/storage/logs/app-' . date('Y-m-d') . '.log', $line . "\n", FILE_APPEND);
        error_log('ILMU timetable import: ' . $e->getMessage());
    }

    public function importReview(Request $request, array $params): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $id = (int) ($params['id'] ?? 0);
        $st = $this->repo->pdo()->prepare('SELECT * FROM imports WHERE id = ? AND session_id = ?');
        $st->execute([$id, (string) $session['id']]);
        $import = $st->fetch();
        if (!$import) {
            Response::redirect('/timetable');
            return;
        }
        $warnings = json_decode((string) ($import['warnings_json'] ?? '[]'), true);
        $this->renderImportReview(
            $session,
            $id,
            is_array($warnings) ? $warnings : [],
            isset($import['semester_start']) ? (string) $import['semester_start'] : null,
            isset($import['semester_end']) ? (string) $import['semester_end'] : null
        );
    }

    private function renderImportReview(array $session, int $importId, array $warnings, ?string $semesterStart = null, ?string $semesterEnd = null): void
    {
        $st = $this->repo->pdo()->prepare('SELECT row_json, flags_json, selected FROM import_rows WHERE import_id = ? ORDER BY id');
        $st->execute([$importId]);
        $rows = [];
        foreach ($st->fetchAll() as $r) {
            $row = json_decode((string) $r['row_json'], true) ?: [];
            $row['flags'] = json_decode((string) ($r['flags_json'] ?? '[]'), true) ?: [];
            $row['selected'] = (int) $r['selected'] === 1;
            $rows[] = $row;
        }
        View::render('import_review', [
            'title' => View::t('timetable.import.title'),
            'session' => $session,
            'step' => 1,
            'rows' => $rows,
            'importId' => $importId,
            'rawText' => (string) ($this->repo->pdo()->query('SELECT raw_text FROM imports WHERE id = ' . $importId)->fetchColumn() ?: ''),
            'warnings' => $warnings,
            'semesterStart' => $semesterStart,
            'semesterEnd' => $semesterEnd,
            'flash' => null,
        ]);
    }

    public function jobsRun(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        // Let the worker finish queued photos even if the browser navigates
        // away while the request is in flight.
        ignore_user_abort(true);
        @set_time_limit(180);
        $body = $request->json();
        $ids = isset($body['ids']) && is_array($body['ids']) ? $body['ids'] : [];
        $this->ai->enqueuePhotoJobs((string) $session['id'], $ids);
        $result = $this->ai->runJobs((string) $session['id'], (int) ($body['limit'] ?? 3));
        $result['status_counts'] = $this->ai->status((string) $session['id']);
        Response::json($result);
    }

    public function jobsStatus(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $counts = $this->repo->counts((string) $session['id']);
        Response::json([
            'status' => $this->ai->status((string) $session['id']),
            'enabled' => $this->ai->enabled(),
            'review' => (int) ($counts['review'] ?? 0),
        ]);
    }

    public function importIcs(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $file = $request->files['ics'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->renderTimetable($session, $request, ['Choose an .ics calendar file first.'], []);
            return;
        }
        $text = (string) file_get_contents((string) $file['tmp_name']);
        $parsed = (new IcsParser())->parse($text);
        if ($parsed['rows'] === []) {
            $this->renderTimetable($session, $request, $parsed['warnings'], []);
            return;
        }
        $importId = $this->importer->createImport((string) $session['id'], $parsed['rows'], 'ics', $text);
        $this->renderImportReview($session, $importId, $parsed['warnings']);
    }

    public function saveImportedTimetable(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $names = $request->post['subject_name'] ?? null;
        if (!is_array($names) || array_filter(array_map(fn ($v) => trim((string) $v), $names)) === []) {
            $this->renderTimetable($session, $request, [View::t('import.review.select')], []);
            return;
        }
        $importId = (int) ($request->post['import_id'] ?? 0);
        if ($importId <= 0) {
            $this->renderTimetable($session, $request, ['This import expired. Start again.'], []);
            return;
        }
        $result = $this->importer->saveImport((string) $session['id'], $importId, $request->post);
        if (!$result['ok']) {
            $this->renderTimetable($session, $request, $result['errors'], $result['warnings']);
            return;
        }
        Response::redirect('/timetable?saved=1');
    }

    public function upload(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $counts = $this->repo->counts((string) $session['id']);
        $recent = array_slice($this->repo->photos((string) $session['id'], null, null, 12), 0, 12);
        $recent = array_map(fn ($p) => $this->decorate($p, $session['semester_start'] ?? null), $recent);
        View::render('upload', [
            'title' => View::t('upload.title'),
            'session' => $session,
            'step' => 2,
            'counts' => $counts,
            'recent' => $recent,
            'aiEnabled' => $this->ai->enabled(),
            'flash' => null,
        ]);
    }

    public function deletePhotos(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $body = $request->json();
        $ids = $body['ids'] ?? $request->post['ids'] ?? [];
        if (!is_array($ids)) $ids = [$ids];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            Response::json(['ok' => false, 'error' => ['code' => 'E_EMPTY', 'message' => 'Choose at least one file.']], 422);
            return;
        }
        $sessionId = (string) $session['id'];
        // Delete is a Recycle Bin move. Files stay on disk until the bin is
        // emptied, so a wrong tap is always recoverable.
        if (empty($body['force'])) {
            $n = 0;
            $st = $this->repo->pdo()->prepare('UPDATE photos SET set_aside = 1, trashed_at = ? WHERE session_id = ? AND id = ?');
            foreach (array_slice($ids, 0, 100) as $id) {
                $st->execute([time(), $sessionId, $id]);
                $n += $st->rowCount();
            }
            $ph = implode(',', array_fill(0, count($ids), '?'));
            try {
                $this->repo->pdo()->prepare("UPDATE ai_jobs SET status = 'skipped', updated_at = ? WHERE session_id = ? AND ref_id IN ($ph) AND status IN ('queued','running')")
                    ->execute(array_merge([time(), $sessionId], $ids));
            } catch (\Throwable) {
            }
            Response::json(['ok' => true, 'deleted' => $n, 'trashed' => true, 'counts' => $this->repo->counts($sessionId)]);
            return;
        }
        $deleted = $this->hardDeletePhotos($sessionId, $ids);
        Response::json(['ok' => $deleted >= 0, 'deleted' => max(0, $deleted), 'counts' => $this->repo->counts($sessionId)]);
    }

    public function restorePhotos(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $body = $request->json();
        $ids = is_array($body['ids'] ?? null) ? array_map('intval', $body['ids']) : [];
        $sessionId = (string) $session['id'];
        if ($ids === []) {
            $this->repo->pdo()->prepare('UPDATE photos SET set_aside = 0, trashed_at = NULL WHERE session_id = ? AND set_aside = 1')->execute([$sessionId]);
        } else {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $this->repo->pdo()->prepare("UPDATE photos SET set_aside = 0, trashed_at = NULL WHERE session_id = ? AND id IN ($ph)")
                ->execute(array_merge([$sessionId], $ids));
        }
        Response::json(['ok' => true, 'restored' => true, 'counts' => $this->repo->counts($sessionId)]);
    }

    public function emptyTrash(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $sessionId = (string) $session['id'];
        $ids = array_map('intval', array_column($this->repo->photosTrashed($sessionId, 1000), 'id'));
        $deleted = 0;
        foreach (array_chunk($ids, 100) as $chunk) {
            $n = $this->hardDeletePhotos($sessionId, $chunk);
            if ($n < 0) {
                $deleted = -1;
                break;
            }
            $deleted += $n;
        }
        Response::json(['ok' => $deleted >= 0, 'deleted' => max(0, $deleted), 'counts' => $this->repo->counts($sessionId)]);
    }

    /** @param int[] $ids */
    private function hardDeletePhotos(string $sessionId, array $ids): int
    {
        $pdo = $this->repo->pdo();
        $deleted = 0;
        $filesToDelete = [];
        $pdo->beginTransaction();
        try {
            foreach (array_slice($ids, 0, 100) as $id) {
                $photo = $this->repo->photo($sessionId, $id);
                if ($photo === null) continue;
                $paths = [(string) ($photo['file_path'] ?? ''), (string) ($photo['thumb_path'] ?? ''), $this->files->viewPath($sessionId, $id)];
                $base = realpath(__DIR__ . '/../../../../storage/sessions/' . $sessionId) ?: '';
                foreach ($paths as $path) {
                    if ($path === '' || str_starts_with($path, 'dropbox:')) continue;
                    $real = realpath($path) ?: '';
                    if ($base !== '' && $real !== '' && str_starts_with($real, $base . DIRECTORY_SEPARATOR) && is_file($real)) {
                        $filesToDelete[$real] = true;
                    }
                }
                $pdo->prepare('DELETE FROM photo_text WHERE session_id = ? AND photo_id = ?')->execute([$sessionId, $id]);
                $pdo->prepare('DELETE FROM photo_text_fts WHERE session_id = ? AND photo_id = ?')->execute([$sessionId, $id]);
                $pdo->prepare("DELETE FROM ai_jobs WHERE session_id = ? AND ref_id = ? AND kind = 'read'")->execute([$sessionId, $id]);
                $pdo->prepare('DELETE FROM asset_subjects WHERE asset_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM asset_locations WHERE asset_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM photo_events WHERE session_id = ? AND photo_id = ?')->execute([$sessionId, $id]);
                $pdo->prepare('DELETE FROM file_notes WHERE photo_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM photos WHERE session_id = ? AND id = ?')->execute([$sessionId, $id]);
                $deleted++;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            error_log('ILMU deletePhotos: ' . $e->getMessage());
            return -1;
        }
        foreach (array_keys($filesToDelete) as $file) {
            @unlink($file);
        }
        return $deleted;
    }

    public function uploadPhotos(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $meta = (string) ($request->post['meta'] ?? '[]');
        $target = (string) ($request->post['target'] ?? '');
        $this->enableDropboxStorageIfAvailable($this->sessions->workspaceId($request));
        $result = $this->uploader->handle((string) $session['id'], $request->files, $meta, $target !== '' ? $target : null);
        if ($result['uploaded'] !== [] || $result['duplicates'] > 0) {
            $this->repo->updateSession((string) $session['id'], ['consent_at' => $session['consent_at'] ?: time()]);
            $this->repo->addEventLog((string) $session['id'], 'upload', count($result['uploaded']));
            // Queue AI reading now that the bytes are complete. Explicit ids
            // also re-open a restored (previously deleted) photo.
            $uploadedIds = [];
            foreach ($result['uploaded'] as $row) {
                if (isset($row['id']) && (int) $row['id'] > 0) {
                    $uploadedIds[] = (int) $row['id'];
                }
            }
            try {
                $this->ai->enqueuePhotoJobs((string) $session['id'], $uploadedIds);
            } catch (\Throwable) {
            }
        }
        Response::json($result);
    }

    public function review(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $sessionId = (string) $session['id'];
        $counts = $this->repo->counts($sessionId);
        $subjects = $this->repo->subjects($sessionId);
        $filter = (string) ($request->query['filter'] ?? ($request->query['bucket'] ?? 'all'));
        $subjectFilter = isset($request->query['subject']) ? (int) $request->query['subject'] : null;
        if (!in_array($filter, ['all', 'personal', 'documents', 'review'], true)) {
            $filter = 'all';
        }
        $photos = $this->repo->photos($sessionId, null, null, 1000);
        if ($subjectFilter !== null && $subjectFilter > 0) {
            $photos = array_values(array_filter($photos, fn ($p) => $p['bucket'] === 'subject' && (int) $p['subject_id'] === $subjectFilter));
            $filter = 'all';
        } elseif ($filter !== 'all') {
            $photos = array_values(array_filter($photos, fn ($p) => $p['bucket'] === $filter));
        }
        $query = trim((string) ($request->query['q'] ?? ''));
        if ($query !== '') {
            $ids = $this->searchPhotoIds($sessionId, $query);
            $photos = array_values(array_filter($photos, fn ($p) => in_array((int) $p['id'], $ids, true)));
        }
        $photos = array_map(fn ($p) => $this->decorate($p, $session['semester_start'] ?? null), $photos);
        foreach ($photos as &$p) {
            if ($p['bucket'] === 'review') {
                $p['suggestions'] = $this->ai->suggestions($sessionId, $p);
            } else {
                $p['suggestions'] = [];
            }
        }
        unset($p);
        $folders = [];
        foreach ($subjects as $s) {
            $n = 0;
            foreach ($photos as $p) {
                if ((int) $p['subject_id'] === (int) $s['id'] && $p['bucket'] === 'subject') {
                    $n++;
                }
            }
            $folders[] = [
                'key' => 'subject:' . (int) $s['id'],
                'type' => 'subject',
                'subject_id' => (int) $s['id'],
                'name' => (string) $s['name'],
                'code' => $s['code'],
                'topics' => (string) ($s['topics'] ?? ''),
                'color_idx' => (int) $s['color_idx'],
                'count' => $n,
            ];
        }
        $folders[] = ['key' => 'documents', 'type' => 'documents', 'subject_id' => null, 'name' => 'Documents & notes', 'code' => null, 'color_idx' => 6, 'count' => (int) ($counts['documents'] ?? 0)];
        $folders[] = ['key' => 'personal', 'type' => 'personal', 'subject_id' => null, 'name' => View::t('review.personal'), 'code' => null, 'color_idx' => 7, 'count' => $counts['personal']];
        $folders[] = ['key' => 'review', 'type' => 'review', 'subject_id' => null, 'name' => View::t('review.needs'), 'code' => null, 'color_idx' => 7, 'count' => $counts['review']];
        $photosByFolder = [];
        foreach ($folders as $f) {
            $photosByFolder[$f['key']] = [];
        }
        foreach ($photos as $p) {
            $key = $p['bucket'] === 'subject' && $p['subject_id'] !== null ? 'subject:' . $p['subject_id'] : $p['bucket'];
            if (!isset($photosByFolder[$key])) {
                $photosByFolder[$key] = [];
            }
            $photosByFolder[$key][] = $p;
        }
        $selected = $photos[0] ?? null;
        View::render('review', [
            'title' => View::t('review.title'),
            'session' => $session,
            'step' => 3,
            'counts' => $counts,
            'folders' => $folders,
            'photosByFolder' => $photosByFolder,
            'allPhotos' => $photos,
            'selected' => $selected,
            'aiConfigured' => $this->ai->enabled(),
            'aiStatus' => $this->ai->status($sessionId),
            'clockShift' => $this->clockShift($session, $photos),
            'search' => $query,
            'pendingVerify' => $this->pendingVerifyCount($sessionId),
            'flash' => null,
        ]);
    }

    /** User-facing sorting log: why each file was placed and how sure we are. */
    public function sorting(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $sessionId = (string) $session['id'];
        $photos = $this->repo->photos($sessionId, null, null, 1000);
        $photos = array_map(fn ($p) => $this->decorate($p, $session['semester_start'] ?? null), $photos);
        View::render('sorting', [
            'title' => 'Sorting log',
            'session' => $session,
            'step' => 3,
            'photos' => $photos,
            'subjects' => $this->repo->subjects($sessionId),
            'pending' => $this->pendingVerifyCount($sessionId),
            'flash' => null,
        ]);
    }

    /** Confirm or reject one automatic placement. */
    public function verifyPhoto(Request $request, array $params): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $photo = $this->repo->photo((string) $session['id'], (int) ($params['id'] ?? 0));
        if ($photo === null) {
            Response::error('E_NOT_FOUND', 'err.not_found', 404);
            return;
        }
        $status = (string) ($request->json()['status'] ?? 'confirmed');
        if (!in_array($status, ['confirmed', 'pending', 'wrong'], true)) {
            Response::error('E_NOT_FOUND', 'err.not_found', 422);
            return;
        }
        $before = ['bucket' => $photo['bucket'], 'subject_id' => $photo['subject_id'], 'method' => $photo['method']];
        if ($status === 'wrong') {
            $after = ['bucket' => 'review', 'subject_id' => null, 'method' => 'manual', 'verify_state' => 'wrong'];
        } else {
            $after = ['verify_state' => $status];
        }
        $this->repo->updatePhoto((int) $photo['id'], $after);
        $this->repo->addEvent((string) $session['id'], (int) $photo['id'], 'student', $before, $after);
        Response::json([
            'ok' => true,
            'status' => $status,
            'counts' => $this->repo->counts((string) $session['id']),
            'pending' => $this->pendingVerifyCount((string) $session['id']),
        ]);
    }

    private function pendingVerifyCount(string $sessionId): int
    {
        $st = $this->repo->pdo()->prepare("SELECT COUNT(*) FROM photos WHERE session_id = ? AND set_aside = 0 AND verify_state = 'pending'");
        $st->execute([$sessionId]);
        return (int) $st->fetchColumn();
    }

    public function movePhotos(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $data = $request->json();
        $ids = is_array($data['ids'] ?? null) ? array_map('intval', $data['ids']) : [];
        $bucket = (string) ($data['bucket'] ?? '');
        $subjectId = isset($data['subject_id']) && $data['subject_id'] !== null ? (int) $data['subject_id'] : null;
        if (!in_array($bucket, ['subject', 'personal', 'documents', 'review'], true) || $ids === []) {
            Response::error('E_NOT_FOUND', 'err.not_found', 422);
            return;
        }
        if ($bucket === 'subject') {
            $valid = false;
            foreach ($this->repo->subjects((string) $session['id']) as $s) {
                if ((int) $s['id'] === $subjectId) {
                    $valid = true;
                    break;
                }
            }
            if (!$valid) {
                Response::error('E_NOT_FOUND', 'err.not_found', 422);
                return;
            }
        } else {
            $subjectId = null;
        }
        $moved = 0;
        foreach ($ids as $id) {
            $photo = $this->repo->photo((string) $session['id'], $id);
            if ($photo === null) {
                continue;
            }
            if ($photo['bucket'] === $bucket && (int) ($photo['subject_id'] ?? 0) === (int) ($subjectId ?? 0) && $photo['method'] === 'manual') {
                continue;
            }
            $before = ['bucket' => $photo['bucket'], 'subject_id' => $photo['subject_id'], 'method' => $photo['method']];
            $after = ['bucket' => $bucket, 'subject_id' => $subjectId, 'method' => 'manual', 'verify_state' => 'confirmed'];
            (new SortCascade($this->repo, $this->sorter))->learnCorrection((string) $session['id'], $photo, $bucket, $subjectId);
            $this->repo->updatePhoto($id, $after);
            $this->repo->addEvent((string) $session['id'], $id, 'student', $before, $after);
            $moved++;
        }
        Response::json(['ok' => true, 'moved' => $moved, 'counts' => $this->repo->counts((string) $session['id'])]);
    }

    public function undo(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $event = $this->repo->lastEvent((string) $session['id']);
        if ($event === null) {
            Response::error('E_NOT_FOUND', 'err.not_found', 409);
            return;
        }
        $before = json_decode((string) $event['before_json'], true) ?: [];
        $this->repo->updatePhoto((int) $event['photo_id'], $before);
        $this->repo->markEventUndone((int) $event['id'], 1);
        Response::json(['ok' => true, 'photo' => $this->photoPlacement($session, (int) $event['photo_id'])]);
    }

    public function redo(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $st = $this->repo->pdo()->prepare('SELECT * FROM photo_events WHERE session_id = ? AND undone = 1 ORDER BY id DESC LIMIT 1');
        $st->execute([(string) $session['id']]);
        $event = $st->fetch();
        if (!$event) {
            Response::error('E_NOT_FOUND', 'err.not_found', 409);
            return;
        }
        $after = json_decode((string) $event['after_json'], true) ?: [];
        $this->repo->updatePhoto((int) $event['photo_id'], $after);
        $this->repo->markEventUndone((int) $event['id'], 0);
        Response::json(['ok' => true, 'photo' => $this->photoPlacement($session, (int) $event['photo_id'])]);
    }

    /** @return array{id:int,bucket:string,subject_id:?int,method:string}|null */
    private function photoPlacement(array $session, int $photoId): ?array
    {
        $photo = $this->repo->photo((string) $session['id'], $photoId);
        if ($photo === null) {
            return null;
        }
        return [
            'id' => (int) $photo['id'],
            'bucket' => $photo['bucket'],
            'subject_id' => $photo['subject_id'] !== null ? (int) $photo['subject_id'] : null,
            'method' => $photo['method'],
        ];
    }

    public function applyClockShift(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $shift = (int) ($request->json()['shift'] ?? 0);
        if ($shift < -12 || $shift > 12 || $shift === 0) {
            Response::error('E_NOT_FOUND', 'err.not_found', 422);
            return;
        }
        $st = $this->repo->pdo()->prepare("SELECT id, taken_utc FROM photos WHERE session_id = ? AND taken_utc IS NOT NULL AND time_trust IN ('high','medium')");
        $st->execute([(string) $session['id']]);
        $ids = $st->fetchAll();
        $up = $this->repo->pdo()->prepare('UPDATE photos SET taken_utc = ? WHERE id = ?');
        foreach ($ids as $p) {
            $up->execute([(int) $p['taken_utc'] + $shift * 3600, (int) $p['id']]);
        }
        $this->repo->updateSession((string) $session['id'], ['clock_shift_dismissed' => 1]);
        $this->sorter->resortSession((string) $session['id']);
        $this->repo->addEventLog((string) $session['id'], 'clock_shift', $shift);
        Response::json(['ok' => true, 'shift' => $shift, 'photos' => count($ids)]);
    }

    public function dismissClockShift(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $this->repo->updateSession((string) $session['id'], ['clock_shift_dismissed' => 1]);
        Response::json(['ok' => true]);
    }

    private function clockShift(array $session, array $photos): ?array
    {
        if (!empty($session['clock_shift_dismissed'])) {
            return null;
        }
        $eligible = [];
        foreach ($photos as $p) {
            if ($p['taken_utc'] !== null && in_array($p['time_trust'], ['high', 'medium'], true)) {
                $eligible[] = $p;
            }
        }
        if (count($eligible) < 10) {
            return null;
        }
        return ClockShiftDetector::detect(
            $eligible,
            $this->sorter->versions((string) $session['id']),
            $session['semester_start'],
            $session['semester_end'],
            (int) $session['grace_min']
        );
    }

    public function confirm(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $this->repo->updateSession((string) $session['id'], ['reviewed_at' => time()]);
        $this->repo->addEventLog((string) $session['id'], 'confirmed');
        Response::json(['ok' => true]);
    }

    public function exportPage(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $options = $this->exportOptions($request, $session);
        $estimate = $this->exporter->estimate((string) $session['id'], $options);
        $estimate['size'] = $this->exporter->humanBytes($estimate['bytes']);
        $tree = $this->exporter->tree((string) $session['id'], $options);
        View::render('export', [
            'title' => View::t('export.title'),
            'session' => $session,
            'step' => 4,
            'subjects' => $this->repo->subjects((string) $session['id']),
            'counts' => $this->repo->counts((string) $session['id']),
            'estimate' => $estimate,
            'tree' => $tree,
            'options' => $options,
            'flash' => null,
        ]);
    }

    public function exportPreview(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $options = $this->exportOptions($request, $session);
        $estimate = $this->exporter->estimate((string) $session['id'], $options);
        Response::json([
            'tree' => $this->exporter->tree((string) $session['id'], $options),
            'estimate_text' => View::t('export.estimate', ['pages' => $estimate['pages'], 'size' => $this->exporter->humanBytes($estimate['bytes'])]),
        ]);
    }

    public function exportBuild(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $options = $this->exportOptions($request, $session);
        $options['kind'] = ($request->json()['kind'] ?? 'zip') === 'pdfs' ? 'pdfs' : 'zip';
        try {
            $this->exporter->cleanupOldExports();
            if (($options['kind'] ?? 'zip') === 'pdfs') {
                $single = $this->exporter->buildSinglePdf((string) $session['id'], $options);
                if ($single !== null) {
                    $this->repo->addEventLog((string) $session['id'], 'export');
                    Response::json(['token' => $single['token'], 'bytes' => $single['bytes'], 'filename' => $single['filename']]);
                    return;
                }
            }
            $export = $this->exporter->build((string) $session['id'], $options);
            $this->repo->addEventLog((string) $session['id'], 'export');
            Response::json(['token' => $export['token'], 'bytes' => $export['bytes'], 'filename' => $export['filename']]);
        } catch (\Throwable $e) {
            $log = json_encode([
                'ts' => date('c'),
                'request_id' => $GLOBALS['request_id'] ?? '',
                'route' => '/api/export',
                'status' => 500,
                'error' => $e->getMessage(),
                'file' => basename($e->getFile()) . ':' . $e->getLine(),
                'trace' => explode("\n", $e->getTraceAsString())[0] ?? '',
            ], JSON_UNESCAPED_SLASHES);
            @file_put_contents(dirname(__DIR__, 4) . '/storage/logs/app-' . date('Y-m-d') . '.log', $log . "\n", FILE_APPEND);
            Response::error('E_EXPORT_FAIL', 'export.error', 500);
        }
    }

    public function download(Request $request, array $params): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $token = (string) ($params['token'] ?? '');
        $st = $this->repo->pdo()->prepare('SELECT * FROM exports WHERE token = ? AND session_id = ?');
        $st->execute([$token, (string) $session['id']]);
        $row = $st->fetch();
        if (!$row) {
            Response::error('E_NOT_FOUND', 'err.not_found', 404);
            return;
        }
        $path = (string) $row['path'];
        $base = realpath(__DIR__ . '/../../../../storage/exports') ?: '';
        $real = realpath($path) ?: '';
        if ($base === '' || $real === '' || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            Response::error('E_NOT_FOUND', 'err.not_found', 404);
            return;
        }
        Response::file($real, (string) $row['mime'], (string) $row['filename'], true);
        $this->repo->pdo()->prepare('DELETE FROM exports WHERE id = ?')->execute([(int) $row['id']]);
    }

    /**
     * Save a client-edited photo (rotate/crop/adjust/sharpen done in the browser
     * on a canvas, uploaded here as JPEG bytes). Replaces the stored full-size
     * image and regenerates the thumbnail; re-runs the sort.
     */
    public function editPhoto(Request $request, array $params): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $photoId = (int) ($params['id'] ?? 0);
        $photo = $this->repo->photo((string) $session['id'], $photoId);
        if ($photo === null) {
            Response::error('E_NOT_FOUND', 'err.not_found', 404);
            return;
        }
        $body = $request->body;
        if ($body === '' || strlen($body) > 12 * 1024 * 1024) {
            Response::error('E_UPLOAD_TOO_LARGE', 'err.upload_too_large', 422);
            return;
        }
        if (!str_starts_with($body, 'data:image/jpeg;base64,') && !str_starts_with($body, 'data:image/png;base64,')) {
            Response::error('E_UPLOAD_TYPE', 'err.upload_type', 422);
            return;
        }
        [$mime, $b64] = explode(',', $body, 2);
        $bytes = base64_decode(str_replace(' ', '+', $b64), true);
        if ($bytes === false || strlen($bytes) < 64) {
            Response::error('E_UPLOAD_TYPE', 'err.upload_type', 422);
            return;
        }
        try {
            $dims = \Ilmu\Domain\Image\ImageTools::validateRaster($bytes);
        } catch (\Throwable) {
            Response::error('E_IMAGE_BOMB', 'err.upload_type', 422);
            return;
        }
        // Re-encode to a bounded JPEG and rebuild the thumbnail.
        $jpeg = \Ilmu\Domain\Image\ImageTools::toJpeg($bytes, 2400, 92);
        $thumb = \Ilmu\Domain\Image\ImageTools::thumbnail($jpeg['bytes'], 320);
        $oldFull = (string) $photo['file_path'];
        $oldThumb = (string) $photo['thumb_path'];
        $fullPath = $this->files->storePhoto((string) $session['id'], $jpeg['bytes']);
        $thumbPath = $this->files->storeThumb((string) $session['id'], $thumb['bytes']);
        $this->repo->updatePhoto($photoId, [
            'file_path' => $fullPath,
            'thumb_path' => $thumbPath,
            'w' => $jpeg['w'],
            'h' => $jpeg['h'],
        ]);
        foreach ([$oldFull, $oldThumb] as $old) {
            if ($old !== '' && is_file($old) && $old !== $fullPath && $old !== $thumbPath) {
                @unlink($old);
            }
        }
        $this->repo->addEventLog((string) $session['id'], 'photo_edit', 1);
        Response::json(['ok' => true, 'w' => $jpeg['w'], 'h' => $jpeg['h']]);
    }

    /**
     * OCR: read the visible text of a photo with the AI vision client and
     * return it. The result is cached in photo_text/photo_text_fts so the
     * review-board search finds it too.
     */
    public function photoOcr(Request $request, array $params): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $photoId = (int) ($params['id'] ?? 0);
        $photo = $this->repo->photo((string) $session['id'], $photoId);
        if ($photo === null) {
            Response::error('E_NOT_FOUND', 'err.not_found', 404);
            return;
        }
        if (!$this->ai->enabled()) {
            Response::json(['ok' => false, 'error' => 'E_AI_OFF', 'text' => null]);
            return;
        }
        try {
            $read = $this->ai->readPhoto($photo, (string) $session['id']);
        } catch (\Ilmu\Infra\Ilmu\AiException $e) {
            Response::json(['ok' => false, 'error' => $e->errorCode, 'text' => null]);
            return;
        }
        $text = (string) $read['text'];
        $sessionId = (string) $session['id'];
        // refresh the search index with the freshly read text
        if ($text !== '') {
            $this->repo->pdo()->prepare('DELETE FROM photo_text WHERE session_id=? AND photo_id=?')->execute([$sessionId, $photoId]);
            $this->repo->pdo()->prepare('DELETE FROM photo_text_fts WHERE session_id=? AND photo_id=?')->execute([$sessionId, $photoId]);
            $this->repo->pdo()->prepare('INSERT INTO photo_text(session_id, photo_id, body) VALUES(?,?,?)')->execute([$sessionId, $photoId, mb_substr($text, 0, 2000)]);
            $this->repo->pdo()->prepare('INSERT INTO photo_text_fts(session_id, photo_id, body) VALUES(?,?,?)')->execute([$sessionId, $photoId, mb_substr($text, 0, 2000)]);
        }
        Response::json(['ok' => true, 'text' => $text, 'readable' => (bool) $read['readable'], 'kind' => (string) $read['kind']]);
    }

    public function photoPreview(Request $request, array $params): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $photoId = (int) ($params['id'] ?? 0);
        $photo = $this->repo->photo((string) $session['id'], $photoId);
        if ($photo === null) {
            Response::error('E_NOT_FOUND', 'err.not_found', 404);
            return;
        }
        $text = (string) ($photo['text_preview'] ?? '');
        $pagesRead = $photo['pages_read'] ?? null;
        $pagesTotal = $photo['pages_total'] ?? null;
        if ($text === '') {
            $st = $this->repo->pdo()->prepare('SELECT body FROM photo_text WHERE session_id = ? AND photo_id = ? LIMIT 1');
            $st->execute([(string) $session['id'], $photoId]);
            $text = (string) ($st->fetchColumn() ?: '');
        }
        $path = (string) ($photo['file_path'] ?? '');
        $fileName = (string) ($photo['orig_name'] ?? 'file');
        $tmp = '';
        try {
            if ($text === '' && str_starts_with($path, 'dropbox:')) {
                $bytes = (new DropboxClient($this->repo->pdo()))->downloadByPath($this->sessions->workspaceId($request), substr($path, 8));
                $tmp = $this->files->tmpPath('preview-' . $photoId . '.bin');
                file_put_contents($tmp, $bytes);
                $info = DocumentText::extractRange($tmp, $fileName, 1, 4000, 3);
                $text = (string) ($info['text'] ?? '');
                $pagesRead = $info['pages_read'] ?? $pagesRead;
                $pagesTotal = $info['total_pages'] ?? $pagesTotal;
            } elseif ($text === '' && $path !== '' && is_file($path)) {
                $info = DocumentText::extractRange($path, $fileName, 1, 4000, 3);
                $text = (string) ($info['text'] ?? '');
                $pagesRead = $info['pages_read'] ?? $pagesRead;
                $pagesTotal = $info['total_pages'] ?? $pagesTotal;
            }
            if ($text !== '') {
                $this->repo->updatePhoto($photoId, ['text_preview' => mb_substr($text, 0, 2000)]);
            }
        } catch (\Throwable) {
        } finally {
            if ($tmp !== '' && is_file($tmp)) @unlink($tmp);
        }
        Response::json([
            'ok' => true,
            'text' => mb_substr($text, 0, 4000),
            'pages_read' => $pagesRead !== null ? (int) $pagesRead : null,
            'pages_total' => $pagesTotal !== null ? (int) $pagesTotal : null,
            'category' => $photo['category'] ?? null,
        ]);
    }

    /**
     * Import photos picked from the Dropbox chooser. The client sends a list of
     * {name, link} pairs; each direct link is downloaded immediately (they
     * expire after ~4 hours) and run through the normal upload/sort pipeline.
     */
    private function dropbox(): DropboxClient
    {
        return new DropboxClient($this->repo->pdo());
    }

    private function dropboxRedirect(Request $request): string
    {
        $base = rtrim(\Ilmu\Config::get('APP_URL'), '/');
        if ($base === '') {
            $host = (string) ($request->server['HTTP_HOST'] ?? '');
            $base = ($request->isSecure() ? 'https://' : 'http://') . $host;
        }
        return $base . '/dropbox/callback';
    }

    /**
     * Smart file classification. The browser sends the enriched text (filename
     * signals + ZIP inner names + inner text) and gets back a subject folder
     * plus the reason, using course-code memory and doc-type matching.
     */
    public function classifyFile(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $data = $request->json();
        $text = mb_substr(trim((string) ($data['text'] ?? '')), 0, 20000);
        $method = (string) ($data['method'] ?? 'filename + signals');
        $fileName = (string) ($data['name'] ?? '');
        $workspace = $this->sessions->workspaceId($request);
        $sessionId = (string) $session['id'];
        if ($text === '' && $fileName === '') {
            Response::json(['ok' => true, 'bucket' => 'review', 'subject_id' => null, 'reason' => 'no signals found', 'confidence' => 0]);
            return;
        }

        $subjects = $this->repo->subjects($sessionId);
        $low = mb_strtolower($text . ' ' . $fileName, 'UTF-8');
        $text = $text !== '' ? $text : $fileName;

        // deep filename context: week/chapter/slide numbers and lecture roles
        $deepParts = [];
        if (preg_match('/(?:week|wk|w)[ ._\-]?(\d{1,2})\b/i', $fileName . ' ' . $text, $wm)) {
            $deepParts[] = 'week ' . (int) $wm[1];
        }
        if (preg_match('/(?:chapter|chap|ch)[ ._\-]?(\d{1,2})\b/i', $fileName . ' ' . $text, $cm)) {
            $deepParts[] = 'chapter ' . (int) $cm[1];
        }
        if (preg_match('/(?:slide|pg|page|p)[ ._\-]?(\d{1,3})\b/i', $fileName . ' ' . $text, $pm)) {
            $deepParts[] = 'page ' . (int) $pm[1];
        }
        if (!empty($deepParts)) {
            $text .= ' ' . implode(' ', $deepParts);
            $low = mb_strtolower($text . ' ' . $fileName, 'UTF-8');
        }

        // 1) course-code memory: code -> subject learned from user moves
        $st = $this->repo->pdo()->prepare('SELECT code, subject_id FROM course_map WHERE workspace_id = ?');
        $st->execute([$workspace]);
        foreach ($st->fetchAll() as $cm) {
            if (str_contains($low, mb_strtolower((string) $cm['code'], 'UTF-8'))) {
                foreach ($subjects as $sub) {
                    if ((int) $sub['id'] === (int) $cm['subject_id']) {
                        Response::json(['ok' => true, 'bucket' => 'subject', 'subject_id' => (int) $sub['id'], 'reason' => 'course code ' . $cm['code'] . ' (remembered)', 'confidence' => 0.95]);
                        return;
                    }
                }
            }
        }
        // 2) course code in the text matching a subject code
        if (preg_match('/(?<![A-Za-z])([A-Z]{2,4})[\s._-]?(\d{3,4})(?!\d)/i', $fileName . ' ' . $text, $m)) {
            $code = strtoupper(preg_replace('/\s+/', '', $m[1] . $m[2]));
            foreach ($subjects as $sub) {
                $subCode = strtoupper(preg_replace('/\s+/', '', (string) ($sub['code'] ?? '')));
                if ($subCode !== '' && $subCode === $code) {
                    Response::json(['ok' => true, 'bucket' => 'subject', 'subject_id' => (int) $sub['id'], 'reason' => 'course code ' . $code, 'confidence' => 0.95]);
                    return;
                }
            }
        }
        // 3) subject name word overlap
        $best = null;
        $bestScore = 0;
        $words = array_values(array_filter(preg_split('/\W+/u', mb_strtolower($text, 'UTF-8')) ?: [], fn ($w) => mb_strlen($w) > 2));
        foreach ($subjects as $sub) {
            $name = mb_strtolower((string) $sub['name'], 'UTF-8');
            $subWords = array_values(array_filter(preg_split('/\W+/u', $name) ?: [], fn ($w) => mb_strlen($w) > 2));
            $hits = 0;
            foreach ($subWords as $sw) {
                if (in_array($sw, $words, true)) {
                    $hits++;
                }
            }
            $score = $subWords === [] ? 0 : $hits / count($subWords);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $sub;
            }
        }
        if ($best !== null && $bestScore >= 0.5) {
            $conf = round(min(0.95, 0.6 + $bestScore * 0.4) * 0.85, 2);
            Response::json(['ok' => true, 'bucket' => 'subject', 'subject_id' => (int) $best['id'], 'reason' => 'matched ' . $best['name'], 'confidence' => $conf]);
            return;
        }
        // 4) Unclassified with the honest reason
        Response::json(['ok' => true, 'bucket' => 'review', 'subject_id' => null, 'reason' => 'sorted by ' . $method . ', no strong match', 'confidence' => round(0.3 * 0.85, 2)]);
    }

    /** Teach the course-code memory: called after a manual move. */
    public function learnCourse(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $data = $request->json();
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $subjectId = (int) ($data['subject_id'] ?? 0);
        if (!preg_match('/^[A-Z]{2,4}\d{3,4}$/', $code) || $subjectId <= 0) {
            Response::json(['ok' => false]);
            return;
        }
        $workspace = $this->sessions->workspaceId($request);
        // verify the subject belongs to this session's workspace
        $valid = false;
        foreach ($this->repo->subjects((string) $session['id']) as $sub) {
            if ((int) $sub['id'] === $subjectId) { $valid = true; break; }
        }
        if (!$valid) {
            Response::json(['ok' => false]);
            return;
        }
        $st = $this->repo->pdo()->prepare('INSERT INTO course_map(workspace_id, code, subject_id, updated_at) VALUES(?,?,?,?) ON CONFLICT(workspace_id, code) DO UPDATE SET subject_id = excluded.subject_id, updated_at = excluded.updated_at');
        $st->execute([$workspace, $code, $subjectId, time()]);
        Response::json(['ok' => true]);
    }

    /** Attendance page: which classes ran, which the student attended. */
    public function attendance(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $sessionId = (string) $session['id'];
        $att = new \Ilmu\Services\AttendanceService($this->repo);
        $summary = $att->summary($sessionId);
        $markers = $att->calendarMarkers($sessionId);
        $date = (string) ($request->query['date'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $day = $att->dayDetail($sessionId, $date);
        $enabled = $att->enabled($sessionId);
        View::render('attendance', [
            'enabled' => $enabled,
            'title' => 'Class attendance',
            'session' => $session,
            'step' => 0,
            'summary' => $summary,
            'markers' => $markers,
            'date' => $date,
            'day' => $day,
            'flash' => null,
        ]);
    }

    /** Toggle attendance tracking for this semester (default OFF). */
    public function attendanceToggle(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $data = $request->json();
        $on = !empty($data['on']);
        $att = new \Ilmu\Services\AttendanceService($this->repo);
        $att->setEnabled((string) $session['id'], $on);
        Response::json(['ok' => true, 'on' => $on]);
    }

    /** Mark attendance for a subject on a date (present/missed/late). */
    public function attendanceMark(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $data = $request->json();
        $date = (string) ($data['date'] ?? '');
        $subjectId = (int) ($data['subject_id'] ?? 0);
        $status = (string) ($data['status'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $subjectId <= 0) {
            Response::error('E_NOT_FOUND', 'err.not_found', 422);
            return;
        }
        $valid = false;
        foreach ($this->repo->subjects((string) $session['id']) as $sub) {
            if ((int) $sub['id'] === $subjectId) { $valid = true; break; }
        }
        if (!$valid) {
            Response::error('E_NOT_FOUND', 'err.not_found', 422);
            return;
        }
        $att = new \Ilmu\Services\AttendanceService($this->repo);
        if ($status === 'clear') {
            $att->clear((string) $session['id'], $date, $subjectId);
        } elseif (!$att->mark((string) $session['id'], $date, $subjectId, $status)) {
            Response::error('E_NOT_FOUND', 'err.not_found', 422);
            return;
        }
        Response::json(['ok' => true]);
    }

    /** Wallpaper studio page: pick a style, preview, download 4K phone wallpaper. */
    public function wallpapers(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        View::render('wallpapers', [
            'title' => 'Wallpaper studio',
            'session' => $session,
            'step' => 0,
            'flash' => null,
            'style' => (string) ($request->query['style'] ?? 'aurora'),
        ]);
    }

    /** Generate and download the 4K wallpaper PNG/JPEG for the user's timetable. */
    public function wallpaperDownload(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $style = (string) ($request->query['style'] ?? 'aurora');
        if (!in_array($style, ['aurora', 'mesh', 'minimal', 'grid'], true)) {
            $style = 'aurora';
        }
        $sessionId = (string) $session['id'];
        $subjects = $this->repo->subjects($sessionId);
        $colors = [];
        foreach ($subjects as $i => $sub) {
            $colors[(int) $sub['id']] = $i;
        }
        $slots = [];
        $versions = $this->sorter->versions($sessionId);
        $latest = $versions !== [] ? $versions[count($versions) - 1] : null;
        if ($latest !== null) {
            foreach ($latest->slots as $sl) {
                $slots[] = [
                    'subject' => (string) $sl->subjectName,
                    'weekday' => $sl->weekday,
                    'start_min' => $sl->startMin,
                    'end_min' => $sl->endMin,
                    'room' => (string) ($sl->room ?? ''),
                    'color_idx' => $colors[$sl->subjectId] ?? 0,
                ];
            }
        }
        $builder = new \Ilmu\Infra\Wall\WallpaperBuilder();
        $res = $builder->build($slots, $style, (string) ($session['name'] ?: 'My week'), 'Semester timetable');
        $this->repo->addEventLog($sessionId, 'wallpaper', 1);
        header('Content-Type: image/jpeg');
        header('Content-Disposition: attachment; filename="ILMU-wallpaper-' . $style . '-4k.jpg"');
        header('Content-Length: ' . strlen($res['bytes']));
        header('X-Content-Type-Options: nosniff');
        echo $res['bytes'];
        exit;
    }

    /** Post-registration onboarding: connect Dropbox as the primary next step. */
    public function onboarding(Request $request): void
    {
        $user = $GLOBALS['current_user'] ?? null;
        if (!is_array($user)) {
            Response::redirect('/auth/register');
            return;
        }
        $workspace = $this->sessions->workspaceId($request);
        $dbx = (new DropboxClient($this->repo->pdo()))->account($workspace);
        View::render('onboarding', [
            'title' => 'Welcome to ILMU',
            'session' => null,
            'step' => 0,
            'user' => $user,
            'dbx' => $dbx,
            'flash' => null,
        ]);
    }

    /** Account panel for signed-in users. */
    public function account(Request $request): void
    {
        $user = $GLOBALS['current_user'] ?? null;
        if (!is_array($user)) {
            Response::redirect('/auth/login');
            return;
        }
        $workspace = $this->sessions->workspaceId($request);
        $dbx = (new DropboxClient($this->repo->pdo()))->account($workspace);
        $semesters = $this->repo->semesters($workspace);
        View::render('account', [
            'title' => 'Your account',
            'session' => null,
            'step' => 0,
            'user' => $user,
            'dbx' => $dbx,
            'semCount' => count($semesters),
            'already' => (bool) ($request->query['already'] ?? false),
            'csrf' => (string) ($GLOBALS['layout_session']['csrf_token'] ?? ''),
            'flash' => null,
        ]);
    }

    public function deleteAccount(Request $request): void
    {
        $user = $GLOBALS['current_user'] ?? null;
        if (!is_array($user)) {
            Response::redirect('/auth/login');
            return;
        }
        $auth = new AuthService($this->repo);
        $auth->deleteAccount((int) $user['id'], $this->files, $this->sessions);
        setcookie('ilmu_user', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        $this->sessions->clearCookie();
        Response::redirect('/?deleted=1');
    }

    /**
     * Start the OAuth2 + PKCE flow for the current workspace. Redirects the
     * browser to the Dropbox consent screen.
     */
    public function dropboxConnect(Request $request): void
    {
        // Never cache: each request must mint a fresh OAuth state.
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        if (!DropboxClient::isConfigured()) {
            if ($request->wantsJson()) {
                Response::error('E_DROPBOX_CONFIG', 'err.internal', 503);
            } else {
                Response::redirect('/upload?dbx=unconfigured');
            }
            return;
        }
        $workspace = $this->sessions->workspaceId($request);
        $auth = $this->dropbox()->startAuth($workspace, $this->dropboxRedirect($request));
        if ($request->wantsJson()) {
            Response::json(['ok' => true, 'url' => $auth['url']]);
        } else {
            Response::redirect($auth['url']);
        }
    }

    /** OAuth callback: exchanges the code and shows a friendly status page. */
    public function dropboxCallback(Request $request): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        $code = trim((string) ($request->query['code'] ?? ''));
        $state = trim((string) ($request->query['state'] ?? ''));
        $err = trim((string) ($request->query['error'] ?? ''));
        $workspace = $this->sessions->workspaceId($request);
        if ($err !== '' || $code === '' || $state === '') {
            Response::html('<!doctype html><meta charset="utf-8"><title>Dropbox</title><body style="font-family:system-ui;display:grid;place-items:center;min-height:100vh;margin:0"><div style="text-align:center"><h2>Dropbox not connected</h2><p>' . View::e($err !== '' ? $err : 'The connection was cancelled.') . '</p><a href="/upload">Back to Rakota</a></div></body>', 400);
            return;
        }
        try {
            $account = $this->dropbox()->finishAuth($workspace, $code, $this->dropboxRedirect($request), $state);
        } catch (\Throwable $e) {
            $reason = $e->getMessage();
            $msg = 'The connection link expired. Please try again.';
            if ($reason === 'dev_mode_user_limit') {
                $msg = 'Dropbox rejected the connection (401). If this keeps happening, the app owner should check the Dropbox App Console settings. Otherwise, go back and press Connect again.';
            } elseif ($reason === 'oauth_exchange' || str_starts_with($reason, 'token_http_')) {
                $msg = 'Dropbox did not accept the connection code. This happens when the consent screen is old — go back and press Connect again.';
            } elseif ($reason !== 'oauth_state') {
                $msg = 'Dropbox connection failed (' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '). Please try again.';
            }
            Response::html('<!doctype html><meta charset="utf-8"><title>Dropbox</title><body style="font-family:system-ui;display:grid;place-items:center;min-height:100vh;margin:0"><div style="text-align:center"><h2>Could not connect Dropbox</h2><p>' . $msg . '</p><p><a href="/dropbox/auth" style="display:inline-block;padding:10px 22px;background:#2456A6;color:#fff;border-radius:8px;text-decoration:none;font-weight:600">Try again</a> &nbsp; <a href="/upload">Back to Rakota</a></p></div></body>', 400);
            return;
        }
        if (($account['has_write'] ?? null) === false) {
            Response::html('<!doctype html><meta charset="utf-8"><title>Dropbox permission</title><body style="font-family:system-ui;display:grid;place-items:center;min-height:100vh;margin:0"><div style="text-align:center;max-width:520px"><h2>Dropbox connected, but write permission is still missing</h2><p>Rakota can read Dropbox files, but cannot save photos back yet. Tap Reconnect and make sure Dropbox shows the files-and-folders write permission.</p><p><a href="/dropbox/auth" style="display:inline-block;padding:10px 22px;background:#2456A6;color:#fff;border-radius:8px;text-decoration:none;font-weight:600">Reconnect Dropbox</a> &nbsp; <a href="/account">Account</a></p></div></body>', 409);
            return;
        }
        // The review page sees dbx=reconnected and resumes the pending sync-out
        // automatically, including every file that was kept safely in ILMU.
        Response::redirect('/review?dbx=reconnected');
    }

    public function dropboxStatus(Request $request): void
    {
        $workspace = $this->sessions->workspaceId($request);
        $account = $this->dropbox()->account($workspace);
        Response::json([
            'configured' => DropboxClient::isConfigured(),
            'connected' => $account !== null,
            'account' => $account,
            'needs_reconnect' => $account !== null && !empty($account['needs_reconnect']),
            'has_write' => $account['has_write'] ?? null,
            'reconnect_url' => '/dropbox/auth',
        ]);
    }

    public function dropboxDisconnect(Request $request): void
    {
        $workspace = $this->sessions->workspaceId($request);
        $this->dropbox()->disconnect($workspace);
        Response::json(['ok' => true]);
    }

    /**
     * Real-time watch: long-polls Dropbox (up to ~25s) and returns whether the
     * watched folder changed since the client's cursor. The client calls this
     * in a loop; when changes=true it re-fetches the folder and auto-imports
     * new image files.
     */
    public function dropboxWatch(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $workspace = $this->sessions->workspaceId($request);
        $cursor = (string) ($request->query['cursor'] ?? '');
        if ($cursor !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $cursor)) {
            Response::error('E_BAD_CURSOR', 'err.not_found', 422);
            return;
        }
        if ($this->dropbox()->account($workspace) === null) {
            Response::json(['connected' => false, 'changes' => false]);
            return;
        }
        @set_time_limit(40);
        ignore_user_abort(false);
        try {
            $res = $this->dropbox()->longpoll($workspace, '', $cursor !== '' ? $cursor : null);
        } catch (DropboxAuthException $e) {
            Response::json([
                'connected' => true,
                'changes' => false,
                'needs_reconnect' => true,
                'code' => 'DBX_RECONNECT',
                'reconnect_url' => '/dropbox/auth',
                'reason' => $e->reason,
            ]);
            return;
        }
        Response::json([
            'connected' => true,
            'changes' => $res['changes'],
            'cursor' => $res['cursor'],
        ]);
    }

    /**
     * Auto-import: list the folder again and import any NEW image files that
     * are not already in the session (by sha1 of downloaded bytes; the upload
     * pipeline skips duplicates). Returns the count and updated thumbnails.
     */
    public function dropboxSync(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $data = $request->json();
        $workspace = $this->sessions->workspaceId($request);
        if ($this->dropbox()->account($workspace) === null) {
            Response::json(['ok' => false, 'error' => 'not_connected']);
            return;
        }
        $path = (string) ($data['path'] ?? '');
        if ($path !== '' && (!str_starts_with($path, '/') || str_contains($path, '..'))) {
            Response::json(['ok' => false, 'error' => 'bad_path']);
            return;
        }
        $limit = max(1, min(10, (int) ($data['limit'] ?? 10)));
        try {
            $entries = $this->dropbox()->listFolder($workspace, $path);
        } catch (DropboxAuthException $e) {
            Response::json([
                'ok' => false,
                'error' => 'dropbox_reconnect',
                'code' => 'DBX_RECONNECT',
                'needs_reconnect' => true,
                'reconnect_url' => '/dropbox/auth',
                'reason' => $e->reason,
            ]);
            return;
        } catch (\Throwable) {
            Response::json(['ok' => false, 'error' => 'browse_failed']);
            return;
        }
        $imgExt = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];
        $photos = array_values(array_filter($entries, fn ($e) => $e['type'] === 'file' && in_array($e['ext'], $imgExt, true) && $e['bytes'] > 1024));
        // newest-first heuristic: Dropbox does not give mtimes in list; keep folder order
        $photos = array_slice($photos, 0, $limit);
        if ($photos === []) {
            Response::json(['ok' => true, 'imported' => 0, 'uploaded' => [], 'counts' => $this->repo->counts((string) $session['id'])]);
            return;
        }
        // reuse the import pipeline
        $files = array_map(fn ($p) => ['name' => $p['name'], 'path' => $p['path']], $photos);
        $request->json ?? null; // no-op; build the call directly
        $result = $this->dropboxImportFiles($session, $workspace, $files);
        Response::json($result);
    }

    /** @param array<int,array{name:string,path:string}> $files */
    private function dropboxImportFiles(array $session, string $workspace, array $files): array
    {
        $sessionId = (string) $session['id'];
        $maxBytes = max(1, \Ilmu\Config::int('MAX_UPLOAD_MB', 15)) * 1024 * 1024;
        $errors = [];
        $tmpFiles = [];
        $metas = [];
        $names = [];
        $tmpNames = [];
        $sizes = [];
        $fileErrors = [];
        foreach ($files as $i => $f) {
            $name = basename((string) $f['name']);
            $path = (string) $f['path'];
            if ($path === '' || !str_starts_with($path, '/') || str_contains($path, '..')) {
                $errors[] = ['code' => 'E_UPLOAD_TYPE', 'message' => 'One file had no valid path.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            try {
                $bytes = $this->dropbox()->downloadFile($workspace, $path);
            } catch (\Throwable) {
                $errors[] = ['code' => 'E_UPLOAD_TYPE', 'message' => 'Could not download ' . $name . '.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            if (strlen($bytes) > $maxBytes) {
                $errors[] = ['code' => 'E_UPLOAD_TOO_LARGE', 'message' => $name . ' is larger than ' . \Ilmu\Config::int('MAX_UPLOAD_MB', 15) . ' MB.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'dbx');
            if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
                $errors[] = ['code' => 'E_INTERNAL', 'message' => 'Server could not store ' . $name . '.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            $tmpFiles[] = $tmp;
            $names[$i] = $name;
            $tmpNames[$i] = $tmp;
            $sizes[$i] = strlen($bytes);
            $fileErrors[$i] = UPLOAD_ERR_OK;
            $metas[$i] = ['path' => 'b', 'sha1' => '', 'offset_min' => 480, 'name_class' => 'unknown', 'last_modified' => 0, 'orig_name' => $name, 'folder' => dirname($path)];
        }
        $pseudo = ['name' => $names, 'tmp_name' => $tmpNames, 'size' => $sizes, 'error' => $fileErrors];
                $this->enableDropboxStorageIfAvailable($workspace);
$result = $this->uploader->handle($sessionId, ['photos' => $pseudo], json_encode($metas), null);
        foreach ($tmpFiles as $t) {
            @unlink($t);
        }
        $this->repo->updateSession($sessionId, ['consent_at' => $session['consent_at'] ?: time()]);
        if ($result['uploaded'] !== []) {
            $this->repo->addEventLog($sessionId, 'dropbox_sync', count($result['uploaded']));
        }
        return [
            'ok' => true,
            'imported' => count($result['uploaded']) - $result['duplicates'],
            'uploaded' => $result['uploaded'],
            'duplicates' => $result['duplicates'],
            'errors' => array_merge($errors, $result['errors']),
            'counts' => $result['counts'],
        ];
    }

    /**
     * Sync OUT: write the semester's sorted photos into the user's Dropbox under
     * /ILMU/<subject>/ so they appear on their phone in the Dropbox app. Each photo
     * is only uploaded once (tracked via photo.was_synced flag in reasons metadata).
     */
    public function dropboxSyncOut(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $workspace = $this->sessions->workspaceId($request);
        $dbx = new DropboxClient($this->repo->pdo());
        $account = $dbx->account($workspace);
        if ($account === null) {
            Response::json(['ok' => false, 'error' => 'not_connected']);
            return;
        }
        $sessionId = (string) $session['id'];
        if (!empty($account['needs_reconnect']) || ($account['has_write'] ?? null) === false) {
            $pending = $this->repo->photos($sessionId, null, null, 500);
            Response::json([
                'ok' => false,
                'code' => 'DBX_RECONNECT',
                'error' => 'dropbox_reconnect',
                'message' => 'Dropbox needs write permission. Reconnect Dropbox once, then ILMU will finish the sync automatically.',
                'reconnect_url' => '/dropbox/auth',
                'sent' => 0,
                'remaining' => count(array_filter($pending, static fn ($p) => empty($p['dropbox_synced']) && !empty($p['file_path']))),
            ]);
            return;
        }
        $photos = $this->repo->photos($sessionId, null, null, 500);
        $sent = 0;
        $errors = 0;
        $skip = 0;
        $authError = null;
        $limit = 15; // per request, keep it fast; client loops
        foreach ($photos as $p) {
            if ($sent >= $limit) break;
            if (!empty($p['dropbox_synced'])) { $skip++; continue; }
            $path = (string) ($p['file_path'] ?? '');
            if ($path === '' || !is_file($path)) { $skip++; continue; }
            $bytes = file_get_contents($path);
            if ($bytes === false) { $skip++; continue; }
            $subject = $p['subject_name'] ?? null;
            $semClean = $this->safeName((string) ($session['name'] ?? 'Semester'));
            $folder = ($subject !== null ? '/ILMU/' . $semClean . '/' . $this->safeName((string) $subject) : '/ILMU/' . $semClean . '/Unclassified');
            $week = !empty($p['week_no']) ? (int) $p['week_no'] : null;
            if ($week === null) {
                $dateForWeek = null;
                if (($p['taken_utc'] ?? null) !== null) {
                    $dateForWeek = TimeUtil::localFromUtc((int) $p['taken_utc'], (int) ($p['tz_offset_min'] ?? 480))['date'];
                } elseif (!empty($p['doc_date'])) {
                    $dateForWeek = (string) $p['doc_date'];
                }
                if ($dateForWeek !== null && !empty($session['semester_start'])) {
                    $week = WeekCalculator::week((string) $session['semester_start'], $dateForWeek);
                }
            }
            if ($week !== null) {
                $folder .= '/Week ' . str_pad((string) $week, 2, '0', STR_PAD_LEFT);
            }
            $ext = $this->photoExtension($p);
            $isDoc = !isset($p['mime']) || !str_starts_with((string) $p['mime'], 'image/');
            $fname = ($isDoc ? 'document-' : 'photo-') . (int) $p['id'] . '.' . $ext;
            try {
                $dbx->createFolder($workspace, $folder);
                $dbx->uploadFile($workspace, $folder . '/' . $fname, $bytes);
                $this->repo->updatePhoto((int) $p['id'], ['dropbox_synced' => 1]);
                $sent++;
            } catch (DropboxAuthException $e) {
                $authError = $e;
                break;
            } catch (\Throwable) {
                $errors++;
            }
        }
        $remaining = 0;
        foreach ($photos as $p) {
            if (empty($p['dropbox_synced']) && !empty($p['file_path'])) $remaining++;
        }
        if ($sent > 0) {
            $this->repo->addEventLog($sessionId, 'dropbox_sync_out', $sent);
        }
        if ($authError !== null) {
            Response::json([
                'ok' => false,
                'code' => 'DBX_RECONNECT',
                'error' => 'dropbox_reconnect',
                'message' => 'Dropbox did not accept the sync. Reconnect Dropbox once, then ILMU will retry the remaining files automatically.',
                'reconnect_url' => '/dropbox/auth',
                'reason' => $authError->reason,
                'sent' => $sent,
                'skipped' => $skip,
                'errors' => $errors,
                'remaining' => $remaining,
            ]);
            return;
        }
        Response::json(['ok' => true, 'sent' => $sent, 'skipped' => $skip, 'errors' => $errors, 'remaining' => $remaining]);
    }

    private function photoExtension(array $p): string
    {
        $ext = strtolower((string) pathinfo((string) ($p['file_path'] ?? ''), PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'docx', 'pptx', 'xlsx', 'txt', 'md', 'csv', 'zip'], true)) {
            return $ext === 'jpeg' ? 'jpg' : $ext;
        }
        $mime = (string) ($p['mime'] ?? '');
        if (str_contains($mime, 'pdf')) return 'pdf';
        if (str_contains($mime, 'wordprocessingml')) return 'docx';
        if (str_contains($mime, 'presentationml')) return 'pptx';
        if (str_contains($mime, 'spreadsheetml')) return 'xlsx';
        if (str_contains($mime, 'zip')) return 'zip';
        if (str_contains($mime, 'csv')) return 'csv';
        if (str_contains($mime, 'markdown')) return 'md';
        if (str_starts_with($mime, 'text/')) return 'txt';
        return 'jpg';
    }

    private function safeName(string $name): string
    {
        $clean = preg_replace('/[^\p{L}\p{N} _-]+/u', '', $name) ?? '';
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
        return $clean !== '' ? mb_substr($clean, 0, 60) : 'Subject';
    }

    /** List files/folders in the connected account (picker UI). */
    public function dropboxBrowse(Request $request): void
    {
        $workspace = $this->sessions->workspaceId($request);
        $path = (string) ($request->query['path'] ?? '');
        if ($path !== '' && !str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        try {
            $entries = $this->dropbox()->listFolder($workspace, $path);
        } catch (DropboxAuthException $e) {
            Response::json([
                'error' => 'dropbox_reconnect',
                'code' => 'DBX_RECONNECT',
                'needs_reconnect' => true,
                'reconnect_url' => '/dropbox/auth',
                'reason' => $e->reason,
            ], 409);
            return;
        } catch (\Throwable $e) {
            $code = $e->getMessage();
            Response::json(['error' => $code === 'not_connected' ? 'not_connected' : 'browse_failed'], $code === 'not_connected' ? 400 : 502);
            return;
        }
        Response::json(['path' => $path, 'entries' => $entries]);
    }

    public function dropboxImport(Request $request): void
    {
        $session = $this->requireSession($request);
        if ($session === null) {
            return;
        }
        $data = $request->json();
        $files = $data['files'] ?? null;
        if (!is_array($files) || $files === []) {
            Response::error('E_UPLOAD_TYPE', 'err.upload_type', 422);
            return;
        }
        if (count($files) > 10) {
            Response::error('E_UPLOAD_LIMIT', 'err.upload_limit', 422);
            return;
        }
        $workspace = $this->sessions->workspaceId($request);
        if ($this->dropbox()->account($workspace) === null) {
            Response::error('E_DROPBOX_NOT_CONNECTED', 'err.dropbox_not_connected', 400);
            return;
        }
        $sessionId = (string) $session['id'];
        $maxBytes = max(1, \Ilmu\Config::int('MAX_UPLOAD_MB', 15)) * 1024 * 1024;
        $errors = [];
        $tmpFiles = [];
        $metas = [];
        $names = [];
        $tmpNames = [];
        $sizes = [];
        $fileErrors = [];
        foreach ($files as $i => $f) {
            $name = is_string($f['name'] ?? null) ? basename($f['name']) : 'dropbox.jpg';
            $path = is_string($f['path'] ?? null) ? $f['path'] : '';
            if ($path === '' || !str_starts_with($path, '/') || str_contains($path, '..')) {
                $errors[] = ['code' => 'E_UPLOAD_TYPE', 'message' => 'One file had no valid path.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            // download with the user's own access token
            try {
                $bytes = $this->dropbox()->downloadFile($workspace, $path);
            } catch (\Throwable) {
                $errors[] = ['code' => 'E_UPLOAD_TYPE', 'message' => 'Could not download ' . $name . ' from Dropbox.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            if (strlen($bytes) > $maxBytes) {
                $errors[] = ['code' => 'E_UPLOAD_TOO_LARGE', 'message' => $name . ' is larger than ' . \Ilmu\Config::int('MAX_UPLOAD_MB', 15) . ' MB.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'dbx');
            if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
                $errors[] = ['code' => 'E_INTERNAL', 'message' => 'Server could not store ' . $name . '.'];
                $names[$i] = $name; $tmpNames[$i] = ''; $sizes[$i] = 0; $fileErrors[$i] = UPLOAD_ERR_NO_FILE;
                continue;
            }
            $tmpFiles[] = $tmp;
            $names[$i] = $name;
            $tmpNames[$i] = $tmp;
            $sizes[$i] = strlen($bytes);
            $fileErrors[$i] = UPLOAD_ERR_OK;
            $metas[$i] = ['path' => 'b', 'sha1' => '', 'offset_min' => 480, 'name_class' => 'unknown', 'last_modified' => 0, 'orig_name' => $name, 'folder' => dirname($path)];
        }
        // Build a $_FILES-shaped array so the existing upload pipeline processes it.
        $pseudo = [
            'name' => $names,
            'tmp_name' => $tmpNames,
            'size' => $sizes,
            'error' => $fileErrors,
        ];
                $this->enableDropboxStorageIfAvailable($workspace);
$result = $this->uploader->handle($sessionId, ['photos' => $pseudo], json_encode($metas), null);
        foreach ($tmpFiles as $t) {
            @unlink($t);
        }
        $this->repo->updateSession($sessionId, ['consent_at' => $session['consent_at'] ?: time()]);
        if ($result['uploaded'] !== []) {
            $this->repo->addEventLog($sessionId, 'dropbox_import', count($result['uploaded']));
        }
        $outErrors = array_merge($errors, $result['errors']);
        Response::json([
            'ok' => true,
            'imported' => count($result['uploaded']) - $result['duplicates'],
            'uploaded' => $result['uploaded'],
            'duplicates' => $result['duplicates'],
            'errors' => $outErrors,
            'counts' => $result['counts'],
        ]);
    }

    public function feedback(Request $request): void
    {
        $session = $this->sessions->current($request);
        $data = $request->json();
        $rating = max(0, min(5, (int) ($data['rating'] ?? 0)));
        $comment = trim((string) ($data['comment'] ?? ''));
        if (mb_strlen($comment) > 500) {
            $comment = mb_substr($comment, 0, 500);
        }
        $st = $this->repo->pdo()->prepare('INSERT INTO feedback(session_id, rating, comment, weekly_use, baseline_minutes, created_at) VALUES(?,?,?,?,?,?)');
        $st->execute([
            $session['id'] ?? null,
            $rating > 0 ? $rating : null,
            $comment !== '' ? $comment : null,
            isset($data['weekly_use']) && $data['weekly_use'] !== null ? (int) (bool) $data['weekly_use'] : null,
            max(0, min(600, (int) ($data['baseline_minutes'] ?? 0))) ?: null,
            time(),
        ]);
        if ($session !== null) {
            $this->repo->addEventLog((string) $session['id'], 'feedback');
        }
        Response::json(['ok' => true]);
    }

    public function photo(Request $request, array $params): void
    {
        $session = $this->sessions->current($request);
        $id = (int) ($params['id'] ?? 0);
        $variant = (string) ($params['variant'] ?? 'thumb');
        $photo = $session !== null ? $this->repo->photo((string) $session['id'], $id) : null;
        $ownerId = $session !== null ? (string) $session['id'] : null;
        $owner = $session;
        if ($photo === null) {
            $photo = $this->repo->photoById($id);
            if ($photo === null) {
                http_response_code(404);
                return;
            }
            $owner = $this->repo->session((string) $photo['session_id']);
            if ($owner === null || !hash_equals((string) ($owner['workspace_id'] ?? ''), $this->sessions->workspaceId($request))) {
                http_response_code(404);
                return;
            }
            $ownerId = (string) $photo['session_id'];
        }
        if ($variant === 'view') {
            header_remove('Pragma');
            $srcMime = (string) ($photo['mime'] ?? '');
            if (!str_starts_with($srcMime, 'image/')) {
                http_response_code(404);
                return;
            }
            $cache = $ownerId !== null ? $this->files->viewPath($ownerId, $id) : '';
            if ($cache !== '' && is_file($cache)) {
                header('Content-Type: image/jpeg');
                header('Content-Length: ' . (filesize($cache) ?: 0));
                header('Cache-Control: private, max-age=86400');
                header('X-Content-Type-Options: nosniff');
                readfile($cache);
                return;
            }
            $src = (string) ($photo['file_path'] ?? '');
            try {
                if (str_starts_with($src, 'dropbox:')) {
                    $ownerWs = $owner !== null ? (string) ($owner['workspace_id'] ?? '') : '';
                    $ownerWs = $ownerWs !== '' ? $ownerWs : $this->sessions->workspaceId($request);
                    $bytes = (new DropboxClient($this->repo->pdo()))->downloadByPath($ownerWs, substr($src, 8));
                } else {
                    $base = $ownerId !== null ? (realpath(__DIR__ . '/../../../../storage/sessions/' . $ownerId) ?: '') : '';
                    $real = $src !== '' ? (realpath($src) ?: '') : '';
                    if ($base === '' || $real === '' || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
                        http_response_code(404);
                        return;
                    }
                    $bytes = (string) file_get_contents($real);
                }
                $view = ImageTools::toJpeg($bytes, 1400, 84)['bytes'];
                if ($cache !== '') {
                    @file_put_contents($cache, $view);
                    @chmod($cache, 0640);
                }
            } catch (\Throwable) {
                http_response_code(404);
                return;
            }
            header('Content-Type: image/jpeg');
            header('Content-Length: ' . strlen($view));
            header('Cache-Control: private, max-age=86400');
            header('X-Content-Type-Options: nosniff');
            echo $view;
            return;
        }
        // Media is private but cacheable; drop the dynamic-page Pragma default.
        header_remove('Pragma');
        $path = $variant === 'full' ? (string) ($photo['file_path'] ?? '') : (string) ($photo['thumb_path'] ?? '');
        $mime = (string) ($photo['mime'] ?? '');
        if ($variant !== 'full') {
            $mime = 'image/jpeg';
        } elseif ($mime === '' || !preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', $mime)) {
            $mime = preg_match('/\.jpe?g$/i', $path) ? 'image/jpeg' : 'application/octet-stream';
        }
        $fileNameSource = (string) ($photo['orig_name'] ?? '');
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $fileNameSource !== '' ? basename($fileNameSource) : basename($path)) ?: 'file';
        // Dropbox-stored photos: stream bytes from the owner's Dropbox on demand.
        if ($variant === 'full' && str_starts_with($path, 'dropbox:')) {
            $ownerWs = $owner !== null ? (string) ($owner['workspace_id'] ?? '') : '';
            $ownerWs = $ownerWs !== '' ? $ownerWs : $this->sessions->workspaceId($request);
            try {
                $bytes = (new DropboxClient($this->repo->pdo()))->downloadByPath($ownerWs, substr($path, 8));
            } catch (\Throwable) {
                http_response_code(404);
                return;
            }
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . strlen($bytes));
            header('Cache-Control: private, max-age=3600');
            header('X-Content-Type-Options: nosniff');
            if (!str_starts_with($mime, 'image/')) {
                header('Content-Disposition: inline; filename="' . $filename . '"');
            }
            echo $bytes;
            return;
        }
        $base = $ownerId !== null ? (realpath(__DIR__ . '/../../../../storage/sessions/' . $ownerId) ?: '') : '';
        $real = $path !== '' ? (realpath($path) ?: '') : '';
        if ($base === '' || $real === '' || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            http_response_code(404);
            return;
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (filesize($real) ?: 0));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        if (!str_starts_with($mime, 'image/')) {
            header('Content-Disposition: inline; filename="' . $filename . '"');
        }
        readfile($real);
    }

    public function phoneTest(Request $request): void
    {
        View::render('phone_test', [
            'title' => 'Phone metadata test',
            'session' => $this->sessions->current($request),
            'step' => 0,
            'flash' => null,
        ]);
    }

    public function privacy(Request $request): void
    {
        View::render('privacy', [
            'title' => View::t('privacy.title'),
            'session' => $this->sessions->current($request),
            'step' => 0,
            'flash' => null,
        ]);
    }

    public function health(Request $request): void
    {
        $key = (string) ($request->query['key'] ?? '');
        $expected = Config::get('HEALTH_KEY') !== '' ? Config::get('HEALTH_KEY') : Config::get('HEALTH_TOKEN');
        $allowed = $expected !== '' && $expected !== null && hash_equals($expected, $key);
        if (!$allowed) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                $adminDir = dirname(__DIR__, 4) . '/storage/sessions/admin';
                if (is_dir($adminDir)) {
                    session_save_path($adminDir);
                    session_name('ilmu_admin');
                    @session_start();
                }
            }
            $allowed = !empty($_SESSION['admin']);
        }
        if (!$allowed) {
            Response::error('E_AUTH', 'err.not_found', 403);
            return;
        }
        $checks = [];
        $checks['php_version'] = PHP_VERSION;
        $checks['sapi'] = PHP_SAPI;
        $checks['extensions'] = array_values(array_filter(['exif', 'gd', 'zip', 'curl', 'fileinfo', 'mbstring', 'intl', 'pdo_sqlite', 'imagick'], fn ($e) => extension_loaded($e)));
        $checks['limits'] = [
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'max_file_uploads' => ini_get('max_file_uploads'),
        ];
        $checks['imagick_heic'] = extension_loaded('imagick') && count(\Imagick::queryFormats('HEIC')) > 0;
        $storage = dirname(__DIR__, 4) . '/storage';
        try {
            $wal = $this->repo->pdo()->query('PRAGMA journal_mode')->fetchColumn();
            $checks['sqlite_wal'] = strtolower((string) $wal) === 'wal';
            $checks['sqlite_writable'] = is_writable($storage . '/db') && is_writable($storage . '/db/app.sqlite');
        } catch (\Throwable $e) {
            $checks['sqlite_wal'] = false;
            $checks['sqlite_writable'] = false;
        }
        $checks['schema_version'] = (new \Ilmu\Infra\Db\Db($storage . '/db/app.sqlite'))->schemaVersion();
        $checks['disk_free'] = @disk_free_space($storage) ?: 0;
        $checks['storage_used'] = $this->files->storageUsed();
        $checks['expired_sessions'] = count($this->repo->expiredSessions());
        $checks['oldest_session_folder_hours'] = $this->files->oldestSessionFolderAgeHours();
        $checks['ilmu_configured'] = Config::get('ILMU_BASE_URL') !== '' && Config::get('ILMU_API_KEY') !== '';
        $checks['ai_enabled'] = Config::bool('AI_ENABLED', false);
        $checks['app_env'] = Config::get('APP_ENV');
        $checks['htaccess'] = is_file(dirname(__DIR__, 4) . '/.htaccess');
        $checks['app_under_webroot'] = is_dir(dirname(__DIR__, 4) . '/app');
        $checks['exposure'] = $this->exposureChecks($request);
        Response::json(['ok' => true, 'checks' => $checks, 'request_id' => $GLOBALS['request_id'] ?? '']);
    }

    public function healthWrite(Request $request): void
    {
        $key = (string) ($request->query['key'] ?? '');
        $expected = Config::get('HEALTH_KEY') !== '' ? Config::get('HEALTH_KEY') : Config::get('HEALTH_TOKEN');
        if ($expected === '' || $expected === null || !hash_equals($expected, $key)) {
            Response::error('E_AUTH', 'err.not_found', 403);
            return;
        }
        $start = microtime(true);
        $n = 0;
        for ($i = 0; $i < 25; $i++) {
            $this->repo->addEventLog(null, 'health_write', 1);
            $n++;
        }
        Response::json(['ok' => true, 'writes' => $n, 'ms' => (int) round((microtime(true) - $start) * 1000)]);
    }

    /** @return array<string,mixed> */
    private function exposureChecks(Request $request): array
    {
        if (PHP_SAPI === 'cli-server') {
            return ['status' => 'skipped', 'reason' => 'single-threaded dev server'];
        }
        $base = rtrim(Config::get('APP_URL'), '/');
        if ($base === '') {
            $host = (string) ($request->server['HTTP_HOST'] ?? '');
            $base = ($request->isSecure() ? 'https://' : 'http://') . $host;
        }
        $result = [];
        foreach (['/.env', '/app/config.php', '/storage/db/app.sqlite'] as $path) {
            $ch = curl_init($base . $path);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_NOBODY => true,
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $result[$path] = ['status' => $code, 'protected' => in_array($code, [401, 403, 404], true)];
        }
        return $result;
    }

    private function aiFailureReason(string $error): string
    {
        if (preg_match('/free usage limit|free limit/i', $error)) {
            return 'The free AI limit is reached on every model.';
        }
        if (preg_match('/balance is empty|billed from your balance|E_AI_CREDITS/i', $error)) {
            return 'The paid DeepSeek backup needs OpenCode balance. Add credit in the OpenCode console, or use the local reader.';
        }
        if (preg_match('/could not reach|timed out|timeout|curl/i', $error)) {
            return 'The AI provider timed out. Your text is safe; press Retry AI in a moment.';
        }
        return mb_substr($error, 0, 220);
    }

    private function renderTimetable(array $session, Request $request, array $errors = [], array $warnings = [], ?string $pastedText = null, array $aiAttempts = []): void
    {
        $sessionId = (string) $session['id'];
        $versions = $this->repo->versions($sessionId);
        $latest = $versions !== [] ? end($versions) : null;
        $subjects = $this->repo->subjects($sessionId);
        $subjectMap = [];
        foreach ($subjects as $s) {
            $subjectMap[(int) $s['id']] = $s;
        }
        $slots = [];
        if ($latest !== null) {
            foreach ($latest['slots'] as $s) {
                $slots[] = [
                    'uid' => 'slot-' . (int) $s['id'],
                    'name' => (string) $s['subject_name'],
                    'code' => (string) ($s['subject_code'] ?? ''),
                    'weekday' => (int) $s['weekday'],
                    'start' => TimeUtil::hhmm((int) $s['start_min']),
                    'end' => TimeUtil::hhmm((int) $s['end_min']),
                    'type' => $s['type'],
                    'room' => $s['room'],
                    'color_idx' => (int) ($subjectMap[(int) $s['subject_id']]['color_idx'] ?? 0),
                ];
            }
        }
        $overrides = [];
        foreach ($this->repo->overrides($sessionId) as $o) {
            $overrides[] = [
                'on_date' => $o['on_date'],
                'kind' => $o['kind'],
                'subject_name' => $subjectMap[(int) $o['subject_id']]['name'] ?? '',
                'start' => $o['start_min'] !== null ? TimeUtil::hhmm((int) $o['start_min']) : '',
                'end' => $o['end_min'] !== null ? TimeUtil::hhmm((int) $o['end_min']) : '',
            ];
        }
        $flash = null;
        if (($request->query['saved'] ?? false)) {
            $flash = ['type' => 'success', 'message' => View::t('timetable.saved')];
        }
        $aiClient = new \Ilmu\Infra\Ilmu\IlmuClient($this->repo);
        $aiChain = [];
        if ($aiClient->enabled()) {
            $aiChain[] = $aiClient->textModel();
            foreach ($aiClient->fallbackModels() as $m) { $aiChain[] = $m; }
            foreach ($aiClient->paidFallbackModels() as $m) { $aiChain[] = $m . ' (paid)'; }
        }
        $aiChain[] = 'Local parser';
        View::render('timetable', [
            'title' => View::t('timetable.title'),
            'session' => $session,
            'step' => 1,
            'subjects' => $subjects,
            'slots' => $slots,
            'overrides' => $overrides,
            'effective' => $latest['effective_from'] ?? ($session['semester_start'] ?? ''),
            'errors' => $errors,
            'warnings' => $warnings,
            'pastedText' => $pastedText,
            'savedNow' => (bool) ($request->query['saved'] ?? false),
            'aiEnabled' => $this->ai->enabled(),
            'aiChain' => array_values(array_unique($aiChain)),
            'aiAttempts' => $aiAttempts,
            'flash' => $flash,
        ]);
    }

    /** When the workspace has a Dropbox connection, uploads store full files in the user's Dropbox. */
    private function enableDropboxStorageIfAvailable(string $workspace): void
    {
        $dbx = new DropboxClient($this->repo->pdo());
        if ($dbx->account($workspace) !== null) {
            $this->uploader->useDropboxStorage($dbx, $workspace);
        }
    }

    private function requireSession(Request $request): ?array
    {
        if (empty($GLOBALS['current_user'])) {
            if ($request->wantsJson()) {
                Response::error('E_AUTH_REQUIRED', 'err.auth_required', 401);
            } else {
                Response::redirect('/auth/login?next=' . rawurlencode($request->path));
            }
            return null;
        }
        $session = $this->sessions->current($request);
        if ($session === null) {
            if ($request->wantsJson()) {
                Response::error('E_SESSION_EXPIRED', 'err.session_expired', 401);
            } else {
                Response::redirect('/?expired=1');
            }
            return null;
        }
        return $session;
    }

    private function throttleSession(Request $request): void
    {
        $st = $this->repo->pdo()->prepare('SELECT COUNT(*) FROM sessions WHERE ip_hash = ? AND created_at > ?');
        $st->execute([$request->ipHash(), time() - 3600]);
        if ((int) $st->fetchColumn() >= 30) {
            Response::error('E_RATE_LIMIT', 'err.rate_limit', 429);
            exit;
        }
    }

    /** @return int[] */
    private function searchPhotoIds(string $sessionId, string $query): array
    {
        $safe = trim(preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $query) ?? '');
        if ($safe === '') {
            return [];
        }
        try {
            $st = $this->repo->pdo()->prepare('SELECT photo_id FROM photo_text_fts WHERE session_id = ? AND photo_text_fts MATCH ? LIMIT 200');
            $st->execute([$sessionId, '"' . str_replace('"', '', $safe) . '"']);
            $ids = array_values(array_unique(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN))));
            if ($ids !== []) {
                return $ids;
            }
        } catch (\Throwable) {
        }
        $st = $this->repo->pdo()->prepare('SELECT photo_id FROM photo_text WHERE session_id = ? AND body LIKE ? LIMIT 200');
        $st->execute([$sessionId, '%' . $safe . '%']);
        return array_values(array_unique(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN))));
    }

    private function decorate(array $p, ?string $semesterStart = null): array
    {
        $taken = null;
        $localDate = null;
        if ($p['taken_utc'] !== null) {
            $t = TimeUtil::localFromUtc((int) $p['taken_utc'], (int) ($p['tz_offset_min'] ?? 480));
            $taken = $t['date'] . ' ' . $t['time'];
            $localDate = $t['date'];
        }
        $p['taken_local'] = $taken;
        $p['category'] = $p['category'] ?? $this->assetCategory($p);
        $p['source_provider'] = $p['source_provider'] ?? (str_starts_with((string) ($p['file_path'] ?? ''), 'dropbox:') ? 'dropbox' : 'server');
        $p['week_source'] = $p['week_source'] ?? null;
        $p['date_source'] = $p['date_source'] ?? null;
        $p['text_preview'] = $p['text_preview'] ?? null;
        $dateForWeek = $localDate ?? (!empty($p['doc_date']) ? (string) $p['doc_date'] : null);
        $p['week'] = !empty($p['week_no'])
            ? (int) $p['week_no']
            : ($dateForWeek !== null ? WeekCalculator::week($semesterStart, $dateForWeek) : null);
        return $p;
    }

    private function assetCategory(array $p): string
    {
        $mime = strtolower((string) ($p['mime'] ?? ''));
        $name = strtolower((string) ($p['orig_name'] ?? ''));
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $source = (string) ($p['source_kind'] ?? '');
        if (str_starts_with($mime, 'image/')) {
            if ($source === 'screenshot') return 'screenshot';
            if ($source === 'messaging') return 'chat';
            return 'photo';
        }
        if (str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'm4v', 'webm', 'mov'], true)) return 'video';
        if ($mime === 'application/pdf' || $ext === 'pdf') return 'pdf';
        if (str_contains($mime, 'presentation') || $ext === 'pptx') return 'slides';
        if (str_contains($mime, 'spreadsheet') || in_array($ext, ['xlsx', 'csv'], true)) return 'sheet';
        if ($mime === 'application/zip' || $ext === 'zip') return 'zip';
        if (str_contains($mime, 'wordprocessing') || in_array($ext, ['docx', 'txt', 'md'], true)) return 'doc';
        return 'other';
    }

    private function exportOptions(Request $request, array $session): array
    {
        $data = $request->isPost() ? $request->json() : $request->query;
        $depth = (int) ($data['depth'] ?? $session['folder_depth'] ?? 2);
        $hasSubjects = array_key_exists('subjects', $data);
        $subjects = $data['subjects'] ?? null;
        $subjectIds = null;
        if (is_array($subjects)) {
            $subjectIds = array_values(array_filter(array_map('intval', $subjects)));
        } elseif (is_string($subjects) && $subjects !== '') {
            $subjectIds = array_map('intval', explode(',', $subjects));
        }
        return [
            'depth' => max(1, min(3, $depth)),
            'subjects' => ($subjectIds ?? []) !== [] ? $subjectIds : array_map(fn ($s) => (int) $s['id'], $this->repo->subjects((string) $session['id'])),
            'include_subjects' => !array_key_exists('include_subjects', $data) || !empty($data['include_subjects']),
            'include_personal' => !empty($data['include_personal']),
            'include_review' => !empty($data['include_review']),
            'include_documents' => !array_key_exists('include_documents', $data) || !empty($data['include_documents']),
            'week_from' => $data['week_from'] ?? '',
            'week_to' => $data['week_to'] ?? '',
            'include_titles' => !empty($data['include_titles']),
            'include_library' => !empty($data['include_library']),
            'include_combined' => !empty($data['include_combined']),
            'range_label' => (($data['week_from'] ?? '') !== '' || ($data['week_to'] ?? '') !== '') ? ('Weeks ' . ($data['week_from'] ?: '1') . '–' . ($data['week_to'] ?: 'all')) : '',
            'kind' => (string) ($data['kind'] ?? 'zip'),
        ];
    }
}
