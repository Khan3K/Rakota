<?php
use Ilmu\Http\View;
/** @var array $admin */
/** @var string $active */
$nav = [
    'dashboard' => ['admin.dashboard', '/admin', 'layout-dashboard'],
    'sessions' => ['admin.sessions', '/admin/sessions', 'list'],
    'users' => ['admin.users', '/admin/users', 'hand'],
    'feedback' => ['admin.feedback', '/admin/feedback', 'message-square'],
    'ai' => ['admin.ai', '/admin/ai', 'scan-text'],
    'settings' => ['admin.settings', '/admin/settings', 'settings'],
    'logs' => ['admin.logs', '/admin/logs', 'scroll-text'],
    'benchmark' => ['admin.benchmark', '/admin/benchmark', 'wrench'],
    'tools' => ['admin.tools', '/admin/tools', 'wrench'],
];
?>
<div class="admin-shell">
  <aside class="admin-side">
    <a class="brand" href="/admin" style="padding:0 10px 16px">
      <img class="brand-mark brand-logo" src="<?= View::e(View::asset('/assets/icons/rakota-logo.png')) ?>" alt="Rakota">
      <span>Rakota<small><?= View::e(View::t('admin.title')) ?></small></span>
    </a>
    <div class="folder-list">
      <?php foreach ($nav as $key => [$label, $url, $icon]): ?>
        <a class="folder-item <?= ($active ?? '') === $key ? 'active' : '' ?>" href="<?= View::e($url) ?>"><?= View::icon($icon) ?><span class="name"><?= View::e(View::t($label)) ?></span></a>
      <?php endforeach; ?>
    </div>
    <div class="divider"></div>
    <a class="folder-item" href="/health" target="_blank" rel="noopener"><?= View::icon('shield-check') ?><span class="name"><?= View::e(View::t('admin.health')) ?></span></a>
    <a class="folder-item" href="/" target="_blank" rel="noopener"><?= View::icon('arrow-left') ?><span class="name"><?= View::e(View::t('privacy.back')) ?></span></a>
    <form method="post" action="/admin/logout" style="margin-top:8px">
      <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf'] ?? '') ?>">
      <button class="folder-item" style="width:100%;background:none;border:0;font:inherit;cursor:pointer;text-align:left" type="submit"><?= View::icon('log-out') ?><span class="name"><?= View::e(View::t('admin.logout')) ?></span></button>
    </form>
  </aside>
  <main class="admin-main" id="main">
