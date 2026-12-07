<?php
use Ilmu\Http\View;
/** @var array $user */
/** @var array|null $dbx */
/** @var int $semCount */
/** @var bool $already */
?>
<main id="main" class="page page-narrow stack">
  <?php if (!empty($already)): ?>
    <div class="callout info" role="status">
      <?= View::icon('circle-help') ?>
      <div>You are already signed in as <strong><?= View::e((string) $user['email']) ?></strong>. Use this account below, or sign out to use a different one.</div>
    </div>
  <?php endif; ?>
  <section class="card pad-lg">
    <div class="row between" style="align-items:flex-start">
      <div>
        <h1 style="font-size:24px">Your account</h1>
        <p class="card-sub"><?= View::e((string) ($user['display_name'] ?: 'Rakota user')) ?> · signed in as <?= View::e((string) $user['email']) ?></p>
      </div>
      <form method="post" action="/auth/logout">
        <button class="btn danger-outline sm" type="submit"><?= View::icon('log-out', 'sm') ?>Sign out</button>
      </form>
    </div>

    <div class="divider"></div>

    <div class="row" style="gap:12px;flex-wrap:wrap">
      <span class="badge info"><?= View::icon('folder', 'sm') ?><?= (int) $semCount ?> <?= (int) $semCount === 1 ? 'semester' : 'semesters' ?></span>
      <span class="caption" style="margin-left:auto">Member since <?= date('j M Y', (int) $user['created_at']) ?></span>
    </div>
  </section>

  <section class="card pad-lg">
    <div class="row" style="gap:14px">
      <?= View::icon('folder', 'lg') ?>
      <div class="grow">
        <h2 style="font-size:18px">Dropbox</h2>
        <?php if ($dbx): ?>
          <?php $dbxNeeds = !empty($dbx['needs_reconnect']) || (($dbx['has_write'] ?? null) === false); ?>
          <?php if ($dbxNeeds): ?>
            <p class="card-sub" style="margin-top:4px"><strong style="color:var(--warning)">Reconnect needed</strong> — Dropbox is connected as <?= View::e((string) ($dbx['email'] ?? $dbx['name'] ?? 'your account')) ?>, but the connection needs to be refreshed before Rakota can save photos back.</p>
            <p class="caption" style="margin-top:4px">Reconnect once to grant write access. Rakota keeps every file and will finish the pending sync automatically.</p>
            <div class="btn-row" style="margin-top:12px">
              <a class="btn sm" href="/dropbox/auth"><?= View::icon('folder', 'sm') ?>Reconnect Dropbox</a>
              <button class="btn danger-outline sm" type="button" data-dbx-disconnect><?= View::icon('trash-2', 'sm') ?>Disconnect Dropbox</button>
            </div>
          <?php else: ?>
            <p class="card-sub" style="margin-top:4px"><strong style="color:var(--success)">Connected</strong> as <?= View::e((string) ($dbx['email'] ?? $dbx['name'] ?? 'your account')) ?>. Read and write access are enabled, so new photos sync to Dropbox automatically.</p>
            <div class="btn-row" style="margin-top:12px">
              <a class="btn secondary sm" href="/upload"><?= View::icon('upload', 'sm') ?>Import photos now</a>
              <button class="btn danger-outline sm" type="button" data-dbx-disconnect><?= View::icon('trash-2', 'sm') ?>Disconnect Dropbox</button>
            </div>
          <?php endif; ?>
        <?php else: ?>
          <p class="card-sub" style="margin-top:4px">Connect your own Dropbox to browse your photos and import them into Rakota. Your files stay in your account — Rakota can only see what you pick.</p>
          <p class="caption" style="margin-top:6px;color:var(--text-3)"><?= View::icon('circle-help', 'sm') ?> Dropbox may show a "new app" warning — that's normal. Click <strong>Continue</strong>, then <strong>Allow</strong>.</p>
          <div class="btn-row" style="margin-top:12px">
            <a class="btn sm" href="/dropbox/auth"><?= View::icon('folder', 'sm') ?>Connect Dropbox</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="card">
    <p class="card-sub">Your semesters, files and Dropbox connection are linked to this account. Sign in on any device to reach the same data.</p>
    <div class="btn-row" style="margin-top:10px">
      <a class="btn secondary" href="/"><?= View::icon('arrow-left', 'sm') ?>Back to my semesters</a>
      <a class="btn secondary" href="/upload"><?= View::icon('upload', 'sm') ?>Add files</a>
    </div>
  </section>

  <details class="card account-danger">
    <summary><?= View::icon('trash-2', 'sm') ?><strong>Delete my account</strong><span class="caption">This removes every semester, file and connection.</span></summary>
    <form method="post" action="/api/account/delete" data-confirm="Delete your account and every semester, file and Dropbox connection? This cannot be undone." style="margin-top:12px">
      <input type="hidden" name="_csrf" value="<?= View::e($csrf ?? '') ?>">
      <button class="btn danger-outline" type="submit"><?= View::icon('trash-2') ?>Delete account permanently</button>
    </form>
  </details>
</main>
<?php $scripts = ['/assets/js/account.js']; ?>

