<?php
/*
 * Booking rules (from "Booking Terms"):
 *  1. Modify freely before payment; after payment only dates/location with the same number of nights.
 *  2. A staff member cannot hold two locations on the same dates.
 *  3. Payment within 24 hours (payment_window_hours).
 *  4. Blacklisted users can sign in but cannot make bookings.
 *  5. Complaints only for current or past bookings.
 *  8. Max 3 bookings of the same accommodation per calendar year.
 *  9. Staff cancellations are not refunded; admin cancellations are refunded.
 * 10. Reservations up to 3 months in advance.
 * Dates: check_out is the departure day (exclusive).
 */

/** Why a unit is unavailable for [ci, co). Empty array = free. */
function unit_conflicts(int $acc, string $ci, string $co, ?int $exclude_booking = null, ?int $ignore_lock_user = null): array
{
    $out = [];
    $b = qone("SELECT booking_no, status FROM bookings WHERE accommodation_id=? AND status IN ('pending_payment','confirmed')
               AND check_in < ? AND check_out > ? AND id <> ? LIMIT 1", [$acc, $co, $ci, $exclude_booking ?? 0]);
    if ($b) $out[] = $b['status'] === 'confirmed' ? 'booked' : 'locked (awaiting payment)';
    $l = qone('SELECT id FROM date_locks WHERE accommodation_id=? AND expires_at > NOW() AND check_in < ? AND check_out > ? AND user_id <> ? LIMIT 1',
              [$acc, $co, $ci, $ignore_lock_user ?? 0]);
    if ($l) $out[] = 'being booked by another staff member';
    $bl = qone('SELECT reason FROM blocked_dates WHERE accommodation_id=? AND start_date < ? AND end_date >= ? LIMIT 1', [$acc, $co, $ci]);
    if ($bl) $out[] = 'blocked (' . $bl['reason'] . ')';
    return $out;
}

function user_overlap(int $uid, string $ci, string $co, ?int $exclude_booking = null): ?array
{
    return qone("SELECT b.booking_no, a.name FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id
                 WHERE b.user_id=? AND b.status IN ('pending_payment','confirmed') AND b.check_in < ? AND b.check_out > ? AND b.id <> ? LIMIT 1",
                [$uid, $co, $ci, $exclude_booking ?? 0]);
}

function year_count(int $uid, int $acc, int $year, ?int $exclude_booking = null): int
{
    return (int)qval("SELECT COUNT(*) FROM bookings WHERE user_id=? AND accommodation_id=? AND YEAR(check_in)=?
                      AND status IN ('pending_payment','confirmed','completed') AND id <> ?", [$uid, $acc, $year, $exclude_booking ?? 0]);
}

function nights_between(string $ci, string $co): int
{
    return (int)round((strtotime($co) - strtotime($ci)) / 86400);
}

/**
 * Validate a booking request. Returns a list of error messages (empty = OK).
 * $exclude_booking is set when modifying an existing booking.
 */
function validate_booking(array $user, ?array $acc, string $ci, string $co, int $guests, ?int $exclude_booking = null, bool $is_new = true): array
{
    $err = [];
    $today = date('Y-m-d');
    if ($is_new && !empty($user['blacklist'])) {
        $err[] = 'Your account is blacklisted' . ($user['blacklist']['until_date'] ? ' until ' . fmt_date($user['blacklist']['until_date']) : '') . ', so you cannot make bookings.';
        return $err;
    }
    if (!$acc) { $err[] = 'Please choose an accommodation.'; return $err; }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ci) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $co)) { $err[] = 'Please choose valid dates.'; return $err; }
    if ($ci < $today) $err[] = 'Check-in cannot be in the past.';
    if ($co <= $ci) $err[] = 'Check-out must be after check-in.';
    $limit = months_ahead_limit();
    if ($ci > $limit) $err[] = 'Reservations can only be made up to ' . setting('advance_months', 3) . ' months in advance (until ' . fmt_date($limit) . ').';
    if ($acc['status'] !== 'active') $err[] = $acc['name'] . ' is not open for booking right now.';
    if ($guests < 1) $err[] = 'At least 1 guest is required.';
    if ($guests > (int)$acc['capacity']) $err[] = $acc['name'] . ' fits a maximum of ' . $acc['capacity'] . ' guests.';
    if ($err) return $err;

    $c = unit_conflicts((int)$acc['id'], $ci, $co, $exclude_booking, (int)$user['id']);
    if ($c) $err[] = $acc['name'] . ' is not available for those dates: ' . implode(', ', $c) . '.';
    $o = user_overlap((int)$user['id'], $ci, $co, $exclude_booking);
    if ($o) $err[] = 'You already have ' . $o['booking_no'] . ' (' . $o['name'] . ') on overlapping dates. You cannot book two locations on the same dates.';
    $max = (int)setting('max_per_year', 3);
    $year = (int)substr($ci, 0, 4);
    if (year_count((int)$user['id'], (int)$acc['id'], $year, $exclude_booking) >= $max) {
        $err[] = "You have reached the limit of $max bookings for {$acc['name']} in $year.";
    }
    return $err;
}

