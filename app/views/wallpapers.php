<?php
use Ilmu\Http\View;
/** @var array $session */
/** @var string $style */
$wallStyles = [
    'aurora' => ['Aurora', 'Soft color glows — calm and modern'],
    'mesh' => ['Mesh', 'Vibrant gradient blobs — playful'],
    'minimal' => ['Minimal', 'Clean dark — focused'],
    'grid' => ['Grid', 'Blueprint lines — technical'],
];
$current = isset($wallStyles[$style]) ? $style : 'aurora';
?>
<main id="main" class="page page-medium stack">
  <div class="row between" style="align-items:flex-start">
    <div>
      <h1>Wallpaper studio</h1>
      <p class="card-sub" style="max-width:56ch">Your real timetable, as a 4K phone wallpaper. Pick a style, download, set as your lock screen — never miss a class again.</p>
    </div>
    <span class="badge info"><?= View::icon('image-plus', 'sm') ?>2160 × 3840 · 4K</span>
  </div>

  <section class="wall-styles">
    <?php foreach ($wallStyles as $key => $info): ?>
      <a class="wall-style <?= $key === $current ? 'active' : '' ?>" href="/wallpapers?style=<?= $key ?>">
        <span class="ws-preview ws-<?= $key ?>"></span>
        <div>
          <strong><?= $info[0] ?></strong>
          <span class="caption"><?= $info[1] ?></span>
        </div>
      </a>
    <?php endforeach; ?>
  </section>

  <section class="card pad-lg wall-preview-card">
    <div class="wall-phone">
      <div class="phone-notch"></div>
      <img src="/wallpaper/download?style=<?= View::e($current) ?>&preview=1" alt="Wallpaper preview" loading="lazy">
    </div>
    <div class="wall-actions">
      <h2 style="font-size:20px"><?= $wallStyles[$current][0] ?> wallpaper</h2>
      <p class="card-sub">Built from <strong><?= View::e((string) ($session['name'] ?: 'your semester')) ?></strong>'s timetable — subject, time and room. Sharp on every phone — 4K resolution.</p>
      <div class="btn-row" style="margin-top:16px">
        <a class="btn lg" href="/wallpaper/download?style=<?= View::e($current) ?>" download><?= View::icon('download') ?>Download 4K</a>
        <a class="btn secondary" href="/semester"><?= View::icon('arrow-left', 'sm') ?>Back</a>
      </div>
      <p class="caption" style="margin-top:14px">Tip: after downloading, set it as your lock screen. Quick glance = your whole week.</p>
    </div>
  </section>
</main>
