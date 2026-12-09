<?php
/**
 * SOFTWARE SIMULATION of LoRa parking sensors. No physical hardware is connected.
 *
 * Each tick decides what every sensor "sees", encodes it as a LoRa frame,
 * adds radio metadata (RSSI/SNR) as a gateway would, and hands it to
 * SensorIngestService — exactly the path a real gateway's data would take.
 *
 * Behaviour:
 *  - Slots with a checked-in (active) booking report a vehicle.
 *  - Walk-in traffic follows a time-of-day curve (10 AM ≈ 25 %, 12 PM ≈ 45 %,
 *    2 PM ≈ 60 %, 6 PM ≈ 87 %, 9 PM ≈ 40 %), filling non-reservable spaces first.
 *  - Sensors only transmit on a state change or a 5-minute heartbeat, like real
 *    battery-powered devices; batteries slowly drain.
 *  - Scenario buttons inject realistic problems (unauthorised car, early
 *    departure, sensor offline) so discrepancy handling can be demonstrated.
 */
declare(strict_types=1);

final class SensorSimulator
{
    /** Hour of day → expected occupancy share. */
    public const PROFILE = [0 => 0.05, 6 => 0.08, 8 => 0.15, 10 => 0.25, 12 => 0.45, 14 => 0.60, 16 => 0.70, 18 => 0.87, 20 => 0.62, 21 => 0.40, 23 => 0.15, 24 => 0.05];

    private const TYPE_FACTOR = [
        'hospital' => 1.05, 'airport' => 0.9, 'office' => 0.95, 'university' => 0.9,
        'shopping_complex' => 1.0, 'hotel' => 0.85, 'restaurant' => 0.9, 'event_venue' => 1.0, 'private' => 0.8,
    ];

    public const HEARTBEAT_SECONDS = 300;

    public static function targetOccupancy(float $hour, string $facilityType = 'shopping_complex'): float
    {
        $keys = array_keys(self::PROFILE);
        $hour = fmod(max(0, $hour), 24);
        for ($i = 0; $i < count($keys) - 1; $i++) {
            [$h0, $h1] = [$keys[$i], $keys[$i + 1]];
            if ($hour >= $h0 && $hour <= $h1) {
                $t = ($hour - $h0) / ($h1 - $h0);
                $v = self::PROFILE[$h0] + $t * (self::PROFILE[$h1] - self::PROFILE[$h0]);
                return max(0.0, min(0.98, $v * (self::TYPE_FACTOR[$facilityType] ?? 1.0)));
            }
        }
        return 0.1;
    }

    /** Simulated radio metadata, worse for sensors deeper in the building. */
    private static function radio(array $slot): array
    {
        $depth = preg_match('/^B/i', $slot['floor_label']) ? 18 : 0;
        return [random_int(-112, -78) - $depth, round(random_int(-80, 95) / 10, 1)];
    }

    private static function transmit(array $slot, bool $occupied): array
    {
        $battery = (int) $slot['battery_percent'];
        if (random_int(1, 40) === 1 && $battery > 5) {
            $battery--; // slow battery drain
        }
        [$rssi, $snr] = self::radio($slot);
        $frame = LoraCodec::encode($occupied, $battery);
        return SensorIngestService::ingestUplink($slot['device_eui'], $frame, $rssi, $snr, 'simulator');
    }

