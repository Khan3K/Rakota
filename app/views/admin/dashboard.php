<?php
use Ilmu\Http\View;
/** @var array $stats */
/** @var array $recent */
/** @var bool $include */
$active = 'dashboard';
require __DIR__ . '/_top.php';
$totalBuckets = array_sum($stats['buckets']);
$pct = fn ($n) => $totalBuckets > 0 ? round($n / $totalBuckets * 100) : 0;
?>
<div class="row between" style="margin-bottom:20px">
  <div><h1><?= View::e(View::t('admin.dashboard')) ?></h1><p class="card-sub"><?= View::e(View::t('admin.real.sessions')) ?> · <?= $include ? 'including sample and test' : 'real only' ?></p></div>
  <div class="btn-row">
    <a class="btn secondary sm" href="/admin?include=<?= $include ? '0' : '1' ?>"><?= $include ? 'Show real only' : View::t('admin.include.sample') ?></a>
    <a class="btn secondary sm" href="/admin/tools"><?= View::icon('wrench', 'sm') ?><?= View::e(View::t('admin.tools')) ?></a>
  </div>
</div>

<div class="kpi-row">
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.real.sessions')) ?></div><div class="value num"><?= (int) $stats['realSessions'] ?></div><div class="help">at least 5 photos</div></div>
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.active.today')) ?></div><div class="value num"><?= (int) $stats['activeToday'] ?></div><div class="help">created today</div></div>
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.photos')) ?></div><div class="value num"><?= (int) $stats['photos'] ?></div><div class="help">after dedupe</div></div>
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.confirmed')) ?></div><div class="value num"><?= $stats['accuracy'] !== null ? round($stats['accuracy'] * 100) . '%' : '—' ?></div><div class="help">reviewed sessions only</div></div>
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.import.accuracy')) ?></div><div class="value num"><?= $stats['importAcc'] !== null ? round($stats['importAcc'] * 100) . '%' : '—' ?></div><div class="help">n=<?= (int) $stats['importRows'] ?></div></div>
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.minutes.saved')) ?></div><div class="value num"><?= (int) $stats['minutesSaved'] ?></div><div class="help">estimate, <?= (int) ($secondsSaved ?? 6) ?>s per photo</div></div>
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.ai.calls')) ?></div><div class="value num"><?= (int) $stats['aiCalls'] ?></div><div class="help"><?= $stats['aiFailRate'] !== null ? round($stats['aiFailRate'] * 100) . '% failed' : 'no calls yet' ?> · <?= (int) $stats['avgLatency'] ?> ms avg</div></div>
  <div class="kpi"><div class="label"><?= View::e(View::t('admin.storage')) ?></div><div class="value num"><?= round($storageUsed / (1024 * 1024), 1) ?> MB</div><div class="help"><?= (int) $stats['errors24'] ?> log lines in 24h</div></div>
</div>

<section class="card" style="margin-top:20px">
  <div class="card-head"><div><h2><?= View::e(View::t('admin.buckets')) ?></h2><p class="card-sub"><?= (int) $totalBuckets ?> photos</p></div></div>
  <div class="bars">
    <?php foreach ([
        ['Time', $stats['buckets']['time'], 'var(--primary)'],
        ['Read by Rakota', $stats['buckets']['ai'], 'var(--c2)'],
        ['Personal', $stats['buckets']['personal'], 'var(--c8)'],
        ['Needs review', $stats['buckets']['review'], 'var(--warning)'],
    ] as [$label, $n, $color]): ?>
      <div class="bar-row"><span><?= View::e($label) ?></span><div class="bar-track"><span style="width:<?= $pct($n) ?>%;background:<?= $color ?>"></span></div><span class="num" style="text-align:right"><?= (int) $n ?></span></div>
    <?php endforeach; ?>
  </div>
</section>

<div class="grid two" style="margin-top:20px">
  <section class="card">
    <div class="card-head"><h2><?= View::e(View::t('admin.feedback')) ?></h2></div>
    <div class="kpi-row">
      <div class="kpi" style="border:0;padding:0"><div class="label">Average rating</div><div class="value num"><?= $stats['feedbackAvg'] !== null ? round((float) $stats['feedbackAvg'], 1) . ' / 5' : '—' ?></div></div>
      <div class="kpi" style="border:0;padding:0"><div class="label">Would use weekly</div><div class="value num"><?= $stats['weekly'] !== null ? round((float) $stats['weekly'] * 100) . '%' : '—' ?></div></div>
    </div>
  </section>
  <section class="card">
    <div class="card-head"><h2><?= View::e(View::t('admin.audit')) ?></h2></div>
    <?php if (($audit ?? []) === []): ?><p class="card-sub">No admin actions yet.</p><?php else: ?>
      <div class="stack" style="gap:6px"><?php foreach ($audit as $a): ?><div class="row between" style="font-size:13px"><span class="mono"><?= View::e($a['action']) ?> · <?= View::e($a['target']) ?></span><span class="caption"><?= date('j M H:i', (int) $a['ts']) ?></span></div><?php endforeach; ?></div>
    <?php endif; ?>
  </section>
</div>

<section class="card" style="margin-top:20px">
  <div class="card-head"><div><h2>Recent sessions</h2></div><a class="btn secondary sm" href="/admin/sessions"><?= View::e(View::t('admin.sessions')) ?></a></div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Session</th><th>Created</th><th class="r">Photos</th><th>Reviewed</th><th>Sample</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $s): ?>
        <tr><td class="mono"><?= View::e(substr((string) $s['id'], 0, 8)) ?></td><td><?= date('j M Y H:i', (int) $s['created_at']) ?></td><td class="r"><?= (int) $s['n'] ?></td><td><?= $s['reviewed_at'] ? 'Yes' : 'No' ?></td><td><?= $s['is_sample'] ? 'Sample' : ($s['is_test'] ? 'Test' : 'No') ?></td></tr>
      <?php endforeach; ?>
      <?php if ($recent === []): ?><tr><td colspan="5" class="muted"><?= View::e(View::t('admin.no.data')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php require __DIR__ . '/_bottom.php'; ?>
