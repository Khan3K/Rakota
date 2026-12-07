<?php
use Ilmu\Http\View;
$active = 'ai';
require __DIR__ . '/_top.php';
/** @var array $settings */
/** @var bool $enabled */
/** @var bool $hasKey */
/** @var string $textModel */
/** @var string $visionModel */
/** @var array $recent */
/** @var array $fallbackModels */
/** @var bool $paidFallbackEnabled */
/** @var array $paidFallbackModels */
$preset = isset($_GET['preset']);
$textModel = trim((string) $textModel);
$visionModel = trim((string) $visionModel);
$statusClass = $enabled ? 'ready' : ($hasKey ? 'key' : 'off');
$statusText = $enabled ? 'Configured' : ($hasKey ? 'Key saved, AI is off' : 'No key saved');
?>
<div class="row between" style="margin-bottom:18px;align-items:flex-start">
  <div>
    <h1 style="margin-bottom:4px">AI Lab</h1>
    <p class="card-sub" style="max-width:66ch">Upload a file or paste text. Rakota reads it first, then <strong>Big Pickle</strong> explains what it is, finds class schedules, summarises slides and looks at data.</p>
  </div>
  <a class="btn secondary sm" href="/admin/settings"><?= View::icon('settings', 'sm') ?>AI settings</a>
</div>

<?php if ($preset): ?>
  <div class="callout info" style="margin-bottom:16px"><?= View::icon('circle-check') ?><div>OpenCode + Big Pickle is now selected. If you have not added a key yet, open <a href="/admin/settings">AI settings</a> and paste it once.</div></div>
<?php endif; ?>

<section class="card ai-status-card" style="margin-bottom:16px">
  <div class="row between" style="gap:14px;align-items:flex-start">
    <div class="row" style="gap:12px;align-items:flex-start">
      <span class="ai-orb <?= View::e($statusClass) ?>" id="ai-orb" aria-hidden="true"><?= View::icon('scan-text') ?></span>
      <div>
        <div class="row" style="gap:8px;flex-wrap:wrap">
          <strong style="font-size:17px">Big Pickle</strong>
          <span class="badge <?= $enabled ? 'success' : ($hasKey ? 'warning' : '') ?>" id="ai-status-badge"><?= View::e($statusText) ?></span>
        </div>
        <p class="caption" style="margin:3px 0 0">OpenCode · free reasoning model · text documents and slides</p>
        <p class="caption" id="ai-test-result" style="margin:7px 0 0"><?= $enabled ? 'Not tested in this browser yet.' : 'Add the API key in AI settings to switch this on.' ?></p>
      </div>
    </div>
    <button class="btn secondary sm" type="button" id="ai-test-btn"><?= View::icon('shield-check', 'sm') ?>Test AI</button>
  </div>
  <div class="ai-status-facts">
    <span><span class="caption">Text model</span><strong><?= View::e($textModel !== '' ? $textModel : 'not set') ?></strong></span>
    <span><span class="caption">Vision model</span><strong><?= View::e($visionModel !== '' ? $visionModel : 'not set') ?></strong></span>
    <span><span class="caption">Fallback chain</span><strong class="ai-chain-mini"><?php foreach (($fallbackModels ?? []) as $idx => $model): ?><?= $idx > 0 ? ' → ' : '' ?><?= View::e((string) $model) ?><?php endforeach; ?></strong></span>
    <span><span class="caption">Paid backup</span><strong class="ai-chain-mini"><?= !empty($paidFallbackEnabled) ? View::e(implode(' → ', $paidFallbackModels ?? [])) : 'off' ?></strong></span>
    <span><span class="caption">Key</span><strong><?= $hasKey ? 'stored securely' : 'missing' ?></strong></span>
    <span><span class="caption">Provider</span><strong><?= View::e((string) (($settings['ai_base_url'] ?? '') !== '' ? parse_url((string) $settings['ai_base_url'], PHP_URL_HOST) : 'not set')) ?></strong></span>
  </div>
</section>

<?php if (!$enabled): ?>
  <div class="callout warning" style="margin-bottom:16px"><?= View::icon('triangle-alert') ?><div><strong>AI is not ready yet.</strong> Save a key and switch it on in <a href="/admin/settings">AI settings</a>, or use the OpenCode preset there. Local reading still works below.</div></div>
<?php endif; ?>

