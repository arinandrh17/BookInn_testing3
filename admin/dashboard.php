<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('dashboard.view');
$period = $_GET['period'] ?? 'this_month';
$periods = ['this_month' => 'This month', 'last_month' => 'Last month', 'next_30' => 'Next 30 days', 'this_year' => 'This year'];
switch ($period) {
    case 'last_month': $from = date('Y-m-01', strtotime('first day of last month')); $to = date('Y-m-01'); break;
    case 'next_30': $from = date('Y-m-d'); $to = date('Y-m-d', strtotime('+30 days')); break;
    case 'this_year': $from = date('Y-01-01'); $to = date('Y-01-01', strtotime('+1 year')); break;
    default: $period = 'this_month'; $from = date('Y-m-01'); $to = date('Y-m-01', strtotime('first day of next month'));
}
$days = max(1, (int)round((strtotime($to) - strtotime($from)) / 86400));
$plabel = $period === 'this_month' || $period === 'last_month' ? date('M Y', strtotime($from)) : $periods[$period];

$bk = qone("SELECT COUNT(*) n, SUM(status='cancelled_staff') cs, SUM(status='cancelled_admin') ca FROM bookings WHERE check_in >= ? AND check_in < ?", [$from, $to]);
$activeBk = (int)qval("SELECT COUNT(*) FROM bookings WHERE check_in >= ? AND check_in < ? AND status IN ('pending_payment','confirmed','completed')", [$from, $to]);
$units = qall("SELECT * FROM accommodations WHERE status <> 'inactive' ORDER BY name");
$occ = [];
$totalNights = 0;
foreach ($units as $a) {
    $n = (int)qval("SELECT COALESCE(SUM(DATEDIFF(LEAST(check_out, ?), GREATEST(check_in, ?))),0) FROM bookings
                   WHERE accommodation_id=? AND status IN ('pending_payment','confirmed','completed') AND check_in < ? AND check_out > ?", [$to, $from, $a['id'], $to, $from]);
    $occ[] = ['name' => $a['name'], 'pct' => round($n / $days * 100), 'nights' => $n, 'status' => $a['status']];
    $totalNights += $n;
}
$occPct = $units ? round($totalNights / ($days * count($units)) * 100) : 0;
$pending = (int)qval("SELECT COUNT(*) FROM bookings WHERE status='pending_payment'");
$openC = qone("SELECT SUM(status IN ('open','in_review')) n, SUM(status IN ('open','in_review') AND created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)) old, SUM(status='open') unanswered FROM complaints");
$black = (int)qval('SELECT COUNT(*) FROM blacklist WHERE removed_at IS NULL AND (until_date IS NULL OR until_date >= CURDATE())');
$revenue = (float)qval("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN bookings b ON b.id=p.booking_id WHERE p.status='paid' AND b.check_in >= ? AND b.check_in < ?", [$from, $to]);
$maint = qall("SELECT a.name, bd.reason, bd.end_date FROM blocked_dates bd JOIN accommodations a ON a.id=bd.accommodation_id WHERE bd.start_date <= CURDATE() AND bd.end_date >= CURDATE()");
$arrivals = qall("SELECT b.*, a.name AS acc, us.name AS uname FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id JOIN users us ON us.id=b.user_id
                  WHERE b.status='confirmed' AND b.check_in BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY) ORDER BY b.check_in");
$monthly = qall("SELECT DATE_FORMAT(check_in, '%Y-%m') ym, COUNT(*) n FROM bookings WHERE status IN ('pending_payment','confirmed','completed')
                 AND check_in >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), '%Y-%m-01') AND check_in < DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 3 MONTH) GROUP BY ym ORDER BY ym");
$mmax = max(1, ...array_map('intval', array_column($monthly, 'n') ?: [1]));

$page_title = 'Dashboard'; $active = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div><h1>Dashboard</h1><div class="sub">Overview · <?= date('j M Y') ?></div></div>
  <form class="btn-row" method="get"><label style="margin:0">Period</label>
    <select name="period" data-autosubmit style="width:160px"><?php foreach ($periods as $k => $l): ?><option value="<?= $k ?>" <?= $period === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    <?php if (can('report.view')): ?><a href="<?= e(url('reports/summary.php')) ?>" style="font-weight:600">Summary ›</a><?php endif; ?></form>
