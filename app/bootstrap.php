<?php
declare(strict_types=1);

use Ilmu\Config;
use Ilmu\Http\Controllers\AdminController;
use Ilmu\Http\Controllers\AuthController;
use Ilmu\Http\Controllers\AppController;
use Ilmu\Http\Request;
use Ilmu\Http\Response;
use Ilmu\Http\Router;
use Ilmu\Http\View;
use Ilmu\I18n;
use Ilmu\Infra\Db\Db;
use Ilmu\Infra\Db\Repo;
use Ilmu\Infra\Files\FileStore;
use Ilmu\Services\ExportService;
use Ilmu\Services\ImportService;
use Ilmu\Services\AiService;
use Ilmu\Services\AuthService;
use Ilmu\Infra\Ilmu\IlmuClient;
use Ilmu\Services\SampleService;
use Ilmu\Services\SessionService;
use Ilmu\Services\SortService;
use Ilmu\Services\TimetableService;
use Ilmu\Services\UploadService;

$root = dirname(__DIR__);
require __DIR__ . '/vendor/autoload.php';

Config::load($root . '/.env');
date_default_timezone_set(Config::get('TIMEZONE_DEFAULT', 'Asia/Kuala_Lumpur'));

$storage = $root . '/storage';
// Storage hardening: deny-all + PHP engine off as a second layer behind the guard.
$storageHt = $storage . '/.htaccess';
if (!is_file($storageHt)) {
    @file_put_contents($storageHt, "# ILMU storage: no web access, no PHP\nRequire all denied\nOptions -Indexes\n<IfModule mod_php.c>\n  php_flag engine off\n</IfModule>\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar\nRemoveType .php .phtml\n");
}
foreach (['db', 'logs', 'sessions', 'exports', 'tmp'] as $dir) {
    if (!is_dir($storage . '/' . $dir) && !mkdir($storage . '/' . $dir, 0770, true) && !is_dir($storage . '/' . $dir)) {
        http_response_code(500);
        exit('Storage is not writable.');
    }
}

$GLOBALS['request_id'] = bin2hex(random_bytes(8));
Response::securityHeaders();

$db = new Db($storage . '/db/app.sqlite');
try {
    $db->migrate(__DIR__ . '/migrations');
} catch (\Throwable $e) {
    error_log('ILMU migration error: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Database migration failed. Check storage permissions.');
}
$repo = new Repo($db->pdo());
// Admin settings override .env defaults at runtime.
foreach ([
    'ai_enabled' => 'AI_ENABLED',
    'default_grace_min' => 'DEFAULT_GRACE_MIN',
    'max_photos_per_session' => 'MAX_PHOTOS_PER_SESSION',
    'retention_hours' => 'SESSION_RETENTION_HOURS',
    'seconds_saved_per_photo' => 'SECONDS_SAVED_PER_PHOTO',
    'ai_budget_session_reads' => 'AI_BUDGET_SESSION_READS',
    'ai_daily_budget' => 'AI_BUDGET_DAILY',
    'ai_budget_session_imports' => 'AI_BUDGET_SESSION_IMPORTS',
] as $settingKey => $envKey) {
    $value = $repo->setting($settingKey);
    if ($value !== null && $value !== '') {
        Config::set($envKey, $value);
    }
}
$files = new FileStore($storage);
$sessions = new SessionService($repo, $files);
$authService = new AuthService($repo);
$auth = new AuthController($repo, $authService, $sessions);
$sorter = new SortService($repo);
$timetable = new TimetableService($repo, $sorter);
$attendance = new \Ilmu\Services\AttendanceService($repo);
$uploader = new UploadService($repo, $files, $sorter);
$uploader->useAttendance($attendance);
$exporter = new ExportService($repo, $files);
$sample = new SampleService($repo, $files, $sessions);
$ilmu = new IlmuClient($repo);
$ai = new AiService($repo, $files, $sorter, $ilmu);
$importer = new ImportService($repo, $timetable, $ai);

