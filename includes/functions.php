<?php
// ---------------------------------------------------------------- URLs
function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;
    if (BASE_URL !== null) return $base = rtrim(BASE_URL, '/');
    $root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $doc  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    if ($doc !== '' && stripos($root, $doc) === 0) {
        $base = substr($root, strlen(rtrim($doc, '/')));
    } else {
        // Fallback: derive from the script path (one level deep folders: staff/, admin/, super/, reports/)
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $dir = dirname($script);
        if (preg_match('#/(staff|admin|super|reports)$#', $dir)) $dir = dirname($dir);
        $base = $dir;
    }
    $base = rtrim($base, '/');
    return $base;
}
function url(string $path = ''): string { return base_url() . '/' . ltrim($path, '/'); }
function redirect(string $path): void { header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path))); exit; }
function back(string $fallback = 'index.php'): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref && parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '')) { header('Location: ' . $ref); exit; }
    redirect($fallback);
}

// ---------------------------------------------------------------- output helpers
function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
function money($n): string { return 'RM ' . number_format((float)$n, 2); }
function initials(string $name): string
{
    $p = preg_split('/\s+/', trim($name));
    return strtoupper(substr($p[0] ?? '', 0, 1) . substr($p[1] ?? '', 0, 1));
}
function fmt_date($d, string $f = 'j M Y'): string { return $d ? date($f, strtotime($d)) : '—'; }
function fmt_dt($d): string { return $d ? date('j M Y, g:i a', strtotime($d)) : '—'; }
/** "22–26 Dec 2026" (check-out is the departure day) */
function fmt_range($in, $out, bool $year = true): string
{
    $a = strtotime($in); $b = strtotime($out);
    $y = $year ? ' ' . date('Y', $b) : '';
    if (date('Y-m', $a) === date('Y-m', $b)) return date('j', $a) . '–' . date('j M', $b) . $y;
    if (date('Y', $a) === date('Y', $b)) return date('j M', $a) . ' – ' . date('j M', $b) . $y;
    return date('j M Y', $a) . ' – ' . date('j M Y', $b);
}
function time_left($due): string
{
    $s = strtotime($due) - time();
    if ($s <= 0) return 'expired';
    $h = intdiv($s, 3600); $m = intdiv($s % 3600, 60);
    return ($h ? $h . 'h ' : '') . $m . 'm';
}
function ago($dt): string
{
    $s = time() - strtotime($dt);
    if ($s < 60) return 'just now';
    if ($s < 3600) return intdiv($s, 60) . ' min ago';
    if ($s < 86400) return intdiv($s, 3600) . 'h ago';
    $d = intdiv($s, 86400);
    if ($d < 31) return $d . ' day' . ($d > 1 ? 's' : '');
    $m = intdiv($d, 30);
    if ($m < 12) return $m . ' month' . ($m > 1 ? 's' : '');
    return intdiv($m, 12) . ' yr';
}

const BOOKING_STATUS = [
    'pending_payment' => ['Pending payment', 'badge-pending'],
    'confirmed'       => ['Confirmed', 'badge-dark'],
    'completed'       => ['Completed', 'badge-grey'],
    'cancelled_staff' => ['Cancelled by staff', 'badge-red'],
    'cancelled_admin' => ['Cancelled by admin', 'badge-red'],
    'expired'         => ['Expired (unpaid)', 'badge-outline'],
];
const COMPLAINT_STATUS = [
    'open' => ['Open', 'badge-orange'],
    'in_review' => ['In review', 'badge-dark'],
    'resolved' => ['Resolved', 'badge-grey'],
    'closed' => ['Closed', 'badge-outline'],
];
function status_label(string $s): string { return BOOKING_STATUS[$s][0] ?? ucfirst($s); }
function badge(string $s): string
{
    [$l, $c] = BOOKING_STATUS[$s] ?? [ucfirst(str_replace('_', ' ', $s)), 'badge-grey'];
    return '<span class="badge ' . $c . '">' . e($l) . '</span>';
}
function cbadge(string $s): string
{
    [$l, $c] = COMPLAINT_STATUS[$s] ?? [ucfirst($s), 'badge-grey'];
    return '<span class="badge ' . $c . '">' . e($l) . '</span>';
}
function payment_label(array $b): string
{
    switch ($b['status']) {
        case 'pending_payment': return 'Due ' . fmt_dt($b['payment_due_at']);
        case 'confirmed': case 'completed': return 'Paid';
        case 'cancelled_admin': return $b['refund_status'] === 'refunded' ? 'Refunded' : 'Not charged';
        case 'cancelled_staff': return $b['refund_status'] === 'not_refunded' ? 'Not refunded' : 'Not charged';
        case 'expired': return 'Not paid';
    }
    return '—';
}
function is_active_booking(string $s): bool { return in_array($s, ['pending_payment', 'confirmed'], true); }

