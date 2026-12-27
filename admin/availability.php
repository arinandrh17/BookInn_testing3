<?php
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('availability.manage', 'accommodation.manage');

function take_photo_uploads(string $field): array
{
    $ok = []; $err = [];
    if (empty($_FILES[$field]['name'])) return [$ok, $err];
    $names = (array)$_FILES[$field]['name'];
    foreach ($names as $i => $name) {
        if ($name === '' || ($_FILES[$field]['error'][$i] ?? 4) === UPLOAD_ERR_NO_FILE) continue;
        $tmp = $_FILES[$field]['tmp_name'][$i]; $size = $_FILES[$field]['size'][$i];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($_FILES[$field]['error'][$i] !== UPLOAD_ERR_OK) { $err[] = "$name could not be uploaded."; continue; }
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !@getimagesize($tmp)) { $err[] = "$name is not a JPG, PNG or WEBP image."; continue; }
        if ($size > 4 * 1024 * 1024) { $err[] = "$name is larger than 4 MB."; continue; }
        $ok[] = [$tmp, $ext, pathinfo($name, PATHINFO_FILENAME)];
    }
    if (count($ok) > 10) $err[] = 'Upload at most 10 photos at a time.';
    return [$ok, $err];
}
function save_photos(int $acc_id, array $uploads, string $accName): void
{
    if (!$uploads) return;
    $dir = __DIR__ . '/../uploads/accommodations';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $order = (int)qval('SELECT COALESCE(MAX(sort_order),0) FROM accommodation_photos WHERE accommodation_id=?', [$acc_id]);
    foreach ($uploads as [$tmp, $ext, $base]) {
        $fn = 'acc' . $acc_id . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        if (move_uploaded_file($tmp, "$dir/$fn")) {
            q('INSERT INTO accommodation_photos (accommodation_id, path, caption, sort_order) VALUES (?,?,?,?)', [$acc_id, 'uploads/accommodations/' . $fn, mb_substr(ucfirst(str_replace(['_', '-'], ' ', $base)), 0, 120), ++$order]);
        }
    }
    audit('accommodation.photos', 'Accommodation', $accName, 'Uploaded ' . count($uploads) . ' photo(s)');
}

$tab = $_GET['tab'] ?? (can('availability.manage') ? 'calendar' : 'units');