/** Temporarily hold dates while the staff member reviews the terms. */
function create_lock(int $uid, int $acc, string $ci, string $co, int $guests, ?int $booking_id = null): int
{
    q('DELETE FROM date_locks WHERE user_id=?', [$uid]);
    $mins = (int)setting('lock_minutes', 15);
    q("INSERT INTO date_locks (user_id, accommodation_id, check_in, check_out, guests, booking_id, expires_at)
       VALUES (?,?,?,?,?,?, DATE_ADD(NOW(), INTERVAL $mins MINUTE))", [$uid, $acc, $ci, $co, $guests, $booking_id]);
    return (int)db()->lastInsertId();
}

/**
 * Availability events between two dates (for calendars).
 * Returns [ ['acc_id'=>, 'acc'=>, 'location'=>, 'type'=>booked|locked|blocked, 'start'=>Y-m-d, 'end'=>Y-m-d (exclusive), 'mine'=>bool, 'ref'=>..., 'user'=>...], ... ]
 */
function availability_events(string $from, string $to, ?string $location = null, ?int $for_user = null, bool $with_names = false, bool $only_active = false): array
{
    $ev = [];
    $locSql = ($location ? ' AND a.location = ' . db()->quote($location) : '') . ($only_active ? " AND a.status = 'active'" : '');
    foreach (qall("SELECT b.*, a.name AS acc, a.location, u.name AS uname FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id JOIN users u ON u.id=b.user_id
                   WHERE b.status IN ('pending_payment','confirmed','completed') AND b.check_in < ? AND b.check_out > ? $locSql", [$to, $from]) as $b) {
        $ev[] = ['acc_id' => (int)$b['accommodation_id'], 'acc' => $b['acc'], 'location' => $b['location'],
                 'type' => $b['status'] === 'pending_payment' ? 'locked' : 'booked', 'start' => $b['check_in'], 'end' => $b['check_out'],
                 'mine' => $for_user && (int)$b['user_id'] === $for_user, 'ref' => $b['booking_no'], 'user' => $with_names ? $b['uname'] : null];
    }
    foreach (qall("SELECT l.*, a.name AS acc, a.location FROM date_locks l JOIN accommodations a ON a.id=l.accommodation_id
                   WHERE l.expires_at > NOW() AND l.check_in < ? AND l.check_out > ? $locSql", [$to, $from]) as $l) {
        $ev[] = ['acc_id' => (int)$l['accommodation_id'], 'acc' => $l['acc'], 'location' => $l['location'], 'type' => 'locked',
                 'start' => $l['check_in'], 'end' => $l['check_out'], 'mine' => $for_user && (int)$l['user_id'] === $for_user, 'ref' => 'Temporary hold', 'user' => null];
    }
    foreach (qall("SELECT bd.*, a.name AS acc, a.location FROM blocked_dates bd JOIN accommodations a ON a.id=bd.accommodation_id
                   WHERE bd.start_date < ? AND bd.end_date >= ? $locSql", [$to, $from]) as $x) {
        $ev[] = ['acc_id' => (int)$x['accommodation_id'], 'acc' => $x['acc'], 'location' => $x['location'], 'type' => 'blocked',
                 'start' => $x['start_date'], 'end' => date('Y-m-d', strtotime($x['end_date'] . ' +1 day')), 'mine' => false, 'ref' => $x['reason'], 'user' => null];
    }
    return $ev;
}

/** Cancel a booking. $by_admin => refund if paid. */
function cancel_booking(array $b, string $reason, bool $by_admin): void
{
    $paid = (bool)qval("SELECT COUNT(*) FROM payments WHERE booking_id=? AND status='paid'", [$b['id']]);
    $status = $by_admin ? 'cancelled_admin' : 'cancelled_staff';
    $refund = $paid ? ($by_admin ? 'refunded' : 'not_refunded') : 'none';
    q('UPDATE bookings SET status=?, refund_status=?, cancel_reason=?, cancelled_by=?, cancelled_at=NOW(), updated_at=NOW() WHERE id=?',
      [$status, $refund, $reason, uid(), $b['id']]);
    if ($refund === 'refunded') q("UPDATE payments SET status='refunded', refunded_at=NOW() WHERE booking_id=? AND status='paid'", [$b['id']]);
    q('UPDATE notifications SET is_pinned=0 WHERE booking_id=?', [$b['id']]);
    $acc = qval('SELECT name FROM accommodations WHERE id=?', [$b['accommodation_id']]);
    if ($by_admin) {
        notify((int)$b['user_id'], 'booking_cancelled_admin', 'Booking cancelled by admin · ' . $b['booking_no'],
            "$acc (" . fmt_range($b['check_in'], $b['check_out']) . ") was cancelled. Reason: $reason." . ($refund === 'refunded' ? ' A full refund of ' . money($b['total_amount']) . ' has been issued.' : ''),
            'staff/bookings.php?tab=cancelled', (int)$b['id']);
        audit('booking.cancel_admin', 'Booking', $b['booking_no'], "Cancelled by admin · $reason · " . ($refund === 'refunded' ? 'refunded' : 'no payment'));
    } else {
        notify((int)$b['user_id'], 'booking_cancelled', 'Booking cancelled · ' . $b['booking_no'],
            "You cancelled $acc (" . fmt_range($b['check_in'], $b['check_out']) . ')' . ($refund === 'not_refunded' ? '. As per the terms, this payment is not refunded.' : '.'),
            'staff/bookings.php?tab=cancelled', (int)$b['id']);
        audit('booking.cancel', 'Booking', $b['booking_no'], "Cancelled by staff · $reason · " . ($refund === 'not_refunded' ? 'not refunded' : 'no payment'));
    }
}
