<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $subjects */
/** @var array $counts */
/** @var array $estimate */
/** @var array $tree */
/** @var array $options */
$total = (int) ($counts['total'] ?? 0);
$maxWeek = 0;
if (!empty($session['semester_start']) && !empty($session['semester_end'])) {
    $days = (strtotime((string) $session['semester_end']) - strtotime((string) $session['semester_start'])) / 86400;
    $maxWeek = max(1, (int) ceil($days / 7));
}
?>
<main id="main" class="page page-medium">
  <div class="row between" style="align-items:flex-start;margin-bottom:16px">
    <div>
      <a class="btn tertiary" href="/review"><?= View::icon('arrow-left', 'sm') ?>Back to check</a>
      <h1 style="margin-top:6px">Download your study pack</h1>
      <p class="card-sub" style="max-width:62ch">One ZIP with a folder for each subject, a PDF per subject, and Week folders.</p>
    </div>
    <span class="badge info"><?= View::icon('download') ?><?= $total ?> files</span>
  </div>

  <?php if ($total === 0): ?>
    <div class="card empty">
      <?= View::icon('image-plus', 'xl') ?>
      <h3><?= View::e(View::t('export.empty')) ?></h3>
      <a class="btn" href="/upload"><?= View::icon('plus') ?><?= View::e(View::t('upload.add.more')) ?></a>
    </div>
  <?php else: ?>
  <form id="export-form" class="stack">
    <section class="card export-hero">
      <div>
        <h2>Your study pack</h2>
        <p class="card-sub" style="margin:4px 0 0"><strong><?= $total ?> files</strong> · <?= count($subjects) ?> subjects · about <?= View::e((string) $estimate['size']) ?></p>
        <ul class="export-get">
          <li><?= View::icon('folder', 'sm') ?>One folder per subject</li>
          <li><?= View::icon('file-text', 'sm') ?>One PDF per subject</li>
          <li><?= View::icon('calendar-days', 'sm') ?>Week folders inside</li>
        </ul>
      </div>
      <div class="btn-row">
        <button class="btn lg" type="submit" data-export-kind="zip"><?= View::icon('download') ?>Download ZIP</button>
        <button class="btn secondary" type="submit" data-export-kind="pdfs"><?= View::icon('file-down', 'sm') ?>PDFs only</button>
      </div>
    </section>

    <details class="card">
      <summary class="details-summary">
        <div><h2>Change what’s included</h2><p class="card-sub">Optional. The defaults already work for most people.</p></div>
        <span class="badge">Optional</span>
      </summary>
      <div class="stack" style="margin-top:12px">
        <section class="card">
          <div class="card-head"><div><h2><?= View::e(View::t('export.depth')) ?></h2></div></div>
          <div class="radio-row">
            <label class="radio-card"><input type="radio" name="depth" value="1" <?= (int) $options['depth'] === 1 ? 'checked' : '' ?>><span><strong><?= View::e(View::t('export.depth.subject')) ?></strong><br><span class="caption">Data Structures/</span></span></label>
            <label class="radio-card"><input type="radio" name="depth" value="2" <?= (int) $options['depth'] === 2 ? 'checked' : '' ?>><span><strong><?= View::e(View::t('export.depth.week')) ?></strong><br><span class="caption">Data Structures/Week 07/</span></span></label>
            <label class="radio-card"><input type="radio" name="depth" value="3" <?= (int) $options['depth'] === 3 ? 'checked' : '' ?>><span><strong><?= View::e(View::t('export.depth.date')) ?></strong><br><span class="caption">Data Structures/Week 07/2026-12-07/</span></span></label>
          </div>
        </section>

        <section class="card">
          <div class="card-head"><div><h2><?= View::e(View::t('export.subjects')) ?></h2></div></div>
          <div class="stack" style="gap:6px">
            <?php foreach ($subjects as $s): ?>
              <label class="check"><input type="checkbox" name="subjects[]" value="<?= (int) $s['id'] ?>" checked><span class="dot" style="background:var(--c<?= ((int) $s['color_idx'] % 8) + 1 ?>)"></span><span><strong><?= View::e($s['name']) ?></strong><?= $s['code'] ? ' <span class="caption">(' . View::e($s['code']) . ')</span>' : '' ?></span></label>
            <?php endforeach; ?>
          </div>
          <div class="divider"></div>
          <div class="stack" style="gap:6px">
            <label class="check"><input type="checkbox" name="include_personal" value="1" <?= !empty($options['include_personal']) ? 'checked' : '' ?>><span><?= View::e(View::t('export.include.personal')) ?></span></label>
            <label class="check"><input type="checkbox" name="include_review" value="1" <?= !empty($options['include_review']) ? 'checked' : '' ?>><span><strong><?= View::e(View::t('export.include.review')) ?></strong><br><span class="caption"><?= View::e(View::t('export.include.review.help')) ?></span></span></label>
            <label class="check"><input type="checkbox" name="include_titles" value="1" <?= !empty($options['include_titles']) ? 'checked' : '' ?>><span><strong>Add slide titles to the PDF</strong><br><span class="caption">Uses the title read from each slide, when available.</span></span></label>
            <label class="check"><input type="checkbox" name="include_combined" value="1" <?= !empty($options['include_combined']) ? 'checked' : '' ?>><span><strong>One combined revision PDF</strong><br><span class="caption">All chosen subjects in one PDF, next to the subject PDFs.</span></span></label>
            <label class="check"><input type="checkbox" name="include_library" value="1" <?= !empty($options['include_library']) ? 'checked' : '' ?>><span><strong>Offline study library</strong><br><span class="caption">Adds an index.html with browse and title search inside the ZIP.</span></span></label>
          </div>
        </section>

        <section class="card">
          <div class="card-head"><div><h2><?= View::e(View::t('export.revision')) ?></h2><p class="card-sub"><?= View::e(View::t('export.revision.help')) ?></p></div></div>
          <div class="week-range">
            <div class="field"><label for="week_from"><?= View::e(View::t('export.from.week')) ?></label><select class="select" id="week_from" name="week_from"><option value="">—</option><?php for ($i = 1; $i <= max(1, $maxWeek); $i++): ?><option value="<?= $i ?>" <?= (string) ($options['week_from'] ?? '') === (string) $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
            <div class="field"><label for="week_to"><?= View::e(View::t('export.to.week')) ?></label><select class="select" id="week_to" name="week_to"><option value="">—</option><?php for ($i = 1; $i <= max(1, $maxWeek); $i++): ?><option value="<?= $i ?>" <?= (string) ($options['week_to'] ?? '') === (string) $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
          </div>
        </section>

        <section class="card">
          <div class="card-head"><div><h2><?= View::e(View::t('export.preview')) ?></h2><p class="card-sub" id="estimate-line"><?= View::e(View::t('export.estimate', ['pages' => $estimate['pages'], 'size' => $estimate['size']])) ?></p></div></div>
          <pre class="tree-preview" id="tree-preview" tabindex="0"><?= View::e(implode("\n", $tree)) ?></pre>
        </section>
      </div>
    </details>

    <details class="card">
      <summary class="details-summary"><div><h2>Help us improve</h2><p class="card-sub">Optional — two quick questions.</p></div><?= View::icon('message-square', 'lg') ?></summary>
      <div id="feedback-form" class="stack" style="gap:12px;margin-top:12px">
        <div class="field">
          <span class="field-label"><?= View::e(View::t('export.feedback.rating')) ?></span>
          <div class="feedback-stars" role="group" aria-label="<?= View::e(View::t('export.feedback.rating')) ?>">
            <?php for ($i = 1; $i <= 5; $i++): ?><button class="star" type="button" data-star="<?= $i ?>" aria-pressed="false" aria-label="<?= $i ?>"><?= $i ?></button><?php endfor; ?>
          </div>
        </div>
        <div class="field"><label for="baseline_minutes"><?= View::e(View::t('export.feedback.minutes')) ?></label><input class="input" id="baseline_minutes" name="baseline_minutes" type="number" min="0" max="600" inputmode="numeric" placeholder="10"></div>
        <div class="field"><label for="feedback_comment"><?= View::e(View::t('export.feedback.comment')) ?></label><textarea class="textarea" id="feedback_comment" name="comment" maxlength="500"></textarea></div>
        <div class="field"><span class="field-label"><?= View::e(View::t('export.feedback.weekly')) ?></span><div class="radio-row"><label class="radio-card" style="min-width:120px"><input type="radio" name="weekly_use" value="1"><span><?= View::e(View::t('export.feedback.yes')) ?></span></label><label class="radio-card" style="min-width:120px"><input type="radio" name="weekly_use" value="0"><span><?= View::e(View::t('export.feedback.no')) ?></span></label></div></div>
        <button class="btn secondary" type="button" id="feedback-submit"><?= View::icon('check') ?><?= View::e(View::t('export.feedback.save')) ?></button>
      </div>
    </details>

    <details class="card">
      <summary class="details-summary"><div><h2>Delete this semester</h2><p class="card-sub">Only if you no longer need these photos.</p></div><?= View::icon('trash-2', 'lg') ?></summary>
      <div style="margin-top:12px">
        <button class="btn danger-outline" type="button" data-open-delete><?= View::icon('trash-2', 'sm') ?><?= View::e(View::t('export.delete')) ?></button>
        <p class="help" style="margin-top:8px"><?= View::e(View::t('export.delete.help')) ?></p>
      </div>
    </details>
  </form>
  <?php endif; ?>
