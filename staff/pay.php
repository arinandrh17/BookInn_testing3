<?php
/**
 * Simulated payment gateway. No real money is charged.
 * To connect a real gateway (e.g. FPX via Billplz / toyyibPay / Stripe), replace the POST handler
 * with a redirect to the provider and confirm the booking in the provider's callback.
 */
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('payment.create');
$b = qone('SELECT b.*, a.name AS acc, a.location FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id WHERE b.id=? AND b.user_id=?', [(int)($_GET['id'] ?? $_POST['id'] ?? 0), $u['id']]);
if (!$b) { flash('error', 'Booking not found.'); redirect('staff/bookings.php'); }
if ($b['status'] !== 'pending_payment') { flash('info', e($b['booking_no']) . ' does not need payment.'); redirect('staff/bookings.php'); }
if (strtotime($b['payment_due_at']) < time()) { $_SESSION['sched_at'] = 0; run_scheduler(); flash('error', 'The payment window has passed and the booking was released.'); redirect('staff/bookings.php?tab=cancelled'); }

if (is_post()) {
    csrf_check();
    $method = $_POST['method'] ?? '';
    $providers = ['FPX Online Banking' => $_POST['bank'] ?? 'Maybank2u', 'Credit/Debit Card' => 'Visa / Mastercard', 'E-wallet' => $_POST['wallet'] ?? 'DuitNow QR'];
    if (!isset($providers[$method])) { flash('error', 'Please choose a payment method.'); redirect('staff/pay.php?id=' . $b['id']); }
    $ref = 'PAY-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
    db()->beginTransaction();
    q('INSERT INTO payments (booking_id, reference, amount, method, provider, status, paid_at) VALUES (?,?,?,?,?,\'paid\',NOW())', [$b['id'], $ref, $b['total_amount'], $method, $providers[$method]]);
    q("UPDATE bookings SET status='confirmed', updated_at=NOW() WHERE id=?", [$b['id']]);
    q('UPDATE notifications SET is_pinned=0, is_read=1 WHERE booking_id=? AND type=\'payment_pending\'', [$b['id']]);
    db()->commit();
    notify((int)$u['id'], 'booking_confirmed', 'Booking confirmed · ' . $b['booking_no'],
        'Payment of ' . money($b['total_amount']) . " received for {$b['acc']} (" . fmt_range($b['check_in'], $b['check_out']) . "). Reference $ref.", 'staff/bookings.php', (int)$b['id']);
    audit('payment.create', 'Payment', $b['booking_no'], "Paid " . money($b['total_amount']) . " via $method ({$providers[$method]}) · $ref");
    flash('success', 'Payment successful. ' . e($b['booking_no']) . ' is confirmed. <a href="' . e(url('staff/receipt.php?id=' . $b['id'])) . '" target="_blank">Download receipt (PDF)</a>');
    redirect('staff/bookings.php');
}
$page_title = 'Payment'; $active = 'bookings';
$crumbs = [['My bookings & payment', 'staff/bookings.php'], ['Payment', null]];
include __DIR__ . '/../includes/header.php';
?>
<div class="gateway">
  <div class="gw-head"><div><b>BookInn Pay</b> · Secure checkout</div><small style="color:#bbb">Simulation – no real money is charged</small></div>
  <div class="gw-body">
    <div class="card-photo" style="margin:-22px -22px 16px;border-radius:0"><?= photo_preview(['id' => $b['accommodation_id'], 'name' => $b['acc'], 'location' => $b['location']], 'lg') ?></div>
    <div class="eyebrow">Paying for</div>
    <h2 style="margin-bottom:2px"><?= e($b['booking_no']) ?> · <?= e($b['acc']) ?></h2>
    <div class="muted"><?= e($b['location']) ?> · <?= e(fmt_range($b['check_in'], $b['check_out'])) ?> · <?= $b['nights'] ?> nights</div>
    <div class="btn-row" style="justify-content:space-between;margin:16px 0"><span>Amount</span><span class="total"><?= money($b['total_amount']) ?></span></div>
    <div class="alert alert-info">Complete within <b data-countdown="<?= date('c', strtotime($b['payment_due_at'])) ?>"></b> or the booking is released.</div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>">
      <label class="pay-opt"><input type="radio" name="method" value="FPX Online Banking" checked> FPX Online Banking
        <select name="bank" style="margin-left:auto;width:170px;height:36px"><option>Maybank2u</option><option>CIMB Clicks</option><option>Public Bank</option><option>RHB Now</option><option>Hong Leong Connect</option><option>Bank Islam</option></select></label>
      <label class="pay-opt"><input type="radio" name="method" value="E-wallet"> E-wallet
        <select name="wallet" style="margin-left:auto;width:170px;height:36px"><option>DuitNow QR</option><option>Touch 'n Go eWallet</option><option>GrabPay</option><option>Boost</option></select></label>
      <label class="pay-opt"><input type="radio" name="method" value="Credit/Debit Card"> Credit / debit card <span class="muted" style="margin-left:auto">Visa · Mastercard</span></label>
      <button class="btn btn-block" style="height:48px;margin-top:10px">Pay <?= money($b['total_amount']) ?></button>
      <p class="hint" style="text-align:center">By paying you confirm the booking under terms v<?= e($b['terms_version'] ?: setting('terms_version')) ?>. Staff cancellations are not refunded.</p>
    </form>
    <p style="text-align:center"><a href="<?= e(url('staff/bookings.php')) ?>">Cancel and return</a></p>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