// ---------------------------------------------------------------- CSRF + flash
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void
{
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? null)) {
        http_response_code(419);
        exit('Your session expired. Please go back and try again.');
    }
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
function old(string $k, $default = '') { return $_POST[$k] ?? $_GET[$k] ?? $default; }

// ---------------------------------------------------------------- settings / audit / notifications
function setting(string $key, $default = '')
{
    static $cache = null;
    if ($cache === null) $cache = array_column(qall('SELECT setting_key, setting_value FROM settings'), 'setting_value', 'setting_key');
    return $cache[$key] ?? $default;
}
function audit(string $action, ?string $entity = null, ?string $ref = null, ?string $details = null, ?int $uid = null): void
{
    q('INSERT INTO audit_logs (user_id, action, entity, entity_ref, details, ip_address) VALUES (?,?,?,?,?,?)',
      [$uid ?? ($_SESSION['uid'] ?? null), $action, $entity, $ref, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
}
function send_email(?int $uid, string $to, string $subject, string $body): void
{
    $status = 'logged';
    if (MAIL_ENABLED) {
        $ok = @mail($to, $subject, $body, 'From: ' . MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8");
        $status = $ok ? 'sent' : 'failed';
    }
    q('INSERT INTO email_log (user_id, to_email, subject, body, status) VALUES (?,?,?,?,?)', [$uid, $to, $subject, $body, $status]);
}
function notify(int $uid, string $type, string $title, string $message, ?string $link = null, ?int $booking_id = null, bool $pinned = false, bool $email = true): void
{
    q('INSERT INTO notifications (user_id, type, title, message, link, booking_id, is_pinned) VALUES (?,?,?,?,?,?,?)',
      [$uid, $type, $title, $message, $link, $booking_id, $pinned ? 1 : 0]);
    if ($email) {
        $u = qone('SELECT email FROM users WHERE id=?', [$uid]);
        if ($u) send_email($uid, $u['email'], '[BookInn] ' . $title, $message . "\n\n" . 'Open BookInn: ' . (isset($_SERVER['HTTP_HOST']) ? 'http://' . $_SERVER['HTTP_HOST'] . url($link ?? '') : ''));
    }
}
function notify_role_perm(string $perm, string $type, string $title, string $message, ?string $link = null, bool $email = false): void
{
    $ids = qall("SELECT DISTINCT u.id FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id JOIN permissions p ON p.id=rp.permission_id WHERE p.code=? AND u.status='active'", [$perm]);
    foreach ($ids as $r) notify((int)$r['id'], $type, $title, $message, $link, null, false, $email);
}

// ---------------------------------------------------------------- scheduler (runs on page load)
function run_scheduler(): void
{
    if (isset($_SESSION['sched_at']) && time() - $_SESSION['sched_at'] < 30) return;
    $_SESSION['sched_at'] = time();
    // 1. remove expired temporary locks
    q('DELETE FROM date_locks WHERE expires_at < NOW()');
    // 2. release unpaid bookings after the payment window
    foreach (qall("SELECT b.*, a.name AS acc FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id WHERE b.status='pending_payment' AND b.payment_due_at < NOW()") as $b) {
        q("UPDATE bookings SET status='expired', updated_at=NOW() WHERE id=?", [$b['id']]);
        q('UPDATE notifications SET is_pinned=0 WHERE booking_id=?', [$b['id']]);
        notify((int)$b['user_id'], 'booking_expired', 'Booking released · ' . $b['booking_no'],
            "Payment for {$b['acc']} was not made within " . setting('payment_window_hours', 24) . ' hours, so the dates were released.', 'staff/bookings.php?tab=cancelled', (int)$b['id']);
        audit('booking.expire', 'Booking', $b['booking_no'], 'Released after payment window', null);
    }
    // 3. complete stays that have ended
    q("UPDATE bookings SET status='completed', updated_at=NOW() WHERE status='confirmed' AND check_out <= CURDATE()");
    // 4. reminders 3 days and 1 day before check-in
    foreach ([3, 1] as $days) {
        $type = "reminder_{$days}d";
        $rows = qall("SELECT b.*, a.name AS acc, a.location FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id
                      WHERE b.status='confirmed' AND b.check_in = DATE_ADD(CURDATE(), INTERVAL $days DAY)
                      AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.booking_id=b.id AND n.type=?)", [$type]);
        foreach ($rows as $b) {
            notify((int)$b['user_id'], $type, "Reminder: check-in in $days day" . ($days > 1 ? 's' : '') . ' · ' . $b['booking_no'],
                "Your stay at {$b['acc']}, {$b['location']} starts on " . fmt_date($b['check_in'], 'D, j M Y') . '. Check-in from 3:00 pm.', 'staff/bookings.php', (int)$b['id']);
        }
    }
    // 5. unpin notifications for bookings no longer pending
    q("UPDATE notifications n JOIN bookings b ON b.id=n.booking_id SET n.is_pinned=0 WHERE n.is_pinned=1 AND b.status <> 'pending_payment'");
}

// ---------------------------------------------------------------- misc lookups
function accommodations(bool $only_bookable = false): array
{
    return qall('SELECT * FROM accommodations' . ($only_bookable ? " WHERE status='active'" : '') . ' ORDER BY name');
}
function locations(): array { return array_column(qall('SELECT DISTINCT location FROM accommodations ORDER BY location'), 'location'); }
function acc_types(): array { return ['Apartment', 'Serviced apartment', 'Landed', 'Staff quarters']; }
/** All photos of an accommodation: [['src' => url, 'caption' => ...], ...] (cached per request). */
function acc_photos(int $acc_id): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (qall('SELECT * FROM accommodation_photos ORDER BY accommodation_id, sort_order, id') as $p) {
            if (is_file(__DIR__ . '/../' . $p['path'])) $map[(int)$p['accommodation_id']][] = ['id' => (int)$p['id'], 'src' => url($p['path']), 'caption' => $p['caption'] ?: ''];
        }
    }
    return $map[$acc_id] ?? [];
}
function acc_placeholder(array $a): string
{
    $hue = (crc32($a['name'] ?? '') % 5);
    return '<div class="ph ph-' . $hue . '"><span>' . e(initials($a['name'] ?? '')) . '</span><small>' . e($a['type'] ?? '') . '</small></div>';
}
/** Cover image (first photo) or a placeholder tile. */
function acc_image(array $a): string
{
    $ph = acc_photos((int)$a['id']);
    if ($ph) return '<img src="' . e($ph[0]['src']) . '" alt="' . e($a['name']) . '" loading="lazy">';
    return acc_placeholder($a);
}
/**
 * Clickable photo preview that opens the gallery viewer.
 * $a needs id, name (+ optional type, location). $size: sm | md | lg | card
 */
function photo_preview(array $a, string $size = 'sm', string $extraClass = ''): string
{
    $ph = acc_photos((int)$a['id']);
    $title = $a['name'] . (!empty($a['location']) ? ' · ' . $a['location'] : '');
    if (!$ph) return '<span class="thumb thumb-' . $size . ' ' . $extraClass . '">' . acc_placeholder($a) . '</span>';
    $data = e(json_encode(array_map(fn($p) => ['src' => $p['src'], 'caption' => $p['caption']], $ph)));
    return '<button type="button" class="thumb thumb-' . $size . ' ' . $extraClass . '" data-gallery="' . $data . '" data-title="' . e($title) . '" title="View photos of ' . e($a['name']) . '">'
         . '<img src="' . e($ph[0]['src']) . '" alt="' . e($a['name']) . '" loading="lazy">'
         . (count($ph) > 1 ? '<span class="thumb-count">' . count($ph) . '</span>' : '') . '</button>';
}
function next_number(string $table, string $col, string $prefix, int $start): string
{
    $max = qval("SELECT MAX(CAST(SUBSTRING($col, " . (strlen($prefix) + 1) . ") AS UNSIGNED)) FROM $table");
    $n = max((int)$max, $start) + 1;
    return $prefix . ($prefix === 'C-' ? str_pad((string)$n, 4, '0', STR_PAD_LEFT) : $n);
}
function months_ahead_limit(): string
{
    return date('Y-m-d', strtotime('+' . (int)setting('advance_months', 3) . ' months'));
}

// ---------------------------------------------------------------- icons (Lucide-style paths)
function icon(string $n, int $s = 20): string
{
    $p = [
        'home' => 'M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z',
        'cal-check' => 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM9 15l2 2 4-4',
        'cal' => 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
        'chat' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
        'help' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01',
        'grid' => 'M3 3h7v7H3zM14 3h7v4h-7zM14 11h7v10h-7zM3 14h7v7H3z',
        'ban' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM5.6 5.6l12.8 12.8',
        'chart' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        'users' => 'M2 21a7 7 0 0 1 14 0M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM17 11a3 3 0 1 0 0-6M22 21a6 6 0 0 0-4-5.6',
        'shield' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
        'doc' => 'M4 4h12l4 4v12H4zM8 12h8M8 16h6',
        'bell' => 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'down' => 'M6 9l6 6 6-6',
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3',
        'logout' => 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
        'user' => 'M20 21a8 8 0 0 0-16 0M12 13a5 5 0 1 0 0-10 5 5 0 0 0 0 10z',
        'pin' => 'M12 17v5M9 3h6l-1 6 3 3v2H7v-2l3-3z',
        'star' => 'M12 2l3 7 7 .6-5.3 4.7 1.6 7.2L12 17.8 5.7 21.5l1.6-7.2L2 9.6 9 9z',
        'home2' => 'M4 21V9l8-6 8 6v12',
        'x' => 'M18 6 6 18M6 6l12 12',
    ];
    $d = $p[$n] ?? '';
    $fill = $n === 'star' ? 'currentColor' : 'none';
    return '<svg class="ic" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="' . $fill . '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
}
