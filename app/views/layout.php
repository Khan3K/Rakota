<?php
/** @var string $content */
/** @var string $title */
/** @var array<string,mixed>|null $session */
/** @var int $step */
/** @var string $locale */
/** @var string $csrf */
/** @var array{type:string,message:string}|null $flash */
use Ilmu\Http\View;
// Stable across pages: a view may render with session => null (home/account)
// while the request still has an active semester. The header must not flicker.
$navSession = $GLOBALS['layout_session'] ?? $session;
$headerWeek = null;
if ($navSession && !empty($navSession['semester_start'])) {
    $hWeek = \Ilmu\Domain\Sort\WeekCalculator::week((string) $navSession['semester_start'], date('Y-m-d'));
    if ($hWeek !== null && $hWeek >= 1 && $hWeek <= 60) {
        $headerWeek = $hWeek;
    }
}
$headerLabel = $navSession ? ($navSession['name'] ?: View::t('app.tagline')) : View::t('app.tagline');
if ($headerWeek !== null) {
    $headerLabel .= ' · Week ' . str_pad((string) $headerWeek, 2, '0', STR_PAD_LEFT);
}
$isApp = $navSession !== null && $step > 0;
$steps = [
    1 => ['key' => 'step.timetable', 'url' => '/timetable'],
    2 => ['key' => 'step.upload', 'url' => '/upload'],
    3 => ['key' => 'step.review', 'url' => '/review'],
    4 => ['key' => 'step.export', 'url' => '/export'],
];
$otherLang = $locale === 'ms' ? 'en' : 'ms';
$appUrl = $_SERVER['REQUEST_URI'] ?? '/';
$appPath = parse_url($appUrl, PHP_URL_PATH) ?: '/';
$appQuery = [];
parse_str((string) parse_url($appUrl, PHP_URL_QUERY), $appQuery);
unset($appQuery['lang']);
$appQuery['lang'] = $otherLang;
$langUrl = $appPath . '?' . http_build_query($appQuery);
?>
<!doctype html>
<html lang="<?= View::e($locale) ?>" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= View::e($csrf) ?>">
<meta name="color-scheme" content="light dark">
<title><?= View::e($title) ?> · Rakota</title>
<link rel="manifest" href="<?= View::e(View::asset('/manifest.webmanifest')) ?>">
<link rel="icon" href="<?= View::e(View::asset('/assets/icons/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= View::e(View::asset('/assets/css/app-20261207c.css')) ?>">
<link rel="stylesheet" href="<?= View::e(View::asset('/assets/css/password-toggle-20261210b.css')) ?>">
<?php foreach (($styles ?? []) as $style): ?>
<link rel="stylesheet" href="<?= View::e(View::asset((string) $style)) ?>">
<?php endforeach; ?>
<script src="<?= View::e(View::asset('/assets/js/theme.js')) ?>"></script>
<?php if ($locale === 'ms'): ?><script src="<?= View::e(View::asset('/assets/js/bm.js')) ?>" defer></script><?php endif; ?>
</head>
<body data-session-active="<?= $navSession ? '1' : '0' ?>" data-signed-in="<?= !empty($GLOBALS['current_user']) ? '1' : '0' ?>">
<a class="skip" href="#main">Skip to content</a>
<div class="offline" id="offline-banner"><?= View::e(View::t('misc.offline')) ?></div>
<?php if (empty($adminPage)): ?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="/">
      <img class="brand-mark brand-logo" src="<?= View::e(View::asset('/assets/icons/rakota-logo.png')) ?>" alt="">
      <span><?= View::e(View::t('app.name')) ?><small><?= View::e($headerLabel) ?></small></span>
    </a>
    <span class="topbar-spacer"></span>
    <nav class="topbar-actions" aria-label="Settings">
      <?php if ($navSession): ?>
        <a class="lang-link" href="<?= View::e($langUrl) ?>"><?= $otherLang === 'en' ? 'EN' : 'BM' ?></a>
      <?php else: ?>
        <a class="lang-link" href="/?lang=<?= View::e($otherLang) ?>"><?= $otherLang === 'en' ? 'EN' : 'BM' ?></a>
      <?php endif; ?>
      <button class="icon-btn" type="button" data-theme-toggle aria-label="<?= View::e(View::t('nav.theme')) ?>" title="<?= View::e(View::t('nav.theme')) ?>">
        <svg class="icon" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-moon" data-theme-icon></use></svg>
      </button>
      <?php if (!empty($GLOBALS['current_user'])): ?>
        <details class="menu account-menu">
          <summary class="account-btn" title="<?= View::e((string) ($GLOBALS['current_user']['email'] ?? '')) ?>">
            <span class="avatar"><?= View::e(strtoupper(mb_substr((string) (($GLOBALS['current_user']['display_name'] ?? '') ?: mb_strstr((string) $GLOBALS['current_user']['email'], '@', true) ?: 'U'), 0, 1))) ?></span>
            <span class="account-name"><?= View::e((string) (($GLOBALS['current_user']['display_name'] ?? '') ?: mb_strstr((string) $GLOBALS['current_user']['email'], '@', true) ?: 'Account')) ?></span>
            <?= View::icon('chevron-down', 'sm') ?>
          </summary>
          <div class="menu-panel account-panel">
            <div class="account-head">
              <strong><?= View::e((string) (($GLOBALS['current_user']['display_name'] ?? '') ?: 'Account')) ?></strong>
              <span class="caption"><?= View::e((string) $GLOBALS['current_user']['email']) ?></span>
            </div>
            <a href="/account"><?= View::icon('settings', 'sm') ?>Account & Dropbox</a>
            <a href="/upload"><?= View::icon('upload', 'sm') ?>Add files</a>
            <a href="/review"><?= View::icon('image-plus', 'sm') ?>Review photos</a>
            <a href="/privacy"><?= View::icon('shield-check', 'sm') ?>Privacy</a>
            <form method="post" action="/auth/logout">
              <button type="submit" class="menu-danger"><?= View::icon('log-out', 'sm') ?>Sign out</button>
            </form>
          </div>
        </details>
      <?php else: ?>
        <a class="btn sm account-signin" href="/auth/login"><?= View::icon('hand', 'sm') ?>Sign in</a>
      <?php endif; ?>
      <a class="icon-btn privacy-top" data-label="Privacy" href="/privacy" aria-label="<?= View::e(View::t('nav.privacy')) ?>" title="<?= View::e(View::t('nav.privacy')) ?>">
        <svg class="icon" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-shield-check"></use></svg>
      </a>
      <?php if ($navSession): ?>
      <div class="topbar-nav">
        <a class="icon-btn" data-label="Folders" href="/semester" aria-label="<?= View::e(View::t('semester.folders')) ?>" title="<?= View::e(View::t('semester.folders')) ?>">
          <svg class="icon" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-folder"></use></svg>
        </a>
        <a class="icon-btn" data-label="Timetable" href="/timetable" aria-label="<?= View::e(View::t('nav.timetable')) ?>" title="<?= View::e(View::t('nav.timetable')) ?>">
          <svg class="icon" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-calendar-days"></use></svg>
        </a>
        <a class="icon-btn" data-label="Wallpaper" href="/wallpapers" aria-label="Wallpaper studio" title="Wallpaper studio">
          <svg class="icon" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-image-plus"></use></svg>
        </a>
        <a class="icon-btn" data-label="Export" href="/export" aria-label="<?= View::e(View::t('nav.export')) ?>" title="<?= View::e(View::t('nav.export')) ?>">
          <svg class="icon" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-download"></use></svg>
        </a>
      </div>
      <details class="menu nav-more">
        <summary class="icon-btn" aria-label="More pages" title="More pages"><?= View::icon('ellipsis-vertical') ?></summary>
        <div class="menu-panel nav-more-panel">
          <a href="/semester"><?= View::icon('folder', 'sm') ?>Folders</a>
          <a href="/timetable"><?= View::icon('calendar-days', 'sm') ?>Timetable</a>
          <a href="/sorting"><?= View::icon('list', 'sm') ?>Sorting log</a>
          <a href="/wallpapers"><?= View::icon('image-plus', 'sm') ?>Wallpaper</a>
          <a href="/export"><?= View::icon('download', 'sm') ?>Export</a>
          <a href="/privacy"><?= View::icon('shield-check', 'sm') ?>Privacy</a>
        </div>
      </details>
      <?php endif; ?>
    </nav>
  </div>
</header>
<?php endif; ?>

<?php if ($flash !== null): ?>
<div class="page page-flash" style="padding-bottom:0">
  <div class="callout <?= View::e($flash['type'] === 'error' ? 'danger' : $flash['type']) ?>" role="status">
    <?= View::icon($flash['type'] === 'error' ? 'triangle-alert' : ($flash['type'] === 'success' ? 'circle-check' : 'circle-help')) ?>
    <div><?= View::e($flash['message']) ?></div>
  </div>
</div>
<?php endif; ?>

<?= $content ?>

<div class="toast-wrap" id="toast-wrap" aria-live="polite"></div>
<script src="<?= View::e(View::asset('/assets/js/app.js')) ?>" defer></script>
<script src="<?= View::e(View::asset('/assets/js/spa.js')) ?>" defer></script>
<script src="<?= View::e(View::asset('/assets/js/password-toggle-20261210a.js')) ?>" defer></script>
<?php foreach (($scripts ?? []) as $script): ?>
<script src="<?= View::e(View::asset($script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
