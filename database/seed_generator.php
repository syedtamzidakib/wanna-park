<?php
/**
 * Builds sql/wanna_park.sql = CREATE DATABASE + schema.sql + realistic demo data.
 *
 *   php database/seed_generator.php
 *
 * All times are written as SQL expressions relative to the moment of import
 * (NOW()/CURDATE()), so the demo always has live, upcoming and past bookings —
 * no matter when it is imported. The car parks are named after real
 * Sylhet places, but everything else is FICTIONAL sample data: no real
 * business has partnered with Wanna Park.
 */
declare(strict_types=1);

define('WP_ROOT', dirname(__DIR__));
require WP_ROOT . '/models/Setting.php';

mt_srand(20261207);

function q($v): string
{
    if ($v === null) {
        return 'NULL';
    }
    if (is_bool($v)) {
        return $v ? '1' : '0';
    }
    if (is_int($v) || is_float($v)) {
        return (string) $v;
    }
    if ($v instanceof SqlExpr) {
        return $v->sql;
    }
    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], $v) . "'";
}

final class SqlExpr
{
    public string $sql;
    public function __construct(string $sql) { $this->sql = $sql; }
}

/** Time relative to the import moment, rounded to 5 minutes. */
function rel(int $minutes): SqlExpr
{
    return new SqlExpr($minutes >= 0 ? "DATE_ADD(@wp_now, INTERVAL {$minutes} MINUTE)" : 'DATE_SUB(@wp_now, INTERVAL ' . abs($minutes) . ' MINUTE)');
}

/** Time on a given day (relative to today) at minute-of-day. */
function day(int $dayOffset, int $minuteOfDay): SqlExpr
{
    $d = $dayOffset >= 0 ? "DATE_ADD(CURDATE(), INTERVAL {$dayOffset} DAY)" : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($dayOffset) . ' DAY)';
    return new SqlExpr("DATE_ADD({$d}, INTERVAL {$minuteOfDay} MINUTE)");
}

function rows(string $table, array $rows): string
{
    if (!$rows) {
        return '';
    }
    $cols = array_keys($rows[0]);
    $out = '';
    foreach (array_chunk($rows, 150) as $chunk) {
        $out .= "INSERT INTO `{$table}` (`" . implode('`, `', $cols) . "`) VALUES\n";
        $vals = [];
        foreach ($chunk as $r) {
            $vals[] = '(' . implode(', ', array_map('q', array_values($r))) . ')';
        }
        $out .= implode(",\n", $vals) . ";\n\n";
    }
    return $out;
}

function token(int $bytes = 16): string
{
    $s = '';
    for ($i = 0; $i < $bytes; $i++) {
        $s .= sprintf('%02x', mt_rand(0, 255));
    }
    return $s;
}

$usedCodes = [];
function code(): string
{
    global $usedCodes;
    $a = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    do {
        $c = 'WP-';
        for ($i = 0; $i < 6; $i++) {
            $c .= $a[mt_rand(0, strlen($a) - 1)];
        }
    } while (isset($usedCodes[$c]));
    $usedCodes[$c] = true;
    return $c;
}

function plateNorm(string $p): string
{
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($p));
}

function billed(int $minutes): int
{
    return max(60, (int) (ceil($minutes / 30) * 30));
}

// =====================================================================
// USERS
// =====================================================================
$users = [];
$uid = 0;
$addUser = function (string $role, string $name, string $email, string $phone, string $password, array $extra = []) use (&$users, &$uid): int {
    $uid++;
    $users[] = array_merge([
        'id' => $uid, 'role' => $role, 'full_name' => $name, 'email' => $email, 'phone' => $phone,
        'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]),
        'status' => 'active', 'suspended_reason' => null, 'no_show_count' => 0,
        'last_login_at' => null, 'created_at' => day(-mt_rand(20, 120), mt_rand(540, 1200)),
    ], $extra);
    return $uid;
};

$admin = $addUser('admin', 'Wanna Park Admin', 'admin@wannapark.test', '01700000001', 'Admin@123', ['created_at' => day(-180, 600)]);
$pUser1 = $addUser('partner', 'Kamal Ahmed', 'partner@wannapark.test', '01700000002', 'Partner@123', ['created_at' => day(-150, 660)]);
$pUser2 = $addUser('partner', 'Shirin Akter', 'partner2@wannapark.test', '01700000003', 'Partner@123', ['created_at' => day(-140, 700)]);
$pUser3 = $addUser('partner', 'Jubair Rahman', 'partner3@wannapark.test', '01700000004', 'Partner@123', ['created_at' => day(-2, 900)]);
$customer = $addUser('customer', 'Tanvir Ahmed', 'customer@wannapark.test', '01711000001', 'Customer@123', ['created_at' => day(-60, 720)]);
$c2 = $addUser('customer', 'Nusrat Jahan', 'nusrat@wannapark.test', '01711000002', 'Customer@123');
$c3 = $addUser('customer', 'Fahim Chowdhury', 'fahim@wannapark.test', '01711000003', 'Customer@123');
$c4 = $addUser('customer', 'Sadia Islam', 'sadia@wannapark.test', '01711000004', 'Customer@123');
$c5 = $addUser('customer', 'Rakib Hasan', 'rakib@wannapark.test', '01711000005', 'Customer@123', ['no_show_count' => 3]);
$c6 = $addUser('customer', 'Arif Hossain', 'arif@wannapark.test', '01711000006', 'Customer@123', ['status' => 'suspended', 'suspended_reason' => 'Repeated unauthorised parking reported by partners']);

$firstNames = ['Imran', 'Mehedi', 'Sumaiya', 'Tahmid', 'Farhana', 'Shakil', 'Nabila', 'Rezaul', 'Tasnim', 'Mahmud', 'Ayesha', 'Junaid', 'Sabrina', 'Ashraful', 'Lamia', 'Zahid', 'Tania', 'Rafiq', 'Mithila', 'Shahriar', 'Priya', 'Kawsar', 'Anika', 'Nayeem', 'Ruma', 'Saif', 'Disha', 'Habib', 'Moumita', 'Omar'];
$lastNames = ['Rahman', 'Chowdhury', 'Ahmed', 'Hossain', 'Islam', 'Khan', 'Uddin', 'Begum', 'Miah', 'Talukder', 'Sarkar', 'Das', 'Bhuiyan', 'Karim', 'Akter'];
$drivers = [];
foreach ($firstNames as $i => $fn) {
    $ln = $lastNames[$i % count($lastNames)];
    $drivers[] = $addUser('customer', "$fn $ln", 'driver' . sprintf('%02d', $i + 1) . '@wannapark.test', '0181' . sprintf('%07d', 2000001 + $i), 'Customer@123');
}

