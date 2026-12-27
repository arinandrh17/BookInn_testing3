<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('booking.create');
$uidv = (int)$u['id'];
$b = qone('SELECT b.*, a.name AS acc, a.location FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id WHERE b.id=? AND b.user_id=?', [(int)($_GET['id'] ?? $_POST['id'] ?? 0), $uidv]);
if (!$b || !is_active_booking($b['status']) || $b['check_in'] <= date('Y-m-d')) {
    flash('error', 'This booking can no longer be changed online.');
    redirect('staff/bookings.php');
}
$paid = $b['status'] === 'confirmed';
$errors = [];
if (is_post()) {
    csrf_check();
    $acc = qone('SELECT * FROM accommodations WHERE id=?', [(int)$_POST['accommodation_id']]);
    $ci = $_POST['check_in'] ?? '';
    $g = $paid ? (int)$b['guests'] : (int)($_POST['guests'] ?? 1);
    $co = $paid ? date('Y-m-d', strtotime($ci . ' +' . $b['nights'] . ' days')) : ($_POST['check_out'] ?? '');
    if ($ci === $b['check_in'] && $co === $b['check_out'] && (int)$acc['id'] === (int)$b['accommodation_id'] && $g === (int)$b['guests']) {
        $errors[] = 'Nothing was changed.';
    } else {
        $errors = validate_booking($u, $acc, $ci, $co, $g, (int)$b['id'], false);
        if ($paid && nights_between($ci, $co) !== (int)$b['nights']) $errors[] = 'Paid bookings must keep the same number of nights (' . $b['nights'] . ').';
    }
    if (!$errors) {
        $nights = nights_between($ci, $co);
        $total = $paid ? $b['total_amount'] : $nights * $acc['price_per_night'];
        q('UPDATE bookings SET accommodation_id=?, check_in=?, check_out=?, nights=?, guests=?, total_amount=?, modified_count=modified_count+1, updated_at=NOW() WHERE id=?',
          [$acc['id'], $ci, $co, $nights, $g, $total, $b['id']]);
        q('INSERT INTO booking_changes (booking_id, changed_by, old_accommodation_id, new_accommodation_id, old_check_in, old_check_out, new_check_in, new_check_out, note) VALUES (?,?,?,?,?,?,?,?,?)',
          [$b['id'], $uidv, $b['accommodation_id'], $acc['id'], $b['check_in'], $b['check_out'], $ci, $co, $paid ? 'Changed after payment (same span)' : 'Changed before payment']);
        $desc = "{$b['acc']} " . fmt_range($b['check_in'], $b['check_out']) . " → {$acc['name']} " . fmt_range($ci, $co);
        audit('booking.modify', 'Booking', $b['booking_no'], $desc);
        notify($uidv, 'booking_modified', 'Booking updated · ' . $b['booking_no'], 'Your booking is now ' . $acc['name'] . ', ' . fmt_range($ci, $co) . '.' . ($paid ? '' : ' New total: ' . money($total) . '.'), 'staff/bookings.php', (int)$b['id'], false);
        if (!$paid) q("UPDATE notifications SET message=? WHERE booking_id=? AND type='payment_pending'", ["Pay " . money($total) . " for {$acc['name']} (" . fmt_range($ci, $co) . ") before the deadline or the booking will be released.", $b['id']]);
        flash('success', e($b['booking_no']) . ' was updated.');
        redirect('staff/bookings.php');
    }
}
$units = qall("SELECT * FROM accommodations WHERE status='active' ORDER BY name");
$page_title = 'Change booking'; $active = 'bookings';
$crumbs = [['My bookings & payment', 'staff/bookings.php'], ['Change ' . $b['booking_no'], null]];
include __DIR__ . '/../includes/header.php';
$ci = $_POST['check_in'] ?? $b['check_in']; $co = $_POST['check_out'] ?? $b['check_out'];
?>
<a href="<?= e(url('staff/bookings.php')) ?>">‹ Back to my bookings</a>
<h1 style="margin-top:6px">Change <?= e($b['booking_no']) ?></h1>
<div class="with-thumb" style="margin-bottom:14px"><?= photo_preview(['id' => $b['accommodation_id'], 'name' => $b['acc'], 'location' => $b['location']], 'md') ?><p class="muted" style="margin:0">Currently <?= e($b['acc']) ?>, <?= e($b['location']) ?> · <?= e(fmt_range($b['check_in'], $b['check_out'])) ?> · <?= $b['nights'] ?> nights · <?= badge($b['status']) ?></p></div>
<?php if ($errors): ?><div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="grid g-main-side" style="grid-template-columns:minmax(0,1fr) 340px">
  <form class="card" method="post">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>">
    <div class="field"><label>Accommodation</label><select name="accommodation_id">
      <?php foreach ($units as $a): ?><option value="<?= $a['id'] ?>" <?= (int)($_POST['accommodation_id'] ?? $b['accommodation_id']) === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?> — <?= e($a['location']) ?> (<?= money($a['price_per_night']) ?>/night, <?= $a['capacity'] ?> pax)</option><?php endforeach; ?>
    </select></div>
    <div class="grid g-2">
      <div class="field"><label>Check-in</label><input type="date" name="check_in" id="ci" value="<?= e($ci) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" max="<?= months_ahead_limit() ?>" required></div>
      <div class="field"><label>Check-out</label><input type="date" name="check_out" id="co" value="<?= e($co) ?>" <?= $paid ? 'readonly' : '' ?> required></div>
    </div>
    <?php if (!$paid): ?><div class="field" style="max-width:200px"><label>Guests</label><input type="number" name="guests" min="1" max="12" value="<?= (int)($_POST['guests'] ?? $b['guests']) ?>"></div><?php endif; ?>
    <div class="btn-row" style="justify-content:flex-end"><a class="btn btn-outline" href="<?= e(url('staff/bookings.php')) ?>">Cancel</a><button class="btn">Save changes</button></div>
  </form>
  <div class="card">
    <div class="eyebrow">What you can change</div>
    <?php if ($paid): ?>
      <p>This booking is <b>paid</b>. You can move it to other dates or another location, but it must keep the same length: <b><?= $b['nights'] ?> nights</b>. Check-out is set automatically.</p>
      <p class="muted">The amount already paid (<?= money($b['total_amount']) ?>) stays the same. No extra charge or refund applies.</p>
    <?php else: ?>
      <p>This booking is <b>not paid yet</b>, so you can change the unit, dates and guests freely. The total is recalculated.</p>
      <p class="muted">Your payment deadline does not change: <b data-countdown="<?= date('c', strtotime($b['payment_due_at'])) ?>"></b> left.</p>
    <?php endif; ?>
    <p class="muted">The usual rules still apply: no overlapping stays, max <?= setting('max_per_year', 3) ?> stays per unit per year, up to <?= setting('advance_months', 3) ?> months ahead.</p>
  </div>
</div>
<?php if ($paid): ?>
<script>
document.getElementById('ci').addEventListener('change', function () {
  var d = new Date(this.value + 'T00:00:00'); if (isNaN(d)) return;
  d.setDate(d.getDate() + <?= (int)$b['nights'] ?>);
  var m = ('0' + (d.getMonth() + 1)).slice(-2), day = ('0' + d.getDate()).slice(-2);
  document.getElementById('co').value = d.getFullYear() + '-' + m + '-' + day;
});
</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
