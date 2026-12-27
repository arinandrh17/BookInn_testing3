<?php
/** Expects: $page_title, optional $crumbs = [[label, url|null], ...], $active (nav key) */
$u = current_user();
$page_title = $page_title ?? APP_NAME;
$crumbs = $crumbs ?? [[$page_title, null]];
$active = $active ?? '';


$_nav = [];
if ($u) {
    $_navGroups = [
        'Staff' => [
            ['home', 'Home', 'staff/home.php', 'calendar.view', 'home'],
            ['bookings', 'My bookings & payment', 'staff/bookings.php', 'booking.view_own', 'cal-check'],
            ['complaints', 'Complaints', 'staff/complaints.php', 'complaint.create', 'chat'],
            ['help', 'Help center', 'staff/help.php', 'help.view', 'help'],
        ],
        'Admin' => [
            ['dashboard', 'Dashboard', 'admin/dashboard.php', 'dashboard.view', 'grid'],
            ['a-bookings', 'Bookings & terms', 'admin/bookings.php', 'booking.view_all', 'cal-check'],
            ['availability', 'Availability & units', 'admin/availability.php', ['availability.manage', 'accommodation.manage'], 'cal'],
            ['a-complaints', 'Complaints', 'admin/complaints.php', 'complaint.manage', 'chat'],
            ['blacklist', 'Blacklist', 'admin/blacklist.php', 'blacklist.manage', 'ban'],
        ],
        'Super admin' => [
            ['users', 'User accounts', 'super/users.php', 'user.manage', 'users'],
            ['permissions', 'Permissions', 'super/permissions.php', 'permission.manage', 'shield'],
            ['audit', 'Audit trail', 'super/audit.php', 'audit.view', 'doc'],
        ],
        'Reports' => [
            ['summary', 'Summary & export', 'reports/summary.php', 'report.view', 'chart'],
        ],
    ];
    foreach ($_navGroups as $_g => $_items) {
        foreach ($_items as $_it) {
            if (can_any((array)$_it[3])) $_nav[$_g][] = $_it;
        }
    }
    $_unread = can('notification.view') ? (int)qval('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$u['id']]) : 0;
    $_notes = can('notification.view') ? qall('SELECT * FROM notifications WHERE user_id=? ORDER BY is_pinned DESC, created_at DESC LIMIT 8', [$u['id']]) : [];
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title) ?> · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=3">
</head>
<body>
<?php if ($u): ?>
<div class="app" id="app">
  <aside class="sidebar">
    <button class="sb-toggle" type="button" data-toggle-sidebar title="Expand / collapse menu"><?= icon('menu') ?></button>
    <a class="brand" href="<?= e(url('index.php')) ?>"><span class="brand-mark">B</span><span class="sb-label">BookInn</span></a>
    <nav>
      <?php foreach ($_nav as $_g => $_items): ?>
        <?php if (count($_nav) > 1): ?><div class="sb-group sb-label"><?= e($_g) ?></div><?php endif; ?>
        <?php foreach ($_items as [$_k, $_lb, $_hr, $_pm, $_ic]): ?>
          <a class="sb-item<?= $active === $_k ? ' active' : '' ?>" href="<?= e(url($_hr)) ?>" title="<?= e($_lb) ?>"><?= icon($_ic) ?><span class="sb-label"><?= e($_lb) ?></span></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sb-foot">
      <a class="avatar" href="<?= e(url('profile.php')) ?>" title="<?= e($u['name']) ?>"><?= e(initials($u['name'])) ?></a>
    </div>
  </aside>
  <div class="main">
    <header class="topbar">
      <div class="crumbs">
        <?php foreach ($crumbs as $_ci => [$_cl, $_cu]): ?>
          <?php if ($_ci): ?><span class="sep">›</span><?php endif; ?>
          <?php if ($_cu): ?><a href="<?= e(url($_cu)) ?>"><?= e($_cl) ?></a><?php else: ?><span><?= e($_cl) ?></span><?php endif; ?>
        <?php endforeach; ?>
      </div>
      <div class="top-actions">
        <?php if (can('booking.view_all') || can('user.manage')): ?>
          <form class="top-search" action="<?= e(url('search.php')) ?>" method="get">
            <?= icon('search', 16) ?><input type="search" name="q" placeholder="Search bookings, staff, units…" value="<?= e($_GET['q'] ?? '') ?>">
          </form>
        <?php endif; ?>
        <?php if (can('notification.view')): ?>
          <div class="dropdown">
            <button class="icon-btn" type="button" data-dropdown aria-label="Notifications, <?= $_unread ?> unread"><?= icon('bell') ?><?php if ($_unread): ?><span class="dot"><?= $_unread ?></span><?php endif; ?></button>
            <div class="menu notif-menu">
              <div class="menu-head"><strong>Notifications</strong>
                <form method="post" action="<?= e(url('notifications.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="link-btn">Mark all read</button></form>
              </div>
              <?php if (!$_notes): ?><div class="menu-empty">No notifications yet.</div><?php endif; ?>
              <?php foreach ($_notes as $_n): ?>
                <a class="notif<?= $_n['is_read'] ? '' : ' unread' ?><?= $_n['is_pinned'] ? ' pinned' : '' ?>" href="<?= e(url('notifications.php?open=' . $_n['id'])) ?>">
                  <?php if ($_n['is_pinned']): ?><span class="pin-tag"><?= icon('pin', 12) ?> Pinned</span><?php endif; ?>
                  <strong><?= e($_n['title']) ?></strong><span><?= e($_n['message']) ?></span><small><?= e(ago($_n['created_at'])) ?></small>
                </a>
              <?php endforeach; ?>
              <a class="menu-foot" href="<?= e(url('notifications.php')) ?>">View all notifications</a>
            </div>
          </div>
        <?php endif; ?>
        <div class="dropdown">
          <button class="user-chip" type="button" data-dropdown><span class="avatar sm"><?= e(initials($u['name'])) ?></span><span class="uc-name"><?= e($u['name']) ?></span><?= icon('down', 16) ?></button>
          <div class="menu user-menu">
            <div class="menu-head col"><strong><?= e($u['name']) ?></strong><small><?= e($u['role_name']) ?> · <?= e($u['staff_no']) ?></small></div>
            <a href="<?= e(url('profile.php')) ?>"><?= icon('user', 16) ?> My profile</a>
            <a href="<?= e(url('logout.php')) ?>"><?= icon('logout', 16) ?> Sign out</a>
          </div>
        </div>
      </div>
    </header>
    <main class="content">
      <?php foreach (flashes() as [$_ft, $_fm]): ?>
        <div class="alert alert-<?= e($_ft) ?>" data-dismiss><?= $_fm ?></div>
      <?php endforeach; ?>
<?php else: ?>
<main class="content bare">
<?php endif; ?>
