<?php
/**
 * Gate operations performed by parking-partner staff:
 *   lookup → verify → check-in → (park) → check-out → overstay settlement
 * plus slot reassignment and incident logging.
 */
declare(strict_types=1);

final class CheckinService
{
    /**
     * Find bookings from whatever the staff typed or scanned:
     * a QR token, a URL containing ?t=<token>, a booking code, or a plate number.
     * Only bookings at facilities owned by $partnerId are returned (null = admin, all).
     */
    public static function lookup(string $input, ?int $partnerId): array
    {
        $input = trim($input);
        if ($input === '') {
            return [];
        }
        $found = [];
        if (preg_match('/[?&]t=([a-f0-9]{32})/i', $input, $m) || preg_match('/^([a-f0-9]{32})$/i', $input, $m)) {
            $b = Booking::findByQrToken(strtolower($m[1]));
            if ($b) {
                $found[] = $b;
            }
        }
        if (!$found && preg_match('/^(WP-?)?[2-9A-HJ-NP-Z]{6}$/i', str_replace(' ', '', $input))) {
            $code = strtoupper(str_replace(' ', '', $input));
            $code = strpos($code, 'WP-') === 0 ? $code : 'WP-' . preg_replace('/^WP/', '', $code);
            $b = Booking::findByCode($code);
            if ($b) {
                $found[] = $b;
            }
        }
        if (!$found) {
            $plate = normalize_plate($input);
            if (mb_strlen($plate) >= 4) {
                $found = Database::fetchAll(
                    "SELECT b.id FROM bookings b JOIN vehicles v ON v.id = b.vehicle_id
                      WHERE v.plate_normalized LIKE :p AND b.status IN ('confirmed','active')
                      ORDER BY b.start_time LIMIT 10",
                    ['p' => '%' . $plate . '%']
                );
                $found = array_values(array_filter(array_map(static fn ($r) => Booking::find((int) $r['id']), $found)));
            }
        }
        if ($partnerId !== null) {
            $found = array_values(array_filter($found, static fn ($b) => (int) $b['partner_id'] === $partnerId));
        }
        return $found;
    }

    /**
     * Run every check-in verification and return a list of [label, ok, detail].
     * Nothing is changed in the database.
     */
    public static function verify(array $b, string $plateSeen = ''): array
    {
        $now = now();
        $start = dt($b['start_time']);
        $end = dt($b['end_time']);
        $early = $start->modify('-' . Setting::int('early_checkin_minutes') . ' minutes');
        $graceEnd = $start->modify('+' . Setting::int('grace_period_minutes') . ' minutes');

        $checks = [];
        $checks[] = ['Booking status', in_array($b['status'], ['confirmed'], true),
            $b['status'] === 'confirmed' ? 'Confirmed and ready for check-in' : 'Status is ' . str_replace('_', '-', $b['status'])];
        $checks[] = ['Payment', $b['payment_status'] === 'paid', $b['payment_status'] === 'paid' ? 'Paid (demo)' : 'Payment status: ' . label($b['payment_status'])];

        if ($now < $early) {
            $timeOk = false;
            $timeMsg = 'Too early — check-in opens at ' . fmt_time($early);
        } elseif ($now <= $graceEnd) {
            $timeOk = true;
            $timeMsg = $now > $start ? 'Late but within the ' . Setting::int('grace_period_minutes') . '-min grace period' : 'On time';
        } elseif ($now < $end) {
            $timeOk = false;
            $timeMsg = 'Grace period ended at ' . fmt_time($graceEnd) . ' — staff may accept as a late arrival';
        } else {
            $timeOk = false;
            $timeMsg = 'Booking time is over';
        }
        $checks[] = ['Arrival time', $timeOk, $timeMsg];

        if ($plateSeen !== '') {
            $match = normalize_plate($plateSeen) === $b['plate_normalized'];
            $checks[] = ['Vehicle plate', $match, $match ? 'Matches ' . $b['registration_number'] : 'Seen "' . $plateSeen . '" but booked vehicle is ' . $b['registration_number']];
        } else {
            $checks[] = ['Vehicle plate', null, 'Confirm the plate matches ' . $b['registration_number']];
        }
        $slotFree = $b['occupancy_state'] !== 'occupied' || $b['status'] === 'active';
        $checks[] = ['Assigned slot ' . $b['slot_code'], $slotFree, $slotFree ? 'Slot is free' : 'Sensor reports a vehicle already in this slot — reassign the customer'];
        return $checks;
    }

    /** Is the booking within the late-acceptance window (after grace, before end)? */
    public static function isLateArrival(array $b): bool
    {
        $now = now();
        $graceEnd = dt($b['start_time'])->modify('+' . Setting::int('grace_period_minutes') . ' minutes');
        return $now > $graceEnd && $now < dt($b['end_time']);
    }

