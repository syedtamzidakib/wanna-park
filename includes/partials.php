<?php
/** Small reusable view fragments. */
declare(strict_types=1);

/** Facility photo, or an illustrated parking-lot placeholder (no stock images). */
function facility_thumb(array $f): string
{
    if (!empty($f['image_path']) && is_file(WP_ROOT . '/' . $f['image_path'])) {
        return '<div class="facility-thumb"><img src="' . e(url($f['image_path'])) . '" alt="' . e($f['name']) . '" loading="lazy"></div>';
    }
    $palette = ['#e5484d', '#f0a020', '#2f6fe4', '#d7d7dd', '#00b86b', '#7a5af8', '#ffffff', '#8e8e96'];
    $seed = (int) ($f['id'] ?? 1);
    $cars = '';
    for ($i = 0; $i < 8; $i++) {
        if ((($seed * 7 + $i * 3) % 5) === 0) {
            continue;
        }
        $left = 4.5 + ($i % 4) * 23;
        $top = $i < 4 ? 22 : 62;
        $color = $palette[($seed + $i * 5) % count($palette)];
        $cars .= '<span class="car" style="left:' . $left . '%;top:' . $top . '%;background:' . $color . '"></span>';
    }
    $kind = isset($f['facility_type']) ? facility_type_label($f['facility_type']) : '';
    return '<div class="facility-thumb"><div class="lot-art" aria-hidden="true"><span class="lane"></span>' . $cars . '' . logo_mark('p')
        . ($kind ? '<span class="kind">' . e($kind) . '</span>' : '') . '</div></div>';
}

function availability_label(array $stats, bool $open = true): string
{
    if (!$open) {
        return '<span class="avail closed"><i></i>Closed now</span>';
    }
    $a = (int) $stats['available'];
    $cls = $a === 0 ? 'full' : ($a <= 3 ? 'low' : '');
    $text = $a === 0 ? 'Full right now' : $a . ' space' . ($a === 1 ? '' : 's') . ' free now';
    return '<span class="avail ' . $cls . '"><i></i>' . e($text) . '</span>';
}

/** Availability for the time the driver asked for (search results). */
function window_label(array $w): string
{
    if (!$w['open']) {
        return '<span class="avail closed"><i></i>Closed at this time</span>';
    }
    $n = (int) $w['free'];
    $cls = $n === 0 ? 'full' : ($n <= 3 ? 'low' : '');
    return '<span class="avail ' . $cls . '"><i></i>' . ($n === 0 ? 'Full at this time' : $n . ' free at this time') . '</span>';
}

/** "Car ৳50/h · Motorcycle ৳20/h" — needs Facility::RATE_COLUMNS in the query. */
function price_label(array $f): string
{
    $out = '';
    foreach (['car_rate' => ['car', 'Car'], 'bike_rate' => ['bike', 'Motorcycle']] as $key => [$ic, $name]) {
        if (($f[$key] ?? null) !== null) {
            $out .= '<span class="price" title="' . $name . '">' . icon($ic, 16) . '<span class="sr-only">' . $name . ' </span>' . e(money($f[$key])) . '<small>/h</small></span>';
        }
    }
    return '<span class="prices">' . $out . '</span>';
}

/** Light/dark switch. app.js wires it up; the CSS shows the icon for the mode you would switch to. */
function theme_toggle(): string
{
    return '<button class="theme-toggle" type="button" data-theme-toggle aria-label="Switch between light and dark mode" title="Light / dark mode">'
        . icon('moon', 20, 'to-dark') . icon('sun', 20, 'to-light') . '</button>';
}

function stars(?float $rating, int $size = 14): string
{
    $out = '<span class="stars" aria-label="' . e((string) ($rating ?? 0)) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= icon('star', $size, ($rating !== null && $i <= round($rating)) ? '' : 'off');
    }
    return $out . '</span>';
}

