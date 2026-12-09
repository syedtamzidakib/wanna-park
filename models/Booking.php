<?php
declare(strict_types=1);

final class Booking
{
    public const STATUSES = ['pending', 'confirmed', 'active', 'completed', 'cancelled', 'expired', 'no_show'];

    private const SELECT = 'SELECT b.*, s.slot_code, s.floor_label, s.slot_type, s.occupancy_state,
            f.name AS facility_name, f.address AS facility_address, f.area AS facility_area, f.partner_id,
            f.contact_phone AS facility_phone, f.latitude, f.longitude,
            v.registration_number, v.plate_normalized, v.vehicle_type, v.brand, v.model, v.color, v.is_ev,
            u.full_name AS customer_name, u.phone AS customer_phone, u.email AS customer_email
       FROM bookings b
       JOIN parking_slots s      ON s.id = b.slot_id
       JOIN parking_facilities f ON f.id = b.facility_id
       JOIN vehicles v           ON v.id = b.vehicle_id
       JOIN users u              ON u.id = b.user_id';

    public static function find(int $id): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE b.id = :id', ['id' => $id]);
    }

    public static function findByCode(string $code): ?array
    {
        $code = strtoupper(trim($code));
        if ($code !== '' && strpos($code, 'WP-') !== 0) {
            $code = 'WP-' . $code;
        }
        return Database::fetch(self::SELECT . ' WHERE b.booking_code = :c', ['c' => $code]);
    }

    public static function findByQrToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        return Database::fetch(self::SELECT . ' WHERE b.qr_token = :t', ['t' => $token]);
    }

    /** Booking owned by this customer, by code. */
    public static function findOwnedByCode(string $code, int $userId): ?array
    {
        $b = self::findByCode($code);
        return ($b && (int) $b['user_id'] === $userId) ? $b : null;
    }

    /**
     * Customer bookings by tab:
     *   upcoming → pending (valid hold) + confirmed ; active → active ; history → everything else
     */
    public static function forUser(int $userId, string $tab = 'all', int $limit = 100): array
    {
        $cond = '';
        if ($tab === 'upcoming') {
            $cond = " AND b.status IN ('pending','confirmed')";
        } elseif ($tab === 'active') {
            $cond = " AND b.status = 'active'";
        } elseif ($tab === 'history') {
            $cond = " AND b.status IN ('completed','cancelled','expired','no_show')";
        }
        $order = $tab === 'upcoming' ? 'b.start_time ASC' : 'b.start_time DESC';
        return Database::fetchAll(
            self::SELECT . " WHERE b.user_id = :u {$cond} ORDER BY {$order} LIMIT " . (int) $limit,
            ['u' => $userId]
        );
    }

    /** Bookings for a set of facilities, with optional filters (used by partner & admin). */
    public static function search(array $filters, int $limit = 200): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['facility_ids'])) {
            $ids = array_map('intval', (array) $filters['facility_ids']);
            $where[] = 'b.facility_id IN (' . implode(',', $ids ?: [0]) . ')';
        }
        if (!empty($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $where[] = 'b.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['date'])) {
            $where[] = 'DATE(b.start_time) = :d';
            $params['d'] = $filters['date'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(b.booking_code LIKE :q1 OR v.plate_normalized LIKE :q2 OR u.full_name LIKE :q3 OR u.phone LIKE :q4)';
            $like = '%' . $filters['q'] . '%';
            $plateLike = '%' . normalize_plate((string) $filters['q']) . '%';
            $params += ['q1' => $like, 'q2' => $plateLike, 'q3' => $like, 'q4' => $like];
        }
        return Database::fetchAll(
            self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY b.start_time DESC LIMIT ' . (int) $limit,
            $params
        );
    }

    public static function payments(int $bookingId): array
    {
        return Database::fetchAll('SELECT * FROM payments WHERE booking_id = :b ORDER BY created_at, id', ['b' => $bookingId]);
    }

    /** Which statuses still hold the slot (for overlap checks). */
    public static function isBlocking(array $b): bool
    {
        if (in_array($b['status'], ['confirmed', 'active'], true)) {
            return true;
        }
        return $b['status'] === 'pending' && $b['hold_expires_at'] && dt($b['hold_expires_at']) > now();
    }

    /** Short human explanation of a booking status for customers. */
    public static function statusHelp(array $b): string
    {
        switch ($b['status']) {
            case 'pending':
                return 'Waiting for payment. The slot is held until ' . fmt_time($b['hold_expires_at']) . '.';
            case 'confirmed':
                return 'Paid and reserved. Show your QR code or Booking ID at the entrance.';
            case 'active':
                return 'You are checked in. Please check out by ' . fmt_time($b['end_time']) . ' to avoid overstay charges.';
            case 'completed':
                return 'Parking completed. Thank you for using Wanna Park.';
            case 'cancelled':
                return 'This booking was cancelled.';
            case 'expired':
                return 'The payment window passed, so the slot was released.';
            case 'no_show':
                return 'You did not arrive within the grace period, so the slot was released.';
        }
        return '';
    }
}
