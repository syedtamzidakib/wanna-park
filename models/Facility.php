<?php
declare(strict_types=1);

final class Facility
{
    public const TYPES = ['shopping_complex', 'hospital', 'hotel', 'office', 'restaurant', 'university', 'airport', 'event_venue', 'private'];
    public const AMENITIES = ['cctv', 'security_guard', 'covered', 'ev_charging', 'wheelchair_access', 'washroom', 'lift', 'car_wash', 'valet', 'open_24h'];

    /** Headline hourly prices for cards: a standard car space, and a motorcycle space. */
    public const RATE_COLUMNS = "COALESCE(
                       (SELECT r1.hourly_rate FROM facility_rates r1 WHERE r1.facility_id = f.id AND r1.slot_type = 'normal'),
                       (SELECT MIN(r2.hourly_rate) FROM facility_rates r2 WHERE r2.facility_id = f.id AND r2.slot_type NOT IN ('motorcycle','staff','emergency'))) AS car_rate,
                    (SELECT r3.hourly_rate FROM facility_rates r3 WHERE r3.facility_id = f.id AND r3.slot_type = 'motorcycle') AS bike_rate";

    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT f.*, p.business_name, p.user_id AS partner_user_id, p.status AS partner_status
               FROM parking_facilities f JOIN parking_partners p ON p.id = f.partner_id
              WHERE f.id = :id',
            ['id' => $id]
        );
    }

    /** A facility visible to the public (approved and partner approved). */
    public static function findPublic(int $id): ?array
    {
        $f = self::find($id);
        return ($f && $f['status'] === 'approved' && $f['partner_status'] === 'approved') ? $f : null;
    }

    /** Facility owned by the given partner — prevents partners touching others' data. */
    public static function findOwned(int $id, int $partnerId): ?array
    {
        $f = self::find($id);
        return ($f && (int) $f['partner_id'] === $partnerId) ? $f : null;
    }

    public static function forPartner(int $partnerId): array
    {
        $rows = Database::fetchAll('SELECT * FROM parking_facilities WHERE partner_id = :p ORDER BY created_at', ['p' => $partnerId]);
        foreach ($rows as &$r) {
            $r['stats'] = self::stats((int) $r['id']);
        }
        return $rows;
    }

    public static function amenities(int $facilityId): array
    {
        return Database::column('SELECT amenity FROM facility_amenities WHERE facility_id = :f ORDER BY amenity', ['f' => $facilityId]);
    }

    public static function setAmenities(int $facilityId, array $amenities): void
    {
        Database::query('DELETE FROM facility_amenities WHERE facility_id = :f', ['f' => $facilityId]);
        foreach (array_unique(array_intersect($amenities, self::AMENITIES)) as $a) {
            Database::insert('facility_amenities', ['facility_id' => $facilityId, 'amenity' => $a]);
        }
    }

    /** slot_type => hourly_rate */
    public static function rates(int $facilityId): array
    {
        $out = [];
        foreach (Database::fetchAll('SELECT slot_type, hourly_rate FROM facility_rates WHERE facility_id = :f', ['f' => $facilityId]) as $r) {
            $out[$r['slot_type']] = (float) $r['hourly_rate'];
        }
        return $out;
    }

    public static function setRate(int $facilityId, string $type, float $rate): void
    {
        Database::query(
            'INSERT INTO facility_rates (facility_id, slot_type, hourly_rate) VALUES (:f, :t, :r)
             ON DUPLICATE KEY UPDATE hourly_rate = VALUES(hourly_rate)',
            ['f' => $facilityId, 't' => $type, 'r' => $rate]
        );
    }

    public static function rating(int $facilityId): array
    {
        $r = Database::fetch('SELECT COUNT(*) AS n, AVG(rating) AS avg FROM reviews WHERE facility_id = :f', ['f' => $facilityId]);
        return ['count' => (int) $r['n'], 'avg' => $r['avg'] !== null ? round((float) $r['avg'], 1) : null];
    }

    /**
     * Live capacity numbers — all calculated from slots, sensors and bookings:
     *   total        all physical spaces (excluding permanently disabled)
     *   reservable   spaces bookable through Wanna Park (active & reservable)
     *   occupied     spaces where a vehicle is physically present (sensor/check-in)
     *   reserved_now reservable spaces held by a booking right now
     *   available    reservable spaces that are free right now (not booked, not occupied)
     *   free_physical total active spaces with no car (walk-in view)
     */
    public static function stats(int $facilityId): array
    {
        $now = now_sql();
        $row = Database::fetch(
            "SELECT
                SUM(s.status <> 'disabled')                                              AS total,
                SUM(s.status = 'active' AND s.is_reservable = 1)                         AS reservable,
                SUM(s.status <> 'disabled' AND s.occupancy_state = 'occupied')           AS occupied,
                SUM(s.status = 'maintenance')                                            AS maintenance,
                SUM(s.status = 'active' AND s.is_reservable = 1 AND bk.slot_id IS NOT NULL) AS reserved_now,
                SUM(s.status = 'active' AND s.is_reservable = 1 AND bk.slot_id IS NULL AND s.occupancy_state <> 'occupied') AS available,
                SUM(s.status = 'active' AND s.occupancy_state <> 'occupied')             AS free_physical
             FROM parking_slots s
             LEFT JOIN (
                SELECT DISTINCT b.slot_id FROM bookings b
                 WHERE b.facility_id = :f1
                   AND b.start_time <= :n1
                   AND (b.status = 'active' OR (b.status = 'confirmed' AND b.end_time > :n2)
                        OR (b.status = 'pending' AND b.end_time > :n3 AND b.hold_expires_at > :n4))
             ) bk ON bk.slot_id = s.id
             WHERE s.facility_id = :f2",
            ['f1' => $facilityId, 'f2' => $facilityId, 'n1' => $now, 'n2' => $now, 'n3' => $now, 'n4' => $now]
        );
        $total = (int) ($row['total'] ?? 0);
        $occupied = (int) ($row['occupied'] ?? 0);
        return [
            'total'          => $total,
            'reservable'     => (int) ($row['reservable'] ?? 0),
            'occupied'       => $occupied,
            'maintenance'    => (int) ($row['maintenance'] ?? 0),
            'reserved_now'   => (int) ($row['reserved_now'] ?? 0),
            'available'      => (int) ($row['available'] ?? 0),
            'free_physical'  => (int) ($row['free_physical'] ?? 0),
            'occupancy_pct'  => $total > 0 ? (int) round($occupied / $total * 100) : 0,
        ];
    }

    /** Is the facility open for the whole [start, end) window? */
    public static function isOpenFor(array $f, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        if ((int) $f['is_24h'] === 1) {
            return true;
        }
        $open = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $start->format('Y-m-d') . ' ' . $f['opening_time']);
        $close = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $start->format('Y-m-d') . ' ' . $f['closing_time']);
        if ($f['closing_time'] === '00:00:00' || $f['closing_time'] <= $f['opening_time']) {
            $close = $close->modify('+1 day');
        }
        return $start >= $open && $end <= $close;
    }

    public static function hoursLabel(array $f): string
    {
        if ((int) $f['is_24h'] === 1) {
            return 'Open 24 hours';
        }
        return fmt_time('2000-01-01 ' . $f['opening_time']) . ' – ' . fmt_time('2000-01-01 ' . $f['closing_time']);
    }

    /**
     * Public search: approved facilities with live availability and lowest price.
     * Filters: q (name/area/address), area, type, slot_type, sort, lat/lng for distance,
     * window [start, end] (+ vehicle) to get and sort by availability for that time instead of right now.
     */
    public static function search(array $filters = []): array
    {
        $where = ["f.status = 'approved'", "p.status = 'approved'"];
        $params = [];
        if (!empty($filters['q'])) {
            $where[] = '(f.name LIKE :q1 OR f.area LIKE :q2 OR f.address LIKE :q3)';
            $like = '%' . $filters['q'] . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        if (!empty($filters['area'])) {
            $where[] = 'f.area = :area';
            $params['area'] = $filters['area'];
        }
        if (!empty($filters['type']) && in_array($filters['type'], self::TYPES, true)) {
            $where[] = 'f.facility_type = :type';
            $params['type'] = $filters['type'];
        }
        if (!empty($filters['slot_type'])) {
            $where[] = "EXISTS (SELECT 1 FROM parking_slots s2 WHERE s2.facility_id = f.id AND s2.slot_type = :st AND s2.status = 'active' AND s2.is_reservable = 1)";
            $params['st'] = $filters['slot_type'];
        }
        if (!empty($filters['open24'])) {
            $where[] = 'f.is_24h = 1';
        }
        $rows = Database::fetchAll(
            'SELECT f.*, p.business_name,
                    ' . self::RATE_COLUMNS . ',
                    (SELECT AVG(rv.rating) FROM reviews rv WHERE rv.facility_id = f.id) AS avg_rating,
                    (SELECT COUNT(*) FROM reviews rv2 WHERE rv2.facility_id = f.id) AS review_count
               FROM parking_facilities f
               JOIN parking_partners p ON p.id = f.partner_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY f.name',
            $params
        );
        $lat = isset($filters['lat']) && is_numeric($filters['lat']) ? (float) $filters['lat'] : null;
        $lng = isset($filters['lng']) && is_numeric($filters['lng']) ? (float) $filters['lng'] : null;
        foreach ($rows as &$r) {
            $r['stats'] = self::stats((int) $r['id']);
            $r['distance_km'] = ($lat !== null && $lng !== null && $r['latitude'] !== null)
                ? round(distance_km($lat, $lng, (float) $r['latitude'], (float) $r['longitude']), 1) : null;
            $r['is_open_now'] = self::isOpenNow($r);
            $r['window'] = ['open' => $r['is_open_now'], 'free' => $r['stats']['available']];
            if (!empty($filters['window'])) {
                [$from, $to] = $filters['window'];
                $open = self::isOpenFor($r, $from, $to);
                $r['window'] = ['open' => $open, 'free' => $open
                    ? AvailabilityService::freeCount((int) $r['id'], $from, $to, $filters['vehicle'] ?? null, (string) ($filters['slot_type'] ?? '')) : 0];
            }
        }
        unset($r);
        $sort = $filters['sort'] ?? '';
        $rate = ($filters['slot_type'] ?? '') === 'motorcycle' ? 'bike_rate' : 'car_rate';
        usort($rows, static function ($a, $b) use ($sort, $rate) {
            switch ($sort) {
                case 'price':
                    return ($a[$rate] ?? 9e9) <=> ($b[$rate] ?? 9e9);
                case 'availability':
                    return $b['window']['free'] <=> $a['window']['free'];
                case 'rating':
                    return ($b['avg_rating'] ?? 0) <=> ($a['avg_rating'] ?? 0);
                case 'distance':
                    return ($a['distance_km'] ?? 9e9) <=> ($b['distance_km'] ?? 9e9);
                default:
                    // Recommended: open, then most available
                    return [$b['window']['open'], $b['window']['free']] <=> [$a['window']['open'], $a['window']['free']];
            }
        });
        return $rows;
    }

    public static function isOpenNow(array $f): bool
    {
        $n = now();
        return self::isOpenFor($f, $n, $n->modify('+1 minute'));
    }

    public static function areas(): array
    {
        return Database::column("SELECT DISTINCT area FROM parking_facilities WHERE status = 'approved' ORDER BY area");
    }
}
