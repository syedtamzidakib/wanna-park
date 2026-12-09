<?php
/**
 * All money calculations in one place. Prices always come from the database
 * (facility_rates) — never from the browser.
 */
declare(strict_types=1);

final class PricingService
{
    /** Hourly rate for a slot (from its facility's rate card). */
    public static function rateForSlot(array $slot): float
    {
        $rate = Database::value(
            'SELECT hourly_rate FROM facility_rates WHERE facility_id = :f AND slot_type = :t',
            ['f' => (int) $slot['facility_id'], 't' => $slot['slot_type']]
        );
        if ($rate === null) {
            $rate = Database::value("SELECT hourly_rate FROM facility_rates WHERE facility_id = :f AND slot_type = 'normal'", ['f' => (int) $slot['facility_id']]);
        }
        if ($rate === null) {
            throw new DomainException('This car park has not set a price for this slot type yet.');
        }
        return (float) $rate;
    }

    /** Minutes that will be billed: rounded up to the billing block, at least the minimum. */
    public static function billableMinutes(int $minutes): int
    {
        $block = max(1, Setting::int('billing_block_minutes'));
        $billed = (int) (ceil($minutes / $block) * $block);
        return max($billed, Setting::int('min_booking_minutes'));
    }

    public static function amountFor(float $hourlyRate, int $billedMinutes): float
    {
        return round($hourlyRate * $billedMinutes / 60);
    }

    public static function minutesBetween(DateTimeImmutable $a, DateTimeImmutable $b): int
    {
        return (int) floor(($b->getTimestamp() - $a->getTimestamp()) / 60);
    }

    /** Full quote for a stay. */
    public static function quote(float $hourlyRate, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $minutes = self::minutesBetween($start, $end);
        $billed = self::billableMinutes($minutes);
        return [
            'hourly_rate'    => $hourlyRate,
            'minutes'        => $minutes,
            'billed_minutes' => $billed,
            'amount'         => self::amountFor($hourlyRate, $billed),
        ];
    }

    /**
     * Overstay: free buffer, then (hourly × multiplier) per started billing block,
     * counted from the booked end time.
     */
    public static function overstay(float $hourlyRate, DateTimeImmutable $end, DateTimeImmutable $checkout): array
    {
        $over = max(0, self::minutesBetween($end, $checkout));
        if ($over <= Setting::int('overstay_buffer_minutes')) {
            return ['minutes' => $over, 'billed_minutes' => 0, 'amount' => 0.0];
        }
        $block = max(1, Setting::int('billing_block_minutes'));
        $billed = (int) (ceil($over / $block) * $block);
        $amount = round($hourlyRate * Setting::float('overstay_rate_multiplier') * $billed / 60);
        return ['minutes' => $over, 'billed_minutes' => $billed, 'amount' => (float) $amount];
    }

    /** Refund % if the customer cancels at $at. */
    public static function cancellationRefundPercent(array $booking, DateTimeImmutable $at): float
    {
        $start = dt($booking['start_time']);
        if ($at >= $start) {
            return 0.0;
        }
        $hoursBefore = ($start->getTimestamp() - $at->getTimestamp()) / 3600;
        return $hoursBefore >= Setting::float('free_cancel_hours') ? 100.0 : Setting::float('late_cancel_refund_percent');
    }

    /** Platform commission and partner share of an amount. */
    public static function split(float $amount): array
    {
        $commission = round($amount * Setting::float('platform_commission_percent') / 100, 2);
        return ['platform' => $commission, 'partner' => round($amount - $commission, 2)];
    }
}
