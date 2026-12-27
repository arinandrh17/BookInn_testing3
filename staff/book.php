<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('booking.create');
$uidv = (int)$u['id'];
$step = (int)($_GET['step'] ?? 1);

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'lock') {
        $acc = qone('SELECT * FROM accommodations WHERE id=?', [(int)($_POST['accommodation_id'] ?? 0)]);
        $ci = $_POST['check_in'] ?? ''; $co = $_POST['check_out'] ?? ''; $g = (int)($_POST['guests'] ?? 1);
        $err = validate_booking($u, $acc, $ci, $co, $g);
        if ($err) { flash('error', '<ul><li>' . implode('</li><li>', array_map('e', $err)) . '</li></ul>'); redirect('staff/book.php?' . http_build_query(['check_in' => $ci, 'check_out' => $co, 'guests' => $g])); }
        create_lock($uidv, (int)$acc['id'], $ci, $co, $g);
        redirect('staff/book.php?step=2');
    }
    if ($action === 'release') {
        q('DELETE FROM date_locks WHERE user_id=?', [$uidv]);
        redirect('staff/book.php?' . http_build_query(['check_in' => $_POST['check_in'] ?? '', 'check_out' => $_POST['check_out'] ?? '', 'guests' => $_POST['guests'] ?? 1]));
    }
    if ($action === 'submit') {
        $lock = qone('SELECT * FROM date_locks WHERE user_id=? AND expires_at > NOW() AND booking_id IS NULL', [$uidv]);
        if (!$lock) { flash('error', 'Your temporary hold expired. Please choose your dates again.'); redirect('staff/book.php'); }
        if (empty($_POST['accept'])) { flash('error', 'Please accept the booking terms and disclaimer to continue.'); redirect('staff/book.php?step=2'); }
        $acc = qone('SELECT * FROM accommodations WHERE id=?', [$lock['accommodation_id']]);
        $err = validate_booking($u, $acc, $lock['check_in'], $lock['check_out'], (int)$lock['guests']);
        if ($err) { flash('error', '<ul><li>' . implode('</li><li>', array_map('e', $err)) . '</li></ul>'); redirect('staff/book.php'); }
        $nights = nights_between($lock['check_in'], $lock['check_out']);
        $total = $nights * (float)$acc['price_per_night'];
        $no = next_number('bookings', 'booking_no', 'BK-', 20000);
        $hours = (int)setting('payment_window_hours', 24);
        db()->beginTransaction();
        q("INSERT INTO bookings (booking_no, user_id, accommodation_id, check_in, check_out, nights, guests, total_amount, status, payment_due_at, terms_version, terms_accepted_at, created_at)
           VALUES (?,?,?,?,?,?,?,?, 'pending_payment', DATE_ADD(NOW(), INTERVAL $hours HOUR), ?, NOW(), NOW())",
          [$no, $uidv, $acc['id'], $lock['check_in'], $lock['check_out'], $nights, $lock['guests'], $total, setting('terms_version', '1.0')]);
        $bid = (int)db()->lastInsertId();
        q('DELETE FROM date_locks WHERE user_id=?', [$uidv]);
        db()->commit();
        notify($uidv, 'payment_pending', "Payment pending · $no", "Pay " . money($total) . " for {$acc['name']} (" . fmt_range($lock['check_in'], $lock['check_out']) . ") within $hours hours or the booking will be released.", 'staff/pay.php?id=' . $bid, $bid, true);
        audit('booking.create', 'Booking', $no, "Locked {$acc['name']} " . fmt_range($lock['check_in'], $lock['check_out']) . ' and submitted booking');
        redirect('staff/book.php?step=3&id=' . $bid);
    }
}

$page_title = 'New booking'; $active = 'home';
$crumbs = [['Home', 'staff/home.php'], ['New booking', null]];
include __DIR__ . '/../includes/header.php';
$stepNames = [1 => 'Dates & unit', 2 => 'Terms', 3 => 'Lock & pay'];
?>
<a href="<?= e(url('staff/home.php')) ?>">‹ Back to home</a>
<h1 style="margin-top:6px">New booking</h1>
<div class="steps"><?php foreach ($stepNames as $i => $n): ?><span class="step <?= $i === $step ? 'on' : ($i < $step ? 'done' : '') ?>"><?= $i ?> <?= $n ?></span><?php endforeach; ?></div>

