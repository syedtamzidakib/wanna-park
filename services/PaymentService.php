<?php
/**
 * SIMULATED payments. No real money moves and no real gateway is contacted.
 * The UI labels every payment as "Demo". The structure (transaction IDs,
 * statuses, failures, refunds, separate payment records) mirrors a real
 * integration so a gateway such as SSLCommerz/bKash could be plugged in later.
 *
 * Test card that always fails: 4000 0000 0000 0002
 */
declare(strict_types=1);

final class PaymentService
{
    public const METHODS = ['demo_bkash', 'demo_nagad', 'demo_card'];
    public const FAILING_TEST_CARD = '4000000000000002';

    public static function newTransactionId(): string
    {
        return 'DEMO-' . now()->format('ymd') . '-' . strtoupper(substr(random_token(5), 0, 8));
    }

    /**
     * Simulate the gateway's decision. Returns [ok, reason].
     */
    private static function simulateGateway(string $method, ?string $payerRef): array
    {
        $ref = preg_replace('/\D/', '', (string) $payerRef);
        if ($method === 'demo_card' && $ref === self::FAILING_TEST_CARD) {
            return [false, 'Card declined by the issuing bank (demo test card).'];
        }
        $failPct = Setting::int('demo_payment_failure_percent');
        if ($failPct > 0 && random_int(1, 100) <= $failPct) {
            return [false, 'The demo gateway timed out. No money was taken — please try again.'];
        }
        return [true, null];
    }

    /** Validate the details typed on the demo payment form. */
    public static function validatePayer(string $method, string $payerRef): ?string
    {
        $digits = preg_replace('/\D/', '', $payerRef);
        if (in_array($method, ['demo_bkash', 'demo_nagad'], true)) {
            return preg_match('/^01[3-9]\d{8}$/', $digits) ? null : 'Enter an 11-digit wallet number, e.g. 01712345678.';
        }
        if ($method === 'demo_card') {
            return (strlen($digits) >= 12 && strlen($digits) <= 19) ? null : 'Enter a 16-digit card number (any digits work in demo mode).';
        }
        return 'Choose a payment method.';
    }

    /** Mask a wallet/card number for storage: 017****5678 / •••• 4242 */
    public static function maskReference(string $method, string $payerRef): string
    {
        $d = preg_replace('/\D/', '', $payerRef);
        if ($method === 'demo_card') {
            return '•••• ' . substr($d, -4);
        }
        return substr($d, 0, 3) . '****' . substr($d, -4);
    }

    /**
     * Create one payment row and run the demo gateway. Must be called inside a transaction
     * by the caller when booking state also changes.
     */
    public static function charge(array $booking, string $purpose, string $method, float $amount, ?string $payerRef): array
    {
        if (!in_array($method, array_merge(self::METHODS, ['cash']), true)) {
            throw new DomainException('Unsupported payment method.');
        }
        [$ok, $reason] = $method === 'cash' ? [true, null] : self::simulateGateway($method, $payerRef);
        $row = [
            'booking_id'      => (int) $booking['id'],
            'user_id'         => (int) $booking['user_id'],
            'transaction_id'  => self::newTransactionId(),
            'purpose'         => $purpose,
            'method'          => $method,
            'amount'          => $amount,
            'status'          => $ok ? 'success' : 'failed',
            'payer_reference' => $payerRef ? self::maskReference($method, $payerRef) : null,
            'failure_reason'  => $reason,
            'paid_at'         => $ok ? now_sql() : null,
            'created_at'      => now_sql(),
        ];
        $row['id'] = Database::insert('payments', $row);
        return $row;
    }

