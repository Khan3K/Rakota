<?php
declare(strict_types=1);

namespace Ilmu\Http\Controllers;

use Ilmu\Config;
use Ilmu\Http\Request;
use Ilmu\Http\Response;
use Ilmu\Http\View;
use Ilmu\Infra\Db\Repo;
use Ilmu\Domain\Files\FileGuard;
use Ilmu\Infra\Files\FileStore;
use Ilmu\Infra\Ilmu\AiException;
use Ilmu\Infra\Ilmu\IlmuClient;
use Ilmu\Infra\Mail\SmtpMailer;
use Ilmu\Services\AiAnalysisService;
use Ilmu\Services\BenchmarkService;
use Ilmu\Services\SessionService;

final class AdminController
{
    public function __construct(
        private readonly Repo $repo,
        private readonly FileStore $files,
        private readonly SessionService $sessions,
        private readonly string $storage
    ) {
    }

    public function loginForm(Request $request): void
    {
        $this->startAdminSession();
        if ($this->isLoggedIn()) {
            Response::redirect('/admin');
            return;
        }
        $error = null;
        if (($request->query['locked'] ?? false)) {
            $error = View::t('admin.locked');
        } elseif (($request->query['wrong'] ?? false)) {
            $error = View::t('admin.wrong');
        }
        View::render('admin/login', ['title' => View::t('admin.login'), 'session' => null, 'step' => 0, 'flash' => $error ? ['type' => 'error', 'message' => $error] : null, 'configured' => Config::get('ADMIN_PASSWORD_HASH') !== '']);
    }

    public function login(Request $request): void
    {
        $this->startAdminSession();
        $hash = Config::get('ADMIN_PASSWORD_HASH');
        if ($hash === '') {
            Response::redirect('/admin/login?wrong=1');
            return;
        }
        $ip = $request->ipHash();
        $st = $this->repo->pdo()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ? AND ok = 0 AND ts > ?');
        $st->execute([$ip, time() - 15 * 60]);
        if ((int) $st->fetchColumn() >= 5) {
            Response::redirect('/admin/login?locked=1');
            return;
        }
        $password = (string) ($request->post['password'] ?? '');
        $ok = password_verify($password, $hash);
        $st = $this->repo->pdo()->prepare('INSERT INTO login_attempts(ip_hash, ts, ok) VALUES(?,?,?)');
        $st->execute([$ip, time(), $ok ? 1 : 0]);
        if (!$ok) {
            Response::redirect('/admin/login?wrong=1');
            return;
        }
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['admin_last'] = time();
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
        $this->audit('login', 'admin');
        Response::redirect('/admin');
    }

    public function logout(Request $request): void
    {
        $this->startAdminSession();
        $this->verifyCsrf($request);
        $_SESSION = [];
        session_destroy();
        Response::redirect('/admin/login');
    }

