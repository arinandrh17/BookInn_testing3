<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('audit.view');
$f = ['q' => trim($_GET['q'] ?? ''), 'user' => $_GET['user'] ?? '', 'action' => $_GET['action'] ?? '', 'from' => $_GET['from'] ?? '', 'to' => $_GET['to'] ?? ''];
$w = ['1=1']; $p = [];
if ($f['q'] !== '') { $w[] = '(l.details LIKE ? OR l.entity_ref LIKE ? OR l.action LIKE ?)'; array_push($p, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
if ($f['user'] !== '') { $w[] = 'l.user_id=?'; $p[] = (int)$f['user']; }
if ($f['action'] !== '') { $w[] = 'l.action LIKE ?'; $p[] = $f['action'] . '%'; }
if ($f['from'] !== '') { $w[] = 'DATE(l.created_at) >= ?'; $p[] = $f['from']; }
if ($f['to'] !== '') { $w[] = 'DATE(l.created_at) <= ?'; $p[] = $f['to']; }
$where = implode(' AND ', $w);
$total = (int)qval("SELECT COUNT(*) FROM audit_logs l WHERE $where", $p);
$per = 50; $page = max(1, (int)($_GET['page'] ?? 1)); $pages = max(1, (int)ceil($total / $per)); $page = min($page, $pages);
$logs = qall("SELECT l.*, us.name, us.staff_no, r.name AS role FROM audit_logs l LEFT JOIN users us ON us.id=l.user_id LEFT JOIN roles r ON r.id=us.role_id
              WHERE $where ORDER BY l.created_at DESC, l.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $p);
$people = qall('SELECT DISTINCT us.id, us.name FROM audit_logs l JOIN users us ON us.id=l.user_id ORDER BY us.name');
$groups = array_column(qall("SELECT DISTINCT SUBSTRING_INDEX(action, '.', 1) g FROM audit_logs ORDER BY g"), 'g');
$page_title = 'Audit trail'; $active = 'audit';
$crumbs = [['Super admin', null], ['Audit trail', null]];
include __DIR__ . '/../includes/header.php';
$qs = fn($extra) => '?' . http_build_query(array_merge($_GET, $extra));
?>
<div class="page-head"><div><h1>Audit trail</h1><div class="sub">Read-only record of sign-ins and every change made in the system.</div></div></div>
<form class="card" method="get" style="margin-bottom:14px">
  <div class="grid" style="grid-template-columns:2fr 1.2fr 1fr 1fr 1fr auto auto;gap:12px;align-items:end">
    <div class="field" style="margin:0"><label>Search</label><input name="q" value="<?= e($f['q']) ?>" placeholder="Booking, staff ID, detail…"></div>
    <div class="field" style="margin:0"><label>User</label><select name="user"><option value="">Everyone</option><?php foreach ($people as $pp): ?><option value="<?= $pp['id'] ?>" <?= (string)$f['user'] === (string)$pp['id'] ? 'selected' : '' ?>><?= e($pp['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>Area</label><select name="action"><option value="">All</option><?php foreach ($groups as $g): ?><option <?= $f['action'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>From</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field" style="margin:0"><label>To</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
    <a class="btn btn-outline" href="audit.php">Clear</a><button class="btn">Filter</button>
  </div>
</form>
<p class="muted"><?= $total ?> entries · page <?= $page ?> of <?= $pages ?></p>
<div class="card flush table-wrap">
  <table class="table">
    <tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Details</th><th>IP</th></tr>
    <?php foreach ($logs as $l): ?>
    <tr>
      <td style="white-space:nowrap"><?= fmt_dt($l['created_at']) ?></td>
      <td><?= $l['name'] ? '<b>' . e($l['name']) . '</b><small class="muted">' . e($l['role']) . ' · ' . e($l['staff_no']) . '</small>' : '<span class="muted">System</span>' ?></td>
      <td><span class="badge <?= str_starts_with($l['action'], 'login') ? 'badge-grey' : (preg_match('/delete|cancel|remove|deactivate|revoke|failed/', $l['action']) ? 'badge-red' : 'badge-dark') ?>"><?= e($l['action']) ?></span></td>
      <td><?= e($l['entity']) ?><small class="muted"><?= e($l['entity_ref']) ?></small></td>
      <td><?= e($l['details']) ?></td>
      <td class="muted"><?= e($l['ip_address']) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:24px">No entries.</td></tr><?php endif; ?>
  </table>
</div>
<?php if ($pages > 1): ?><div class="btn-row" style="justify-content:center;margin-top:14px">
  <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="<?= e($qs(['page' => $page - 1])) ?>">‹ Newer</a><?php endif; ?>
  <span class="muted">Page <?= $page ?> / <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e($qs(['page' => $page + 1])) ?>">Older ›</a><?php endif; ?>
</div><?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
