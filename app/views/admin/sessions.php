<?php
use Ilmu\Http\View;
$active = 'sessions';
require __DIR__ . '/_top.php';
/** @var array $rows */
/** @var bool $include */
?>
<div class="row between" style="margin-bottom:20px">
  <div><h1><?= View::e(View::t('admin.sessions')) ?></h1><p class="card-sub"><?= $include ? 'Including sample and test' : 'Real sessions only' ?></p></div>
  <a class="btn secondary sm" href="/admin/sessions?include=<?= $include ? '0' : '1' ?>"><?= $include ? 'Show real only' : View::e(View::t('admin.include.sample')) ?></a>
</div>
<div class="table-wrap">
  <table class="data">
    <thead><tr><th>Session</th><th>Created</th><th>Expires</th><th class="r">Photos</th><th>Reviewed</th><th>Exported</th><th>Flags</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): ?>
      <tr>
        <td class="mono"><?= View::e(substr((string) $s['id'], 0, 10)) ?></td>
        <td><?= date('j M Y H:i', (int) $s['created_at']) ?></td>
        <td><?= date('j M Y H:i', (int) $s['expires_at']) ?></td>
        <td class="r"><?= (int) $s['n'] ?></td>
        <td><?= $s['reviewed_at'] ? 'Yes' : 'No' ?></td>
        <td><?= $s['exported_at'] ? 'Yes' : 'No' ?></td>
        <td><?= $s['is_sample'] ? 'Sample' : ($s['is_test'] ? 'Test' : '—') ?></td>
        <td>
          <form method="post" action="/admin/sessions/delete" data-confirm="<?= View::e(View::t('admin.confirm.delete')) ?>">
            <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>">
            <input type="hidden" name="session_id" value="<?= View::e($s['id']) ?>">
            <button class="btn danger-outline sm" type="submit"><?= View::icon('trash-2', 'sm') ?><?= View::e(View::t('admin.delete.session')) ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?><tr><td colspan="8" class="muted"><?= View::e(View::t('admin.no.data')) ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<p class="help" style="margin-top:12px"><?= View::e(View::t('privacy.who.body')) ?></p>
<?php require __DIR__ . '/_bottom.php'; ?>
