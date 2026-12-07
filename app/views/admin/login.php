<?php
use Ilmu\Http\View;
/** @var bool $configured */
?>
<main id="main" class="login-wrap">
  <div class="login-card">
    <div class="row" style="margin-bottom:20px">
      <img class="brand-mark brand-logo" src="<?= View::e(View::asset('/assets/icons/rakota-logo.png')) ?>" alt="Rakota" style="width:36px;height:36px">
      <div><h1 style="font-size:20px"><?= View::e(View::t('admin.login')) ?></h1><p class="caption">Rakota</p></div>
    </div>
    <div class="card">
      <?php if (!$configured): ?>
        <div class="callout warn" style="margin-bottom:16px"><?= View::icon('triangle-alert') ?><div>Admin login is not configured. Generate a password hash with <span class="mono">php bin/make-admin-hash.php</span> and set <span class="mono">ADMIN_PASSWORD_HASH</span> in <span class="mono">.env</span>.</div></div>
      <?php endif; ?>
      <form method="post" action="/admin/login" class="stack" style="gap:14px">
        <div class="field">
          <label for="password"><?= View::e(View::t('admin.password')) ?></label>
          <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button class="btn" type="submit" <?= $configured ? '' : 'disabled' ?>><?= View::icon('log-out') ?><?= View::e(View::t('admin.signin')) ?></button>
      </form>
      <p class="help" style="margin-top:12px"><?= View::e(View::t('admin.locked')) ?></p>
    </div>
    <p class="caption" style="margin-top:12px"><a href="/"><?= View::e(View::t('privacy.back')) ?></a></p>
  </div>
</main>
