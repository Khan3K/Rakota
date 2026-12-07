<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $folders */
/** @var array $grid */
$filterName = 'All classes';
foreach ($folders as $f) {
    if ($f['key'] === $filter) {
        $filterName = $f['name'];
        break;
    }
}
$dayLabel = $selected === 'undated' ? 'No timestamp' : ($selected !== '' ? date('l, j F Y', strtotime($selected)) : '');
?>
<main id="main" class="page page-medium stack">
  <div class="row between" style="align-items:flex-start">
    <div>
      <a class="btn tertiary" href="/semester"><?= View::icon('arrow-left', 'sm') ?><?= View::e($session['name'] ?: 'Semester') ?></a>
      <h1 style="margin-top:6px">Photo calendar</h1>
      <p class="card-sub">Find photos by class or by the day they were taken.</p>
    </div>
    <a class="btn secondary sm" href="<?= $filter !== 'all' ? '/folder/' . View::e($filter) : '/semester' ?>"><?= View::icon('folder', 'sm') ?><?= $filter !== 'all' ? 'Open folder' : 'Open semester' ?></a>
  </div>

  <section class="card">
    <div class="cal-toolbar">
      <div class="btn-row">
        <a class="btn secondary sm" href="/calendar?month=<?= View::e($prevMonth) ?>&subject=<?= View::e($filter) ?>" aria-label="Previous month"><?= View::icon('arrow-left', 'sm') ?></a>
        <strong style="min-width:140px;text-align:center"><?= View::e($monthLabel) ?></strong>
        <a class="btn secondary sm" href="/calendar?month=<?= View::e($nextMonth) ?>&subject=<?= View::e($filter) ?>" aria-label="Next month"><?= View::icon('arrow-right', 'sm') ?></a>
        <a class="btn tertiary sm" href="/calendar">Today</a>
      </div>
      <form method="get" action="/calendar" class="row" style="gap:8px">
        <input type="hidden" name="month" value="<?= View::e($month) ?>">
        <?php if ($selected !== ''): ?><input type="hidden" name="date" value="<?= View::e($selected) ?>"><?php endif; ?>
        <label class="sr-only" for="cal-filter">Filter by class</label>
        <select class="select" id="cal-filter" name="subject" style="height:38px;min-width:180px">
          <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All classes</option>
          <?php foreach ($folders as $f): ?>
            <?php if ($f['type'] === 'subject'): ?><option value="<?= View::e($f['key']) ?>" <?= $filter === $f['key'] ? 'selected' : '' ?>><?= View::e($f['name']) ?><?= $f['code'] ? ' (' . View::e($f['code']) . ')' : '' ?></option><?php endif; ?>
          <?php endforeach; ?>
          <option value="personal" <?= $filter === 'personal' ? 'selected' : '' ?>>Personal</option>
          <option value="review" <?= $filter === 'review' ? 'selected' : '' ?>>Unsorted</option>
        </select>
        <button class="btn secondary sm" type="submit">Filter</button>
      </form>
    </div>
    <p class="caption" style="margin-top:6px"><?= (int) $monthTotal ?> photos in <?= View::e($monthLabel) ?> · <?= View::e($filterName) ?><?= $undated !== [] ? ' · ' . count($undated) . ' without a timestamp' : '' ?></p>

    <div class="cal-weekhead" aria-hidden="true">
      <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d): ?><span><?= $d ?></span><?php endforeach; ?>
    </div>
    <div class="cal-grid">
      <?php foreach ($grid as $cell): ?>
        <?php $isSelected = $selected === $cell['date']; ?>
        <a class="cal-day <?= $cell['in_month'] ? '' : 'other-month' ?> <?= $cell['count'] > 0 ? 'has-photos' : '' ?> <?= $isSelected ? 'selected' : '' ?> <?= $cell['date'] === date('Y-m-d') ? 'today' : '' ?>"
           href="/calendar?month=<?= View::e(substr($cell['date'], 0, 7)) ?>&date=<?= View::e($cell['date']) ?>&subject=<?= View::e($filter) ?>#day">
          <span class="sr-only"><?= View::e($cell['date']) ?>, <?= (int) $cell['count'] ?> photos</span>
          <span class="cal-num"><?= (int) $cell['day'] ?></span>
          <?php if ($cell['count'] > 0): ?><span class="cal-count"><?= (int) $cell['count'] ?></span><?php endif; ?>
          <span class="cal-dots"><?php foreach ($cell['dots'] as $dot): ?><i style="background:<?= $dot ?>"></i><?php endforeach; ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="row between" style="margin-top:10px">
      <span class="caption">Coloured dots show the class. Red dots are Unsorted.</span>
      <?php if ($undated !== []): ?>
        <a class="chip <?= $selected === 'undated' ? 'selected' : '' ?>" href="/calendar?month=<?= View::e($month) ?>&date=undated&subject=<?= View::e($filter) ?>#day">No timestamp · <?= count($undated) ?></a>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($selected !== ''): ?>
    <section id="day">
      <div class="row between" style="margin-bottom:10px">
        <div><h2><?= View::e($dayLabel) ?></h2><p class="card-sub"><?= count($selectedPhotos) ?> <?= count($selectedPhotos) === 1 ? 'photo' : 'photos' ?><?= $filter !== 'all' ? ' · ' . View::e($filterName) : '' ?></p></div>
        <a class="btn tertiary sm" href="/calendar?month=<?= View::e($month) ?>&subject=<?= View::e($filter) ?>">Clear day</a>
      </div>
      <?php if ($selectedPhotos === []): ?>
        <div class="card empty"><?= View::icon('image-plus', 'xl') ?><h3>No photos on this day.</h3><p>Try another day or clear the filter.</p></div>
      <?php else: ?>
        <div class="photo-grid">
          <?php foreach ($selectedPhotos as $p): ?>
            <button class="photo-tile" type="button" aria-label="Photo<?= $p['taken_local'] ? ', ' . View::e($p['taken_local']) : '' ?><?= $p['subject_name'] ? ', ' . View::e($p['subject_name']) : '' ?>"
              data-photo='<?= View::e(json_encode([
                  'id' => (int) $p['id'],
                  'full' => '/photo/' . (int) $p['id'] . '/full',
                  'subject' => $p['subject_name'] ?: ($p['bucket'] === 'personal' ? 'Personal' : 'Unsorted'),
                  'taken' => $p['taken_local'] ?? '',
                  'week' => $p['week'] ?? null,
                  'week_source' => $p['week_source'] ?? null,
                  'date_source' => $p['date_source'] ?? null,
                  'category' => $p['category'] ?? null,
                  'source' => $p['source_provider'] ?? null,
                  'text_chars' => $p['text_chars'] ?? null,
                  'preview' => $p['text_preview'] ?? null,
                  'name' => $p['orig_name'] ?? '',
                  'method' => $p['method'],
                  'reasons' => json_decode((string) $p['reasons_json'], true) ?: [],
                  'evidence' => $p['evidence'] ?? '',
              ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>'>
              <img src="/photo/<?= (int) $p['id'] ?>/thumb" alt="" loading="lazy" decoding="async">
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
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
    <div><div class="k">Why this folder?</div><ul class="reasons" id="photo-view-reasons"></ul></div>
    <div id="photo-view-evidence-wrap" hidden><div class="k">Read from the photo</div><div class="callout info" id="photo-view-evidence"></div></div>
    <div class="field"><label for="photo-move">Move to folder</label><select class="select" id="photo-move"><option value="">Choose a folder</option><?php foreach ($folders as $f): ?><option value="<?= View::e($f['key']) ?>"><?= View::e($f['name']) ?></option><?php endforeach; ?></select></div>
    <div class="btn-row"><button class="btn secondary" type="button" data-photo-prev aria-label="Previous photo"><?= View::icon('arrow-left') ?>Previous</button><button class="btn secondary" type="button" data-photo-next aria-label="Next photo">Next<?= View::icon('arrow-right') ?></button></div>
    <div class="btn-row"><button class="btn" type="button" id="photo-move-btn"><?= View::icon('folder-input') ?>Move</button><a class="btn secondary" id="photo-open-full" href="#" target="_blank" rel="noopener"><?= View::icon('image-plus') ?>Open full size</a></div>
  </div>
</div>
<?php $scripts = ['/assets/vendor/pdfjs/pdf.min.js', '/assets/js/folder-20261206ae.js']; ?>
