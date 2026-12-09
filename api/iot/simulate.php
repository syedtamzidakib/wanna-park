<?php
/**
 * Drive the SIMULATED sensor network from the dashboard (no real hardware).
 * POST action=tick|toggle|scenario, facility, slot, scenario. Partner (own car parks) or admin.
 */
require dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please log in.'], 401);
}
if (!is_post()) {
    json_response(['ok' => false, 'error' => 'POST required.'], 405);
}
csrf_verify();
$fid = input_int('facility');
if (!$fid || !can_manage_facility($fid)) {
    json_response(['ok' => false, 'error' => 'You cannot control sensors at this car park.'], 403);
}
try {
    switch ((string) input('action')) {
        case 'tick':
            $hour = input('hour') !== null && input('hour') !== '' ? (float) input('hour') : null;
            $r = SensorSimulator::tick($fid, $hour, (bool) input('converge'));
            $msg = $r['uplinks'] ? count($r['changes']) . ' sensor change(s), ' . $r['uplinks'] . ' uplinks' : 'No changes this tick';
            json_response(['ok' => true, 'message' => $msg, 'result' => $r]);
            break;
        case 'toggle':
            $slot = Slot::find(input_int('slot'));
            if (!$slot || (int) $slot['facility_id'] !== $fid) {
                throw new DomainException('Slot not found in this car park.');
            }
            $r = SensorSimulator::toggle((int) $slot['id']);
            json_response(['ok' => true, 'message' => $slot['slot_code'] . ' sensor now reads ' . (($r['occupied'] ?? false) ? 'occupied' : 'empty'), 'result' => $r]);
            break;
        case 'scenario':
            $msg = SensorSimulator::scenario($fid, (string) input('scenario'));
            ActivityLog::record('iot.scenario', 'facility', $fid, (string) input('scenario'));
            json_response(['ok' => true, 'message' => $msg]);
            break;
        default:
            json_response(['ok' => false, 'error' => 'Unknown action.'], 422);
    }
} catch (DomainException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
}
