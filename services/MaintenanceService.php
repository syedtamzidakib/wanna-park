<?php
/**
 * Moves bookings through their lifecycle automatically. Runs at most once a
 * minute on normal page loads (no cron job needed on XAMPP); can also be run
 * from the terminal: php tools/maintenance.php
 *
 *   pending  + payment hold passed              → expired
 *   confirmed + start + grace passed, no arrival → no_show (customer's no-show count +1)
 *   active   + end time passed                   → overstay notification (once)
 *   confirmed starting within 60 min             → reminder notification (once)
 */
declare(strict_types=1);

final class MaintenanceService
{
    public static function runIfDue(): void
    {
        $now = now_sql();
        $threshold = now()->modify('-60 seconds')->format('Y-m-d H:i:s');
        // Atomic "claim": only one request per minute wins the update.
        $claimed = Database::query(
            "UPDATE settings SET setting_value = :now WHERE setting_key = 'maintenance_last_run' AND setting_value < :th",
            ['now' => $now, 'th' => $threshold]
        )->rowCount();
        if ($claimed === 0) {
            $exists = Database::value("SELECT COUNT(*) FROM settings WHERE setting_key = 'maintenance_last_run'");
            if ($exists) {
                return;
            }
            Database::query("INSERT IGNORE INTO settings (setting_key, setting_value, label) VALUES ('maintenance_last_run', :now, 'Maintenance last run')", ['now' => $now]);
        }
        self::run();
    }

    public static function run(): array
    {
        $now = now();
        $nowSql = $now->format('Y-m-d H:i:s');
        $report = ['expired' => 0, 'no_show' => 0, 'overstay_alerts' => 0, 'reminders' => 0];

        // 1) Unpaid holds expire.
        foreach (Database::fetchAll("SELECT id, user_id, booking_code FROM bookings WHERE status = 'pending' AND hold_expires_at <= :n", ['n' => $nowSql]) as $b) {
            $n = Database::query("UPDATE bookings SET status = 'expired', hold_expires_at = NULL WHERE id = :id AND status = 'pending'", ['id' => (int) $b['id']])->rowCount();
            if ($n) {
                $report['expired']++;
                NotificationService::send((int) $b['user_id'], 'booking_expired', 'Booking expired', "{$b['booking_code']} was not paid in time, so the slot was released.", 'customer/booking.php?code=' . $b['booking_code']);
            }
        }

        // 2) No-shows after the grace period.
        $grace = Setting::int('grace_period_minutes');
        $cutoff = $now->modify("-{$grace} minutes")->format('Y-m-d H:i:s');
        foreach (Database::fetchAll("SELECT id, user_id, facility_id, booking_code FROM bookings WHERE status = 'confirmed' AND start_time <= :c", ['c' => $cutoff]) as $b) {
            $n = Database::query("UPDATE bookings SET status = 'no_show' WHERE id = :id AND status = 'confirmed'", ['id' => (int) $b['id']])->rowCount();
            if ($n) {
                $report['no_show']++;
                Database::query('UPDATE users SET no_show_count = no_show_count + 1 WHERE id = :u', ['u' => (int) $b['user_id']]);
                NotificationService::send((int) $b['user_id'], 'no_show', 'Marked as no-show', "You did not arrive for {$b['booking_code']} within the {$grace}-minute grace period. The slot was released and no refund applies.", 'customer/booking.php?code=' . $b['booking_code']);
                ActivityLog::record('booking.no_show', 'booking', (int) $b['id'], null, null);
            }
        }

        // 3) Overstay alerts (once per booking).
        foreach (Database::fetchAll("SELECT id, user_id, facility_id, booking_code FROM bookings WHERE status = 'active' AND end_time < :n AND overstay_notified = 0", ['n' => $nowSql]) as $b) {
            Database::query('UPDATE bookings SET overstay_notified = 1 WHERE id = :id', ['id' => (int) $b['id']]);
            $report['overstay_alerts']++;
            NotificationService::send((int) $b['user_id'], 'overstay', 'Your parking time is over', "{$b['booking_code']} has ended. Overstay charges apply after " . Setting::int('overstay_buffer_minutes') . ' minutes — extend the booking or check out.', 'customer/booking.php?code=' . $b['booking_code']);
            NotificationService::toFacilityOwner((int) $b['facility_id'], 'overstay', 'Overstay detected', "{$b['booking_code']} is past its end time and not checked out.", 'partner/occupancy.php?facility=' . $b['facility_id']);
        }

        // 4) Arrival reminders.
        $soon = $now->modify('+60 minutes')->format('Y-m-d H:i:s');
        foreach (Database::fetchAll("SELECT b.id, b.user_id, b.booking_code, b.start_time, s.slot_code, f.name FROM bookings b JOIN parking_slots s ON s.id = b.slot_id JOIN parking_facilities f ON f.id = b.facility_id WHERE b.status = 'confirmed' AND b.reminder_sent = 0 AND b.start_time > :n AND b.start_time <= :soon", ['n' => $nowSql, 'soon' => $soon]) as $b) {
            Database::query('UPDATE bookings SET reminder_sent = 1 WHERE id = :id', ['id' => (int) $b['id']]);
            $report['reminders']++;
            NotificationService::send((int) $b['user_id'], 'reminder', 'Parking starts soon', "{$b['name']} · slot {$b['slot_code']} at " . fmt_time($b['start_time']) . '. Have your QR code ready.', 'customer/booking.php?code=' . $b['booking_code']);
        }

        // 5) Demo only: keep the SIMULATED sensor network alive (heartbeats + gentle drift).
        if (Setting::int('simulator_autorun') === 1) {
            $report['simulated_facilities'] = self::runSimulatorIfDue($now);
        }

        // 6) Housekeeping: keep 7 days of sensor readings, 1 day of login attempts.
        Database::query('DELETE FROM sensor_readings WHERE received_at < :c', ['c' => $now->modify('-7 days')->format('Y-m-d H:i:s')]);
        Database::query('DELETE FROM login_attempts WHERE attempted_at < :c', ['c' => $now->modify('-1 day')->format('Y-m-d H:i:s')]);

        return $report;
    }

    /** Tick every approved car park's simulated sensors at most every 5 minutes. */
    private static function runSimulatorIfDue(DateTimeImmutable $now): int
    {
        $last = (string) Database::value("SELECT setting_value FROM settings WHERE setting_key = 'simulator_last_run'");
        if ($last === '') {
            Database::query("INSERT IGNORE INTO settings (setting_key, setting_value, label) VALUES ('simulator_last_run', '2000-01-01 00:00:00', 'Simulator last run')");
            $last = '2000-01-01 00:00:00';
        }
        $claimed = Database::query(
            "UPDATE settings SET setting_value = :now WHERE setting_key = 'simulator_last_run' AND setting_value = :last AND setting_value < :th",
            ['now' => $now->format('Y-m-d H:i:s'), 'last' => $last, 'th' => $now->modify('-5 minutes')->format('Y-m-d H:i:s')]
        )->rowCount();
        if (!$claimed) {
            return 0;
        }
        $n = 0;
        foreach (Database::column("SELECT id FROM parking_facilities WHERE status = 'approved'") as $fid) {
            try {
                SensorSimulator::tick((int) $fid);
                $n++;
            } catch (Throwable $e) {
                error_log('Simulator tick failed for facility ' . $fid . ': ' . $e->getMessage());
            }
        }
        return $n;
    }
}
