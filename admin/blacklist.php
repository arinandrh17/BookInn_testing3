<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('blacklist.manage');
$types = ['No-show', 'Property damage', 'Policy violation', 'Payment issue', 'Other'];

if (is_post()) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    if ($a === 'add') {
        preg_match('/\(([A-Z0-9]+)\)\s*$/i', trim($_POST['staff'] ?? ''), $mm);
        $sn = strtoupper($mm[1] ?? trim($_POST['staff'] ?? ''));
        $st = qone("SELECT us.* FROM users us JOIN roles r ON r.id=us.role_id WHERE (us.staff_no=? OR us.name=?) AND r.code='staff'", [$sn, trim($_POST['staff'] ?? '')]);
        $reason = trim($_POST['reason'] ?? ''); $until = $_POST['until'] ?: null; $type = in_array($_POST['reason_type'] ?? '', $types, true) ? $_POST['reason_type'] : 'Other';
        if (!$st) flash('error', 'Staff member not found. Pick a name from the list.');
        elseif ($reason === '') flash('error', 'Please give a reason.');
        elseif ($until && $until < date('Y-m-d')) flash('error', '“Until” must be today or later. Leave it empty for indefinite.');
        elseif (active_blacklist((int)$st['id'])) flash('error', e($st['name']) . ' is already blacklisted.');
        else {
            q('INSERT INTO blacklist (user_id, reason, reason_type, until_date, added_by) VALUES (?,?,?,?,?)', [$st['id'], $reason, $type, $until, uid()]);
            notify((int)$st['id'], 'blacklisted', 'Booking access restricted', 'You cannot make new bookings ' . ($until ? 'until ' . fmt_date($until) : 'until further notice') . ". Reason: $reason. Contact the accommodation team for help.", 'staff/help.php');
            audit('blacklist.add', 'Blacklist', $st['staff_no'], "Added {$st['name']} " . ($until ? 'until ' . fmt_date($until) : '(indefinite)') . " · $type");
            flash('success', e($st['name']) . ' was blacklisted.');
        }
    }
    if ($a === 'edit') {
        $bl = qone('SELECT bl.*, us.staff_no, us.name FROM blacklist bl JOIN users us ON us.id=bl.user_id WHERE bl.id=?', [(int)$_POST['id']]);
        if ($bl) {
            q('UPDATE blacklist SET reason=?, reason_type=?, until_date=? WHERE id=?', [trim($_POST['reason']), in_array($_POST['reason_type'], $types, true) ? $_POST['reason_type'] : 'Other', $_POST['until'] ?: null, $bl['id']]);
            audit('blacklist.update', 'Blacklist', $bl['staff_no'], "Edited entry for {$bl['name']}");
            flash('success', 'Blacklist entry updated.');
        }
    }
    if ($a === 'remove') {
        $bl = qone('SELECT bl.*, us.staff_no, us.name FROM blacklist bl JOIN users us ON us.id=bl.user_id WHERE bl.id=?', [(int)$_POST['id']]);
        if ($bl) {
            if ($bl['removed_at'] === null && ($bl['until_date'] === null || $bl['until_date'] >= date('Y-m-d'))) {
                q('UPDATE blacklist SET removed_at=NOW(), removed_by=? WHERE id=?', [uid(), $bl['id']]);
                notify((int)$bl['user_id'], 'blacklist_removed', 'Booking access restored', 'You can make bookings again.', 'staff/book.php');
                audit('blacklist.remove', 'Blacklist', $bl['staff_no'], "Removed {$bl['name']} from blacklist");
            } else {
                q('DELETE FROM blacklist WHERE id=?', [$bl['id']]);
                audit('blacklist.delete', 'Blacklist', $bl['staff_no'], "Deleted expired entry for {$bl['name']}");
            }
            flash('success', e($bl['name']) . ' removed from the blacklist.');
        }
    }
    redirect('admin/blacklist.php');
}

