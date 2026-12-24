<?php
/** GET availability of every slot in a facility for a time window (used by the slot map). */
require dirname(__DIR__) . '/includes/bootstrap.php';

$facility = Facility::findPublic(input_int('facility'));
if (!$facility) {
    json_response(['ok' => false, 'error' => 'Car park not found.'], 404);
}
try {
    [$start, $end] = parse_window(input('date'), input('start'), input('duration'));
} catch (DomainException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
}
$vehicle = null;
if (($vid = input_int('vehicle')) && ($uid = current_user_id())) {
    $vehicle = Vehicle::findOwned($vid, $uid);
}
$warnings = [];
if (!Facility::isOpenFor($facility, $start, $end)) {
    $warnings[] = 'The car park is closed for part of this time (' . Facility::hoursLabel($facility) . ').';
}
if ($start < now()->modify('-5 minutes')) {
    $warnings[] = 'That start time is in the past.';
}
$slots = AvailabilityService::slotsForWindow((int) $facility['id'], $start, $end, $vehicle);
$quoteMinutes = PricingService::billableMinutes(PricingService::minutesBetween($start, $end));
$isOpen = Facility::isOpenFor($facility, $start, $end);
foreach ($slots as &$s) {
    if (!$isOpen && $s['state'] === 'available') {
        $s['state'] = 'unavailable';
        $s['reason'] = 'Closed at this time';
    }
    $s['price'] = $s['rate'] !== null ? PricingService::amountFor((float) $s['rate'], $quoteMinutes) : null;
}
unset($s);
json_response([
    'ok' => true,
    'window' => ['start' => $start->format(DATE_ATOM), 'end' => $end->format(DATE_ATOM), 'label' => fmt_range($start, $end), 'billed_minutes' => $quoteMinutes, 'billed_label' => fmt_minutes($quoteMinutes)],
    'warnings' => $warnings,
    'summary' => array_count_values(array_column($slots, 'state')),
    'slots' => $slots,
]);