<section class="card" style="margin-bottom:16px">
  <div class="row between" style="margin-bottom:12px;align-items:flex-start">
    <div><h2 style="font-size:18px;margin-bottom:3px">Analyse a file</h2><p class="caption" style="margin:0">Text, PDF, slides, Word, Excel, CSV or a photo.</p></div>
    <span class="badge info"><?= View::icon('file-text', 'sm') ?>Up to 15 MB</span>
  </div>

  <form id="ai-form" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>">

    <div class="ai-modes" role="radiogroup" aria-label="What to analyse">
      <label class="ai-mode"><input type="radio" name="mode" value="auto" checked><span><strong>Understand automatically</strong><small>What is this? Find course, week, schedule and key points.</small></span></label>
      <label class="ai-mode"><input type="radio" name="mode" value="schedule"><span><strong>Class schedule</strong><small>Pull out day, time, subject, room and code.</small></span></label>
      <label class="ai-mode"><input type="radio" name="mode" value="slides"><span><strong>Slides / PDF</strong><small>Summarise the lecture and list what matters.</small></span></label>
      <label class="ai-mode"><input type="radio" name="mode" value="data"><span><strong>Data &amp; tables</strong><small>Explain columns, rows and visible totals.</small></span></label>
    </div>

    <div class="form-grid ai-input-grid" style="gap:16px;margin-top:16px">
      <div class="field">
        <label for="ai-start">Start from page / slide</label>
        <input class="input" id="ai-start" name="start_page" type="number" min="1" max="200" value="3" inputmode="numeric">
        <span class="help">Default 3 skips cover and agenda pages. Used for PDF and slides.</span>
      </div>
      <div class="field">
        <label for="ai-file">File</label>
        <input id="ai-file" name="file" type="file" hidden accept=".pdf,.pptx,.docx,.xlsx,.csv,.txt,.md,.zip,.jpg,.jpeg,.png,.webp,.heic,.heif,application/pdf,text/plain,text/csv,application/zip,image/*">
        <div class="ai-drop" id="ai-drop" tabindex="0" role="button" aria-label="Choose or drop a file">
          <?= View::icon('upload', 'lg') ?>
          <span><strong>Drop a file here</strong> or <span class="ai-link">choose one</span></span>
          <small>PDF · PPTX · DOCX · XLSX · CSV · TXT · ZIP · photo</small>
        </div>
      </div>
    </div>

    <div class="ai-window-row">
      <span class="caption">Quick read</span>
      <button class="chip" type="button" data-ai-window="first3">First 3 pages</button>
      <button class="chip active" type="button" data-ai-window="from3">From page 3</button>
      <button class="chip" type="button" data-ai-window="all">All pages</button>
      <span class="help" id="ai-window-help">Skips the cover and starts at page 3.</span>
      <input type="hidden" name="max_pages" id="ai-max-pages" value="30">
    </div>

    <div class="ai-file-chip" id="ai-file-chip" hidden>
      <?= View::icon('file-text', 'sm') ?>
      <span class="grow"><strong id="ai-file-name"></strong><small id="ai-file-size"></small></span>
      <button class="btn tertiary sm" type="button" id="ai-file-remove">Remove</button>
    </div>

    <details class="ai-paste">
      <summary>Or paste text instead</summary>
      <textarea class="textarea" id="ai-text" name="text" rows="7" placeholder="Paste timetable text, lecture notes, slide text or a data preview here…"></textarea>
    </details>

    <div class="row between ai-run-row">
      <p class="caption" id="ai-hint" style="margin:0;max-width:52ch">Big Pickle reads text. For a photo, Rakota uses the vision model. The file is read on this server; only the extracted text is sent to the AI.</p>
      <button class="btn" type="submit" id="ai-run"><?= View::icon('scan-text') ?><span>Analyse with Big Pickle</span></button>
    </div>
  </form>
</section>

<section class="card ai-progress" id="ai-progress" hidden aria-live="polite">
  <div class="ai-progress-head">
    <span class="spinner" id="ai-spinner"></span>
    <div class="grow"><strong id="ai-progress-title">Preparing…</strong><p class="caption" id="ai-progress-sub" style="margin:2px 0 0">Reading the file safely.</p></div>
    <span class="ai-pct" id="ai-progress-pct">0%</span>
  </div>
  <div class="progress" style="margin-top:12px"><span id="ai-progress-bar" style="width:0%"></span></div>
  <ol class="ai-steps">
    <li id="ai-step-upload"><span class="dot"></span>Upload the file <em id="ai-upload-note"></em></li>
    <li id="ai-step-read"><span class="dot"></span>Read the pages / slides <em id="ai-read-note"></em></li>
    <li id="ai-step-think"><span class="dot"></span>Big Pickle writes the answer <em id="ai-elapsed"></em></li>
  </ol>
</section>

<div class="card ai-empty" id="ai-empty">
  <?= View::icon('scan-text', 'xl') ?>
  <div><strong>Nothing analysed yet</strong><p class="caption" style="margin:3px 0 0">Choose a file, pick what you need, then press Analyse. You will see each step and exactly what Rakota read.</p></div>
</div>

<div id="ai-result"></div>

<section class="card" style="margin-top:18px">
  <div class="row between" style="margin-bottom:8px"><h2 style="font-size:16px;margin:0">Recent AI runs</h2><span class="caption">Newest first</span></div>
  <?php if (($recent ?? []) === []): ?>
    <p class="caption" style="margin:0">No AI has run yet. The first analysis will appear here.</p>
  <?php else: ?>
    <div style="overflow:auto">
      <table class="data">
        <thead><tr><th>When</th><th>What</th><th>Model</th><th>Time</th><th>Result</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $row): ?>
          <tr>
            <td class="mono"><?= View::e(date('d M H:i', (int) $row['ts'])) ?></td>
            <td><?= View::e((string) $row['kind']) ?></td>
            <td class="mono"><?= View::e((string) $row['model']) ?></td>
            <td class="r"><?= (int) $row['latency_ms'] ?> ms</td>
            <td><?= ((int) $row['ok'] === 1) ? '<span class="badge success">ok</span>' : '<span class="badge danger">' . View::e((string) ($row['error_code'] ?: 'failed')) . '</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/_bottom.php'; ?>
