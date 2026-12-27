<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_perm('booking.view_all', 'user.manage');
$s = trim($_GET['q'] ?? '');
$like = '%' . $s . '%';
$bookings = $users = $units = [];
if ($s !== '') {
    if (can('booking.view_all')) {
        $bookings = qall('SELECT b.*, u.name AS uname, u.staff_no, a.name AS acc FROM bookings b JOIN users u ON u.id=b.user_id JOIN accommodations a ON a.id=b.accommodation_id
                          WHERE b.booking_no LIKE ? OR u.name LIKE ? OR u.staff_no LIKE ? OR a.name LIKE ? ORDER BY b.check_in DESC LIMIT 30', [$like, $like, $like, $like]);
        $units = qall('SELECT * FROM accommodations WHERE name LIKE ? OR location LIKE ? OR code LIKE ?', [$like, $like, $like]);
    }
    $users = qall('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.name LIKE ? OR u.staff_no LIKE ? OR u.email LIKE ? LIMIT 30', [$like, $like, $like]);
}
$page_title = 'Search';
include __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h1>Search results</h1><div class="sub">for “<?= e($s) ?>”</div></div></div>
<?php if ($units): ?><div class="card flush"><div style="padding:14px 16px"><h2 style="margin:0">Accommodations</h2></div><table class="table"><tr><th>Unit</th><th>Location</th><th>Type</th><th>Status</th></tr>
<?php foreach ($units as $a): ?><tr><td><a href="<?= e(url('admin/availability.php?tab=units&edit=' . $a['id'])) ?>"><b><?= e($a['name']) ?></b></a></td><td><?= e($a['location']) ?></td><td><?= e($a['type']) ?></td><td><?= e(ucfirst($a['status'])) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php if ($bookings): ?><div class="card flush"><div style="padding:14px 16px"><h2 style="margin:0">Bookings</h2></div><table class="table"><tr><th>Booking</th><th>Staff</th><th>Accommodation</th><th>Dates</th><th>Status</th></tr>
<?php foreach ($bookings as $b): ?><tr><td><a href="<?= e(url('admin/bookings.php?q=' . urlencode($b['booking_no']) . '&from=&to=')) ?>"><b><?= e($b['booking_no']) ?></b></a></td><td><?= e($b['uname']) ?> <small><?= e($b['staff_no']) ?></small></td><td><?= e($b['acc']) ?></td><td><?= e(fmt_range($b['check_in'], $b['check_out'])) ?></td><td><?= badge($b['status']) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php if ($users): ?><div class="card flush"><div style="padding:14px 16px"><h2 style="margin:0">People</h2></div><table class="table"><tr><th>Name</th><th>Staff ID</th><th>Email</th><th>Role</th></tr>
<?php foreach ($users as $x): ?><tr><td><b><?= e($x['name']) ?></b></td><td><?= e($x['staff_no']) ?></td><td><?= e($x['email']) ?></td><td><?= e($x['role']) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php if (!$units && !$bookings && !$users): ?><div class="card empty"><h2>No results</h2><p class="muted">Try a booking number (BK-20931), staff name or ID, or a unit name.</p></div><?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