// =====================================================================
// PARTNERS
// =====================================================================
$partners = [
    ['id' => 1, 'user_id' => $pUser1, 'business_name' => 'Surma Parking Services Ltd. (Demo)', 'business_type' => 'shopping_complex', 'trade_license_no' => 'TRAD/SCC/2024/01842', 'business_address' => 'Zindabazar, Sylhet 3100', 'revenue_share_percent' => 85, 'status' => 'approved', 'review_note' => null, 'approved_by' => $admin, 'approved_at' => day(-148, 640), 'created_at' => day(-150, 670)],
    ['id' => 2, 'user_id' => $pUser2, 'business_name' => 'Sylhet Care & Hospitality Group (Demo)', 'business_type' => 'hospital', 'trade_license_no' => 'TRAD/SCC/2023/07719', 'business_address' => 'Amberkhana, Sylhet 3100', 'revenue_share_percent' => 85, 'status' => 'approved', 'review_note' => null, 'approved_by' => $admin, 'approved_at' => day(-138, 700), 'created_at' => day(-140, 705)],
    ['id' => 3, 'user_id' => $pUser3, 'business_name' => 'Bondor Events & Convention Co. (Demo)', 'business_type' => 'event_venue', 'trade_license_no' => 'TRAD/SCC/2026/11203', 'business_address' => 'Bondor Bazar, Sylhet 3100', 'revenue_share_percent' => 85, 'status' => 'pending', 'review_note' => null, 'approved_by' => null, 'approved_at' => null, 'created_at' => day(-2, 905)],
];

// =====================================================================
// FACILITIES (real Sylhet places from OpenStreetMap; parking details are invented)
// layout: floor => [ [zone, type, count, reservable], ... ]
// =====================================================================
$facilityDefs = [
    [
        'partner_id' => 1, 'name' => 'Blue Water Shopping City Parking', 'facility_type' => 'shopping_complex', 'area' => 'Zindabazar',
        'address' => 'Blue Water Shopping City, Zindabazar, Sylhet 3100',
        'lat' => 24.8950, 'lng' => 91.8682, 'phone' => '01730010001', 'open' => '08:00:00', 'close' => '23:00:00', 'h24' => 0,
        'description' => 'Two-level covered car park directly under the shopping floors. Lifts from both levels, EV chargers in Basement 1 and a dedicated motorcycle bay.',
        'amenities' => ['cctv', 'security_guard', 'covered', 'ev_charging', 'wheelchair_access', 'lift', 'washroom'],
        'rates' => ['normal' => 50, 'ev' => 80, 'accessible' => 40, 'family' => 60, 'vip' => 120, 'motorcycle' => 20, 'staff' => 0, 'emergency' => 0],
        'layout' => [
            'B1' => [['A', 'normal', 16, 1], ['A', 'ev', 4, 1], ['M', 'motorcycle', 12, 1], ['S', 'staff', 4, 0]],
            'G'  => [['A', 'accessible', 2, 1], ['A', 'normal', 12, 1], ['B', 'family', 4, 1], ['V', 'vip', 4, 1], ['W', 'normal', 6, 0], ['E', 'emergency', 2, 0]],
        ],
        'status' => 'approved',
    ],
    [
        'partner_id' => 2, 'name' => 'Osmani Medical College Hospital Parking', 'facility_type' => 'hospital', 'area' => 'Kajolshah',
        'address' => 'M.A.G. Osmani Medical College Hospital, New Medical Road, Kajolshah, Sylhet 3100',
        'lat' => 24.9004, 'lng' => 91.8532, 'phone' => '01730010002', 'open' => '00:00:00', 'close' => '00:00:00', 'h24' => 1,
        'description' => 'Open-air hospital car park, open 24 hours. Accessible spaces beside the main entrance and emergency bays kept clear for ambulances.',
        'amenities' => ['cctv', 'security_guard', 'wheelchair_access', 'washroom', 'open_24h'],
        'rates' => ['normal' => 40, 'accessible' => 30, 'family' => 50, 'motorcycle' => 15, 'staff' => 0, 'emergency' => 0],
        'layout' => [
            'G' => [['E', 'emergency', 4, 0], ['A', 'accessible', 4, 1], ['A', 'normal', 18, 1], ['B', 'family', 4, 1], ['S', 'staff', 6, 0], ['M', 'motorcycle', 10, 1]],
        ],
        'status' => 'approved',
    ],
    [
        'partner_id' => 1, 'name' => 'Sylhet City Corporation Parking', 'facility_type' => 'office', 'area' => 'Bondor Bazar',
        'address' => 'Sylhet City Corporation, Bondor Bazar Road, Sylhet 3100',
        'lat' => 24.8905, 'lng' => 91.8703, 'phone' => '01730010003', 'open' => '07:00:00', 'close' => '22:00:00', 'h24' => 0,
        'description' => 'Secure basement parking for offices and visitors. Reserved EV bays and a large motorcycle zone near the ramp.',
        'amenities' => ['cctv', 'security_guard', 'covered', 'ev_charging', 'lift'],
        'rates' => ['normal' => 45, 'ev' => 70, 'accessible' => 35, 'motorcycle' => 15, 'staff' => 0],
        'layout' => [
            'B1' => [['A', 'normal', 20, 1], ['A', 'ev', 4, 1], ['A', 'accessible', 2, 1], ['S', 'staff', 8, 0], ['M', 'motorcycle', 8, 1]],
        ],
        'status' => 'approved',
    ],
    [
        'partner_id' => 1, 'name' => 'Osmani International Airport Parking', 'facility_type' => 'airport', 'area' => 'Airport Road',
        'address' => 'Osmani International Airport, Airport Road, Sylhet',
        'lat' => 24.9582, 'lng' => 91.8682, 'phone' => '01730010004', 'open' => '00:00:00', 'close' => '00:00:00', 'h24' => 1,
        'description' => 'Long-stay open lot five minutes from the terminal. Book up to 12 hours; family spaces sized for microbuses.',
        'amenities' => ['cctv', 'security_guard', 'ev_charging', 'wheelchair_access', 'washroom', 'open_24h', 'car_wash'],
        'rates' => ['normal' => 60, 'ev' => 80, 'accessible' => 50, 'family' => 75, 'vip' => 150, 'motorcycle' => 20],
        'layout' => [
            'G' => [['A', 'normal', 16, 1], ['B', 'normal', 14, 1], ['C', 'family', 6, 1], ['V', 'vip', 4, 1], ['A', 'accessible', 2, 1], ['E', 'ev', 4, 1], ['M', 'motorcycle', 8, 1], ['W', 'normal', 8, 0]],
        ],
        'status' => 'approved',
    ],
    [
        'partner_id' => 2, 'name' => 'Rose View Hotel Parking', 'facility_type' => 'hotel', 'area' => 'Shahjalal Uposhohor',
        'address' => 'Rose View Hotel, Shahjalal Uposhohor, Sylhet 3100',
        'lat' => 24.8862, 'lng' => 91.8813, 'phone' => '01730010005', 'open' => '00:00:00', 'close' => '00:00:00', 'h24' => 1,
        'description' => 'Hotel car park open to the public, with valet on request and premium spaces near the lobby.',
        'amenities' => ['cctv', 'security_guard', 'covered', 'valet', 'open_24h', 'washroom'],
        'rates' => ['normal' => 55, 'accessible' => 45, 'vip' => 110, 'staff' => 0],
        'layout' => [
            'G' => [['A', 'normal', 14, 1], ['V', 'vip', 4, 1], ['A', 'accessible', 2, 1], ['S', 'staff', 4, 0]],
        ],
        'status' => 'approved',
    ],
    [
        'partner_id' => 2, 'name' => 'MC College Parking', 'facility_type' => 'university', 'area' => 'Tilagarh',
        'address' => 'Murari Chand (MC) College, Tilagarh, Sylhet 3100',
        'lat' => 24.8981, 'lng' => 91.9018, 'phone' => '01730010006', 'open' => '07:00:00', 'close' => '21:00:00', 'h24' => 0,
        'description' => 'Budget parking for students and visitors with a big motorcycle zone.',
        'amenities' => ['cctv', 'security_guard'],
        'rates' => ['normal' => 30, 'accessible' => 25, 'motorcycle' => 10, 'staff' => 0],
        'layout' => [
            'G' => [['A', 'normal', 16, 1], ['A', 'accessible', 2, 1], ['M', 'motorcycle', 20, 1], ['S', 'staff', 6, 0]],
        ],
        'status' => 'approved',
    ],
    [
        'partner_id' => 1, 'name' => 'Latif Center Parking', 'facility_type' => 'shopping_complex', 'area' => 'Zindabazar',
        'address' => 'Latif Center, Zindabazar, Sylhet 3100',
        'lat' => 24.8956, 'lng' => 91.8689, 'phone' => '01730010007', 'open' => '09:00:00', 'close' => '22:00:00', 'h24' => 0,
        'description' => 'New partner car park awaiting admin approval.',
        'amenities' => ['cctv', 'security_guard'],
        'rates' => ['normal' => 40, 'motorcycle' => 15],
        'layout' => [
            'G' => [['A', 'normal', 12, 1], ['M', 'motorcycle', 8, 1]],
        ],
        'status' => 'pending',
    ],
    [
        'partner_id' => 3, 'name' => 'Sylhet District Stadium Parking', 'facility_type' => 'event_venue', 'area' => 'Rikabibazar',
        'address' => 'Sylhet District Stadium, Rikabibazar, Sylhet 3100',
        'lat' => 24.8982, 'lng' => 91.8625, 'phone' => '01730010008', 'open' => '10:00:00', 'close' => '23:00:00', 'h24' => 0,
        'description' => 'Event-day parking for matches and public events. Partner application pending.',
        'amenities' => ['security_guard', 'washroom'],
        'rates' => ['normal' => 50, 'family' => 60, 'motorcycle' => 20],
        'layout' => [
            'G' => [['A', 'normal', 20, 1], ['B', 'family', 4, 1], ['M', 'motorcycle', 10, 1]],
        ],
        'status' => 'pending',
    ],
    [
        'partner_id' => 1, 'name' => 'Metropolitan University Parking', 'facility_type' => 'university', 'area' => 'Bateshwar',
        'address' => 'Metropolitan University permanent campus, Sylhet–Tamabil Highway, Bateshwar, Sylhet 3104',
        'lat' => 24.9296, 'lng' => 91.9735, 'phone' => '01730010009', 'open' => '07:00:00', 'close' => '21:00:00', 'h24' => 0,
        'description' => 'Campus parking for students, faculty and visitors, with a large motorcycle zone and spaces reserved for staff.',
        'amenities' => ['cctv', 'security_guard', 'wheelchair_access', 'washroom'],
        'rates' => ['normal' => 30, 'accessible' => 20, 'motorcycle' => 10, 'staff' => 0],
        'layout' => [
            'G' => [['A', 'normal', 20, 1], ['A', 'accessible', 2, 1], ['M', 'motorcycle', 20, 1], ['S', 'staff', 8, 0]],
        ],
        'status' => 'approved',
    ],
];
// Shown on every car park page: the places are real, everything about their parking is invented.
$sampleNote = 'Sample listing for a university demo: the place is real, but the spaces, prices, bookings and reviews shown here are made up, and it is not a Wanna Park partner.';