    /**
     * Pay for a PENDING booking. On success the booking becomes CONFIRMED.
     */
    public static function payBooking(int $bookingId, int $userId, string $method, string $payerRef): array
    {
        if (!in_array($method, self::METHODS, true)) {
            throw new DomainException('Choose bKash, Nagad or Card (all demo).');
        }
        if ($err = self::validatePayer($method, $payerRef)) {
            throw new DomainException($err);
        }
        $result = Database::transaction(static function () use ($bookingId, $userId, $method, $payerRef) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b || (int) $b['user_id'] !== $userId) {
                throw new DomainException('Booking not found.');
            }
            if ($b['status'] !== 'pending') {
                throw new DomainException($b['status'] === 'confirmed' ? 'This booking is already paid.' : 'This booking can no longer be paid (status: ' . str_replace('_', '-', $b['status']) . ').');
            }
            if (dt($b['hold_expires_at']) <= now()) {
                Database::update('bookings', ['status' => 'expired', 'hold_expires_at' => null], 'id = :id', ['id' => $bookingId]);
                return ['expired' => true];
            }
            // Never trust an amount from the browser: charge what the booking says.
            $payment = self::charge($b, 'booking', $method, (float) $b['total_amount'], $payerRef);
            if ($payment['status'] === 'success') {
                Database::update('bookings', [
                    'status' => 'confirmed', 'payment_status' => 'paid', 'hold_expires_at' => null,
                ], 'id = :id', ['id' => $bookingId]);
            } else {
                Database::update('bookings', ['payment_status' => 'failed'], 'id = :id', ['id' => $bookingId]);
            }
            return ['expired' => false, 'payment' => $payment, 'booking' => $b];
        });

        if ($result['expired']) {
            throw new DomainException('The ' . Setting::int('payment_hold_minutes') . '-minute payment window has passed and the slot was released. Please book again.');
        }
        $b = $result['booking'];
        $p = $result['payment'];
        if ($p['status'] === 'success') {
            NotificationService::send($userId, 'booking_confirmed', 'Booking confirmed', "{$b['booking_code']} is confirmed. Show the QR code at the entrance.", 'customer/booking.php?code=' . $b['booking_code']);
            NotificationService::toFacilityOwner((int) $b['facility_id'], 'new_booking', 'New booking', "{$b['booking_code']} · " . fmt_range($b['start_time'], $b['end_time']), 'partner/bookings.php');
            ActivityLog::record('payment.success', 'payment', (int) $p['id'], "{$p['transaction_id']} · " . money($p['amount']), $userId);
        } else {
            ActivityLog::record('payment.failed', 'payment', (int) $p['id'], (string) $p['failure_reason'], $userId);
        }
        return $p;
    }

    /** Customer pays an overstay charge online (demo). */
    public static function payOverstay(int $bookingId, int $userId, string $method, string $payerRef): array
    {
        if ($err = self::validatePayer($method, $payerRef)) {
            throw new DomainException($err);
        }
        return Database::transaction(static function () use ($bookingId, $userId, $method, $payerRef) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b || (int) $b['user_id'] !== $userId || $b['payment_status'] !== 'overstay_due') {
                throw new DomainException('There is no overstay charge to pay on this booking.');
            }
            return self::settleOverstay($b, $method, $payerRef);
        });
    }

    /** Partner collects the overstay charge in cash at the gate. */
    public static function collectOverstayCash(int $bookingId, int $partnerUserId): array
    {
        return Database::transaction(static function () use ($bookingId, $partnerUserId) {
            $b = Database::fetch('SELECT * FROM bookings WHERE id = :id FOR UPDATE', ['id' => $bookingId]);
            if (!$b || $b['payment_status'] !== 'overstay_due') {
                throw new DomainException('There is no overstay charge due on this booking.');
            }
            $p = self::settleOverstay($b, 'cash', null);
            ActivityLog::record('payment.cash_collected', 'booking', $bookingId, money($p['amount']), $partnerUserId);
            return $p;
        });
    }

    private static function settleOverstay(array $b, string $method, ?string $payerRef): array
    {
        $pending = Database::fetch("SELECT * FROM payments WHERE booking_id = :b AND purpose = 'overstay' AND status = 'pending' ORDER BY id DESC LIMIT 1", ['b' => (int) $b['id']]);
        $amount = $pending ? (float) $pending['amount'] : (float) $b['overstay_amount'];
        [$ok, $reason] = $method === 'cash' ? [true, null] : self::simulateGateway($method, $payerRef);
        if (!$ok) {
            throw new DomainException('Demo payment failed: ' . $reason);
        }
        $txn = self::newTransactionId();
        if ($pending) {
            Database::update('payments', [
                'status' => 'success', 'method' => $method, 'transaction_id' => $txn, 'paid_at' => now_sql(),
                'payer_reference' => $payerRef ? self::maskReference($method, $payerRef) : null,
            ], 'id = :id', ['id' => (int) $pending['id']]);
        } else {
            self::charge($b, 'overstay', $method, $amount, $payerRef);
        }
        Database::update('bookings', ['payment_status' => 'paid'], 'id = :id', ['id' => (int) $b['id']]);
        NotificationService::send((int) $b['user_id'], 'overstay_paid', 'Overstay charge paid', money($amount) . " paid for {$b['booking_code']}.", 'customer/booking.php?code=' . $b['booking_code']);
        return ['amount' => $amount, 'transaction_id' => $txn, 'method' => $method];
    }

    /** Record a refund (demo) back to the original method. */
    public static function recordRefund(array $booking, float $amount, string $note): void
    {
        Database::insert('payments', [
            'booking_id'      => (int) $booking['id'],
            'user_id'         => (int) $booking['user_id'],
            'transaction_id'  => 'RFND-' . now()->format('ymd') . '-' . strtoupper(substr(random_token(5), 0, 8)),
            'purpose'         => 'refund',
            'method'          => 'refund_original',
            'amount'          => $amount,
            'status'          => 'success',
            'failure_reason'  => $note,
            'paid_at'         => now_sql(),
            'created_at'      => now_sql(),
        ]);
    }

    public static function forUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT p.*, b.booking_code, f.name AS facility_name FROM payments p
               JOIN bookings b ON b.id = p.booking_id JOIN parking_facilities f ON f.id = b.facility_id
              WHERE p.user_id = :u ORDER BY p.created_at DESC, p.id DESC',
            ['u' => $userId]
        );
    }
}