</main>

<div class="dialog" id="export-progress" role="dialog" aria-modal="true" aria-labelledby="export-progress-title">
  <div class="sheet-head"><h2 id="export-progress-title"><?= View::e(View::t('export.progress')) ?></h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <div class="progress" style="height:12px"><span id="export-bar" style="width:15%"></span></div>
    <p class="card-sub" style="margin-top:10px" id="export-status"><?= View::e(View::t('export.estimate', ['pages' => $estimate['pages'], 'size' => $estimate['size']])) ?></p>
    <p class="help" style="margin-top:8px"><?= View::e(View::t('semester.retention')) ?></p>
  </div>
</div>

<div class="dialog" id="delete-dialog" role="dialog" aria-modal="true" aria-labelledby="delete-title">
  <div class="sheet-head"><h2 id="delete-title"><?= View::e(View::t('export.delete')) ?></h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <p><?= View::e(View::t('export.delete.confirm')) ?></p>
    <p class="card-sub" style="margin-top:8px"><?= View::e(View::t('export.delete.help')) ?></p>
    <div class="btn-row" style="margin-top:16px"><button class="btn danger" type="button" data-confirm-delete><?= View::icon('trash-2') ?><?= View::e(View::t('export.delete')) ?></button><button class="btn secondary" type="button" data-close><?= View::e(View::t('nav.cancel')) ?></button></div>
  </div>
</div>
<?php $scripts = ['/assets/js/export.js']; ?>
