<?php
use Ilmu\Http\View;
$active = 'feedback';
require __DIR__ . '/_top.php';
/** @var array $rows */
?>
<div class="row between" style="margin-bottom:20px"><div><h1><?= View::e(View::t('admin.feedback')) ?></h1><p class="card-sub">Ratings and self-reported baselines. Sample sessions are not separated here; check the session ID before quoting a number.</p></div></div>
<div class="kpi-row" style="margin-bottom:20px">
  <div class="kpi"><div class="label">Average rating</div><div class="value num"><?= $avg !== null && $avg !== false ? round((float) $avg, 1) . ' / 5' : '—' ?></div><div class="help">n=<?= count($rows) ?></div></div>
  <div class="kpi"><div class="label">Would use weekly</div><div class="value num"><?= $weekly !== null && $weekly !== false ? round((float) $weekly * 100) . '%' : '—' ?></div><div class="help">n=<?= count($rows) ?></div></div>
  <div class="kpi"><div class="label">Baseline by hand</div><div class="value num"><?= $baseline !== null && $baseline !== false ? round((float) $baseline) . ' min' : '—' ?></div><div class="help">self-reported</div></div>
</div>
<div class="table-wrap">
  <table class="data">
    <thead><tr><th>When</th><th>Session</th><th class="r">Rating</th><th class="r">Baseline min</th><th>Weekly</th><th>Comment</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= date('j M Y H:i', (int) $r['created_at']) ?></td><td class="mono"><?= View::e(substr((string) ($r['session_id'] ?? ''), 0, 8)) ?></td><td class="r"><?= $r['rating'] !== null ? (int) $r['rating'] : '—' ?></td><td class="r"><?= $r['baseline_minutes'] !== null ? (int) $r['baseline_minutes'] : '—' ?></td><td><?= $r['weekly_use'] === null ? '—' : ((int) $r['weekly_use'] ? 'Yes' : 'No') ?></td><td style="white-space:normal;max-width:420px"><?= View::e($r['comment'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?><tr><td colspan="6" class="muted"><?= View::e(View::t('admin.no.data')) ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
