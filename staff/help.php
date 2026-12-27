<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('help.view');
$faqs = qall('SELECT * FROM faqs WHERE is_active=1 ORDER BY sort_order, id');
$terms = qall('SELECT id, title FROM terms WHERE is_active=1 ORDER BY sort_order');
$page_title = 'Help center'; $active = 'help';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Help center</h1><div class="sub">Booking guidelines, common questions and how to reach the accommodation team.</div></div></div>
<input type="search" placeholder="Search help articles…" data-filter="#faq" style="max-width:560px;margin-bottom:16px">
<div class="grid g-main-side" style="grid-template-columns:minmax(0,1fr) 300px">
  <div class="card flush faq" id="faq">
    <h2 style="padding:18px 18px 8px;margin:0">Frequently asked questions</h2>
    <?php foreach ($faqs as $i => $f): ?>
      <details <?= $i === 0 ? 'open' : '' ?> data-search="<?= e($f['question'] . ' ' . $f['answer']) ?>"><summary><?= e($f['question']) ?></summary><div><?= nl2br(e($f['answer'])) ?></div></details>
    <?php endforeach; ?>
  </div>
  <div>
    <div class="card">
      <h2>Booking guidelines</h2>
      <p class="muted">Current terms (v<?= e(setting('terms_version')) ?>, updated <?= e(setting('terms_updated')) ?>), set by the admin.</p>
      <?php foreach ($terms as $t): ?><div style="margin-bottom:6px"><a href="<?= e(url('staff/terms.php#t' . $t['id'])) ?>"><?= e($t['title']) ?></a></div><?php endforeach; ?>
    </div>
    <div class="card">
      <h2>Contact the accommodation team</h2>
      <div>Email: <a href="mailto:<?= e(setting('team_email')) ?>"><?= e(setting('team_email')) ?></a></div>
      <div>Phone: <?= e(setting('team_phone')) ?> · <?= e(setting('team_hours')) ?></div>
      <p class="hint">Problem with a current or past stay? Raise it under Complaints so it can be tracked.</p>
      <a class="btn btn-outline btn-block" href="<?= e(url('staff/complaints.php')) ?>">Go to Complaints</a>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
