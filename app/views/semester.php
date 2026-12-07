<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $folders */
/** @var array $counts */
$total = (int) ($counts['total'] ?? 0);
$review = (int) ($counts['review'] ?? 0);
$subjectFolders = array_values(array_filter($folders, fn ($f) => $f['type'] === 'subject'));
$subjectCount = count($subjectFolders);
$currentWeek = null;
if (!empty($session['semester_start'])) {
    $week = \Ilmu\Domain\Sort\WeekCalculator::week((string) $session['semester_start'], date('Y-m-d'));
    if ($week !== null && $week >= 1 && $week <= 60) {
        $currentWeek = $week;
    }
}
?>
<main id="main" class="page page-medium stack">
  <div class="row between" style="align-items:flex-start">
    <div>
      <a class="btn tertiary" href="/"><?= View::icon('arrow-left', 'sm') ?><?= View::e(View::t('nav.back')) ?></a>
      <h1 style="margin-top:6px"><?= View::e($session['name'] ?: 'Semester') ?></h1>
      <div class="sem-summary" style="margin-top:6px">
        <span class="sem-chip"><?= View::icon('calendar-days', 'sm') ?><?= View::e($session['semester_start'] ?? '—') ?><?= $session['semester_end'] ? ' – ' . View::e($session['semester_end']) : '' ?></span>
        <?php if ($currentWeek !== null): ?><span class="sem-chip"><?= View::icon('clock', 'sm') ?>Week <?= str_pad((string) $currentWeek, 2, '0', STR_PAD_LEFT) ?></span><?php endif; ?>
        <span class="sem-chip"><?= View::icon('image-plus', 'sm') ?><span class="n"><?= $total ?></span><?= $total === 1 ? 'file' : 'files' ?></span>
        <span class="sem-chip"><?= View::icon('folder', 'sm') ?><span class="n"><?= $subjectCount ?></span><?= $subjectCount === 1 ? 'subject' : 'subjects' ?></span>
        <?php if ($review > 0): ?><a class="sem-chip warn-style" href="/folder/review" style="text-decoration:none"><?= View::icon('circle-help', 'sm') ?><span class="n"><?= $review ?></span>to sort — tap to fix</a><?php endif; ?>
      </div>
    </div>
    <div class="btn-row">
      <a class="btn secondary sm" href="/timetable"><?= View::icon('calendar-days', 'sm') ?>Timetable</a>
      <a class="btn secondary sm" href="/export"><?= View::icon('download', 'sm') ?>Export PDF</a>
      <a class="btn" href="#add-photos"><?= View::icon('plus', 'sm') ?>Add files</a>
      <details class="menu">
        <summary class="btn secondary sm"><?= View::icon('ellipsis-vertical', 'sm') ?>More</summary>
        <div class="menu-panel">
          <a href="/calendar"><?= View::icon('calendar-days', 'sm') ?>Calendar</a>
          <a href="/attendance"><?= View::icon('check', 'sm') ?>Attendance</a>
          <a href="/timetable"><?= View::icon('clock', 'sm') ?>Timetable</a>
          <a href="/wallpapers"><?= View::icon('image-plus', 'sm') ?>Wallpaper</a>
          <a href="/export"><?= View::icon('download', 'sm') ?>Export</a>
          <a href="/upload"><?= View::icon('image-plus', 'sm') ?>Advanced upload</a>
          <a href="#" data-open-dialog="semester-settings-dialog"><?= View::icon('settings', 'sm') ?>Semester settings</a>
        </div>
      </details>
    </div>
  </div>

  <?php if (!empty($saved)): ?>
    <div class="callout success"><?= View::icon('circle-check') ?><div>Semester details saved<?= !empty($session['semester_start']) ? ' · timetable and photos re-sorted' : '' ?>.</div></div>
  <?php endif; ?>
  <?php if (($errors ?? []) !== []): ?>
    <div class="callout danger" role="alert"><?= View::icon('triangle-alert') ?><div><ul style="margin:0;padding-left:18px"><?php foreach ($errors as $error): ?><li><?= View::e($error) ?></li><?php endforeach; ?></ul></div></div>
  <?php endif; ?>

  <?php if (($uploaded ?? 0) > 0): ?>
    <div class="callout success"><?= View::icon('circle-check') ?><div><?= (int) $uploaded ?> files added and sorted automatically.</div></div>
  <?php endif; ?>

  <div class="ux-guide">
    <?= View::icon('circle-help', 'sm') ?>
    <div>Drop in class files — Rakota files them by your timetable. Anything unsure waits in <b>Unsorted</b>.</div>
  </div>

  <?php if ($subjectCount === 0): ?>
    <div class="callout info">
      <?= View::icon('calendar-days') ?>
      <div class="grow"><strong>First, add your timetable.</strong> Then every photo you upload gets a subject folder automatically.</div>
      <a class="btn sm" href="/timetable">Add timetable</a>
    </div>
  <?php elseif ($review > 0): ?>
    <div class="callout warn">
      <?= View::icon('circle-help') ?>
      <div class="grow"><strong><?= $review ?> file<?= $review === 1 ? ' needs' : 's need' ?> a folder.</strong> They are in Unsorted.</div>
      <a class="btn secondary sm" href="/folder/review">Sort now</a>
    </div>
  <?php elseif ($total === 0): ?>
    <div class="callout info">
      <?= View::icon('image-plus') ?>
      <div class="grow"><strong>Timetable ready.</strong> Add your first files and Rakota will sort them.</div>
      <a class="btn sm" href="#add-photos">Add files</a>
    </div>
  <?php endif; ?>

  <section>
    <div class="row between" style="margin-bottom:10px;gap:8px;flex-wrap:wrap">
      <div><h2 style="margin:0"><?= View::e(View::t('semester.folders')) ?></h2><span class="caption"><?= $total ?> <?= $total === 1 ? 'file' : 'files' ?></span></div>
      <button class="btn secondary sm" type="button" data-open-dialog="new-folder-dialog"><?= View::icon('plus', 'sm') ?>New folder</button>
    </div>
    <div class="folder-grid">
      <?php foreach ($folders as $f): ?>
        <a class="folder-card" href="/folder/<?= View::e($f['key']) ?>">
          <div class="folder-cover">
            <?php if ($f['covers'] !== []): ?>
              <?php foreach ($f['covers'] as $pid): ?><img src="/photo/<?= (int) $pid ?>/thumb" alt="" loading="lazy"><?php endforeach; ?>
            <?php else: ?>
              <span class="cover-empty"><?= View::icon($f['type'] === 'subject' ? 'folder' : ($f['type'] === 'review' ? 'circle-help' : ($f['type'] === 'documents' ? 'file-text' : ($f['type'] === 'trash' ? 'trash-2' : 'hand'))), 'xl') ?></span>
            <?php endif; ?>
          </div>
          <div class="folder-body">
            <span class="folder-color" style="background:var(--c<?= ((int) ($f['color_idx'] ?? 7) % 8) + 1 ?>)"></span>
            <?php $folderName = rtrim(trim((string) $f['name']), " -·"); ?>
            <div style="min-width:0"><strong><?= View::e($folderName) ?></strong><?php if ($f['code']): ?><small class="folder-code"><?= View::e($f['code']) ?></small><?php endif; ?></div>
            <span class="count"><?= (int) $f['count'] ?></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>


  <section class="card" id="add-photos">
    <div class="card-head"><div><h2><?= View::e(View::t('semester.add.photos')) ?></h2><p class="card-sub"><?= View::e(View::t('semester.add.photos.help')) ?></p></div><?= View::icon('image-plus', 'lg') ?></div>
    <?php $uploadTarget = ''; $uploadLabel = 'Choose files'; require __DIR__ . '/partials/upload_box.php'; ?>
  </section>


  <div class="dialog" id="new-folder-dialog" role="dialog" aria-modal="true" aria-labelledby="new-folder-title">
    <div class="sheet-head"><h2 id="new-folder-title">New folder</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
    <div class="sheet-body">
      <form method="post" action="/api/folder/create" class="stack" style="gap:10px">
        <?= View::csrf($session) ?>
        <div class="field"><label for="new_folder_name">Name</label><input class="input" id="new_folder_name" name="name" maxlength="80" placeholder="e.g. Data Structures" required></div>
        <div class="field"><label for="new_folder_code">Course code <span class="caption">optional</span></label><input class="input" id="new_folder_code" name="code" maxlength="20" placeholder="e.g. CSC2103"></div>
        <div class="btn-row"><button class="btn" type="submit">Create folder</button><button class="btn secondary" type="button" data-close>Cancel</button></div>
      </form>
    </div>
  </div>

  <div class="dialog" id="semester-settings-dialog" role="dialog" aria-modal="true" aria-labelledby="semester-settings-title">
    <div class="sheet-head"><h2 id="semester-settings-title">Semester settings</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
    <div class="sheet-body stack">
      <p class="card-sub" style="margin:0">Fix the name or dates you typed when creating the semester.</p>
      <form method="post" action="/api/semester/update" class="form-grid">
        <?= View::csrf($session) ?>
        <div class="field span2"><label for="edit_name">Semester name</label><input class="input" id="edit_name" name="name" value="<?= View::e($session['name'] ?? '') ?>" maxlength="80" required></div>
        <div class="field"><label for="edit_start">Semester start</label><input class="input" id="edit_start" name="semester_start" type="date" value="<?= View::e($session['semester_start'] ?? '') ?>"></div>
        <div class="field"><label for="edit_end">Semester end</label><input class="input" id="edit_end" name="semester_end" type="date" value="<?= View::e($session['semester_end'] ?? '') ?>"></div>
        <div class="span2 btn-row"><button class="btn" type="submit"><?= View::icon('check') ?>Save details</button><span class="help">Changing dates re-sorts time-placed files.</span></div>
      </form>
      <div class="divider"></div>
      <form method="post" action="/api/semester/delete" data-confirm="Delete this whole semester, all its files and timetable? This cannot be undone.">
        <?= View::csrf($session) ?>
        <button class="btn danger-outline" type="submit"><?= View::icon('trash-2') ?>Delete this semester</button>
        <span class="help" style="margin-left:10px">This deletes every file, timetable and folder in this semester.</span>
      </form>
    </div>
  </div>

  <div class="row" style="justify-content:space-between;font-size:12px;color:var(--text-3)">
    <span><?= View::e(View::t('semester.retention')) ?></span>
    <a href="/privacy"><?= View::e(View::t('nav.privacy')) ?></a>
  </div>
</main>
<?php $scripts = ['/assets/js/upload-box-20261205u.js', '/assets/js/semester-settings-20261206z.js']; ?>
