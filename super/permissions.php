<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('permission.manage');
$roles = qall('SELECT * FROM roles ORDER BY id');
$perms = qall('SELECT * FROM permissions ORDER BY sort_order');
// Super admin must always keep these so nobody gets locked out.
$locked = ['super_admin' => ['permission.manage', 'user.manage']];

if (is_post()) {
    csrf_check();
    $grant = $_POST['grant'] ?? [];
    $byCode = array_column($perms, 'id', 'code');
    $changes = [];
    db()->beginTransaction();
    foreach ($roles as $r) {
        $before = array_column(qall('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?', [$r['id']]), 'code');
        $after = array_values(array_intersect(array_keys($byCode), (array)($grant[$r['code']] ?? [])));
        foreach ($locked[$r['code']] ?? [] as $lc) if (!in_array($lc, $after, true)) $after[] = $lc;
        q('DELETE FROM role_permissions WHERE role_id=?', [$r['id']]);
        foreach ($after as $code) q('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)', [$r['id'], $byCode[$code]]);
        foreach (array_diff($after, $before) as $c) $changes[] = "Granted $c to {$r['name']}";
        foreach (array_diff($before, $after) as $c) $changes[] = "Revoked $c from {$r['name']}";
    }
    db()->commit();
    foreach ($changes as $c) audit('permission.update', 'Role', null, $c);
    flash('success', $changes ? count($changes) . ' permission change(s) saved.' : 'No changes.');
    redirect('super/permissions.php');
}
$has = [];
foreach (qall('SELECT r.code AS role, p.code AS perm FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id') as $x) $has[$x['role']][$x['perm']] = true;
$counts = array_column(qall('SELECT role_id, COUNT(*) n FROM users GROUP BY role_id'), 'n', 'role_id');
$page_title = 'Permissions'; $active = 'permissions';
$crumbs = [['Super admin', null], ['Permissions', null]];
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Permissions</h1><div class="sub">Choose what each role can do. Changes apply on the user's next page load.</div></div></div>
<form method="post"><?= csrf_field() ?>
<div class="card flush table-wrap">
  <table class="table matrix">
    <tr><th>Permission</th><?php foreach ($roles as $r): ?><th><?= e($r['name']) ?><small class="muted" style="font-weight:400"><?= (int)($counts[$r['id']] ?? 0) ?> users</small></th><?php endforeach; ?></tr>
    <?php $mod = null; foreach ($perms as $p): if ($mod !== $p['module']): $mod = $p['module']; ?>
      <tr><td colspan="<?= count($roles) + 1 ?>" style="background:#fafafa"><span class="eyebrow" style="margin:0"><?= e($mod) ?></span></td></tr>
    <?php endif; ?>
      <tr><td><b><?= e($p['name']) ?></b><small class="muted"><?= e($p['code']) ?></small></td>
        <?php foreach ($roles as $r): $lock = in_array($p['code'], $locked[$r['code']] ?? [], true); ?>
          <td><input type="checkbox" name="grant[<?= e($r['code']) ?>][]" value="<?= e($p['code']) ?>" <?= !empty($has[$r['code']][$p['code']]) || $lock ? 'checked' : '' ?> <?= $lock ? 'disabled title="Always on for super admin"' : '' ?>></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?>
  </table>
</div>
<div class="btn-row" style="justify-content:flex-end;margin-top:14px"><a class="btn btn-outline" href="permissions.php">Discard changes</a><button class="btn">Save permissions</button></div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>
