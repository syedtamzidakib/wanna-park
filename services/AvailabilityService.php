<?php
/**
 * Answers "is this slot free between start and end?".
 *
 * A booking blocks a slot when it is:
 *   - confirmed, or
 *   - active (checked in) — and an active booking keeps blocking past its end
 *     time until the car is checked out (overstay), or
 *   - pending AND its payment hold has not yet expired.
 * Two windows overlap when  existing.start < new.end  AND  existing.end > new.start.
 */
declare(strict_types=1);

final class AvailabilityService
{
    /** Minutes before a booking starts during which a physically occupied slot is treated as unavailable. */
    public const OCCUPIED_LOOKAHEAD_MINUTES = 30;

    /**
     * SQL condition (alias b) for "booking blocks [start,end)". Returns [sql, params].
     * Each placeholder is unique because native MySQL prepares cannot reuse names.
     */
    public static function blockingCondition(DateTimeImmutable $start, DateTimeImmutable $end, string $p = 'av'): array
    {
        $now = now_sql();
        $sql = "(b.start_time < :{$p}_end
                 AND (CASE WHEN b.status = 'active' THEN GREATEST(b.end_time, :{$p}_now1) ELSE b.end_time END) > :{$p}_start
                 AND (b.status IN ('confirmed','active') OR (b.status = 'pending' AND b.hold_expires_at > :{$p}_now2)))";
        return [$sql, [
            "{$p}_end"   => $end->format('Y-m-d H:i:s'),
            "{$p}_start" => $start->format('Y-m-d H:i:s'),
            "{$p}_now1"  => $now,
            "{$p}_now2"  => $now,
        ]];
    }

    /** Conflicting bookings for one slot (optionally ignoring one booking, e.g. during an extension). */
    public static function conflicts(int $slotId, DateTimeImmutable $start, DateTimeImmutable $end, ?int $exceptBookingId = null): array
    {
        [$cond, $params] = self::blockingCondition($start, $end);
        $params['slot'] = $slotId;
        $params['except'] = $exceptBookingId ?? 0;
        return Database::fetchAll(
            "SELECT b.id, b.booking_code, b.status, b.start_time, b.end_time FROM bookings b
              WHERE b.slot_id = :slot AND b.id <> :except AND {$cond}",
            $params
        );
    }

    public static function isSlotFree(int $slotId, DateTimeImmutable $start, DateTimeImmutable $end, ?int $exceptBookingId = null): bool
    {
        return count(self::conflicts($slotId, $start, $end, $exceptBookingId)) === 0;
    }

    /** True when the window starts soon and a car is physically in the slot right now. */
    public static function physicallyBlocked(array $slot, DateTimeImmutable $start): bool
    {
        $soon = now()->modify('+' . self::OCCUPIED_LOOKAHEAD_MINUTES . ' minutes');
        return $slot['occupancy_state'] === 'occupied' && $start <= $soon;
    }

    /** How many spaces can be booked for [start,end), optionally only those of one type or fitting one vehicle. */
    public static function freeCount(int $facilityId, DateTimeImmutable $start, DateTimeImmutable $end, ?array $vehicle = null, string $type = ''): int
    {
        return count(array_filter(
            self::slotsForWindow($facilityId, $start, $end, $vehicle),
            static fn ($s) => $s['state'] === 'available' && ($type === '' || $s['type'] === $type)
        ));
    }

    /**
     * Every slot of a facility with an availability verdict for [start,end):
     *   state: available | booked | occupied | unavailable | restricted
     */
    public static function slotsForWindow(int $facilityId, DateTimeImmutable $start, DateTimeImmutable $end, ?array $vehicle = null): array
    {
        [$cond, $params] = self::blockingCondition($start, $end);
        $params['fac'] = $facilityId;
        $bookedIds = array_map('intval', Database::column(
            "SELECT DISTINCT b.slot_id FROM bookings b WHERE b.facility_id = :fac AND {$cond}",
            $params
        ));
        $booked = array_flip($bookedIds);
        $compatible = $vehicle ? Vehicle::compatibleSlotTypes($vehicle) : null;
        $rates = Facility::rates($facilityId);

        $out = [];
        foreach (Slot::forFacility($facilityId) as $s) {
            $state = 'available';
            $reason = '';
            if ($s['status'] !== 'active') {
                $state = 'unavailable';
                $reason = $s['status'] === 'maintenance' ? 'Under maintenance' : 'Not in use';
            } elseif (!(int) $s['is_reservable'] || in_array($s['slot_type'], Slot::NON_BOOKABLE_TYPES, true)) {
                $state = 'unavailable';
                $reason = slot_type_label($s['slot_type']) . ' — not bookable online';
            } elseif (isset($booked[(int) $s['id']])) {
                $state = 'booked';
                $reason = 'Already reserved for this time';
            } elseif (self::physicallyBlocked($s, $start)) {
                $state = 'occupied';
                $reason = 'A vehicle is in this space right now';
            } elseif ($compatible !== null && !in_array($s['slot_type'], $compatible, true)) {
                $state = 'restricted';
                $reason = 'Not suitable for your selected vehicle';
            }
            $out[] = [
                'id'        => (int) $s['id'],
                'code'      => $s['slot_code'],
                'floor'     => $s['floor_label'],
                'zone'      => $s['zone'],
                'type'      => $s['slot_type'],
                'type_label'=> slot_type_label($s['slot_type']),
                'rate'      => $rates[$s['slot_type']] ?? null,
                'state'     => $state,
                'reason'    => $reason,
            ];
        }
        return $out;
    }
}
