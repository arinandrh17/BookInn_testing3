<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/pdf.php';
$u = require_perm('payment.create', 'booking.view_all');
$id = (int)($_GET['id'] ?? 0);
$b = qone('SELECT b.*, a.name AS acc, a.location, a.address, a.type, us.name AS uname, us.staff_no, us.email, d.name AS dept
           FROM bookings b JOIN accommodations a ON a.id=b.accommodation_id JOIN users us ON us.id=b.user_id LEFT JOIN departments d ON d.id=us.department_id WHERE b.id=?', [$id]);
if (!$b || ((int)$b['user_id'] !== (int)$u['id'] && !can('booking.view_all'))) { http_response_code(404); exit('Receipt not found.'); }
$pay = qone('SELECT * FROM payments WHERE booking_id=? ORDER BY id DESC LIMIT 1', [$id]);
if (!$pay) { http_response_code(404); exit('No payment has been made for this booking.'); }

$p = new SimplePDF();
$p->addPage();
pdf_brand($p, 'PAYMENT RECEIPT', 'Receipt no. ' . $pay['reference']);
$L = $p->margin; $W = $p->w - 2 * $L;

$p->text($L, $p->y, 'BILLED TO', 8, true, '888888');
$p->text($L + $W / 2, $p->y, 'RECEIPT DETAILS', 8, true, '888888');
$p->y += 14;
$left = [$b['uname'], 'Staff ID: ' . $b['staff_no'], $b['dept'] ?? '', $b['email']];
$right = ['Reference: ' . $pay['reference'], 'Paid on: ' . date('j M Y, g:i a', strtotime($pay['paid_at'])), 'Method: ' . $pay['method'] . ' (' . $pay['provider'] . ')',
          'Status: ' . ($pay['status'] === 'refunded' ? 'REFUNDED on ' . date('j M Y', strtotime($pay['refunded_at'])) : 'PAID')];
for ($i = 0; $i < 4; $i++) {
    $p->text($L, $p->y, $left[$i], 10, $i === 0);
    $p->text($L + $W / 2, $p->y, $right[$i], 10, false, $i === 3 && $pay['status'] === 'refunded' ? 'C62828' : '111111');
    $p->y += 15;
}
$p->y += 14;
$p->table(['Booking', 'Accommodation', 'Stay dates', 'Nights', 'Rate / night', 'Amount'],
    [[$b['booking_no'], $b['acc'] . ', ' . $b['location'], fmt_range($b['check_in'], $b['check_out']), $b['nights'], money($b['total_amount'] / max(1, $b['nights'])), money($pay['amount'])]],
    [1.1, 2.4, 1.6, 0.7, 1.1, 1.1], 9.5);
$p->y += 10;
$p->rect($L + $W - 220, $p->y, 220, 34, 'FFC82A');
$p->text($L + $W - 210, $p->y + 11, 'TOTAL PAID', 10, true, '111111');
$p->text($L + $W - 220, $p->y + 9, money($pay['amount']), 14, true, '111111', 'R', 210);
$p->y += 56;
$p->text($L, $p->y, 'Booking status: ' . status_label($b['status']), 10, true); $p->y += 16;
$p->text($L, $p->y, 'Address: ' . $b['address'], 9, false, '444444'); $p->y += 26;
$p->text($L, $p->y, 'Notes', 10, true); $p->y += 16;
$p->paragraph('Check-in is from 3:00 pm and check-out is by 12:00 pm. Bring your staff ID for verification at reception. Cancellations made by staff are not refunded; bookings cancelled by an admin (for example due to maintenance) are refunded in full. Terms version accepted: v' . ($b['terms_version'] ?: '-') . '.', 9);
$p->y += 10;
$p->paragraph('This is a computer-generated receipt and does not require a signature. Questions? Contact ' . setting('team_email') . ' (' . setting('team_phone') . ').', 8.5, '777777');
$p->output('Receipt-' . $b['booking_no'] . '.pdf');
