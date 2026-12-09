<?php
/**
 * The Wanna Park booking engine.
 *
 * DOUBLE-BOOKING PROTECTION
 * -------------------------
 * create() runs inside a database transaction and first executes
 *     SELECT … FROM parking_slots WHERE id = ? FOR UPDATE
 * which places an exclusive row lock on the slot. Any other request trying to
 * book the same slot blocks at that line until we COMMIT. While holding the lock
 * we re-check for overlapping bookings and only then INSERT. The second request
 * therefore always sees the first booking and is rejected. The browser's
 * availability view is only a convenience — the server is the source of truth.
 */
declare(strict_types=1);

final class BookingService
{
    /**
     * Create a PENDING booking that holds the slot while the customer pays.
     *
     * @throws DomainException with a customer-friendly message when the booking is not allowed.
     */
    public static function create(int $userId, int $vehicleId, int $slotId, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $user = User::find($userId);
        if (!$user || $user['role'] !== 'customer') {
            throw new DomainException('Only customer accounts can make bookings.');
        }
        if ($user['status'] !== 'active') {
            throw new DomainException('Your account is suspended. Please contact support.');
        }
        if ((int) $user['no_show_count'] >= Setting::int('no_show_block_threshold')) {
            throw new DomainException('Booking is paused on your account because of repeated no-shows. Please contact support to reactivate it.');
        }

        $vehicle = Vehicle::findOwned($vehicleId, $userId);
        if (!$vehicle) {
            throw new DomainException('Please choose one of your own vehicles.');
        }

        self::validateWindow($start, $end);

        return Database::transaction(static function () use ($userId, $vehicle, $slotId, $start, $end) {
            // 1) LOCK the slot row — concurrent bookings for this slot queue here.
            $slot = Database::fetch('SELECT * FROM parking_slots WHERE id = :id FOR UPDATE', ['id' => $slotId]);
            if (!$slot) {
                throw new DomainException('That parking slot does not exist.');
            }
            $facility = Facility::findPublic((int) $slot['facility_id']);
            if (!$facility) {
                throw new DomainException('This car park is not accepting bookings right now.');
            }
            if ($slot['status'] !== 'active' || !(int) $slot['is_reservable'] || in_array($slot['slot_type'], Slot::NON_BOOKABLE_TYPES, true)) {
                throw new DomainException("Slot {$slot['slot_code']} cannot be booked online.");
            }
            if (!in_array($slot['slot_type'], Vehicle::compatibleSlotTypes($vehicle), true)) {
                throw new DomainException(sprintf(
                    'Slot %s is a %s space and is not suitable for %s (%s).',
                    $slot['slot_code'], strtolower(slot_type_label($slot['slot_type'])),
                    $vehicle['registration_number'], strtolower(vehicle_type_label($vehicle['vehicle_type']))
                ));
            }
            if (!Facility::isOpenFor($facility, $start, $end)) {
                throw new DomainException('The car park is closed during part of that time (' . Facility::hoursLabel($facility) . ').');
            }

            // 2) RE-CHECK overlap while holding the lock.
            if (!AvailabilityService::isSlotFree($slotId, $start, $end)) {
                throw new DomainException("Sorry — slot {$slot['slot_code']} was just reserved by someone else for that time. Please pick another slot.");
            }
            if (AvailabilityService::physicallyBlocked($slot, $start)) {
                throw new DomainException("A vehicle is currently parked in {$slot['slot_code']}. Please pick another slot.");
            }

            // 3) One vehicle cannot be booked in two places at once.
            Database::fetch('SELECT id FROM vehicles WHERE id = :id FOR UPDATE', ['id' => (int) $vehicle['id']]);
            [$cond, $params] = AvailabilityService::blockingCondition($start, $end, 'veh');
            $params['vid'] = (int) $vehicle['id'];
            $clash = Database::fetch("SELECT b.booking_code FROM bookings b WHERE b.vehicle_id = :vid AND {$cond} LIMIT 1", $params);
            if ($clash) {
                throw new DomainException("{$vehicle['registration_number']} already has booking {$clash['booking_code']} at that time.");
            }

            // 4) Price is calculated on the server from the facility's rate card.
            $rate = PricingService::rateForSlot($slot);
            $quote = PricingService::quote($rate, $start, $end);
            $hold = now()->modify('+' . Setting::int('payment_hold_minutes') . ' minutes');

            $id = 0;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $id = Database::insert('bookings', [
                        'booking_code'     => generate_booking_code(),
                        'qr_token'         => random_token(16),
                        'user_id'          => $userId,
                        'vehicle_id'       => (int) $vehicle['id'],
                        'facility_id'      => (int) $slot['facility_id'],
                        'slot_id'          => $slotId,
                        'start_time'       => $start->format('Y-m-d H:i:s'),
                        'end_time'         => $end->format('Y-m-d H:i:s'),
                        'duration_minutes' => $quote['minutes'],
                        'hourly_rate'      => $rate,
                        'base_amount'      => $quote['amount'],
                        'total_amount'     => $quote['amount'],
                        'status'           => 'pending',
                        'payment_status'   => 'unpaid',
                        'hold_expires_at'  => $hold->format('Y-m-d H:i:s'),
                        'created_at'       => now_sql(),
                    ]);
                    break;
                } catch (PDOException $e) {
                    if ((int) ($e->errorInfo[1] ?? 0) !== 1062) { // retry only on duplicate code
                        throw $e;
                    }
                }
            }
            if (!$id) {
                throw new RuntimeException('Could not generate a unique booking code.');
            }
            ActivityLog::record('booking.created', 'booking', $id, "Slot {$slot['slot_code']} " . $start->format('Y-m-d H:i') . ' → ' . $end->format('H:i'), $userId);
            return Booking::find($id);
        });
    }

    /** Business rules on the requested time window. */
    public static function validateWindow(DateTimeImmutable $start, DateTimeImmutable $end): void
    {
        $now = now();
        if ($start < $now->modify('-5 minutes')) {
            throw new DomainException('The start time is in the past. Please choose a time from now on.');
        }
        if ($end <= $start) {
            throw new DomainException('The end time must be after the start time.');
        }
        $minutes = PricingService::minutesBetween($start, $end);
        if ($minutes < Setting::int('min_booking_minutes')) {
            throw new DomainException('The minimum booking is ' . fmt_minutes(Setting::int('min_booking_minutes')) . '.');
        }
        if ($minutes > Setting::int('max_booking_hours') * 60) {
            throw new DomainException('A single booking can be at most ' . Setting::int('max_booking_hours') . ' hours.');
        }
        if ($start > $now->modify('+' . Setting::int('max_advance_days') . ' days')) {
            throw new DomainException('You can book up to ' . Setting::int('max_advance_days') . ' days in advance.');
        }
    }

    /**
     * Cancel a booking. Customers get a refund according to policy; when a partner
     * or admin cancels (e.g. facility closed) the customer always gets 100%.
     */
    public static function cancel(int $bookingId, int $byUserId, string $reason = '', bool $fullRefund = false): array
    {
        return Database::transaction(static function () use ($bookingId, $byUserId, $reason, $fullRefund) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b) {
                throw new DomainException('Booking not found.');
            }
            if (!in_array($b['status'], ['pending', 'confirmed'], true)) {
                throw new DomainException('Only pending or confirmed bookings can be cancelled. This booking is ' . str_replace('_', '-', $b['status']) . '.');
            }
            $now = now();
            if (!$fullRefund && $b['status'] === 'confirmed' && $now >= dt($b['start_time'])) {
                throw new DomainException('This booking has already started and can no longer be cancelled.');
            }

            $percent = 0.0;
            $refund = 0.0;
            if ($b['payment_status'] === 'paid') {
                $percent = $fullRefund ? 100.0 : PricingService::cancellationRefundPercent($b, $now);
                $refund = round((float) $b['base_amount'] * $percent / 100);
            }

            Database::update('bookings', [
                'status'          => 'cancelled',
                'hold_expires_at' => null,
                'payment_status'  => $refund > 0 ? ($percent >= 100 ? 'refunded' : 'partially_refunded') : $b['payment_status'],
            ], 'id = :id', ['id' => $bookingId]);

            Database::insert('cancellations', [
                'booking_id'     => $bookingId,
                'cancelled_by'   => $byUserId,
                'reason'         => $reason !== '' ? mb_substr($reason, 0, 255) : null,
                'refund_percent' => $percent,
                'refund_amount'  => $refund,
                'created_at'     => now_sql(),
            ]);

            if ($refund > 0) {
                PaymentService::recordRefund($b, $refund, 'Cancellation refund (' . rtrim(rtrim(number_format($percent, 2), '0'), '.') . '%)');
            }

            $msg = $refund > 0
                ? "Booking {$b['booking_code']} was cancelled. A demo refund of " . money($refund) . ' has been recorded.'
                : "Booking {$b['booking_code']} was cancelled." . ($b['payment_status'] === 'paid' ? ' No refund applies under the cancellation policy.' : '');
            NotificationService::send((int) $b['user_id'], 'booking_cancelled', 'Booking cancelled', $msg, 'customer/booking.php?code=' . $b['booking_code']);
            // When the customer cancels a paid booking, let the car park know the slot is free again.
            if ((int) $b['user_id'] === $byUserId && $b['status'] === 'confirmed') {
                NotificationService::toFacilityOwner((int) $b['facility_id'], 'booking_cancelled', 'Booking cancelled', "Customer cancelled {$b['booking_code']}.", 'partner/bookings.php');
            }
            ActivityLog::record('booking.cancelled', 'booking', $bookingId, "Refund {$percent}% = {$refund}" . ($reason ? " · {$reason}" : ''), $byUserId);
            return ['refund_percent' => $percent, 'refund_amount' => $refund];
        });
    }

    /** Preview the refund the customer would get if they cancelled now. */
    public static function cancellationPreview(array $b): array
    {
        $percent = $b['payment_status'] === 'paid' ? PricingService::cancellationRefundPercent($b, now()) : 0.0;
        return ['percent' => $percent, 'amount' => round((float) $b['base_amount'] * $percent / 100)];
    }

    /**
     * Extend a confirmed/active booking to a later end time (same slot), paid by demo payment.
     * Uses the same lock + overlap check as create().
     */
    public static function extend(int $bookingId, int $userId, DateTimeImmutable $newEnd, string $method): array
    {
        return Database::transaction(static function () use ($bookingId, $userId, $newEnd, $method) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b || (int) $b['user_id'] !== $userId) {
                throw new DomainException('Booking not found.');
            }
            if (!in_array($b['status'], ['confirmed', 'active'], true)) {
                throw new DomainException('Only confirmed or active bookings can be extended.');
            }
            $start = dt($b['start_time']);
            $oldEnd = dt($b['end_time']);
            if ($newEnd <= $oldEnd) {
                throw new DomainException('Choose an end time later than the current one (' . fmt_time($oldEnd) . ').');
            }
            if (PricingService::minutesBetween($start, $newEnd) > Setting::int('max_booking_hours') * 60) {
                throw new DomainException('A booking can be at most ' . Setting::int('max_booking_hours') . ' hours in total.');
            }
            $slot = Database::fetch('SELECT * FROM parking_slots WHERE id = :id FOR UPDATE', ['id' => (int) $b['slot_id']]);
            $facility = Facility::find((int) $b['facility_id']);
            if (!Facility::isOpenFor($facility, $start, $newEnd)) {
                throw new DomainException('The car park closes before that time (' . Facility::hoursLabel($facility) . ').');
            }
            if (!AvailabilityService::isSlotFree((int) $slot['id'], $oldEnd, $newEnd, $bookingId)) {
                throw new DomainException("Slot {$slot['slot_code']} is booked by someone else after your current end time, so it cannot be extended.");
            }
            $block = max(1, Setting::int('billing_block_minutes'));
            $extraMinutes = PricingService::minutesBetween($oldEnd, $newEnd);
            $extraBilled = (int) (ceil($extraMinutes / $block) * $block);
            $extraAmount = PricingService::amountFor((float) $b['hourly_rate'], $extraBilled);

            $payment = PaymentService::charge($b, 'extension', $method, $extraAmount, null);
            if ($payment['status'] !== 'success') {
                throw new DomainException('Demo payment failed: ' . $payment['failure_reason']);
            }
            Database::update('bookings', [
                'end_time'          => $newEnd->format('Y-m-d H:i:s'),
                'duration_minutes'  => PricingService::minutesBetween($start, $newEnd),
                'base_amount'       => (float) $b['base_amount'] + $extraAmount,
                'total_amount'      => (float) $b['total_amount'] + $extraAmount,
                'overstay_notified' => 0,
            ], 'id = :id', ['id' => $bookingId]);
            NotificationService::send($userId, 'booking_extended', 'Booking extended', "{$b['booking_code']} now ends at " . fmt_time($newEnd) . ' (+' . money($extraAmount) . ').', 'customer/booking.php?code=' . $b['booking_code']);
            ActivityLog::record('booking.extended', 'booking', $bookingId, 'New end ' . $newEnd->format('Y-m-d H:i') . ", +{$extraAmount}", $userId);
            return ['extra_amount' => $extraAmount, 'transaction_id' => $payment['transaction_id']];
        });
    }
}