$request = Request::capture();
if (str_starts_with($request->path, '/admin')) {
    header('X-Robots-Tag: noindex, nofollow');
}
$currentUser = $auth->currentUser($request);
// A remembered user arriving on a new device adopts their own workspace.
if ($currentUser !== null) {
    $userWs = (string) $currentUser['workspace_id'];
    $browserWs = $_COOKIE[SessionService::WORKSPACE] ?? '';
    if (!is_string($browserWs) || !preg_match('/^[a-f0-9]{64}$/', (string) $browserWs) || $browserWs !== $userWs) {
        setcookie(SessionService::WORKSPACE, $userWs, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[SessionService::WORKSPACE] = $userWs;
    }
}
$GLOBALS['current_user'] = $currentUser;
$session = $sessions->current($request);
// The top bar must look the same on every page. Some controllers render their
// view with `session => null` (home, account), so the layout reads this stable
// request-level session instead of the per-view value.
$GLOBALS['layout_session'] = $session;

// Language: query override, then session, then cookie, then default.
$lang = (string) ($request->query['lang'] ?? '');
if (in_array($lang, ['en', 'ms'], true)) {
    if ($session !== null) {
        $repo->updateSession((string) $session['id'], ['locale' => $lang]);
        $session['locale'] = $lang;
    }
    setcookie('ilmu_lang', $lang, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
} elseif ($session !== null) {
    $lang = (string) $session['locale'];
} else {
    $lang = (string) ($_COOKIE['ilmu_lang'] ?? Config::get('DEFAULT_LOCALE', 'en'));
}
I18n::boot(in_array($lang, ['en', 'ms'], true) ? $lang : 'en', __DIR__ . '/lang');

// Lazy cleanup. Cheap when there is nothing to do.
try {
    $sessions->purgeExpired();
} catch (\Throwable) {
}

// CSRF: every mutating request except creating a session from the landing page.
$mutating = in_array($request->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
$exempt = in_array($request->path, ['/api/session', '/api/session/sample', '/health/write', '/admin/login', '/auth/login', '/auth/register', '/auth/logout'], true)
    || str_starts_with($request->path, '/admin/');
if ($mutating && !$exempt) {
    $provided = (string) ($request->header('X-CSRF-Token') ?: ($request->post['_csrf'] ?? ''));
    if ($session === null || $provided === '' || !hash_equals((string) $session['csrf_token'], $provided)) {
        if ($request->wantsJson()) {
            Response::error('E_CSRF', 'err.csrf', 419, $GLOBALS['request_id']);
        } else {
            http_response_code(419);
            View::render('errors/csrf', ['title' => 'Session expired', 'session' => $session, 'step' => 0, 'flash' => null]);
        }
        exit;
    }
}

set_exception_handler(function (\Throwable $e) use ($request, $storage): void {
    $line = json_encode([
        'ts' => date('c'),
        'request_id' => $GLOBALS['request_id'] ?? '',
        'route' => $request->path,
        'status' => 500,
        'error' => $e->getMessage(),
        'file' => basename($e->getFile()) . ':' . $e->getLine(),
    ], JSON_UNESCAPED_SLASHES);
    @file_put_contents($storage . '/logs/app-' . date('Y-m-d') . '.log', $line . "\n", FILE_APPEND);
    if ($request->wantsJson()) {
        Response::error('E_INTERNAL', 'err.internal', 500, $GLOBALS['request_id'] ?? '');
    } else {
        http_response_code(500);
        View::render('errors/500', ['title' => 'Something went wrong', 'session' => null, 'step' => 0, 'flash' => null]);
    }
});

$app = new AppController($repo, $files, $sessions, $sorter, $timetable, $uploader, $exporter, $sample, $importer, $ai);
$admin = new AdminController($repo, $files, $sessions, $storage);

$router = new Router();
require __DIR__ . '/routes.php';
$router->dispatch($request);
