<?php
use Ilmu\Http\View;
/** @var array $user */
/** @var array|null $dbx */
?>
<main id="main" class="page page-narrow stack">
  <section class="card pad-lg onboarding-card">
    <div style="text-align:center">
      <img class="brand-mark brand-logo" src="<?= View::e(View::asset('/assets/icons/rakota-logo.png')) ?>" alt="Rakota" style="margin:0 auto 14px;width:44px;height:44px;border-radius:12px">
      <h1 style="font-size:26px">Welcome to Rakota, <?= View::e((string) ($user['display_name'] ?: mb_strstr((string) $user['email'], '@', true) ?: 'friend')) ?> 👋</h1>
      <p class="card-sub" style="margin-top:8px;max-width:44ch;margin-left:auto;margin-right:auto">Your account is ready. One more step and your photos will sort themselves.</p>
    </div>

    <div class="divider"></div>

    <?php if ($dbx): ?>
      <?php $dbxNeeds = !empty($dbx['needs_reconnect']) || (($dbx['has_write'] ?? null) === false); ?>
      <div class="callout <?= $dbxNeeds ? 'warn' : 'success' ?>" style="margin:0">
        <?= View::icon($dbxNeeds ? 'triangle-alert' : 'circle-check') ?>
        <div class="grow">
          <?php if ($dbxNeeds): ?>
            <strong>Reconnect Dropbox once.</strong> <?= View::e((string) ($dbx['email'] ?? 'your account')) ?> — Dropbox needs to be reconnected before Rakota can save photos back. Your files stay safe in Rakota.
          <?php else: ?>
            <strong>Dropbox is connected.</strong> <?= View::e((string) ($dbx['email'] ?? 'your account')) ?> — new photos you add will appear automatically.
          <?php endif; ?>
        </div>
      </div>
      <div class="btn-row" style="justify-content:center;margin-top:18px">
        <?php if ($dbxNeeds): ?><a class="btn lg" href="/dropbox/auth"><?= View::icon('folder') ?>Reconnect Dropbox</a><?php else: ?><a class="btn lg" href="/upload"><?= View::icon('arrow-right') ?>Start adding photos</a><?php endif; ?>
      </div>
    <?php else: ?>
      <div style="text-align:center">
        <span class="fi" style="width:56px;height:56px;margin:0 auto 12px;border-radius:14px;background:var(--primary-tint);color:var(--primary);display:grid;place-items:center"><?= View::icon('folder', 'lg') ?></span>
        <h2 style="font-size:19px">Connect your Dropbox</h2>
        <p class="card-sub" style="margin-top:6px;max-width:40ch;margin-left:auto;margin-right:auto">This is where your lecture photos live. Connect once and Rakota can import them any time — on the upload page, new photos sync automatically.</p>
        <div class="btn-row" style="justify-content:center;margin-top:18px">
          <a class="btn lg" href="/dropbox/auth"><?= View::icon('folder') ?>Connect Dropbox now</a>
        </div>
        <p class="caption" style="margin-top:14px">Private: Rakota can only see files you pick. Disconnect any time.</p>
        <p class="caption" style="margin-top:6px;color:var(--text-3)"><?= View::icon('circle-help', 'sm') ?> Dropbox may show a "new app" warning — that's normal for new apps. Just click <strong>Continue</strong>, then <strong>Allow</strong>.</p>
        <div class="divider"></div>
        <a class="btn tertiary" href="/upload">Skip — take me to my photos</a>
      </div>
    <?php endif; ?>
  </section>
</main>