if (is_post()) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    if ($a === 'block' && can('availability.manage')) {
        $acc = qone('SELECT * FROM accommodations WHERE id=?', [(int)$_POST['accommodation_id']]);
        $from = $_POST['from'] ?? ''; $to = $_POST['to'] ?? ''; $reason = trim($_POST['reason'] ?? '');
        if (!$acc || !$from || !$to || $to < $from || $reason === '') { flash('error', 'Choose a unit, a valid date range and a reason.'); redirect('admin/availability.php'); }
        $toEx = date('Y-m-d', strtotime($to . ' +1 day'));
        $clash = qall("SELECT * FROM bookings WHERE accommodation_id=? AND status IN ('pending_payment','confirmed') AND check_in < ? AND check_out > ?", [$acc['id'], $toEx, $from]);
        if ($clash && empty($_POST['cancel_overlap'])) {
            flash('error', 'These dates overlap ' . count($clash) . ' active booking(s): ' . e(implode(', ', array_column($clash, 'booking_no'))) . '. Tick “Cancel overlapping bookings and refund staff” to continue.');
            redirect('admin/availability.php?m=' . substr($from, 0, 7));
        }
        q('INSERT INTO blocked_dates (accommodation_id, start_date, end_date, reason, created_by) VALUES (?,?,?,?,?)', [$acc['id'], $from, $to, $reason, uid()]);
        foreach ($clash as $b) cancel_booking($b, 'Maintenance (admin): ' . $reason, true);
        audit('blocked_dates.create', 'Accommodation', $acc['name'], 'Blocked ' . fmt_range($from, $toEx) . ": $reason" . ($clash ? ' · cancelled ' . count($clash) . ' booking(s) with refund' : ''));
        flash('success', e($acc['name']) . ' blocked for ' . e(fmt_date($from)) . ' – ' . e(fmt_date($to)) . '.' . ($clash ? ' ' . count($clash) . ' booking(s) were cancelled and refunded.' : ''));
        redirect('admin/availability.php?m=' . substr($from, 0, 7));
    }
    if ($a === 'unblock' && can('availability.manage')) {
        $bd = qone('SELECT bd.*, a.name FROM blocked_dates bd JOIN accommodations a ON a.id=bd.accommodation_id WHERE bd.id=?', [(int)$_POST['id']]);
        if ($bd) {
            q('DELETE FROM blocked_dates WHERE id=?', [$bd['id']]);
            audit('blocked_dates.delete', 'Accommodation', $bd['name'], 'Unblocked ' . fmt_date($bd['start_date']) . ' – ' . fmt_date($bd['end_date']));
            flash('success', e($bd['name']) . ' is bookable again on those dates.');
        }
        back('admin/availability.php');
    }
    if ($a === 'acc_save' && can('accommodation.manage')) {
        $id = (int)($_POST['id'] ?? 0);
        $fields = ['code', 'name', 'location', 'type', 'address', 'capacity', 'bedrooms', 'price_per_night', 'access_cards', 'facilities', 'description', 'status'];
        $d = [];
        foreach ($fields as $k) $d[$k] = trim($_POST[$k] ?? '');
        $err = [];
        if ($d['name'] === '' || $d['location'] === '') $err[] = 'Name and location are required.';
        if (!in_array($d['type'], acc_types(), true)) $err[] = 'Choose a valid type.';
        if (!in_array($d['status'], ['active', 'maintenance', 'inactive'], true)) $d['status'] = 'active';
        if ((float)$d['price_per_night'] < 0 || (int)$d['capacity'] < 1) $err[] = 'Check the price and capacity.';
        if ($d['code'] === '') $d['code'] = 'ACC-' . str_pad((string)((int)qval('SELECT MAX(id) FROM accommodations') + 1), 3, '0', STR_PAD_LEFT);
        if (qval('SELECT COUNT(*) FROM accommodations WHERE code=? AND id<>?', [$d['code'], $id])) $err[] = 'That unit code is already used.';
        // photo uploads (multiple)
        [$uploads, $upErr] = take_photo_uploads('images');
        $err = array_merge($err, $upErr);
        if ($err) { flash('error', '<ul><li>' . implode('</li><li>', array_map('e', $err)) . '</li></ul>'); redirect('admin/availability.php?tab=units'); }
        $vals = [$d['code'], $d['name'], $d['location'], $d['type'], $d['address'], (int)$d['capacity'], (int)$d['bedrooms'], (float)$d['price_per_night'], (int)$d['access_cards'], $d['facilities'], $d['description'], $d['status']];
        if ($id) {
            q('UPDATE accommodations SET code=?, name=?, location=?, type=?, address=?, capacity=?, bedrooms=?, price_per_night=?, access_cards=?, facilities=?, description=?, status=?, updated_at=NOW() WHERE id=?', array_merge($vals, [$id]));
            audit('accommodation.update', 'Accommodation', $d['name'], 'Updated details · status ' . $d['status']);
        } else {
            q('INSERT INTO accommodations (code, name, location, type, address, capacity, bedrooms, price_per_night, access_cards, facilities, description, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', $vals);
            $id = (int)db()->lastInsertId();
            audit('accommodation.create', 'Accommodation', $d['name'], 'Registered new accommodation');
        }
        save_photos($id, $uploads, $d['name']);
        flash('success', e($d['name']) . ' saved.');
        redirect('admin/availability.php?tab=units');
    }
    if (in_array($a, ['photo_add', 'photo_delete', 'photo_cover', 'photo_caption'], true) && can('accommodation.manage')) {
        if ($a === 'photo_add') {
            $acc = qone('SELECT * FROM accommodations WHERE id=?', [(int)$_POST['accommodation_id']]);
            [$uploads, $upErr] = take_photo_uploads('images');
            if (!$acc) flash('error', 'Accommodation not found.');
            elseif ($upErr) flash('error', '<ul><li>' . implode('</li><li>', array_map('e', $upErr)) . '</li></ul>');
            elseif (!$uploads) flash('error', 'Choose at least one photo.');
            else { save_photos((int)$acc['id'], $uploads, $acc['name']); flash('success', count($uploads) . ' photo(s) added to ' . e($acc['name']) . '.'); }
            redirect('admin/availability.php?tab=units&photos=' . (int)$_POST['accommodation_id']);
        }
        $ph = qone('SELECT p.*, a.name FROM accommodation_photos p JOIN accommodations a ON a.id=p.accommodation_id WHERE p.id=?', [(int)$_POST['photo_id']]);
        if ($ph) {
            if ($a === 'photo_delete') {
                q('DELETE FROM accommodation_photos WHERE id=?', [$ph['id']]);
                if (strpos($ph['path'], 'uploads/accommodations/') === 0 && strpos($ph['path'], '/seed/') === false) @unlink(__DIR__ . '/../' . $ph['path']);
                audit('accommodation.photos', 'Accommodation', $ph['name'], 'Deleted a photo');
                flash('success', 'Photo deleted.');
            }
            if ($a === 'photo_cover') {
                q('UPDATE accommodation_photos SET sort_order=sort_order+1 WHERE accommodation_id=?', [$ph['accommodation_id']]);
                q('UPDATE accommodation_photos SET sort_order=0 WHERE id=?', [$ph['id']]);
                audit('accommodation.photos', 'Accommodation', $ph['name'], 'Changed cover photo');
                flash('success', 'Cover photo updated.');
            }
            if ($a === 'photo_caption') {
                q('UPDATE accommodation_photos SET caption=? WHERE id=?', [mb_substr(trim($_POST['caption'] ?? ''), 0, 120), $ph['id']]);
                flash('success', 'Caption saved.');
            }
        }
        redirect('admin/availability.php?tab=units&photos=' . (int)($ph['accommodation_id'] ?? 0));
    }
    if ($a === 'acc_delete' && can('accommodation.manage')) {
        $acc = qone('SELECT * FROM accommodations WHERE id=?', [(int)$_POST['id']]);
        if ($acc) {
            if (qval('SELECT COUNT(*) FROM bookings WHERE accommodation_id=?', [$acc['id']])) {
                q("UPDATE accommodations SET status='inactive', updated_at=NOW() WHERE id=?", [$acc['id']]);
                flash('info', e($acc['name']) . ' has booking history, so it was set to Inactive instead of being deleted.');
                audit('accommodation.deactivate', 'Accommodation', $acc['name'], 'Set inactive (has booking history)');
            } else {
                q('DELETE FROM accommodations WHERE id=?', [$acc['id']]);
                flash('success', e($acc['name']) . ' deleted.');
                audit('accommodation.delete', 'Accommodation', $acc['name'], 'Deleted accommodation');
            }
        }
        redirect('admin/availability.php?tab=units');
    }
    redirect('admin/availability.php');
}

