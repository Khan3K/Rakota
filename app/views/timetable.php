<?php
use Ilmu\Http\View;
use Ilmu\Domain\Sort\TimeUtil;
/** @var array $session */
/** @var array $slots */
/** @var array $subjects */
/** @var array $overrides */
/** @var array $errors */
/** @var array $warnings */
/** @var string|null $pastedText */
/** @var array $aiChain */
/** @var array $aiAttempts */
$aiAttempts = $aiAttempts ?? [];
$aiFailed = false;
foreach ($aiAttempts as $attempt) {
    if (empty($attempt['ok'])) { $aiFailed = true; }
}
if (!$aiFailed) {
    foreach (($warnings ?? []) as $warning) {
        if (stripos((string) $warning, 'free limit') !== false || stripos((string) $warning, 'AI reader could not') !== false) {
            $aiFailed = true;
        }
    }
}
/** @var bool $savedNow */
$days = [1 => 'days.mon', 2 => 'days.tue', 3 => 'days.wed', 4 => 'days.thu', 5 => 'days.fri', 6 => 'days.sat', 7 => 'days.sun'];
if (($slots ?? []) === []) {
    $slots = [['uid' => 'slot-new', 'name' => '', 'code' => '', 'weekday' => 1, 'start' => '09:00', 'end' => '10:00', 'type' => 'lecture', 'room' => '']];
}
$namedSlots = array_values(array_filter($slots, fn ($slot) => trim((string) ($slot['name'] ?? '')) !== ''));
$classCount = count($namedSlots);

