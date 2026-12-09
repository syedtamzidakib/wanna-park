<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
if (!is_post()) {
    redirect('customer/bookings.php');
}
csrf_verify();
$b = Booking::findOwnedByCode((string) input('code'), (int) $user['id']);
if (!$b) {
    abort(404, 'Booking not found.');
}
try {
    $r = BookingService::cancel((int) $b['id'], (int) $user['id'], (string) input('reason', ''));
    flash('success', $r['refund_amount'] > 0 ? 'Booking cancelled. Demo refund of ' . money($r['refund_amount']) . ' (' . (float) $r['refund_percent'] . '%) recorded.' : 'Booking cancelled.');
} catch (DomainException $e) {
    flash('error', $e->getMessage());
}
redirect('customer/booking.php', ['code' => $b['booking_code']]);
