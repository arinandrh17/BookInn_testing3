<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('calendar.view');
$uidv = (int)$u['id'];
$today = date('Y-m-d');

// ---------------- summary cards
$next = qone("SELECT b.*, a.name AS acc, a.location FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id
              WHERE b.user_id=? AND b.status='confirmed' AND b.check_out > CURDATE() ORDER BY b.check_in LIMIT 1", [$uidv]);
$pending = qone("SELECT b.*, a.name AS acc, a.location FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id
                 WHERE b.user_id=? AND b.status='pending_payment' ORDER BY b.payment_due_at LIMIT 1", [$uidv]);
$year = (int)date('Y');
$allow = qall("SELECT a.name, COUNT(*) AS n FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id
               WHERE b.user_id=? AND YEAR(b.check_in)=? AND b.status IN ('pending_payment','confirmed','completed') GROUP BY a.id ORDER BY n DESC, a.name LIMIT 3", [$uidv, $year]);
$counts = qone("SELECT SUM(status IN ('pending_payment','confirmed') AND check_out > CURDATE()) AS upcoming,
                       SUM(status='completed') AS past, SUM(status IN ('cancelled_staff','cancelled_admin','expired')) AS cancelled
                FROM bookings WHERE user_id=?", [$uidv]);
$openc = qone("SELECT COUNT(*) AS n, MIN(id) AS first_id, MIN(complaint_no) AS no FROM complaints WHERE user_id=? AND status IN ('open','in_review')", [$uidv]);
$max = (int)setting('max_per_year', 3);

// ---------------- calendar
$m = preg_match('/^\d{4}-\d{2}$/', $_GET['m'] ?? '') ? $_GET['m'] : date('Y-m');
$first = $m . '-01';
$loc = $_GET['loc'] ?? '';
$sel = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['d'] ?? '') ? $_GET['d'] : (substr($today, 0, 7) === $m ? $today : $first);
$gridStart = date('Y-m-d', strtotime($first . ' -' . ((int)date('N', strtotime($first)) - 1) . ' days'));
$gridEnd = date('Y-m-d', strtotime($gridStart . ' +42 days'));
$events = availability_events($gridStart, $gridEnd, $loc ?: null, $uidv, false, true);
$limit = months_ahead_limit();
$prev = date('Y-m', strtotime($first . ' -1 month')); $nextM = date('Y-m', strtotime($first . ' +1 month'));
$evOn = function (string $d) use ($events) {
    $r = array_values(array_filter($events, fn($e) => $e['start'] <= $d && $e['end'] > $d));
    usort($r, fn($a, $b) => [$b['mine'], $a['type'] === 'booked' ? 0 : 1] <=> [$a['mine'], $b['type'] === 'booked' ? 0 : 1]);
    return $r;
};
$selEv = $evOn($sel);
$totalUnits = (int)qval("SELECT COUNT(*) FROM accommodations WHERE status='active'" . ($loc ? ' AND location=' . db()->quote($loc) : ''));
$qs = fn($arr) => 'home.php?' . http_build_query(array_merge(['m' => $m, 'loc' => $loc, 'd' => $sel], $arr));

$h = (int)date('G');
$greet = $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
$page_title = 'Home'; $active = 'home';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1><?= $greet ?>, <?= e(explode(' ', $u['name'])[1] ?? $u['name']) ?></h1><div class="sub"><?= date('l, j F Y') ?></div></div></div>

<?php if ($u['blacklist']): ?>
  <div class="banner black"><div><div class="eyebrow">Account restricted</div><b>You are blacklisted<?= $u['blacklist']['until_date'] ? ' until ' . e(fmt_date($u['blacklist']['until_date'])) : '' ?>.</b> You can view the calendar and your bookings, but you cannot make new bookings. Reason: <?= e($u['blacklist']['reason']) ?>.</div></div>
<?php endif; ?>

<div class="grid g-4" style="margin-bottom:18px">
  <div class="card">
    <?php if ($next): ?><div class="card-photo"><?= photo_preview(['id' => $next['accommodation_id'], 'name' => $next['acc'], 'location' => $next['location']], 'lg') ?></div><?php endif; ?>
    <div class="eyebrow">Next stay</div>
    <?php if ($next): ?>
      <h3 style="font-size:17px"><?= e($next['acc']) ?>, <?= e($next['location']) ?></h3>
      <div><?= e(fmt_range($next['check_in'], $next['check_out'], false)) ?> · <?= $next['nights'] ?> nights · Confirmed</div>
      <?php $days = (int)round((strtotime($next['check_in']) - strtotime($today)) / 86400); ?>
      <div class="muted" style="margin-top:4px"><?= $days > 0 ? "Starts in $days day" . ($days > 1 ? 's' : '') . '. Reminders 3 and 1 day(s) before.' : 'Your stay is in progress. Enjoy!' ?></div>
    <?php else: ?><p class="muted">No upcoming confirmed stays.</p><?php endif; ?>
  </div>
  <div class="card <?= $pending ? 'highlight' : '' ?>">
    <?php if ($pending): ?><div class="card-photo"><?= photo_preview(['id' => $pending['accommodation_id'], 'name' => $pending['acc'], 'location' => $pending['location']], 'lg') ?></div><?php endif; ?>
    <div class="eyebrow">Payment pending</div>
    <?php if ($pending): ?>
      <h3 style="font-size:17px"><?= e($pending['acc']) ?>, <?= e($pending['location']) ?></h3>
      <div><?= e(fmt_range($pending['check_in'], $pending['check_out'], false)) ?> · <?= money($pending['total_amount']) ?> · dates locked</div>
      <div class="btn-row" style="justify-content:space-between;margin-top:8px"><b style="color:var(--orange-700)"><span data-countdown="<?= date('c', strtotime($pending['payment_due_at'])) ?>"><?= time_left($pending['payment_due_at']) ?></span> left of <?= setting('payment_window_hours', 24) ?>h</b>
        <a class="btn btn-sm" href="<?= e(url('staff/pay.php?id=' . $pending['id'])) ?>">Pay now</a></div>
    <?php else: ?><p class="muted">Nothing to pay. 🎉</p><?php endif; ?>
  </div>
  <div class="card">
    <div class="eyebrow">Booking allowance <?= $year ?></div>
    <?php if (!$allow): ?><p class="muted">You can book each accommodation up to <?= $max ?> times this year.</p><?php endif; ?>
    <?php foreach ($allow as $a): ?>
      <div class="btn-row" style="justify-content:space-between"><span><?= e($a['name']) ?></span><b><?= (int)$a['n'] ?> / <?= $max ?></b></div>
      <div class="bar <?= $a['n'] >= $max ? 'orange' : '' ?>"><i style="width:<?= min(100, $a['n'] / $max * 100) ?>%"></i></div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="eyebrow">Bookings &amp; complaints</div>
    <div class="btn-row" style="gap:22px">
      <div class="stat"><div class="num"><?= (int)$counts['upcoming'] ?></div><div class="lbl">Upcoming</div></div>
      <div class="stat"><div class="num"><?= (int)$counts['past'] ?></div><div class="lbl">Past</div></div>
      <div class="stat"><div class="num"><?= (int)$counts['cancelled'] ?></div><div class="lbl">Cancelled</div></div>
    </div>
    <div class="stat" style="margin-top:6px"><div class="num"><?= (int)$openc['n'] ?></div><div class="lbl">Open complaint<?= $openc['n'] == 1 ? '' : 's' ?></div></div>
    <?php if ($openc['n']): ?><a href="<?= e(url('staff/complaints.php')) ?>">View complaints</a><?php endif; ?>
  </div>
</div>

<div class="grid g-main-side" style="grid-template-columns:minmax(0,1fr) 300px">
  <div class="card">
    <h2 style="margin-bottom:2px">Unavailable accommodations</h2>
    <div class="muted">Only booked, locked or blocked units are shown. Anything not listed on a date is free to book.</div>
    <div class="cal-head">
      <a class="btn btn-outline" href="<?= e($qs(['m' => $prev, 'd' => $prev . '-01'])) ?>" aria-label="Previous month">‹</a>
      <h3><?= date('F Y', strtotime($first)) ?></h3>
      <a class="btn btn-outline" href="<?= e($qs(['m' => $nextM, 'd' => $nextM . '-01'])) ?>" aria-label="Next month">›</a>
      <?php if ($m !== date('Y-m')): ?><a class="btn btn-outline btn-sm" href="home.php">Today</a><?php endif; ?>
    </div>
    <div class="btn-row" style="margin-bottom:14px;justify-content:space-between">
      <form class="btn-row" method="get"><input type="hidden" name="m" value="<?= e($m) ?>"><input type="hidden" name="d" value="<?= e($sel) ?>">
        <label style="margin:0">Location</label>
        <select name="loc" data-autosubmit style="width:180px"><option value="">All locations</option>
          <?php foreach (locations() as $l): ?><option <?= $loc === $l ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      </form>
      <div class="legend"><span><i class="sw booked"></i>Booked</span><span><i class="sw locked"></i>Locked (awaiting payment)</span><span><i class="sw blocked"></i>Blocked (maintenance)</span><span><i class="sw mine"></i>★ Your booking</span></div>
    </div>
    <div class="month">
      <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $dw): ?><div class="dow"><?= $dw ?></div><?php endforeach; ?>
      <?php for ($i = 0; $i < 42; $i++):
        $d = date('Y-m-d', strtotime($gridStart . " +$i days"));
        $evs = $evOn($d);
        $cls = 'day' . (substr($d, 0, 7) !== $m ? ' other' : '') . ($d < $today ? ' past' : '') . ($d === $today ? ' today' : '') . ($d === $sel ? ' sel' : '') . ($d > $limit ? ' beyond' : '');
        if ($i === 35 && substr($d, 0, 7) !== $m) break; ?>
        <a class="<?= $cls ?>" href="<?= e($qs(['d' => $d])) ?>">
          <span class="dn"><?= (int)substr($d, 8) ?><?= $d === $today ? ' · Today' : '' ?></span>
          <?php foreach (array_slice($evs, 0, 2) as $ev): ?>
            <span class="ev <?= $ev['type'] ?><?= $ev['mine'] ? ' mine' : '' ?>" title="<?= e($ev['acc'] . ' · ' . $ev['type']) ?>"><?= $ev['mine'] ? '★ ' : '' ?><?= e($ev['acc']) ?></span>
          <?php endforeach; ?>
          <?php if (count($evs) > 2): ?><span class="more">+<?= count($evs) - 2 ?> more</span><?php endif; ?>
        </a>
      <?php endfor; ?>
    </div>
    <p class="hint" style="margin-top:12px">Bookings open up to <?= setting('advance_months', 3) ?> months ahead (until <?= fmt_date($limit) ?>). Names of other staff are never shown.</p>
  </div>

  <div class="card" style="position:sticky;top:88px">
    <div class="eyebrow">Selected date</div>
    <h2 style="margin-bottom:2px"><?= date('l, j F Y', strtotime($sel)) ?></h2>
    <?php $un = count(array_unique(array_column($selEv, 'acc_id'))); ?>
    <div class="muted" style="margin-bottom:12px"><?= $un ?> of <?= $totalUnits ?> accommodations unavailable · <?= max(0, $totalUnits - $un) ?> free to book</div>
    <?php $seen = []; foreach ($selEv as $ev): if (isset($seen[$ev['acc_id'] . $ev['type']])) continue; $seen[$ev['acc_id'] . $ev['type']] = 1; ?>
      <div class="unit-row<?= $ev['mine'] ? ' mine' : '' ?>">
        <div><b><?= $ev['mine'] ? '★ ' : '' ?><?= e($ev['acc']) ?><?= $ev['mine'] ? ' (you)' : '' ?></b><div class="muted" style="font-size:13px"><?= e($ev['location']) ?> · <?= e(fmt_range($ev['start'], $ev['end'], false)) ?></div></div>
        <span class="badge <?= $ev['type'] === 'booked' ? 'badge-dark' : ($ev['type'] === 'locked' ? 'badge-pending' : 'badge-grey') ?>"><?= ucfirst($ev['type']) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if (!$selEv): ?><p class="muted">Every accommodation is free on this date.</p><?php endif; ?>
    <?php if ($u['blacklist']): ?>
      <button class="btn btn-block" disabled>Booking restricted</button>
    <?php elseif ($sel < $today || $sel > $limit): ?>
      <button class="btn btn-block" disabled><?= $sel < $today ? 'Date has passed' : 'Beyond the 3-month window' ?></button>
    <?php else: ?>
      <a class="btn btn-block" href="<?= e(url('staff/book.php?check_in=' . $sel . '&check_out=' . date('Y-m-d', strtotime($sel . ' +2 days')) . '&loc=' . urlencode($loc))) ?>">Book a free unit for this date</a>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