$accs = accommodations();
$page_title = 'Availability'; $active = 'availability';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Availability</h1><?php if (can('accommodation.manage')): ?><button class="btn" data-open="accModal" data-fill='<?= e(json_encode(['id' => '', 'code' => '', 'name' => '', 'location' => '', 'type' => 'Apartment', 'address' => '', 'capacity' => 4, 'bedrooms' => 2, 'price_per_night' => '', 'access_cards' => 2, 'facilities' => '', 'description' => '', 'status' => 'active', 'title' => 'Add accommodation'])) ?>'>+ Add accommodation</button><?php endif; ?></div>
<div class="tabs">
  <?php if (can('availability.manage')): ?><a class="<?= $tab === 'calendar' ? 'on' : '' ?>" href="?tab=calendar">Availability calendar</a><?php endif; ?>
  <?php if (can('accommodation.manage')): ?><a class="<?= $tab === 'units' ? 'on' : '' ?>" href="?tab=units">Accommodations (<?= count($accs) ?>)</a><?php endif; ?>
</div>

<?php if ($tab === 'calendar' && can('availability.manage')):
  $m = preg_match('/^\d{4}-\d{2}$/', $_GET['m'] ?? '') ? $_GET['m'] : date('Y-m');
  $first = $m . '-01'; $dim = (int)date('t', strtotime($first)); $end = date('Y-m-d', strtotime($first . " +$dim days"));
  $ev = availability_events($first, $end, null, null, true);
  $units = array_values(array_filter($accs, fn($a) => $a['status'] !== 'inactive'));
  $today = date('Y-m-d');
  $blocked = qall('SELECT bd.*, a.name, us.name AS by_name FROM blocked_dates bd JOIN accommodations a ON a.id=bd.accommodation_id LEFT JOIN users us ON us.id=bd.created_by WHERE bd.end_date >= CURDATE() ORDER BY bd.start_date'); ?>
  <div class="card">
    <div class="btn-row" style="justify-content:space-between;margin-bottom:14px">
      <div class="btn-row"><a class="btn btn-outline" href="?m=<?= date('Y-m', strtotime($first . ' -1 month')) ?>">‹</a><h2 style="margin:0 8px">All units · <?= date('F Y', strtotime($first)) ?></h2><a class="btn btn-outline" href="?m=<?= date('Y-m', strtotime($first . ' +1 month')) ?>">›</a></div>
      <div class="legend"><span><i class="sw booked"></i>Booked</span><span><i class="sw locked"></i>Locked</span><span><i class="sw blocked"></i>Blocked</span><span><i class="sw free"></i>Available</span></div>
    </div>
    <div class="avail" style="grid-template-columns:170px repeat(<?= $dim ?>, minmax(22px,1fr))">
      <span></span><?php for ($d = 1; $d <= $dim; $d++): $ds = sprintf('%s-%02d', $m, $d); ?><span class="d <?= date('N', strtotime($ds)) >= 6 ? 'we' : '' ?>"><?= $d ?></span><?php endfor; ?>
      <?php foreach ($units as $a): ?>
        <span class="u"><?= e($a['name']) ?><?= $a['status'] === 'maintenance' ? ' <small class="muted" style="display:inline">(maint.)</small>' : '' ?></span>
        <?php for ($d = 1; $d <= $dim; $d++):
          $ds = sprintf('%s-%02d', $m, $d); $cls = ''; $tip = $ds;
          foreach ($ev as $x) if ($x['acc_id'] === (int)$a['id'] && $x['start'] <= $ds && $x['end'] > $ds) {
              $cls = $x['type']; $tip = $x['type'] === 'blocked' ? 'Blocked: ' . $x['ref'] : $x['ref'] . ($x['user'] ? ' · ' . $x['user'] : '') . ' · ' . $x['type'];
              if ($x['type'] === 'booked') break;
          } ?>
          <span class="c <?= $cls ?><?= $ds === $today ? ' today' : '' ?>" title="<?= e($a['name'] . ' · ' . fmt_date($ds, 'j M') . ' · ' . ($cls ? $tip : 'Available')) ?>"></span>
        <?php endfor; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <form class="card" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="block">
    <h2>Block dates</h2>
    <div class="grid" style="grid-template-columns:200px 160px 160px 1fr;gap:12px">
      <div class="field"><label>Unit</label><select name="accommodation_id" required><?php foreach ($units as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>From</label><input type="date" name="from" required min="<?= $today ?>"></div>
      <div class="field"><label>To</label><input type="date" name="to" required min="<?= $today ?>"></div>
      <div class="field"><label>Reason</label><input name="reason" required placeholder="e.g. Maintenance: plumbing"></div>
    </div>
    <label class="check" style="margin-bottom:14px"><input type="checkbox" name="cancel_overlap" value="1" checked> Cancel overlapping bookings and refund staff (admin cancellation)</label>
    <button class="btn">Block dates</button>
  </form>
  <div class="card flush">
    <div style="padding:16px 16px 4px"><h2 style="margin:0">Blocked dates</h2><p class="muted">Unblock a period to make the unit bookable again on those dates.</p></div>
    <table class="table"><tr><th>Unit</th><th>Dates</th><th>Reason</th><th>Blocked by</th><th>Action</th></tr>
      <?php foreach ($blocked as $b): ?><tr><td><b><?= e($b['name']) ?></b></td><td><?= fmt_date($b['start_date']) ?> – <?= fmt_date($b['end_date']) ?></td><td><?= e($b['reason']) ?></td><td class="muted"><?= e(explode(' ', $b['by_name'] ?? '—')[0]) ?> · <?= fmt_date($b['created_at'], 'j M') ?></td>
        <td><form method="post" data-confirm="Unblock these dates?"><?= csrf_field() ?><input type="hidden" name="action" value="unblock"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-outline btn-sm">Unblock</button></form></td></tr><?php endforeach; ?>
      <?php if (!$blocked): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:24px">No current or upcoming blocked dates.</td></tr><?php endif; ?>
    </table>
  </div>

<?php elseif ($tab === 'units' && can('accommodation.manage')): ?>
  <div class="card flush table-wrap">
    <table class="table"><tr><th></th><th>Unit</th><th>Location &amp; type</th><th>Capacity</th><th>Rate / night</th><th>Bookings (yr)</th><th>Status</th><th>Actions</th></tr>
      <?php foreach ($accs as $a): $cnt = (int)qval("SELECT COUNT(*) FROM bookings WHERE accommodation_id=? AND YEAR(check_in)=YEAR(CURDATE()) AND status IN ('pending_payment','confirmed','completed')", [$a['id']]); ?>
      <tr>
        <td style="width:90px"><?= photo_preview($a) ?></td>
        <td><b><?= e($a['name']) ?></b><small class="muted"><?= e($a['code']) ?> · <?= e($a['facilities']) ?></small></td>
        <td><?= e($a['location']) ?><small class="muted"><?= e($a['type']) ?></small></td>
        <td><?= (int)$a['capacity'] ?> pax<small class="muted"><?= (int)$a['bedrooms'] ?> bedrooms · <?= (int)$a['access_cards'] ?> cards</small></td>
        <td><?= money($a['price_per_night']) ?></td>
        <td><?= $cnt ?></td>
        <td><span class="badge <?= $a['status'] === 'active' ? 'badge-dark' : ($a['status'] === 'maintenance' ? 'badge-pending' : 'badge-outline') ?>"><?= ucfirst($a['status']) ?></span></td>
        <td><div class="actions">
          <button class="btn btn-outline btn-sm" data-open="photos<?= $a['id'] ?>">Photos (<?= count(acc_photos((int)$a['id'])) ?>)</button>
          <button class="btn btn-outline btn-sm" data-open="accModal" data-fill='<?= e(json_encode(array_merge(array_intersect_key($a, array_flip(['id', 'code', 'name', 'location', 'type', 'address', 'capacity', 'bedrooms', 'price_per_night', 'access_cards', 'facilities', 'description', 'status'])), ['title' => 'Edit ' . $a['name']]))) ?>'>Edit</button>
          <form method="post" data-confirm="Delete <?= e($a['name']) ?>? Units with booking history are set to Inactive instead."><?= csrf_field() ?><input type="hidden" name="action" value="acc_delete"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-danger-outline btn-sm">Delete</button></form>
        </div></td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <?php foreach ($accs as $a): $phs = acc_photos((int)$a['id']); ?>
  <div class="modal<?= (int)($_GET['photos'] ?? 0) === (int)$a['id'] ? ' open' : '' ?>" id="photos<?= $a['id'] ?>"><div class="modal-box wide">
    <div class="modal-head"><h2>Photos · <?= e($a['name']) ?></h2><button class="x" data-close><?= icon('x') ?></button></div>
    <?php if (!$phs): ?><p class="muted">No photos yet. Staff will see a placeholder until you add some.</p><?php endif; ?>
    <div class="grid g-3" style="margin-bottom:16px">
      <?php foreach ($phs as $i => $p): ?>
        <div style="border:1px solid var(--line);border-radius:10px;overflow:hidden">
          <div style="position:relative;height:130px"><img src="<?= e($p['src']) ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php if ($i === 0): ?><span class="badge badge-orange" style="position:absolute;left:8px;top:8px">Cover</span><?php endif; ?></div>
          <div style="padding:10px">
            <form method="post" class="btn-row" style="margin-bottom:8px"><?= csrf_field() ?><input type="hidden" name="action" value="photo_caption"><input type="hidden" name="photo_id" value="<?= $p['id'] ?>">
              <input name="caption" value="<?= e($p['caption']) ?>" placeholder="Caption" style="height:34px;flex:1"><button class="btn btn-outline btn-sm">Save</button></form>
            <div class="btn-row">
              <?php if ($i > 0): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="photo_cover"><input type="hidden" name="photo_id" value="<?= $p['id'] ?>"><button class="btn btn-outline btn-sm">Make cover</button></form><?php endif; ?>
              <form method="post" data-confirm="Delete this photo?"><?= csrf_field() ?><input type="hidden" name="action" value="photo_delete"><input type="hidden" name="photo_id" value="<?= $p['id'] ?>"><button class="btn btn-danger-outline btn-sm">Delete</button></form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <form method="post" enctype="multipart/form-data" class="btn-row" style="justify-content:space-between;border-top:1px solid var(--line);padding-top:14px"><?= csrf_field() ?>
      <input type="hidden" name="action" value="photo_add"><input type="hidden" name="accommodation_id" value="<?= $a['id'] ?>">
      <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required style="height:auto;padding:8px;flex:1">
      <button class="btn">Upload photos</button>
    </form>
  </div></div>
  <?php endforeach; ?>
<?php endif; ?>

<?php if (can('accommodation.manage')): ?>
<div class="modal <?= isset($_GET['edit']) ? '' : '' ?>" id="accModal"><div class="modal-box wide">
  <div class="modal-head"><h2 data-text="title">Accommodation</h2><button class="x" data-close><?= icon('x') ?></button></div>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="acc_save"><input type="hidden" name="id">
    <div class="grid g-3">
      <div class="field" style="grid-column:span 2"><label>Name</label><input name="name" required></div>
      <div class="field"><label>Unit code</label><input name="code" placeholder="auto"></div>
      <div class="field"><label>Location (city)</label><input name="location" required list="locs"></div>
      <div class="field"><label>Type</label><select name="type"><?php foreach (acc_types() as $t): ?><option><?= e($t) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Status</label><select name="status"><option value="active">Active (bookable)</option><option value="maintenance">Maintenance</option><option value="inactive">Inactive</option></select></div>
      <div class="field" style="grid-column:span 3"><label>Address</label><input name="address"></div>
      <div class="field"><label>Capacity (pax)</label><input type="number" name="capacity" min="1" max="30" required></div>
      <div class="field"><label>Bedrooms</label><input type="number" name="bedrooms" min="0" max="20"></div>
      <div class="field"><label>Rate per night (RM)</label><input type="number" step="0.01" min="0" name="price_per_night" required></div>
      <div class="field"><label>Access cards included</label><input type="number" name="access_cards" min="0" max="10"></div>
      <div class="field" style="grid-column:span 2"><label>Facilities</label><input name="facilities" placeholder="Wi-Fi, Pool, Parking"></div>
      <div class="field" style="grid-column:span 3"><label>Description</label><textarea name="description" rows="3"></textarea></div>
      <div class="field" style="grid-column:span 3"><label>Add photos (JPG/PNG/WEBP, max 4 MB each, up to 10)</label><input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple style="height:auto;padding:8px"><div class="hint">The first photo is the cover. Manage, reorder or delete photos with the Photos button.</div></div>
    </div>
    <datalist id="locs"><?php foreach (locations() as $l): ?><option><?= e($l) ?></option><?php endforeach; ?></datalist>
    <div class="btn-row" style="justify-content:flex-end"><button type="button" class="btn btn-outline" data-close>Cancel</button><button class="btn">Save accommodation</button></div>
  </form>
</div></div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
