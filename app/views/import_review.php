<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $rows */
/** @var int $importId */
/** @var string $rawText */
/** @var array $warnings */
$days = [1 => 'days.mon', 2 => 'days.tue', 3 => 'days.wed', 4 => 'days.thu', 5 => 'days.fri', 6 => 'days.sat', 7 => 'days.sun'];
$blockingFlags = ['Day not recognised', 'Time looks unusual', 'Subject is missing', 'Overlaps another class', 'Longer than 4 hours', 'Room code only'];
$ready = 0;
foreach ($rows as $r) {
    if (!empty($r['selected']) && array_intersect($r['flags'] ?? [], $blockingFlags) === []) {
        $ready++;
    }
}
$need = count($rows) - $ready;
?>
<main id="main" class="page page-medium">
  <div class="row between" style="align-items:flex-start;margin-bottom:16px">
    <div>
      <h1><?= View::e(View::t('timetable.import.title')) ?></h1>
      <p class="card-sub"><?= View::e(View::t('import.review.found', ['n' => count($rows), 'ready' => $ready, 'need' => max(0, $need)])) ?></p>
    </div>
    <a class="btn secondary sm" href="/timetable"><?= View::e(View::t('nav.cancel')) ?></a>
  </div>

  <?php if ($warnings !== []): ?>
    <div class="callout warn" style="margin-bottom:16px"><?= View::icon('triangle-alert') ?><div><ul style="margin:0;padding-left:18px"><?php foreach ($warnings as $w): ?><li><?= View::e($w) ?></li><?php endforeach; ?></ul></div></div>
  <?php endif; ?>

  <form method="post" action="/api/timetable/import/save" class="stack" id="import-form">
    <?= View::csrf($session) ?>
    <input type="hidden" name="import_id" value="<?= (int) $importId ?>">
    <section class="card">
      <div class="card-head"><div><h2><?= View::e(View::t('timetable.semester')) ?></h2></div></div>
      <div class="form-grid">
        <div class="field"><label for="semester_start"><?= View::e(View::t('timetable.start')) ?></label><input class="input" type="date" id="semester_start" name="semester_start" value="<?= View::e($semesterStart ?? $session['semester_start'] ?? '2026-09-07') ?>" required></div>
        <div class="field"><label for="semester_end"><?= View::e(View::t('timetable.end')) ?></label><input class="input" type="date" id="semester_end" name="semester_end" value="<?= View::e($semesterEnd ?? $session['semester_end'] ?? '2026-12-18') ?>" required></div>
        <div class="field"><label for="effective_from"><?= View::e(View::t('timetable.effective')) ?></label><input class="input" type="date" id="effective_from" name="effective_from" value="<?= View::e($semesterStart ?? $session['semester_start'] ?? '2026-09-07') ?>" required></div>
        <div class="field"><label for="grace_min"><?= View::e(View::t('timetable.grace')) ?></label><input class="input" type="number" id="grace_min" name="grace_min" min="0" max="60" value="<?= (int) ($session['grace_min'] ?? 10) ?>"></div>
      </div>
    </section>

    <section class="card import-classes-card">
      <div class="card-head">
        <div><h2><?= View::e(View::t('timetable.classes')) ?></h2><p class="card-sub"><?= View::e(View::t('import.review.help')) ?></p></div>
        <button class="btn secondary sm" type="button" id="add-import-row"><?= View::icon('plus', 'sm') ?><?= View::e(View::t('import.review.add')) ?></button>
      </div>
      <div class="stack" id="import-rows" style="gap:8px">
        <?php foreach ($rows as $i => $r): ?>
          <div class="import-row">
            <label class="check" style="min-height:44px;padding:8px;justify-content:center"><input type="checkbox" name="selected[]" value="<?= $i ?>" <?= !empty($r['selected']) ? 'checked' : '' ?> aria-label="Use this row"></label>
            <div class="field"><label><?= View::e(View::t('timetable.subject')) ?></label><input class="input" name="subject_name[]" aria-label="Subject" value="<?= View::e($r['subject_name'] ?? '') ?>" required></div>
            <div class="field"><label><?= View::e(View::t('timetable.code')) ?></label><input class="input" name="subject_code[]" aria-label="Course code" value="<?= View::e($r['subject_code'] ?? '') ?>"></div>
            <div class="field"><label><?= View::e(View::t('timetable.day')) ?></label><select class="select" name="weekday[]" aria-label="Day"><?php foreach ($days as $wd => $label): ?><option value="<?= $wd ?>" <?= (int) ($r['weekday'] ?? 1) === $wd ? 'selected' : '' ?>><?= View::e(View::t($label)) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label><?= View::e(View::t('timetable.start.time')) ?></label><input class="input" type="time" name="start[]" aria-label="Start time" value="<?= View::e($r['start'] ?? '09:00') ?>" required></div>
            <div class="field"><label><?= View::e(View::t('timetable.end.time')) ?></label><input class="input" type="time" name="end[]" aria-label="End time" value="<?= View::e($r['end'] ?? '10:00') ?>" required></div>
            <div class="field"><label><?= View::e(View::t('timetable.room')) ?></label><input class="input" name="room[]" aria-label="Room" value="<?= View::e($r['room'] ?? '') ?>"></div>
            <input type="hidden" name="section[]" value="<?= View::e((string) ($r['section'] ?? '')) ?>">
            <input type="hidden" name="type[]" value="<?= View::e($r['type'] ?? 'lecture') ?>">
            <input type="hidden" name="source_line[]" value="<?= View::e($r['source_line'] ?? '') ?>">
            <input type="hidden" name="row_unchanged[]" value="1">
            <div class="import-meta">
              <?php foreach (array_values(array_intersect($r['flags'] ?? [], $blockingFlags)) as $flag): ?><span class="badge warn"><?= View::icon('triangle-alert', 'sm') ?><?= View::e($flag) ?></span><?php endforeach; ?>
              <span class="caption mono"><?= View::e(mb_substr((string) ($r['source_line'] ?? ''), 0, 100)) ?></span>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if ($rows === []): ?><p class="muted">No rows. <a href="/timetable">Go back and paste a line like “Mon 09:00-11:00 Data Structures CSC2103”.</a></p><?php endif; ?>
      </div>
    </section>

    <details class="card">
      <summary style="cursor:pointer;font-weight:600"><?= View::e(View::t('import.review.raw')) ?></summary>
      <pre class="tree-preview" style="margin-top:12px;max-height:240px"><?= View::e($rawText) ?></pre>
    </details>

    <div class="action-bar">
      <div class="inner">
        <a class="secondary" href="/timetable"><?= View::e(View::t('nav.cancel')) ?></a>
        <button class="btn" type="submit"><?= View::icon('check') ?><?= View::e(View::t('timetable.save')) ?></button>
      </div>
    </div>
  </form>
