<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('booking.view_all', 'terms.manage');
$tab = $_GET['tab'] ?? (can('booking.view_all') ? 'all' : 'terms');

function bump_terms_version(): void
{
    $v = setting('terms_version', '1.0');
    [$maj, $min] = array_map('intval', explode('.', $v . '.0'));
    $nv = $maj . '.' . ($min + 1);
    q("UPDATE settings SET setting_value=? WHERE setting_key='terms_version'", [$nv]);
    q("UPDATE settings SET setting_value=? WHERE setting_key='terms_updated'", [date('j M Y')]);
    q('UPDATE terms SET version=? WHERE is_active=1', [$nv]);
}

if (is_post()) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    if ($a === 'cancel' && can('booking.cancel_admin')) {
        $b = qone('SELECT * FROM bookings WHERE id=?', [(int)$_POST['id']]);
        $reason = trim($_POST['reason'] ?? '');
        if (!$b || !is_active_booking($b['status'])) flash('error', 'This booking is no longer active.');
        elseif ($reason === '') flash('error', 'Please enter a reason.');
        else { cancel_booking($b, $reason, true); flash('success', e($b['booking_no']) . ' cancelled' . ($b['status'] === 'confirmed' ? ' and refunded in full.' : '. The locked dates were released.')); }
        back('admin/bookings.php');
    }
    if (can('terms.manage')) {
        if ($a === 'term_save') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [$_POST['category'] ?? 'terms', trim($_POST['title'] ?? ''), trim($_POST['content'] ?? ''), (int)($_POST['sort_order'] ?? 0), !empty($_POST['is_active']) ? 1 : 0, uid()];
            if ($data[1] === '' || $data[2] === '') { flash('error', 'Title and content are required.'); redirect('admin/bookings.php?tab=terms'); }
            if ($id) { q('UPDATE terms SET category=?, title=?, content=?, sort_order=?, is_active=?, updated_by=?, updated_at=NOW() WHERE id=?', array_merge($data, [$id])); audit('terms.update', 'Terms', $data[1], 'Edited terms section'); }
            else { q('INSERT INTO terms (category, title, content, sort_order, is_active, updated_by) VALUES (?,?,?,?,?,?)', $data); audit('terms.create', 'Terms', $data[1], 'Added terms section'); }
            bump_terms_version();
            flash('success', 'Terms saved. Version is now v' . e(qval("SELECT setting_value FROM settings WHERE setting_key='terms_version'")) . '. New bookings will accept this version.');
        }
        if ($a === 'term_delete') {
            $t = qone('SELECT * FROM terms WHERE id=?', [(int)$_POST['id']]);
            if ($t) { q('DELETE FROM terms WHERE id=?', [$t['id']]); bump_terms_version(); audit('terms.delete', 'Terms', $t['title'], 'Deleted terms section'); flash('success', 'Section deleted.'); }
        }
        if ($a === 'faq_save') {
            $id = (int)($_POST['id'] ?? 0);
            $d = [trim($_POST['question'] ?? ''), trim($_POST['answer'] ?? ''), (int)($_POST['sort_order'] ?? 0), !empty($_POST['is_active']) ? 1 : 0];
            if ($d[0] && $d[1]) {
                if ($id) q('UPDATE faqs SET question=?, answer=?, sort_order=?, is_active=? WHERE id=?', array_merge($d, [$id]));
                else q('INSERT INTO faqs (question, answer, sort_order, is_active) VALUES (?,?,?,?)', $d);
                audit('guideline.update', 'FAQ', mb_substr($d[0], 0, 60), $id ? 'Edited FAQ' : 'Added FAQ');
                flash('success', 'FAQ saved.');
            }
        }
        if ($a === 'faq_delete') { q('DELETE FROM faqs WHERE id=?', [(int)$_POST['id']]); audit('guideline.delete', 'FAQ', (string)(int)$_POST['id'], 'Deleted FAQ'); flash('success', 'FAQ deleted.'); }
        if ($a === 'settings') {
            foreach (['team_email', 'team_phone', 'team_hours', 'lock_minutes', 'payment_window_hours', 'advance_months', 'max_per_year'] as $k) {
                if (isset($_POST[$k])) q('UPDATE settings SET setting_value=? WHERE setting_key=?', [trim($_POST[$k]), $k]);
            }
            audit('settings.update', 'Settings', 'Booking guidelines', 'Updated booking rules / contact details');
            flash('success', 'Booking guidelines updated.');
        }
    }
    redirect('admin/bookings.php?tab=terms');
}

