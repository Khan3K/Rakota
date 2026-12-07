<?php
use Ilmu\Http\View;
/** @var array|null $dbxAccount */
$dbx = $dbxAccount ?? null;
$signedIn = !empty($GLOBALS['current_user']);
?>
<main id="main" class="page page-wide stack">
  <section class="hero2">
    <div class="hero2-copy">
      <span class="hero-eyebrow"><?= View::icon('clock', 'sm') ?>Sorted by class time, automatically</span>
      <h1><?= View::e(View::t('landing.title')) ?></h1>
      <p class="lead"><?= View::e(View::t('landing.lead')) ?></p>
      <div class="actions">
        <?php if ($signedIn): ?>
          <button class="btn lg" type="button" data-open-dialog="semester-dialog"><?= View::icon('image-plus') ?><?= View::e(View::t('landing.cta')) ?></button>
        <?php else: ?>
          <a class="btn lg" href="/auth/login?next=/"><?= View::icon('hand') ?>Sign in to sort my photos</a>
        <?php endif; ?>
      </div>

      <p class="hero-cta-note">Free account · sign in to sort · photos stay private on your phone</p>
    </div>
    <div class="hero2-visual">
      <div class="hero-shot" role="img" aria-label="<?= View::e(View::t('landing.preview.alt')) ?>">
        <div class="bar" aria-hidden="true"><i></i><i></i><i></i><span class="url">Rakota · review board</span></div>
        <div class="body">
          <div class="side" aria-hidden="true">
            <div class="hero-folder on"><span class="swatch" style="background:var(--c1)"></span>Data Structures<span class="n">24</span></div>
            <div class="hero-folder"><span class="swatch" style="background:var(--c2)"></span>Database Systems<span class="n">18</span></div>
            <div class="hero-folder"><span class="swatch" style="background:var(--c3)"></span>Networks<span class="n">12</span></div>
            <div class="hero-folder"><span class="swatch" style="background:var(--c4)"></span>Mathematics<span class="n">15</span></div>
            <div class="hero-folder"><span class="swatch" style="background:var(--c5)"></span>Software Eng.<span class="n">21</span></div>
            <div class="hero-folder"><span class="swatch" style="background:var(--c8)"></span>Personal<span class="n">9</span></div>
          </div>
          <div class="tiles" aria-hidden="true">
            <span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span>
          </div>
        </div>
      </div>
      <div class="hero-live <?= $dbx ? 'on' : '' ?>">
        <span class="pulse-dot"></span>
        <?= $dbx ? 'Dropbox connected · syncs while you browse' : 'Dropbox ready · connect in one click' ?>
      </div>
    </div>
  </section>

  <section class="feature-grid" aria-label="What Rakota does">
    <a class="feature" href="<?= $signedIn ? '/timetable' : '/auth/login?next=/' ?>" <?= $signedIn ? 'data-open-dialog="semester-dialog"' : '' ?>>
      <span class="fi"><?= View::icon('clock') ?></span>
      <h3>Sorts by timetable</h3>
      <p>The time each photo was taken decides its subject folder. No tagging.</p>
    </a>
    <div class="feature">
      <span class="fi"><?= View::icon('scan-text') ?></span>
      <h3>Reads slides</h3>
      <p>When time is missing, Rakota reads the slide text to place the photo.</p>
    </div>
    <div class="feature">
      <span class="fi"><?= View::icon('folder') ?></span>
      <h3>Connects your Dropbox</h3>
      <p>Browse your own photos and import them. New files sync while the upload page is open.</p>
    </div>
    <div class="feature">
      <span class="fi"><?= View::icon('pencil') ?></span>
      <h3>Edits and unblurs</h3>
      <p>Rotate, crop, brighten and sharpen photos right in the browser.</p>
    </div>
    <div class="feature">
      <span class="fi"><?= View::icon('download') ?></span>
      <h3>Exports folders & PDF</h3>
      <p>One ZIP with subject folders and a PDF per subject, ready to study.</p>
    </div>
    <div class="feature">
      <span class="fi"><?= View::icon('shield-check') ?></span>
      <h3>Private by default</h3>
      <p>No GPS leaves your phone. Photos are deleted after 30 days or on demand.</p>
    </div>
  </section>

  <section class="steps-strip" aria-label="How it works">
    <div class="item">
      <span class="n">1</span>
      <div><h3><?= View::e(View::t('landing.step1.title')) ?></h3><p class="card-sub"><?= View::e(View::t('landing.step1.body')) ?></p></div>
    </div>
    <div class="item">
      <span class="n">2</span>
      <div><h3><?= View::e(View::t('landing.step2.title')) ?></h3><p class="card-sub"><?= View::e(View::t('landing.step2.body')) ?></p></div>
    </div>
    <div class="item">
      <span class="n">3</span>
      <div><h3><?= View::e(View::t('landing.step3.title')) ?></h3><p class="card-sub"><?= View::e(View::t('landing.step3.body')) ?></p></div>
    </div>
  </section>

  <div class="callout info">
    <?= View::icon('shield-check') ?>
    <div><?= View::e(View::t('landing.honest')) ?></div>
  </div>

  <div class="scrim" id="scrim"></div>
  <div class="dialog" id="semester-dialog" role="dialog" aria-modal="true" aria-labelledby="semester-dialog-title">
    <div class="sheet-head"><h2 id="semester-dialog-title"><?= View::e(View::t('home.new')) ?></h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
    <div class="sheet-body">
      <p class="card-sub" style="margin-bottom:14px"><?= View::e(View::t('home.new.help')) ?></p>
      <form method="post" action="/api/session" class="stack" style="gap:12px">
        <div class="field"><label for="semester_name"><?= View::e(View::t('home.name')) ?></label><input class="input" id="semester_name" name="name" placeholder="e.g. Semester 1 · 2026/27" maxlength="80" required autofocus></div>
        <div class="form-grid" style="grid-template-columns:1fr 1fr">
          <div class="field"><label for="home_start"><?= View::e(View::t('timetable.start')) ?> <span class="caption"><?= View::e(View::t('misc.optional')) ?></span></label><input class="input" id="home_start" name="semester_start" type="date"></div>
          <div class="field"><label for="home_end"><?= View::e(View::t('timetable.end')) ?> <span class="caption"><?= View::e(View::t('misc.optional')) ?></span></label><input class="input" id="home_end" name="semester_end" type="date"></div>
        </div>
        <div class="btn-row"><button class="btn" type="submit"><?= View::icon('plus') ?><?= View::e(View::t('home.create')) ?></button><button class="btn secondary" type="button" data-close><?= View::e(View::t('nav.cancel')) ?></button></div>
      </form>
    </div>
  </div>
</main>
<footer class="page page-medium" style="padding-top:0">
  <div class="row between" style="font-size:12px;color:var(--text-3)">
    <span>Rakota · <?= date('Y') ?></span>
    <span><a href="/privacy"><?= View::e(View::t('nav.privacy')) ?></a> · <a href="/admin"><?= View::e(View::t('nav.admin')) ?></a></span>
  </div>
</footer>
<?php $scripts = ['/assets/js/upload-box-20261205u.js', '/assets/js/dropbox-20261205q.js']; ?>
