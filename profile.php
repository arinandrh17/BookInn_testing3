<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'profile') {
        q('UPDATE users SET phone=?, updated_at=NOW() WHERE id=?', [trim($_POST['phone'] ?? ''), $u['id']]);
        audit('profile.update', 'User', $u['staff_no'], 'Updated phone number');
        flash('success', 'Profile updated.');
    } else {
        $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $conf = $_POST['confirm'] ?? '';
        if (!password_verify($cur, $u['password_hash'])) flash('error', 'Your current password is incorrect.');
        elseif (strlen($new) < 8) flash('error', 'The new password must be at least 8 characters.');
        elseif ($new !== $conf) flash('error', 'The new passwords do not match.');
        else {
            q('UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            audit('password.change', 'User', $u['staff_no'], 'Changed own password');
            flash('success', 'Password changed.');
        }
    }
    redirect('profile.php');
}
$page_title = 'My profile';
include __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>My profile</h1></div>
<div class="grid g-2">
  <div class="card">
    <div class="btn-row" style="gap:16px;margin-bottom:16px"><span class="avatar lg"><?= e(initials($u['name'])) ?></span>
      <div><h2 style="margin:0"><?= e($u['name']) ?></h2><div class="muted"><?= e($u['role_name']) ?> · <?= e($u['staff_no']) ?> · <?= e($u['department'] ?? '—') ?></div></div></div>
    <?php if ($u['blacklist']): ?><div class="alert alert-error">Blacklisted<?= $u['blacklist']['until_date'] ? ' until ' . e(fmt_date($u['blacklist']['until_date'])) : ' (indefinite)' ?>: <?= e($u['blacklist']['reason']) ?>. You can sign in but cannot make bookings.</div><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="field"><label>Work email</label><input value="<?= e($u['email']) ?>" disabled></div>
      <div class="field"><label>Phone</label><input name="phone" value="<?= e($u['phone']) ?>"></div>
      <button class="btn btn-dark">Save profile</button>
    </form>
  </div>
  <div class="card">
    <h2>Change password</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="field"><label>Current password</label><input type="password" name="current" required></div>
      <div class="field"><label>New password</label><input type="password" name="new" minlength="8" required></div>
      <div class="field"><label>Confirm new password</label><input type="password" name="confirm" minlength="8" required></div>
      <button class="btn">Change password</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