</div>
<div class="grid g-6" style="margin-bottom:16px">
  <div class="card stat"><div class="eyebrow">Bookings</div><div class="num"><?= $activeBk ?></div><div class="lbl">check-ins · <?= e($plabel) ?></div></div>
  <div class="card stat"><div class="eyebrow">Occupancy</div><div class="num"><?= $occPct ?>%</div><div class="lbl">all units, <?= e($plabel) ?></div></div>
  <div class="card stat <?= $pending ? 'highlight' : '' ?>"><div class="eyebrow">Pending payment</div><div class="num"><?= $pending ?></div><div class="lbl">expire within 24h</div></div>
  <div class="card stat"><div class="eyebrow">Open complaints</div><div class="num"><?= (int)$openC['n'] ?></div><div class="lbl"><?= (int)$openC['old'] ?> older than 3 days</div></div>
  <div class="card stat"><div class="eyebrow">Cancellations</div><div class="num"><?= (int)$bk['cs'] + (int)$bk['ca'] ?></div><div class="lbl"><?= (int)$bk['cs'] ?> by staff · <?= (int)$bk['ca'] ?> by admin</div></div>
  <div class="card stat"><div class="eyebrow">Blacklisted staff</div><div class="num"><?= $black ?></div><div class="lbl">restricted from booking</div></div>
</div>
<div class="grid g-main-side" style="grid-template-columns:minmax(0,1.35fr) minmax(0,1fr)">
  <div class="card">
    <div class="card-title"><h2>Occupancy by accommodation · <?= e($plabel) ?></h2><span class="muted"><?= money($revenue) ?> collected</span></div>
    <?php foreach ($occ as $o): ?>
      <div class="hbar"><span><?= e($o['name']) ?><?= $o['status'] === 'maintenance' ? ' <small class="muted" style="display:inline">(maint.)</small>' : '' ?></span><div class="track"><i class="<?= $o['pct'] >= 50 ? 'o' : '' ?>" style="width:<?= min(100, $o['pct']) ?>%"></i></div><b><?= $o['pct'] ?>%</b></div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <h2>Needs attention</h2>
    <a class="unit-row" style="text-decoration:none;color:inherit" href="<?= e(url('admin/complaints.php?status=open')) ?>"><span><b><?= (int)$openC['unanswered'] ?></b> complaint<?= $openC['unanswered'] == 1 ? '' : 's' ?> awaiting response</span><span>›</span></a>
    <a class="unit-row" style="text-decoration:none;color:inherit" href="<?= e(url('admin/bookings.php?status=pending_payment&from=&to=')) ?>"><span><b><?= $pending ?></b> booking<?= $pending == 1 ? '' : 's' ?> awaiting payment (24h window)</span><span>›</span></a>
    <a class="unit-row" style="text-decoration:none;color:inherit" href="<?= e(url('admin/availability.php')) ?>"><span><b><?= count($maint) ?></b> unit<?= count($maint) == 1 ? '' : 's' ?> blocked today<?= $maint ? ' (' . e(implode(', ', array_column($maint, 'name'))) . ')' : '' ?></span><span>›</span></a>
    <div class="eyebrow" style="margin-top:14px">Arrivals in the next 3 days</div>
    <?php foreach ($arrivals as $a): ?><div class="btn-row" style="justify-content:space-between;padding:6px 0;border-bottom:1px solid #f0f0f0"><span><b><?= e($a['uname']) ?></b> · <?= e($a['acc']) ?></span><span class="muted"><?= fmt_date($a['check_in'], 'D j M') ?></span></div><?php endforeach; ?>
    <?php if (!$arrivals): ?><p class="muted">No arrivals.</p><?php endif; ?>
  </div>
</div>
<div class="card" style="margin-top:16px">
  <div class="card-title"><h2>Bookings by check-in month</h2><span class="muted">Last 12 months + next 3 (active and completed)</span></div>
  <div style="display:flex;align-items:flex-end;gap:10px;height:170px;padding-top:10px">
    <?php foreach ($monthly as $m): $future = $m['ym'] > date('Y-m'); ?>
      <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end">
        <b style="font-size:12px"><?= (int)$m['n'] ?></b>
        <div style="width:100%;max-width:46px;height:<?= max(3, $m['n'] / $mmax * 120) ?>px;background:<?= $m['ym'] === date('Y-m') ? 'var(--orange)' : ($future ? '#fff' : 'var(--black)') ?>;border:<?= $future ? '1.5px dashed #333' : '0' ?>;border-radius:4px 4px 0 0"></div>
        <small style="font-size:11.5px"><?= date('M', strtotime($m['ym'] . '-01')) ?></small>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