// Lay out a real time grid: hour labels, proportional duration blocks and
// side-by-side lanes when two classes overlap.
$gridStart = 8 * 60;
$gridEnd = 20 * 60;
$minutesSeen = [];
foreach ($namedSlots as $s0) {
    $st = TimeUtil::minutes((string) ($s0['start'] ?? '09:00')) ?? 540;
    $en = TimeUtil::minutes((string) ($s0['end'] ?? '10:00')) ?? ($st + 60);
    if ($en <= $st) $en = $st + 60;
    $minutesSeen[] = [$st, $en];
}
if ($minutesSeen !== []) {
    $minStart = min(array_column($minutesSeen, 0));
    $maxEnd = max(array_column($minutesSeen, 1));
    $gridStart = max(0, (int) (floor($minStart / 60) * 60) - 60);
    $gridEnd = min(24 * 60, (int) (ceil($maxEnd / 60) * 60) + 60);
    if ($gridEnd - $gridStart < 8 * 60) {
        $gridEnd = min(24 * 60, $gridStart + 8 * 60);
    }
}
$gridHeight = max(300, $gridEnd - $gridStart);
$dayCards = [];
foreach ($days as $wd => $label) {
    $cards = [];
    foreach ($namedSlots as $s0) {
        if ((int) ($s0['weekday'] ?? 0) !== (int) $wd) continue;
        $st = TimeUtil::minutes((string) ($s0['start'] ?? '09:00')) ?? 540;
        $en = TimeUtil::minutes((string) ($s0['end'] ?? '10:00')) ?? ($st + 60);
        if ($en <= $st) $en = $st + 60;
        $visibleStart = max($gridStart, $st);
        $visibleEnd = min($gridEnd, $en);
        if ($visibleEnd <= $visibleStart) continue;
        $s0['_start_min'] = $st;
        $s0['_end_min'] = $en;
        $s0['_top'] = $visibleStart - $gridStart;
        $s0['_height'] = max(24, $visibleEnd - $visibleStart);
        $s0['_duration'] = $en - $st;
        $cards[] = $s0;
    }
    usort($cards, fn ($a, $b) => [$a['_start_min'], $a['_end_min']] <=> [$b['_start_min'], $b['_end_min']]);
    // Split overlapping classes into lanes so both stay readable.
    $clusters = [];
    $current = [];
    $clusterEnd = -1;
    foreach ($cards as $c) {
        if ($current !== [] && $c['_start_min'] >= $clusterEnd) {
            $clusters[] = $current;
            $current = [];
            $clusterEnd = -1;
        }
        $current[] = $c;
        $clusterEnd = max($clusterEnd, $c['_end_min']);
    }
    if ($current !== []) $clusters[] = $current;
    $laid = [];
    foreach ($clusters as $cluster) {
        $laneEnds = [];
        foreach ($cluster as $i => $c) {
            $lane = -1;
            foreach ($laneEnds as $li => $laneEnd) {
                if ($laneEnd <= $c['_start_min']) { $lane = $li; break; }
            }
            if ($lane < 0) { $lane = count($laneEnds); $laneEnds[] = $c['_end_min']; }
            else { $laneEnds[$lane] = $c['_end_min']; }
            $cluster[$i]['_lane'] = $lane;
        }
        $lanes = max(1, count($laneEnds));
        foreach ($cluster as $c) {
            $c['_lanes'] = $lanes;
            $c['_left'] = $lanes > 1 ? ($c['_lane'] / $lanes) * 100 : 0;
            $c['_width'] = 100 / $lanes;
            $laid[] = $c;
        }
    }
    $dayCards[$wd] = $laid;
}
?>
<main id="main" class="page page-medium">
  <div class="row between" style="align-items:flex-start;margin-bottom:16px">
    <div>
      <a class="btn tertiary" href="/semester"><?= View::icon('arrow-left', 'sm') ?><?= View::e(View::t('semester.folders')) ?></a>
      <h1 style="margin-top:6px"><?= View::e(View::t('timetable.title')) ?></h1>
      <p class="card-sub" style="max-width:62ch">Add your weekly classes once. Every photo you take during a class is filed into that subject automatically.</p>
      <div class="btn-row" style="margin-top:10px">
        <button class="btn" type="button" data-open-timetable-file><?= View::icon('scan-text') ?>Import timetable photo or PDF</button>
      </div>
    </div>
  </div>

  <?php if (($errors ?? []) !== []): ?>
    <div class="callout danger" role="alert" style="margin-bottom:16px">
      <?= View::icon('triangle-alert') ?>
      <div><strong><?= View::e(View::t('error.title')) ?></strong><ul style="margin:6px 0 0 18px;padding:0"><?php foreach ($errors as $er): ?><li><?= View::e($er) ?></li><?php endforeach; ?></ul></div>
    </div>
  <?php endif; ?>
  <?php if (($warnings ?? []) !== []): ?>
    <div class="callout warn" style="margin-bottom:16px">
      <?= View::icon('triangle-alert') ?>
      <div><strong><?= View::e(View::t('timetable.warnings')) ?></strong><ul style="margin:6px 0 0 18px;padding:0"><?php foreach ($warnings as $w): ?><li><?= View::e($w) ?></li><?php endforeach; ?></ul></div>
    </div>
  <?php endif; ?>

  <?php if (!empty($pastedText) && !empty($aiEnabled) && $aiFailed): ?>
    <div class="ai-retry" id="tt-ai-retry" data-enabled="1">
      <div class="row between" style="gap:8px;align-items:center"><strong>Try the next AI route</strong><span class="badge warn">AI unavailable</span></div>
      <p class="caption" style="margin:5px 0 8px">Rakota tried every free model, then kept your text with the local reader. You can retry in a moment.</p>
      <?php if ($aiAttempts !== []): ?>
        <ul class="ai-attempts">
          <?php foreach ($aiAttempts as $attempt): ?>
            <li class="<?= !empty($attempt['ok']) ? 'ok' : 'fail' ?>"><span><?= View::e((string) ($attempt['model'] ?? 'AI')) ?></span><?php if (!empty($attempt['paid'])): ?><i class="paid-tag">paid</i><?php endif; ?><em><?= View::e(!empty($attempt['ok']) ? 'worked' : (string) ($attempt['code'] ?? 'failed')) ?></em></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <button class="btn secondary sm" type="button" id="tt-ai-retry-btn"><?= View::icon('undo-2', 'sm') ?>Retry AI in <b id="tt-ai-count">8</b>s</button>
    </div>
  <?php endif; ?>

    <section class="card">
      <div class="card-head">
        <div><h2><?= View::icon('calendar-days', 'sm') ?> Your week</h2><p class="card-sub">Drag a class to another day or time. Tap it to edit. Overlapping classes sit side by side.</p></div>
        <span class="badge"><?= (int) $classCount ?> <?= $classCount === 1 ? 'class' : 'classes' ?></span>
      </div>
      <?php if ($namedSlots !== []): ?>
        <p class="caption tt-scroll-hint"><?= View::icon('arrow-right', 'sm') ?>Swipe sideways to see the rest of the week.</p>
        <div class="tt-wrap" tabindex="0" role="region" aria-label="Weekly timetable">
          <div class="tt-sched" data-grid-start="<?= (int) $gridStart ?>" data-grid-end="<?= (int) $gridEnd ?>">
            <div class="tt-head">
              <div class="tt-time-head" aria-hidden="true"></div>
              <?php foreach ($days as $wd => $label): ?>
                <div class="tt-day-head <?= (int) date('N') === $wd ? 'today' : '' ?>"><?= View::e(View::t($label)) ?></div>
              <?php endforeach; ?>
            </div>
            <div class="tt-body" style="--tt-h:<?= (int) $gridHeight ?>px">
              <div class="tt-time-col" aria-hidden="true">
                <?php for ($minute = $gridStart; $minute <= $gridEnd; $minute += 60): ?>
                  <span class="tt-hour" style="top:<?= (int) ($minute - $gridStart) ?>px"><?= View::e(TimeUtil::hhmm($minute)) ?></span>
                <?php endfor; ?>
              </div>
              <?php foreach ($days as $wd => $label): ?>
                <div class="tt-day" data-day="<?= (int) $wd ?>" aria-label="<?= View::e(View::t($label)) ?>">
                  <?php foreach ($dayCards[$wd] as $s0): ?>
                    <span class="slot tt-block" draggable="true" role="button" tabindex="0" title="Drag to another day or time, or tap to edit"
                      data-grid-slot data-uid="<?= View::e($s0['uid'] ?? 'slot-tmp') ?>" data-name="<?= View::e($s0['name']) ?>" data-code="<?= View::e($s0['code']) ?>"
                      data-weekday="<?= (int) $wd ?>" data-start="<?= View::e($s0['start']) ?>" data-end="<?= View::e($s0['end']) ?>" data-room="<?= View::e($s0['room'] ?? '') ?>"
                      style="top:<?= (int) $s0['_top'] ?>px;height:<?= (int) $s0['_height'] ?>px;left:calc(<?= round($s0['_left'], 3) ?>% + 2px);width:calc(<?= round($s0['_width'], 3) ?>% - 4px);border-left-color:var(--c<?= (($s0['color_idx'] ?? 0) % 8) + 1 ?>)">
                      <b><?= View::e($s0['name']) ?></b>
                      <span class="slot-time"><?= View::e($s0['start']) ?>–<?= View::e($s0['end']) ?><?= $s0['room'] ? ' · ' . View::e($s0['room']) : '' ?></span>
                      <span class="tt-dur"><?= (int) round($s0['_duration'] / 60 * 10) / 10 ?>h</span>
                      <?= View::icon('grip-vertical', 'sm') ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <div class="row" style="justify-content:flex-end;gap:10px;margin-top:10px;align-items:center">
          <span class="caption" style="margin-right:auto">Changes are kept only after you press Save.</span>
          <button class="btn" type="submit" form="timetable-form"><?= View::icon('check') ?>Save timetable</button>
        </div>
      <?php else: ?>
        <div class="tt-empty">
          <?= View::icon('calendar-days', 'lg') ?>
          <strong>No classes yet</strong>
          <span>Add your first class, or use the photo/PDF/paste options above. Your week will appear here.</span>
          <button class="btn" type="button" data-open-classes><?= View::icon('plus', 'sm') ?>Add your first class</button>
        </div>
      <?php endif; ?>
    </section>


  <section class="card" style="margin-bottom:16px">
    <div class="card-head">
      <div><h2><?= View::icon('calendar-days', 'sm') ?> 1. Semester dates</h2><p class="card-sub">When the semester starts and ends. Used for week numbers in exports.</p></div>
    </div>
    <div class="form-grid" style="grid-template-columns:1fr 1fr">
      <div class="field">
        <label for="semester_start"><?= View::e(View::t('timetable.start')) ?></label>
        <input class="input" type="date" id="semester_start" name="semester_start" form="timetable-form" value="<?= View::e($session['semester_start'] ?? '') ?>" required>
      </div>
      <div class="field">
        <label for="semester_end"><?= View::e(View::t('timetable.end')) ?></label>
        <input class="input" type="date" id="semester_end" name="semester_end" form="timetable-form" value="<?= View::e($session['semester_end'] ?? '') ?>" required>
      </div>
    </div>
  </section>

  <section class="card" id="tt-import" style="margin-bottom:16px">
    <div class="card-head">
      <div><h2><?= View::icon('plus', 'sm') ?> 2. Add your classes</h2><p class="card-sub">Photo, screenshot, PDF, weekly grid, list or portal calendar. You can mix methods.</p></div>
    </div>
    <div class="tt-methods">
      <form method="post" action="/api/timetable/import" enctype="multipart/form-data" class="tt-method" id="tt-import-form" data-no-page-loader data-ai-enabled="<?= !empty($aiEnabled) ? '1' : '0' ?>">
        <?= View::csrf($session) ?>
        <h3><?= View::icon('scan-text', 'sm') ?> Photo or PDF</h3>
        <p>We read the file with the server AI reader. You check everything before saving.</p>
        <p class="caption"><span class="badge <?= !empty($aiEnabled) ? 'success' : '' ?>"><?= View::icon('scan-text', 'sm') ?><?= !empty($aiEnabled) ? 'AI reader on' : 'AI reader off' ?></span> OpenCode API · class schedule reader</p>
        <div class="row tt-file-row" style="gap:8px;align-items:center">
          <label class="btn secondary sm" for="tt-file"><?= View::icon('image-plus', 'sm') ?>Choose file</label>
          <img class="tt-file-thumb" id="tt-file-thumb" alt="" hidden>
          <span class="tt-file-info">
            <span class="caption" id="tt-file-name" role="status" aria-live="polite">No file chosen</span>
            <span class="help" id="tt-file-meta" hidden></span>
          </span>
          <button class="btn tertiary sm" type="button" id="tt-file-clear" hidden>Remove</button>
        </div>
        <input id="tt-file" type="file" name="timetable" accept="image/png,image/jpeg,image/webp,image/heic,application/pdf" hidden>
        <button class="btn" type="submit"><?= View::icon('scan-text', 'sm') ?><?= View::e(View::t('timetable.import.cta')) ?></button>
        <p class="help" id="tt-ocr-status" role="status" aria-live="polite" hidden></p>
      </form>

      <div class="tt-method">
        <h3><?= View::icon('file-text', 'sm') ?>Paste timetable text</h3>
        <p>One class per line, for example: <span class="mono">Mon 09:00-11:00 Data Structures CSC2103</span></p>
        <form method="post" action="/api/timetable/import" class="stack" data-no-page-loader style="gap:8px" id="tt-paste-form">
          <?= View::csrf($session) ?>
          <textarea class="textarea" id="tt-paste-text" name="pasted_text" rows="5" placeholder="Mon 09:00-11:00 Data Structures CSC2103&#10;Wed 10:00-12:00 Software Engineering CSC2401"><?= View::e($pastedText ?? '') ?></textarea>
          <div class="btn-row" style="flex-wrap:wrap">
            <button class="btn secondary" type="submit"><?= View::icon('file-text', 'sm') ?>Read pasted text</button>
            <?php if (!empty($aiEnabled)): ?><button class="btn" type="submit" name="engine" value="ai"><?= View::icon('scan-text', 'sm') ?>Read with AI</button><?php endif; ?>
          </div>

        </form>
      </div>

      <div class="tt-method">
        <h3><?= View::icon('plus', 'sm') ?> Add by hand</h3>
        <p>Just course, day and time. Room is optional.</p>
        <button class="btn secondary" type="button" data-open-classes><?= View::icon('plus', 'sm') ?>Add a class</button>
      </div>
    </div>

    <details class="tt-more-formats">
      <summary>More formats: import an .ics calendar</summary>
      <form method="post" action="/api/timetable/ics" enctype="multipart/form-data" class="stack" data-no-page-loader style="gap:8px;margin-top:10px">
        <?= View::csrf($session) ?>
        <input class="sr-only" id="tt-ics-file" type="file" name="ics" accept=".ics,text/calendar" required>
        <div class="tt-file-row">
          <label class="btn secondary sm" for="tt-ics-file" style="cursor:pointer"><?= View::icon('calendar-days', 'sm') ?>Choose .ics</label>
          <span class="tt-file-info"><span class="caption" id="tt-ics-name" role="status" aria-live="polite"></span></span>
        </div>
        <span class="help">Weekly events become class slots. One-off events use their weekday.</span>
        <button class="btn secondary sm" type="submit"><?= View::icon('calendar-days', 'sm') ?>Import .ics</button>
      </form>
    </details>
  </section>

  <form method="post" action="/api/timetable" class="stack" id="timetable-form">
    <?= View::csrf($session) ?>

    <details class="card" id="classes" <?= $classCount === 0 ? 'open' : '' ?>>
      <summary class="details-summary">
        <div><h2><?= View::e(View::t('timetable.classes')) ?></h2><p class="card-sub">Edit the full list. Most people only use the week above.</p></div>
        <span class="badge"><?= (int) $classCount ?> <?= $classCount === 1 ? 'class' : 'classes' ?></span>
      </summary>
      <div class="stack" id="slot-list" style="gap:8px;margin-top:12px">
        <button class="btn secondary sm" type="button" id="add-slot" style="align-self:flex-start"><?= View::icon('plus', 'sm') ?><?= View::e(View::t('timetable.add.class')) ?></button>
        <?php foreach ($slots as $s): ?>
          <div class="slot-row">
            <div class="field"><label><?= View::e(View::t('timetable.subject')) ?></label><input class="input" name="subject_name[]" aria-label="Subject" value="<?= View::e($s['name']) ?>" placeholder="<?= View::e(View::t('timetable.subject.name')) ?>" required></div>
            <div class="field"><label><?= View::e(View::t('timetable.code')) ?></label><input class="input" name="subject_code[]" aria-label="Course code" value="<?= View::e($s['code']) ?>" placeholder="<?= View::e(View::t('timetable.subject.code')) ?>"></div>
            <div class="field"><label><?= View::e(View::t('timetable.day')) ?></label><select class="select" name="weekday[]" aria-label="Day"><?php foreach ($days as $wd => $label): ?><option value="<?= $wd ?>" <?= (int) $s['weekday'] === $wd ? 'selected' : '' ?>><?= View::e(View::t($label)) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label><?= View::e(View::t('timetable.start.time')) ?></label><input class="input" type="time" name="start[]" aria-label="Start time" value="<?= View::e($s['start']) ?>" required></div>
            <div class="field"><label><?= View::e(View::t('timetable.end.time')) ?></label><input class="input" type="time" name="end[]" aria-label="End time" value="<?= View::e($s['end']) ?>" required></div>
            <div class="field"><label><?= View::e(View::t('timetable.room')) ?></label><input class="input" name="room[]" aria-label="Room" value="<?= View::e($s['room'] ?? '') ?>" placeholder="<?= View::e(View::t('timetable.room.placeholder')) ?>"></div>
            <button class="remove" type="button" data-remove-slot aria-label="<?= View::e(View::t('timetable.remove')) ?>"><?= View::icon('x', 'sm') ?></button>
            <input type="hidden" name="slot_uid[]" value="<?= View::e($s['uid'] ?? 'slot-tmp') ?>">
            <input type="hidden" name="type[]" value="<?= View::e($s['type'] ?? 'lecture') ?>">
          </div>
        <?php endforeach; ?>
      </div>
      <div class="row" style="justify-content:flex-end;margin-top:10px">
        <button class="btn" type="submit"><?= View::icon('check') ?>Save timetable</button>
      </div>
    </details>

    <details class="card">
      <summary class="details-summary"><div><h2>Advanced options</h2><p class="card-sub">Grace period and one-off changes. Most people can skip this.</p></div><?= View::icon('settings', 'lg') ?></summary>
      <div class="stack" style="gap:14px;margin-top:12px">
        <div class="field" style="max-width:280px">
          <label for="grace_min"><?= View::e(View::t('timetable.grace')) ?></label>
          <input class="input" type="number" id="grace_min" name="grace_min" min="0" max="60" value="<?= (int) ($session['grace_min'] ?? 10) ?>">
          <span class="help"><?= View::e(View::t('timetable.grace.help')) ?></span>
        </div>
        <div class="divider"></div>
        <div>
          <h3 style="font-size:15px;margin:0 0 4px"><?= View::e(View::t('timetable.overrides')) ?></h3>
          <p class="card-sub" style="margin:0 0 10px"><?= View::e(View::t('timetable.overrides.help')) ?></p>
          <div class="stack" id="override-list" style="gap:8px">
            <button class="btn secondary sm" type="button" id="add-override" style="align-self:flex-start"><?= View::icon('plus', 'sm') ?><?= View::e(View::t('timetable.add.override')) ?></button>
            <?php foreach (($overrides ?? []) as $o): ?>
              <div class="slot-row">
                <div class="field"><label><?= View::e(View::t('timetable.override.date')) ?></label><input class="input" type="date" name="override_date[]" aria-label="Date" value="<?= View::e($o['on_date']) ?>"></div>
                <div class="field"><label><?= View::e(View::t('timetable.override.kind')) ?></label><select class="select" name="override_kind[]" aria-label="Change"><option value="cancel" <?= $o['kind'] === 'cancel' ? 'selected' : '' ?>><?= View::e(View::t('timetable.override.cancel')) ?></option><option value="move" <?= $o['kind'] === 'move' ? 'selected' : '' ?>><?= View::e(View::t('timetable.override.move')) ?></option><option value="extra" <?= $o['kind'] === 'extra' ? 'selected' : '' ?>><?= View::e(View::t('timetable.override.extra')) ?></option></select></div>
                <div class="field"><label><?= View::e(View::t('timetable.override.subject')) ?></label><input class="input" name="override_subject[]" aria-label="Subject" value="<?= View::e($o['subject_name'] ?? '') ?>"></div>
                <div class="field"><label><?= View::e(View::t('timetable.start.time')) ?></label><input class="input" type="time" name="override_start[]" aria-label="Start time" value="<?= View::e($o['start'] ?? '') ?>"></div>
                <div class="field"><label><?= View::e(View::t('timetable.end.time')) ?></label><input class="input" type="time" name="override_end[]" aria-label="End time" value="<?= View::e($o['end'] ?? '') ?>"></div>
                <button class="remove" type="button" data-remove-slot aria-label="<?= View::e(View::t('timetable.remove')) ?>"><?= View::icon('x', 'sm') ?></button>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </details>

    <section class="card tt-wallpaper-card">
      <div>
        <h2><?= View::icon('image-plus', 'sm') ?> Want your week on your lock screen?</h2>
        <p>Save the timetable first, then download a 4K wallpaper made from these classes.</p>
      </div>
      <div class="btn-row">
        <a class="btn secondary" href="/wallpapers"><?= View::icon('image-plus', 'sm') ?><?= View::e(View::t('timetable.wallpaper.styles')) ?></a>
        <a class="btn" href="/wallpaper/download?style=aurora" download><?= View::icon('download', 'sm') ?><?= View::e(View::t('timetable.wallpaper')) ?></a>
      </div>
    </section>

    <div class="action-bar">
      <div class="inner">
        <span class="caption"><?= View::e(View::t('timetable.save.hint')) ?></span>
        <div class="btn-row">
          <button class="btn" type="submit"><?= View::icon('check') ?><?= View::e(View::t('timetable.save')) ?></button>
        </div>
      </div>
    </div>
  </form>