$facilities =$amenities = $rates = $slots = $sensors = [];
$slotId = 0;
$sensorId = 0;
$slotsByFacility = [];
foreach ($facilityDefs as $i => $f) {
    $fid = $i + 1;
    $facilities[] = [
        'id' => $fid, 'partner_id' => $f['partner_id'], 'name' => $f['name'], 'facility_type' => $f['facility_type'],
        'description' => $f['description'] . "\n\n" . $sampleNote, 'address' => $f['address'], 'area' => $f['area'], 'city' => 'Sylhet',
        'latitude' => $f['lat'], 'longitude' => $f['lng'], 'contact_phone' => $f['phone'],
        'opening_time' => $f['open'], 'closing_time' => $f['close'], 'is_24h' => $f['h24'], 'image_path' => null,
        'status' => $f['status'], 'review_note' => null,
        'approved_by' => $f['status'] === 'approved' ? $admin : null,
        'approved_at' => $f['status'] === 'approved' ? day(-130 + $i, 600) : null,
        'created_at' => $f['status'] === 'approved' ? day(-135 + $i, 600) : day(-1, 800 + $i * 30),
    ];
    foreach ($f['amenities'] as $a) {
        $amenities[] = ['facility_id' => $fid, 'amenity' => $a];
    }
    foreach ($f['rates'] as $type => $rate) {
        $rates[] = ['facility_id' => $fid, 'slot_type' => $type, 'hourly_rate' => $rate];
    }
    $order = 0;
    foreach ($f['layout'] as $floor => $groups) {
        $counters = [];
        foreach ($groups as [$zone, $type, $count, $reservable]) {
            for ($n = 1; $n <= $count; $n++) {
                $counters[$zone] = ($counters[$zone] ?? 0) + 1;
                $slotId++;
                $code = $floor . '-' . $zone . sprintf('%02d', $counters[$zone]);
                $slot = [
                    'id' => $slotId, 'facility_id' => $fid, 'slot_code' => $code, 'floor_label' => $floor, 'zone' => $zone,
                    'slot_type' => $type, 'is_reservable' => $reservable, 'status' => 'active',
                    'occupancy_state' => 'empty', 'occupancy_source' => 'sensor', 'occupancy_updated_at' => rel(-mt_rand(1, 4)),
                    'sort_order' => ++$order,
                ];
                $slots[$slotId] = $slot;
                $slotsByFacility[$fid][] = $slotId;
                if ($f['status'] === 'approved' || $fid === 7) {
                    $sensorId++;
                    $sensors[] = [
                        'id' => $sensorId, 'facility_id' => $fid, 'slot_id' => $slotId,
                        'device_eui' => '70B3D5E75' . strtoupper(sprintf('%07X', 0x100000 + $slotId * 37)),
                        'status' => 'online', 'battery_percent' => mt_rand(62, 100), 'last_rssi' => mt_rand(-108, -74), 'last_snr' => mt_rand(-50, 90) / 10,
                        'last_seen_at' => rel(-mt_rand(0, 4)), 'installed_at' => day(-120, 600),
                    ];
                }
            }
        }
    }
}
// A couple of slots under maintenance to show operational status.
$slots[$slotsByFacility[1][7]]['status'] = 'maintenance';
$slots[$slotsByFacility[4][20]]['status'] = 'maintenance';

