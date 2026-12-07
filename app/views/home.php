<?php
use Ilmu\Http\View;
/** @var array $semesters */
/** @var array|null $currentSession */
/** @var array|null $currentCounts */
/** @var array $folders */
$folders = $folders ?? [];
$currentSem = null;
foreach (($semesters ?? []) as $sem) {
    if (!empty($currentSession) && $sem['id'] === $currentSession['id']) {
        $currentSem = $sem;
        break;
    }
}
$currentWeek = null;
if (!empty($currentSession['semester_start'])) {
    $w = \Ilmu\Domain\Sort\WeekCalculator::week((string) $currentSession['semester_start'], date('Y-m-d'));
    if ($w !== null && $w >= 1 && $w <= 60) {
        $currentWeek = $w;
    }
}
$homeFiles = (int) ($currentCounts['total'] ?? 0);
$homeReview = (int) ($currentCounts['review'] ?? 0);
$homeSubjects = (int) ($currentSem['subjects'] ?? 0);
$userName = (string) (($GLOBALS['current_user']['display_name'] ?? '') ?: mb_strstr((string) ($GLOBALS['current_user']['email'] ?? ''), '@', true) ?: 'there');
$subjectFolders = array_values(array_filter($folders, fn ($f) => ($f['type'] ?? '') === 'subject'));
?>
<main id="main" class="page page-medium stack home-simple">
  <div class="home-head row between">
    <div style="min-width:0">
      <h1 style="margin:0">Hi, <?= View::e($userName) ?></h1>
      <p class="card-sub" style="margin:4px 0 0">
        <?= View::e((string) ($currentSession['name'] ?? 'Your semester')) ?>
        <?php if ($currentWeek !== null): ?> · Week <?= str_pad((string) $currentWeek, 2, '0', STR_PAD_LEFT) ?><?php endif; ?>
      </p>
    </div>
    <div class="home-head-actions">
      <button class="btn secondary sm" type="button" data-open-dialog="home-timetable-dialog"><?= View::icon('calendar-days', 'sm') ?>Timetable</button>
      <button class="btn secondary sm" type="button" data-open-dialog="home-export-dialog"><?= View::icon('download', 'sm') ?>Export PDF</button>
    </div>
  </div>

  <?php if ($currentSession === null): ?>
    <section class="card pad-lg hero-empty">
      <h2 style="margin:0 0 6px">Open a semester first</h2>
      <p class="card-sub" style="margin:0 0 16px">Pick one below, or create a new semester.</p>
      <button class="btn" type="button" data-open-dialog="semester-dialog"><?= View::icon('plus') ?>New semester</button>
    </section>
  <?php else: ?>
    <a class="home-upload-big" href="/upload">
      <span class="home-upload-big-icon"><?= View::icon('image-plus', 'lg') ?></span>
      <span class="home-upload-big-text"><strong>Upload photo</strong><small>Photos, PDFs, slides and documents</small></span>
      <?= View::icon('arrow-right') ?>
    </a>

    <section class="home-folders" aria-labelledby="home-folders-title">
      <div class="row between" style="gap:8px;align-items:center">
        <div>
          <h2 id="home-folders-title" style="margin:0">Folders</h2>
          <span class="caption"><?= $homeFiles ?> <?= $homeFiles === 1 ? 'file' : 'files' ?><?= $homeReview > 0 ? ' · ' . $homeReview . ' to sort' : '' ?></span>
        </div>
        <button class="btn secondary sm" type="button" data-open-dialog="home-folder-dialog"><?= View::icon('plus', 'sm') ?>Add folder</button>
      </div>

      <div class="folder-grid home-folder-grid">
        <?php foreach ($folders as $f): ?>
          <?php $isSubject = ($f['type'] ?? '') === 'subject'; ?>
          <div class="folder-card home-folder-card">
            <a class="folder-open" href="/folder/<?= View::e($f['key']) ?>">
              <span class="folder-cover">
                <?php if (($f['covers'] ?? []) !== []): ?>
                  <?php foreach ($f['covers'] as $pid): ?><img src="/photo/<?= (int) $pid ?>/thumb" alt="" loading="lazy"><?php endforeach; ?>
                <?php else: ?>
                  <span class="cover-empty"><?= View::icon($f['type'] === 'subject' ? 'folder' : ($f['type'] === 'review' ? 'circle-help' : ($f['type'] === 'documents' ? 'file-text' : ($f['type'] === 'trash' ? 'trash-2' : 'hand'))), 'xl') ?></span>
                <?php endif; ?>
              </span>
              <span class="folder-body">
                <span class="folder-color" style="background:var(--c<?= ((int) ($f['color_idx'] ?? 7) % 8) + 1 ?>)"></span>
                <?php $folderName = rtrim(trim((string) $f['name']), " -·"); ?>
                <span style="min-width:0"><strong><?= View::e($folderName) ?></strong><?php if (!empty($f['code'])): ?><small class="folder-code"><?= View::e($f['code']) ?></small><?php endif; ?></span>
                <span class="count"><?= (int) $f['count'] ?></span>
              </span>
            </a>

            <?php if ($isSubject): ?>
              <details class="home-folder-menu">
                <summary class="icon-btn" aria-label="Folder actions" title="Folder actions"><?= View::icon('ellipsis-vertical') ?></summary>
                <div class="menu-panel">
                  <button type="button" class="menu-item" data-rename-folder data-folder-id="<?= (int) $f['subject_id'] ?>" data-folder-name="<?= View::e($f['name']) ?>" data-folder-code="<?= View::e((string) ($f['code'] ?? '')) ?>"><?= View::icon('pencil', 'sm') ?>Rename</button>
                  <form method="post" action="/api/folder/delete" data-confirm="Delete this folder? Its files move to the Recycle Bin.">
                    <?= View::csrf($currentSession) ?>
                    <input type="hidden" name="folder_id" value="<?= (int) $f['subject_id'] ?>">
                    <input type="hidden" name="return_to" value="/">
                    <button type="submit" class="menu-danger"><?= View::icon('trash-2', 'sm') ?>Delete folder</button>
                  </form>
                </div>
              </details>
            <?php elseif (($f['type'] ?? '') === 'trash'): ?>
              <div class="home-trash-actions">
                <button type="button" class="btn secondary sm" data-trash-restore="<?= (int) $f['count'] ?>" <?= (int) $f['count'] === 0 ? 'disabled' : '' ?>><?= View::icon('undo-2', 'sm') ?>Restore all</button>
                <button type="button" class="btn danger-outline sm" data-trash-empty="<?= (int) $f['count'] ?>" <?= (int) $f['count'] === 0 ? 'disabled' : '' ?>><?= View::icon('trash-2', 'sm') ?>Empty</button>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <?php if ($homeSubjects === 0): ?>
      <div class="callout info">
        <?= View::icon('calendar-days') ?>
        <div class="grow"><strong>Add your timetable once.</strong> Then uploads sort themselves into the right course folder.</div>
        <button class="btn sm" type="button" data-open-dialog="home-timetable-dialog">Add timetable</button>
      </div>
    <?php elseif ($homeReview > 0): ?>
      <div class="callout warn">
        <?= View::icon('circle-help') ?>
        <div class="grow"><strong><?= $homeReview ?> file<?= $homeReview === 1 ? ' needs' : 's need' ?> a folder.</strong> They are in Unsorted.</div>
        <a class="btn secondary sm" href="/folder/review">Sort now</a>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($semesters !== []): ?>
    <details class="card home-semesters">
      <summary class="details-summary">
        <div><h2 style="margin:0">Your semesters</h2><p class="card-sub" style="margin:2px 0 0">Switch semester or start a new one.</p></div>
        <span class="badge"><?= count($semesters) ?></span>
      </summary>
      <div class="semester-grid" style="margin-top:12px">
        <?php foreach ($semesters as $sem): ?>
          <a class="semester-card <?= $sem['is_current'] ? 'current' : '' ?>" href="/open/<?= View::e($sem['id']) ?>">
            <div class="semester-cover">
              <?php if (($sem['cover_ids'] ?? []) !== []): ?>
                <?php foreach ($sem['cover_ids'] as $pid): ?><img src="/photo/<?= (int) $pid ?>/thumb" alt="" loading="lazy"><?php endforeach; ?>
              <?php else: ?>
                <span class="cover-empty"><?= View::icon('folder', 'xl') ?></span>
              <?php endif; ?>
            </div>
            <div class="semester-body">
              <div class="row between" style="gap:8px">
                <h2 style="font-size:18px;line-height:24px"><?= View::e($sem['name'] ?: 'Semester') ?></h2>
                <?php if ($sem['is_current']): ?><span class="badge info">Current</span><?php endif; ?>
              </div>
              <p class="caption"><?= View::e($sem['semester_start'] ?? '') ?><?= $sem['semester_end'] ? ' – ' . View::e($sem['semester_end']) : '' ?></p>
              <div class="row" style="gap:6px;margin-top:8px">
                <span class="badge"><?= View::icon('folder', 'sm') ?><?= (int) $sem['subjects'] ?> <?= (int) $sem['subjects'] === 1 ? 'subject' : 'subjects' ?></span>
                <span class="badge"><?= View::icon('image-plus', 'sm') ?><?= (int) $sem['photos'] ?> <?= (int) $sem['photos'] === 1 ? 'file' : 'files' ?></span>
                <?php if ((int) $sem['review'] > 0): ?><span class="badge warn"><?= View::icon('circle-help', 'sm') ?><?= (int) $sem['review'] ?> to sort</span><?php endif; ?>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
        <button class="semester-card home-new-semester" type="button" data-open-dialog="semester-dialog">
          <span class="cover-empty"><?= View::icon('plus', 'xl') ?></span>
          <span class="semester-body"><strong><?= View::e(View::t('home.new')) ?></strong><span class="caption"><?= View::e(View::t('home.new.help')) ?></span></span>
        </button>
      </div>
    </details>
  <?php endif; ?>

  <?php if ($semesters !== []): ?>
    <p class="privacy-line"><?= View::icon('shield-check') ?><span><?= View::e(View::t('home.privacy')) ?> <a href="/privacy"><?= View::e(View::t('landing.privacy.link')) ?></a></span></p>
  <?php endif; ?>

  <div class="scrim" id="scrim"></div>

  <div class="dialog" id="semester-dialog" role="dialog" aria-modal="true" aria-labelledby="semester-dialog-title">
    <div class="sheet-head"><h2 id="semester-dialog-title"><?= View::e(View::t('home.new')) ?></h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
    <div class="sheet-body">
      <p class="card-sub" style="margin-bottom:14px"><?= View::e(View::t('home.new.help')) ?></p>
      <form method="post" action="/api/session" class="stack" style="gap:12px">
        <div class="field"><label for="semester_name"><?= View::e(View::t('home.name')) ?></label><input class="input" id="semester_name" name="name" placeholder="e.g. Semester 1 · 2026/27" maxlength="80" required autofocus></div>
        <div class="form-grid" style="grid-template-columns:1fr 1fr">
          <div class="field"><label for="home_start"><?= View::e(View::t('timetable.start')) ?> <span class="caption"><?= View::e(View::t('misc.optional')) ?></span></label><input class="input" id="home_start" name="semester_start" type="date"></div>
          <div class="field"><label for="home_end"><?= View::e(View::t('timetable.end')) ?> <span class="caption"><?= View::e(View::t('misc.optional')) ?></span></label><input class="input" id="home_end" name="semester_end" type="date"></div>
        </div>
        <div class="btn-row"><button class="btn" type="submit"><?= View::icon('plus') ?><?= View::e(View::t('home.create')) ?></button><button class="btn secondary" type="button" data-close><?= View::e(View::t('nav.cancel')) ?></button></div>
      </form>
    </div>
  </div>

  <div class="dialog" id="home-timetable-dialog" role="dialog" aria-modal="true" aria-labelledby="home-timetable-title">
    <div class="sheet-head"><h2 id="home-timetable-title">Add timetable</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
    <div class="sheet-body stack" style="gap:12px">
      <form method="post" action="/api/timetable/import" enctype="multipart/form-data" class="stack" id="home-tt-form" data-no-page-loader style="gap:10px">
        <?php if ($currentSession): ?><?= View::csrf($currentSession) ?><?php endif; ?>
        <p class="card-sub" style="margin:0">Choose a timetable photo, screenshot or PDF. You check the classes before saving.</p>
        <input class="sr-only" id="home-tt-file" type="file" name="timetable" accept="image/png,image/jpeg,image/webp,image/heic,application/pdf" required>
        <div class="tt-file-row home-tt-file-row">
          <label class="btn secondary" for="home-tt-file" style="cursor:pointer"><?= View::icon('image-plus', 'sm') ?>Choose photo or PDF</label>
          <img class="tt-file-thumb" id="home-tt-thumb" alt="" hidden>
          <span class="tt-file-icon" id="home-tt-icon" hidden><?= View::icon('file-text') ?></span>
          <span class="tt-file-info"><span class="caption" id="home-tt-file-name" role="status" aria-live="polite"></span></span>
          <button class="btn tertiary sm" type="button" id="home-tt-file-clear" hidden>Remove</button>
        </div>
        <button class="btn" type="submit"><?= View::icon('scan-text', 'sm') ?>Import timetable</button>
      </form>

      <button class="btn tertiary sm" type="button" data-toggle-more aria-expanded="false" aria-controls="home-tt-more">More options</button>
      <div id="home-tt-more" hidden class="stack" style="gap:10px">
        <form method="post" action="/api/timetable/import" class="stack" data-no-page-loader style="gap:8px">
          <?php if ($currentSession): ?><?= View::csrf($currentSession) ?><?php endif; ?>
          <label class="field-label" for="home-tt-paste">Paste timetable text</label>
          <textarea class="textarea" id="home-tt-paste" name="pasted_text" rows="4" placeholder="Mon 09:00-11:00 Data Structures CSC2103"></textarea>
          <button class="btn secondary sm" type="submit"><?= View::icon('file-text', 'sm') ?>Read pasted text</button>
        </form>
        <form method="post" action="/api/timetable/ics" enctype="multipart/form-data" class="stack" data-no-page-loader style="gap:8px">
          <?php if ($currentSession): ?><?= View::csrf($currentSession) ?><?php endif; ?>
          <label class="field-label" for="home-tt-ics">Import an .ics calendar</label>
          <input class="sr-only" id="home-tt-ics" type="file" name="ics" accept=".ics,text/calendar" required>
          <div class="tt-file-row home-tt-ics-row">
            <label class="btn secondary sm" for="home-tt-ics" style="cursor:pointer"><?= View::icon('calendar-days', 'sm') ?>Choose .ics</label>
            <span class="tt-file-info"><span class="caption" id="home-tt-ics-name" role="status" aria-live="polite"></span></span>
          </div>
          <button class="btn secondary sm" type="submit"><?= View::icon('calendar-days', 'sm') ?>Import .ics</button>
        </form>
        <a class="btn secondary sm" href="/timetable#classes" data-close><?= View::icon('plus', 'sm') ?>Add classes by hand</a>
      </div>
    </div>
  </div>

  <div class="dialog" id="home-export-dialog" role="dialog" aria-modal="true" aria-labelledby="home-export-title">
    <div class="sheet-head"><h2 id="home-export-title">Export PDF</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
    <div class="sheet-body">
      <form id="home-export-form" class="stack" style="gap:12px">
        <?php if ($currentSession): ?><?= View::csrf($currentSession) ?><?php endif; ?>
        <div class="field">
          <label for="home-export-folder">Pick a folder</label>
          <select class="select" id="home-export-folder" name="folder">
            <option value="all">All folders</option>
            <?php foreach ($folders as $f): ?>
              <?php if (($f['type'] ?? '') === 'trash') continue; ?>
              <option value="<?= View::e($f['key']) ?>"><?= View::e($f['name']) ?><?= !empty($f['code']) ? ' (' . View::e($f['code']) . ')' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <p class="help" style="margin:0">One PDF per course, grouped by week.</p>
        <button class="btn" type="submit"><?= View::icon('download', 'sm') ?>Export PDF</button>
        <p class="help" id="home-export-status" role="status" aria-live="polite"></p>
      </form>
    </div>
  </div>

  <div class="dialog" id="home-folder-dialog" role="dialog" aria-modal="true" aria-labelledby="home-folder-title">
    <div class="sheet-head"><h2 id="home-folder-title">Add folder</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
    <div class="sheet-body">
      <form method="post" action="/api/folder/create" class="stack" style="gap:10px">
        <?php if ($currentSession): ?><?= View::csrf($currentSession) ?><?php endif; ?>
        <input type="hidden" name="return_to" value="/">
        <div class="field"><label for="home_folder_name">Name</label><input class="input" id="home_folder_name" name="name" maxlength="80" placeholder="e.g. Data Structures" required></div>
        <div class="field"><label for="home_folder_code">Course code <span class="caption">optional</span></label><input class="input" id="home_folder_code" name="code" maxlength="20" placeholder="e.g. DS6213"></div>
        <div class="btn-row"><button class="btn" type="submit"><?= View::icon('plus') ?>Create folder</button><button class="btn secondary" type="button" data-close>Cancel</button></div>
      </form>
    </div>
  </div>

  <div class="dialog" id="home-rename-dialog" role="dialog" aria-modal="true" aria-labelledby="home-rename-title">
    <div class="sheet-head"><h2 id="home-rename-title">Rename folder</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
    <div class="sheet-body">
      <form method="post" action="/api/folder/rename" class="stack" style="gap:10px">
        <?php if ($currentSession): ?><?= View::csrf($currentSession) ?><?php endif; ?>
        <input type="hidden" name="return_to" value="/">
        <input type="hidden" name="folder_id" id="home_rename_id" value="">
        <div class="field"><label for="home_rename_name">Name</label><input class="input" id="home_rename_name" name="name" maxlength="80" required></div>
        <div class="field"><label for="home_rename_code">Course code <span class="caption">optional</span></label><input class="input" id="home_rename_code" name="code" maxlength="20"></div>
        <div class="btn-row"><button class="btn" type="submit"><?= View::icon('check') ?>Save</button><button class="btn secondary" type="button" data-close>Cancel</button></div>
      </form>
    </div>
  </div>

</main>
  <div class="import-loading" id="home-import-loading" hidden aria-live="polite" aria-busy="true">
    <div class="import-loading-card">
      <div class="import-spinner" aria-hidden="true"></div>
      <div class="import-scan" aria-hidden="true"><span></span><span></span><span></span><i></i></div>
      <h2 id="home-import-title">Reading your timetable…</h2>
      <p id="home-import-sub" class="card-sub" style="margin:6px 0 0">This can take 10–20 seconds. Please keep this page open.</p>
      <div class="import-loading-bar"><span id="home-import-fill"></span></div>
      <p class="import-loading-step" id="home-import-step">Uploading the file…</p>
    </div>
  </div>

<?php $scripts = ['/assets/js/home-20261207a.js']; ?>
