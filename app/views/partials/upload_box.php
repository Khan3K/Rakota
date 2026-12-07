<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var string $uploadTarget */
/** @var string $uploadLabel */
$uploadId = 'up-' . bin2hex(random_bytes(4));
$theSession = $uploadSession ?? $session;
?>
<form method="post" action="/api/folder-upload" enctype="multipart/form-data" class="upload-box" data-upload-form>
  <?= View::csrf($theSession) ?>
  <input type="hidden" name="target" value="<?= View::e($uploadTarget) ?>">
  <label class="upload-drop" for="<?= View::e($uploadId) ?>">
    <?= View::icon('upload', 'lg') ?>
    <span><strong><?= View::e($uploadLabel) ?></strong><br><span class="help">Photos, PDF, slides, Word, Excel, text, ZIP or video · tap to choose or drop files here</span></span>
    <input id="<?= View::e($uploadId) ?>" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.pdf,.docx,.pptx,.xlsx,.txt,.md,.csv,.zip,.mp4,.m4v,.webm,.mov,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.openxmlformats-officedocument.presentationml.presentation,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/plain,text/csv,application/zip,video/*" multiple hidden>
  </label>
  <div class="upload-actions">
    <span class="caption" data-file-count role="status" aria-live="polite">No files selected</span>
    <button class="btn" type="submit" data-upload-button><?= View::icon('upload', 'sm') ?>Upload files</button>
  </div>
</form>