// =====================================================================
// VEHICLES
// =====================================================================
$vehicles = [];
$vid = 0;
$vehicleOwner = [];
$addVehicle = function (int $userId, string $plate, string $type, string $brand, string $model, string $color, int $ev = 0, int $default = 0) use (&$vehicles, &$vid, &$vehicleOwner): int {
    $vid++;
    $vehicles[] = ['id' => $vid, 'user_id' => $userId, 'registration_number' => $plate, 'plate_normalized' => plateNorm($plate),
        'vehicle_type' => $type, 'brand' => $brand, 'model' => $model, 'color' => $color, 'is_ev' => $ev, 'is_default' => $default,
        'deleted_at' => null, 'created_at' => day(-50, 700)];
    $vehicleOwner[$vid] = $userId;
    return $vid;
};
$custCar = $addVehicle($customer, 'Sylhet Metro-Ga 11-4527', 'car', 'Toyota', 'Axio', 'Pearl White', 0, 1);
$custBike = $addVehicle($customer, 'Sylhet Metro-La 23-0915', 'motorcycle', 'Yamaha', 'FZS V3', 'Matte Blue');
$addVehicle($c2, 'Sylhet Metro-Ga 13-8841', 'car', 'Honda', 'Vezel', 'Silver', 0, 1);
$addVehicle($c3, 'Sylhet Metro-Gha 15-2210', 'suv', 'Mitsubishi', 'Pajero Sport', 'Black', 0, 1);
$addVehicle($c3, 'Dhaka Metro-Ga 41-7720', 'car', 'BYD', 'Atto 3', 'Surf Blue', 1);
$addVehicle($c4, 'Sylhet Metro-Ga 12-6603', 'car', 'Toyota', 'Premio', 'Grey', 0, 1);
$addVehicle($c5, 'Sylhet Metro-Ga 14-3318', 'car', 'Nissan', 'X-Trail', 'Red', 0, 1);
$addVehicle($c6, 'Sylhet Metro-Ga 16-0047', 'microbus', 'Toyota', 'Noah', 'White', 0, 1);

$carModels = [['Toyota', 'Corolla'], ['Toyota', 'Allion'], ['Toyota', 'Premio'], ['Honda', 'Civic'], ['Honda', 'Grace'], ['Nissan', 'Sunny'], ['Suzuki', 'Swift'], ['Mitsubishi', 'Outlander'], ['Hyundai', 'Creta'], ['Toyota', 'Axio'], ['Proton', 'Saga'], ['MG', 'ZS EV']];
$bikeModels = [['Bajaj', 'Pulsar N160'], ['Honda', 'CB Hornet'], ['Suzuki', 'Gixxer'], ['TVS', 'Apache RTR'], ['Yamaha', 'R15']];
$colors = ['White', 'Black', 'Silver', 'Grey', 'Blue', 'Red', 'Maroon', 'Pearl White'];
foreach ($drivers as $i => $d) {
    if ($i % 5 === 4) {
        [$b, $m] = $bikeModels[$i % count($bikeModels)];
        $addVehicle($d, 'Sylhet Metro-La ' . (20 + $i % 9) . '-' . sprintf('%04d', 1000 + $i * 137), 'motorcycle', $b, $m, $colors[$i % 8], 0, 1);
    } else {
        [$b, $m] = $carModels[$i % count($carModels)];
        $type = $m === 'Outlander' || $m === 'Creta' ? 'suv' : 'car';
        $addVehicle($d, 'Sylhet Metro-Ga ' . (11 + $i % 8) . '-' . sprintf('%04d', 2000 + $i * 211), $type, $b, $m, $colors[$i % 8], $m === 'ZS EV' ? 1 : 0, 1);
    }
}
$vehicleById = [];
foreach ($vehicles as $v) {
    $vehicleById[$v['id']] = $v;
}

function compatible(array $v): array
{
    if ($v['vehicle_type'] === 'motorcycle') {
        return ['motorcycle'];
    }
    $t = ['normal', 'accessible', 'family', 'vip'];
    if ($v['is_ev']) {
        $t[] = 'ev';
    }
    return $t;
}

// =====================================================================
// BOOKINGS — tracked on an absolute minute timeline to avoid overlaps
// timeline minute = dayOffset*1440 + minuteOfDay  (for "day" bookings)
// "now" bookings use NOWMIN placeholder resolved at a nominal 13:00 today,
// with a safety gap (history ends ≤ 20:00, future starts ≥ 09:00 next day).
// =====================================================================
$slotBusy = [];
$vehicleBusy = [];
function free(array $busy, int $s, int $e): bool
{
    foreach ($busy as [$a, $b]) {
        if ($a < $e && $b > $s) {
            return false;
        }
    }
    return true;
}

$bookings = $payments = $cancellations = $reviews = [];
$bid = 0;
$pid = 0;
$rateOf = function (int $fid, string $type) use ($facilityDefs): int {
    return (int) ($facilityDefs[$fid - 1]['rates'][$type] ?? $facilityDefs[$fid - 1]['rates']['normal']);
};
$txn = function (string $prefix = 'DEMO'): string {
    return $prefix . '-' . strtoupper(substr(token(4), 0, 8));
};

/**
 * $when: ['day', dayOffset, startMinuteOfDay, durationMin] or ['now', startRelMin, durationMin]
 */