<?php if ($u['blacklist']): ?>
  <div class="card empty"><h2>Booking restricted</h2><p class="muted">Your account is blacklisted<?= $u['blacklist']['until_date'] ? ' until ' . e(fmt_date($u['blacklist']['until_date'])) : '' ?>. You can still sign in and view your bookings, but you cannot make new ones.</p>
  <a class="btn btn-outline" href="<?= e(url('staff/help.php')) ?>">Contact the accommodation team</a></div>
<?php include __DIR__ . '/../includes/footer.php'; exit; endif; ?>

<?php if ($step === 1):
  $today = date('Y-m-d'); $limit = months_ahead_limit();
  $ci = $_GET['check_in'] ?? date('Y-m-d', strtotime('+7 days'));
  $co = $_GET['check_out'] ?? date('Y-m-d', strtotime($ci . ' +3 days'));
  $loc = $_GET['loc'] ?? ''; $type = $_GET['type'] ?? ''; $g = max(1, (int)($_GET['guests'] ?? 2));
  $valid = $ci >= $today && $co > $ci && $ci <= $limit;
  $nights = $valid ? nights_between($ci, $co) : 0;
  $year = (int)substr($ci, 0, 4); $max = (int)setting('max_per_year', 3);
  $sql = "SELECT * FROM accommodations WHERE status='active'"; $p = [];
  if ($loc) { $sql .= ' AND location=?'; $p[] = $loc; }
  if ($type) { $sql .= ' AND type=?'; $p[] = $type; }
  $units = qall($sql . ' ORDER BY name', $p);
  $overlap = $valid ? user_overlap($uidv, $ci, $co) : null;
?>
<div class="grid g-side-main" style="grid-template-columns:300px minmax(0,1fr)">
  <form class="card" method="get">
    <h2>Stay details</h2>
    <div class="field"><label>Check-in</label><input type="date" name="check_in" value="<?= e($ci) ?>" min="<?= $today ?>" max="<?= $limit ?>" required></div>
    <div class="field"><label>Check-out</label><input type="date" name="check_out" value="<?= e($co) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required></div>
    <div class="field"><label>Location</label><select name="loc"><option value="">All locations</option><?php foreach (locations() as $l): ?><option <?= $loc === $l ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Type</label><select name="type"><option value="">Any type</option><?php foreach (acc_types() as $t): ?><option <?= $type === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Guests</label><input type="number" name="guests" min="1" max="12" value="<?= $g ?>"></div>
    <button class="btn btn-dark btn-block">Check availability</button>
    <p class="hint">Dates up to <?= setting('advance_months', 3) ?> months ahead (until <?= fmt_date($limit) ?>). You cannot hold two locations on the same dates.</p>
  </form>

  <form class="card" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="lock">
    <input type="hidden" name="check_in" value="<?= e($ci) ?>"><input type="hidden" name="check_out" value="<?= e($co) ?>"><input type="hidden" name="guests" value="<?= $g ?>">
    <?php if (!$valid): ?>
      <h2>Choose valid dates</h2><p class="muted">Check-in must be between today and <?= fmt_date($limit) ?>, and check-out must be after check-in.</p>
    <?php else: ?>
      <div class="btn-row" style="justify-content:space-between;margin-bottom:10px"><h2 style="margin:0">Available for <?= e(fmt_range($ci, $co, false)) ?> (<?= $nights ?> night<?= $nights > 1 ? 's' : '' ?>)</h2><span class="muted">Click a photo to preview · click the details to select</span></div>
      <?php if ($overlap): ?><div class="alert alert-error">You already have <?= e($overlap['booking_no']) ?> (<?= e($overlap['name']) ?>) on overlapping dates. You cannot book two locations on the same dates.</div><?php endif; ?>
      <div class="units">
      <?php $anyOk = false; foreach ($units as $a):
        $used = year_count($uidv, (int)$a['id'], $year);
        $conf = unit_conflicts((int)$a['id'], $ci, $co, null, $uidv);
        $reason = null;
        if ($conf) $reason = 'Unavailable: ' . $conf[0];
        elseif ($used >= $max) $reason = "Limit reached ($used of $max) · not selectable";
        elseif ($g > $a['capacity']) $reason = 'Fits max ' . $a['capacity'] . ' guests';
        elseif ($overlap) $reason = 'You have another booking on these dates';
        $ok = !$reason; $anyOk = $anyOk || $ok; ?>
        <label class="unit<?= $ok ? '' : ' dis' ?>">
          <input type="radio" name="accommodation_id" value="<?= $a['id'] ?>" <?= $ok ? '' : 'disabled' ?> required>
          <div class="img"><?= photo_preview($a, 'lg') ?></div>
          <h3><?= e($a['name']) ?></h3>
          <div class="meta"><?= e($a['location']) ?> · <?= e($a['type']) ?> · <?= $a['capacity'] ?> pax</div>
          <div class="price"><?= money($a['price_per_night']) ?> / night <span class="muted" style="font-weight:400">· <?= money($a['price_per_night'] * $nights) ?> total</span></div>
          <?php if ($reason): ?><div class="note bad"><?= e($reason) ?></div>
          <?php elseif ($used == $max - 1): ?><div class="note warn"><?= $used ?> of <?= $max ?> used: this would be your last stay here in <?= $year ?></div>
          <?php else: ?><div class="note">Booked <?= $used ?> of <?= $max ?> times in <?= $year ?></div><?php endif; ?>
        </label>
      <?php endforeach; ?>
      </div>
      <?php if (!$units): ?><p class="muted">No accommodations match your filters.</p><?php endif; ?>
      <div class="btn-row" style="justify-content:flex-end;margin-top:16px"><span class="hint">Your dates are held for <?= setting('lock_minutes', 15) ?> minutes while you review the terms.</span><button class="btn" <?= $anyOk ? '' : 'disabled' ?>>Continue to terms</button></div>
    <?php endif; ?>
  </form>
