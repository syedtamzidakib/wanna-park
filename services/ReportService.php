<?php
/**
 * Statistics for dashboards and reports. Every number is calculated from the
 * database at request time — nothing is hard-coded.
 * Pass $facilityIds = null for platform-wide figures (admin).
 */
declare(strict_types=1);

final class ReportService
{
    private static function scope(?array $facilityIds, string $col = 'b.facility_id'): string
    {
        if ($facilityIds === null) {
            return '1=1';
        }
        $ids = array_map('intval', $facilityIds);
        return $col . ' IN (' . implode(',', $ids ?: [0]) . ')';
    }

    /** Net revenue (successful charges minus refunds) between two dates. */
    public static function revenue(?array $facilityIds, string $from, string $to): float
    {
        return (float) Database::value(
            "SELECT COALESCE(SUM(CASE WHEN p.purpose = 'refund' THEN -p.amount ELSE p.amount END), 0)
               FROM payments p JOIN bookings b ON b.id = p.booking_id
              WHERE p.status = 'success' AND p.paid_at >= :f AND p.paid_at < :t AND " . self::scope($facilityIds),
            ['f' => $from, 't' => $to]
        );
    }

    public static function revenueToday(?array $facilityIds): float
    {
        $d = now()->format('Y-m-d');
        return self::revenue($facilityIds, "$d 00:00:00", now()->modify('+1 day')->format('Y-m-d') . ' 00:00:00');
    }

    public static function revenueThisMonth(?array $facilityIds): float
    {
        return self::revenue($facilityIds, now()->format('Y-m-01') . ' 00:00:00', now()->modify('first day of next month')->format('Y-m-d') . ' 00:00:00');
    }

    /** Daily net revenue for the last $days days → ['Y-m-d' => amount]. */
    public static function revenueSeries(?array $facilityIds, int $days = 14): array
    {
        $from = now()->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $rows = Database::fetchAll(
            "SELECT DATE(p.paid_at) AS d, SUM(CASE WHEN p.purpose = 'refund' THEN -p.amount ELSE p.amount END) AS total
               FROM payments p JOIN bookings b ON b.id = p.booking_id
              WHERE p.status = 'success' AND p.paid_at >= :f AND " . self::scope($facilityIds) . '
              GROUP BY DATE(p.paid_at)',
            ['f' => "$from 00:00:00"]
        );
        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $series[now()->modify("-{$i} days")->format('Y-m-d')] = 0.0;
        }
        foreach ($rows as $r) {
            if (isset($series[$r['d']])) {
                $series[$r['d']] = (float) $r['total'];
            }
        }
        return $series;
    }

    public static function statusCounts(?array $facilityIds, ?string $from = null): array
    {
        $params = [];
        $cond = self::scope($facilityIds);
        if ($from) {
            $cond .= ' AND b.start_time >= :f';
            $params['f'] = $from;
        }
        $out = array_fill_keys(Booking::STATUSES, 0);
        foreach (Database::fetchAll("SELECT b.status, COUNT(*) AS n FROM bookings b WHERE {$cond} GROUP BY b.status", $params) as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }

    /** Bookings by hour of day (last 30 days) — shows peak demand. */
    public static function peakHours(?array $facilityIds): array
    {
        $hours = array_fill(0, 24, 0);
        $rows = Database::fetchAll(
            "SELECT HOUR(b.start_time) AS h, COUNT(*) AS n FROM bookings b
              WHERE b.status IN ('confirmed','active','completed','no_show') AND b.start_time >= :f AND " . self::scope($facilityIds) . '
              GROUP BY HOUR(b.start_time)',
            ['f' => now()->modify('-30 days')->format('Y-m-d H:i:s')]
        );
        foreach ($rows as $r) {
            $hours[(int) $r['h']] = (int) $r['n'];
        }
        return $hours;
    }

    /** Per-facility performance (last 30 days). */
    public static function facilityPerformance(?array $facilityIds): array
    {
        $from = now()->modify('-30 days')->format('Y-m-d H:i:s');
        $rows = Database::fetchAll(
            "SELECT f.id, f.name, f.area,
                    (SELECT COUNT(*) FROM bookings b WHERE b.facility_id = f.id AND b.start_time >= :f1 AND b.status IN ('confirmed','active','completed')) AS bookings,
                    (SELECT COUNT(*) FROM bookings b WHERE b.facility_id = f.id AND b.start_time >= :f2 AND b.status = 'no_show') AS no_shows,
                    (SELECT COALESCE(SUM(CASE WHEN p.purpose = 'refund' THEN -p.amount ELSE p.amount END),0)
                       FROM payments p JOIN bookings b ON b.id = p.booking_id
                      WHERE b.facility_id = f.id AND p.status = 'success' AND p.paid_at >= :f3) AS revenue,
                    (SELECT AVG(r.rating) FROM reviews r WHERE r.facility_id = f.id) AS rating
               FROM parking_facilities f
              WHERE f.status = 'approved' AND " . self::scope($facilityIds, 'f.id') . '
              ORDER BY revenue DESC',
            ['f1' => $from, 'f2' => $from, 'f3' => $from]
        );
        foreach ($rows as &$r) {
            $r['stats'] = Facility::stats((int) $r['id']);
            $r['split'] = PricingService::split((float) $r['revenue']);
        }
        return $rows;
    }

    public static function averageDurationMinutes(?array $facilityIds): int
    {
        return (int) Database::value(
            "SELECT COALESCE(AVG(b.actual_minutes),0) FROM bookings b WHERE b.status = 'completed' AND b.actual_minutes IS NOT NULL AND " . self::scope($facilityIds)
        );
    }

    /** Export rows as CSV download (used by partner/admin reports). */
    public static function streamCsv(string $filename, array $header, array $rows): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ৳ correctly
        fputcsv($out, $header);
        foreach ($rows as $row) {
            // Neutralise spreadsheet formula injection.
            fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $row));
        }
        fclose($out);
        exit;
    }
}
