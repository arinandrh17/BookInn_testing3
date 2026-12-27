<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_login();
$terms = qall('SELECT t.*, us.name AS editor FROM terms t LEFT JOIN users us ON us.id=t.updated_by WHERE t.is_active=1 ORDER BY t.sort_order');
$labels = ['terms' => 'Terms & disclaimer', 'access_card' => 'Access cards', 'payment' => 'Payment', 'guideline' => 'Guidelines'];
$page_title = 'Terms & guidelines'; $active = 'help';
$crumbs = [['Help center', 'staff/help.php'], ['Terms & guidelines', null]];
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Booking terms &amp; guidelines</h1><div class="sub">Version <?= e(setting('terms_version')) ?> · updated <?= e(setting('terms_updated')) ?></div></div>
  <button class="btn btn-outline no-print" onclick="window.print()">Print</button></div>
<?php foreach ($terms as $t): ?>
  <div class="card" id="t<?= $t['id'] ?>">
    <div class="eyebrow"><?= e($labels[$t['category']] ?? $t['category']) ?></div>
    <h2><?= e($t['title']) ?></h2>
    <div class="terms-body"><?= e($t['content']) ?></div>
  </div>
<?php endforeach; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