    public function dashboard(Request $request): void
    {
        $this->requireLogin();
        $include = (bool) ($request->query['include'] ?? false);
        $filter = $include ? '1=1' : 's.is_sample = 0 AND s.is_test = 0';
        $pdo = $this->repo->pdo();
        $realSessions = (int) $pdo->query('SELECT COUNT(*) FROM sessions s WHERE ' . $filter . ' AND (SELECT COUNT(*) FROM photos p WHERE p.session_id = s.id) >= 5')->fetchColumn();
        $activeToday = (int) $pdo->query('SELECT COUNT(*) FROM sessions s WHERE ' . $filter . ' AND s.created_at >= ' . strtotime('today'))->fetchColumn();
        $photos = (int) $pdo->query('SELECT COUNT(*) FROM photos p JOIN sessions s ON s.id = p.session_id WHERE ' . $filter)->fetchColumn();
        $buckets = ['time' => 0, 'ai' => 0, 'personal' => 0, 'review' => 0];
        $rows = $pdo->query('SELECT p.bucket, p.method, COUNT(*) n FROM photos p JOIN sessions s ON s.id = p.session_id WHERE ' . $filter . ' GROUP BY p.bucket, p.method')->fetchAll();
        foreach ($rows as $r) {
            if ($r['bucket'] === 'subject') {
                $buckets[$r['method'] === 'time' ? 'time' : 'ai'] += (int) $r['n'];
            } elseif ($r['bucket'] === 'personal') {
                $buckets['personal'] += (int) $r['n'];
            } else {
                $buckets['review'] += (int) $r['n'];
            }
        }
        $auto = (int) $pdo->query('SELECT COUNT(*) FROM photos p JOIN sessions s ON s.id = p.session_id WHERE ' . $filter . " AND p.method IN ('time','ai') AND s.reviewed_at IS NOT NULL")->fetchColumn();
        $corrected = (int) $pdo->query('SELECT COUNT(DISTINCT p.id) FROM photos p JOIN sessions s ON s.id = p.session_id JOIN photo_events e ON e.photo_id = p.id WHERE ' . $filter . " AND s.reviewed_at IS NOT NULL AND e.actor = 'student'")->fetchColumn();
        $accuracy = $auto > 0 ? max(0, 1 - $corrected / $auto) : null;
        $importRows = (int) $pdo->query('SELECT COALESCE(SUM(rows_extracted),0) FROM imports WHERE status = \'saved\'')->fetchColumn();
        $importUnchanged = (int) $pdo->query('SELECT COALESCE(SUM(rows_unchanged),0) FROM imports WHERE status = \'saved\'')->fetchColumn();
        $importAcc = $importRows > 0 ? $importUnchanged / $importRows : null;
        $minutesSaved = (int) round(($buckets['time'] + $buckets['ai']) * (int) ($this->repo->setting('seconds_saved_per_photo', '6') ?? 6) / 60);
        $aiCalls = (int) $pdo->query('SELECT COUNT(*) FROM ai_calls')->fetchColumn();
        $aiFails = (int) $pdo->query('SELECT COUNT(*) FROM ai_calls WHERE ok = 0')->fetchColumn();
        $aiFailRate = $aiCalls > 0 ? $aiFails / $aiCalls : null;
        $avgLatency = $aiCalls > 0 ? (int) $pdo->query('SELECT COALESCE(AVG(latency_ms),0) FROM ai_calls')->fetchColumn() : 0;
        $errors24 = 0;
        foreach (glob($this->storage . '/logs/app-*.log') ?: [] as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $row = json_decode($line, true);
                if (is_array($row) && strtotime((string) ($row['ts'] ?? '')) > time() - 86400) {
                    $errors24++;
                }
            }
        }
        $feedbackAvg = $pdo->query('SELECT AVG(rating) FROM feedback WHERE rating IS NOT NULL')->fetchColumn();
        $weekly = $pdo->query('SELECT AVG(weekly_use) FROM feedback WHERE weekly_use IS NOT NULL')->fetchColumn();
        $recent = $pdo->query('SELECT s.*, (SELECT COUNT(*) FROM photos p WHERE p.session_id = s.id) n FROM sessions s ORDER BY s.created_at DESC LIMIT 20')->fetchAll();
        View::render('admin/dashboard', [
            'title' => View::t('admin.dashboard'),
            'session' => null,
            'step' => 0,
            'flash' => null,
            'admin' => $this->adminView(),
            'stats' => compact('realSessions', 'activeToday', 'photos', 'buckets', 'accuracy', 'importAcc', 'importRows', 'minutesSaved', 'aiCalls', 'aiFailRate', 'avgLatency', 'errors24', 'feedbackAvg', 'weekly'),
            'storageUsed' => $this->files->storageUsed(),
            'recent' => $recent,
            'include' => $include,
            'secondsSaved' => (int) ($this->repo->setting('seconds_saved_per_photo', '6') ?? 6),
            'audit' => $this->repo->pdo()->query('SELECT * FROM admin_audit ORDER BY id DESC LIMIT 8')->fetchAll(),
        ]);
    }

    public function sessions(Request $request): void
    {
        $this->requireLogin();
        $include = (bool) ($request->query['include'] ?? false);
        $where = $include ? '1=1' : 's.is_sample = 0 AND s.is_test = 0';
        $rows = $this->repo->pdo()->query('SELECT s.*, (SELECT COUNT(*) FROM photos p WHERE p.session_id = s.id) n FROM sessions s WHERE ' . $where . ' ORDER BY s.created_at DESC LIMIT 200')->fetchAll();
        View::render('admin/sessions', ['title' => View::t('admin.sessions'), 'session' => null, 'step' => 0, 'flash' => null, 'admin' => $this->adminView(), 'rows' => $rows, 'include' => $include]);
    }

    public function deleteSession(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $id = (string) ($request->post['session_id'] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/', $id)) {
            $this->sessions->purge($id);
            $this->audit('delete_session', $id);
        }
        Response::redirect('/admin/sessions');
    }

    /** List all user accounts with activity + Dropbox state. */
    public function wrongSortsCsv(Request $request): void
    {
        $this->requireLogin();
        $rows = $this->repo->pdo()->query('SELECT c.created_at, c.file_name, c.predicted_bucket, ps.name AS predicted_subject, c.correct_bucket, cs.name AS correct_subject, c.layer FROM sort_corrections c LEFT JOIN subjects ps ON ps.id = c.predicted_subject_id LEFT JOIN subjects cs ON cs.id = c.correct_subject_id ORDER BY c.id DESC')->fetchAll();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ilmu-wrong-sorts-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['date', 'file', 'predicted_bucket', 'predicted_subject', 'correct_bucket', 'correct_subject', 'layer']);
        foreach ($rows as $r) {
            fputcsv($out, [date('c', (int) $r['created_at']), $r['file_name'], $r['predicted_bucket'], $r['predicted_subject'], $r['correct_bucket'], $r['correct_subject'], $r['layer']]);
        }
        fclose($out);
    }

    public function users(Request $request): void
    {
        $this->requireLogin();
        $pdo = $this->repo->pdo();
        $rows = $pdo->query('SELECT u.*, (SELECT COUNT(*) FROM sessions s WHERE s.workspace_id = u.workspace_id) semesters, (SELECT d.email FROM dropbox_accounts d WHERE d.workspace_id = u.workspace_id) dropbox_email FROM users u ORDER BY u.created_at DESC LIMIT 500')->fetchAll();
        View::render('admin/users', ['title' => 'Accounts', 'session' => null, 'step' => 0, 'flash' => null, 'admin' => $this->adminView(), 'rows' => $rows]);
    }

    public function userAction(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $action = (string) ($request->post['action'] ?? '');
        $userId = (int) ($request->post['user_id'] ?? 0);
        if ($userId <= 0) {
            Response::redirect('/admin/users');
            return;
        }
        $auth = new \Ilmu\Services\AuthService($this->repo);
        $files = new \Ilmu\Infra\Files\FileStore($this->storage);
        $sessions = new \Ilmu\Services\SessionService($this->repo, $files);
        $newPassword = (string) ($request->post['new_password'] ?? '');
        try {
            switch ($action) {
                case 'ban':
                    $auth->ban($userId);
                    $this->audit('user_ban', (string) $userId);
                    Response::redirect('/admin/users?banned=' . $userId);
                    return;
                case 'unban':
                    $auth->unban($userId);
                    $this->audit('user_unban', (string) $userId);
                    Response::redirect('/admin/users?unbanned=' . $userId);
                    return;
                case 'reset_password':
                    $auth->resetPassword($userId, $newPassword);
                    $this->audit('user_password_reset', (string) $userId);
                    Response::redirect('/admin/users?reset=' . $userId);
                    return;
                case 'verify_email':
                    $auth->markVerified($userId);
                    $this->audit('user_verify', (string) $userId);
                    Response::redirect('/admin/users?verified=' . $userId);
                    return;
                case 'delete':
                    $auth->deleteAccount($userId, $files, $sessions);
                    $this->audit('user_delete', (string) $userId);
                    Response::redirect('/admin/users?deleted=1');
                    return;
            }
        } catch (\Throwable $e) {
            Response::redirect('/admin/users?error=' . urlencode($e->getMessage()));
            return;
        }
        Response::redirect('/admin/users');
    }

    public function feedback(Request $request): void
    {
        $this->requireLogin();
        $rows = $this->repo->pdo()->query('SELECT * FROM feedback ORDER BY created_at DESC LIMIT 200')->fetchAll();
        $avg = $this->repo->pdo()->query('SELECT AVG(rating) FROM feedback WHERE rating IS NOT NULL')->fetchColumn();
        $weekly = $this->repo->pdo()->query('SELECT AVG(weekly_use) FROM feedback WHERE weekly_use IS NOT NULL')->fetchColumn();
        $baseline = $this->repo->pdo()->query('SELECT AVG(baseline_minutes) FROM feedback WHERE baseline_minutes IS NOT NULL')->fetchColumn();
        View::render('admin/feedback', ['title' => View::t('admin.feedback'), 'session' => null, 'step' => 0, 'flash' => null, 'admin' => $this->adminView(), 'rows' => $rows, 'avg' => $avg, 'weekly' => $weekly, 'baseline' => $baseline]);
    }

    public function settings(Request $request): void
    {
        $this->requireLogin();
        $keys = ['ai_enabled', 'default_grace_min', 'max_photos_per_session', 'retention_hours', 'seconds_saved_per_photo', 'ai_budget_session_reads', 'ai_budget_session_imports', 'maintenance_banner', 'ai_base_url', 'ai_api_key', 'ai_go_base_url', 'ai_vision_model', 'ai_text_model', 'ai_fallback_model', 'ai_paid_fallback', 'ai_paid_models', 'ai_daily_budget', 'ai_daily_vision_cap', 'smtp_enabled', 'mail_transport', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from', 'smtp_from_name', 'smtp_last_error'];
        $settings = [];
        foreach ($keys as $key) {
            $settings[$key] = $this->repo->setting($key, '');
        }
        View::render('admin/settings', ['title' => View::t('admin.settings'), 'session' => null, 'step' => 0, 'flash' => null, 'admin' => $this->adminView(), 'settings' => $settings]);
    }

    public function saveSettings(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        foreach ($request->post as $key => $value) {
            if ($key === '_csrf' || !is_string($value)) {
                continue;
            }
            // keep the stored API key when the admin leaves the field blank
            if ($key === 'ai_api_key' && trim($value) === '') {
                continue;
            }
            if ($key === 'smtp_pass' && trim($value) === '') {
                continue;
            }
            if (in_array($key, ['ai_enabled', 'default_grace_min', 'max_photos_per_session', 'retention_hours', 'seconds_saved_per_photo', 'ai_budget_session_reads', 'ai_budget_session_imports', 'maintenance_banner', 'ai_base_url', 'ai_api_key', 'ai_go_base_url', 'ai_vision_model', 'ai_text_model', 'ai_fallback_model', 'ai_paid_fallback', 'ai_paid_models', 'ai_daily_budget', 'ai_daily_vision_cap', 'smtp_enabled', 'mail_transport', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from', 'smtp_from_name'], true)) {
                $this->repo->setSetting($key, $value);
            }
        }
        $this->audit('settings', 'update');
        Response::redirect('/admin/settings?saved=1');
    }

    public function smtpTest(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $mailer = new SmtpMailer($this->repo);
        $to = trim((string) ($request->post['to'] ?? ''));
        if ($to === '') {
            $to = $mailer->fromAddress();
        }
        try {
            $mailer->send(
                $to,
                'Rakota SMTP test',
                '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;padding:20px"><h2 style="margin:0 0 10px">SMTP works</h2><p style="margin:0">This is a test email from your Rakota settings.</p></div>',
                "SMTP works. This is a test email from your Rakota settings."
            );
            $this->repo->setSetting('smtp_last_error', '');
            Response::redirect('/admin/settings?smtp_test=ok');
        } catch (\Throwable $e) {
            error_log('SMTP test failed: ' . $e->getMessage());
            $this->repo->setSetting('smtp_last_error', mb_substr($e->getMessage(), 0, 500));
            Response::redirect('/admin/settings?smtp_test=fail');
        }
    }

    public function aiLab(Request $request): void
    {
        $this->requireLogin();
        $client = new IlmuClient($this->repo);
        $keys = ['ai_enabled', 'ai_base_url', 'ai_api_key', 'ai_go_base_url', 'ai_vision_model', 'ai_text_model', 'ai_fallback_model', 'ai_paid_fallback', 'ai_paid_models', 'ai_daily_budget'];
        $settings = [];
        foreach ($keys as $key) {
            $settings[$key] = $this->repo->setting($key, '');
        }
        $recent = $this->repo->pdo()
            ->query('SELECT ts, kind, ok, latency_ms, model, error_code FROM ai_calls ORDER BY id DESC LIMIT 12')
            ->fetchAll();
        View::render('admin/ai', [
            'title' => 'AI Lab',
            'session' => null,
            'step' => 0,
            'flash' => null,
            'admin' => $this->adminView(),
            'settings' => $settings,
            'enabled' => $client->enabled(),
            'hasKey' => (string) ($settings['ai_api_key'] ?? '') !== '' || Config::get('ILMU_API_KEY') !== '',
            'textModel' => $client->textModel(),
            'visionModel' => $client->visionModel(),
            'fallbackModel' => $client->fallbackModel(),
            'fallbackModels' => $client->fallbackModels(),
            'paidFallbackEnabled' => $client->paidFallbackEnabled(),
            'paidFallbackModels' => $client->paidFallbackModels(),
            'recent' => $recent,
            'scripts' => ['/assets/js/admin-ai-20261206ad.js'],
            'styles' => ['/assets/css/admin-ai-20261206d.css'],
        ]);
    }

    public function aiAnalyze(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $mode = (string) $request->input('mode', 'auto');
        $startPage = max(1, min(200, $request->int('start_page', 3)));
        $maxPages = max(1, min(50, $request->int('max_pages', 30)));
        $text = trim((string) $request->input('text', ''));
        $file = $request->files['file'] ?? null;
        $client = new IlmuClient($this->repo);
        $analysis = new AiAnalysisService($this->repo, $client);

        if (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $name = (string) ($file['name'] ?? 'file');
            $tmp = (string) ($file['tmp_name'] ?? '');
            $size = (int) ($file['size'] ?? 0);
            if ($size <= 0 || $size > 15 * 1024 * 1024) {
                Response::json(['ok' => false, 'error' => ['code' => 'E_UPLOAD_TOO_LARGE', 'message' => 'Choose a file smaller than 15 MB.'], 'result' => null], 422);
                return;
            }
            $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            $allowed = ['pdf', 'pptx', 'docx', 'xlsx', 'csv', 'txt', 'md', 'zip', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];
            if (!in_array($ext, $allowed, true)) {
                Response::json(['ok' => false, 'error' => ['code' => 'E_FILE_BLOCKED', 'message' => 'Use a PDF, slide deck, Word, Excel, CSV, text, ZIP or image file.'], 'result' => null], 422);
                return;
            }
            $raw = (string) file_get_contents($tmp);
            $guard = FileGuard::check($name, $raw);
            if (!$guard['ok']) {
                Response::json(['ok' => false, 'error' => ['code' => 'E_FILE_BLOCKED', 'message' => 'This file could not be opened safely.'], 'result' => null], 422);
                return;
            }
            $result = $analysis->analyzeFile($file, $mode, $startPage, $maxPages);
        } elseif ($text !== '') {
            $result = $analysis->analyzeText($text, $mode, $startPage);
        } else {
            Response::json(['ok' => false, 'error' => ['code' => 'E_EMPTY', 'message' => 'Choose a file or paste some text first.'], 'result' => null], 422);
            return;
        }
        $this->audit('ai', 'analyse ' . $mode);
        Response::json($result);
    }

    public function aiTest(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $client = new IlmuClient($this->repo);
        if (!$client->enabled()) {
            Response::json(['ok' => false, 'code' => 'E_AI_OFF', 'message' => 'AI is off, or the base URL, key or model is missing.']);
            return;
        }
        try {
            $res = $client->chat(
                [['role' => 'user', 'content' => 'Reply with JSON only: {"ok":true}']],
                $client->textModel(),
                30,
                40,
                true,
                null,
                'admin_test'
            );
            Response::json([
                'ok' => true,
                'model' => $client->lastModel() ?: $client->textModel(),
                'latency_ms' => (int) ($res['latency_ms'] ?? 0),
                'reply' => mb_substr((string) ($res['content'] ?? ''), 0, 240),
                'attempts' => $client->attempts(),
            ]);
        } catch (AiException $e) {
            Response::json([
                'ok' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
                'model' => $client->textModel(),
                'attempts' => $client->attempts(),
            ]);
        }
    }

    public function aiPreset(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $this->repo->setSetting('ai_base_url', 'https://opencode.ai/inference/openai/v1');
        $this->repo->setSetting('ai_text_model', 'big-pickle');
        $this->repo->setSetting('ai_vision_model', 'deepseek-v4.1-flash-free');
        $this->repo->setSetting('ai_enabled', '1');
        $this->audit('ai', 'preset');
        Response::redirect('/admin/ai?preset=1');
    }

    public function reindexMetadata(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $pdo = $this->repo->pdo();
        $rows = $pdo->query('SELECT id, orig_name, mime, source_kind, file_path, week_no, doc_date, week_source, date_source, text_chars FROM photos')->fetchAll();
        $n = 0;
        foreach ($rows as $p) {
            $name = (string) ($p['orig_name'] ?? '');
            $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            $mime = strtolower((string) ($p['mime'] ?? ''));
            $cat = 'other';
            if (str_starts_with($mime, 'image/')) {
                $cat = (string) ($p['source_kind'] ?? '') === 'screenshot' ? 'screenshot' : ((string) ($p['source_kind'] ?? '') === 'messaging' ? 'chat' : 'photo');
            } elseif (str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'm4v', 'webm', 'mov'], true)) $cat = 'video';
            elseif ($mime === 'application/pdf' || $ext === 'pdf') $cat = 'pdf';
            elseif (str_contains($mime, 'presentation') || $ext === 'pptx') $cat = 'slides';
            elseif (str_contains($mime, 'spreadsheet') || in_array($ext, ['xlsx', 'csv'], true)) $cat = 'sheet';
            elseif ($mime === 'application/zip' || $ext === 'zip') $cat = 'zip';
            elseif (str_contains($mime, 'wordprocessing') || in_array($ext, ['docx', 'txt', 'md'], true)) $cat = 'doc';
            $chars = $p['text_chars'];
            if ($chars === null) {
                $st = $pdo->prepare('SELECT COALESCE(LENGTH(body),0) FROM photo_text WHERE photo_id = ? LIMIT 1');
                $st->execute([(int) $p['id']]);
                $chars = (int) ($st->fetchColumn() ?: 0);
            }
            $this->repo->updatePhoto((int) $p['id'], [
                'name_base' => $name !== '' ? pathinfo($name, PATHINFO_FILENAME) : null,
                'extension' => $ext !== '' ? $ext : null,
                'category' => $cat,
                'source_provider' => str_starts_with((string) ($p['file_path'] ?? ''), 'dropbox:') ? 'dropbox' : 'server',
                'week_source' => $p['week_source'] ?? ($p['week_no'] !== null ? 'stored' : null),
                'date_source' => $p['date_source'] ?? ($p['doc_date'] !== null ? 'document_meta' : null),
                'text_chars' => $chars,
            ]);
            $n++;
        }
        $this->audit('reindex_metadata', (string) $n);
        Response::redirect('/admin/tools?reindexed=' . $n);
    }

    public function backupDb(Request $request): void
    {
        $this->requireLogin();
        $src = $this->storage . '/db/app.sqlite';
        if (!is_file($src)) {
            Response::redirect('/admin/tools?backup=missing');
            return;
        }
        $tmp = $this->storage . '/tmp/ilmu-db-' . date('Ymd-His') . '.sqlite';
        if (!is_dir(dirname($tmp))) {
            @mkdir(dirname($tmp), 0770, true);
        }
        $ok = false;
        try {
            // A consistent snapshot even while SQLite is open.
            $this->repo->pdo()->exec("VACUUM INTO '" . str_replace("'", "''", $tmp) . "'");
            $ok = is_file($tmp);
        } catch (\Throwable) {
            $ok = false;
        }
        if (!$ok) {
            $ok = @copy($src, $tmp);
        }
        if (!$ok) {
            Response::redirect('/admin/tools?backup=failed');
            return;
        }
        $this->audit('backup_db', basename($tmp));
        Response::file($tmp, 'application/octet-stream', 'ilmu-db-' . date('Y-m-d-His') . '.sqlite', true);
    }

    public function logs(Request $request): void
    {
        $this->requireLogin();
        $lines = [];
        $files = glob($this->storage . '/logs/app-*.log') ?: [];
        rsort($files);
        foreach ($files as $file) {
            $content = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            foreach (array_reverse($content) as $line) {
                if (count($lines) >= 100) {
                    break 2;
                }
                $lines[] = $line;
            }
        }
        View::render('admin/logs', ['title' => View::t('admin.logs'), 'session' => null, 'step' => 0, 'flash' => null, 'admin' => $this->adminView(), 'lines' => $lines]);
    }

    public function runBenchmark(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        (new BenchmarkService($this->repo))->run(true);
        $this->audit('benchmark', 'sample-set');
        Response::redirect('/admin/benchmark?ran=1');
    }

    public function benchmark(Request $request): void
    {
        $this->requireLogin();
        $runs = $this->repo->pdo()->query('SELECT * FROM benchmark_runs ORDER BY ts DESC LIMIT 20')->fetchAll();
        $items = $this->repo->pdo()->query('SELECT * FROM benchmark_items ORDER BY run_id DESC LIMIT 500')->fetchAll();
        View::render('admin/benchmark', ['title' => View::t('admin.benchmark'), 'session' => null, 'step' => 0, 'flash' => null, 'admin' => $this->adminView(), 'runs' => $runs, 'items' => $items]);
    }

    public function tools(Request $request): void
    {
        $this->requireLogin();
        View::render('admin/tools', ['title' => View::t('admin.tools'), 'session' => null, 'step' => 0, 'flash' => null, 'admin' => $this->adminView(), 'audit' => $this->repo->pdo()->query('SELECT * FROM admin_audit ORDER BY id DESC LIMIT 50')->fetchAll()]);
    }

    public function purge(Request $request): void
    {
        $this->requireLogin();
        $this->verifyCsrf($request);
        $n = $this->sessions->purgeExpired();
        $this->audit('purge_expired', (string) $n);
        Response::redirect('/admin/tools?purged=' . $n);
    }

    public function csv(Request $request): void
    {
        $this->requireLogin();
        $pdo = $this->repo->pdo();
        $rows = $pdo->query("SELECT date(s.created_at,'unixepoch') day, COUNT(DISTINCT s.id) sessions, COUNT(p.id) photos FROM sessions s LEFT JOIN photos p ON p.session_id = s.id WHERE s.is_sample = 0 AND s.is_test = 0 GROUP BY day ORDER BY day")->fetchAll();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ilmu-stats-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['day', 'sessions', 'photos']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['day'], $r['sessions'], $r['photos']]);
        }
        fclose($out);
        $this->audit('csv_export', 'stats');
    }

    /**
     * Enforce the optional ADMIN_IP_ALLOWLIST. Accepts plain IPs and CIDR
     * ranges separated by commas. An empty list keeps the historical
     * behaviour (any IP may reach the login form).
     */
    private function enforceIpAllowlist(): void
    {
        $allow = trim(Config::get('ADMIN_IP_ALLOWLIST', ''));
        if ($allow === '') {
            return;
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($forwarded !== '') {
            $ip = trim(explode(',', $forwarded)[0]);
        }
        $packed = @inet_pton($ip);
        if ($packed === false) {
            http_response_code(403);
            exit('Forbidden');
        }
        foreach (explode(',', $allow) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            if (str_contains($entry, '/')) {
                [$net, $bits] = explode('/', $entry, 2);
                $netPacked = @inet_pton($net);
                $bits = (int) $bits;
                if ($netPacked === false || strlen($netPacked) !== strlen($packed) || $bits < 0) {
                    continue;
                }
                $bits = min($bits, strlen($netPacked) * 8);
                $bytes = intdiv($bits, 8);
                $rem = $bits % 8;
                $match = substr($packed, 0, $bytes) === substr($netPacked, 0, $bytes);
                if ($match && $rem > 0) {
                    $mask = (0xFF << (8 - $rem)) & 0xFF;
                    $match = (ord($packed[$bytes]) & $mask) === (ord($netPacked[$bytes]) & $mask);
                }
                if ($match) {
                    return;
                }
            } elseif (@inet_pton($entry) === $packed) {
                return;
            }
        }
        http_response_code(403);
        exit('Forbidden');
    }

    private function startAdminSession(): void
    {
        $this->enforceIpAllowlist();
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $dir = $this->storage . '/sessions/admin';
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            return;
        }
        session_save_path($dir);
        session_name('ilmu_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])) === 'https',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }

    private function isLoggedIn(): bool
    {
        return !empty($_SESSION['admin']) && (int) ($_SESSION['admin_last'] ?? 0) > time() - 1800;
    }

    private function requireLogin(): void
    {
        $this->startAdminSession();
        if (!$this->isLoggedIn()) {
            Response::redirect('/admin/login');
            exit;
        }
        $_SESSION['admin_last'] = time();
    }

    private function verifyCsrf(Request $request): void
    {
        $token = (string) ($request->post['_csrf'] ?? $request->header('X-CSRF-Token'));
        if (empty($_SESSION['admin_csrf']) || !hash_equals((string) $_SESSION['admin_csrf'], $token)) {
            http_response_code(419);
            exit('Security token expired. Go back and try again.');
        }
    }

    private function audit(string $action, string $target): void
    {
        $st = $this->repo->pdo()->prepare('INSERT INTO admin_audit(ts, action, target) VALUES(?,?,?)');
        $st->execute([time(), $action, $target]);
    }

    private function adminView(): array
    {
        return ['csrf' => $_SESSION['admin_csrf'] ?? ''];
    }
}
