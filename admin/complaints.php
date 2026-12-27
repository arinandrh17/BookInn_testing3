<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('complaint.manage');
$cats = ['Facilities / repairs', 'Cleanliness', 'Access card', 'Billing', 'Noise', 'Other'];

if (is_post()) {
    csrf_check();
    $c = qone('SELECT c.*, us.name AS uname FROM complaints c JOIN users us ON us.id=c.user_id WHERE c.id=?', [(int)$_POST['id']]);
    $msg = trim($_POST['message'] ?? ''); $st = $_POST['status'] ?? '';
    if (!$c) flash('error', 'Complaint not found.');
    elseif (!isset(COMPLAINT_STATUS[$st])) flash('error', 'Choose a status.');
    elseif ($msg === '' && $st === $c['status']) flash('error', 'Write a response or change the status.');
    else {
        $change = $st !== $c['status'] ? COMPLAINT_STATUS[$c['status']][0] . ' → ' . COMPLAINT_STATUS[$st][0] : null;
        q('INSERT INTO complaint_messages (complaint_id, user_id, is_admin, message, status_change) VALUES (?,?,1,?,?)', [$c['id'], uid(), $msg !== '' ? $msg : '(Status updated)', $change]);
        q('UPDATE complaints SET status=?, updated_at=NOW(), resolved_at=' . (in_array($st, ['resolved', 'closed']) ? 'COALESCE(resolved_at, NOW())' : 'NULL') . ' WHERE id=?', [$st, $c['id']]);
        notify((int)$c['user_id'], 'complaint_update', "Complaint #{$c['complaint_no']} updated",
            ($msg !== '' ? 'Admin replied: ' . mb_strimwidth($msg, 0, 160, '…') : 'Status changed') . ($change ? " (Status: $change)" : ''), 'staff/complaints.php?id=' . $c['id']);
        audit($change ? 'complaint.status' : 'complaint.respond', 'Complaint', $c['complaint_no'], $change ? "Status $change" : 'Responded to staff');
        flash('success', 'Response sent to ' . e($c['uname']) . '.');
    }
    redirect('admin/complaints.php?' . http_build_query(array_merge($_GET, ['id' => (int)$_POST['id']])));
}

