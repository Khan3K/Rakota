<?php
use Ilmu\Http\View;
$active = 'tools';
require __DIR__ . '/_top.php';
?>
<div class="row between" style="margin-bottom:20px"><div><h1><?= View::e(View::t('admin.tools')) ?></h1><p class="card-sub">Housekeeping and proof. No tool here exposes photo content.</p></div></div>
<div class="grid two">
  <section class="card">
    <div class="card-head"><h2>Purge expired data</h2></div>
    <p class="card-sub">Deletes expired sessions, their photos and their temporary files now.</p>
    <form method="post" action="/admin/tools/purge" style="margin-top:12px">
      <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>">
      <button class="btn danger-outline" type="submit"><?= View::icon('trash-2') ?><?= View::e(View::t('admin.tools.purge')) ?></button>
    </form>
    <?php if (isset($_GET['purged'])): ?><p class="help" style="margin-top:8px">Purged <?= (int) $_GET['purged'] ?> sessions.</p><?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Asset metadata</h2></div>
    <p class="card-sub">Backfill filename base, category, source and text size for existing files. Folders and manual moves stay unchanged.</p>
    <form method="post" action="/admin/tools/reindex" style="margin-top:12px">
      <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>">
      <button class="btn secondary" type="submit"><?= View::icon('scan-text', 'sm') ?>Re-index metadata</button>
    </form>
    <?php if (isset($_GET['reindexed'])): ?><p class="help" style="margin-top:8px">Re-indexed <?= (int) $_GET['reindexed'] ?> files.</p><?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Database backup</h2></div>
    <p class="card-sub">Download a snapshot of the SQLite database. Keep it somewhere safe.</p>
    <a class="btn secondary" style="margin-top:12px" href="/admin/tools/backup"><?= View::icon('download', 'sm') ?>Download database backup</a>
    <?php if (isset($_GET['backup'])): ?><p class="help" style="margin-top:8px">Backup <?= View::e((string) $_GET['backup']) ?>.</p><?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Export stats</h2></div>
    <p class="card-sub">Daily counts only. No comments, no photo content.</p>
    <a class="btn secondary" style="margin-top:12px" href="/phone-test" target="_blank" rel="noopener"><?= View::icon('camera') ?>Phone metadata test</a>
    <a class="btn secondary" style="margin-top:12px" href="/admin/tools/csv"><?= View::icon('file-down') ?><?= View::e(View::t('admin.tools.csv')) ?></a>
    <a class="btn secondary" style="margin-top:12px;margin-left:8px" href="/admin/wrong-sorts.csv"><?= View::icon('triangle-alert') ?>Wrong sorts CSV</a>
  </section>
</div>
<section class="card" style="margin-top:20px">
  <div class="card-head"><div><h2><?= View::e(View::t('admin.audit')) ?></h2></div></div>
  <div class="table-wrap"><table class="data"><thead><tr><th>When</th><th>Action</th><th>Target</th></tr></thead><tbody>
    <?php foreach ($audit as $a): ?><tr><td><?= date('j M Y H:i', (int) $a['ts']) ?></td><td class="mono"><?= View::e($a['action']) ?></td><td class="mono"><?= View::e($a['target']) ?></td></tr><?php endforeach; ?>
    <?php if ($audit === []): ?><tr><td colspan="3" class="muted">No admin actions yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php require __DIR__ . '/_bottom.php'; ?>