function capacity_meter(array $s): string
{
    $t = max(1, (int) $s['total']);
    $occ = (int) $s['occupied'];
    $res = max(0, (int) $s['reserved_now'] - 0);
    $free = max(0, $t - $occ - $res);
    $pct = static fn ($n) => round($n / $t * 100, 2);
    return '<div class="meter" title="Occupied ' . $occ . ' · Reserved ' . $res . ' · Free ' . $free . '">'
        . '<span class="m-occ" style="width:' . $pct($occ) . '%"></span>'
        . '<span class="m-res" style="width:' . $pct(min($res, $t - $occ)) . '%"></span>'
        . '<span class="m-free" style="width:' . $pct($free) . '%"></span></div>';
}

function vehicle_icon(string $type): string
{
    return icon($type === 'motorcycle' ? 'bike' : 'car', 22);
}

function empty_state(string $iconName, string $title, string $text, string $actionHtml = ''): string
{
    return '<div class="empty"><div class="empty-icon">' . icon($iconName, 24) . '</div><h3>' . e($title) . '</h3><p>' . e($text) . '</p>' . $actionHtml . '</div>';
}

function slot_type_icon(string $type): string
{
    return ['ev' => 'zap', 'accessible' => 'accessible', 'motorcycle' => 'bike', 'vip' => 'star', 'family' => 'users', 'staff' => 'key', 'emergency' => 'hospital'][$type] ?? 'car';
}

function facility_type_icon(string $type): string
{
    return ['shopping_complex' => 'store', 'hospital' => 'hospital', 'hotel' => 'hotel', 'office' => 'briefcase', 'restaurant' => 'utensils',
        'university' => 'graduation', 'airport' => 'plane', 'event_venue' => 'party', 'private' => 'parking'][$type] ?? 'building';
}

/** One booking in a list (customer views). */
function booking_row(array $b): string
{
    $s = dt($b['start_time']);
    $href = url('customer/booking.php', ['code' => $b['booking_code']]);
    $extra = '';
    if ($b['status'] === 'pending') {
        $extra = ' <a class="btn btn-brand btn-sm" href="' . e(url('customer/pay.php', ['code' => $b['booking_code']])) . '">Pay now</a>';
    } elseif ($b['payment_status'] === 'overstay_due') {
        $extra = ' <span class="badge badge-red">Overstay due</span>';
    }
    return '<div class="booking-row">'
        . '<div class="booking-date"><span>' . e($s->format('M')) . '</span><strong>' . e($s->format('j')) . '</strong><span>' . e($s->format('D')) . '</span></div>'
        . '<div class="grow"><a class="cell-main" href="' . e($href) . '">' . e($b['facility_name']) . ' · ' . e($b['slot_code']) . '</a>'
        . '<div class="cell-sub">' . e(fmt_time($b['start_time'])) . ' – ' . e(fmt_time($b['end_time'])) . ' · <span class="mono">' . e($b['booking_code']) . '</span></div>'
        . '<div class="mt-1"><span class="plate plate-sm">' . e($b['registration_number']) . '</span></div></div>'
        . '<div class="text-right booking-state"><div>' . status_badge($b['status']) . '</div><div class="small muted mt-1">' . e(money($b['total_amount'])) . '</div></div>'
        . '<div class="row booking-go">' . $extra . '<a class="btn btn-ghost btn-icon" href="' . e($href) . '" aria-label="Open booking">' . icon('chevron-right', 18) . '</a></div>'
        . '</div>';
}

/** Stat tile. */
function stat_tile(string $iconName, string $labelText, string $value, string $foot = '', bool $accent = false): string
{
    return '<div class="stat' . ($accent ? ' stat-accent' : '') . '"><div class="stat-label">' . icon($iconName, 16) . ' ' . e($labelText) . '</div>'
        . '<div class="stat-value">' . $value . '</div>' . ($foot !== '' ? '<div class="stat-foot">' . $foot . '</div>' : '') . '</div>';
}

/** Online demo: the shared demo logins must keep working for the next visitor. */
function is_protected_demo_account(array $user): bool
{
    return config('public_demo') && substr((string) $user['email'], -15) === '@wannapark.test';
}

function public_demo_notice(): string
{
    return config('public_demo')
        ? '<div class="demo-bar"><strong>Public demo.</strong> Everyone shares this data and it is reset regularly. Please don\'t enter real personal details or passwords.</div>'
        : '';
}
