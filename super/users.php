<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('user.manage');
$roles = qall('SELECT * FROM roles ORDER BY id');
$depts = qall('SELECT * FROM departments ORDER BY name');

if (is_post()) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $target = $id ? qone('SELECT * FROM users WHERE id=?', [$id]) : null;
    if ($id && !$target) { flash('error', 'User not found.'); redirect('super/users.php'); }
    if ($target && (int)$target['id'] === (int)$u['id'] && in_array($a, ['role', 'toggle', 'delete'], true)) {
        flash('error', 'You cannot change your own role or status.'); redirect('super/users.php');
    }
    if ($a === 'save') {
        $d = ['name' => trim($_POST['name'] ?? ''), 'staff_no' => strtoupper(trim($_POST['staff_no'] ?? '')), 'email' => strtolower(trim($_POST['email'] ?? '')),
              'phone' => trim($_POST['phone'] ?? ''), 'role_id' => (int)($_POST['role_id'] ?? 1), 'department_id' => ($_POST['department_id'] ?? '') ?: null, 'status' => ($_POST['status'] ?? 'active') === 'deactivated' ? 'deactivated' : 'active'];
        $pw = $_POST['password'] ?? '';
        $err = [];
        if ($d['name'] === '' || $d['staff_no'] === '' || !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $err[] = 'Name, staff ID and a valid email are required.';
        if (qval('SELECT COUNT(*) FROM users WHERE (staff_no=? OR email=?) AND id<>?', [$d['staff_no'], $d['email'], $id])) $err[] = 'That staff ID or email is already in use.';
        if (!$id && strlen($pw) < 8) $err[] = 'Set an initial password of at least 8 characters.';
        if ($pw !== '' && strlen($pw) < 8) $err[] = 'Passwords must be at least 8 characters.';
        if ($target && (int)$target['id'] === (int)$u['id'] && ($d['role_id'] !== (int)$target['role_id'] || $d['status'] !== 'active')) $err[] = 'You cannot change your own role or deactivate yourself.';
        if ($err) { flash('error', '<ul><li>' . implode('</li><li>', array_map('e', $err)) . '</li></ul>'); redirect('super/users.php'); }
        if ($id) {
            q('UPDATE users SET name=?, staff_no=?, email=?, phone=?, role_id=?, department_id=?, status=?, updated_at=NOW() WHERE id=?', array_merge(array_values($d), [$id]));
            if ($pw !== '') {
                q('UPDATE users SET password_hash=?, remember_token=NULL WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
                $closed = q("UPDATE password_reset_requests SET status='done', handled_by=?, handled_at=NOW() WHERE user_id=? AND status='pending'", [uid(), $id])->rowCount();
                audit('user.password_reset', 'User', $d['staff_no'], 'Password reset by super admin' . ($closed ? ' (request completed)' : ''));
                // tell the user by email (never the password itself)
                send_email($id, $d['email'], '[BookInn] Your password has been reset',
                    "Hi {$d['name']},\n\nYour BookInn password was reset by {$u['name']} on " . date('j M Y, g:i a') . ".\nPlease contact your super admin to receive your new password, then change it under My profile after you sign in.\n\nIf you did not ask for this, contact the super admin straight away.");
            }
            audit('user.update', 'User', $d['staff_no'], 'Updated account ' . $d['name']);
        } else {
            q('INSERT INTO users (name, staff_no, email, phone, role_id, department_id, status, password_hash) VALUES (?,?,?,?,?,?,?,?)', array_merge(array_values($d), [password_hash($pw, PASSWORD_DEFAULT)]));
            audit('user.create', 'User', $d['staff_no'], 'Created account ' . $d['name']);
            send_email((int)db()->lastInsertId(), $d['email'], '[BookInn] Your account is ready', "Hi {$d['name']}, your BookInn account ({$d['staff_no']}) has been created. Your super admin will share your initial password.");
        }
        flash('success', e($d['name']) . ' saved.');
    }
    if ($a === 'dismiss_reset') {
        q("UPDATE password_reset_requests SET status='dismissed', handled_by=?, handled_at=NOW() WHERE id=? AND status='pending'", [uid(), (int)$_POST['request_id']]);
        audit('password.reset_dismiss', 'User', $target['staff_no'] ?? null, 'Dismissed password reset request');
        flash('success', 'Request dismissed.');
        redirect('super/users.php');
    }
    if ($a === 'role') {
        $rid = (int)$_POST['role_id'];
        q('UPDATE users SET role_id=?, updated_at=NOW() WHERE id=?', [$rid, $id]);
        audit('user.role', 'User', $target['staff_no'], $target['name'] . ' role → ' . qval('SELECT name FROM roles WHERE id=?', [$rid]));
        flash('success', e($target['name']) . "'s role updated.");
    }
    if ($a === 'toggle') {
        $new = $target['status'] === 'active' ? 'deactivated' : 'active';
        q('UPDATE users SET status=?, remember_token=NULL, updated_at=NOW() WHERE id=?', [$new, $id]);
        audit($new === 'active' ? 'user.activate' : 'user.deactivate', 'User', $target['staff_no'], ($new === 'active' ? 'Activated ' : 'Deactivated ') . $target['name']);
        flash('success', e($target['name']) . ' ' . ($new === 'active' ? 'activated' : 'deactivated') . '.');
    }
    if ($a === 'delete') {
        $has = (int)qval('SELECT (SELECT COUNT(*) FROM bookings WHERE user_id=?) + (SELECT COUNT(*) FROM complaints WHERE user_id=?)', [$id, $id]);
        if ($has) flash('error', e($target['name']) . ' has bookings or complaints on record. Deactivate the account instead, to keep the history.');
        else { q('DELETE FROM users WHERE id=?', [$id]); audit('user.delete', 'User', $target['staff_no'], 'Deleted account ' . $target['name']); flash('success', e($target['name']) . ' deleted.'); }
    }
    redirect('super/users.php' . (!empty($_GET['q']) ? '?q=' . urlencode($_GET['q']) : ''));
}

$s = trim($_GET['q'] ?? ''); $rf = $_GET['role'] ?? '';
$w = ['1=1']; $p = [];
if ($s !== '') { $w[] = '(us.name LIKE ? OR us.staff_no LIKE ? OR us.email LIKE ?)'; array_push($p, "%$s%", "%$s%", "%$s%"); }
if ($rf !== '') { $w[] = 'us.role_id=?'; $p[] = (int)$rf; }
$users = qall('SELECT us.*, r.name AS role, d.name AS dept,
                 (SELECT COUNT(*) FROM blacklist bl WHERE bl.user_id=us.id AND bl.removed_at IS NULL AND (bl.until_date IS NULL OR bl.until_date >= CURDATE())) AS bl
               FROM users us JOIN roles r ON r.id=us.role_id LEFT JOIN departments d ON d.id=us.department_id WHERE ' . implode(' AND ', $w) . ' ORDER BY r.id DESC, us.name', $p);
$resets = qall("SELECT pr.*, us.name, us.staff_no, us.email, us.phone, us.role_id, us.department_id, us.status AS ustatus, r.name AS role
                 FROM password_reset_requests pr JOIN users us ON us.id=pr.user_id JOIN roles r ON r.id=us.role_id WHERE pr.status='pending' ORDER BY pr.requested_at");
$page_title = 'User accounts'; $active = 'users';
$crumbs = [['Super admin', null], ['User accounts', null]];
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>User accounts</h1>
  <form class="btn-row" method="get">
    <select name="role" data-autosubmit style="width:150px"><option value="">All roles</option><?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>" <?= (string)$rf === (string)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select>
    <input type="search" name="q" value="<?= e($s) ?>" placeholder="Search name, ID, email" style="width:220px">
    <button type="button" class="btn" data-open="userModal" data-fill='<?= e(json_encode(['id' => '', 'name' => '', 'staff_no' => '', 'email' => '', 'phone' => '', 'role_id' => 1, 'department_id' => '', 'status' => 'active', 'password' => '', 'title' => 'Create user'])) ?>'>+ Create user</button>
  </form>
</div>
<?php if ($resets): ?>
<div class="card highlight" id="resets" style="margin-bottom:16px">
  <div class="card-title"><div><h2>Password reset requests · <?= count($resets) ?></h2><div class="muted">Set a new password, then give it to the person directly. They're emailed that it was reset (the password itself is never emailed).</div></div></div>
  <?php foreach ($resets as $r): ?>
    <div class="unit-row" style="background:#fff;align-items:center">
      <div><b><?= e($r['name']) ?></b> <span class="muted">· <?= e($r['staff_no']) ?> · <?= e($r['role']) ?> · <?= e($r['email']) ?></span>
        <div class="muted" style="font-size:13px">Requested <?= e(fmt_dt($r['requested_at'])) ?> (<?= e(ago($r['requested_at'])) ?><?= str_contains(ago($r['requested_at']), 'ago') || ago($r['requested_at']) === 'just now' ? '' : ' ago' ?>)<?= $r['ustatus'] !== 'active' ? ' · account is deactivated' : '' ?></div></div>
      <div class="btn-row">
        <button class="btn btn-sm" data-open="userModal" data-fill='<?= e(json_encode(['id' => $r['user_id'], 'name' => $r['name'], 'staff_no' => $r['staff_no'], 'email' => $r['email'], 'phone' => $r['phone'], 'role_id' => $r['role_id'], 'department_id' => $r['department_id'], 'status' => $r['ustatus'], 'password' => '', 'title' => 'Reset password · ' . $r['name']])) ?>'>Reset password</button>
        <form method="post" data-confirm="Dismiss this request without changing the password?"><?= csrf_field() ?><input type="hidden" name="action" value="dismiss_reset"><input type="hidden" name="request_id" value="<?= $r['id'] ?>"><input type="hidden" name="id" value="<?= $r['user_id'] ?>"><button class="btn btn-outline btn-sm">Dismiss</button></form>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="card flush table-wrap">
  <table class="table">
    <tr><th>Name</th><th>Staff ID</th><th>Email</th><th>Department</th><th>Role</th><th>Status</th><th>Last sign-in</th><th>Actions</th></tr>
    <?php foreach ($users as $x): $self = (int)$x['id'] === (int)$u['id']; ?>
    <tr>
      <td><b><?= e($x['name']) ?></b><?= $self ? ' <span class="badge badge-orange">You</span>' : '' ?></td>
      <td><?= e($x['staff_no']) ?></td>
      <td><?= e($x['email']) ?></td>
      <td><?= e($x['dept'] ?? '—') ?></td>
      <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= $x['id'] ?>">
        <select name="role_id" data-autosubmit style="height:36px;width:140px" <?= $self ? 'disabled' : '' ?>><?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>" <?= (int)$x['role_id'] === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></form></td>
      <td><?= $x['status'] === 'active' ? 'Active' : '<span class="muted">Deactivated</span>' ?><?= $x['bl'] ? ' · <span style="color:var(--red)">blacklisted</span>' : '' ?></td>
      <td class="muted"><?php $t = $x['last_login_at'] ? ago($x['last_login_at']) : 'Never'; echo e($t === 'Never' || $t === 'just now' || str_contains($t, 'ago') ? $t : "$t ago"); ?></td>
      <td><div class="actions">
        <button class="btn btn-outline btn-sm" data-open="userModal" data-fill='<?= e(json_encode(['id' => $x['id'], 'name' => $x['name'], 'staff_no' => $x['staff_no'], 'email' => $x['email'], 'phone' => $x['phone'], 'role_id' => $x['role_id'], 'department_id' => $x['department_id'], 'status' => $x['status'], 'password' => '', 'title' => 'Edit ' . $x['name']])) ?>'>Edit</button>
        <?php if (!$self): ?>
          <form method="post" data-confirm="<?= $x['status'] === 'active' ? 'Deactivate' : 'Activate' ?> <?= e($x['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-outline btn-sm"><?= $x['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button></form>
          <form method="post" data-confirm="Permanently delete <?= e($x['name']) ?>? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-danger-outline btn-sm">Delete</button></form>
        <?php endif; ?>
      </div></td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<div class="modal" id="userModal"><div class="modal-box wide">
  <div class="modal-head"><h2 data-text="title">User</h2><button class="x" data-close><?= icon('x') ?></button></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
    <div class="grid g-2">
      <div class="field"><label>Full name</label><input name="name" required></div>
      <div class="field"><label>Staff ID</label><input name="staff_no" required placeholder="e.g. S10800"></div>
      <div class="field"><label>Work email</label><input type="email" name="email" required></div>
      <div class="field"><label>Phone</label><input name="phone"></div>
      <div class="field"><label>Role</label><select name="role_id"><?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Department</label><select name="department_id"><option value="">—</option><?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Status</label><select name="status"><option value="active">Active</option><option value="deactivated">Deactivated</option></select></div>
      <div class="field"><label>Password</label><input type="password" name="password" minlength="8" autocomplete="new-password" placeholder="Leave blank to keep current"><div class="hint">Required for new users (min. 8 characters).</div></div>
    </div>
    <div class="btn-row" style="justify-content:flex-end"><button type="button" class="btn btn-outline" data-close>Cancel</button><button class="btn">Save user</button></div>
  </form>
</div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
