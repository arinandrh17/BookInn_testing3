<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_perm('notification.view');
if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'read_all') q('UPDATE notifications SET is_read=1 WHERE user_id=?', [$u['id']]);
    back('notifications.php');
}
if (!empty($_GET['open'])) {
    $n = qone('SELECT * FROM notifications WHERE id=? AND user_id=?', [(int)$_GET['open'], $u['id']]);
    if ($n) {
        q('UPDATE notifications SET is_read=1 WHERE id=?', [$n['id']]);
        redirect($n['link'] ?: 'notifications.php');
    }
}
$pinned = qall('SELECT * FROM notifications WHERE user_id=? AND is_pinned=1 ORDER BY created_at DESC', [$u['id']]);
$rest = qall('SELECT * FROM notifications WHERE user_id=? AND is_pinned=0 ORDER BY created_at DESC LIMIT 100', [$u['id']]);
$page_title = 'Notifications';
include __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h1>Notifications</h1><div class="sub">Pending payments stay pinned at the top until paid.</div></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-outline">Mark all as read</button></form></div>
<?php if ($pinned): ?>
  <div class="eyebrow" style="color:var(--orange-700)">Pinned</div>
  <div class="list" style="margin-bottom:20px">
  <?php foreach ($pinned as $n): ?>
    <a class="on" href="<?= e(url('notifications.php?open=' . $n['id'])) ?>"><div class="row1"><span><?= e($n['title']) ?></span><small><?= e(ago($n['created_at'])) ?></small></div><div class="row2"><?= e($n['message']) ?></div></a>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<div class="eyebrow">All notifications</div>
<div class="list">
  <?php if (!$rest): ?><div class="card empty">Nothing here yet.</div><?php endif; ?>
  <?php foreach ($rest as $n): ?>
    <a href="<?= e(url('notifications.php?open=' . $n['id'])) ?>"><div class="row1"><span><?= $n['is_read'] ? '' : '<span class="badge badge-orange" style="margin-right:6px">New</span>' ?><?= e($n['title']) ?></span><small><?= e(fmt_dt($n['created_at'])) ?></small></div><div class="row2"><?= e($n['message']) ?></div></a>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