$page_title = 'Bookings'; $active = 'a-bookings';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Bookings</h1><?php if (can('report.export')): ?><a href="<?= e(url('reports/summary.php?' . http_build_query(array_intersect_key($_GET, array_flip(['from', 'to', 'acc', 'loc', 'staff', 'dept', 'pay', 'status']))))) ?>" style="font-weight:600">Export in Summary ›</a><?php endif; ?></div>
<div class="tabs">
  <?php if (can('booking.view_all')): ?><a class="<?= $tab === 'all' ? 'on' : '' ?>" href="?tab=all">All bookings</a><?php endif; ?>
  <?php if (can('terms.manage')): ?><a class="<?= $tab === 'terms' ? 'on' : '' ?>" href="?tab=terms">Booking terms &amp; guidelines</a><?php endif; ?>
</div>

<?php if ($tab === 'all' && can('booking.view_all')):
  require __DIR__ . '/../includes/booking_filters.php';
  [$where, $params, $f] = booking_filters($_GET);
  $rows = qall("SELECT b.*, (SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.id) AS paid_count, us.name AS uname, us.staff_no, d.name AS dept, a.name AS acc, a.location FROM bookings b JOIN users us ON us.id=b.user_id
                LEFT JOIN departments d ON d.id=us.department_id JOIN accommodations a ON a.id=b.accommodation_id WHERE $where ORDER BY b.check_in, b.id LIMIT 500", $params);
  $activeCount = count(array_filter($rows, fn($r) => is_active_booking($r['status'])));
  include __DIR__ . '/../includes/booking_filter_form.php'; ?>
  <div class="card flush">
    <div style="padding:16px 16px 6px"><h2 style="margin:0">Results · <?= count($rows) ?> booking<?= count($rows) == 1 ? '' : 's' ?> · <?= $activeCount ?> active</h2></div>
    <div class="table-wrap"><table class="table">
      <tr><th>Booking ID</th><th>Staff name</th><th>Accommodation</th><th>Dates</th><th>Status</th><th>Payment</th><th>Actions</th></tr>
      <?php foreach ($rows as $b): ?>
      <tr>
        <td><b><?= e($b['booking_no']) ?></b></td>
        <td><?= e($b['uname']) ?><small class="muted"><?= e($b['staff_no']) ?> · <?= e($b['dept']) ?></small></td>
        <td><div class="with-thumb"><?= photo_preview(['id' => $b['accommodation_id'], 'name' => $b['acc'], 'location' => $b['location']]) ?><div><?= e($b['acc']) ?><small class="muted"><?= e($b['location']) ?></small></div></div></td>
        <td><?= e(fmt_range($b['check_in'], $b['check_out'])) ?><small class="muted"><?= $b['nights'] ?> nights · <?= money($b['total_amount']) ?></small></td>
        <td><?= badge($b['status']) ?></td>
        <td><?= e(payment_label($b)) ?></td>
        <td><div class="actions">
          <?php if (is_active_booking($b['status']) && can('booking.cancel_admin')): ?>
            <button class="btn btn-danger-outline btn-sm" data-open="cancelModal" data-fill='<?= e(json_encode(['id' => $b['id'], 'ref' => $b['booking_no'] . ' · ' . $b['uname'] . ' · ' . $b['acc'] . ' · ' . fmt_range($b['check_in'], $b['check_out']),
              'note' => $b['status'] === 'confirmed' ? 'This booking is paid. Because the admin is cancelling, the staff member is refunded in full (' . money($b['total_amount']) . ').' : 'No payment has been made, so nothing is charged. The locked dates are released.'])) ?>'>Cancel</button>
          <?php else: ?><span class="inactive-txt"><?= is_active_booking($b['status']) ? '' : 'Inactive' ?></span><?php endif; ?>
          <?php if ($b['paid_count'] > 0): ?><a href="<?= e(url('staff/receipt.php?id=' . $b['id'])) ?>" target="_blank" class="inactive-txt">Receipt</a><?php endif; ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:30px">No bookings match these filters.</td></tr><?php endif; ?>
    </table></div>
  </div>
  <div class="modal" id="cancelModal"><div class="modal-box">
    <div class="modal-head"><h2>Cancel booking</h2><button class="x" data-close><?= icon('x') ?></button></div>
    <p><b data-text="ref"></b></p><div class="alert alert-info" data-text="note"></div>
    <form method="post" data-confirm="Cancel this booking and notify the staff member?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id">
      <div class="field"><label>Cancellation reason</label><input name="reason" required placeholder="e.g. Maintenance (admin): burst pipe"></div>
      <div class="btn-row" style="justify-content:flex-end"><button type="button" class="btn btn-outline" data-close>Keep booking</button><button class="btn btn-danger">Cancel booking</button></div>
    </form>
  </div></div>

