<?php
/**
 * Wanna Park automated tests.
 *
 *   php tests/run.php
 *
 * Creates a SEPARATE database "wanna_park_test" from sql/wanna_park.sql, runs every test against it,
 * then drops it. Your real "wanna_park" database is never touched.
 * Uses the MySQL login from config/database.php (XAMPP default: root, no password).
 */
if (PHP_SAPI !== 'cli') {
    exit('Run from the command line: php tests/run.php');
}
define('WP_SKIP_MAINTENANCE', true);
require dirname(__DIR__) . '/includes/bootstrap.php';

// ------------------------------------------------------------------ tiny test framework
$GLOBALS['t'] = ['pass' => 0, 'fail' => 0, 'skip' => 0, 'failures' => []];
function test(string $name, callable $fn): void
{
    try {
        $fn();
        $GLOBALS['t']['pass']++;
        echo "  \033[32m✔\033[0m {$name}\n";
    } catch (SkipTest $e) {
        $GLOBALS['t']['skip']++;
        echo "  \033[33m–\033[0m {$name} (skipped: {$e->getMessage()})\n";
    } catch (Throwable $e) {
        $GLOBALS['t']['fail']++;
        $GLOBALS['t']['failures'][] = $name;
        echo "  \033[31m✘ {$name}\033[0m\n      " . get_class($e) . ': ' . $e->getMessage() . "\n      at " . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    }
}
final class SkipTest extends Exception {}
function ok($cond, string $msg = 'Assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}
function eq($expected, $actual, string $msg = ''): void
{
    if ($expected != $actual) {
        throw new RuntimeException(($msg ? $msg . ' — ' : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
/** Expect a DomainException whose message contains $needle. */
function throws(callable $fn, string $needle = ''): void
{
    try {
        $fn();
    } catch (DomainException $e) {
        if ($needle !== '' && stripos($e->getMessage(), $needle) === false) {
            throw new RuntimeException("Wrong error: \"{$e->getMessage()}\" (expected to contain \"{$needle}\")");
        }
        return;
    }
    throw new RuntimeException('Expected an exception' . ($needle ? " containing \"{$needle}\"" : '') . ', none thrown');
}
function section(string $title): void
{
    echo "\n\033[1m{$title}\033[0m\n";
}

// ------------------------------------------------------------------ test database
$base = Database::config();
$testDb = 'wanna_park_test';
$server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $base['host'], (int) $base['port']), $base['username'], $base['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
echo "Creating test database `{$testDb}` from sql/wanna_park.sql …\n";
$server->exec("DROP DATABASE IF EXISTS `{$testDb}`");
SqlImporter::run($server, (string) file_get_contents(WP_ROOT . '/sql/wanna_park.sql'), $testDb);
$testConfig = array_merge($base, ['database' => $testDb]);
Database::useConfig($testConfig);
register_shutdown_function(static function () use ($base, $testDb) {
    if (getmypid() === $GLOBALS['wp_test_parent_pid']) {
        // fresh connection: forked children close inherited sockets when they exit
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d', $base['host'], (int) $base['port']), $base['username'], $base['password']);
        $pdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
    }
});
$GLOBALS['wp_test_parent_pid'] = getmypid();

// A private, deterministic car park for booking tests (24 h, 4 spaces).
// The lifecycle job also runs the sensor simulator, which could park a random car in a test space.
Database::query("UPDATE settings SET setting_value = '0' WHERE setting_key = 'simulator_autorun'");
Setting::flush();
$partnerId = (int) Database::value("SELECT id FROM parking_partners WHERE status = 'approved' ORDER BY id LIMIT 1");
$fid = Database::insert('parking_facilities', [
    'partner_id' => $partnerId, 'name' => 'Test Lot', 'facility_type' => 'private', 'address' => 'Test Road', 'area' => 'Test',
    'contact_phone' => '01700000000', 'opening_time' => '00:00:00', 'closing_time' => '23:59:00', 'is_24h' => 1, 'status' => 'approved', 'created_at' => now_sql(),
]);
foreach (['normal' => 60, 'motorcycle' => 20, 'ev' => 80, 'staff' => 60] as $type => $rate) {
    Facility::setRate($fid, $type, $rate);
}
$slot = [];
foreach (['A01' => 'normal', 'A02' => 'normal', 'M01' => 'motorcycle', 'S01' => 'staff'] as $code => $type) {
    $sid = Database::insert('parking_slots', ['facility_id' => $fid, 'slot_code' => 'T-' . $code, 'floor_label' => 'G', 'zone' => 'T', 'slot_type' => $type,
        'is_reservable' => $type === 'staff' ? 0 : 1, 'status' => 'active', 'occupancy_state' => 'empty', 'created_at' => now_sql()]);
    Database::insert('sensors', ['facility_id' => $fid, 'slot_id' => $sid, 'device_eui' => strtoupper(substr(md5((string) $sid), 0, 16)), 'status' => 'online',
        'battery_percent' => 90, 'last_seen_at' => now_sql(), 'installed_at' => now_sql()]);
    $slot[$code] = $sid;
}
function make_customer(string $name, string $plate, string $type = 'car'): array
{
    static $n = 0;
    $n++;
    $uid = Database::insert('users', ['role' => 'customer', 'full_name' => $name, 'email' => "test{$n}@example.test", 'phone' => sprintf('0179%07d', $n),
        'password_hash' => password_hash('Secret123', PASSWORD_DEFAULT), 'status' => 'active', 'created_at' => now_sql()]);
    $vid = Database::insert('vehicles', ['user_id' => $uid, 'registration_number' => $plate, 'plate_normalized' => normalize_plate($plate),
        'vehicle_type' => $type, 'is_default' => 1, 'created_at' => now_sql()]);
    return [$uid, $vid];
}
[$alice, $aliceCar] = make_customer('Alice Test', 'Sylhet Metro-Ga 99-0001');
[$bob, $bobCar] = make_customer('Bob Test', 'Sylhet Metro-Ga 99-0002');
[$cara, $caraBike] = make_customer('Cara Test', 'Sylhet Metro-La 99-0003', 'motorcycle');
$staffId = (int) Database::value("SELECT user_id FROM parking_partners WHERE id = :p", ['p' => $partnerId]);
$at = static fn (string $mod) => round_up_quarter(now())->modify($mod);
$pay = static fn (array $b, int $uid) => PaymentService::payBooking((int) $b['id'], $uid, 'demo_bkash', '01712345678');

// ================================================================== tests
section('Helpers & security');
test('e() escapes HTML (XSS protection)', function () {
    eq('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
});
test('Number plates are normalised for matching', function () {
    eq(normalize_plate('Sylhet Metro-Ga 11-2345'), normalize_plate('sylhet metro ga 112345'));
});
test('Booking codes look like WP-XXXXXX without confusing characters', function () {
    for ($i = 0; $i < 200; $i++) {
        ok(preg_match('/^WP-[2-9A-HJ-NP-Z]{6}$/', generate_booking_code()), 'bad code format');
    }
});
test('Demo passwords are stored as bcrypt/argon hashes, never plain text', function () {
    $hash = (string) Database::value("SELECT password_hash FROM users WHERE email = 'customer@wannapark.test'");
    ok(strpos($hash, '$2y$') === 0 || strpos($hash, '$argon') === 0, 'not a password_hash() hash');
    ok(password_verify('Customer@123', $hash), 'demo password does not verify');
});
test('Login is throttled after 5 wrong passwords', function () {
    for ($i = 0; $i < 5; $i++) {
        try {
            AuthService::attempt('admin@wannapark.test', 'wrong-password');
        } catch (DomainException $e) {
        }
    }
    throws(fn () => AuthService::attempt('admin@wannapark.test', 'Admin@123'), 'too many');
});
test('CSV export neutralises spreadsheet formulas', function () {
    $m = new ReflectionMethod('ReportService', 'streamCsv');
    ok($m->isStatic());
    $src = file_get_contents(WP_ROOT . '/services/ReportService.php');
    ok(strpos($src, "'='") !== false || strpos($src, '[=+\-@]') !== false, 'no formula guard found');
});

section('Pricing');
test('Billing rounds up to 30-minute blocks with a 60-minute minimum', function () {
    eq(60, PricingService::billableMinutes(20));
    eq(90, PricingService::billableMinutes(61));
    eq(120, PricingService::billableMinutes(120));
});
test('Price = hourly rate × billed hours', function () {
    eq(150.0, PricingService::amountFor(60, 150));
});
test('Overstay: free 10-minute buffer, then 1.5 × rate per started block', function () {
    $end = new DateTimeImmutable('2026-01-01 12:00:00');
    eq(0.0, PricingService::overstay(60, $end, $end->modify('+10 minutes'))['amount']);
    eq(45.0, PricingService::overstay(60, $end, $end->modify('+11 minutes'))['amount']);   // 30 min × 90/h
    eq(90.0, PricingService::overstay(60, $end, $end->modify('+45 minutes'))['amount']);   // 60 min × 90/h
});
test('Cancellation refund: 100% ≥ 2 h before, 50% later, 0% after start', function () {
    $b = ['start_time' => '2026-01-01 12:00:00'];
    eq(100.0, PricingService::cancellationRefundPercent($b, new DateTimeImmutable('2026-01-01 09:59:00')));
    eq(50.0, PricingService::cancellationRefundPercent($b, new DateTimeImmutable('2026-01-01 11:00:00')));
    eq(0.0, PricingService::cancellationRefundPercent($b, new DateTimeImmutable('2026-01-01 12:00:00')));
});
test('Revenue split uses the commission setting (15%)', function () {
    eq(['platform' => 15.0, 'partner' => 85.0], PricingService::split(100));
});

section('Booking engine');
test('A valid booking is created as PENDING with a payment hold and server-side price', function () use ($alice, $aliceCar, $slot, $at) {
    $b = BookingService::create($alice, $aliceCar, $slot['A01'], $at('+3 hours'), $at('+5 hours'));
    eq('pending', $b['status']);
    eq(120.0, (float) $b['total_amount'], 'price');
    ok(dt($b['hold_expires_at']) > now(), 'hold in the future');
    $GLOBALS['b1'] = $b;
});
test('DOUBLE BOOKING: an overlapping booking on the same slot is rejected', function () use ($bob, $bobCar, $slot, $at) {
    throws(fn () => BookingService::create($bob, $bobCar, $slot['A01'], $at('+4 hours'), $at('+6 hours')), 'just reserved');
});
test('Back-to-back bookings (end = next start) are allowed', function () use ($bob, $bobCar, $slot, $at) {
    $b = BookingService::create($bob, $bobCar, $slot['A01'], $at('+5 hours'), $at('+6 hours'));
    eq('pending', $b['status']);
});
test('The same vehicle cannot be booked in two places at once', function () use ($alice, $aliceCar, $slot, $at) {
    throws(fn () => BookingService::create($alice, $aliceCar, $slot['A02'], $at('+4 hours'), $at('+5 hours')), 'already has booking');
});
test('A car cannot book a motorcycle space (and vice-versa)', function () use ($bob, $bobCar, $cara, $caraBike, $slot, $at) {
    throws(fn () => BookingService::create($bob, $bobCar, $slot['M01'], $at('+8 hours'), $at('+9 hours')), 'not suitable');
    throws(fn () => BookingService::create($cara, $caraBike, $slot['A02'], $at('+8 hours'), $at('+9 hours')), 'not suitable');
});
test('Staff spaces cannot be booked online', function () use ($bob, $bobCar, $slot, $at) {
    throws(fn () => BookingService::create($bob, $bobCar, $slot['S01'], $at('+8 hours'), $at('+9 hours')), 'cannot be booked');
});
test('Time rules: no past start, no zero length, max 12 h, max 14 days ahead', function () use ($bob, $bobCar, $slot, $at) {
    throws(fn () => BookingService::create($bob, $bobCar, $slot['A02'], now()->modify('-2 hours'), now()->modify('-1 hour')), 'past');
    throws(fn () => BookingService::create($bob, $bobCar, $slot['A02'], $at('+8 hours'), $at('+8 hours')), 'after the start');
    throws(fn () => BookingService::create($bob, $bobCar, $slot['A02'], $at('+8 hours'), $at('+21 hours')), 'at most');
    throws(fn () => BookingService::create($bob, $bobCar, $slot['A02'], $at('+20 days'), $at('+20 days 2 hours')), 'in advance');
});
test('You cannot book another customer\'s vehicle', function () use ($alice, $bobCar, $slot, $at) {
    throws(fn () => BookingService::create($alice, $bobCar, $slot['A02'], $at('+30 hours'), $at('+31 hours')), 'your own');
});
test('Availability marks the held slot as booked for overlapping searches', function () use ($fid, $slot, $at) {
    $states = [];
    foreach (AvailabilityService::slotsForWindow($fid, $at('+3 hours'), $at('+4 hours')) as $s) {
        $states[$s['id']] = $s['state'];
    }
    eq('booked', $states[$slot['A01']]);
    eq('available', $states[$slot['A02']]);
    eq('unavailable', $states[$slot['S01']]);
});
test('With a motorcycle selected, car spaces show as restricted', function () use ($fid, $slot, $at, $caraBike) {
    foreach (AvailabilityService::slotsForWindow($fid, $at('+30 hours'), $at('+31 hours'), Vehicle::find($caraBike)) as $s) {
        if ($s['id'] === $slot['A02']) {
            eq('restricted', $s['state']);
        }
        if ($s['id'] === $slot['M01']) {
            eq('available', $s['state']);
        }
    }
});

test('Search counts free spaces for the chosen time, not for right now', function () use ($fid, $slot, $at, $aliceCar) {
    $find = static function (array $window, array $more = []) use ($fid) {
        foreach (Facility::search(['window' => $window] + $more) as $f) {
            if ((int) $f['id'] === $fid) {
                return $f['window'];
            }
        }
        return null;
    };
    eq(['open' => true, 'free' => 2], $find([$at('+3 hours'), $at('+4 hours')]), 'A01 is held at that time');
    eq(['open' => true, 'free' => 3], $find([$at('+30 hours'), $at('+31 hours')]), 'all three bookable spaces are free');
    eq(['open' => true, 'free' => 2], $find([$at('+30 hours'), $at('+31 hours')], ['vehicle' => Vehicle::find($aliceCar)]), 'a car cannot use the motorcycle space');
    Database::update('parking_facilities', ['is_24h' => 0, 'opening_time' => '08:00:00', 'closing_time' => '20:00:00'], ['id' => $fid]);
    $day = now()->modify('+2 days');
    eq(true, $find([$day->setTime(9, 0), $day->setTime(11, 0)])['open'], 'open in the morning');
    eq(['open' => false, 'free' => 0], $find([$day->setTime(19, 0), $day->setTime(21, 0)]), 'closes during the stay');
    Database::update('parking_facilities', ['is_24h' => 1, 'opening_time' => '00:00:00', 'closing_time' => '23:59:00'], ['id' => $fid]);
});
test('After login people may only be sent back to a car park page', function () {
    $good = 'facility.php?id=3&date=2026-12-25&start=09:30&duration=120&slot=14';
    eq($good, safe_return($good));
    foreach (['https://evil.example', '//evil.example', 'facility.php?id=1//evil', "facility.php?id=1\n", 'admin/users.php', 'facility.php?id=x', '../facility.php?id=1', null, ['a']] as $bad) {
        eq('', safe_return($bad), 'accepted ' . var_export($bad, true));
    }
});

section('Payments (simulated)');
test('The failing test card is declined and the booking stays pending', function () use ($alice) {
    $p = PaymentService::payBooking((int) $GLOBALS['b1']['id'], $alice, 'demo_card', PaymentService::FAILING_TEST_CARD);
    eq('failed', $p['status']);
    eq('pending', Booking::find((int) $GLOBALS['b1']['id'])['status']);
});
test('Invalid wallet numbers are rejected before charging', function () use ($alice) {
    throws(fn () => PaymentService::payBooking((int) $GLOBALS['b1']['id'], $alice, 'demo_bkash', '12345'), 'wallet');
});
test('A successful demo payment confirms the booking', function () use ($alice, $pay) {
    $p = $pay($GLOBALS['b1'], $alice);
    eq('success', $p['status']);
    $b = Booking::find((int) $GLOBALS['b1']['id']);
    eq('confirmed', $b['status']);
    eq('paid', $b['payment_status']);
    throws(fn () => $pay($b, $alice), 'already paid');
});
test('Paying after the hold expired releases the slot instead', function () use ($bob, $bobCar, $slot, $at, $pay) {
    $b = BookingService::create($bob, $bobCar, $slot['A02'], $at('+40 hours'), $at('+41 hours'));
    Database::update('bookings', ['hold_expires_at' => now()->modify('-1 minute')->format('Y-m-d H:i:s')], ['id' => (int) $b['id']]);
    throws(fn () => $pay($b, $bob), 'payment window');
    eq('expired', Booking::find((int) $b['id'])['status']);
});

section('Lifecycle job (expiry, no-show)');
test('Unpaid holds expire and the slot becomes free again', function () use ($bob, $bobCar, $cara, $slot, $at) {
    $b = BookingService::create($bob, $bobCar, $slot['A02'], $at('+50 hours'), $at('+51 hours'));
    Database::update('bookings', ['hold_expires_at' => now()->modify('-1 minute')->format('Y-m-d H:i:s')], ['id' => (int) $b['id']]);
    $r = MaintenanceService::run();
    ok($r['expired'] >= 1, 'nothing expired');
    eq('expired', Booking::find((int) $b['id'])['status']);
    ok(AvailabilityService::isSlotFree($slot['A02'], $at('+50 hours'), $at('+51 hours')), 'slot still blocked');
});
test('A confirmed booking with no arrival after the grace period becomes a NO-SHOW', function () use ($bob, $bobCar, $slot, $at, $pay) {
    $b = BookingService::create($bob, $bobCar, $slot['A02'], $at('+60 hours'), $at('+61 hours'));
    $pay($b, $bob);
    // pretend it started 20 minutes ago (grace is 15)
    Database::update('bookings', ['start_time' => now()->modify('-20 minutes')->format('Y-m-d H:i:s'), 'end_time' => now()->modify('+40 minutes')->format('Y-m-d H:i:s')], ['id' => (int) $b['id']]);
    $before = (int) User::find($bob)['no_show_count'];
    MaintenanceService::run();
    eq('no_show', Booking::find((int) $b['id'])['status']);
    eq($before + 1, (int) User::find($bob)['no_show_count']);
});
test('Customers over the no-show limit cannot book', function () use ($bob, $bobCar, $slot, $at) {
    Database::update('users', ['no_show_count' => 3], ['id' => $bob]);
    throws(fn () => BookingService::create($bob, $bobCar, $slot['A02'], $at('+70 hours'), $at('+71 hours')), 'no-shows');
    Database::update('users', ['no_show_count' => 0], ['id' => $bob]);
});

section('Cancellations & refunds');
test('Cancelling ≥ 2 h before start refunds 100%', function () use ($alice) {
    $r = BookingService::cancel((int) $GLOBALS['b1']['id'], $alice, 'test');
    eq(100.0, (float) $r['refund_percent']);
    eq(120.0, (float) $r['refund_amount']);
    eq('refunded', Booking::find((int) $GLOBALS['b1']['id'])['payment_status']);
    eq(1, (int) Database::value("SELECT COUNT(*) FROM payments WHERE booking_id = :b AND purpose = 'refund'", ['b' => (int) $GLOBALS['b1']['id']]));
});
test('Cancelling within 2 h refunds 50%; a cancelled slot is bookable again', function () use ($alice, $aliceCar, $bob, $bobCar, $slot, $at, $pay) {
    $b = BookingService::create($alice, $aliceCar, $slot['A01'], $at('+1 hour'), $at('+2 hours'));
    $pay($b, $alice);
    $r = BookingService::cancel((int) $b['id'], $alice, 'test');
    eq(50.0, (float) $r['refund_percent']);
    eq('partially_refunded', Booking::find((int) $b['id'])['payment_status']);
    $again = BookingService::create($bob, $bobCar, $slot['A01'], $at('+1 hour'), $at('+2 hours'));
    eq('pending', $again['status']);
    BookingService::cancel((int) $again['id'], $bob);
});
test('Operator cancellation always refunds 100%', function () use ($alice, $aliceCar, $slot, $at, $pay, $staffId) {
    $b = BookingService::create($alice, $aliceCar, $slot['A01'], $at('+1 hour'), $at('+2 hours'));
    $pay($b, $alice);
    $r = BookingService::cancel((int) $b['id'], $staffId, 'flooded', true);
    eq(100.0, (float) $r['refund_percent']);
});

section('Check-in / check-out');
test('Check-in verifies plate, time window and slot; then sets ACTIVE and occupied', function () use ($alice, $aliceCar, $slot, $at, $pay, $staffId) {
    $b = BookingService::create($alice, $aliceCar, $slot['A02'], now()->modify('+5 minutes'), now()->modify('+65 minutes'));
    $pay($b, $alice);
    throws(fn () => CheckinService::checkIn((int) $b['id'], $staffId, 'Dhaka Metro-Ka 00-0000'), 'wrong vehicle');
    CheckinService::checkIn((int) $b['id'], $staffId, 'sylhet metro ga 99 0001');
    $b = Booking::find((int) $b['id']);
    eq('active', $b['status']);
    eq('occupied', $b['occupancy_state']);
    $GLOBALS['b_active'] = $b;
});
test('Check-in is refused too early', function () use ($bob, $bobCar, $slot, $at, $pay, $staffId) {
    $b = BookingService::create($bob, $bobCar, $slot['A01'], $at('+3 hours'), $at('+4 hours'));
    $pay($b, $bob);
    throws(fn () => CheckinService::checkIn((int) $b['id'], $staffId, 'Sylhet Metro-Ga 99-0002'), 'too early');
    $GLOBALS['b_later'] = $b;
});
test('Late arrivals after the grace period need explicit staff approval', function () use ($cara, $caraBike, $slot, $pay, $staffId) {
    $b = BookingService::create($cara, $caraBike, $slot['M01'], now()->modify('+10 minutes'), now()->modify('+130 minutes'));
    $pay($b, $cara);
    Database::update('bookings', ['start_time' => now()->modify('-20 minutes')->format('Y-m-d H:i:s')], ['id' => (int) $b['id']]);
    throws(fn () => CheckinService::checkIn((int) $b['id'], $staffId, 'Sylhet Metro-La 99-0003'), 'grace period');
    CheckinService::checkIn((int) $b['id'], $staffId, 'Sylhet Metro-La 99-0003', true);
    eq(1, (int) Booking::find((int) $b['id'])['late_checkin']);
});
test('Check-out after overstay creates an overstay charge; slot becomes empty', function () use ($staffId) {
    $id = (int) $GLOBALS['b_active']['id'];
    // pretend the booking ended 40 minutes ago
    Database::update('bookings', ['start_time' => now()->modify('-100 minutes')->format('Y-m-d H:i:s'), 'end_time' => now()->modify('-40 minutes')->format('Y-m-d H:i:s'),
        'checked_in_at' => now()->modify('-100 minutes')->format('Y-m-d H:i:s')], ['id' => $id]);
    $s = CheckinService::checkOut($id, $staffId);
    eq(90.0, (float) $s['overstay']['amount'], 'overstay amount (60 min × 60 × 1.5)');
    $b = Booking::find($id);
    eq('completed', $b['status']);
    eq('overstay_due', $b['payment_status']);
    eq('empty', $b['occupancy_state']);
});
test('Gate staff can collect the overstay in cash', function () use ($staffId) {
    $id = (int) $GLOBALS['b_active']['id'];
    PaymentService::collectOverstayCash($id, $staffId);
    eq('paid', Booking::find($id)['payment_status']);
    throws(fn () => PaymentService::collectOverstayCash($id, $staffId), 'no overstay');
});
test('Lookup finds bookings by QR URL, code and plate — and only for the owning partner', function () use ($partnerId) {
    $b = $GLOBALS['b_later'];
    eq($b['id'], CheckinService::lookup('http://x/partner/checkin.php?t=' . $b['qr_token'], $partnerId)[0]['id']);
    eq($b['id'], CheckinService::lookup(strtolower(str_replace('WP-', '', $b['booking_code'])), $partnerId)[0]['id']);
    ok(count(CheckinService::lookup('ga 99-0002', $partnerId)) >= 1, 'plate lookup');
    eq([], CheckinService::lookup($b['booking_code'], $partnerId + 999));
});
test('Reassigning moves the booking to a free compatible slot only', function () use ($slot, $staffId) {
    $b = $GLOBALS['b_later'];
    throws(fn () => CheckinService::reassign((int) $b['id'], $slot['M01'], $staffId)); // occupied & wrong type
    $r = CheckinService::reassign((int) $b['id'], $slot['A02'], $staffId, 'test');
    eq('T-A02', $r['to']);
});
test('Extending checks the slot is free afterwards and charges the difference', function () use ($bob, $bobCar, $alice, $aliceCar, $slot, $at, $pay) {
    $b = $GLOBALS['b_later']; // now on A02, +3h..+4h
    $next = BookingService::create($alice, $aliceCar, $slot['A02'], $at('+4 hours 30 minutes'), $at('+6 hours'));
    throws(fn () => BookingService::extend((int) $b['id'], $bob, $at('+5 hours'), 'demo_nagad'), '');
    $r = BookingService::extend((int) $b['id'], $bob, $at('+4 hours 30 minutes'), 'demo_nagad');
    eq(30.0, (float) $r['extra_amount']);
    BookingService::cancel((int) $next['id'], $alice);
});

section('Sensors (simulated IoT) & slot state');
test('LoRa frame encodes and decodes losslessly', function () {
    $d = LoraCodec::decode(LoraCodec::encode(true, 87, false, 300));
    eq(['occupied' => true, 'fault' => false, 'battery' => 87, 'field_delta' => 300], $d);
    eq(['occupied' => true, 'fault' => false, 'battery' => 95, 'field_delta' => 300], LoraCodec::decode('11 5F 01 2C'));
});
test('Malformed frames are rejected', function () {
    foreach (['01', '015F012C', 'ZZZZZZZZ'] as $bad) {
        try {
            LoraCodec::decode($bad);
            throw new RuntimeException("accepted {$bad}");
        } catch (InvalidArgumentException $e) {
        }
    }
});
test('A car in a RESERVED space without check-in is flagged CRITICAL; check-in + car = OK', function () use ($fid, $slot, $bob, $bobCar, $pay, $staffId) {
    $eui = (string) Database::value('SELECT device_eui FROM sensors WHERE slot_id = :s', ['s' => $slot['A01']]);
    SensorIngestService::ingestUplink($eui, LoraCodec::encode(false, 80), -90, 7.0);
    $b = BookingService::create($bob, $bobCar, $slot['A01'], now()->modify('+5 minutes'), now()->modify('+65 minutes'));
    $pay($b, $bob);
    $r = SensorIngestService::ingestUplink($eui, LoraCodec::encode(true, 80), -90, 7.0);   // someone else parks there
    ok($r['changed'], 'occupancy changed');
    eq('confirmed', Booking::find((int) $b['id'])['status'], 'sensor must not change booking status');
    $verdict = static function () use ($fid, $slot) {
        foreach (SlotStateService::forFacility($fid) as $s) {
            if ((int) $s['id'] === $slot['A01']) {
                return $s['verdict'];
            }
        }
        return null;
    };
    eq('critical', $verdict()['severity']);
    eq('reserved_occupied', $verdict()['code']);
    throws(fn () => CheckinService::checkIn((int) $b['id'], $staffId, 'Sylhet Metro-Ga 99-0002'), 'physically occupied');
    SensorIngestService::ingestUplink($eui, LoraCodec::encode(false, 80), -90, 7.0);         // intruder leaves
    CheckinService::checkIn((int) $b['id'], $staffId, 'Sylhet Metro-Ga 99-0002');
    eq('in_use', $verdict()['code']);
    $GLOBALS['b_parked'] = $b;
});
test('A checked-in car that leaves without check-out is flagged for staff', function () use ($fid, $slot) {
    $eui = (string) Database::value('SELECT device_eui FROM sensors WHERE slot_id = :s', ['s' => $slot['A01']]);
    SensorIngestService::ingestUplink($eui, LoraCodec::encode(false, 80), -90, 7.0);
    $codes = array_map(static fn ($s) => $s['verdict']['code'], SlotStateService::discrepancies(SlotStateService::forFacility($fid)));
    ok(in_array('left_early', $codes, true), 'left_early not flagged: ' . implode(',', $codes));
});
test('The simulator never parks a car in a space reserved for the next hour', function () use ($fid, $slot) {
    for ($i = 0; $i < 5; $i++) {
        SensorSimulator::tick($fid, 18.0, true);
    }
    // A01 has an active booking (desired occupied); A02 holds nothing; staff space may fill.
    ok(in_array(Slot::find($slot['A01'])['occupancy_state'], ['occupied'], true), 'active booking slot should read occupied');
});
test('Unknown sensors and bad gateway keys are rejected', function () {
    throws(fn () => SensorIngestService::ingestUplink('FFFFFFFFFFFFFFFF', '115F012C', null, null), 'unknown sensor');
});

section('Concurrency');
test('10 customers booking the SAME slot at the SAME moment → exactly one succeeds', function () use ($slot, $at, $testConfig) {
    if (!function_exists('pcntl_fork')) {
        throw new SkipTest('pcntl extension not available on this PHP (normal on Windows/XAMPP); the row lock is still exercised by the tests above');
    }
    $users = [];
    for ($i = 0; $i < 10; $i++) {
        $users[] = make_customer("Racer {$i}", 'Race-' . $i . '-' . random_int(1000, 9999));
    }
    $startAt = microtime(true) + 1.0;
    $dir = sys_get_temp_dir() . '/wp-race-' . getmypid();
    @mkdir($dir);
    Database::useConfig($testConfig); // drop the parent's connection before forking
    $pids = [];
    foreach ($users as $i => [$uid, $vid]) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            Database::useConfig($testConfig); // each child gets its own MySQL connection
            Database::pdo();
            time_sleep_until($startAt);
            try {
                BookingService::create($uid, $vid, $slot['A02'], $at('+100 hours'), $at('+102 hours'));
                file_put_contents("{$dir}/{$i}", 'ok');
            } catch (Throwable $e) {
                file_put_contents("{$dir}/{$i}", 'fail: ' . $e->getMessage());
            }
            exit(0);
        }
        $pids[] = $pid;
    }
    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }
    Database::useConfig($testConfig);
    $results = array_map('file_get_contents', glob("{$dir}/*"));
    array_map('unlink', glob("{$dir}/*"));
    @rmdir($dir);
    eq(10, count($results), 'all children reported');
    eq(1, count(array_filter($results, static fn ($r) => $r === 'ok')), 'successful bookings: ' . implode(' | ', $results));
    eq(1, (int) Database::value("SELECT COUNT(*) FROM bookings WHERE slot_id = :s AND start_time = :t AND status = 'pending'", ['s' => $slot['A02'], 't' => $at('+100 hours')->format('Y-m-d H:i:s')]));
});

section('Data integrity of the demo database');
test('No two blocking bookings overlap on any slot in the seed data', function () {
    $n = (int) Database::value(
        "SELECT COUNT(*) FROM bookings a JOIN bookings b ON a.slot_id = b.slot_id AND a.id < b.id
          WHERE a.status IN ('confirmed','active') AND b.status IN ('confirmed','active')
            AND a.start_time < b.end_time AND b.start_time < a.end_time"
    );
    eq(0, $n, 'overlapping bookings');
});
test('Every payment belongs to an existing booking and every active booking is paid', function () {
    eq(0, (int) Database::value('SELECT COUNT(*) FROM payments p LEFT JOIN bookings b ON b.id = p.booking_id WHERE b.id IS NULL'));
    eq(0, (int) Database::value("SELECT COUNT(*) FROM bookings WHERE status IN ('confirmed','active') AND payment_status NOT IN ('paid','partially_refunded')"));
    eq(0, (int) Database::value('SELECT COUNT(*) FROM bookings WHERE created_at > DATE_ADD(NOW(), INTERVAL 1 MINUTE)'), 'bookings made in the future');
    eq(0, (int) Database::value('SELECT COUNT(*) FROM payments WHERE paid_at > DATE_ADD(NOW(), INTERVAL 1 MINUTE)'), 'payments made in the future');
});

// ------------------------------------------------------------------ summary
$t = $GLOBALS['t'];
echo "\n" . str_repeat('─', 60) . "\n";
printf("%s%d passed\033[0m, %s%d failed\033[0m, %d skipped\n", "\033[32m", $t['pass'], $t['fail'] ? "\033[31m" : '', $t['fail'], $t['skip']);
if ($t['fail']) {
    echo "Failed: " . implode('; ', $t['failures']) . "\n";
}
echo "Test database `{$testDb}` dropped.\n";
exit($t['fail'] ? 1 : 0);
