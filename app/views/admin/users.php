<?php
use Ilmu\Http\View;
$active = 'users';
require __DIR__ . '/_top.php';
/** @var array $rows */
?>
<div class="row between" style="margin-bottom:20px">
  <div>
    <h1>Accounts</h1>
    <p class="card-sub">Every registered user. Ban blocks sign-in and kills active sessions. Delete removes the account and all its data.</p>
  </div>
</div>

<?php if (isset($_GET['banned'])): ?><div class="callout warn" style="margin-bottom:14px"><?= View::icon('triangle-alert') ?><div>Account banned. They can no longer sign in.</div></div><?php endif; ?>
<?php if (isset($_GET['unbanned'])): ?><div class="callout success" style="margin-bottom:14px"><?= View::icon('circle-check') ?><div>Account unbanned.</div></div><?php endif; ?>
<?php if (isset($_GET['reset'])): ?><div class="callout success" style="margin-bottom:14px"><?= View::icon('circle-check') ?><div>Password reset. The user signs in with the new password.</div></div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="callout info" style="margin-bottom:14px"><?= View::icon('trash-2') ?><div>Account deleted with all its semesters, photos and connections.</div></div><?php endif; ?>
<?php if (isset($_GET['error'])): ?><div class="callout danger" style="margin-bottom:14px"><?= View::icon('triangle-alert') ?><div><?= View::e((string) $_GET['error']) === 'E_PASSWORD' ? 'Password must be at least 8 characters.' : 'Action failed.' ?></div></div><?php endif; ?>

<div class="card">
  <table class="tt" style="min-width:760px">
    <thead><tr>
      <th>User</th><th>Dropbox</th><th>Semesters</th><th>Joined</th><th>Status</th><th style="text-align:right">Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach (($rows ?? []) as $u): ?>
      <tr>
        <td>
          <strong><?= View::e((string) ($u['display_name'] ?: mb_strstr((string) $u['email'], '@', true))) ?></strong><br>
          <span class="caption"><?= View::e((string) $u['email']) ?></span>
        </td>
        <td><?= $u['dropbox_email'] ? '<span class="badge" style="background:var(--success-tint);color:var(--success)">' . View::e((string) $u['dropbox_email']) . '</span>' : '<span class="caption">not connected</span>' ?></td>
        <td class="num"><?= (int) $u['semesters'] ?></td>
        <td class="caption"><?= date('j M Y', (int) $u['created_at']) ?></td>
        <td><?= !empty($u['banned_at']) ? '<span class="badge warn">banned</span>' : (empty($u['email_verified_at']) ? '<span class="badge warn">unverified</span>' : '<span class="badge">active</span>') ?></td>
        <td style="text-align:right">
          <div class="btn-row" style="justify-content:flex-end;gap:6px">
            <?php if (empty($u['email_verified_at'])): ?>
              <form method="post" action="/admin/users/action"><input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>"><input type="hidden" name="action" value="verify_email"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn secondary sm" type="submit">Verify email</button></form>
            <?php endif; ?>
            <?php if (!empty($u['banned_at'])): ?>
              <form method="post" action="/admin/users/action"><?= View::csrf(['csrf_token' => '']) ?><input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>"><input type="hidden" name="action" value="unban"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn secondary sm" type="submit">Unban</button></form>
            <?php else: ?>
              <form method="post" action="/admin/users/action" data-confirm="Ban this account? They will be signed out everywhere."><input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>"><input type="hidden" name="action" value="ban"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn secondary sm" type="submit">Ban</button></form>
            <?php endif; ?>
            <form method="post" action="/admin/users/action" data-confirm="Reset this user's password?">
              <input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>"><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <input class="input" type="password" name="new_password" placeholder="new password (8+)" minlength="8" required style="width:150px;height:32px;font-size:13px" autocomplete="new-password">
              <button class="btn secondary sm" type="submit">Reset</button>
            </form>
            <form method="post" action="/admin/users/action" data-confirm="DELETE this account permanently? All their semesters, photos and the Dropbox connection will be removed. This cannot be undone."><input type="hidden" name="_csrf" value="<?= View::e($admin['csrf']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn danger-outline sm" type="submit"><?= View::icon('trash-2', 'sm') ?>Delete</button></form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (($rows ?? []) === []): ?><tr><td colspan="6"><p class="caption" style="padding:16px">No accounts yet.</p></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