    /**
     * Advance the simulation one step for a facility.
     * @param float|null $hour  override the hour of day (time-of-day replay); null = real clock
     * @param bool $converge    jump straight to the target instead of drifting towards it
     */
    public static function tick(int $facilityId, ?float $hour = null, bool $converge = false): array
    {
        $facility = Facility::find($facilityId);
        if (!$facility) {
            throw new DomainException('Facility not found.');
        }
        $now = now();
        $hour ??= (int) $now->format('G') + (int) $now->format('i') / 60;
        $target = self::targetOccupancy($hour, $facility['facility_type']);

        $slots = Database::fetchAll(
            "SELECT s.*, se.device_eui, se.status AS sensor_status, se.battery_percent, se.last_seen_at
               FROM parking_slots s JOIN sensors se ON se.slot_id = s.id
              WHERE s.facility_id = :f AND s.status <> 'disabled'",
            ['f' => $facilityId]
        );
        $nowSql = now_sql();
        $soon = $now->modify('+60 minutes')->format('Y-m-d H:i:s');
        $active = array_flip(array_map('intval', Database::column(
            "SELECT slot_id FROM bookings WHERE facility_id = :f AND status = 'active'", ['f' => $facilityId]
        )));
        $reservedSoon = array_flip(array_map('intval', Database::column(
            "SELECT slot_id FROM bookings WHERE facility_id = :f AND status IN ('confirmed','pending') AND start_time <= :soon AND end_time > :n",
            ['f' => $facilityId, 'soon' => $soon, 'n' => $nowSql]
        )));

        $total = count($slots);
        $desired = [];
        $walkinCandidates = [];
        foreach ($slots as $s) {
            $id = (int) $s['id'];
            if (isset($active[$id])) {
                $desired[$id] = true;                     // checked-in car is there
            } elseif (isset($reservedSoon[$id]) || $s['status'] === 'maintenance') {
                // keep a held space clear; an intruding car leaves after a while
                $desired[$id] = $s['occupancy_state'] === 'occupied' && !$converge && random_int(1, 5) > 1;
            } else {
                $walkinCandidates[] = $s;
                $desired[$id] = $s['occupancy_state'] === 'occupied';
            }
        }
        // Walk-ins: non-reservable spaces first, then free reservable spaces.
        usort($walkinCandidates, static fn ($a, $b) => (int) $a['is_reservable'] <=> (int) $b['is_reservable']);
        $targetCount = (int) round($target * $total);
        $currentCount = count(array_filter($desired));
        $need = $targetCount - $currentCount;

        if ($converge) {
            foreach ($walkinCandidates as $s) {
                $desired[(int) $s['id']] = false;
            }
            $need = $targetCount - count(array_filter($desired));
            foreach ($walkinCandidates as $s) {
                if ($need <= 0) {
                    break;
                }
                $desired[(int) $s['id']] = true;
                $need--;
            }
        } else {
            // Drift: a few arrivals/departures per tick, never everything at once.
            $step = max(1, (int) round($total * 0.04));
            $moves = min(abs($need), $step) + (random_int(0, 2) === 0 ? 1 : 0);
            $pool = array_values(array_filter($walkinCandidates, static fn ($s) => $desired[(int) $s['id']] === ($need < 0)));
            if ($need >= 0) {
                // arrivals mostly fill non-reservable spaces (already sorted first), with some randomness
                $head = array_slice($pool, 0, max($moves * 3, 1));
                shuffle($head);
                $pool = $head;
            } else {
                shuffle($pool);
            }
            foreach (array_slice($pool, 0, $moves) as $s) {
                $desired[(int) $s['id']] = $need >= 0;
            }
        }

        $sent = 0;
        $changes = [];
        foreach ($slots as $s) {
            if ($s['sensor_status'] === 'offline') {
                continue; // dead sensor sends nothing — dashboard will show it as stale
            }
            $id = (int) $s['id'];
            $isOcc = $s['occupancy_state'] === 'occupied';
            $heartbeatDue = !$s['last_seen_at'] || (strtotime($nowSql) - strtotime($s['last_seen_at'])) >= self::HEARTBEAT_SECONDS;
            if ($desired[$id] !== $isOcc || $heartbeatDue || $s['occupancy_state'] === 'unknown') {
                $r = self::transmit($s, $desired[$id]);
                $sent++;
                if ($r['changed']) {
                    $changes[] = $s['slot_code'] . ' → ' . ($desired[$id] ? 'occupied' : 'empty');
                }
            }
        }
        return [
            'facility_id' => $facilityId,
            'hour'        => round($hour, 2),
            'target_pct'  => (int) round($target * 100),
            'uplinks'     => $sent,
            'changes'     => $changes,
            'stats'       => Facility::stats($facilityId),
        ];
    }