</main>
<template id="import-row-template">
  <div class="import-row">
    <label class="check" style="min-height:44px;padding:8px;justify-content:center"><input type="checkbox" name="selected[]" value="new" checked aria-label="Use this row"></label>
    <div class="field"><label><?= View::e(View::t('timetable.subject')) ?></label><input class="input" name="subject_name[]" aria-label="Subject" required></div>
    <div class="field"><label><?= View::e(View::t('timetable.code')) ?></label><input class="input" name="subject_code[]" aria-label="Course code"></div>
    <div class="field"><label><?= View::e(View::t('timetable.day')) ?></label><select class="select" name="weekday[]" aria-label="Day"><?php foreach ($days as $wd => $label): ?><option value="<?= $wd ?>"><?= View::e(View::t($label)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= View::e(View::t('timetable.start.time')) ?></label><input class="input" type="time" name="start[]" aria-label="Start time" value="09:00" required></div>
    <div class="field"><label><?= View::e(View::t('timetable.end.time')) ?></label><input class="input" type="time" name="end[]" aria-label="End time" value="10:00" required></div>
    <div class="field"><label><?= View::e(View::t('timetable.room')) ?></label><input class="input" name="room[]" aria-label="Room"></div>
    <input type="hidden" name="section[]" value="">
    <input type="hidden" name="type[]" value="lecture">
    <input type="hidden" name="source_line[]" value="">
  </div>
</template>
<?php $scripts = ['/assets/js/import.js']; ?>
