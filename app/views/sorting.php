<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $photos */
/** @var array $subjects */
/** @var int $pending */
$methodLabel = [
    'time' => 'the class time on the file',
    'ai' => 'the text Rakota read',
    'name' => 'the file name and contents',
    'manual' => 'your choice',
];
$bucketLabel = ['subject' => 'Subject', 'personal' => 'Personal', 'documents' => 'Documents & notes', 'review' => 'Needs review'];
$pendingRows = [];
$doneRows = [];
foreach ($photos as $p) {
    // A file in "Needs review" is never "already sorted" — it needs a folder.
    if (($p['verify_state'] ?? '') === 'pending' || ($p['bucket'] ?? '') === 'review') {
        $pendingRows[] = $p;
    } else {
        $doneRows[] = $p;
    }
}
$renderRow = function (array $p) use ($subjects, $methodLabel, $bucketLabel): void {
    $id = (int) $p['id'];
    $bucket = (string) $p['bucket'];
    $place = $p['subject_name'] ?? $bucketLabel[$bucket] ?? ucfirst($bucket);
    $reasons = json_decode((string) ($p['reasons_json'] ?? '[]'), true);
    $reasons = is_array($reasons) ? array_slice($reasons, 0, 4) : [];
    $status = (string) ($p['verify_state'] ?? '');
    $needsFolder = $bucket === 'review';
    $needsCheck = $status === 'pending' || $needsFolder;
    $conf = $p['confidence'] !== null ? (int) round((float) $p['confidence'] * 100) : null;
    $name = (string) ($p['orig_name'] ?? $p['title'] ?? ('File #' . $id));
    $method = $methodLabel[$p['method'] ?? 'time'] ?? 'an automatic rule';
    ?>
    <article class="sort-row <?= $needsCheck ? 'is-pending' : '' ?>" data-sort-row data-id="<?= $id ?>">
      <img class="sort-thumb" src="/photo/<?= $id ?>/thumb" alt="" loading="lazy" width="64" height="64">
      <div class="sort-main">
        <div class="sort-subject">
          <?= View::e($place) ?>
          <?php if ($p['week'] !== null): ?><span class="badge sm">Week <?= (int) $p['week'] ?></span><?php endif; ?>
          <?php if (!empty($p['doc_kind'])): ?><span class="badge sm"><?= View::e(ucfirst((string) $p['doc_kind'])) ?></span><?php endif; ?>
        </div>
        <div class="sort-file"><?= View::e($name) ?></div>
        <div class="sort-meta"><?= $needsFolder ? 'Not in a folder yet — choose one.' : 'Sorted using ' . View::e($method) ?><?= !$needsFolder && !empty($p['doc_date']) ? ' · Date ' . View::e((string) $p['doc_date']) : '' ?></div>
        <details class="sort-why">
          <summary><?= $needsFolder ? 'Why does this need a folder?' : 'Why this folder?' ?></summary>
          <?php if ($conf !== null): ?><p class="caption" style="margin:6px 0">We were <?= $conf ?>% sure.</p><?php endif; ?>
          <ul><?php foreach ($reasons as $r): ?><li><?= View::e((string) $r) ?></li><?php endforeach; ?></ul>
          <?php if ($reasons === []): ?><p class="caption" style="margin:6px 0">Placed by <?= View::e($method) ?>.</p><?php endif; ?>
        </details>
      </div>
      <div class="sort-side">
        <span class="badge <?= $needsCheck ? 'warn' : '' ?>" data-status><?= $needsFolder ? 'Needs folder' : ($status === 'pending' ? 'Check this' : 'Sorted') ?></span>
        <?php if ($status === 'pending' && !$needsFolder): ?>
          <button class="btn" type="button" data-verify="confirmed"><?= View::icon('check', 'sm') ?>Looks right</button>
        <?php endif; ?>
        <details class="sort-change" <?= $needsFolder ? 'open' : '' ?>>
          <summary class="btn secondary sm"><?= View::icon('folder', 'sm') ?>Change folder</summary>
          <div class="sort-move">
            <label class="sr-only" for="move-<?= $id ?>">Move to</label>
            <select class="select" id="move-<?= $id ?>" data-move-target>
              <option value="review" <?= $bucket === 'review' ? 'selected' : '' ?>>Needs review</option>
              <option value="personal" <?= $bucket === 'personal' ? 'selected' : '' ?>>Personal</option>
              <?php foreach ($subjects as $s): ?>
                <option value="subject-<?= (int) $s['id'] ?>" <?= $bucket === 'subject' && (int) ($p['subject_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= View::e((string) $s['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn secondary sm" type="button" data-move>Save</button>
          </div>
        </details>
      </div>
    </article>
<?php };
?>
<main id="main" class="page page-medium">
  <div class="row between" style="align-items:flex-start;margin-bottom:16px">
    <div>
      <a class="btn tertiary" href="/review"><?= View::icon('arrow-left', 'sm') ?>Review</a>
      <h1 style="margin-top:6px">Sorted files</h1>
      <p class="card-sub" style="max-width:62ch">We put every file in a folder for you. Check anything marked <strong>“Check this”</strong>, then you’re done.</p>
    </div>
    <?php if ($pendingRows !== []): ?>
      <span class="badge warn" data-pending-badge><?= count($pendingRows) ?> file<?= count($pendingRows) === 1 ? '' : 's' ?> need<?= count($pendingRows) === 1 ? 's' : '' ?> a check</span>
    <?php endif; ?>
  </div>

  <?php if (empty($photos)): ?>
    <div class="card"><div class="tt-empty">
      <?= View::icon('list', 'lg') ?>
      <strong>Nothing sorted yet</strong>
      <span>Add photos or documents, then come back here to see where they went.</span>
      <a class="btn" href="/upload"><?= View::icon('upload', 'sm') ?>Add files</a>
    </div></div>
  <?php else: ?>
    <?php if ($pendingRows === []): ?>
      <div class="callout success" style="margin-bottom:14px">
        <?= View::icon('circle-check') ?>
        <div class="grow"><strong>Everything looks sorted.</strong> You can export your study pack whenever you’re ready.</div>
        <a class="btn secondary sm" href="/export">Go to export</a>
      </div>
    <?php else: ?>
      <h2 class="sort-group-title">Needs a quick check (<?= count($pendingRows) ?>)</h2>
      <div class="sort-list">
        <?php foreach ($pendingRows as $p) $renderRow($p); ?>
      </div>
    <?php endif; ?>

    <?php if ($doneRows !== []): ?>
      <details class="card" style="margin-top:16px" <?= $pendingRows === [] ? 'open' : '' ?>>
        <summary class="details-summary">
          <div><h2>Already sorted</h2><p class="card-sub">No action needed unless something looks wrong.</p></div>
          <span class="badge"><?= count($doneRows) ?></span>
        </summary>
        <div class="sort-list" style="margin-top:12px">
          <?php foreach ($doneRows as $p) $renderRow($p); ?>
        </div>
      </details>
    <?php endif; ?>
  <?php endif; ?>
</main>
<?php $scripts = ['/assets/js/sorting.js']; ?>
