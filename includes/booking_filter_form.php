<?php
/** Renders the booking filter card. Expects $f (normalized filters) and optional $extraHidden (array) and $statusSet. */
$statusSet = $statusSet ?? ['all' => 'All', 'active' => 'Active', 'pending_payment' => 'Pending payment', 'confirmed' => 'Confirmed', 'inactive' => 'Inactive'];
$depts = qall('SELECT * FROM departments ORDER BY name');
?>
<form class="card" method="get" style="margin-bottom:16px" id="filterForm">
  <?php foreach (($extraHidden ?? []) as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
  <h2>Filter <?= e($filterNoun ?? 'bookings') ?></h2>
  <div class="filters">
    <div class="field"><label>Check-in from</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label>Check-in to</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="field"><label>Accommodation</label><select name="acc"><option value="">All</option><?php foreach (accommodations() as $a): ?><option value="<?= $a['id'] ?>" <?= (string)$f['acc'] === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Location</label><select name="loc"><option value="">All</option><?php foreach (locations() as $l): ?><option <?= $f['loc'] === $l ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Staff name / no.</label><input name="staff" value="<?= e($f['staff']) ?>" placeholder="e.g. S10234"></div>
    <div class="field"><label>Department</label><select name="dept"><option value="">All</option><?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= (string)$f['dept'] === (string)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Payment</label><select name="pay"><?php foreach (['' => 'All', 'paid' => 'Paid', 'pending' => 'Pending', 'refunded' => 'Refunded', 'not_refunded' => 'Not refunded', 'unpaid' => 'Not paid / not charged'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['pay'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="btn-row" style="margin-top:14px">
    <span style="font-weight:500;margin-right:4px">Status</span>
    <input type="hidden" name="status" id="statusInput" value="<?= e($f['status']) ?>">
    <?php foreach ($statusSet as $k => $l): ?><button type="submit" class="chip <?= $f['status'] === $k ? 'on' : '' ?>" onclick="document.getElementById('statusInput').value='<?= $k ?>'"><?= e($l) ?></button><?php endforeach; ?>
    <span class="right btn-row"><a class="btn btn-outline" href="?<?= e(http_build_query($extraHidden ?? [])) ?>">Reset</a><button class="btn" type="submit">Apply filters</button></span>
  </div>
  <?= $filterExtra ?? '' ?>
</form>
