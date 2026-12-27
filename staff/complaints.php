<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('complaint.create');
$uidv = (int)$u['id'];
$cats = ['Facilities / repairs', 'Cleanliness', 'Access card', 'Billing', 'Noise', 'Other'];
// complaints are only open to current or past bookings
$eligible = qall("SELECT b.*, a.name AS acc FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id
                  WHERE b.user_id=? AND b.status IN ('confirmed','completed') AND b.check_in <= CURDATE() ORDER BY b.check_in DESC", [$uidv]);

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $bid = (int)($_POST['booking_id'] ?? 0);
        $ok = in_array($bid, array_map('intval', array_column($eligible, 'id')), true);
        $subject = trim($_POST['subject'] ?? ''); $msg = trim($_POST['message'] ?? ''); $cat = $_POST['category'] ?? 'Other';
        if (!$ok) flash('error', 'Complaints can only be raised for your current or past bookings.');
        elseif ($subject === '' || $msg === '') flash('error', 'Please fill in the subject and the details.');
        else {
            $no = next_number('complaints', 'complaint_no', 'C-', 100);
            q('INSERT INTO complaints (complaint_no, booking_id, user_id, category, subject, status, created_at, updated_at) VALUES (?,?,?,?,?,\'open\',NOW(),NOW())',
              [$no, $bid, $uidv, in_array($cat, $cats, true) ? $cat : 'Other', mb_substr($subject, 0, 160)]);
            $cid = (int)db()->lastInsertId();
            q('INSERT INTO complaint_messages (complaint_id, user_id, is_admin, message) VALUES (?,?,0,?)', [$cid, $uidv, $msg]);
            audit('complaint.create', 'Complaint', $no, 'Submitted complaint: ' . $subject);
            notify_role_perm('complaint.manage', 'complaint_new', "New complaint #$no", "{$u['name']}: $subject", 'admin/complaints.php?id=' . $cid);
            flash('success', "Complaint #$no submitted. The accommodation team will respond here.");
            redirect('staff/complaints.php?id=' . $cid);
        }
        redirect('staff/complaints.php');
    }
    if ($action === 'update') {
        $c = qone('SELECT * FROM complaints WHERE id=? AND user_id=?', [(int)$_POST['id'], $uidv]);
        $msg = trim($_POST['message'] ?? '');
        if (!$c) flash('error', 'Complaint not found.');
        elseif ($c['status'] === 'closed') flash('error', 'This complaint is closed. Please raise a new one if needed.');
        elseif ($msg === '') flash('error', 'Please write some information to add.');
        else {
            $reopen = $c['status'] === 'resolved';
            q('INSERT INTO complaint_messages (complaint_id, user_id, is_admin, message, status_change) VALUES (?,?,0,?,?)', [$c['id'], $uidv, $msg, $reopen ? 'Resolved → Open (reopened by staff)' : null]);
            q('UPDATE complaints SET updated_at=NOW()' . ($reopen ? ", status='open', resolved_at=NULL" : '') . ' WHERE id=?', [$c['id']]);
            audit('complaint.update', 'Complaint', $c['complaint_no'], 'Staff added information' . ($reopen ? ' (reopened)' : ''));
            notify_role_perm('complaint.manage', 'complaint_update', "Complaint #{$c['complaint_no']} updated", "{$u['name']} added information.", 'admin/complaints.php?id=' . $c['id']);
            flash('success', 'Complaint updated.');
        }
        redirect('staff/complaints.php?id=' . (int)$_POST['id']);
    }
}

