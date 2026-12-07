<?php
use Ilmu\Http\View;
/** @var string $mode */
/** @var string|null $error */
/** @var bool $registered */
$isRegister = ($mode ?? 'login') === 'register';
?>
<main id="main" class="page page-narrow stack">
  <section class="card pad-lg auth-card">
    <div style="text-align:center">
      <img class="brand-mark brand-logo" src="<?= View::e(View::asset('/assets/icons/rakota-logo.png')) ?>" alt="Rakota" style="margin:0 auto 12px;width:40px;height:40px;border-radius:10px">
      <h1 style="font-size:24px"><?= $isRegister ? 'Create your account' : 'Welcome back' ?></h1>
      <p class="card-sub" style="margin-top:6px"><?= $isRegister
        ? 'Your semesters, photos and Dropbox connection will follow you to any device.'
        : 'Sign in to reach your semesters, photos and Dropbox connection.' ?></p>
    </div>

    <?php if (!empty($signedInEmail)): ?>
      <div class="callout warn" style="margin-top:16px">
        <?= View::icon('circle-help') ?><div>You are already signed in as <?= View::e((string) $signedInEmail) ?>. <a href="/account">View account</a> or <button type="submit" form="logout-mini" style="background:none;border:0;padding:0;color:var(--primary);font:inherit;text-decoration:underline;cursor:pointer">sign out</button><form id="logout-mini" method="post" action="/auth/logout" hidden></form> to use a different one.</div>
      </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
      <div class="callout danger" role="alert" style="margin-top:16px">
        <?= View::icon('triangle-alert') ?><div><?= View::e($error) ?></div>
      </div>
    <?php endif; ?>
    <?php if (!empty($registered)): ?>
      <div class="callout success" style="margin-top:16px">
        <?= View::icon('circle-check') ?><div>Account created. You are signed in.</div>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= $isRegister ? '/auth/register' : '/auth/login' ?>" class="stack" style="gap:12px;margin-top:20px">
      <input type="hidden" name="next" value="<?= View::e($next ?? '/') ?>">
      <?php if ($isRegister): ?>
        <div class="field">
          <label for="auth_name">Name <span class="caption">(optional)</span></label>
          <input class="input" id="auth_name" name="name" type="text" maxlength="80" autocomplete="name" placeholder="Your name">
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="auth_email">Email</label>
        <input class="input" id="auth_email" name="email" type="email" required maxlength="190" autocomplete="email" placeholder="you@example.com" value="<?= View::e((string) ($prefillEmail ?? '')) ?>" autofocus>
      </div>
      <div class="field">
        <label for="auth_password"><?= $isRegister ? 'Password (min 8 characters)' : 'Password' ?></label>
        <input class="input" id="auth_password" name="password" type="password" required minlength="<?= $isRegister ? 8 : 1 ?>" autocomplete="<?= $isRegister ? 'new-password' : 'current-password' ?>" placeholder="••••••••">
      </div>
      <label class="row" style="gap:8px;font-size:14px;color:var(--text-2);cursor:pointer">
        <input type="checkbox" name="remember" value="1" checked style="accent-color:var(--primary)"> Keep me signed in for 14 days
      </label>
      <?php if ($isRegister): ?>
        <div class="dbx-signup-box">
          <label class="row" style="gap:10px;cursor:pointer;align-items:flex-start">
            <input type="checkbox" name="connect_dropbox" value="1" checked style="accent-color:var(--primary);margin-top:3px;flex:0 0 auto">
            <span>
              <strong style="font-size:14px">Connect my Dropbox now</strong>
              <span class="caption" style="display:block;margin-top:2px">Your lecture photos live in Dropbox. Connect now and ILMU can import them straight away — new photos sync in automatically.</span>
              <span class="caption" style="display:block;margin-top:6px;color:var(--text-3)"><?= View::icon('circle-help', 'sm') ?> Dropbox may show a "new app" warning — that's normal for new apps. Just click <strong>Continue</strong>, then <strong>Allow</strong>.</span>
            </span>
          </label>
        </div>
      <?php endif; ?>
      <button class="btn lg" type="submit"><?= View::icon('check') ?><?= $isRegister ? 'Create account & connect Dropbox' : 'Sign in' ?></button>
    </form>

    <div class="divider"></div>
    <p class="card-sub" style="text-align:center">
      <?= $isRegister ? 'Already have an account?' : 'New here?' ?>
      <a href="/auth/login<?= $isRegister ? '' : '?mode=register' ?>" style="margin-left:4px"><?= $isRegister ? 'Sign in' : 'Create an account' ?></a>
    </p>
    <div class="caption" style="text-align:center;margin-top:8px">A free account keeps your semesters and photos private. Sign in or create one above to start sorting.</div>
  </section>
</main>
