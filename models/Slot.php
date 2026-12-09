<?php
declare(strict_types=1);

final class Slot
{
    public const TYPES = ['normal', 'accessible', 'ev', 'motorcycle', 'family', 'vip', 'staff', 'emergency'];
    /** Slot types customers can never book. */
    public const NON_BOOKABLE_TYPES = ['staff', 'emergency'];

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM parking_slots WHERE id = :id', ['id' => $id]);
    }

    /** All slots of a facility with their sensor, ordered for floor maps. */
    public static function forFacility(int $facilityId): array
    {
        return Database::fetchAll(
            'SELECT s.*, se.id AS sensor_id, se.device_eui, se.status AS sensor_status, se.battery_percent,
                    se.last_rssi, se.last_snr, se.last_seen_at
               FROM parking_slots s
               LEFT JOIN sensors se ON se.slot_id = s.id
              WHERE s.facility_id = :f
              ORDER BY s.floor_label, s.zone, s.sort_order, s.slot_code',
            ['f' => $facilityId]
        );
    }

    /** Group a slot list by floor label. */
    public static function byFloor(array $slots): array
    {
        $floors = [];
        foreach ($slots as $s) {
            $floors[$s['floor_label']][] = $s;
        }
        uksort($floors, [self::class, 'compareFloors']);
        return $floors;
    }

    /** Basement floors first (B2, B1), then ground (G), then F1, F2… */
    public static function compareFloors(string $a, string $b): int
    {
        $rank = static function (string $f): int {
            if (preg_match('/^B(\d+)$/i', $f, $m)) {
                return -((int) $m[1]);
            }
            if (strtoupper($f) === 'G') {
                return 0;
            }
            if (preg_match('/^[FL]?(\d+)$/i', $f, $m)) {
                return (int) $m[1];
            }
            return 100;
        };
        return $rank($a) <=> $rank($b) ?: strcmp($a, $b);
    }

    public static function floorName(string $f): string
    {
        if (preg_match('/^B(\d+)$/i', $f, $m)) {
            return 'Basement ' . $m[1];
        }
        if (strtoupper($f) === 'G') {
            return 'Ground floor';
        }
        if (preg_match('/^F(\d+)$/i', $f, $m)) {
            return 'Floor ' . $m[1];
        }
        return $f;
    }

    public static function setOccupancy(int $slotId, string $state, string $source): void
    {
        Database::update('parking_slots', [
            'occupancy_state'      => $state,
            'occupancy_source'     => $source,
            'occupancy_updated_at' => now_sql(),
        ], 'id = :id', ['id' => $slotId]);
    }
}
