<?php
/** POST from the car-park page: create a pending booking, then go to payment. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('customer');
if (!is_post()) {
    redirect('search.php');
}
csrf_verify();
$facilityId = input_int('facility_id');
$back = ['id' => $facilityId, 'date' => input('date'), 'start' => input('start'), 'duration' => input('duration'), 'vehicle' => input('vehicle_id')];
try {
    [$start, $end] = parse_window(input('date'), input('start'), input('duration'));
    $slot = Slot::find(input_int('slot_id'));
    if (!$slot || (int) $slot['facility_id'] !== $facilityId) {
        throw new DomainException('Please pick a space on the map.');
    }
    $booking = BookingService::create((int) $user['id'], input_int('vehicle_id'), (int) $slot['id'], $start, $end);
    redirect('customer/pay.php', ['code' => $booking['booking_code']]);
} catch (DomainException $e) {
    flash('error', $e->getMessage());
    redirect('facility.php', $back);
}