<?php elseif ($tab === 'terms' && can('terms.manage')):
  $terms = qall('SELECT t.*, us.name AS editor FROM terms t LEFT JOIN users us ON us.id=t.updated_by ORDER BY t.sort_order, t.id');
  $faqs = qall('SELECT * FROM faqs ORDER BY sort_order, id');
  $cats = ['terms' => 'Terms & disclaimer', 'access_card' => 'Access card policy', 'payment' => 'Payment', 'guideline' => 'Guideline']; ?>
  <div class="grid g-main-side" style="grid-template-columns:minmax(0,1fr) 340px">
    <div>
      <div class="card">
        <div class="card-title"><div><h2>Terms &amp; disclaimers</h2><div class="muted">Shown to staff before every booking. Current version <b>v<?= e(setting('terms_version')) ?></b> · updated <?= e(setting('terms_updated')) ?></div></div>
          <button class="btn btn-sm" data-open="termModal" data-fill='<?= e(json_encode(['id' => '', 'title' => '', 'content' => '', 'category' => 'terms', 'sort_order' => count($terms) + 1, 'is_active' => 1])) ?>'>+ Add section</button></div>
        <?php foreach ($terms as $t): ?>
          <div style="border:1px solid var(--line);border-radius:9px;padding:14px;margin-bottom:10px;<?= $t['is_active'] ? '' : 'opacity:.55' ?>">
            <div class="btn-row" style="justify-content:space-between"><div><span class="badge badge-grey"><?= e($cats[$t['category']] ?? $t['category']) ?></span> <b style="margin-left:6px"><?= e($t['title']) ?></b><?= $t['is_active'] ? '' : ' <span class="badge badge-outline">Hidden</span>' ?></div>
              <div class="btn-row"><button class="btn btn-outline btn-sm" data-open="termModal" data-fill='<?= e(json_encode(['id' => $t['id'], 'title' => $t['title'], 'content' => $t['content'], 'category' => $t['category'], 'sort_order' => $t['sort_order'], 'is_active' => (int)$t['is_active']])) ?>'>Edit</button>
                <form method="post" data-confirm="Delete this section?"><?= csrf_field() ?><input type="hidden" name="action" value="term_delete"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-danger-outline btn-sm">Delete</button></form></div></div>
            <div class="terms-body" style="margin-top:8px;font-size:13.5px"><?= e($t['content']) ?></div>
            <small class="muted">Last edited by <?= e($t['editor'] ?? '—') ?> · <?= fmt_dt($t['updated_at']) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="card">
        <div class="card-title"><h2>Help center FAQ</h2><button class="btn btn-sm btn-dark" data-open="faqModal" data-fill='<?= e(json_encode(['id' => '', 'question' => '', 'answer' => '', 'sort_order' => count($faqs) + 1, 'is_active' => 1])) ?>'>+ Add FAQ</button></div>
        <table class="table"><tr><th>#</th><th>Question</th><th>Visible</th><th></th></tr>
          <?php foreach ($faqs as $f): ?><tr><td><?= (int)$f['sort_order'] ?></td><td><b><?= e($f['question']) ?></b><small class="muted"><?= e(mb_strimwidth($f['answer'], 0, 110, '…')) ?></small></td><td><?= $f['is_active'] ? 'Yes' : 'No' ?></td>
            <td><div class="actions"><button class="btn btn-outline btn-sm" data-open="faqModal" data-fill='<?= e(json_encode($f)) ?>'>Edit</button>
              <form method="post" data-confirm="Delete this FAQ?"><?= csrf_field() ?><input type="hidden" name="action" value="faq_delete"><input type="hidden" name="id" value="<?= $f['id'] ?>"><button class="btn btn-danger-outline btn-sm">Delete</button></form></div></td></tr><?php endforeach; ?>
        </table>
      </div>
    </div>
    <form class="card" method="post" style="position:sticky;top:88px"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
      <h2>Booking guidelines</h2><p class="muted">Rules enforced by the system when staff book.</p>
      <div class="field"><label>Payment window (hours)</label><input type="number" name="payment_window_hours" min="1" max="72" value="<?= e(setting('payment_window_hours')) ?>"></div>
      <div class="field"><label>Book ahead (months)</label><input type="number" name="advance_months" min="1" max="12" value="<?= e(setting('advance_months')) ?>"></div>
      <div class="field"><label>Max stays per unit per year</label><input type="number" name="max_per_year" min="1" max="20" value="<?= e(setting('max_per_year')) ?>"></div>
      <div class="field"><label>Temporary date hold (minutes)</label><input type="number" name="lock_minutes" min="5" max="60" value="<?= e(setting('lock_minutes')) ?>"></div>
      <div class="field"><label>Team email</label><input type="email" name="team_email" value="<?= e(setting('team_email')) ?>"></div>
      <div class="field"><label>Team phone</label><input name="team_phone" value="<?= e(setting('team_phone')) ?>"></div>
      <div class="field"><label>Office hours</label><input name="team_hours" value="<?= e(setting('team_hours')) ?>"></div>
      <button class="btn btn-block">Save guidelines</button>
    </form>
  </div>
  <div class="modal" id="termModal"><div class="modal-box wide">
    <div class="modal-head"><h2>Terms section</h2><button class="x" data-close><?= icon('x') ?></button></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="term_save"><input type="hidden" name="id">
      <div class="grid g-3"><div class="field" style="grid-column:span 2"><label>Title</label><input name="title" required></div>
        <div class="field"><label>Category</label><select name="category"><?php foreach ($cats as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div></div>
      <div class="field"><label>Content</label><textarea name="content" rows="12" style="min-height:260px" required></textarea></div>
      <div class="btn-row"><div class="field" style="width:120px;margin:0"><label>Order</label><input type="number" name="sort_order"></div>
        <label class="check" style="margin-top:22px"><input type="checkbox" name="is_active" value="1"> Visible to staff</label></div>
      <p class="hint">Saving increases the terms version. Staff accept the latest version on their next booking.</p>
      <div class="btn-row" style="justify-content:flex-end"><button type="button" class="btn btn-outline" data-close>Cancel</button><button class="btn">Save section</button></div>
    </form>
  </div></div>
  <div class="modal" id="faqModal"><div class="modal-box">
    <div class="modal-head"><h2>FAQ</h2><button class="x" data-close><?= icon('x') ?></button></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="faq_save"><input type="hidden" name="id">
      <div class="field"><label>Question</label><input name="question" required></div>
      <div class="field"><label>Answer</label><textarea name="answer" rows="5" required></textarea></div>
      <div class="btn-row"><div class="field" style="width:120px;margin:0"><label>Order</label><input type="number" name="sort_order"></div><label class="check" style="margin-top:22px"><input type="checkbox" name="is_active" value="1"> Visible</label></div>
      <div class="btn-row" style="justify-content:flex-end;margin-top:12px"><button type="button" class="btn btn-outline" data-close>Cancel</button><button class="btn">Save FAQ</button></div>
    </form>
  </div></div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
