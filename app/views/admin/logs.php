<?php
use Ilmu\Http\View;
$active = 'logs';
require __DIR__ . '/_top.php';
/** @var array $lines */
?>
<div class="row between" style="margin-bottom:20px"><div><h1><?= View::e(View::t('admin.logs')) ?></h1><p class="card-sub">Last 100 request/error lines. IDs, codes and timings only; never photo or timetable content.</p></div></div>
<div class="card" style="padding:0;overflow:auto">
  <pre class="tree-preview" style="border:0;border-radius:8px;margin:0;max-height:70vh"><?php foreach ($lines as $line): ?><?= View::e($line) ?>
<?php endforeach; ?><?php if ($lines === []): ?>No log lines yet.<?php endif; ?></pre>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
