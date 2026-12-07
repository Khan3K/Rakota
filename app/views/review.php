<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var array $counts */
/** @var array $folders */
/** @var array $photosByFolder */
/** @var array $allPhotos */
/** @var array|null $selected */
/** @var int $pendingVerify */
$total = (int) ($counts['total'] ?? 0);
$reviewCount = (int) ($counts['review'] ?? 0);
$methodIcon = ['time' => 'clock', 'ai' => 'scan-text', 'manual' => 'hand'];
$methodLabel = ['time' => 'review.method.time', 'ai' => 'review.method.ai', 'manual' => 'review.method.manual'];
function photoBadges(array $p): string {
    $out = '';
    $method = $p['method'] ?? 'time';
    $out .= '<span class="tbadge" title="' . View::e(View::t('review.method.' . $method)) . '">' . View::icon($method === 'ai' ? 'scan-text' : ($method === 'manual' ? 'hand' : 'clock'), 'sm') . '</span>';
    return $out;
}
function categoryBadge(array $p): string {
    $cat = (string) ($p['source_kind'] ?? '');
    if (!in_array($cat, ['document', 'screenshot', 'messaging'], true)) {
        return '';
    }
    $labels = ['document' => 'DOC', 'screenshot' => 'SCREEN', 'messaging' => 'CHAT'];
    return '<span class="cat-badge cat-' . $cat . '">' . $labels[$cat] . '</span>';
}

/** Small caption under each thumbnail: when the file was taken, so students can scan a column quickly. */
function tileMeta(array $p): string {
    $taken = (string) ($p['taken_local'] ?? '');
    if ($taken !== '' && ($ts = strtotime($taken)) !== false) {
        $label = date('D H:i', $ts);
    } else {
        $label = 'No time';
    }
    $week = !empty($p['week']) ? '<span class="tm-week">W' . str_pad((string) (int) $p['week'], 2, '0', STR_PAD_LEFT) . '</span>' : '';
    $cat = (string) ($p['source_kind'] ?? '');
    $catLabels = ['document' => 'DOC', 'screenshot' => 'SCREEN', 'messaging' => 'CHAT'];
    $catTag = isset($catLabels[$cat]) ? '<span class="tm-cat cat-' . $cat . '">' . $catLabels[$cat] . '</span>' : '';
    $method = (string) ($p['method'] ?? 'time');
    return '<span class="tile-meta" title="' . View::e(View::t('review.method.' . $method)) . '">' . $week . $catTag . '<span class="tm-time">' . View::e($label) . '</span></span>';
}