$makeBooking = function (int $vehicleId, int $slot, array $when, string $status, array $opt = []) use (&$bookings, &$payments, &$cancellations, &$reviews, &$bid, &$pid, &$slotBusy, &$vehicleBusy, $slots, $vehicleById, $rateOf, $txn, $admin) {
    if ($when[0] === 'day') {
        [, $d, $m, $dur] = $when;
        $abs = $d * 1440 + $m;
        $T = static fn (int $off) => day($d, $m + $off);
    } else {
        [, $rel, $dur] = $when;
        $abs = 13 * 60 + $rel; // nominal
        $T = static fn (int $off) => rel($rel + $off);
    }
    $absEnd = $abs + $dur;
    if (!free($slotBusy[$slot] ?? [], $abs - 15, $absEnd + 15) || !free($vehicleBusy[$vehicleId] ?? [], $abs - 30, $absEnd + 30)) {
        return null;
    }
    $s = $slots[$slot];
    $rate = $rateOf($s['facility_id'], $s['slot_type']);
    $amount = (int) round($rate * billed($dur) / 60);
    $userId = $vehicleById[$vehicleId]['user_id'];
    $bid++;
    $createdOff = -($opt['booked_before'] ?? mt_rand(30, 1800));
    $b = [
        'id' => $bid, 'booking_code' => code(), 'qr_token' => token(), 'user_id' => $userId, 'vehicle_id' => $vehicleId,
        'facility_id' => $s['facility_id'], 'slot_id' => $slot, 'start_time' => $T(0), 'end_time' => $T($dur),
        'duration_minutes' => $dur, 'hourly_rate' => $rate, 'base_amount' => $amount, 'overstay_amount' => 0, 'total_amount' => $amount,
        'status' => $status, 'payment_status' => 'paid', 'hold_expires_at' => null,
        'checked_in_at' => null, 'checked_out_at' => null, 'checked_in_by' => null, 'checked_out_by' => null,
        'actual_minutes' => null, 'overstay_minutes' => null, 'late_checkin' => 0, 'overstay_notified' => 0, 'reminder_sent' => 0,
        'notes' => null, 'created_at' => $T($createdOff),
    ];
    $partnerUser = in_array($s['facility_id'], [2, 5, 6], true) ? 3 : 2;
    $method = ['demo_bkash', 'demo_bkash', 'demo_nagad', 'demo_card'][mt_rand(0, 3)];
    $ref = $method === 'demo_card' ? '•••• ' . mt_rand(1000, 9999) : '01' . mt_rand(3, 9) . '****' . mt_rand(1000, 9999);
    $paidOff = $createdOff + mt_rand(1, 6);

    if ($status === 'expired') {
        $b['payment_status'] = mt_rand(0, 1) ? 'unpaid' : 'failed';
        if ($b['payment_status'] === 'failed') {
            $pid++;
            $payments[] = ['id' => $pid, 'booking_id' => $bid, 'user_id' => $userId, 'transaction_id' => $txn(), 'purpose' => 'booking', 'method' => 'demo_card', 'amount' => $amount, 'status' => 'failed', 'payer_reference' => '•••• 0002', 'failure_reason' => 'Card declined by the issuing bank (demo test card).', 'paid_at' => null, 'created_at' => $T($paidOff)];
        }
    } else {
        $pid++;
        $payments[] = ['id' => $pid, 'booking_id' => $bid, 'user_id' => $userId, 'transaction_id' => $txn(), 'purpose' => 'booking', 'method' => $method, 'amount' => $amount, 'status' => 'success', 'payer_reference' => $ref, 'failure_reason' => null, 'paid_at' => $T($paidOff), 'created_at' => $T($paidOff)];
    }

    if ($status === 'cancelled') {
        $hoursBefore = $opt['cancel_hours_before'] ?? mt_rand(1, 20);
        $pct = $hoursBefore >= 2 ? 100 : 50;
        $refund = (int) round($amount * $pct / 100);
        $b['payment_status'] = $pct >= 100 ? 'refunded' : 'partially_refunded';
        $cancellations[] = ['booking_id' => $bid, 'cancelled_by' => $userId, 'reason' => ['Plans changed', 'Meeting moved to another day', 'Found parking closer to the venue', 'Travelling by CNG instead'][mt_rand(0, 3)], 'refund_percent' => $pct, 'refund_amount' => $refund, 'created_at' => $T(-$hoursBefore * 60)];
        $pid++;
        $payments[] = ['id' => $pid, 'booking_id' => $bid, 'user_id' => $userId, 'transaction_id' => $txn('RFND'), 'purpose' => 'refund', 'method' => 'refund_original', 'amount' => $refund, 'status' => 'success', 'payer_reference' => null, 'failure_reason' => "Cancellation refund ({$pct}%)", 'paid_at' => $T(-$hoursBefore * 60), 'created_at' => $T(-$hoursBefore * 60)];
    }
    if (in_array($status, ['active', 'completed'], true)) {
        $inOff = $opt['in_off'] ?? mt_rand(-10, 12);
        $b['checked_in_at'] = $T($inOff);
        $b['checked_in_by'] = $partnerUser;
        $b['late_checkin'] = $inOff > 15 ? 1 : 0;
    }
    if ($status === 'active' && ($opt['overstay'] ?? false)) {
        $b['overstay_notified'] = 1;
    }
    if ($status === 'completed') {
        $outOff = $dur + ($opt['out_extra'] ?? mt_rand(-40, 8));
        $inOff = $opt['in_off'] ?? 0;
        $b['checked_out_at'] = $T($outOff);
        $b['checked_out_by'] = $partnerUser;
        $b['actual_minutes'] = max(5, $outOff - $inOff);
        $over = max(0, $outOff - $dur);
        $b['overstay_minutes'] = $over;
        if ($over > 10) {
            $oAmt = (int) round($rate * 1.5 * (ceil($over / 30) * 30) / 60);
            $b['overstay_amount'] = $oAmt;
            $b['total_amount'] = $amount + $oAmt;
            $pid++;
            $payments[] = ['id' => $pid, 'booking_id' => $bid, 'user_id' => $userId, 'transaction_id' => $txn(), 'purpose' => 'overstay', 'method' => mt_rand(0, 1) ? 'cash' : 'demo_bkash', 'amount' => $oAmt, 'status' => 'success', 'payer_reference' => null, 'failure_reason' => null, 'paid_at' => $T($outOff + 2), 'created_at' => $T($outOff)];
        }
        if (($opt['review'] ?? (mt_rand(1, 100) <= 45))) {
            $ratingPool = [5, 5, 4, 4, 4, 5, 3, 4, 5, 2];
            $rating = $opt['rating'] ?? $ratingPool[mt_rand(0, 9)];
            $comments = [
                5 => ['Booked from the office, drove straight in. Exactly what Sylhet needed.', 'Staff scanned the QR in seconds. Slot was empty and waiting.', 'Smooth experience, clean basement and easy exit.'],
                4 => ['Good parking, a bit tight on the ramp but the reserved slot was ready.', 'Convenient and fairly priced. Signage could be better.', 'Worked well, check-in took a minute because of the queue.'],
                3 => ['Okay overall. Guard did not know about the app at first.', 'Fine, but the EV charger was slow.'],
                2 => ['Someone was parked in my slot, staff moved me to another one quickly but it was annoying.'],
            ];
            $pool = $comments[$rating] ?? $comments[4];
            $reviews[] = ['booking_id' => $bid, 'user_id' => $userId, 'facility_id' => $s['facility_id'], 'rating' => $rating, 'comment' => $pool[mt_rand(0, count($pool) - 1)], 'created_at' => $T($outOff + mt_rand(30, 600))];
        }
    }
    if ($status === 'confirmed' && $when[0] === 'now' && $when[1] <= 60) {
        $b['reminder_sent'] = 1;
    }
    $bookings[] = $b;
    $slotBusy[$slot][] = [$abs, $absEnd];
    $vehicleBusy[$vehicleId][] = [$abs, $absEnd];
    return $bid;
};

$approvedFacilities = [1, 2, 3, 4, 5, 6, 9];
$bookableSlots = function (int $fid, array $vehicle) use ($slotsByFacility, $slots): array {
    $ok = compatible($vehicle);
    return array_values(array_filter($slotsByFacility[$fid], static fn ($sid) => $slots[$sid]['is_reservable'] && $slots[$sid]['status'] === 'active' && in_array($slots[$sid]['slot_type'], $ok, true)));
};
$facilityHours = function (int $fid) use ($facilityDefs): array {
    $f = $facilityDefs[$fid - 1];
    if ($f['h24']) {
        return [7 * 60, 20 * 60];
    }
    return [max(7 * 60, (int) substr($f['open'], 0, 2) * 60), min(20 * 60, (int) substr($f['close'], 0, 2) * 60)];
};