$list = qall('SELECT c.*, b.booking_no, b.check_in, a.name AS acc FROM complaints c JOIN bookings b ON b.id=c.booking_id JOIN accommodations a ON a.id=b.accommodation_id
              WHERE c.user_id=? ORDER BY FIELD(c.status,"open","in_review","resolved","closed"), c.updated_at DESC', [$uidv]);
$sel = null;
if ($list) {
    $id = (int)($_GET['id'] ?? $list[0]['id']);
    foreach ($list as $c) if ((int)$c['id'] === $id) $sel = $c;
    $sel = $sel ?? $list[0];
    $msgs = qall('SELECT m.*, us.name FROM complaint_messages m LEFT JOIN users us ON us.id=m.user_id WHERE m.complaint_id=? ORDER BY m.created_at, m.id', [$sel['id']]);
}
$newFor = (int)($_GET['new'] ?? 0);
$page_title = 'Complaints'; $active = 'complaints';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Complaints</h1><button class="btn" data-open="newModal" <?= $eligible ? '' : 'disabled title="You need a current or past booking to raise a complaint"' ?>>+ New complaint</button></div>
<?php if (!$list): ?>
  <div class="card empty"><h2>No complaints yet</h2><p class="muted">Problem with a current or past stay? Raise it here so it can be tracked.</p></div>
<?php else: ?>
<div class="grid g-side-main">
  <div class="list">
    <?php foreach ($list as $c): ?>
      <a class="<?= (int)$c['id'] === (int)$sel['id'] ? 'on' : '' ?>" href="?id=<?= $c['id'] ?>">
        <div class="row1"><span>#<?= e($c['complaint_no']) ?> · <?= e($c['subject']) ?></span><?= cbadge($c['status']) ?></div>
        <div class="row2"><?= e($c['booking_no']) ?> · <?= e($c['acc']) ?> · <?= fmt_date($c['check_in'], 'M Y') ?></div>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-title"><h2>#<?= e($sel['complaint_no']) ?> · <?= e($sel['subject']) ?></h2><?= cbadge($sel['status']) ?></div>
    <p class="muted"><?= e($sel['booking_no']) ?> · <?= e($sel['acc']) ?> · <?= e($sel['category']) ?> · Submitted <?= fmt_date($sel['created_at']) ?></p>
    <?php foreach ($msgs as $m): ?>
      <div class="msg <?= $m['is_admin'] ? 'admin' : '' ?>">
        <div class="who"><?= $m['is_admin'] ? 'Admin · ' . e(explode(' ', $m['name'] ?? 'Admin')[0]) : 'You' ?> · <?= fmt_date($m['created_at'], 'j M Y, g:i a') ?></div>
        <?php if ($m['status_change']): ?><div class="sc">Status: <?= e($m['status_change']) ?></div><?php endif; ?>
        <div><?= nl2br(e($m['message'])) ?></div>
      </div>
    <?php endforeach; ?>
    <?php if ($sel['status'] !== 'closed'): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= $sel['id'] ?>">
      <div class="field"><label>Add information</label><textarea name="message" required placeholder="<?= $sel['status'] === 'resolved' ? 'Adding information will reopen this complaint.' : '' ?>"></textarea></div>
      <div class="btn-row" style="justify-content:flex-end"><button class="btn">Update complaint</button></div>
    </form>
    <?php else: ?><p class="muted">This complaint is closed.</p><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="modal <?= $newFor ? 'open' : '' ?>" id="newModal"><div class="modal-box">
  <div class="modal-head"><h2>New complaint</h2><button class="x" data-close><?= icon('x') ?></button></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="field"><label>Booking</label><select name="booking_id" required>
      <?php foreach ($eligible as $b): ?><option value="<?= $b['id'] ?>" <?= $newFor === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['booking_no']) ?> · <?= e($b['acc']) ?> · <?= e(fmt_range($b['check_in'], $b['check_out'])) ?></option><?php endforeach; ?>
    </select><div class="hint">Only current or past stays can have complaints.</div></div>
    <div class="field"><label>Category</label><select name="category"><?php foreach ($cats as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Subject</label><input name="subject" maxlength="160" required placeholder="e.g. Air-conditioning not working"></div>
    <div class="field"><label>Details</label><textarea name="message" required placeholder="What happened, where, and when?"></textarea></div>
    <div class="btn-row" style="justify-content:flex-end"><button type="button" class="btn btn-outline" data-close>Cancel</button><button class="btn">Submit complaint</button></div>
  </form>
</div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
