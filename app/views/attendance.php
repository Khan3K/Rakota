<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $summary */
/** @var array $markers */
/** @var string $date */
/** @var array $day */
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$statusIcon = ['present' => 'circle-check', 'missed' => 'triangle-alert', 'late' => 'clock', 'cancelled' => 'x'];
?>
<main id="main" class="page page-medium stack">
  <div class="row between" style="align-items:flex-start">
    <div>
      <h1>Class attendance</h1>
      <p class="card-sub" style="max-width:56ch"><?= !empty($enabled)
        ? 'Tracking is ON. Photos you take in class mark you present automatically — and you can mark any class by hand.'
        : 'Tracking is OFF. Turn it on if you want photos to mark you present automatically, plus manual day-by-day marking.' ?></p>
    </div>
    <div class="btn-row" style="gap:8px">
      <button class="btn sm <?= !empty($enabled) ? '' : 'secondary' ?><?= '' ?>" type="button" id="att-toggle" data-on="<?= !empty($enabled) ? '1' : '0' ?>">
        <?= !empty($enabled) ? View::icon('check', 'sm') . 'Tracking ON' : View::icon('x', 'sm') . 'Tracking OFF' ?>
      </button>
      <a class="btn secondary sm" href="/semester"><?= View::icon('arrow-left', 'sm') ?>Back</a>
    </div>
  </div>

  <?php if (($summary ?? []) === []): ?>
    <div class="callout info"><?= View::icon('calendar-days') ?><div>Add your timetable first — attendance follows your classes.</div></div>
  <?php else: ?>
  <section class="att-subjects">
    <?php foreach ($summary as $sid => $s): ?>
      <?php if ($s['total'] === 0) continue; ?>
      <a class="att-chip" href="/attendance?date=<?= View::e($date) ?>">
        <span class="dot" style="background:var(--c<?= ($sid % 8) + 1 ?>)"></span>
        <span class="name"><?= View::e($s['subject']) ?></span>
        <span class="stat"><?= $s['attended'] ?>/<?= $s['total'] ?> attended</span>
        <?php if ($s['rate'] !== null): ?>
          <span class="rate <?= $s['rate'] >= 0.8 ? 'good' : ($s['rate'] >= 0.5 ? 'mid' : 'low') ?>"><?= round($s['rate'] * 100) ?>%</span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <section class="card">
    <div class="att-date-nav">
      <a class="btn tertiary sm" href="/attendance?date=<?= View::e($prev) ?>">← <?= date('D j M', strtotime($prev)) ?></a>
      <strong><?= date('l, j F Y', strtotime($date)) ?></strong>
      <a class="btn tertiary sm" href="/attendance?date=<?= View::e($next) ?>"><?= date('D j M', strtotime($next)) ?> →</a>
    </div>
    <?php if (($day ?? []) === []): ?>
      <p class="caption" style="padding:12px 4px">No classes scheduled on this day.</p>
    <?php else: ?>
      <?php foreach ($day as $c): ?>
        <div class="att-row" data-subject="<?= (int) $c['subject_id'] ?>">
          <span class="time num"><?= View::e($c['start']) ?>–<?= View::e($c['end']) ?></span>
          <span class="subj"><?= View::e($c['subject']) ?></span>
          <span class="mark <?= $c['status'] ?? 'none' ?>">
            <?php if ($c['status']): ?>
              <?= View::icon($statusIcon[$c['status']] ?? 'circle-help', 'sm') ?> <?= $c['status'] === 'present' ? 'attended' : ($c['status'] === 'missed' ? 'missed' : $c['status']) ?><?= $c['marked_by'] === 'auto' ? ' · auto' : '' ?>
            <?php else: ?>
              not marked
            <?php endif; ?>
          </span>
          <span class="btn-row" style="gap:4px">
            <button class="btn secondary sm att-mark" type="button" data-status="present" data-subject="<?= (int) $c['subject_id'] ?>" data-date="<?= View::e($date) ?>">✓</button>
            <button class="btn secondary sm att-mark" type="button" data-status="missed" type="button" data-subject="<?= (int) $c['subject_id'] ?>" data-date="<?= View::e($date) ?>">✕</button>
            <button class="btn secondary sm att-mark" type="button" data-status="clear" data-subject="<?= (int) $c['subject_id'] ?>" data-date="<?= View::e($date) ?>">↺</button>
          </span>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>

  <?php if ($markers): ?>
  <section class="card">
    <h2 style="font-size:16px;margin-bottom:10px">Recent activity</h2>
    <div class="att-markers">
      <?php krsort($markers); foreach (array_slice($markers, 0, 14, true) as $d => $m): ?>
        <a class="att-day <?= $m ?>" href="/attendance?date=<?= View::e((string) $d) ?>">
          <?= date('j M', strtotime((string) $d)) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>
<?php $scripts = ['/assets/js/attendance.js']; ?>