</main>
  <div class="import-loading" id="import-loading" hidden aria-live="polite" aria-busy="true">
    <div class="import-loading-card">
      <div class="import-spinner" aria-hidden="true"></div>
      <div class="import-scan" aria-hidden="true"><span></span><span></span><span></span><i></i></div>
      <h2 id="import-loading-title">Reading your timetable…</h2>
      <p id="import-loading-sub" class="card-sub" style="margin:6px 0 0">This can take 10–20 seconds. Please keep this page open.</p>
      <div class="import-loading-bar"><span id="import-loading-fill"></span></div>
      <p class="import-loading-step" id="import-loading-step">Uploading the file…</p>
    </div>
  </div>


<div class="scrim" id="scrim"></div>
<div class="dialog" id="slot-edit-dialog" role="dialog" aria-modal="true" aria-labelledby="slot-edit-title">
  <div class="sheet-head"><h2 id="slot-edit-title">Edit class</h2><button class="icon-btn" type="button" data-close aria-label="<?= View::e(View::t('nav.close')) ?>"><?= View::icon('x') ?></button></div>
  <div class="sheet-body stack" style="gap:12px">
    <div class="callout info" id="edit-slot-name" style="display:none"></div>
    <div class="form-grid" style="grid-template-columns:1fr 1fr">
      <div class="field"><label for="edit-slot-day">Day</label><select class="select" id="edit-slot-day"><?php foreach ($days as $wd => $label): ?><option value="<?= $wd ?>"><?= View::e(View::t($label)) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="edit-slot-room">Room</label><input class="input" id="edit-slot-room" placeholder="e.g. B3"></div>
      <div class="field"><label for="edit-slot-start">Start</label><input class="input" id="edit-slot-start" type="time" required></div>
      <div class="field"><label for="edit-slot-end">End</label><input class="input" id="edit-slot-end" type="time" required></div>
    </div>
    <p class="help" id="edit-slot-error" style="color:var(--danger)" hidden></p>
    <div class="btn-row"><button class="btn" type="button" id="edit-slot-save"><?= View::icon('check') ?>Apply change</button><button class="btn secondary" type="button" data-close><?= View::e(View::t('nav.cancel')) ?></button></div>
    <p class="help">This updates the class list below. Press <strong>Save timetable</strong> to keep it.</p>
  </div>