// --- 1) The demo customer's own story -----------------------------------
// Active right now at Blue Water (normal slot G-A05).
$custSlotActive = $slotsByFacility[1][array_search('G-A05', array_map(static fn ($id) => $slots[$id]['slot_code'], $slotsByFacility[1]), true)];
$makeBooking($custCar, $custSlotActive, ['now', -55, 180], 'active', ['in_off' => 4, 'booked_before' => 200]);
// Upcoming tomorrow at the airport and in 3 days at the City Corporation (motorcycle).
$makeBooking($custCar, $slotsByFacility[4][3], ['day', 1, 9 * 60 + 30, 300], 'confirmed', ['booked_before' => 300]);
$makeBooking($custBike, $bookableSlots(3, $vehicleById[$custBike])[2], ['day', 3, 10 * 60, 240], 'confirmed', ['booked_before' => 120]);
// History
$makeBooking($custCar, $slotsByFacility[1][5], ['day', -2, 17 * 60, 120], 'completed', ['review' => true, 'rating' => 5, 'out_extra' => 25]);
$makeBooking($custCar, $slotsByFacility[2][6], ['day', -5, 10 * 60, 90], 'completed', ['review' => true, 'rating' => 4, 'out_extra' => -20]);
$makeBooking($custCar, $slotsByFacility[3][1], ['day', -8, 9 * 60, 480], 'completed', ['review' => false, 'out_extra' => -5]);
$makeBooking($custCar, $slotsByFacility[5][2], ['day', -11, 19 * 60, 120], 'cancelled', ['cancel_hours_before' => 6]);
$makeBooking($custCar, $slotsByFacility[1][9], ['day', -13, 15 * 60, 60], 'expired');

// --- 2) Platform history: last 30 days ------------------------------------
$allVehicleIds = array_values(array_map(static fn ($v) => $v["id"], array_filter($vehicles, static fn ($v) => $v["user_id"] !== $c6)));
$demand = [1 => 9, 2 => 6, 3 => 5, 4 => 6, 5 => 3, 6 => 4, 9 => 5];
for ($d = -30; $d <= -1; $d++) {
    foreach ($approvedFacilities as $fid) {
        $n = $demand[$fid] + mt_rand(-2, 2) + (in_array((int) date('N', strtotime("$d days")), [5, 6], true) ? 2 : 0);
        [$open, $close] = $facilityHours($fid);
        for ($k = 0; $k < $n; $k++) {
            $vehId = $allVehicleIds[mt_rand(0, count($allVehicleIds) - 1)];
            if ($vehId === $custCar || $vehId === $custBike) {
                continue;
            }
            $candidates = $bookableSlots($fid, $vehicleById[$vehId]);
            if (!$candidates) {
                continue;
            }
            $dur = [60, 90, 120, 120, 180, 240, 60, 150][mt_rand(0, 7)];
            $startMin = mt_rand((int) ($open / 30), (int) (($close - $dur) / 30)) * 30;
            if ($startMin < $open) {
                continue;
            }
            $roll = mt_rand(1, 100);
            $status = $roll <= 82 ? 'completed' : ($roll <= 90 ? 'cancelled' : ($roll <= 95 ? 'no_show' : 'expired'));
            $makeBooking($vehId, $candidates[mt_rand(0, count($candidates) - 1)], ['day', $d, $startMin, $dur], $status);
        }
    }
}

// --- 3) Right now: active bookings so the live dashboards have data ------
$activeShare = [1 => 0.42, 2 => 0.45, 3 => 0.4, 4 => 0.38, 5 => 0.35, 6 => 0.3, 9 => 0.35];
$activeSlots = [$custSlotActive => true];
foreach ($approvedFacilities as $fid) {
    $target = (int) round(count($slotsByFacility[$fid]) * $activeShare[$fid] * 0.7);
    $made = 0;
    $tries = 0;
    while ($made < $target && $tries++ < 400) {
        $vehId = $allVehicleIds[mt_rand(0, count($allVehicleIds) - 1)];
        if ($vehId === $custCar || $vehId === $custBike) {
            continue;
        }
        $cands = $bookableSlots($fid, $vehicleById[$vehId]);
        if (!$cands) {
            continue;
        }
        $slot = $cands[mt_rand(0, count($cands) - 1)];
        $start = -mt_rand(2, 30) * 5;
        $dur = [120, 180, 180, 240, 150][mt_rand(0, 4)];
        if ($start + $dur < 20) {
            continue;
        }
        if ($makeBooking($vehId, $slot, ['now', $start, $dur], 'active', ['in_off' => mt_rand(-5, 10)])) {
            $activeSlots[$slot] = true;
            $made++;
        }
    }
    // Upcoming confirmed bookings in the next hours.
    $made = 0;
    $tries = 0;
    while ($made < 4 && $tries++ < 200) {
        $vehId = $allVehicleIds[mt_rand(0, count($allVehicleIds) - 1)];
        if ($vehId === $custCar || $vehId === $custBike) {
            continue;
        }
        $cands = $bookableSlots($fid, $vehicleById[$vehId]);
        $slot = $cands ? $cands[mt_rand(0, count($cands) - 1)] : null;
        if ($slot && !isset($activeSlots[$slot]) && $makeBooking($vehId, $slot, ['now', mt_rand(4, 40) * 5, [60, 120, 180][mt_rand(0, 2)]], 'confirmed')) {
            $made++;
        }
    }
    // Future days
    for ($d = 1; $d <= 4; $d++) {
        for ($k = 0; $k < mt_rand(1, 3); $k++) {
            $vehId = $allVehicleIds[mt_rand(0, count($allVehicleIds) - 1)];
            if ($vehId === $custCar || $vehId === $custBike) {
                continue;
            }
            $cands = $bookableSlots($fid, $vehicleById[$vehId]);
            if ($cands) {
                $makeBooking($vehId, $cands[mt_rand(0, count($cands) - 1)], ['day', $d, mt_rand(20, 34) * 30, [60, 120, 180][mt_rand(0, 2)]], 'confirmed');
            }
        }
    }
}
// One overstay in progress at Blue Water (ended 25 min ago, still parked).
foreach ($bookableSlots(1, $vehicleById[$allVehicleIds[5]]) as $cand) {
    if (!isset($activeSlots[$cand]) && $makeBooking($allVehicleIds[5], $cand, ['now', -205, 180], 'active', ['in_off' => 3, 'overstay' => true])) {
        $activeSlots[$cand] = true;
        break;
    }
}