function tile(array $p): string {
    $color = ((int) ($p['color_idx'] ?? 0) % 8) + 1;
    $label = $p['subject_name'] ?? ($p['bucket'] === 'personal' ? View::t('review.personal') : ($p['bucket'] === 'documents' ? 'Documents & notes' : View::t('review.needs')));
    $badges = '';
    if (!empty($p['week'])) { $badges .= '<span class="week-badge">W' . str_pad((string) (int) $p['week'], 2, '0', STR_PAD_LEFT) . '</span>'; }
    if ((int) ($p['near_edge'] ?? 0) === 1) { $badges .= '<span class="badge warn" style="position:absolute;left:4px;bottom:6px;height:20px;padding:0 4px;font-size:10px">' . View::icon('triangle-alert', 'sm') . '</span>'; }
    if (!empty($p['dup_group'])) { $badges .= '<span class="badge" style="position:absolute;left:4px;top:32px;height:20px;padding:0 4px;font-size:10px">' . View::icon('copy', 'sm') . '</span>'; }
    // Only flag blur when a score was actually measured (null used to show the icon on every photo).
    if (isset($p['blur_score']) && (float) $p['blur_score'] <= 500) { $badges .= '<span class="badge" style="position:absolute;right:4px;bottom:6px;height:20px;padding:0 4px;font-size:10px">' . View::icon('eye-off', 'sm') . '</span>'; }
    return '<button type="button" class="tile" data-photo-id="' . (int) $p['id'] . '" data-bucket="' . View::e($p['bucket']) . '" data-subject="' . (int) ($p['subject_id'] ?? 0) . '" aria-label="' . View::e($label . ($p['taken_local'] ? ', ' . $p['taken_local'] : '')) . '">'
        . '<img src="/photo/' . (int) $p['id'] . '/thumb" alt="" loading="lazy" decoding="async" width="320" height="240">'
        . '<span class="checkmark">' . View::icon('check', 'sm') . '</span>'
        . '<span class="edge" style="background:var(--c' . $color . ')"></span>'
        . tileMeta($p)
        . photoBadges($p) . $badges . categoryBadge($p)
        . '</button>';
}
?>
<main id="main" class="app-layout" data-review-root>
  <aside class="sidebar" aria-label="<?= View::e(View::t('review.all')) ?>">
    <div class="row" style="padding:0 8px 8px">
      <div><h2 style="margin:0;text-transform:none;letter-spacing:0;font-size:16px;color:var(--text)"><?= View::e(View::t('review.title')) ?></h2><span class="caption"><?= $total ?> photos</span></div>
    </div>
    <a class="folder-item <?= $reviewCount > 0 ? '' : 'active' ?>" href="/review?filter=all">
      <?= View::icon('folder-open') ?><span class="name"><?= View::e(View::t('review.all')) ?></span><span class="count"><?= $total ?></span>
    </a>
    <h2><?= View::e(View::t('review.subjects.time')) ?> / <?= View::e(View::t('review.subjects.ai')) ?></h2>
    <div class="folder-list">
      <?php foreach ($folders as $f): ?>
        <?php if ($f['type'] !== 'subject') continue; ?>
        <a class="folder-item" href="/review?subject=<?= (int) $f['subject_id'] ?>">
          <span class="dot" style="background:var(--c<?= ((int) $f['color_idx'] % 8) + 1 ?>)"></span>
          <span class="name"><?= View::e($f['name']) ?><?php if ($f['code']): ?><small class="code"><?= View::e($f['code']) ?></small><?php endif; ?></span>
          <span class="count"><?= (int) $f['count'] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <h2><?= View::e(View::t('review.personal')) ?> / <?= View::e(View::t('review.needs')) ?></h2>
    <div class="folder-list">
      <?php foreach ($folders as $f): ?>
        <?php if ($f['type'] === 'subject') continue; ?>
        <a class="folder-item" href="/review?bucket=<?= View::e($f['type']) ?>">
          <?= View::icon($f['type'] === 'review' ? 'circle-help' : 'folder') ?><span class="name"><?= View::e($f['name']) ?></span><span class="count"><?= (int) $f['count'] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="divider"></div>
    <button class="btn secondary block sm" type="button" data-review-queue><?= View::icon('circle-help', 'sm') ?><?= View::e(View::t('review.reviewqueue', ['n' => $reviewCount])) ?></button>
    <a class="btn secondary block sm" href="/sorting" style="margin-top:8px"><?= View::icon('list', 'sm') ?>Sorting log<?= !empty($pendingVerify) ? ' · ' . (int) $pendingVerify : '' ?></a>
    <div class="divider"></div>
    <button class="btn danger-outline block sm" type="button" data-open-delete><?= View::icon('trash-2', 'sm') ?><?= View::e(View::t('review.delete')) ?></button>
  </aside>

  <section class="main">
    <div class="row between" style="margin-bottom:10px;align-items:flex-start;flex-wrap:nowrap;gap:8px">
      <div style="min-width:0;flex:1">
        <h1 style="font-size:22px">Check your files</h1>
        <p class="card-sub" style="max-width:62ch">We place each file by class time. Drag anything wrong to the right folder.</p>
      </div>
      <a class="btn secondary sm" href="/export" style="flex:0 0 auto"><?= View::icon('download', 'sm') ?>Export</a>
    </div>

    <div class="tt-steps" aria-label="Steps">
      <span class="tt-step is-done"><b>1</b><span>Photos added</span></span>
      <span class="tt-step is-active"><b>2</b><span>Check folders</span></span>
      <span class="tt-step"><b>3</b><span>Export</span></span>
    </div>

    <div class="callout warn" id="dbx-reconnect-callout" hidden style="margin-bottom:12px">
      <?= View::icon('triangle-alert') ?>
      <div class="grow">
        <strong>Reconnect Dropbox to finish syncing.</strong>
        <p class="caption" style="margin:3px 0 0">Dropbox has not granted write access yet. Your files are safe in Rakota.</p>
      </div>
      <a class="btn sm" href="/dropbox/auth">Reconnect Dropbox</a>
    </div>

    <div class="row between" style="margin-bottom:12px;gap:8px;align-items:flex-start">
      <form method="get" action="/review" class="row" style="gap:6px">
        <label class="sr-only" for="photo-search">Search photo text</label>
        <input class="input" id="photo-search" name="q" value="<?= View::e($search ?? '') ?>" placeholder="Search text inside photos" style="width:240px;height:38px">
        <button class="btn secondary sm" type="submit"><?= View::icon('file-text', 'sm') ?>Search</button>
      </form>
      <details class="menu more-tools">
        <summary class="btn secondary sm"><?= View::icon('settings', 'sm') ?>More tools</summary>
        <div class="menu-panel more-tools-panel">
          <?php if (!empty($aiConfigured) && $reviewCount > 0): ?>
            <button class="btn secondary sm" type="button" data-run-ai><?= View::icon('scan-text', 'sm') ?>Read uncertain photos</button>
          <?php elseif ($reviewCount > 0): ?>
            <span class="badge" style="margin:4px 0"><?= View::icon('scan-text', 'sm') ?>Rakota reading is off</span>
          <?php endif; ?>
          <button class="btn secondary sm" type="button" data-undo><?= View::icon('undo-2', 'sm') ?><?= View::e(View::t('nav.undo')) ?></button>
          <button class="btn secondary sm" type="button" data-redo><?= View::icon('redo-2', 'sm') ?><?= View::e(View::t('nav.redo')) ?></button>
          <button class="btn secondary sm" type="button" data-sync-dropbox><?= View::icon('folder', 'sm') ?>Sync to Dropbox</button>
          <a class="btn secondary sm" href="/sorting"><?= View::icon('list', 'sm') ?>Why files were sorted</a>
        </div>
      </details>
    </div>

    <?php if (!empty($clockShift)): ?>
      <div class="callout warn" style="margin-bottom:12px" data-clock-banner>
        <?= View::icon('clock') ?>
        <div class="grow"><?= View::e(View::t('review.clock.banner', ['hours' => $clockShift['shift']])) ?></div>
        <div class="btn-row">
          <button class="btn secondary sm" type="button" data-clock-apply="<?= (int) $clockShift['shift'] ?>"><?= View::e(View::t('review.clock.apply')) ?></button>
          <button class="btn tertiary sm" type="button" data-clock-dismiss><?= View::e(View::t('review.clock.dismiss')) ?></button>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($pendingVerify)): ?>
      <div class="callout info" style="margin-bottom:12px">
        <?= View::icon('circle-help') ?>
        <div class="grow"><strong><?= (int) $pendingVerify ?> file<?= (int) $pendingVerify === 1 ? '' : 's' ?> auto-sorted with low confidence.</strong> Check why, then confirm or move them.</div>
        <a class="btn secondary sm" href="/sorting">Open sorting log</a>
      </div>
    <?php endif; ?>

    <div class="stats-row" role="group" aria-label="Photo totals">
      <button class="stat-chip" type="button" data-filter="time"><span class="dot" style="background:var(--c1)"></span><?= View::e(View::t('review.subjects.time')) ?><span class="n"><?= (int) ($counts['subject_time'] ?? 0) ?></span></button>
      <button class="stat-chip" type="button" data-filter="ai"><span class="dot" style="background:var(--c2)"></span><?= View::e(View::t('review.subjects.ai')) ?><span class="n"><?= (int) ($counts['subject_ai'] ?? 0) ?></span></button>
      <button class="stat-chip" type="button" data-filter="personal"><span class="dot" style="background:var(--c8)"></span><?= View::e(View::t('review.personal')) ?><span class="n"><?= (int) ($counts['personal'] ?? 0) ?></span></button>
      <button class="stat-chip" type="button" data-filter="review"><span class="dot" style="background:var(--warning)"></span><?= View::e(View::t('review.needs')) ?><span class="n"><?= (int) ($counts['review'] ?? 0) ?></span></button>
    </div>

    <div class="mobile-folders" aria-label="<?= View::e(View::t('review.all')) ?>">
      <?php foreach ($folders as $f): ?>
        <?php if ($f['type'] === 'review') continue; $fid = 'folder-' . preg_replace('/[^a-z0-9-]/', '-', strtolower($f['key'])); ?>
        <button class="chip" type="button" data-scroll-folder="<?= View::e($fid) ?>">
          <?php if ($f['type'] === 'subject'): ?><span class="dot" style="background:var(--c<?= ((int) $f['color_idx'] % 8) + 1 ?>)"></span><?php else: ?><?= View::icon('folder', 'sm') ?><?php endif; ?>
          <?= View::e($f['name']) ?><span class="count"><?= (int) $f['count'] ?></span>
        </button>
      <?php endforeach; ?>
    </div>

    <div class="row between" style="margin-bottom:8px">
      <div class="row" style="gap:6px">
        <span class="tag"><?= View::e(View::t('review.board')) ?></span>
        <button class="btn secondary sm" type="button" data-select-mode><?= View::icon('check', 'sm') ?><?= View::e(View::t('review.select')) ?></button>
      </div>
      <span class="caption" data-selection-count hidden></span>
    </div>
    <div class="shortcut-hint" aria-hidden="true">
      <span><kbd>←</kbd><kbd>→</kbd> browse photos</span>
      <span><kbd>E</kbd> edit</span>
      <span><kbd>R</kbd> read text</span>
      <span><kbd>Z</kbd> undo</span>
    </div>

    <div class="board" data-board tabindex="0" role="region" aria-label="Photo folders">
      <?php foreach ($folders as $f): ?>
        <?php $key = $f['key']; $list = $photosByFolder[$key] ?? []; ?>
        <?php $fid = 'folder-' . preg_replace('/[^a-z0-9-]/', '-', strtolower($key)); ?>
        <div class="column" id="<?= View::e($fid) ?>" data-folder-key="<?= View::e($key) ?>" data-bucket="<?= View::e($f['type']) ?>" data-subject-id="<?= (int) ($f['subject_id'] ?? 0) ?>">
          <div class="column-head">
            <?php if ($f['type'] === 'subject'): ?><span class="dot" style="background:var(--c<?= ((int) $f['color_idx'] % 8) + 1 ?>)"></span><?php else: ?><?= View::icon($f['type'] === 'review' ? 'circle-help' : 'folder', 'sm') ?><?php endif; ?>
            <span><?= View::e($f['name']) ?></span><span class="count"><?= count($list) ?></span>
          </div>
          <div class="tiles" data-drop="<?= View::e($key) ?>">
            <?php foreach ($list as $p): ?><?= tile($p) ?><?php endforeach; ?>
            <?php if ($list === []): ?><p class="caption" style="padding:8px"><?= View::e(View::t('review.no.photos')) ?></p><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="action-bar" data-action-bar>
      <div class="inner">
        <div class="row" style="gap:8px">
          <a class="secondary" href="/upload"><?= View::e(View::t('nav.back')) ?></a>
          <span class="caption" data-selected-label hidden></span>
        </div>
        <div class="btn-row">
          <button class="btn secondary" type="button" data-move-selected hidden><?= View::icon('folder-input') ?><?= View::e(View::t('review.move.to')) ?></button>
          <button class="btn" type="button" data-looks-good><?= View::icon('check') ?><?= View::e(View::t('review.looks.good')) ?></button>
        </div>
      </div>
    </div>
  </section>

  <aside class="inspector" data-inspector aria-label="<?= View::e(View::t('review.why')) ?>">
    <h2><?= View::e(View::t('review.why')) ?></h2>
    <div data-inspector-empty class="empty">
      <?= View::icon('image-plus', 'lg') ?>
      <h3><?= View::e(View::t('review.select')) ?></h3>
      <p><?= View::e(View::t('review.empty.help')) ?></p>
    </div>
    <div data-inspector-body hidden>
      <img class="photo" data-inspector-img alt="">
      <div class="row" style="margin-top:10px;gap:6px" data-inspector-badges></div>
      <div class="meta">
        <div><div class="k"><?= View::e(View::t('review.subject')) ?></div><div data-inspector-subject></div></div>
        <div><div class="k"><?= View::e(View::t('review.taken')) ?></div><div class="num" data-inspector-taken></div></div>
        <div><div class="k"><?= View::e(View::t('review.confidence')) ?></div><div data-inspector-confidence></div></div>
        <div><div class="k"><?= View::e(View::t('review.why')) ?></div><ul class="reasons" data-inspector-reasons></ul></div>
        <div data-inspector-evidence-wrap hidden><div class="k"><?= View::e(View::t('review.evidence')) ?></div><div class="callout info" style="margin-top:4px" data-inspector-evidence></div></div>
        <div data-inspector-suggestions hidden><div class="k">Suggestions</div><div class="btn-row" style="margin-top:4px"></div></div>
      </div>
      <div class="field" style="margin-top:14px">
        <label for="move-select"><?= View::e(View::t('review.move.to')) ?></label>
        <select class="select" id="move-select" data-move-select>
          <option value=""><?= View::e(View::t('review.move.to')) ?></option>
          <?php foreach ($folders as $f): ?>
            <option value="<?= View::e($f['key']) ?>"><?= View::e($f['name']) ?><?= $f['code'] ? ' (' . View::e($f['code']) . ')' : '' ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="btn-row" style="margin-top:10px">
        <button class="btn secondary sm" type="button" data-inspector-move disabled><?= View::icon('folder-input', 'sm') ?><?= View::e(View::t('review.move')) ?></button>
        <button class="btn tertiary sm" type="button" data-undo><?= View::icon('undo-2', 'sm') ?><?= View::e(View::t('nav.undo')) ?></button>
      </div>
      <div class="btn-row" style="margin-top:8px">
        <button class="btn secondary sm" type="button" data-edit-photo><?= View::icon('pencil', 'sm') ?>Edit photo</button>
        <button class="btn secondary sm" type="button" data-ocr-photo><?= View::icon('scan-text', 'sm') ?>Read text</button>
      </div>
      <div class="btn-row" style="margin-top:8px">
        <a class="btn tertiary sm" id="inspector-download" href="#" download><?= View::icon('download', 'sm') ?>Download</a>
        <button class="btn tertiary sm" type="button" data-photo-info><?= View::icon('circle-help', 'sm') ?>Info</button>
        <button class="btn danger-outline sm" type="button" data-delete-photo><?= View::icon('trash-2', 'sm') ?>Delete</button>
      </div>
    </div>
  </aside>
