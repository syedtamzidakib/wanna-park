<?php
/**
 * LoRaWAN network-server style webhook for REAL sensors (future hardware).
 * The gateway/network server POSTs JSON:
 *   { "dev_eui": "70B3D57ED0000001", "payload": "115F012C", "rssi": -97, "snr": 7.5 }
 * with header  X-Gateway-Key: <config app.iot_gateway_key>
 * The same SensorIngestService handles simulated and real uplinks, so swapping in hardware
 * needs no change to booking logic.
 */
define('WP_SKIP_MAINTENANCE', true);
require dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST required.'], 405);
}
$key = (string) ($_SERVER['HTTP_X_GATEWAY_KEY'] ?? '');
if (!hash_equals((string) config('iot_gateway_key'), $key)) {
    json_response(['ok' => false, 'error' => 'Invalid gateway key.'], 401);
}
$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body) || empty($body['dev_eui']) || empty($body['payload'])) {
    json_response(['ok' => false, 'error' => 'Expected JSON with dev_eui and payload.'], 422);
}
try {
    $r = SensorIngestService::ingestUplink(
        strtoupper((string) $body['dev_eui']),
        (string) $body['payload'],
        isset($body['rssi']) ? (int) $body['rssi'] : null,
        isset($body['snr']) ? (float) $body['snr'] : null,
        'hardware'
    );
    json_response(['ok' => true, 'result' => $r]);
} catch (DomainException | InvalidArgumentException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
}
