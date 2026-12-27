<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/booking_filters.php';
$u = require_perm('report.view');
$tab = ($_GET['tab'] ?? 'bookings') === 'complaints' ? 'complaints' : 'bookings';
$export = $_GET['export'] ?? '';

if ($tab === 'bookings') {
    $COLS = ['booking_id' => 'Booking ID', 'staff_name' => 'Staff name', 'staff_no' => 'Staff no.', 'department' => 'Department', 'accommodation' => 'Accommodation', 'location' => 'Location',
             'dates' => 'Dates', 'nights' => 'Nights', 'guests' => 'Guests', 'status' => 'Status', 'activity' => 'Activity', 'payment' => 'Payment', 'amount' => 'Amount (RM)', 'method' => 'Payment method', 'created' => 'Booked on'];
    $default = ['booking_id', 'staff_name', 'accommodation', 'dates', 'status', 'payment'];
    [$where, $params, $f] = booking_filters($_GET);
    $data = qall("SELECT b.*, us.name AS uname, us.staff_no, d.name AS dept, a.name AS acc, a.location,
                    (SELECT CONCAT(p.method, ' · ', p.provider) FROM payments p WHERE p.booking_id=b.id ORDER BY p.id DESC LIMIT 1) AS method
                  FROM bookings b JOIN users us ON us.id=b.user_id LEFT JOIN departments d ON d.id=us.department_id JOIN accommodations a ON a.id=b.accommodation_id
                  WHERE $where ORDER BY b.check_in, b.id", $params);
    $rowOf = function ($b) {
        return ['booking_id' => $b['booking_no'], 'staff_name' => $b['uname'], 'staff_no' => $b['staff_no'], 'department' => $b['dept'] ?? '', 'accommodation' => $b['acc'], 'location' => $b['location'],
                'dates' => fmt_range($b['check_in'], $b['check_out']), 'nights' => (int)$b['nights'], 'guests' => (int)$b['guests'], 'status' => status_label($b['status']),
                'activity' => is_active_booking($b['status']) ? 'Active' : 'Inactive', 'payment' => preg_replace('/^Due .*/', 'Pending', payment_label($b)), 'amount' => number_format((float)$b['total_amount'], 2, '.', ''),
                'method' => $b['method'] ?? '', 'created' => fmt_date($b['created_at'])];
    };
    $stats = [
        'Bookings' => count($data),
        'Active' => count(array_filter($data, fn($b) => is_active_booking($b['status']))),
        'Nights' => array_sum(array_map(fn($b) => in_array($b['status'], ['pending_payment', 'confirmed', 'completed']) ? (int)$b['nights'] : 0, $data)),
        'Collected' => money(array_sum(array_map(fn($b) => in_array($b['status'], ['confirmed', 'completed']) || $b['refund_status'] === 'not_refunded' ? (float)$b['total_amount'] : 0, $data))),
        'Refunded' => money(array_sum(array_map(fn($b) => $b['refund_status'] === 'refunded' ? (float)$b['total_amount'] : 0, $data))),
        'Cancelled' => count(array_filter($data, fn($b) => in_array($b['status'], ['cancelled_staff', 'cancelled_admin']))),
    ];
} else {
    $COLS = ['complaint_id' => 'Complaint ID', 'staff_name' => 'Staff name', 'staff_no' => 'Staff no.', 'booking_id' => 'Booking ID', 'accommodation' => 'Accommodation', 'category' => 'Category',
             'subject' => 'Subject', 'status' => 'Status', 'submitted' => 'Submitted', 'resolved' => 'Resolved', 'resolution' => 'Resolution time', 'responses' => 'Admin responses'];
    $default = ['complaint_id', 'staff_name', 'accommodation', 'category', 'subject', 'status', 'submitted', 'resolution'];
    $f = ['from' => $_GET['from'] ?? date('Y-01-01'), 'to' => $_GET['to'] ?? date('Y-m-d'), 'status' => $_GET['status'] ?? '', 'category' => $_GET['category'] ?? '', 'acc' => $_GET['acc'] ?? '', 'staff' => trim($_GET['staff'] ?? '')];
    $w = ['1=1']; $p = [];
    if ($f['from'] !== '') { $w[] = 'DATE(c.created_at) >= ?'; $p[] = $f['from']; }
    if ($f['to'] !== '') { $w[] = 'DATE(c.created_at) <= ?'; $p[] = $f['to']; }
    if ($f['status'] !== '') { $w[] = 'c.status=?'; $p[] = $f['status']; }
    if ($f['category'] !== '') { $w[] = 'c.category=?'; $p[] = $f['category']; }
    if ($f['acc'] !== '') { $w[] = 'b.accommodation_id=?'; $p[] = (int)$f['acc']; }
    if ($f['staff'] !== '') { $w[] = '(us.name LIKE ? OR us.staff_no LIKE ? OR c.complaint_no LIKE ?)'; array_push($p, "%{$f['staff']}%", "%{$f['staff']}%", "%{$f['staff']}%"); }
    $data = qall('SELECT c.*, us.name AS uname, us.staff_no, b.booking_no, a.name AS acc, (SELECT COUNT(*) FROM complaint_messages m WHERE m.complaint_id=c.id AND m.is_admin=1) AS responses
                  FROM complaints c JOIN users us ON us.id=c.user_id JOIN bookings b ON b.id=c.booking_id JOIN accommodations a ON a.id=b.accommodation_id
                  WHERE ' . implode(' AND ', $w) . ' ORDER BY c.created_at DESC', $p);
    $res = function ($c) {
        if (!$c['resolved_at']) return '';
        $h = (strtotime($c['resolved_at']) - strtotime($c['created_at'])) / 3600;
        return $h < 48 ? round($h) . ' h' : round($h / 24, 1) . ' days';
    };
    $rowOf = fn($c) => ['complaint_id' => '#' . $c['complaint_no'], 'staff_name' => $c['uname'], 'staff_no' => $c['staff_no'], 'booking_id' => $c['booking_no'], 'accommodation' => $c['acc'],
                        'category' => $c['category'], 'subject' => $c['subject'], 'status' => COMPLAINT_STATUS[$c['status']][0], 'submitted' => fmt_date($c['created_at']),
                        'resolved' => $c['resolved_at'] ? fmt_date($c['resolved_at']) : '', 'resolution' => $res($c), 'responses' => (int)$c['responses']];
    $resolved = array_filter($data, fn($c) => $c['resolved_at']);
    $avg = $resolved ? array_sum(array_map(fn($c) => (strtotime($c['resolved_at']) - strtotime($c['created_at'])) / 86400, $resolved)) / count($resolved) : 0;
    $catCount = array_count_values(array_column($data, 'category')); arsort($catCount);
    $stats = ['Complaints' => count($data), 'Open' => count(array_filter($data, fn($c) => $c['status'] === 'open')), 'In review' => count(array_filter($data, fn($c) => $c['status'] === 'in_review')),
              'Resolved / closed' => count($resolved), 'Avg. resolution' => $resolved ? round($avg, 1) . ' days' : '—', 'Top category' => $catCount ? array_key_first($catCount) : '—'];
}
$cols = array_values(array_intersect(array_keys($COLS), (array)($_GET['cols'] ?? $default)));
if (!$cols) $cols = $default;
$rows = array_map(fn($r) => array_intersect_key($rowOf($r), array_flip($cols)), $data);
$rows = array_map(fn($r) => array_replace(array_flip($cols), $r), $rows); // keep column order
$headers = array_map(fn($c) => $COLS[$c], $cols);
$title = $tab === 'bookings' ? 'Booking records' : 'Complaint records';
$range = ($f['from'] ? fmt_date($f['from']) : 'start') . ' – ' . ($f['to'] ? fmt_date($f['to']) : 'any');

if ($export && can('report.export')) {
    $fname = 'BookInn-' . str_replace(' ', '-', $title) . '-' . date('Ymd-His');
    audit('report.export', 'Report', $title, strtoupper($export) . ' · ' . count($rows) . ' rows · ' . $range);
    if ($export === 'xlsx') {
        require __DIR__ . '/../includes/xlsx.php';
        xlsx_download($fname . '.xlsx', $title, $headers, $rows, "BookInn · $title · $range");
        exit;
    }
    if ($export === 'pdf') {
        require __DIR__ . '/../includes/pdf.php';
        $pdf = new SimplePDF(true);
        $pdf->onNewPage(function ($pp) use ($title, $range) { pdf_brand($pp, strtoupper($title), $range . ' · generated ' . date('j M Y, g:i a')); });
        $pdf->addPage();
        $x = $pdf->margin; $sw = ($pdf->w - 2 * $pdf->margin) / count($stats);
        foreach ($stats as $k => $v) {
            $pdf->rect($x, $pdf->y, $sw - 6, 36, 'FFF8E5');
            $pdf->text($x + 8, $pdf->y + 6, strtoupper($k), 7, true, '8A6200');
            $pdf->text($x + 8, $pdf->y + 18, (string)$v, 12, true);
            $x += $sw;
        }
        $pdf->y += 50;
        $pdf->table($headers, $rows ?: [array_fill(0, count($headers), '')], null, 8);
        $pdf->output($fname . '.pdf', false);
        exit;
    }
}

$page_title = 'Summary'; $active = 'summary';
include __DIR__ . '/../includes/header.php';
$qsBase = $_GET; unset($qsBase['export']);
?>
<div class="page-head"><div><h1>Summary</h1><div class="sub">Filter and export booking and complaint records.</div></div></div>
<div class="tabs"><a class="<?= $tab === 'bookings' ? 'on' : '' ?>" href="?tab=bookings">Booking records</a><a class="<?= $tab === 'complaints' ? 'on' : '' ?>" href="?tab=complaints">Complaint records</a></div>

<div class="grid g-6" style="margin-bottom:16px">
  <?php foreach ($stats as $k => $v): ?><div class="card stat"><div class="eyebrow"><?= e($k) ?></div><div class="num" style="font-size:<?= strlen((string)$v) > 9 ? '19px' : '26px' ?>"><?= e($v) ?></div></div><?php endforeach; ?>
</div>

<?php
ob_start(); ?>
  <hr style="border:0;border-top:1px solid var(--line);margin:18px 0 14px">
  <div class="btn-row" style="justify-content:space-between;margin-bottom:10px">
    <div><b>Information to export</b><div class="muted">Tick the columns to include in the file.</div></div>
    <div class="btn-row"><span class="muted"><?= count($rows) ?> records match · <span id="colcount"><?= count($cols) ?></span> columns selected</span>
      <?php if (can('report.export')): ?>
        <button class="btn btn-outline" name="export" value="xlsx">Export Excel</button>
        <button class="btn btn-outline" name="export" value="pdf">Export PDF</button>
      <?php endif; ?></div>
  </div>
  <div class="chips"><?php foreach ($COLS as $k => $l): ?><label class="chip-check"><input type="checkbox" name="cols[]" value="<?= $k ?>" data-col <?= in_array($k, $cols, true) ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?></div>
<?php $filterExtra = ob_get_clean();

if ($tab === 'bookings') {
    $extraHidden = ['tab' => 'bookings'];
    $filterNoun = 'booking records';
    $statusSet = ['all' => 'All', 'active' => 'Active', 'inactive' => 'Inactive', 'pending_payment' => 'Pending payment', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'expired' => 'Expired'];
    include __DIR__ . '/../includes/booking_filter_form.php';
} else { ?>
  <form class="card" method="get" style="margin-bottom:16px"><input type="hidden" name="tab" value="complaints">
    <h2>Filter complaint records</h2>
    <div class="filters">
      <div class="field"><label>Submitted from</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
      <div class="field"><label>Submitted to</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
      <div class="field"><label>Status</label><select name="status"><option value="">All</option><?php foreach (COMPLAINT_STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Category</label><select name="category"><option value="">All</option><?php foreach (['Facilities / repairs', 'Cleanliness', 'Access card', 'Billing', 'Noise', 'Other'] as $c): ?><option <?= $f['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Accommodation</label><select name="acc"><option value="">All</option><?php foreach (accommodations() as $a): ?><option value="<?= $a['id'] ?>" <?= (string)$f['acc'] === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Staff / complaint ID</label><input name="staff" value="<?= e($f['staff']) ?>"></div>
    </div>
    <div class="btn-row" style="margin-top:14px;justify-content:flex-end"><a class="btn btn-outline" href="?tab=complaints">Reset</a><button class="btn">Apply filters</button></div>
    <?= $filterExtra ?>
  </form>
<?php } ?>

<div class="card flush">
  <div class="btn-row" style="justify-content:space-between;padding:14px 16px 6px"><b>Preview</b><span class="muted" style="font-size:12.5px">This is exactly what will be exported<?= count($rows) > 300 ? ' (first 300 rows shown)' : '' ?>.</span></div>
  <div class="table-wrap"><table class="table">
    <tr><?php foreach ($COLS as $k => $l): ?><th data-colname="<?= $k ?>"><?= e($l) ?></th><?php endforeach; ?></tr>
    <?php foreach (array_slice($data, 0, 300) as $r): $full = $rowOf($r); ?>
      <tr><?php foreach ($COLS as $k => $l): ?><td data-colname="<?= $k ?>"><?= e($full[$k]) ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    <?php if (!$data): ?><tr><td colspan="<?= count($COLS) ?>" class="muted" style="text-align:center;padding:24px">No records match these filters.</td></tr><?php endif; ?>
  </table></div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
