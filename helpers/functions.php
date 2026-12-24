<?php
/**
 * Small, framework-free helper functions used everywhere.
 */
declare(strict_types=1);

function config(string $key, $default = null)
{
    return $GLOBALS['wp_config'][$key] ?? $default;
}

/** Escape output for HTML (prevents XSS). Use for EVERY user-controlled value. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Base path of the app, e.g. "/wanna-park" (no trailing slash), or "" at web root.
 * Auto-detected from the running script so the folder can be renamed freely.
 */
function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $configured = config('base_url');
    if ($configured !== null) {
        return $base = rtrim((string) $configured, '/');
    }
    if (PHP_SAPI === 'cli' || empty($_SERVER['SCRIPT_NAME']) || empty($_SERVER['SCRIPT_FILENAME'])) {
        return $base = '';
    }
    $root   = str_replace('\\', '/', (string) realpath(WP_ROOT));
    $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME']));
    $relative = (stripos($script, $root) === 0) ? substr($script, strlen($root)) : '';
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
    if ($relative !== '' && substr($scriptName, -strlen($relative)) === $relative) {
        $base = substr($scriptName, 0, -strlen($relative));
    } else {
        $base = rtrim(dirname($scriptName), '/');
    }
    return $base = rtrim($base, '/');
}

/** Build an app URL: url('customer/dashboard.php', ['tab' => 'active']) */
function url(string $path = '', array $query = []): string
{
    $u = base_url() . '/' . ltrim($path, '/');
    if ($query) {
        $u .= (strpos($u, '?') === false ? '?' : '&') . http_build_query($query);
    }
    return $u;
}

/** Absolute URL including scheme/host (used inside QR codes). */
function absolute_url(string $path = '', array $query = []): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path, $query);
}

function asset(string $path): string
{
    $file = WP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? substr((string) filemtime($file), -6) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path, array $query = []): void
{
    $target = preg_match('#^https?://#', $path) ? $path : url($path, $query);
    header('Location: ' . $target);
    exit;
}

/** Redirect back to the previous page (same-site only), falling back to $fallback. */
function redirect_back(string $fallback = ''): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallback);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_api_request(): bool
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return strpos($script, '/api/') !== false;
}

function input(string $key, $default = null)
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    if (is_array($v)) {
        return $default; // ?q[]=x — every caller expects a single value
    }
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = input($key);
    return (is_numeric($v)) ? (int) $v : $default;
}

// ---------------------------------------------------------------- flash + old input
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function remember_input(array $data): void
{
    unset($data['password'], $data['password_confirm'], $data['current_password'], $data['_csrf']);
    $_SESSION['old'] = $data;
}

function old(string $key, $default = '')
{
    return $_SESSION['old'][$key] ?? $default;
}

function clear_old(): void
{
    unset($_SESSION['old']);
}

// ---------------------------------------------------------------- formatting
function money($amount, bool $decimals = false): string
{
    $amount = (float) $amount;
    $neg = $amount < 0;
    $s = number_format(abs($amount), ($decimals || floor($amount) != $amount) ? 2 : 0);
    return ($neg ? '−' : '') . config('currency') . $s;
}

function now(): DateTimeImmutable
{
    return new DateTimeImmutable('now');
}

function now_sql(): string
{
    return now()->format('Y-m-d H:i:s');
}

function dt($value): ?DateTimeImmutable
{
    if ($value instanceof DateTimeImmutable) {
        return $value;
    }
    if (!$value) {
        return null;
    }
    try {
        return new DateTimeImmutable((string) $value);
    } catch (Exception $e) {
        return null;
    }
}

/** Round a time up to the next quarter hour (10:07 → 10:15). */
function round_up_quarter(DateTimeImmutable $t): DateTimeImmutable
{
    $ts = (int) (ceil($t->getTimestamp() / 900) * 900);
    return $t->setTimestamp($ts);
}

function fmt_date($value, string $format = 'D, j M Y'): string
{
    $d = dt($value);
    return $d ? $d->format($format) : '—';
}

function fmt_time($value): string
{
    $d = dt($value);
    return $d ? $d->format('g:i A') : '—';
}

function fmt_datetime($value): string
{
    $d = dt($value);
    return $d ? $d->format('j M Y, g:i A') : '—';
}

function fmt_range($start, $end): string
{
    $s = dt($start);
    $e = dt($end);
    if (!$s || !$e) {
        return '—';
    }
    if ($s->format('Y-m-d') === $e->format('Y-m-d')) {
        return $s->format('D, j M') . ' · ' . $s->format('g:i A') . ' – ' . $e->format('g:i A');
    }
    return $s->format('j M, g:i A') . ' – ' . $e->format('j M, g:i A');
}

function fmt_minutes(int $minutes): string
{
    $h = intdiv(max(0, $minutes), 60);
    $m = max(0, $minutes) % 60;
    if ($h && $m) {
        return "{$h}h {$m}m";
    }
    return $h ? "{$h}h" : "{$m}m";
}

function time_ago($value): string
{
    $d = dt($value);
    if (!$d) {
        return '—';
    }
    $diff = time() - $d->getTimestamp();
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' h ago';
    }
    if ($diff < 86400 * 7) {
        return floor($diff / 86400) . ' d ago';
    }
    return $d->format('j M Y');
}

function label(string $value): string
{
    return ucwords(str_replace(['_', '-'], ' ', $value));
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $i = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $i .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $i ?: 'U';
}

