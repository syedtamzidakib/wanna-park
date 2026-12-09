<?php
/**
 * The single entry point for occupancy data.
 *
 *   SensorSimulator ─┐
 *                    ├─► LoRa frame ─► SensorIngestService::ingestUplink() ─► DB ─► dashboards
 *   Real gateway  ───┘   (api/iot/ingest.php)
 *
 * The booking engine never talks to sensors directly — it only reads
 * parking_slots.occupancy_state. Replacing the simulator with real LoRa
 * hardware therefore needs no change to the booking logic.
 */
declare(strict_types=1);

final class SensorIngestService
{
    /**
     * Process one uplink frame from a sensor.
     * @return array{slot_id:int, slot_code:string, occupied:bool, changed:bool}
     */
    public static function ingestUplink(string $deviceEui, string $payloadHex, ?int $rssi, ?float $snr, string $source = 'simulator'): array
    {
        $deviceEui = strtoupper(preg_replace('/[^0-9a-fA-F]/', '', $deviceEui) ?? '');
        $sensor = Database::fetch(
            'SELECT se.*, s.slot_code, s.occupancy_state FROM sensors se JOIN parking_slots s ON s.id = se.slot_id WHERE se.device_eui = :e',
            ['e' => $deviceEui]
        );
        if (!$sensor) {
            throw new DomainException("Unknown sensor {$deviceEui}.");
        }
        $frame = LoraCodec::decode($payloadHex);
        $now = now_sql();

        Database::update('sensors', [
            'status'          => $frame['fault'] ? 'fault' : 'online',
            'battery_percent' => $frame['battery'],
            'last_rssi'       => $rssi,
            'last_snr'        => $snr,
            'last_seen_at'    => $now,
        ], 'id = :id', ['id' => (int) $sensor['id']]);

        Database::insert('sensor_readings', [
            'sensor_id'   => (int) $sensor['id'],
            'slot_id'     => (int) $sensor['slot_id'],
            'is_occupied' => $frame['occupied'] ? 1 : 0,
            'battery'     => $frame['battery'],
            'rssi'        => $rssi,
            'snr'         => $snr,
            'source'      => in_array($source, ['simulator', 'hardware'], true) ? $source : 'simulator',
            'raw_payload' => strtoupper($payloadHex),
            'received_at' => $now,
        ]);

        $newState = $frame['fault'] ? 'unknown' : ($frame['occupied'] ? 'occupied' : 'empty');
        $changed = $newState !== $sensor['occupancy_state'];
        Slot::setOccupancy((int) $sensor['slot_id'], $newState, 'sensor');

        return ['slot_id' => (int) $sensor['slot_id'], 'slot_code' => $sensor['slot_code'], 'occupied' => $frame['occupied'], 'changed' => $changed];
    }

    /** Occupancy set by a person (check-in/out or a manual override) rather than a sensor. */
    public static function recordManual(int $slotId, bool $occupied, string $source = 'manual'): void
    {
        Database::insert('sensor_readings', [
            'sensor_id'   => null,
            'slot_id'     => $slotId,
            'is_occupied' => $occupied ? 1 : 0,
            'source'      => $source === 'checkin' ? 'checkin' : 'manual',
            'received_at' => now_sql(),
        ]);
        Slot::setOccupancy($slotId, $occupied ? 'occupied' : 'empty', $source === 'checkin' ? 'checkin' : 'manual');
    }

    /** Sensor health for a facility. */
    public static function health(int $facilityId): array
    {
        $staleMin = Setting::int('sensor_stale_minutes');
        $row = Database::fetch(
            "SELECT COUNT(*) AS total,
                    SUM(status = 'online' AND last_seen_at >= :t1) AS online,
                    SUM(status = 'online' AND (last_seen_at IS NULL OR last_seen_at < :t2)) AS stale,
                    SUM(status = 'offline') AS offline,
                    SUM(status = 'fault') AS fault,
                    SUM(battery_percent < 20) AS low_battery,
                    AVG(battery_percent) AS avg_battery,
                    AVG(last_rssi) AS avg_rssi,
                    MAX(last_seen_at) AS last_seen
               FROM sensors WHERE facility_id = :f",
            ['t1' => now()->modify("-{$staleMin} minutes")->format('Y-m-d H:i:s'), 't2' => now()->modify("-{$staleMin} minutes")->format('Y-m-d H:i:s'), 'f' => $facilityId]
        );
        return array_map(static fn ($v) => $v === null ? 0 : $v, $row);
    }

    public static function isStale(?string $lastSeen): bool
    {
        if (!$lastSeen) {
            return true;
        }
        return dt($lastSeen) < now()->modify('-' . Setting::int('sensor_stale_minutes') . ' minutes');
    }
}