    /** Toggle one slot's sensor (simulate a car arriving or leaving). */
    public static function toggle(int $slotId): array
    {
        $s = Database::fetch(
            'SELECT s.*, se.device_eui, se.battery_percent FROM parking_slots s JOIN sensors se ON se.slot_id = s.id WHERE s.id = :id',
            ['id' => $slotId]
        );
        if (!$s) {
            throw new DomainException('This slot has no sensor.');
        }
        Database::update('sensors', ['status' => 'online'], 'slot_id = :id', ['id' => $slotId]);
        return self::transmit($s, $s['occupancy_state'] !== 'occupied');
    }

    /**
     * Inject a realistic problem so the discrepancy features can be demonstrated.
     *   unauthorized : a car parks in a free slot that is reserved soon (or any free reservable slot)
     *   early_leave  : a checked-in car leaves without checking out
     *   sensor_offline / restore_sensors
     */
    public static function scenario(int $facilityId, string $type): string
    {
        $now = now_sql();
        switch ($type) {
            case 'unauthorized':
                $slot = Database::fetch(
                    "SELECT s.*, se.device_eui, se.battery_percent FROM parking_slots s
                       JOIN sensors se ON se.slot_id = s.id
                       JOIN bookings b ON b.slot_id = s.id AND b.status = 'confirmed' AND b.end_time > :n
                      WHERE s.facility_id = :f AND s.occupancy_state <> 'occupied' AND s.status = 'active'
                      ORDER BY b.start_time LIMIT 1",
                    ['f' => $facilityId, 'n' => $now]
                ) ?? Database::fetch(
                    "SELECT s.*, se.device_eui, se.battery_percent FROM parking_slots s JOIN sensors se ON se.slot_id = s.id
                      WHERE s.facility_id = :f AND s.occupancy_state <> 'occupied' AND s.status = 'active' AND s.is_reservable = 1
                      ORDER BY RAND() LIMIT 1",
                    ['f' => $facilityId]
                );
                if (!$slot) {
                    throw new DomainException('No free reservable slot to simulate with.');
                }
                self::transmit($slot, true);
                return "A vehicle without a matching check-in parked in {$slot['slot_code']}.";
            case 'early_leave':
                $slot = Database::fetch(
                    "SELECT s.*, se.device_eui, se.battery_percent FROM bookings b JOIN parking_slots s ON s.id = b.slot_id
                       JOIN sensors se ON se.slot_id = s.id
                      WHERE b.facility_id = :f AND b.status = 'active' AND s.occupancy_state = 'occupied' ORDER BY RAND() LIMIT 1",
                    ['f' => $facilityId]
                );
                if (!$slot) {
                    throw new DomainException('No checked-in vehicle to simulate with.');
                }
                self::transmit($slot, false);
                return "The checked-in vehicle in {$slot['slot_code']} left without checking out (sensor now reads empty).";
            case 'sensor_offline':
                $sensor = Database::fetch("SELECT se.id, s.slot_code FROM sensors se JOIN parking_slots s ON s.id = se.slot_id WHERE se.facility_id = :f AND se.status = 'online' ORDER BY RAND() LIMIT 1", ['f' => $facilityId]);
                if (!$sensor) {
                    throw new DomainException('No online sensor to take offline.');
                }
                Database::update('sensors', ['status' => 'offline', 'last_seen_at' => now()->modify('-40 minutes')->format('Y-m-d H:i:s')], 'id = :id', ['id' => (int) $sensor['id']]);
                return "Sensor in {$sensor['slot_code']} stopped transmitting (battery/radio failure).";
            case 'restore_sensors':
                $n = Database::query("UPDATE sensors SET status = 'online', battery_percent = GREATEST(battery_percent, 60) WHERE facility_id = :f AND status <> 'online'", ['f' => $facilityId])->rowCount();
                return "{$n} sensor(s) restored. They will report on the next tick.";
        }
        throw new DomainException('Unknown scenario.');
    }
}