</div>

<?php elseif ($step === 2):
  $lock = qone('SELECT l.*, a.name, a.location, a.type, a.price_per_night, a.access_cards FROM date_locks l JOIN accommodations a ON a.id=l.accommodation_id WHERE l.user_id=? AND l.expires_at > NOW() AND l.booking_id IS NULL', [$uidv]);
  if (!$lock): ?>
    <div class="card empty"><h2>Your hold has expired</h2><p class="muted">Temporary holds last <?= setting('lock_minutes', 15) ?> minutes. Please choose your dates again.</p><a class="btn" href="<?= e(url('staff/book.php')) ?>">Choose dates</a></div>
  <?php else:
    $nights = nights_between($lock['check_in'], $lock['check_out']);
    $terms = qall('SELECT * FROM terms WHERE is_active=1 ORDER BY sort_order'); ?>
  <div class="grid g-main-side" style="grid-template-columns:minmax(0,1fr) 340px">
    <form class="card" method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="submit">
      <h2>Booking terms &amp; disclaimer <span class="muted" style="font-weight:500;font-size:14px">v<?= e(setting('terms_version')) ?></span></h2>
      <p class="muted">Please read the terms below. They cover cancellations, refunds, additional access cards and house rules.</p>
      <div style="max-height:460px;overflow-y:auto;border:1px solid var(--line);border-radius:9px;padding:4px 16px;margin-bottom:16px">
        <?php foreach ($terms as $t): ?><div style="padding:12px 0;border-bottom:1px solid #eee"><h3><?= e($t['title']) ?></h3><div class="terms-body"><?= e($t['content']) ?></div></div><?php endforeach; ?>
      </div>
      <label class="check" style="margin-bottom:8px"><input type="checkbox" name="accept" value="1" required> I have read and agree to the booking terms, cancellation &amp; refund disclaimer, access card policy and house rules.</label>
      <label class="check" style="margin-bottom:16px"><input type="checkbox" required> I understand I must pay within <?= setting('payment_window_hours', 24) ?> hours or the booking is released, and that cancelling myself is not refunded.</label>
      <div class="btn-row" style="justify-content:space-between">
        <button class="btn btn-outline" type="submit" form="release">‹ Change dates or unit</button>
        <button class="btn">Submit booking &amp; lock dates</button>
      </div>
    </form>
    <div class="card" style="position:sticky;top:88px">
      <div class="card-photo"><?= photo_preview(['id' => $lock['accommodation_id'], 'name' => $lock['name'], 'location' => $lock['location']], 'lg') ?></div>
      <div class="eyebrow">Your selection</div>
      <h2 style="margin-bottom:2px"><?= e($lock['name']) ?></h2>
      <div class="muted" style="margin-bottom:12px"><?= e($lock['location']) ?> · <?= e($lock['type']) ?></div>
      <dl class="summary-list">
        <dt>Check-in</dt><dd><?= fmt_date($lock['check_in'], 'D, j M Y') ?></dd>
        <dt>Check-out</dt><dd><?= fmt_date($lock['check_out'], 'D, j M Y') ?></dd>
        <dt>Nights</dt><dd><?= $nights ?></dd>
        <dt>Guests</dt><dd><?= (int)$lock['guests'] ?></dd>
        <dt>Rate</dt><dd><?= money($lock['price_per_night']) ?> / night</dd>
        <dt>Access cards</dt><dd><?= (int)$lock['access_cards'] ?> included</dd>
      </dl>
      <hr style="border:0;border-top:1px solid var(--line);margin:14px 0">
      <div class="btn-row" style="justify-content:space-between"><span>Total</span><span class="total"><?= money($nights * $lock['price_per_night']) ?></span></div>
      <div class="alert alert-info" style="margin:14px 0 0">Dates held for <b><span data-countdown="<?= date('c', strtotime($lock['expires_at'])) ?>" data-seconds></span></b>. Other staff cannot book them meanwhile.</div>
    </div>
  </div>
  <form id="release" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="release"><input type="hidden" name="check_in" value="<?= e($lock['check_in']) ?>"><input type="hidden" name="check_out" value="<?= e($lock['check_out']) ?>"><input type="hidden" name="guests" value="<?= (int)$lock['guests'] ?>"></form>
  <?php endif; ?>

