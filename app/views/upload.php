<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $counts */
/** @var array $recent */
$total = (int) ($counts['total'] ?? 0);
?>
<main id="main" class="page page-medium" data-ai-enabled="<?= !empty($aiEnabled) ? '1' : '0' ?>" data-max-photos="<?= (int) \Ilmu\Config::int('MAX_PHOTOS_PER_SESSION', 150) ?>" data-current-photos="<?= $total ?>">
  <div class="row between" style="align-items:flex-start;margin-bottom:16px">
    <div>
      <h1><?= View::e(View::t('upload.title')) ?></h1>
      <p class="card-sub" style="max-width:62ch"><?= View::e(View::t('upload.lead.short')) ?></p>
    </div>
    <span class="badge info"><?= View::icon('image-plus') ?><?= $total ?> / <?= (int) \Ilmu\Config::int('MAX_PHOTOS_PER_SESSION', 150) ?></span>
  </div>

  <details class="upload-tips">
    <summary><?= View::icon('circle-help', 'sm') ?>Tips</summary>
    <div class="upload-tips-body">
      <p><strong>Adding a class timetable?</strong> Import it once and Rakota creates every class. <a href="/timetable#tt-import">Import timetable</a>.</p>
      <p><?= View::e(View::t('upload.privacy')) ?> <a href="/privacy"><?= View::e(View::t('nav.privacy')) ?></a></p>
      <p><?= View::e(View::t('upload.tip')) ?></p>
      <p class="help">Accepted: photos, PDF, PowerPoint, Word, Excel, text, ZIP and video.</p>
    </div>
  </details>

  <section class="card upload-main" style="margin-bottom:16px">
    <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="<?= View::e(View::t('upload.drop')) ?>">
      <?= View::icon('upload', 'xl') ?>
      <strong>Add photos, PDFs, slides or video</strong>
      <div class="btn-row" style="margin-top:8px">
        <button class="btn" type="button" id="pick-all"><?= View::icon('plus') ?>Add photos, files or video</button>
        <button class="btn secondary" type="button" id="pick-camera"><?= View::icon('camera') ?><?= View::e(View::t('upload.take')) ?></button>
        <button class="btn secondary" type="button" id="pick-dropbox"><?= View::icon('folder', 'sm') ?>Import from Dropbox</button>
      </div>
      <input id="all-input" type="file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.pdf,.docx,.pptx,.xlsx,.txt,.md,.csv,.zip,.mp4,.m4v,.webm,.mov,application/pdf,text/plain,text/csv,application/zip,video/*" multiple hidden>
      <input id="file-input" type="file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" multiple hidden>
      <input id="doc-input" type="file" accept=".pdf,.docx,.pptx,.xlsx,.txt,.md,.csv,.zip,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.openxmlformats-officedocument.presentationml.presentation,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/plain,text/csv,application/zip" multiple hidden>
      <input id="camera-input" type="file" accept="image/*" capture="environment" hidden>
    </div>
    <p class="help" id="upload-hint" role="status" aria-live="polite" hidden></p>
    <div class="upload-picked" id="upload-picked" hidden aria-live="polite">
      <div class="row between" style="gap:10px">
        <strong id="upload-picked-title">0 files selected</strong>
        <div class="btn-row">
          <button class="btn tertiary sm" type="button" id="upload-picked-clear">Clear all</button>
          <button class="btn upload-picked-send" type="button" id="upload-picked-send"><?= View::icon('upload', 'sm') ?>Send</button>
        </div>
      </div>
      <div class="upload-picked-list" id="upload-picked-list"></div>
      <p class="caption" style="margin:8px 0 0">Tap the green Send button when ready.</p>
    </div>
  </section>

  <div class="mobile-send-bar" id="mobile-send-bar" hidden>
    <div class="send-copy">
      <strong id="mobile-send-count">0 files selected</strong>
      <small>Tap Send to upload</small>
    </div>
    <button class="send-clear" type="button" id="mobile-send-clear" aria-label="Clear selected files"><?= View::icon('x', 'sm') ?></button>
    <button class="send-plane" type="button" id="mobile-send-btn" aria-label="Upload selected files">
      <span class="send-plane-glyph"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg></span>
      <span class="send-label" id="mobile-send-label">Send</span>
      <span class="send-badge" id="mobile-send-badge" hidden>0</span>
    </button>
  </div>

  <div class="upload-rail" id="upload-rail" hidden role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Upload progress">
    <span class="upload-rail-track"><span class="upload-rail-fill" id="upload-rail-fill"></span></span>
    <span class="upload-rail-pct" id="upload-rail-pct">0%</span>
  </div>

  <section class="card" id="dropbox-card" style="margin-bottom:16px">
    <div class="row" style="gap:10px">
      <?= View::icon('folder', 'lg') ?>
      <div class="grow"><strong>Connect your Dropbox</strong><p class="caption" style="margin:2px 0 0">Checking connection…</p></div>
    </div>
  </section>

  <section class="card" id="progress-card" hidden>
    <div class="row between" style="margin-bottom:8px">
      <h2 style="font-size:16px"><?= View::e(View::t('upload.processing')) ?></h2>
      <span class="caption num" id="progress-text">0 / 0</span>
    </div>
    <div class="progress"><span id="progress-bar"></span></div>
    <p class="help" style="margin-top:8px"><?= View::e(View::t('upload.wait')) ?></p>
    <p class="form-error" id="upload-error" hidden></p>
  </section>

  <section class="card" id="results-card" <?= $total === 0 && ($recent ?? []) === [] ? 'hidden' : '' ?> style="margin-top:16px">
    <div class="card-head">
      <div><h2 id="results-title"><?= View::e($total > 0 ? View::t('upload.done') : View::t('upload.none')) ?></h2><p class="card-sub" id="results-sub"><?= (int) ($counts['total'] ?? 0) ?> files · <?= (int) ($counts['review'] ?? 0) ?> need review</p></div>
      <span class="badge" id="duplicate-badge" hidden></span>
    </div>
    <div class="upload-results" id="upload-results">
      <?php foreach (($recent ?? []) as $p): ?>
        <div class="u"><img src="/photo/<?= (int) $p['id'] ?>/thumb" alt="" loading="lazy"><span class="st"><?= View::e($p['subject_name'] ?? ($p['bucket'] === 'documents' ? 'Documents & notes' : View::t('review.personal'))) ?></span></div>
      <?php endforeach; ?>
    </div>
    <ul id="upload-errors" style="margin:12px 0 0;padding-left:18px;color:var(--danger);font-size:13px"></ul>
  </section>

  <div class="action-bar">
    <div class="inner">
      <a class="secondary" href="/timetable"><?= View::e(View::t('nav.back')) ?></a>
      <div class="btn-row">
        <button class="btn secondary" type="button" id="add-more"><?= View::icon('plus') ?><?= View::e(View::t('upload.add.more')) ?></button>
        <a class="btn" href="/review" id="review-link"><?= View::e(View::t('upload.review')) ?><?= View::icon('arrow-right') ?></a>
      </div>
    </div>
  </div>
</main>
<?php $scripts = ['/assets/js/exifr.umd.js', '/assets/js/jszip.min.js', '/assets/js/smart-files-20261206m.js', '/assets/js/upload-20261206as.js', '/assets/js/dropbox-20261205q.js']; ?>