</div>


<div class="dialog" id="quick-class-dialog" role="dialog" aria-modal="true" aria-labelledby="quick-class-title">
  <div class="sheet-head"><h2 id="quick-class-title">Add a class</h2><button class="icon-btn" type="button" data-close aria-label="Close"><?= View::icon('x') ?></button></div>
  <div class="sheet-body">
    <form id="quick-class-form" class="stack" style="gap:10px">
      <div class="field"><label for="qc-course">Course name or code</label><input class="input" id="qc-course" placeholder="e.g. AI6213 or Data Structures" maxlength="80" autocomplete="off" required></div>
      <div class="form-grid" style="grid-template-columns:1fr 1fr">
        <div class="field"><label for="qc-day">Day</label><select class="select" id="qc-day"><?php foreach ($days as $wd => $label): ?><option value="<?= $wd ?>"><?= View::e(View::t($label)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="qc-room">Room <span class="caption">optional</span></label><input class="input" id="qc-room" placeholder="e.g. B3" maxlength="40"></div>
      </div>
      <div class="form-grid" style="grid-template-columns:1fr 1fr">
        <div class="field"><label for="qc-start">Start</label><input class="input" type="time" id="qc-start" value="09:00" required></div>
        <div class="field"><label for="qc-end">End</label><input class="input" type="time" id="qc-end" value="11:00" required></div>
      </div>
      <div class="btn-row"><button class="btn" type="submit"><?= View::icon('plus') ?>Add class</button><button class="btn secondary" type="button" data-close>Cancel</button></div>
    </form>
    <p class="help">Press <strong>Save timetable</strong> when you are done.</p>
  </div>
</div>

<template id="slot-template">
  <div class="slot-row">
    <div class="field"><label><?= View::e(View::t('timetable.subject')) ?></label><input class="input" name="subject_name[]" aria-label="Subject" placeholder="<?= View::e(View::t('timetable.subject.name')) ?>" required></div>
    <div class="field"><label><?= View::e(View::t('timetable.code')) ?></label><input class="input" name="subject_code[]" aria-label="Course code" placeholder="<?= View::e(View::t('timetable.subject.code')) ?>"></div>
    <div class="field"><label><?= View::e(View::t('timetable.day')) ?></label><select class="select" name="weekday[]" aria-label="Day"><?php foreach ($days as $wd => $label): ?><option value="<?= $wd ?>"><?= View::e(View::t($label)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= View::e(View::t('timetable.start.time')) ?></label><input class="input" type="time" name="start[]" aria-label="Start time" value="09:00" required></div>
    <div class="field"><label><?= View::e(View::t('timetable.end.time')) ?></label><input class="input" type="time" name="end[]" aria-label="End time" value="10:00" required></div>
    <div class="field"><label><?= View::e(View::t('timetable.room')) ?></label><input class="input" name="room[]" aria-label="Room" placeholder="<?= View::e(View::t('timetable.room.placeholder')) ?>"></div>
    <button class="remove" type="button" data-remove-slot aria-label="<?= View::e(View::t('timetable.remove')) ?>"><?= View::icon('x', 'sm') ?></button>
    <input type="hidden" name="slot_uid[]" value="new-<?= bin2hex(random_bytes(4)) ?>">
    <input type="hidden" name="type[]" value="lecture">
  </div>
</template>

<template id="override-template">
  <div class="slot-row">
    <div class="field"><label><?= View::e(View::t('timetable.override.date')) ?></label><input class="input" type="date" name="override_date[]" aria-label="Date"></div>
    <div class="field"><label><?= View::e(View::t('timetable.override.kind')) ?></label><select class="select" name="override_kind[]" aria-label="Change"><option value="cancel"><?= View::e(View::t('timetable.override.cancel')) ?></option><option value="move"><?= View::e(View::t('timetable.override.move')) ?></option><option value="extra"><?= View::e(View::t('timetable.override.extra')) ?></option></select></div>
    <div class="field"><label><?= View::e(View::t('timetable.override.subject')) ?></label><input class="input" name="override_subject[]" aria-label="Subject"></div>
    <div class="field"><label><?= View::e(View::t('timetable.start.time')) ?></label><input class="input" type="time" name="override_start[]" aria-label="Start time"></div>
    <div class="field"><label><?= View::e(View::t('timetable.end.time')) ?></label><input class="input" type="time" name="override_end[]" aria-label="End time"></div>
    <button class="remove" type="button" data-remove-slot aria-label="<?= View::e(View::t('timetable.remove')) ?>"><?= View::icon('x', 'sm') ?></button>
  </div>
</template>

<?php $scripts = ['/assets/js/timetable-20261207b.js', '/assets/js/timetable-ocr-20261207a.js', '/assets/js/timetable-ai-retry.js']; ?>
