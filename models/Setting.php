<?php
/** Platform policy settings (Admin → Settings). Values are cached per request. */
declare(strict_types=1);

final class Setting
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'grace_period_minutes'          => ['15',  'Grace period (minutes)', 'How late a customer may arrive before the booking becomes a no-show.'],
        'early_checkin_minutes'         => ['15',  'Early check-in window (minutes)', 'How early before the start time a customer may check in.'],
        'payment_hold_minutes'          => ['10',  'Payment hold (minutes)', 'How long an unpaid booking holds the slot before it expires.'],
        'min_booking_minutes'           => ['60',  'Minimum booking length (minutes)', 'Shortest booking that can be made.'],
        'max_booking_hours'             => ['12',  'Maximum booking length (hours)', 'Longest single booking.'],
        'max_advance_days'              => ['14',  'Book ahead limit (days)', 'How many days in advance customers can book.'],
        'billing_block_minutes'         => ['30',  'Billing block (minutes)', 'Time is billed in blocks of this many minutes.'],
        'free_cancel_hours'             => ['2',   'Free cancellation until (hours before start)', 'Full refund if cancelled at least this many hours before the start.'],
        'late_cancel_refund_percent'    => ['50',  'Late cancellation refund (%)', 'Refund when cancelled less than the free-cancellation window before start.'],
        'early_departure_refund_percent' => ['0',  'Early departure refund (%)', 'Refund of unused time when a customer leaves early.'],
        'overstay_buffer_minutes'       => ['10',  'Overstay free buffer (minutes)', 'Minutes after the end time before overstay charges begin.'],
        'overstay_rate_multiplier'      => ['1.5', 'Overstay rate multiplier', 'Overstay is charged at hourly rate × this multiplier.'],
        'platform_commission_percent'   => ['15',  'Platform commission (%)', 'Share of each booking kept by Wanna Park; the rest goes to the partner.'],
        'no_show_block_threshold'       => ['3',   'No-show limit', 'Customers with this many no-shows cannot make new bookings until an admin resets them.'],
        'sensor_stale_minutes'          => ['15',  'Sensor stale after (minutes)', 'A sensor that has not reported for this long is shown as stale.'],
        'simulator_autorun'             => ['1',   'Background sensor simulation (demo)', '1 = simulated sensors report every 5 minutes on their own so the live map stays current. Set 0 when real hardware is connected.'],
        'demo_payment_failure_percent'  => ['0',   'Demo payment random failure (%)', 'Simulate random payment failures (0 = never fail unless the test card is used).'],
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::fetchAll('SELECT setting_key, setting_value FROM settings') as $row) {
                self::$cache[$row['setting_key']] = $row['setting_value'];
            }
        }
        return self::$cache;
    }

    public static function get(string $key, $default = null): string
    {
        $all = self::all();
        if (array_key_exists($key, $all)) {
            return (string) $all[$key];
        }
        return (string) ($default ?? (self::DEFAULTS[$key][0] ?? ''));
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function float(string $key): float
    {
        return (float) self::get($key);
    }

    public static function set(string $key, string $value): void
    {
        $meta = self::DEFAULTS[$key] ?? [$value, label($key), null];
        Database::query(
            'INSERT INTO settings (setting_key, setting_value, label, description) VALUES (:k, :v, :l, :d)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            ['k' => $key, 'v' => $value, 'l' => $meta[1], 'd' => $meta[2]]
        );
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
