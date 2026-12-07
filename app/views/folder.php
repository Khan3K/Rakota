<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $folder */
/** @var array $folders */
$photos = $folder['photos'] ?? [];
$folderType = (string) ($folder['type'] ?? '');
$isTrash = $folderType === 'trash';
$isSubject = $folderType === 'subject';
$weekCounts = [];
$undated = 0;
foreach ($photos as $p) {
    $w = $p['week'] ?? null;
    if ($w !== null && $w !== '') {
        $weekCounts[(int) $w] = ($weekCounts[(int) $w] ?? 0) + 1;
    } else {
        $undated++;
    }
}
ksort($weekCounts);
$typeCounts = ['all' => count($photos), 'photo' => 0, 'video' => 0, 'pdf' => 0, 'slides' => 0, 'doc' => 0, 'sheet' => 0, 'zip' => 0];
foreach ($photos as $p) {
    $cat = (string) ($p['category'] ?? 'other');
    $mime = strtolower((string) ($p['mime'] ?? ''));
    // Every image file is a photo for filtering purposes, even when the AI
    // tags it as a "slide" screenshot.
    if (str_starts_with($mime, 'image/') || in_array($cat, ['screenshot', 'chat'], true)) {
        $cat = 'photo';
    }
    if (isset($typeCounts[$cat])) {
        $typeCounts[$cat]++;
    }
}
$typeLabels = ['all' => 'All', 'photo' => 'Photos', 'video' => 'Videos', 'pdf' => 'PDFs', 'slides' => 'Slides', 'doc' => 'Docs', 'sheet' => 'Data', 'zip' => 'ZIP'];
$weekPacks = [];
foreach ($photos as $p) {
    $w = $p['week'] ?? null;
    $key = ($w !== null && $w !== '') ? (string) (int) $w : 'none';
    if (!isset($weekPacks[$key])) {
        $weekPacks[$key] = ['count' => 0, 'cats' => []];
    }
    $weekPacks[$key]['count']++;
    $cat = (string) ($p['category'] ?? 'other');
    if (str_starts_with(strtolower((string) ($p['mime'] ?? '')), 'image/') || in_array($cat, ['screenshot', 'chat'], true)) {
        $cat = 'photo';
    }
    $weekPacks[$key]['cats'][$cat] = ($weekPacks[$key]['cats'][$cat] ?? 0) + 1;
}
uksort($weekPacks, function ($a, $b) { if ($a === 'none') return 1; if ($b === 'none') return -1; return (int) $a <=> (int) $b; });
$assetGroups = ['images' => [], 'files' => [], 'videos' => []];
foreach ($photos as $p) {
    $cat = (string) ($p['category'] ?? 'other');
    $mime = (string) ($p['mime'] ?? '');
    // Group by what the file actually is, not only by its AI category.
    // A PNG/JPEG screenshot of slides is still an image and must not land
    // under "Files & documents".
    $isImage = str_starts_with($mime, 'image/') || in_array($cat, ['photo', 'screenshot', 'chat'], true);
    if ($isImage) {
        $assetGroups['images'][] = $p;
    } elseif ($cat === 'video' || str_starts_with($mime, 'video/')) {
        $assetGroups['videos'][] = $p;
    } else {
        $assetGroups['files'][] = $p;
    }
}
$assetGroupLabels = ['images' => 'Images', 'files' => 'Files & documents', 'videos' => 'Videos'];
$assetGroupIcons = ['images' => 'image-plus', 'files' => 'file-text', 'videos' => 'camera'];
?>
<main id="main" class="page page-medium stack">
  <div class="row between" style="align-items:flex-start">
    <div>
      <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="/semester"><?= View::e($session['name'] ?: 'Semester') ?></a>
        <span aria-hidden="true">/</span>
        <span><?= View::e($folder['name']) ?></span>
      </nav>
      <h1 style="margin-top:6px"><?= View::e($folder['name']) ?><?php if ($folder['code']): ?> <span class="caption">(<?= View::e($folder['code']) ?>)</span><?php endif; ?></h1>
      <p class="card-sub"><?= count($photos) ?> <?= count($photos) === 1 ? 'file' : 'files' ?><?= $folder['type'] === 'review' ? ' · sort these or open the review board' : '' ?></p>
      <?php if ($folder['subject_id']): ?><div class="folder-color-choice" id="folder-color-choice" data-subject-id="<?= (int) $folder['subject_id'] ?>">
        <span class="caption">Folder colour</span>
        <?php for ($ci = 0; $ci < 8; $ci++): ?><button class="folder-color-dot c<?= $ci + 1 ?><?= (int) ($folder['color_idx'] ?? 7) === $ci ? ' active' : '' ?>" type="button" data-color="<?= $ci ?>" aria-label="Colour <?= $ci + 1 ?>"></button><?php endfor; ?>
      </div><?php endif; ?>
    </div>
    <div class="btn-row">
      <?php if ($folderType === 'review'): ?><a class="btn secondary sm" href="/review"><?= View::icon('circle-help', 'sm') ?>Review</a><?php endif; ?>
      <?php if ($isTrash): ?>
        <button class="btn secondary sm" type="button" id="trash-restore-all"><?= View::icon('undo-2', 'sm') ?>Restore all</button>
        <button class="btn danger-outline sm" type="button" id="trash-empty"><?= View::icon('trash-2', 'sm') ?>Empty bin</button>
      <?php else: ?>
        <button class="btn secondary sm" type="button" data-folder-select aria-pressed="false"><?= View::icon('check', 'sm') ?>Select</button>
        <a class="btn secondary sm" href="/calendar?subject=<?= View::e($folder['key']) ?>"><?= View::icon('calendar-days', 'sm') ?>Calendar</a>
      <?php endif; ?>
      <?php if ($isSubject): ?>
        <details class="menu">
          <summary class="btn secondary sm"><?= View::icon('ellipsis-vertical', 'sm') ?>Folder</summary>
          <div class="menu-panel">
            <button type="button" data-open-dialog="rename-folder-dialog"><?= View::icon('pencil', 'sm') ?>Rename folder</button>
            <button type="button" data-open-dialog="delete-folder-dialog" class="menu-danger"><?= View::icon('trash-2', 'sm') ?>Delete folder</button>
          </div>
        </details>
      <?php endif; ?>
      <a class="btn secondary sm" href="/semester"><?= View::icon('folder', 'sm') ?>All folders</a>
    </div>
  </div>

  <?php if (($uploaded ?? 0) > 0): ?>
    <div class="callout success"><?= View::icon('circle-check') ?><div><?= (int) $uploaded ?> files added to this folder.</div></div>
  <?php endif; ?>
  <?php if (($renamed ?? null) === '1'): ?><div class="callout success"><?= View::icon('circle-check') ?><div>Folder renamed.</div></div><?php endif; ?>

  <?php if (!$isTrash): ?>
  <div class="folder-bulk" id="folder-bulk" hidden>
    <span class="folder-bulk-count" id="folder-bulk-count">0 selected</span>
    <button class="btn secondary sm" type="button" data-bulk-select-all>Select all</button>
    <select class="select" id="folder-bulk-move" aria-label="Move selected files to folder">
      <option value="">Move to folder</option>
      <?php foreach ($folders as $f): ?><option value="<?= View::e($f['key']) ?>"><?= View::e($f['name']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn sm" type="button" data-bulk-move disabled><?= View::icon('folder-input', 'sm') ?>Move</button>
    <button class="btn danger-outline sm" type="button" data-bulk-delete disabled><?= View::icon('trash-2', 'sm') ?>Delete</button>
  </div>
  <?php endif; ?>

  <?php if ($isTrash): ?>
    <div class="callout info"><?= View::icon('trash-2') ?><div>Files here are hidden from your folders. Restore them any time, or empty the bin to delete them for good.</div></div>
  <?php else: ?>
    <section class="card">
      <?php $uploadTarget = $folder['key']; $uploadLabel = 'Choose files'; require __DIR__ . '/partials/upload_box.php'; ?>
    </section>
  <?php endif; ?>

  <?php if ($photos === []): ?>
    <div class="card empty">
      <?= View::icon($isTrash ? 'trash-2' : 'image-plus', 'xl') ?>
      <h3><?= $isTrash ? 'Recycle Bin is empty.' : 'No files here yet.' ?></h3>
      <p><?= $isTrash ? 'Deleted files will wait here until you empty the bin.' : 'Upload photos, PDFs or slides above.' ?></p>
    </div>
  <?php else: ?>
    <?php if ($weekPacks !== []): ?>
      <div class="lecture-packs">
        <div class="row between" style="margin-bottom:7px"><strong style="font-size:15px">Lecture packs</strong><span class="caption">Grouped by week</span></div>
        <div class="lecture-pack-grid">
          <?php foreach ($weekPacks as $wk => $pack): ?>
            <button class="lecture-pack" type="button" data-week-pack="<?= View::e((string) $wk) ?>">
              <strong><?= $wk === 'none' ? 'No week' : 'Week ' . str_pad((string) $wk, 2, '0', STR_PAD_LEFT) ?></strong>
              <small><?= (int) $pack['count'] ?> file<?= (int) $pack['count'] === 1 ? '' : 's' ?></small>
              <span class="lecture-pack-types">
                <?php foreach (['slides' => 'Slides', 'pdf' => 'PDF', 'photo' => 'Photos', 'video' => 'Videos', 'doc' => 'Docs', 'sheet' => 'Data', 'zip' => 'ZIP'] as $ck => $cl): ?>
                  <?php if (!empty($pack['cats'][$ck])): ?><em><?= (int) $pack['cats'][$ck] ?> <?= $cl ?></em><?php endif; ?>
                <?php endforeach; ?>
              </span>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
    <div class="type-filter" id="type-filter" role="group" aria-label="Filter by file type">
      <?php foreach ($typeLabels as $key => $label): ?>
        <?php if ($key === 'all' || !empty($typeCounts[$key])): ?>
          <button class="chip <?= $key === 'all' ? 'active' : '' ?>" type="button" data-type-filter="<?= $key ?>"><?= View::e($label) ?> <span class="count"><?= (int) $typeCounts[$key] ?></span></button>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <?php if ($weekCounts !== [] || $undated > 0): ?>
      <div class="week-filter" id="week-filter" role="group" aria-label="Filter photos by week">
        <button class="chip active" type="button" data-week-filter="all">All weeks <span class="count"><?= count($photos) ?></span></button>
        <?php foreach ($weekCounts as $week => $count): ?>
          <button class="chip" type="button" data-week-filter="<?= (int) $week ?>">Week <?= str_pad((string) $week, 2, '0', STR_PAD_LEFT) ?> <span class="count"><?= (int) $count ?></span></button>
        <?php endforeach; ?>
        <?php if ($undated > 0): ?><button class="chip" type="button" data-week-filter="none">No week <span class="count"><?= (int) $undated ?></span></button><?php endif; ?>
        <span class="caption" id="week-filter-count" style="margin-left:auto"><?= count($photos) ?> shown</span>
      </div>
    <?php endif; ?>
    <?php foreach ($assetGroups as $groupKey => $groupItems): ?>
      <?php if ($groupItems === []) continue; ?>
      <section class="asset-group" data-asset-group="<?= View::e($groupKey) ?>">
        <div class="asset-group-head">
          <h2><?= View::icon($assetGroupIcons[$groupKey], 'sm') ?><?= View::e($assetGroupLabels[$groupKey]) ?></h2>
          <span class="caption"><?= count($groupItems) ?> <?= count($groupItems) === 1 ? 'file' : 'files' ?></span>
        </div>
        <div class="photo-grid" data-folder-gallery>
          <?php foreach ($groupItems as $p): ?>
        <button class="photo-tile" type="button" data-photo-id="<?= (int) $p['id'] ?>" data-week="<?= $p['week'] !== null && $p['week'] !== '' ? (int) $p['week'] : '' ?>" data-category="<?= View::e(str_starts_with(strtolower((string) ($p['mime'] ?? '')), 'image/') ? 'photo' : (string) ($p['category'] ?? 'other')) ?>" title="<?= View::e(($p['week'] !== null && $p['week'] !== '' ? 'Week ' . str_pad((string) (int) $p['week'], 2, '0', STR_PAD_LEFT) . ' · ' : '') . ($p['orig_name'] ?? '')) ?>" aria-label="Photo<?= $p['taken_local'] ? ', ' . View::e($p['taken_local']) : '' ?><?= $p['subject_name'] ? ', ' . View::e($p['subject_name']) : '' ?>"
          data-photo='<?= View::e(json_encode([
              'id' => (int) $p['id'],
              'full' => '/photo/' . (int) $p['id'] . '/full',
              'subject' => $p['subject_name'] ?: ($p['bucket'] === 'personal' ? 'Personal' : ($p['bucket'] === 'documents' ? 'Documents & notes' : 'Unsorted')),
              'taken' => $p['taken_local'] ?? '',
              'week' => $p['week'] ?? null,
              'week_source' => $p['week_source'] ?? null,
              'date_source' => $p['date_source'] ?? null,
              'category' => $p['category'] ?? null,
              'source' => $p['source_provider'] ?? null,
              'text_chars' => $p['text_chars'] ?? null,
              'preview' => $p['text_preview'] ?? null,
              'also' => $p['also_relevant'] ?? [],
              'name' => $p['orig_name'] ?? '',
              'method' => $p['method'],
              'reasons' => json_decode((string) $p['reasons_json'], true) ?: [],
              'evidence' => $p['evidence'] ?? '',
          ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>'>
          <img src="/photo/<?= (int) $p['id'] ?>/thumb" alt="" loading="lazy" decoding="async">
          <?php if ($p['week'] !== null && $p['week'] !== ''): ?><span class="photo-week">W<?= str_pad((string) (int) $p['week'], 2, '0', STR_PAD_LEFT) ?></span><?php endif; ?>
          <?php if (($p['blur_score'] ?? 9999) !== null && (float) $p['blur_score'] <= 500): ?><span class="photo-flag"><?= View::icon('eye-off', 'sm') ?></span><?php endif; ?>
          <?php if (!empty($p['dup_group'])): ?><span class="photo-flag" style="left:6px;right:auto"><?= View::icon('copy', 'sm') ?></span><?php endif; ?>
        </button>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
</main>

<div class="scrim" id="scrim"></div>
<div class="dialog" id="photo-view" role="dialog" aria-modal="true" aria-labelledby="photo-view-title">
  <div class="sheet-head"><h2 id="photo-view-title">Photo</h2><span class="caption" id="photo-counter" style="margin-left:auto"></span><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body stack" style="gap:12px">
    <img id="photo-view-img" alt="" style="width:100%;max-height:60dvh;object-fit:contain;background:var(--surface-2);border-radius:8px">
    <video id="photo-view-video" controls playsinline hidden style="width:100%;max-height:60dvh;background:#000;border-radius:8px"></video>
    <div id="photo-view-pdf" hidden class="pdf-preview">
      <canvas id="photo-view-pdf-canvas"></canvas>
      <div class="pdf-controls"><button class="btn tertiary sm" type="button" data-pdf-prev aria-label="Previous PDF page"><?= View::icon('arrow-left', 'sm') ?>Page</button><span class="caption num" id="photo-view-pdf-count">1 / 1</span><button class="btn tertiary sm" type="button" data-pdf-next aria-label="Next PDF page">Page<?= View::icon('arrow-right', 'sm') ?></button></div>
      <p class="help" id="photo-view-pdf-status" hidden></p>
    </div>
    <div id="photo-view-doc" class="doc-preview" hidden><div class="k">First page preview</div><pre id="photo-view-doc-text"></pre></div>
    <div class="row between" style="gap:8px"><div><div class="k">Subject</div><div id="photo-view-subject"></div></div><div><div class="k">Taken</div><div class="num" id="photo-view-taken"></div></div></div>
    <div class="row between" style="gap:8px"><div style="min-width:0"><div class="k">File</div><div id="photo-view-name" style="overflow-wrap:anywhere"></div></div><div><div class="k">Week</div><div id="photo-view-week"></div></div></div>
    <div class="row between" style="gap:8px"><div><div class="k">Type</div><div id="photo-view-category"></div></div><div><div class="k">Source</div><div id="photo-view-source"></div></div></div>
    <div id="photo-view-read-wrap" hidden><div class="k">Read</div><div id="photo-view-read" class="caption"></div></div>
    <div id="photo-view-also-wrap" hidden><div class="k">Also relevant</div><div id="photo-view-also"></div></div>
    <div><div class="k">Why this folder?</div><ul class="reasons" id="photo-view-reasons"></ul></div>
    <div id="photo-view-evidence-wrap" hidden><div class="k">Read from the photo</div><div class="callout info" id="photo-view-evidence"></div></div>
    <?php if (!$isTrash): ?><div class="field"><label for="photo-move">Move to folder</label><select class="select" id="photo-move"><option value="">Choose a folder</option><?php foreach ($folders as $f): ?><option value="<?= View::e($f['key']) ?>"><?= View::e($f['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="btn-row"><button class="btn secondary" type="button" data-photo-prev aria-label="Previous photo"><?= View::icon('arrow-left') ?>Previous</button><button class="btn secondary" type="button" data-photo-next aria-label="Next photo">Next<?= View::icon('arrow-right') ?></button></div>
    <div class="btn-row">
      <?php if ($isTrash): ?>
        <button class="btn" type="button" id="photo-restore-btn"><?= View::icon('undo-2') ?>Restore</button>
      <?php else: ?>
        <button class="btn" type="button" id="photo-move-btn"><?= View::icon('folder-input') ?>Move</button>
      <?php endif; ?>
      <a class="btn secondary" id="photo-open-full" href="#" target="_blank" rel="noopener"><?= View::icon('image-plus') ?>Open full size</a>
      <?php if (!$isTrash): ?><button class="btn danger-outline" type="button" id="photo-delete-btn"><?= View::icon('trash-2') ?>Delete</button><?php endif; ?>
    </div>
  </div>
</div>
<?php if ($isSubject): ?>
<div class="dialog" id="rename-folder-dialog" role="dialog" aria-modal="true" aria-labelledby="rename-folder-title">
  <div class="sheet-head"><h2 id="rename-folder-title">Rename folder</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <form method="post" action="/api/folder/rename" class="stack" style="gap:10px">
      <?= View::csrf($session) ?>
      <input type="hidden" name="folder_id" value="<?= (int) $folder['subject_id'] ?>">
      <div class="field"><label for="folder_name">Name</label><input class="input" id="folder_name" name="name" value="<?= View::e($folder['name']) ?>" maxlength="80" required></div>
      <div class="field"><label for="folder_code">Course code <span class="caption">optional</span></label><input class="input" id="folder_code" name="code" value="<?= View::e((string) ($folder['code'] ?? '')) ?>" maxlength="20"></div>
      <div class="field"><label for="folder_topics">Course topics <span class="caption">optional, helps AI sorting</span></label><input class="input" id="folder_topics" name="topics" value="<?= View::e((string) ($folder['topics'] ?? '')) ?>" maxlength="300" placeholder="e.g. C++ programming, iostream, pointers, classes"></div>
      <div class="btn-row"><button class="btn" type="submit">Save</button><button class="btn secondary" type="button" data-close>Cancel</button></div>
    </form>
  </div>
</div>
<div class="dialog" id="delete-folder-dialog" role="dialog" aria-modal="true" aria-labelledby="delete-folder-title">
  <div class="sheet-head"><h2 id="delete-folder-title">Delete folder?</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <p>Files in <strong><?= View::e($folder['name']) ?></strong> move to Documents &amp; notes. They are not deleted. Its timetable classes are removed.</p>
    <form method="post" action="/api/folder/delete" class="btn-row" style="margin-top:14px">
      <?= View::csrf($session) ?>
      <input type="hidden" name="folder_id" value="<?= (int) $folder['subject_id'] ?>">
      <button class="btn danger" type="submit">Delete folder</button>
      <button class="btn secondary" type="button" data-close>Cancel</button>
    </form>
  </div>
</div>
<?php endif; ?>

<?php $scripts = ['/assets/js/upload-box-20261205u.js', '/assets/js/folder-20261207a.js']; ?>
