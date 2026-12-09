<?php
/** Live slot states for the occupancy board (partner / admin). GET ?facility= */
require dirname(__DIR__) . '/includes/bootstrap.php';
if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please log in.'], 401);
}
$fid = input_int('facility');
if (!$fid || !can_manage_facility($fid)) {
    json_response(['ok' => false, 'error' => 'You cannot view this car park.'], 403);
}
$slots = SlotStateService::forFacility($fid);
$out = [];
foreach ($slots as $s) {
    $b = $s['booking'];
    $out[] = [
        'id' => (int) $s['id'], 'code' => $s['slot_code'], 'floor' => $s['floor_label'], 'floor_name' => Slot::floorName($s['floor_label']),
        'zone' => $s['zone'], 'type' => $s['slot_type'], 'type_label' => slot_type_label($s['slot_type']),
        'reservable' => (bool) $s['is_reservable'], 'status' => $s['status'],
        'occupancy' => $s['occupancy_state'], 'source' => $s['occupancy_source'],
        'updated' => $s['occupancy_updated_at'] ? time_ago($s['occupancy_updated_at']) : null,
        'verdict' => $s['verdict'],
        'booking' => $b ? ['id' => (int) $b['id'], 'code' => $b['booking_code'], 'plate' => $b['registration_number'], 'status' => $b['status'],
                           'time' => fmt_time($b['start_time']) . '–' . fmt_time($b['end_time'])] : null,
        'sensor' => $s['sensor_id'] ? ['eui' => $s['device_eui'], 'status' => $s['sensor_status'], 'battery' => (int) $s['battery_percent'],
                                       'rssi' => $s['last_rssi'] !== null ? (int) $s['last_rssi'] : null, 'snr' => $s['last_snr'],
                                       'seen' => $s['last_seen_at'] ? time_ago($s['last_seen_at']) : 'never'] : null,
    ];
}
$issues = array_map(static fn ($s) => ['id' => (int) $s['id'], 'code' => $s['slot_code'], 'verdict' => $s['verdict']], SlotStateService::discrepancies($slots));
usort($issues, static fn ($a, $b) => ($b['verdict']['severity'] === 'critical') <=> ($a['verdict']['severity'] === 'critical'));
json_response([
    'ok' => true,
    'stats' => Facility::stats($fid),
    'health' => SensorIngestService::health($fid),
    'slots' => $out,
    'issues' => $issues,
    'time' => now()->format('g:i:s A'),
]);
