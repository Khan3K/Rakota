<?php
use Ilmu\Http\View;
/** @var array|null $session */
?>
<main id="main" class="page page-narrow stack">
  <div>
    <a class="btn tertiary" href="<?= $session ? '/timetable' : '/' ?>"><?= View::icon('arrow-left', 'sm') ?><?= View::e(View::t('privacy.back')) ?></a>
  </div>
  <h1><?= View::e(View::t('privacy.title')) ?></h1>
  <p class="card-sub" style="font-size:16px;line-height:24px;max-width:72ch"><?= View::e(View::t('privacy.intro')) ?></p>

  <section class="card">
    <div class="card-head"><div><h2><?= View::e(View::t('privacy.what.title')) ?></h2></div><?= View::icon('folder', 'lg') ?></div>
    <p><?= View::e(View::t('privacy.what.body')) ?></p>
  </section>
  <section class="card">
    <div class="card-head"><div><h2><?= View::e(View::t('privacy.howlong.title')) ?></h2></div><?= View::icon('clock', 'lg') ?></div>
    <p><?= View::e(View::t('privacy.howlong.body')) ?></p>
  </section>
  <section class="card">
    <div class="card-head"><div><h2><?= View::e(View::t('privacy.who.title')) ?></h2></div><?= View::icon('shield-check', 'lg') ?></div>
    <p><?= View::e(View::t('privacy.who.body')) ?></p>
  </section>
  <section class="card">
    <div class="card-head"><div><h2><?= View::e(View::t('privacy.ai.title')) ?></h2></div><?= View::icon('scan-text', 'lg') ?></div>
    <p><?= View::e(View::t('privacy.ai.body')) ?></p>
  </section>
  <section class="card">
    <div class="card-head"><div><h2><?= View::e(View::t('privacy.control.title')) ?></h2></div><?= View::icon('hand', 'lg') ?></div>
    <p><?= View::e(View::t('privacy.control.body')) ?></p>
  </section>
  <div class="callout info"><?= View::icon('circle-help') ?><div><?= View::e(View::t('privacy.pdpa')) ?></div></div>
  <div class="btn-row">
    <?php if ($session): ?><button class="btn danger" type="button" data-open-delete><?= View::icon('trash-2') ?><?= View::e(View::t('privacy.delete')) ?></button><?php endif; ?>
    <a class="btn secondary" href="<?= $session ? '/timetable' : '/' ?>"><?= View::e(View::t('privacy.back')) ?></a>
  </div>
</main>

<?php if ($session): ?>
<div class="scrim" id="scrim"></div>
<div class="dialog" id="delete-dialog" role="dialog" aria-modal="true" aria-labelledby="delete-title">
  <div class="sheet-head"><h2 id="delete-title"><?= View::e(View::t('review.delete')) ?></h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body"><p><?= View::e(View::t('review.delete.confirm')) ?></p><div class="btn-row" style="margin-top:16px"><button class="btn danger" type="button" data-confirm-delete><?= View::icon('trash-2') ?><?= View::e(View::t('review.delete')) ?></button><button class="btn secondary" type="button" data-close><?= View::e(View::t('nav.cancel')) ?></button></div></div>
</div>
<?php $scripts = ['/assets/js/privacy.js']; ?>
<?php endif; ?>