$f = ['q' => trim($_GET['q'] ?? ''), 'status' => $_GET['status'] ?? '', 'type' => $_GET['type'] ?? '', 'dur' => $_GET['dur'] ?? '', 'by' => $_GET['by'] ?? '', 'from' => $_GET['from'] ?? ''];
$w = ['1=1']; $p = [];
if ($f['q'] !== '') { $w[] = '(us.name LIKE ? OR us.staff_no LIKE ? OR bl.reason LIKE ?)'; array_push($p, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
if ($f['status'] === 'active') $w[] = 'bl.removed_at IS NULL AND (bl.until_date IS NULL OR bl.until_date >= CURDATE())';
if ($f['status'] === 'expired') $w[] = 'bl.removed_at IS NULL AND bl.until_date < CURDATE()';
if ($f['status'] === 'removed') $w[] = 'bl.removed_at IS NOT NULL';
if ($f['type'] !== '') { $w[] = 'bl.reason_type=?'; $p[] = $f['type']; }
if ($f['dur'] === 'temporary') $w[] = 'bl.until_date IS NOT NULL';
if ($f['dur'] === 'indefinite') $w[] = 'bl.until_date IS NULL';
if ($f['by'] !== '') { $w[] = 'bl.added_by=?'; $p[] = (int)$f['by']; }
if ($f['from'] !== '') { $w[] = 'bl.created_at >= ?'; $p[] = $f['from']; }
$rows = qall('SELECT bl.*, us.name, us.staff_no, ab.name AS by_name FROM blacklist bl JOIN users us ON us.id=bl.user_id LEFT JOIN users ab ON ab.id=bl.added_by
              WHERE ' . implode(' AND ', $w) . ' ORDER BY (bl.removed_at IS NULL AND (bl.until_date IS NULL OR bl.until_date >= CURDATE())) DESC, bl.created_at DESC', $p);
$total = (int)qval('SELECT COUNT(*) FROM blacklist');
$admins = qall("SELECT DISTINCT ab.id, ab.name FROM blacklist bl JOIN users ab ON ab.id=bl.added_by ORDER BY ab.name");
$staff = qall("SELECT us.name, us.staff_no FROM users us JOIN roles r ON r.id=us.role_id WHERE r.code='staff' AND us.status='active' ORDER BY us.name");

$page_title = 'Blacklist'; $active = 'blacklist';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Blacklist</h1></div>
<form class="card" method="get" style="margin-bottom:14px">
  <div class="grid" style="grid-template-columns:2fr .9fr 1.2fr 1fr 1fr 1.1fr auto;gap:12px;align-items:end">
    <div class="field" style="margin:0"><label>Search</label><input name="q" value="<?= e($f['q']) ?>" placeholder="Staff name, staff no. or reason"></div>
    <div class="field" style="margin:0"><label>Status</label><select name="status" data-autosubmit><option value="">All</option><?php foreach (['active' => 'Active', 'expired' => 'Expired', 'removed' => 'Removed'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>Reason type</label><select name="type" data-autosubmit><option value="">All</option><?php foreach ($types as $t): ?><option <?= $f['type'] === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>Duration</label><select name="dur" data-autosubmit><option value="">All</option><option value="temporary" <?= $f['dur'] === 'temporary' ? 'selected' : '' ?>>Temporary</option><option value="indefinite" <?= $f['dur'] === 'indefinite' ? 'selected' : '' ?>>Indefinite</option></select></div>
    <div class="field" style="margin:0"><label>Added by</label><select name="by" data-autosubmit><option value="">All</option><?php foreach ($admins as $ad): ?><option value="<?= $ad['id'] ?>" <?= (string)$f['by'] === (string)$ad['id'] ? 'selected' : '' ?>><?= e($ad['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>Added from</label><input type="date" name="from" value="<?= e($f['from']) ?>" onchange="this.form.submit()"></div>
    <a class="btn btn-outline" href="blacklist.php">Clear</a>
  </div>
</form>
<p class="muted">Showing <?= count($rows) ?> of <?= $total ?> entries</p>
<div class="grid g-main-form">
  <div class="card flush table-wrap">
    <table class="table"><tr><th>Staff</th><th>Reason</th><th>Added</th><th>Until</th><th>Status</th><th>Actions</th></tr>
      <?php foreach ($rows as $r):
        $st = $r['removed_at'] ? 'Removed' : (($r['until_date'] && $r['until_date'] < date('Y-m-d')) ? 'Expired' : 'Active'); ?>
      <tr>
        <td><b><?= e($r['name']) ?></b><small class="muted"><?= e($r['staff_no']) ?></small></td>
        <td><?= e($r['reason']) ?><small class="muted"><?= e($r['reason_type']) ?></small></td>
        <td><?= fmt_date($r['created_at']) ?><small class="muted">by <?= e($r['by_name'] ?? '—') ?></small></td>
        <td><?= $r['until_date'] ? fmt_date($r['until_date']) : 'Indefinite' ?></td>
        <td><span class="badge <?= $st === 'Active' ? 'badge-red' : 'badge-grey' ?>"><?= $st ?></span></td>
        <td><div class="actions">
          <button class="btn btn-outline btn-sm" data-open="editModal" data-fill='<?= e(json_encode(['id' => $r['id'], 'reason' => $r['reason'], 'reason_type' => $r['reason_type'], 'until' => $r['until_date'], 'who' => $r['name'] . ' (' . $r['staff_no'] . ')'])) ?>'>Edit</button>
          <form method="post" data-confirm="Remove <?= e($r['name']) ?> from the blacklist?"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-outline btn-sm">Remove</button></form>
        </div></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:24px">No entries.</td></tr><?php endif; ?>
    </table>
  </div>
  <form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h2>Add to blacklist</h2>
    <div class="field"><label>Staff</label><input name="staff" list="stafflist" placeholder="Search name or staff ID" required autocomplete="off">
      <datalist id="stafflist"><?php foreach ($staff as $s): ?><option value="<?= e($s['name'] . ' (' . $s['staff_no'] . ')') ?>"><?php endforeach; ?></datalist></div>
    <div class="field"><label>Reason type</label><select name="reason_type"><?php foreach ($types as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Reason</label><textarea name="reason" required></textarea></div>
    <div class="field"><label>Until</label><input type="date" name="until" min="<?= date('Y-m-d') ?>"><div class="hint">Leave empty for indefinite.</div></div>
    <p class="hint">Blacklisted staff can still log in and view, but cannot make new bookings.</p>
    <button class="btn btn-danger btn-block">Blacklist staff</button>
  </form>
</div>
<div class="modal" id="editModal"><div class="modal-box">
  <div class="modal-head"><h2>Edit entry</h2><button class="x" data-close><?= icon('x') ?></button></div>
  <p><b data-text="who"></b></p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id">
    <div class="field"><label>Reason type</label><select name="reason_type"><?php foreach ($types as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Reason</label><textarea name="reason" required></textarea></div>
    <div class="field"><label>Until</label><input type="date" name="until"><div class="hint">Leave empty for indefinite.</div></div>
    <div class="btn-row" style="justify-content:flex-end"><button type="button" class="btn btn-outline" data-close>Cancel</button><button class="btn">Save</button></div>
  </form>
</div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