/** Coloured status pill used for bookings, payments, facilities, complaints, users. */
function status_badge(string $status): string
{
    $map = [
        'pending' => 'amber', 'confirmed' => 'blue', 'active' => 'green', 'completed' => 'ink',
        'cancelled' => 'grey', 'expired' => 'grey', 'no_show' => 'red',
        'paid' => 'green', 'unpaid' => 'amber', 'success' => 'green', 'failed' => 'red',
        'refunded' => 'grey', 'partially_refunded' => 'grey', 'overstay_due' => 'red',
        'approved' => 'green', 'rejected' => 'red', 'suspended' => 'red', 'closed' => 'grey',
        'open' => 'amber', 'in_review' => 'blue', 'resolved' => 'green',
        'online' => 'green', 'offline' => 'red', 'stale' => 'amber', 'fault' => 'red',
        'maintenance' => 'grey', 'disabled' => 'grey',
    ];
    $tone = $map[$status] ?? 'grey';
    $text = $status === 'no_show' ? 'No-show' : label($status);
    return '<span class="badge badge-' . $tone . '">' . e($text) . '</span>';
}

function slot_type_label(string $type): string
{
    return [
        'normal' => 'Normal', 'accessible' => 'Accessible', 'ev' => 'EV charging', 'motorcycle' => 'Motorcycle',
        'family' => 'Family', 'vip' => 'VIP', 'staff' => 'Staff only', 'emergency' => 'Emergency',
    ][$type] ?? label($type);
}

function facility_type_label(string $type): string
{
    return [
        'shopping_complex' => 'Shopping complex', 'hospital' => 'Hospital', 'hotel' => 'Hotel',
        'office' => 'Office building', 'restaurant' => 'Restaurant', 'university' => 'University',
        'airport' => 'Airport', 'event_venue' => 'Event venue', 'private' => 'Private parking',
    ][$type] ?? label($type);
}

function amenity_label(string $a): string
{
    return [
        'cctv' => 'CCTV', 'security_guard' => 'Security guard', 'covered' => 'Covered parking',
        'ev_charging' => 'EV charging', 'wheelchair_access' => 'Wheelchair access', 'washroom' => 'Washroom',
        'car_wash' => 'Car wash', 'valet' => 'Valet', 'lift' => 'Lift access', 'open_24h' => 'Open 24 hours',
    ][$a] ?? label($a);
}

function vehicle_type_label(string $t): string
{
    return ['car' => 'Car', 'motorcycle' => 'Motorcycle', 'suv' => 'SUV', 'microbus' => 'Microbus', 'other' => 'Other'][$t] ?? label($t);
}

function payment_method_label(string $m): string
{
    return [
        'demo_bkash' => 'bKash (demo)', 'demo_nagad' => 'Nagad (demo)', 'demo_card' => 'Card (demo)',
        'cash' => 'Cash at gate', 'refund_original' => 'Refund to original method',
    ][$m] ?? label($m);
}

/** Great-circle distance in km between two coordinates. */
function distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

/** Random, URL-safe, non-guessable token. */
function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

/** Human-friendly booking code: WP-7K3M9Q (no 0/O/1/I to avoid confusion when typed). */
function generate_booking_code(): string
{
    $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'WP-' . $code;
}

function normalize_plate(string $plate): string
{
    return preg_replace('/[^A-Z0-9\x{0980}-\x{09FF}]/u', '', mb_strtoupper($plate)) ?? '';
}

function page_title(string $title): void
{
    $GLOBALS['page_title'] = $title;
}

function abort(int $code, string $message = ''): void
{
    http_response_code($code);
    if (is_api_request()) {
        json_response(['ok' => false, 'error' => $message ?: 'Request failed'], $code);
    }
    $GLOBALS['wp_error'] = [
        'title' => $code === 403 ? 'Access denied' : ($code === 404 ? 'Page not found' : 'Error'),
        'message' => $message ?: ($code === 403 ? 'You do not have permission to view this page.' : 'The page you were looking for does not exist.'),
        'detail' => null,
        'code' => $code,
    ];
    require WP_ROOT . '/includes/error_page.php';
    exit;
}

/**
 * Build a booking window from form fields (date "Y-m-d", start "H:i", duration minutes).
 * @return array{0:DateTimeImmutable,1:DateTimeImmutable}
 * @throws DomainException
 */
function parse_window(?string $date, ?string $start, $duration): array
{
    $date = $date ?: now()->format('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $start)) {
        throw new DomainException('Choose a valid date and start time.');
    }
    $s = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $start);
    if (!$s || $s->format('Y-m-d') !== $date) { // PHP turns 31 Feb into 3 Mar
        throw new DomainException('Choose a valid date and start time.');
    }
    $minutes = (int) $duration;
    if ($minutes <= 0 || $minutes > 24 * 60) {
        throw new DomainException('Choose how long you want to stay.');
    }
    return [$s, $s->modify("+{$minutes} minutes")];
}

/** The time window asked for in the URL, or the next two hours when it is missing, invalid or already over. */
function requested_window(): array
{
    try {
        [$s, $e] = parse_window(input('date'), input('start'), input('duration', 120));
        if ($s >= now()->modify('-5 minutes')) {
            return [$s, $e];
        }
    } catch (DomainException $ex) {
        // fall through to the default
    }
    $s = round_up_quarter(now()->modify('+30 minutes'));
    return [$s, $s->modify('+2 hours')];
}

/** Where to go after logging in, signing up or adding a vehicle. Only our own car-park page is allowed (no open redirect). */
function safe_return($path): string
{
    return is_string($path) && preg_match('/^facility\.php\?id=\d+(&[\w=&:%-]*)?\z/', $path) ? $path : '';
}

/** Duration options for selects: minutes => label */
function duration_options(): array
{
    $out = [];
    $max = Setting::int('max_booking_hours') * 60;
    foreach ([60, 90, 120, 150, 180, 240, 300, 360, 480, 600, 720] as $m) {
        if ($m <= $max && $m >= Setting::int('min_booking_minutes')) {
            $out[$m] = fmt_minutes($m);
        }
    }
    return $out;
}
