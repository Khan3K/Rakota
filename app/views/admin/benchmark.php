<?php
use Ilmu\Http\View;
$active = 'benchmark';
require __DIR__ . '/_top.php';
/** @var array $runs */
/** @var array $items */
?>
<div class="row between" style="margin-bottom:20px"><div><h1><?= View::e(View::t('admin.benchmark')) ?></h1><p class="card-sub">Results from <span class="mono">php bin/benchmark.php</span>. Field-test numbers are reported separately.</p></div>
  <form method="post" action="/admin/benchmark/run"><input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>"><button class="btn" type="submit"><?= View::icon('scan-text') ?>Run benchmark</button></form>
</div>
<div class="callout warn" style="margin-bottom:16px"><?= View::icon('triangle-alert') ?><div>C1 uses demo-cached AI labels from the same sample set, so it is not a live accuracy measurement. C0 (time rules only) is the measured condition. Configure the Rakota key and run a real set for C2/C3.</div></div>
<div class="table-wrap">
  <table class="data">
    <thead><tr><th>When</th><th>Label</th><th class="r">n</th><th class="r">Correct</th><th class="r">Wrong</th><th class="r">Review</th><th class="r">ms/photo</th></tr></thead>
    <tbody>
    <?php foreach ($runs as $r): ?>
      <tr><td><?= date('j M Y H:i', (int) $r['ts']) ?></td><td><?= View::e($r['label']) ?></td><td class="r"><?= (int) $r['n'] ?></td><td class="r"><?= (int) $r['correct'] ?></td><td class="r"><?= (int) $r['wrong'] ?></td><td class="r"><?= (int) $r['review'] ?></td><td class="r"><?= (int) $r['ms'] ?></td></tr>
    <?php endforeach; ?>
    <?php if ($runs === []): ?><tr><td colspan="7" class="muted">No benchmark runs yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php if ($items !== []): ?>
<div class="table-wrap" style="margin-top:20px">
  <table class="data">
    <thead><tr><th>Run</th><th>Item</th><th>Truth</th><th>Predicted</th><th>Method</th></tr></thead>
    <tbody><?php foreach ($items as $i): ?><tr><td><?= (int) $i['run_id'] ?></td><td class="mono"><?= View::e($i['item_key']) ?></td><td><?= View::e($i['truth']) ?></td><td><?= View::e($i['predicted']) ?></td><td><?= View::e($i['method']) ?></td></tr><?php endforeach; ?></tbody>
  </table>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_bottom.php'; ?>