$f = ['q' => trim($_GET['q'] ?? ''), 'status' => $_GET['status'] ?? '', 'category' => $_GET['category'] ?? '', 'acc' => $_GET['acc'] ?? '', 'from' => $_GET['from'] ?? ''];
$w = ['1=1']; $p = [];
if ($f['q'] !== '') { $w[] = '(c.complaint_no LIKE ? OR us.name LIKE ? OR c.subject LIKE ? OR us.staff_no LIKE ?)'; array_push($p, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
if ($f['status'] !== '') { $w[] = 'c.status=?'; $p[] = $f['status']; }
if ($f['category'] !== '') { $w[] = 'c.category=?'; $p[] = $f['category']; }
if ($f['acc'] !== '') { $w[] = 'b.accommodation_id=?'; $p[] = (int)$f['acc']; }
if ($f['from'] !== '') { $w[] = 'c.created_at >= ?'; $p[] = $f['from']; }
$list = qall('SELECT c.*, us.name AS uname, us.staff_no, b.booking_no, b.check_in, b.check_out, a.name AS acc FROM complaints c JOIN users us ON us.id=c.user_id
              JOIN bookings b ON b.id=c.booking_id JOIN accommodations a ON a.id=b.accommodation_id WHERE ' . implode(' AND ', $w) . '
              ORDER BY FIELD(c.status,"open","in_review","resolved","closed"), c.created_at DESC', $p);
$total = (int)qval('SELECT COUNT(*) FROM complaints');
$sel = null;
foreach ($list as $c) if ((int)$c['id'] === (int)($_GET['id'] ?? 0)) $sel = $c;
$sel = $sel ?? ($list[0] ?? null);
$msgs = $sel ? qall('SELECT m.*, us.name FROM complaint_messages m LEFT JOIN users us ON us.id=m.user_id WHERE m.complaint_id=? ORDER BY m.created_at, m.id', [$sel['id']]) : [];

$page_title = 'Complaints'; $active = 'a-complaints';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Complaints</h1></div>
<form class="card" method="get" style="margin-bottom:14px">
  <div class="grid" style="grid-template-columns:2.2fr 1fr 1.2fr 1.3fr 1.1fr auto;gap:12px;align-items:end">
    <div class="field" style="margin:0"><label>Search</label><input name="q" value="<?= e($f['q']) ?>" placeholder="Complaint ID, staff name or subject"></div>
    <div class="field" style="margin:0"><label>Status</label><select name="status" data-autosubmit><option value="">All</option><?php foreach (COMPLAINT_STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>Category</label><select name="category" data-autosubmit><option value="">All</option><?php foreach ($cats as $c): ?><option <?= $f['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>Accommodation</label><select name="acc" data-autosubmit><option value="">All</option><?php foreach (accommodations() as $a): ?><option value="<?= $a['id'] ?>" <?= (string)$f['acc'] === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="margin:0"><label>Submitted from</label><input type="date" name="from" value="<?= e($f['from']) ?>" onchange="this.form.submit()"></div>
    <a class="btn btn-outline" href="complaints.php">Clear</a>
  </div>
</form>
<p class="muted">Showing <?= count($list) ?> of <?= $total ?> complaints</p>
<?php if (!$list): ?><div class="card empty">No complaints match these filters.</div><?php else: ?>
<div class="grid g-side-main" style="grid-template-columns:340px minmax(0,1fr)">
  <div class="list">
    <?php foreach ($list as $c): ?>
      <a class="<?= (int)$c['id'] === (int)$sel['id'] ? 'on' : '' ?>" href="?<?= e(http_build_query(array_merge($_GET, ['id' => $c['id']]))) ?>">
        <div class="row1"><span>#<?= e($c['complaint_no']) ?> · <?= e($c['subject']) ?></span><?= cbadge($c['status']) ?></div>
        <div class="row2"><?= e($c['uname']) ?> · <?= e($c['acc']) ?> · <?= e($c['category']) ?> · <?= e(ago($c['created_at'])) ?></div>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-title"><h2>#<?= e($sel['complaint_no']) ?> · <?= e($sel['subject']) ?></h2><?= cbadge($sel['status']) ?></div>
    <p class="muted"><?= e($sel['uname']) ?> (<?= e($sel['staff_no']) ?>) · <?= e($sel['booking_no']) ?> · <?= e($sel['acc']) ?> · <?= e(fmt_range($sel['check_in'], $sel['check_out'])) ?> · <?= e($sel['category']) ?></p>
    <?php foreach ($msgs as $m): ?>
      <div class="msg <?= $m['is_admin'] ? 'admin' : '' ?>">
        <div class="who"><?= $m['is_admin'] ? 'Admin · ' . e($m['name'] ?? '') : e($m['name'] ?? 'Staff') ?> · <?= fmt_dt($m['created_at']) ?></div>
        <?php if ($m['status_change']): ?><div class="sc">Status: <?= e($m['status_change']) ?></div><?php endif; ?>
        <div><?= nl2br(e($m['message'])) ?></div>
      </div>
    <?php endforeach; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $sel['id'] ?>">
      <div class="field"><label>Response to staff</label><textarea name="message" placeholder="Write a response…"></textarea></div>
      <div class="btn-row" style="justify-content:space-between;align-items:flex-end">
        <div class="field" style="margin:0;width:180px"><label>Status</label><select name="status"><?php foreach (COMPLAINT_STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= ($sel['status'] === 'open' ? 'in_review' : $sel['status']) === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <button class="btn">Send response &amp; update</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