// =====================================================================
// PHYSICAL OCCUPANCY (what the simulated sensors currently report)
// =====================================================================
$readings = [];
foreach ($slots as $id => &$s) {
    if (!in_array($s['facility_id'], $approvedFacilities, true)) {
        $s['occupancy_state'] = 'unknown';
        $s['occupancy_source'] = null;
        $s['occupancy_updated_at'] = null;
        continue;
    }
    if (isset($activeSlots[$id])) {
        $s['occupancy_state'] = 'occupied';
    } elseif (!$s['is_reservable'] && $s['slot_type'] !== 'emergency') {
        $s['occupancy_state'] = mt_rand(1, 100) <= 55 ? 'occupied' : 'empty';
    } elseif ($s['status'] === 'active' && mt_rand(1, 100) <= 6) {
        $s['occupancy_state'] = 'occupied'; // drive-in customers in unreserved spaces
    }
}
unset($s);
$sensorBySlot = [];
foreach ($sensors as $se) {
    $sensorBySlot[$se['slot_id']] = $se;
}
foreach ($slots as $id => $s) {
    if (!isset($sensorBySlot[$id]) || $s['occupancy_state'] === 'unknown') {
        continue;
    }
    $se = $sensorBySlot[$id];
    $occ = $s['occupancy_state'] === 'occupied';
    $flags = 0x10 | ($occ ? 1 : 0);
    $readings[] = ['sensor_id' => $se['id'], 'slot_id' => $id, 'is_occupied' => $occ ? 1 : 0, 'battery' => $se['battery_percent'], 'rssi' => $se['last_rssi'], 'snr' => $se['last_snr'], 'source' => 'simulator',
        'raw_payload' => strtoupper(sprintf('%02x%02x%04x', $flags, $se['battery_percent'], $occ ? mt_rand(180, 420) : mt_rand(2, 25))), 'received_at' => rel(-mt_rand(1, 4))];
}
// Facility 7 is pending, no data yet; one low-battery sensor for the health widget.
$sensors[5]['battery_percent'] = 14;

// =====================================================================
// COMPLAINTS, INCIDENTS, NOTIFICATIONS, ACTIVITY
// =====================================================================
$findBooking = static function (int $userId, string $status) use ($bookings): ?array {
    foreach ($bookings as $b) {
        if ($b['user_id'] === $userId && $b['status'] === $status) {
            return $b;
        }
    }
    return null;
};
$custCompleted = $findBooking($customer, 'completed');
$complaints = [
    ['user_id' => $customer, 'booking_id' => $custCompleted['id'] ?? null, 'facility_id' => 1, 'category' => 'wrong_charge', 'subject' => 'Overstay charge seems too high', 'description' => 'I was charged for overstay although the exit queue at the ramp took about 15 minutes. Please review.', 'status' => 'in_review', 'admin_response' => 'Thanks Tanvir, we are checking the exit-gate logs with the car park and will update you within 24 hours.', 'handled_by' => $admin, 'resolved_at' => null, 'created_at' => day(-2, 21 * 60), 'updated_at' => day(-1, 10 * 60)],
    ['user_id' => $c2, 'booking_id' => null, 'facility_id' => 1, 'category' => 'slot_occupied', 'subject' => 'Another car was in my reserved slot', 'description' => 'When I arrived a different car was parked in my slot. The guard moved me to another slot but it took a while.', 'status' => 'resolved', 'admin_response' => 'Sorry for the trouble. The partner logged the incident and we have added a 50% credit as goodwill (demo).', 'handled_by' => $admin, 'resolved_at' => day(-6, 13 * 60), 'created_at' => day(-7, 19 * 60), 'updated_at' => day(-6, 13 * 60)],
    ['user_id' => $c3, 'booking_id' => null, 'facility_id' => 4, 'category' => 'facility_issue', 'subject' => 'EV charger not working', 'description' => 'The EV charger at the airport lot (E02) showed an error and did not start charging.', 'status' => 'open', 'admin_response' => null, 'handled_by' => null, 'resolved_at' => null, 'created_at' => day(-1, 16 * 60), 'updated_at' => day(-1, 16 * 60)],
    ['user_id' => $c4, 'booking_id' => null, 'facility_id' => null, 'category' => 'app_problem', 'subject' => 'Could not find booking on old phone', 'description' => 'My phone died. Used the Find my booking page with my booking ID and phone number — worked, just letting you know it was helpful!', 'status' => 'resolved', 'admin_response' => 'Glad it helped! Closing this ticket.', 'handled_by' => $admin, 'resolved_at' => day(-3, 11 * 60), 'created_at' => day(-4, 18 * 60), 'updated_at' => day(-3, 11 * 60)],
];
$incidentSlot = $slotsByFacility[1][2];
$incidents = [
    ['facility_id' => 1, 'slot_id' => $incidentSlot, 'booking_id' => null, 'incident_type' => 'unauthorized_parking', 'plate_seen' => 'Sylhet Metro-Ga 19-7731', 'notes' => 'Unbooked car in a reserved space during the evening peak. Owner asked to move.', 'status' => 'resolved', 'reported_by' => $pUser1, 'resolved_at' => day(-3, 19 * 60 + 40), 'created_at' => day(-3, 19 * 60 + 5)],
    ['facility_id' => 4, 'slot_id' => $slotsByFacility[4][40], 'booking_id' => null, 'incident_type' => 'sensor_fault', 'plate_seen' => null, 'notes' => 'Sensor reported occupied with no vehicle present; battery replaced.', 'status' => 'open', 'reported_by' => $pUser1, 'resolved_at' => null, 'created_at' => day(-1, 9 * 60)],
];
$notifications = [
    ['user_id' => $customer, 'type' => 'checked_in', 'title' => 'Checked in', 'message' => 'You are checked in at Blue Water Shopping City Parking, slot G-A05.', 'link' => 'customer/bookings.php?tab=active', 'is_read' => 0, 'created_at' => rel(-51)],
    ['user_id' => $customer, 'type' => 'booking_confirmed', 'title' => 'Booking confirmed', 'message' => 'Your Osmani International Airport Parking booking for tomorrow is confirmed.', 'link' => 'customer/bookings.php?tab=upcoming', 'is_read' => 0, 'created_at' => rel(-300)],
    ['user_id' => $customer, 'type' => 'complaint_update', 'title' => 'Complaint update', 'message' => 'Your complaint "Overstay charge seems too high" is being reviewed.', 'link' => 'customer/complaints.php', 'is_read' => 1, 'created_at' => day(-1, 600)],
    ['user_id' => $pUser1, 'type' => 'new_booking', 'title' => 'New booking', 'message' => 'A new booking was made for Osmani International Airport Parking tomorrow morning.', 'link' => 'partner/bookings.php', 'is_read' => 0, 'created_at' => rel(-300)],
    ['user_id' => $pUser1, 'type' => 'overstay', 'title' => 'Overstay detected', 'message' => 'A booking at Blue Water Shopping City Parking is past its end time and not checked out.', 'link' => 'partner/occupancy.php?facility=1', 'is_read' => 0, 'created_at' => rel(-24)],
    ['user_id' => $pUser1, 'type' => 'facility_submitted', 'title' => 'Car park submitted', 'message' => 'Latif Center Parking was sent for admin approval.', 'link' => 'partner/facilities.php', 'is_read' => 1, 'created_at' => day(-1, 830)],
    ['user_id' => $admin, 'type' => 'partner_application', 'title' => 'New partner application', 'message' => 'Bondor Events & Convention Co. (Demo) applied to become a parking partner.', 'link' => 'admin/users.php?role=partner', 'is_read' => 0, 'created_at' => day(-2, 905)],
    ['user_id' => $admin, 'type' => 'facility_submitted', 'title' => 'Car park awaiting approval', 'message' => 'Latif Center Parking is waiting for approval.', 'link' => 'admin/facilities.php?status=pending', 'is_read' => 0, 'created_at' => day(-1, 830)],
    ['user_id' => $admin, 'type' => 'complaint', 'title' => 'New complaint', 'message' => 'EV charger not working — Osmani International Airport Parking.', 'link' => 'admin/complaints.php', 'is_read' => 0, 'created_at' => day(-1, 16 * 60)],
];
$activity = [
    ['user_id' => $admin, 'action' => 'partner.approved', 'entity_type' => 'partner', 'entity_id' => 1, 'details' => 'Surma Parking Services Ltd. (Demo)', 'ip_address' => '127.0.0.1', 'created_at' => day(-148, 640)],
    ['user_id' => $admin, 'action' => 'partner.approved', 'entity_type' => 'partner', 'entity_id' => 2, 'details' => 'Sylhet Care & Hospitality Group (Demo)', 'ip_address' => '127.0.0.1', 'created_at' => day(-138, 700)],
    ['user_id' => $admin, 'action' => 'user.suspended', 'entity_type' => 'user', 'entity_id' => $c6, 'details' => 'Repeated unauthorised parking reported by partners', 'ip_address' => '127.0.0.1', 'created_at' => day(-9, 660)],
    ['user_id' => $pUser1, 'action' => 'facility.submitted', 'entity_type' => 'facility', 'entity_id' => 7, 'details' => 'Latif Center Parking', 'ip_address' => '127.0.0.1', 'created_at' => day(-1, 830)],
    ['user_id' => $pUser3, 'action' => 'partner.applied', 'entity_type' => 'partner', 'entity_id' => 3, 'details' => 'Bondor Events & Convention Co. (Demo)', 'ip_address' => '127.0.0.1', 'created_at' => day(-2, 905)],
    ['user_id' => $pUser1, 'action' => 'incident.logged', 'entity_type' => 'slot', 'entity_id' => $incidentSlot, 'details' => 'Unauthorised parking', 'ip_address' => '127.0.0.1', 'created_at' => day(-3, 19 * 60 + 5)],
];
$favorites = [
    ['user_id' => $customer, 'facility_id' => 1, 'created_at' => day(-20, 700)],
    ['user_id' => $customer, 'facility_id' => 4, 'created_at' => day(-10, 700)],
];
$settings = [];
foreach (Setting::DEFAULTS as $k => [$v, $label, $desc]) {
    $settings[] = ['setting_key' => $k, 'setting_value' => $v, 'label' => $label, 'description' => $desc];
}
$settings[] = ['setting_key' => 'maintenance_last_run', 'setting_value' => '2000-01-01 00:00:00', 'label' => 'Maintenance last run', 'description' => 'Internal: last automatic lifecycle run.'];

