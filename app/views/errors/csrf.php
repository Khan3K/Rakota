<?php
use Ilmu\Http\View;
?>
<main id="main" class="page page-narrow stack" style="padding-top:48px">
  <div class="card">
    <div class="card-head"><div><h1><?= View::e(View::t('error.title')) ?></h1><p class="card-sub"><?= View::e(View::t('err.csrf')) ?></p></div><?= View::icon('shield-check', 'lg') ?></div>
    <div class="btn-row"><a class="btn" href="/"><?= View::e(View::t('nav.retry')) ?></a><a class="btn secondary" href="/privacy"><?= View::e(View::t('nav.privacy')) ?></a></div>
  </div>
</main>