    public static function checkIn(int $bookingId, int $staffUserId, string $plateSeen, bool $acceptLate = false): array
    {
        $result = Database::transaction(static function () use ($bookingId, $staffUserId, $plateSeen, $acceptLate) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b) {
                throw new DomainException('Booking not found.');
            }
            $full = Booking::find($bookingId);
            if ($b['status'] !== 'confirmed') {
                throw new DomainException('Cannot check in: booking is ' . str_replace('_', '-', $b['status']) . '.');
            }
            if ($b['payment_status'] !== 'paid') {
                throw new DomainException('Cannot check in: the booking is not paid.');
            }
            if (normalize_plate($plateSeen) !== $full['plate_normalized']) {
                throw new DomainException('Wrong vehicle: the plate "' . $plateSeen . '" does not match the booked vehicle ' . $full['registration_number'] . '. Log an incident if needed.');
            }
            $now = now();
            $start = dt($b['start_time']);
            $early = $start->modify('-' . Setting::int('early_checkin_minutes') . ' minutes');
            $graceEnd = $start->modify('+' . Setting::int('grace_period_minutes') . ' minutes');
            if ($now < $early) {
                throw new DomainException('Too early. Check-in opens at ' . fmt_time($early) . '.');
            }
            $late = $now > $graceEnd;
            if ($late && (!$acceptLate || $now >= dt($b['end_time']))) {
                throw new DomainException('The grace period ended at ' . fmt_time($graceEnd) . '. Tick "Accept late arrival" to admit the customer anyway.');
            }
            $slot = Database::fetch('SELECT * FROM parking_slots WHERE id = :id FOR UPDATE', ['id' => (int) $b['slot_id']]);
            if ($slot['occupancy_state'] === 'occupied') {
                throw new DomainException("Slot {$slot['slot_code']} is physically occupied. Use \"Reassign slot\" to move this customer to a free space.");
            }
            Database::update('bookings', [
                'status'        => 'active',
                'checked_in_at' => $now->format('Y-m-d H:i:s'),
                'checked_in_by' => $staffUserId,
                'late_checkin'  => $late ? 1 : 0,
            ], 'id = :id', ['id' => $bookingId]);
            SensorIngestService::recordManual((int) $b['slot_id'], true, 'checkin');
            return $b;
        });
        NotificationService::send((int) $result['user_id'], 'checked_in', 'Checked in', "You're checked in for {$result['booking_code']}. Please leave by " . fmt_time($result['end_time']) . '.', 'customer/booking.php?code=' . $result['booking_code']);
        ActivityLog::record('booking.checked_in', 'booking', $bookingId, $acceptLate ? 'Late arrival accepted' : null, $staffUserId);
        return Booking::find($bookingId);
    }

    /**
     * Check out: records the time, calculates the real duration and any overstay charge,
     * frees the slot. Overstay is created as a PENDING payment the customer (or gate) settles.
     */
    public static function checkOut(int $bookingId, int $staffUserId): array
    {
        $summary = Database::transaction(static function () use ($bookingId, $staffUserId) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b) {
                throw new DomainException('Booking not found.');
            }
            if ($b['status'] !== 'active') {
                throw new DomainException('Cannot check out: booking is ' . str_replace('_', '-', $b['status']) . ' (only checked-in bookings can check out).');
            }
            $now = now();
            $in = dt($b['checked_in_at']);
            $end = dt($b['end_time']);
            $actual = max(0, PricingService::minutesBetween($in, $now));
            $over = PricingService::overstay((float) $b['hourly_rate'], $end, $now);

            $update = [
                'status'           => 'completed',
                'checked_out_at'   => $now->format('Y-m-d H:i:s'),
                'checked_out_by'   => $staffUserId,
                'actual_minutes'   => $actual,
                'overstay_minutes' => $over['minutes'],
            ];
            $refund = 0.0;
            if ($over['amount'] > 0) {
                $update['overstay_amount'] = $over['amount'];
                $update['total_amount'] = (float) $b['total_amount'] + $over['amount'];
                $update['payment_status'] = 'overstay_due';
                Database::insert('payments', [
                    'booking_id'     => $bookingId,
                    'user_id'        => (int) $b['user_id'],
                    'transaction_id' => 'PEND-' . now()->format('ymd') . '-' . strtoupper(substr(random_token(5), 0, 8)),
                    'purpose'        => 'overstay',
                    'method'         => 'cash',
                    'amount'         => $over['amount'],
                    'status'         => 'pending',
                    'created_at'     => now_sql(),
                ]);
            } elseif ($now < $end && Setting::float('early_departure_refund_percent') > 0) {
                // Optional early-departure credit for unused, fully unused billing blocks.
                $block = max(1, Setting::int('billing_block_minutes'));
                $unusedBlocks = (int) floor(PricingService::minutesBetween($now, $end) / $block);
                $refund = round((float) $b['hourly_rate'] * $unusedBlocks * $block / 60 * Setting::float('early_departure_refund_percent') / 100);
                if ($refund > 0) {
                    PaymentService::recordRefund($b, $refund, 'Early departure credit');
                    $update['payment_status'] = 'partially_refunded';
                }
            }
            Database::update('bookings', $update, 'id = :id', ['id' => $bookingId]);
            SensorIngestService::recordManual((int) $b['slot_id'], false, 'checkin');
            return ['booking' => $b, 'actual' => $actual, 'overstay' => $over, 'refund' => $refund];
        });

        $b = $summary['booking'];
        $msg = "Checked out of {$b['booking_code']} after " . fmt_minutes($summary['actual']) . '.';
        if ($summary['overstay']['amount'] > 0) {
            $msg .= ' Overstay of ' . fmt_minutes($summary['overstay']['minutes']) . ': ' . money($summary['overstay']['amount']) . ' is due.';
        }
        NotificationService::send((int) $b['user_id'], 'checked_out', 'Parking completed', $msg, 'customer/booking.php?code=' . $b['booking_code']);
        ActivityLog::record('booking.checked_out', 'booking', $bookingId, 'Actual ' . $summary['actual'] . ' min, overstay ' . $summary['overstay']['amount'], $staffUserId);
        return $summary;
    }

    /**
     * Move a confirmed/active booking to another slot (e.g. the reserved slot is
     * physically occupied by someone else). Same lock + overlap rules as create().
     */
    public static function reassign(int $bookingId, int $newSlotId, int $staffUserId, string $note = ''): array
    {
        return Database::transaction(static function () use ($bookingId, $newSlotId, $staffUserId, $note) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b || !in_array($b['status'], ['confirmed', 'active'], true)) {
                throw new DomainException('Only confirmed or active bookings can be moved.');
            }
            if ((int) $b['slot_id'] === $newSlotId) {
                throw new DomainException('The booking is already in that slot.');
            }
            // Lock both slots in id order to avoid deadlocks.
            $ids = [(int) $b['slot_id'], $newSlotId];
            sort($ids);
            foreach ($ids as $id) {
                Database::fetch('SELECT id FROM parking_slots WHERE id = :id FOR UPDATE', ['id' => $id]);
            }
            $old = Slot::find((int) $b['slot_id']);
            $new = Slot::find($newSlotId);
            if (!$new || (int) $new['facility_id'] !== (int) $b['facility_id']) {
                throw new DomainException('Choose a slot in the same car park.');
            }
            if ($new['status'] !== 'active' || $new['occupancy_state'] === 'occupied') {
                throw new DomainException("Slot {$new['slot_code']} is not free right now.");
            }
            $vehicle = Vehicle::find((int) $b['vehicle_id']);
            if (!in_array($new['slot_type'], array_merge(Vehicle::compatibleSlotTypes($vehicle), ['staff']), true)) {
                throw new DomainException("Slot {$new['slot_code']} ({$new['slot_type']}) does not suit this vehicle.");
            }
            $from = max(now()->getTimestamp(), dt($b['start_time'])->getTimestamp());
            if (!AvailabilityService::isSlotFree($newSlotId, (new DateTimeImmutable())->setTimestamp($from), dt($b['end_time']), $bookingId)) {
                throw new DomainException("Slot {$new['slot_code']} has another booking during this time.");
            }
            Database::update('bookings', ['slot_id' => $newSlotId, 'notes' => mb_substr("Moved from {$old['slot_code']}" . ($note ? ": {$note}" : ''), 0, 255)], 'id = :id', ['id' => $bookingId]);
            if ($b['status'] === 'active') {
                SensorIngestService::recordManual((int) $old['id'], false, 'manual');
                SensorIngestService::recordManual($newSlotId, true, 'checkin');
            }
            self::logIncident((int) $b['facility_id'], (int) $old['id'], $bookingId, 'occupied_reserved_slot', null,
                "Customer moved {$old['slot_code']} → {$new['slot_code']}" . ($note ? ". {$note}" : ''), $staffUserId);
            NotificationService::send((int) $b['user_id'], 'slot_changed', 'Your parking slot changed', "Booking {$b['booking_code']} has been moved to slot {$new['slot_code']}. No extra charge.", 'customer/booking.php?code=' . $b['booking_code']);
            ActivityLog::record('booking.reassigned', 'booking', $bookingId, "{$old['slot_code']} → {$new['slot_code']}", $staffUserId);
            return ['from' => $old['slot_code'], 'to' => $new['slot_code']];
        });
    }

    public static function logIncident(int $facilityId, int $slotId, ?int $bookingId, string $type, ?string $plate, string $notes, int $userId): int
    {
        return Database::insert('slot_incidents', [
            'facility_id'   => $facilityId,
            'slot_id'       => $slotId,
            'booking_id'    => $bookingId,
            'incident_type' => $type,
            'plate_seen'    => $plate !== null && $plate !== '' ? mb_substr($plate, 0, 30) : null,
            'notes'         => $notes !== '' ? mb_substr($notes, 0, 500) : null,
            'reported_by'   => $userId,
            'created_at'    => now_sql(),
        ]);
    }
}