</main>

<div class="scrim" id="scrim"></div>
<div class="sheet" id="photo-sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-title">
  <div class="sheet-handle" aria-hidden="true"></div>
  <div class="sheet-head"><h2 id="sheet-title"><?= View::e(View::t('review.why')) ?></h2><button class="icon-btn sheet-close" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <img data-sheet-img alt="" style="width:100%;max-height:45dvh;object-fit:contain;background:var(--surface-2);border-radius:8px">
    <div class="row" style="margin-top:10px;gap:6px" data-sheet-badges></div>
    <div class="meta stack" style="margin-top:12px">
      <div><div class="k"><?= View::e(View::t('review.subject')) ?></div><div data-sheet-subject></div></div>
      <div><div class="k"><?= View::e(View::t('review.taken')) ?></div><div class="num" data-sheet-taken></div></div>
      <div><div class="k"><?= View::e(View::t('review.why')) ?></div><ul class="reasons" data-sheet-reasons></ul></div>
      <div data-sheet-evidence-wrap hidden><div class="k"><?= View::e(View::t('review.evidence')) ?></div><div class="callout info" style="margin-top:4px" data-sheet-evidence></div></div>
      <div data-sheet-suggestions hidden><div class="k">Suggestions</div><div class="btn-row" style="margin-top:4px"></div></div>
    </div>
    <div class="field" style="margin-top:14px">
      <label for="sheet-move"><?= View::e(View::t('review.move.to')) ?></label>
      <select class="select" id="sheet-move" data-sheet-move-select>
        <option value=""><?= View::e(View::t('review.move.to')) ?></option>
        <?php foreach ($folders as $f): ?><option value="<?= View::e($f['key']) ?>"><?= View::e($f['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="btn-row" style="margin-top:12px">
      <button class="btn" type="button" data-sheet-move disabled><?= View::icon('folder-input') ?><?= View::e(View::t('review.move')) ?></button>
      <button class="btn secondary" type="button" data-undo><?= View::icon('undo-2') ?><?= View::e(View::t('nav.undo')) ?></button>
    </div>
    <div class="btn-row" style="margin-top:8px">
      <button class="btn secondary sm" type="button" data-edit-photo><?= View::icon('pencil', 'sm') ?>Edit photo</button>
      <button class="btn secondary sm" type="button" data-ocr-photo><?= View::icon('scan-text', 'sm') ?>Read text</button>
    </div>
  </div>
</div>

<div class="dialog" id="looks-dialog" role="dialog" aria-modal="true" aria-labelledby="looks-title">
  <div class="sheet-head"><h2 id="looks-title"><?= View::e(View::t('review.confirm.title')) ?></h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <p><?= View::e(View::t('review.confirm.body', ['n' => $reviewCount])) ?></p>
    <p class="card-sub" style="margin-top:8px"><?= View::e(View::t('review.confirm.none')) ?></p>
    <div class="btn-row" style="margin-top:16px">
      <button class="btn" type="button" data-confirm-looks><?= View::e(View::t('review.looks.good')) ?></button>
      <button class="btn secondary" type="button" data-close><?= View::e(View::t('nav.cancel')) ?></button>
    </div>
  </div>
</div>

<div class="dialog" id="delete-dialog" role="dialog" aria-modal="true" aria-labelledby="delete-title">
  <div class="sheet-head"><h2 id="delete-title"><?= View::e(View::t('review.delete')) ?></h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <p><?= View::e(View::t('review.delete.confirm')) ?></p>
    <div class="btn-row" style="margin-top:16px">
      <button class="btn danger" type="button" data-confirm-delete><?= View::icon('trash-2') ?><?= View::e(View::t('review.delete')) ?></button>
      <button class="btn secondary" type="button" data-close><?= View::e(View::t('nav.cancel')) ?></button>
    </div>
  </div>
</div>

<script type="application/json" id="ui-labels"><?= json_encode([
    'personal' => View::t('review.personal'),
    'needs' => View::t('review.needs'),
    'documents' => 'Documents & notes',
    'move' => View::t('review.move.to'),
    'cancel' => View::t('nav.cancel'),
    'moved' => View::t('review.move.success'),
    'undone' => View::t('review.undo.success'),
    'redone' => View::t('review.redo.success'),
    'confirmNil' => View::t('review.delete.confirm'),
    'clockApplied' => View::t('review.clock.applied'),
    'suggestionNeighbour' => View::t('review.suggestion.neighbour', ['name' => '{name}']),
    'suggestionHint' => View::t('review.suggestion.hint', ['name' => '{name}']),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script type="application/json" id="photo-data"><?= json_encode(array_map(function ($p) {
    return [
        'id' => (int) $p['id'],
        'thumb' => '/photo/' . (int) $p['id'] . '/thumb',
        'full' => '/photo/' . (int) $p['id'] . '/full',
        'bucket' => $p['bucket'],
        'subject_id' => $p['subject_id'] !== null ? (int) $p['subject_id'] : null,
        'subject_name' => $p['subject_name'] ?? '',
        'subject_code' => $p['subject_code'] ?? '',
        'color_idx' => (int) ($p['color_idx'] ?? 0),
        'method' => $p['method'],
        'confidence' => $p['confidence'] !== null ? (float) $p['confidence'] : null,
        'reasons' => json_decode((string) $p['reasons_json'], true) ?: [],
        'evidence' => $p['evidence'] ?? '',
        'taken_local' => $p['taken_local'] ?? '',
        'time_trust' => $p['time_trust'],
        'near_edge' => (int) $p['near_edge'] === 1,
        'source_kind' => $p['source_kind'],
        'suggestions' => $p['suggestions'] ?? [],
        'blur_score' => $p['blur_score'] ?? null,
        'dup_group' => $p['dup_group'] ?? null,
    ];
}, $allPhotos), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php $scripts = ['/assets/js/smart-files.js', '/assets/js/review-20261206aa.js', '/assets/js/photo-viewer-20261205x.js', '/assets/js/photo-editor.js', '/assets/js/photo-ocr.js']; ?>