// =====================================================================
// WRITE THE FILE
// =====================================================================
$schema = file_get_contents(WP_ROOT . '/database/schema.sql');
$sql = <<<SQL
-- =====================================================================
--  WANNA PARK — Smart Parking Reservation & Management Platform
--  Complete database: schema + demo data
--
--  Import in phpMyAdmin:  Import tab → choose this file → Import/Go.
--  It creates the database `wanna_park` automatically.
--
--  Demo logins (password in brackets):
--    Admin     admin@wannapark.test     (Admin@123)
--    Partner   partner@wannapark.test   (Partner@123)
--    Customer  customer@wannapark.test  (Customer@123)
--
--  Car parks are named after real places in Sylhet, but their spaces, prices,
--  bookings and reviews, and all partners, people, vehicles and payments, are
--  FICTIONAL SAMPLE DATA for demonstration. Payments are simulated.
--  Times are relative to the moment you import, so the demo always has
--  live, upcoming and past bookings.
--  Generated by database/seed_generator.php
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `wanna_park` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `wanna_park`;

SET time_zone = '+06:00';
SET @wp_now := DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:00'), INTERVAL MINUTE(NOW()) % 5 MINUTE);

SQL;
$sql .= preg_replace('/^--.*\n/m', '', $schema, 0) . "\n";
$sql .= "-- ===================================================================== DEMO DATA\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
$sql .= rows('users', $users);
$sql .= rows('parking_partners', $partners);
$sql .= rows('parking_facilities', $facilities);
$sql .= rows('facility_amenities', $amenities);
$sql .= rows('facility_rates', $rates);
$sql .= rows('parking_slots', array_values($slots));
$sql .= rows('sensors', $sensors);
$sql .= rows('vehicles', $vehicles);
$sql .= rows('bookings', $bookings);
$sql .= rows('payments', $payments);
$sql .= rows('cancellations', $cancellations);
$sql .= rows('reviews', $reviews);
$sql .= rows('sensor_readings', $readings);
$sql .= rows('complaints', $complaints);
$sql .= rows('slot_incidents', $incidents);
$sql .= rows('notifications', $notifications);
$sql .= rows('activity_logs', $activity);
$sql .= rows('favorites', $favorites);
$sql .= rows('settings', $settings);
$sql .= <<<'SQL'
-- Demo bookings for later must have been made before now, never in the future.
UPDATE `payments` p JOIN `bookings` b ON b.id = p.booking_id
   SET p.paid_at = DATE_SUB(p.paid_at, INTERVAL TIMESTAMPDIFF(MINUTE, @wp_now, b.created_at) + 300 + MOD(b.id * 37, 600) MINUTE),
       p.created_at = DATE_SUB(p.created_at, INTERVAL TIMESTAMPDIFF(MINUTE, @wp_now, b.created_at) + 300 + MOD(b.id * 37, 600) MINUTE)
 WHERE b.created_at > DATE_SUB(@wp_now, INTERVAL 10 MINUTE);
UPDATE `bookings` SET created_at = DATE_SUB(@wp_now, INTERVAL 300 + MOD(id * 37, 600) MINUTE)
 WHERE created_at > DATE_SUB(@wp_now, INTERVAL 10 MINUTE);
UPDATE `reviews` SET created_at = @wp_now WHERE created_at > @wp_now;

SQL;
$sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

$target = $argv[1] ?? WP_ROOT . '/sql/wanna_park.sql';
file_put_contents($target, $sql);
fwrite(STDOUT, sprintf(
    "Wrote %s\n  users %d · partners %d · facilities %d · slots %d · sensors %d · vehicles %d · bookings %d · payments %d · reviews %d\n",
    $target, count($users), count($partners), count($facilities), count($slots), count($sensors), count($vehicles), count($bookings), count($payments), count($reviews)
));