<?php else:
  $b = qone('SELECT b.*, a.name, a.location FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id WHERE b.id=? AND b.user_id=?', [(int)($_GET['id'] ?? 0), $uidv]);
  if (!$b) { echo '<div class="card empty">Booking not found.</div>'; include __DIR__ . '/../includes/footer.php'; exit; } ?>
  <div class="card" style="max-width:720px">
    <div class="card-photo" style="height:auto"><?= photo_preview(['id' => $b['accommodation_id'], 'name' => $b['name'], 'location' => $b['location']], 'lg') ?></div>
    <div class="eyebrow" style="color:var(--orange-700)">Dates locked · awaiting payment</div>
    <h2 style="font-size:22px"><?= e($b['booking_no']) ?> · <?= e($b['name']) ?>, <?= e($b['location']) ?></h2>
    <p><?= e(fmt_range($b['check_in'], $b['check_out'])) ?> · <?= $b['nights'] ?> nights · <?= (int)$b['guests'] ?> guests</p>
    <div class="banner" style="margin:14px 0"><div><div class="eyebrow">Pay within <?= setting('payment_window_hours', 24) ?> hours</div>
      <span class="total"><?= money($b['total_amount']) ?></span> · <b><span data-countdown="<?= date('c', strtotime($b['payment_due_at'])) ?>"></span></b> left, otherwise the booking is released.</div></div>
    <p class="muted">You can still modify this booking (dates, unit or guests) until you pay. The pending payment is pinned in your notifications.</p>
    <div class="btn-row"><a class="btn" href="<?= e(url('staff/pay.php?id=' . $b['id'])) ?>">Pay now</a><a class="btn btn-outline" href="<?= e(url('staff/bookings.php')) ?>">Pay later</a></div>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
