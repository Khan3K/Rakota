<?php
declare(strict_types=1);

/** @var Router $router */
/** @var AppController $app */
/** @var AdminController $admin */
/** @var \Ilmu\Http\Controllers\AuthController $auth */

$router->get('/', [$app, 'landing']);
$router->post('/api/session', [$app, 'createSession']);
$router->post('/api/account/delete', [$app, 'deleteAccount']);
$router->post('/api/session/sample', [$app, 'sampleSession']);
$router->delete('/api/session', [$app, 'deleteSession']);

$router->get('/semester', [$app, 'semester']);
$router->get('/calendar', [$app, 'calendar']);
$router->post('/api/semester/update', [$app, 'updateSemester']);
$router->post('/api/semester/delete', [$app, 'deleteSemester']);
$router->get('/open/{id}', [$app, 'openSemester']);
$router->get('/folder/{key}', [$app, 'folder']);
$router->post('/api/folder-upload', [$app, 'uploadFolder']);
$router->post('/api/folder/create', [$app, 'createFolder']);
$router->post('/api/folder/rename', [$app, 'renameFolder']);
$router->post('/api/folder/delete', [$app, 'deleteFolder']);
$router->post('/api/trash/restore', [$app, 'restorePhotos']);
$router->post('/api/trash/empty', [$app, 'emptyTrash']);

$router->get('/timetable', [$app, 'timetable']);
$router->post('/api/timetable', [$app, 'saveTimetable']);
$router->post('/api/subject/color', [$app, 'subjectColor']);
$router->post('/api/timetable/import', [$app, 'importTimetable']);
$router->get('/timetable/import/review/{id}', [$app, 'importReview']);
$router->post('/api/timetable/import/save', [$app, 'saveImportedTimetable']);
$router->post('/api/timetable/ics', [$app, 'importIcs']);

$router->get('/upload', [$app, 'upload']);
$router->post('/api/photos', [$app, 'uploadPhotos']);
$router->post('/api/photos/dropbox', [$app, 'dropboxImport']);
$router->post('/api/classify', [$app, 'classifyFile']);
$router->post('/api/course-map', [$app, 'learnCourse']);
$router->get('/dropbox/auth', [$app, 'dropboxConnect']);
$router->get('/dropbox/connect', [$app, 'dropboxConnect']);
$router->get('/dropbox/callback', [$app, 'dropboxCallback']);
$router->get('/api/dropbox/status', [$app, 'dropboxStatus']);
$router->post('/api/dropbox/disconnect', [$app, 'dropboxDisconnect']);
$router->get('/api/dropbox/browse', [$app, 'dropboxBrowse']);
$router->get('/api/dropbox/watch', [$app, 'dropboxWatch']);
$router->post('/api/dropbox/sync', [$app, 'dropboxSync']);
$router->post('/api/dropbox/sync-out', [$app, 'dropboxSyncOut']);

$router->get('/review', [$app, 'review']);
$router->get('/sorting', [$app, 'sorting']);
$router->post('/api/photo/{id}/verify', [$app, 'verifyPhoto']);
$router->post('/api/photos/move', [$app, 'movePhotos']);
$router->post('/api/photos/delete', [$app, 'deletePhotos']);
$router->post('/api/undo', [$app, 'undo']);
$router->post('/api/redo', [$app, 'redo']);
$router->post('/api/confirm', [$app, 'confirm']);
$router->post('/api/jobs/run', [$app, 'jobsRun']);
$router->get('/api/jobs/status', [$app, 'jobsStatus']);
$router->post('/api/clock-shift', [$app, 'applyClockShift']);
$router->post('/api/clock-shift/dismiss', [$app, 'dismissClockShift']);

$router->get('/export', [$app, 'exportPage']);
$router->post('/api/export/preview', [$app, 'exportPreview']);
$router->post('/api/export', [$app, 'exportBuild']);
$router->get('/download/{token}', [$app, 'download']);
$router->post('/api/feedback', [$app, 'feedback']);

$router->get('/photo/{id}/preview', [$app, 'photoPreview']);
$router->get('/photo/{id}/{variant}', [$app, 'photo']);
$router->post('/api/photo/{id}/edit', [$app, 'editPhoto']);
$router->post('/api/photo/{id}/ocr', [$app, 'photoOcr']);
$router->get('/privacy', [$app, 'privacy']);
$router->get('/attendance', [$app, 'attendance']);
$router->post('/api/attendance/mark', [$app, 'attendanceMark']);
$router->post('/api/attendance/toggle', [$app, 'attendanceToggle']);
$router->get('/wallpapers', [$app, 'wallpapers']);
$router->get('/wallpaper/download', [$app, 'wallpaperDownload']);
$router->get('/phone-test', [$app, 'phoneTest']);

$router->get('/health', [$app, 'health']);
$router->post('/health/write', [$app, 'healthWrite']);

$router->get('/account', [$app, 'account']);
$router->get('/onboarding', [$app, 'onboarding']);
$router->get('/auth/login', [$auth, 'loginForm']);
$router->post('/auth/login', [$auth, 'login']);
$router->get('/auth/register', [$auth, 'loginForm']);
$router->post('/auth/register', [$auth, 'register']);
$router->post('/auth/logout', [$auth, 'logout']);

$router->get('/admin/login', [$admin, 'loginForm']);
$router->post('/admin/login', [$admin, 'login']);
$router->post('/admin/logout', [$admin, 'logout']);
$router->get('/admin', [$admin, 'dashboard']);
$router->get('/admin/sessions', [$admin, 'sessions']);
$router->get('/admin/users', [$admin, 'users']);
$router->post('/admin/users/action', [$admin, 'userAction']);
$router->post('/admin/sessions/delete', [$admin, 'deleteSession']);
$router->get('/admin/feedback', [$admin, 'feedback']);
$router->get('/admin/settings', [$admin, 'settings']);
$router->post('/admin/settings', [$admin, 'saveSettings']);
$router->get('/admin/ai', [$admin, 'aiLab']);
$router->post('/admin/ai/analyze', [$admin, 'aiAnalyze']);
$router->post('/admin/ai/test', [$admin, 'aiTest']);
$router->post('/admin/ai/preset', [$admin, 'aiPreset']);
$router->get('/admin/logs', [$admin, 'logs']);
$router->get('/admin/benchmark', [$admin, 'benchmark']);
$router->post('/admin/benchmark/run', [$admin, 'runBenchmark']);
$router->get('/admin/tools', [$admin, 'tools']);
$router->post('/admin/tools/purge', [$admin, 'purge']);
$router->post('/admin/tools/reindex', [$admin, 'reindexMetadata']);
$router->get('/admin/tools/backup', [$admin, 'backupDb']);
$router->get('/admin/tools/csv', [$admin, 'csv']);
$router->get('/admin/wrong-sorts.csv', [$admin, 'wrongSortsCsv']);
