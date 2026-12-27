<?php
require __DIR__ . '/includes/bootstrap.php';
$done = false;
if (is_post()) {
    csrf_check();
    $login = trim($_POST['login'] ?? '');
    $u = qone('SELECT * FROM users WHERE email=? OR staff_no=?', [$login, strtoupper($login)]);
    if ($u) {
        $open = qone("SELECT id FROM password_reset_requests WHERE user_id=? AND status='pending'", [$u['id']]);
        if ($open) {
            // already waiting: refresh the time, don't spam the super admins again
            q('UPDATE password_reset_requests SET requested_at=NOW(), ip_address=? WHERE id=?', [$_SERVER['REMOTE_ADDR'] ?? null, $open['id']]);
        } else {
            q('INSERT INTO password_reset_requests (user_id, ip_address) VALUES (?,?)', [$u['id'], $_SERVER['REMOTE_ADDR'] ?? null]);
            notify_role_perm('user.manage', 'password_reset', 'Password reset requested',
                $u['name'] . ' (' . $u['staff_no'] . ') asked for a password reset.', 'super/users.php#resets', true);
        }
        audit('password.reset_request', 'User', $u['staff_no'], 'Requested password reset', (int)$u['id']);
    }
    $done = true; // same response either way, so accounts cannot be discovered
}
$page_title = 'Forgot password';
include __DIR__ . '/includes/header.php';
?>
<div class="login-side" style="min-height:100vh">
  <div class="login-card">
    <span class="brand-mark">B</span>
    <h1>Forgot password</h1>
    <?php if ($done): ?>
      <div class="alert alert-success">If the account exists, the super admin has been asked to reset your password. They will contact you on your work email.</div>
    <?php else: ?>
      <p class="muted">Enter your staff ID or work email. A super admin will reset your password and let you know.</p>
      <form method="post"><?= csrf_field() ?>
        <div class="field"><label>Staff ID or work email</label><input name="login" required></div>
        <button class="btn btn-block">Request reset</button>
      </form>
    <?php endif; ?>
    <p style="margin-top:16px"><a href="<?= e(url('login.php')) ?>">‹ Back to sign in</a></p>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
