<?php
use Ilmu\Http\View;
?>
<main id="main" class="page page-narrow stack" style="padding-top:48px">
  <div class="card">
    <div class="card-head"><div><h1><?= View::e(View::t('error.title')) ?></h1><p class="card-sub"><?= View::e(View::t('error.not_found')) ?></p></div><?= View::icon('circle-help', 'lg') ?></div>
    <div class="btn-row"><a class="btn" href="/"><?= View::e(View::t('landing.cta')) ?></a></div>
  </div>
</main>
