<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect(home_path());
$error = null;
if (is_post()) {
    csrf_check();
    $error = attempt_login($_POST['login'] ?? '', $_POST['password'] ?? '', !empty($_POST['remember']));
    if (!$error) {
        $u = current_user();
        if (!empty($u['blacklist'])) flash('info', 'Your account is currently blacklisted' . ($u['blacklist']['until_date'] ? ' until ' . e(fmt_date($u['blacklist']['until_date'])) : '') . '. You can view your bookings but cannot make new ones.');
        redirect(home_path());
    }
}
$page_title = 'Sign in';
include __DIR__ . '/includes/header.php';
?>
<div class="login-wrap">
  <section class="login-side">
    <div class="login-card">
      <span class="brand-mark">B</span>
      <h2 style="margin:0">BookInn</h2>
      <p class="muted"><?= e(APP_FULL_NAME) ?></p>
      <h1 style="margin-top:18px">Sign in</h1>
      <?php foreach (flashes() as [$t, $m]): ?><div class="alert alert-<?= e($t) ?>"><?= $m ?></div><?php endforeach; ?>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <div class="field"><label for="login">Staff ID or work email</label>
          <input id="login" name="login" type="text" placeholder="e.g. S10234 or name@company.com" value="<?= e($_POST['login'] ?? '') ?>" required autofocus></div>
        <div class="field"><label for="password">Password</label>
          <input id="password" name="password" type="password" placeholder="••••••••" required></div>
        <div class="btn-row" style="justify-content:space-between;margin-bottom:6px">
          <label class="check"><input type="checkbox" name="remember" value="1"> Remember me</label>
          <a href="<?= e(url('forgot_password.php')) ?>">Forgot password?</a>
        </div>
        <?php if (DEMO_MODE): ?>
        <fieldset class="demo">
          <legend>Demo accounts (password: password123)</legend>
          <div class="chips">
            <button type="button" class="chip" data-demo="S10234">Staff</button>
            <button type="button" class="chip" data-demo="S10988">Blacklisted staff</button>
            <button type="button" class="chip" data-demo="A00012">Admin</button>
            <button type="button" class="chip" data-demo="SA0001">Super admin</button>
          </div>
        </fieldset>
        <?php endif; ?>
        <button class="btn btn-block" type="submit" style="height:48px;font-size:15px">Sign in</button>
        <p class="hint" style="margin-top:14px">Access is role-based (staff, admin, super admin). Blacklisted staff can still sign in but cannot make bookings.</p>
      </form>
    </div>
  </section>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
