<?php
/**
 * Combines the two independent realities of a slot — BOOKING STATE (software)
 * and PHYSICAL OCCUPANCY (sensor) — into one explained verdict for partners.
 *
 *  Booking                     Physical   → Meaning                          Severity
 *  none                        empty      → Available                        ok
 *  confirmed (now/soon)        empty      → Reserved, awaiting arrival       ok
 *  active (within time)        occupied   → In use — correct                 ok
 *  none                        occupied   → Unbooked vehicle (walk-in?)      info
 *  active (time over)          occupied   → Overstay                         warning
 *  active                      empty      → Checked in but space is empty    warning
 *  confirmed, not checked in   occupied   → Reserved slot occupied / wrong   critical
 *                                           vehicle
 *  any                         unknown / stale sensor → No reliable data     warning
 */
declare(strict_types=1);

final class SlotStateService
{
    /** Current/next relevant booking for every slot of a facility. */
    public static function currentBookings(int $facilityId): array
    {
        $now = now_sql();
        $soon = now()->modify('+60 minutes')->format('Y-m-d H:i:s');
        $rows = Database::fetchAll(
            "SELECT b.id, b.slot_id, b.booking_code, b.status, b.start_time, b.end_time, b.checked_in_at,
                    v.registration_number, u.full_name
               FROM bookings b JOIN vehicles v ON v.id = b.vehicle_id JOIN users u ON u.id = b.user_id
              WHERE b.facility_id = :f
                AND (b.status = 'active'
                     OR (b.status IN ('confirmed','pending') AND b.start_time <= :soon AND b.end_time > :n
                         AND (b.status = 'confirmed' OR b.hold_expires_at > :n2)))
              ORDER BY FIELD(b.status, 'active', 'confirmed', 'pending'), b.start_time",
            ['f' => $facilityId, 'soon' => $soon, 'n' => $now, 'n2' => $now]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['slot_id']] ??= $r; // first = most relevant
        }
        return $map;
    }

    public static function resolve(array $slot, ?array $booking): array
    {
        $now = now();
        $occ = $slot['occupancy_state'];
        $stale = !empty($slot['sensor_id']) && ($slot['sensor_status'] !== 'online' || SensorIngestService::isStale($slot['last_seen_at'] ?? null))
            && ($slot['occupancy_source'] ?? '') === 'sensor';

        $v = ['code' => 'available', 'label' => 'Available', 'tone' => 'green', 'severity' => 'ok', 'explain' => 'No booking and no vehicle.'];

        if ($slot['status'] !== 'active') {
            return ['code' => 'unavailable', 'label' => label($slot['status']), 'tone' => 'grey', 'severity' => 'ok', 'explain' => 'Slot is out of service.', 'stale' => $stale];
        }
        if ($occ === 'unknown') {
            $v = ['code' => 'no_data', 'label' => 'No sensor data', 'tone' => 'grey', 'severity' => 'warning', 'explain' => 'The sensor has not reported a reliable reading.'];
        } elseif ($booking && $booking['status'] === 'active') {
            $ended = dt($booking['end_time']) < $now;
            if ($occ === 'occupied' && !$ended) {
                $v = ['code' => 'in_use', 'label' => 'In use', 'tone' => 'red', 'severity' => 'ok', 'explain' => 'Checked in and vehicle present — correct.'];
            } elseif ($occ === 'occupied' && $ended) {
                $v = ['code' => 'overstay', 'label' => 'Overstay', 'tone' => 'violet', 'severity' => 'warning', 'explain' => 'Booking ended at ' . fmt_time($booking['end_time']) . ' but the vehicle is still here.'];
            } elseif ($ended) {
                $v = ['code' => 'not_checked_out', 'label' => 'Not checked out', 'tone' => 'violet', 'severity' => 'warning', 'explain' => 'Booking ended and the space is empty, but the customer was never checked out.'];
            } else {
                $v = ['code' => 'left_early', 'label' => 'Checked in · empty', 'tone' => 'violet', 'severity' => 'warning', 'explain' => 'The customer is checked in but the sensor reads empty — left early or sensor fault.'];
            }
        } elseif ($booking) { // confirmed / pending, starting within the hour or running
            $started = dt($booking['start_time']) <= $now;
            if ($occ === 'occupied') {
                $v = ['code' => 'reserved_occupied', 'label' => 'Reserved slot occupied', 'tone' => 'violet', 'severity' => 'critical', 'explain' => 'Reserved for ' . $booking['registration_number'] . ' but a vehicle is in the space without check-in — possible wrong vehicle.'];
            } else {
                $v = ['code' => 'reserved', 'label' => $started ? 'Reserved · awaiting arrival' : 'Reserved from ' . fmt_time($booking['start_time']), 'tone' => 'amber', 'severity' => 'ok', 'explain' => 'Held for ' . $booking['registration_number'] . '.'];
            }
        } elseif ($occ === 'occupied') {
            if ((int) $slot['is_reservable']) {
                $v = ['code' => 'unbooked_vehicle', 'label' => 'Walk-in / unbooked', 'tone' => 'red', 'severity' => 'info', 'explain' => 'A vehicle is here without a Wanna Park booking — a drive-in customer or unauthorised parking.'];
            } else {
                $v = ['code' => 'occupied', 'label' => 'Occupied', 'tone' => 'red', 'severity' => 'ok', 'explain' => slot_type_label($slot['slot_type']) . ' space in use.'];
            }
        } elseif (!(int) $slot['is_reservable']) {
            $v = ['code' => 'free_walkin', 'label' => 'Free (walk-in)', 'tone' => 'green', 'severity' => 'ok', 'explain' => 'Not bookable online; free for drive-in/staff use.'];
        }
        if ($stale && $v['severity'] === 'ok') {
            $v['severity'] = 'warning';
            $v['explain'] .= ' Sensor is stale or offline — reading may be outdated.';
        }
        $v['stale'] = $stale;
        return $v;
    }

    /** All slots of a facility with booking + physical state resolved. */
    public static function forFacility(int $facilityId): array
    {
        $bookings = self::currentBookings($facilityId);
        $out = [];
        foreach (Slot::forFacility($facilityId) as $s) {
            $b = $bookings[(int) $s['id']] ?? null;
            $s['booking'] = $b;
            $s['verdict'] = self::resolve($s, $b);
            $out[] = $s;
        }
        return $out;
    }

    public static function discrepancies(array $resolvedSlots): array
    {
        return array_values(array_filter($resolvedSlots, static fn ($s) => in_array($s['verdict']['severity'], ['warning', 'critical'], true)));
    }
}
