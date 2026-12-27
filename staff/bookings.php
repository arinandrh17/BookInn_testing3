<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('booking.view_own');
$uidv = (int)$u['id'];

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'cancel') {
        $b = qone('SELECT * FROM bookings WHERE id=? AND user_id=?', [(int)$_POST['id'], $uidv]);
        $reason = trim($_POST['reason'] ?? '');
        if (!$b || !is_active_booking($b['status'])) flash('error', 'This booking can no longer be cancelled.');
        elseif ($b['check_in'] <= date('Y-m-d')) flash('error', 'Stays that have already started cannot be cancelled online. Please contact the accommodation team.');
        elseif ($reason === '') flash('error', 'Please give a reason for cancelling.');
        else {
            $wasPaid = $b['status'] === 'confirmed';
            cancel_booking($b, $reason, false);
            flash('success', e($b['booking_no']) . ' was cancelled.' . ($wasPaid ? ' As per the booking terms, the payment is not refunded.' : ''));
        }
    }
    redirect('staff/bookings.php' . (isset($_GET['tab']) ? '?tab=' . urlencode($_GET['tab']) : ''));
}

$tab = $_GET['tab'] ?? 'upcoming';
$all = qall('SELECT b.*, a.name AS acc, a.location, (SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.id) AS paid_count
             FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id WHERE b.user_id=? ORDER BY b.check_in DESC', [$uidv]);
$today = date('Y-m-d');
$groups = ['upcoming' => [], 'past' => [], 'cancelled' => []];
foreach ($all as $b) {
    if (is_active_booking($b['status'])) $groups['upcoming'][] = $b;
    elseif ($b['status'] === 'completed') $groups['past'][] = $b;
    else $groups['cancelled'][] = $b;
}
$groups['upcoming'] = array_reverse($groups['upcoming']);
$pinned = array_values(array_filter($groups['upcoming'], fn($b) => $b['status'] === 'pending_payment'));

$page_title = 'My bookings & payment'; $active = 'bookings';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>My bookings &amp; payment</h1></div>

<?php foreach ($pinned as $p): ?>
  <div class="banner">
    <?= photo_preview(['id' => $p['accommodation_id'], 'name' => $p['acc'], 'location' => $p['location']], 'md') ?>
    <div style="flex:1;min-width:260px">
      <div class="eyebrow">Pinned · Payment pending</div>
      <h3 style="font-size:17px;margin:0"><?= e($p['booking_no']) ?> · <?= e($p['acc']) ?>, <?= e($p['location']) ?> · <?= e(fmt_range($p['check_in'], $p['check_out'])) ?></h3>
      <div><?= money($p['total_amount']) ?> · Pay within <b data-countdown="<?= date('c', strtotime($p['payment_due_at'])) ?>"><?= time_left($p['payment_due_at']) ?></b>, otherwise the booking is released.</div>
    </div>
    <div class="btn-row">
      <a class="btn btn-outline" href="<?= e(url('staff/modify.php?id=' . $p['id'])) ?>">Modify</a>
      <button class="btn btn-danger-outline" data-open="cancelModal" data-fill='<?= e(json_encode(['id' => $p['id'], 'ref' => $p['booking_no'] . ' · ' . $p['acc'], 'note' => 'No payment has been made, so nothing is charged. The locked dates are released.'])) ?>'>Cancel request</button>
      <a class="btn" href="<?= e(url('staff/pay.php?id=' . $p['id'])) ?>">Pay now</a>
    </div>
  </div>
<?php endforeach; ?>

<div class="tabs">
  <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled'] as $k => $l): ?>
    <a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?> (<?= count($groups[$k]) ?>)</a>
  <?php endforeach; ?>
</div>

<div class="card flush table-wrap">
<table class="table">
  <tr><th>Booking</th><th>Accommodation</th><th>Dates</th><th>Status</th><th>Payment</th><th>Actions</th></tr>
  <?php foreach ($groups[$tab] ?? [] as $b):
    $started = $b['check_in'] <= $today; ?>
  <tr>
    <td><b><?= e($b['booking_no']) ?></b></td>
    <td><div class="with-thumb"><?= photo_preview(['id' => $b['accommodation_id'], 'name' => $b['acc'], 'location' => $b['location']]) ?><div><b><?= e($b['acc']) ?></b><small class="muted"><?= e($b['location']) ?></small></div></div></td>
    <td><?= e(fmt_range($b['check_in'], $b['check_out'])) ?><small><?= $b['nights'] ?> nights · <?= (int)$b['guests'] ?> guest<?= $b['guests'] > 1 ? 's' : '' ?></small></td>
    <td><?= badge($b['status']) ?></td>
    <td><?php if ($b['status'] === 'pending_payment'): ?>Due in <b data-countdown="<?= date('c', strtotime($b['payment_due_at'])) ?>"><?= time_left($b['payment_due_at']) ?></b>
        <?php else: ?><?= e(payment_label($b)) ?><?php endif; ?><small><?= money($b['total_amount']) ?></small></td>
    <td><div class="actions">
      <?php if (is_active_booking($b['status']) && !$started): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('staff/modify.php?id=' . $b['id'])) ?>">Change dates/location</a>
        <button class="btn btn-outline btn-sm" data-open="cancelModal" data-fill='<?= e(json_encode(['id' => $b['id'], 'ref' => $b['booking_no'] . ' · ' . $b['acc'], 'note' => $b['status'] === 'confirmed' ? 'This booking is paid. Cancellations made by staff are NOT refunded (' . money($b['total_amount']) . ').' : 'No payment has been made, so nothing is charged. The locked dates are released.'])) ?>'>Cancel</button>
      <?php endif; ?>
      <?php if ($b['status'] === 'pending_payment'): ?><a class="btn btn-sm" href="<?= e(url('staff/pay.php?id=' . $b['id'])) ?>">Pay now</a><?php endif; ?>
      <?php if (in_array($b['status'], ['confirmed', 'completed']) && $started && can('complaint.create')): ?><a href="<?= e(url('staff/complaints.php?new=' . $b['id'])) ?>">Raise complaint</a><?php endif; ?>
      <?php if ($b['paid_count'] > 0): ?><a href="<?= e(url('staff/receipt.php?id=' . $b['id'])) ?>" target="_blank">Receipt (PDF)</a><?php endif; ?>
      <?php if (!empty($b['cancel_reason'])): ?><span class="inactive-txt"><?= e($b['cancel_reason']) ?></span><?php endif; ?>
    </div></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!($groups[$tab] ?? [])): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:30px">No <?= e($tab) ?> bookings.</td></tr><?php endif; ?>
</table>
</div>

<div class="modal" id="cancelModal"><div class="modal-box">
  <div class="modal-head"><h2>Cancel booking</h2><button class="x" data-close><?= icon('x') ?></button></div>
  <p><b data-text="ref"></b></p>
  <div class="alert alert-info" data-text="note"></div>
  <form method="post" data-confirm="Cancel this booking? This cannot be undone."><?= csrf_field() ?>
    <input type="hidden" name="action" value="cancel"><input type="hidden" name="id">
    <div class="field"><label>Reason</label><select name="reason" required><option value="">Choose a reason</option><option>Change of travel plans</option><option>Work commitment</option><option>Family emergency</option><option>Health reasons</option><option>Other</option></select></div>
    <div class="btn-row" style="justify-content:flex-end"><button type="button" class="btn btn-outline" data-close>Keep booking</button><button class="btn btn-danger">Cancel booking</button></div>
  </form>
</div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
