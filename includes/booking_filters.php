<?php
/** Shared booking filters for admin Bookings and the Summary report. Returns [whereSql, params, normalizedFilters]. */
function booking_filters(array $in): array
{
    $f = [
        'from' => array_key_exists('from', $in) ? $in['from'] : date('Y-m-01'),
        'to' => array_key_exists('to', $in) ? $in['to'] : date('Y-m-t'),
        'acc' => $in['acc'] ?? '', 'loc' => $in['loc'] ?? '', 'staff' => trim($in['staff'] ?? $in['q'] ?? ''),
        'dept' => $in['dept'] ?? '', 'pay' => $in['pay'] ?? '', 'status' => $in['status'] ?? 'all',
    ];
    $w = ['1=1']; $p = [];
    if ($f['from'] !== '') { $w[] = 'b.check_in >= ?'; $p[] = $f['from']; }
    if ($f['to'] !== '') { $w[] = 'b.check_in <= ?'; $p[] = $f['to']; }
    if ($f['acc'] !== '') { $w[] = 'b.accommodation_id = ?'; $p[] = (int)$f['acc']; }
    if ($f['loc'] !== '') { $w[] = 'a.location = ?'; $p[] = $f['loc']; }
    if ($f['staff'] !== '') { $w[] = '(us.name LIKE ? OR us.staff_no LIKE ? OR b.booking_no LIKE ?)'; array_push($p, "%{$f['staff']}%", "%{$f['staff']}%", "%{$f['staff']}%"); }
    if ($f['dept'] !== '') { $w[] = 'us.department_id = ?'; $p[] = (int)$f['dept']; }
    switch ($f['pay']) {
        case 'paid': $w[] = "b.status IN ('confirmed','completed')"; break;
        case 'pending': $w[] = "b.status = 'pending_payment'"; break;
        case 'refunded': $w[] = "b.refund_status = 'refunded'"; break;
        case 'not_refunded': $w[] = "b.refund_status = 'not_refunded'"; break;
        case 'unpaid': $w[] = "b.status IN ('expired','cancelled_staff','cancelled_admin') AND b.refund_status = 'none'"; break;
    }
    switch ($f['status']) {
        case 'active': $w[] = "b.status IN ('pending_payment','confirmed')"; break;
        case 'inactive': $w[] = "b.status IN ('completed','cancelled_staff','cancelled_admin','expired')"; break;
        case 'cancelled': $w[] = "b.status IN ('cancelled_staff','cancelled_admin')"; break;
        case 'pending_payment': case 'confirmed': case 'completed': case 'expired': $w[] = 'b.status = ?'; $p[] = $f['status']; break;
        default: $f['status'] = 'all';
    }
    return [implode(' AND ', $w), $p, $f];
}
