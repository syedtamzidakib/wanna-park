<?php
require __DIR__ . '/includes/bootstrap.php';

$facility = Facility::findPublic(input_int('id'));
if (!$facility) {
    abort(404, 'This car park does not exist or is not accepting bookings right now.');
}
$fid = (int) $facility['id'];
$stats = Facility::stats($fid);
$rates = Facility::rates($fid);
$amenities = Facility::amenities($fid);
$rating = Facility::rating($fid);
$reviews = Database::fetchAll(
    'SELECT r.*, u.full_name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.facility_id = :f ORDER BY r.created_at DESC LIMIT 6',
    ['f' => $fid]
);
$slotTypeCounts = [];
foreach (Slot::forFacility($fid) as $s) {
    if ($s['status'] !== 'disabled') {
        $slotTypeCounts[$s['slot_type']] = ($slotTypeCounts[$s['slot_type']] ?? 0) + 1;
    }
}
$floors = array_keys(Slot::byFloor(Slot::forFacility($fid)));

$user = current_user();
$vehicles = ($user && $user['role'] === 'customer') ? Vehicle::forUser((int) $user['id']) : [];
$isFav = $user && $user['role'] === 'customer' && Database::value('SELECT COUNT(*) FROM favorites WHERE user_id = :u AND facility_id = :f', ['u' => (int) $user['id'], 'f' => $fid]);

// Pre-fill the time window (from search, or the next quarter hour)
$defStart = round_up_quarter(now()->modify('+20 minutes'));
// If the car park is closed then, suggest its next opening time instead.
if (!Facility::isOpenFor($facility, $defStart, $defStart->modify('+2 hours'))) {
    $open = substr((string) $facility['opening_time'], 0, 5);
    $todayOpen = new DateTimeImmutable($defStart->format('Y-m-d') . ' ' . $open);
    $defStart = $todayOpen > $defStart ? $todayOpen : $todayOpen->modify('+1 day');
}
$date = (string) input('date', $defStart->format('Y-m-d'));
$start = (string) input('start', $defStart->format('H:i'));
$duration = input_int('duration', 120);
$selectedVehicle = input_int('vehicle', $vehicles ? (int) $vehicles[0]['id'] : 0);

page_title($facility['name']);
$navActive = 'search';
$withMap = true;
$bodyClass = 'has-book-bar';
require __DIR__ . '/includes/header.php';
?>
<div class="container">
  <div class="row-between mt-3">
    <div>
      <a class="muted small" href="<?= e(url('search.php')) ?>"><?= icon('arrow-left', 14) ?> All car parks</a>
      <h1 class="mt-1 mb-0" style="font-size:2.1rem;letter-spacing:-0.035em"><?= e($facility['name']) ?></h1>
      <div class="facility-meta" style="font-size:.9rem">
        <span><?= icon(facility_type_icon($facility['facility_type']), 15) ?> <?= e(facility_type_label($facility['facility_type'])) ?></span>
        <span><?= icon('map-pin', 15) ?> <?= e($facility['address']) ?></span>
        <span><?= icon('clock', 15) ?> <?= e(Facility::hoursLabel($facility)) ?></span>
        <?php if ($rating['avg'] !== null): ?><span><?= stars($rating['avg'], 14) ?> <?= e((string) $rating['avg']) ?> · <?= (int) $rating['count'] ?> reviews</span><?php endif; ?>
      </div>
    </div>
    <div class="row">
      <?php if ($user && $user['role'] === 'customer'): ?>
        <button class="btn btn-outline btn-sm" type="button" id="fav-btn" data-facility="<?= $fid ?>" aria-pressed="<?= $isFav ? 'true' : 'false' ?>"><?= icon('heart', 16) ?> <span><?= $isFav ? 'Saved' : 'Save' ?></span></button>
      <?php endif; ?>
      <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination=<?= e($facility['latitude'] . ',' . $facility['longitude']) ?>"><?= icon('navigation', 16) ?> Directions</a>
    </div>
  </div>

  <div class="grid grid-main facility-layout mt-3 mb-4">
  <div class="facility-hero<?= empty($facility['image_path']) ? ' no-photo' : '' ?>">
    <?= facility_thumb($facility) ?>
    <div class="mini-map"><div id="map"></div></div>
  </div>

    <aside class="book-panel">
        <form class="card book-form" method="post" action="<?= e(url('customer/book.php')) ?>" id="book-form">
          <?= csrf_field() ?>
          <input type="hidden" name="facility_id" value="<?= $fid ?>">
          <input type="hidden" name="slot_id" id="slot_id" value="">
          <div class="book-part book-when">
          <h2>When are you parking?</h2>
          <div class="form-row">
            <div class="field"><label for="date">Date</label><input class="input" type="date" id="date" name="date" value="<?= e($date) ?>" min="<?= e(now()->format('Y-m-d')) ?>" max="<?= e(now()->modify('+' . Setting::int('max_advance_days') . ' days')->format('Y-m-d')) ?>"></div>
            <div class="field"><label for="start">Arrive at</label><input class="input" type="time" id="start" name="start" step="300" value="<?= e($start) ?>"></div>
          </div>
          <div class="field"><label for="duration">How long?</label>
            <select class="input" id="duration" name="duration">
              <?php foreach (duration_options() as $m => $l): ?><option value="<?= $m ?>" <?= $m === $duration ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php if ($user && $user['role'] === 'customer'): ?>
            <?php if ($vehicles): ?>
              <div class="field"><label for="vehicle_id">Vehicle</label>
                <select class="input" id="vehicle_id" name="vehicle_id">
                  <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $v['id'] === $selectedVehicle ? 'selected' : '' ?>><?= e(Vehicle::describe($v)) ?> (<?= e(vehicle_type_label($v['vehicle_type'])) ?><?= $v['is_ev'] ? ', EV' : '' ?>)</option><?php endforeach; ?>
                </select>
              </div>
            <?php else: ?>
              <div class="alert alert-warning"><?= icon('car', 18) ?><div>Add a vehicle first — every booking is linked to a plate number. <a class="link" data-keep="customer/vehicles.php" href="<?= e(url('customer/vehicles.php', ['return' => 'facility.php?id=' . $fid])) ?>">Add vehicle</a></div></div>
            <?php endif; ?>
          <?php endif; ?>

          </div>
          <div class="book-part book-sum">
          <div class="selected-slot" id="selected-slot">
            <span class="vehicle-icon"><?= icon('parking', 22) ?></span>
            <div class="grow"><div class="code" id="sel-code">No space selected</div><div class="muted small" id="sel-type">Tap a green space on the map</div></div>
          </div>
          <div class="quote mb-2" id="quote" hidden>
            <div class="quote-row"><span id="q-rate"></span><span id="q-billed"></span></div>
            <div class="quote-row quote-total"><span>Total</span><span id="q-total"></span></div>
            <p class="hint mb-0">Billed in <?= Setting::int('billing_block_minutes') ?>-minute blocks · price set by the car park.</p>
          </div>

          <?php if (!$user): ?>
            <a class="btn btn-lg btn-block book-go" id="book-link" data-short="Log in to book" data-keep="login.php" href="<?= e(url('login.php', ['return' => 'facility.php?id=' . $fid])) ?>">Log in to book</a>
            <p class="hint text-center">No account? <a class="link" data-keep="register.php" href="<?= e(url('register.php', ['return' => 'facility.php?id=' . $fid])) ?>">Sign up free</a></p>
          <?php elseif ($user['role'] !== 'customer'): ?>
            <div class="alert alert-info"><?= icon('info', 18) ?><div>You are signed in as a <?= e($user['role']) ?>. Use a customer account to make bookings.</div></div>
          <?php elseif (!$vehicles): ?>
            <a class="btn btn-brand btn-lg btn-block book-go" id="book-link" data-short="Add vehicle" data-keep="customer/vehicles.php" href="<?= e(url('customer/vehicles.php', ['return' => 'facility.php?id=' . $fid])) ?>">Add your vehicle to continue</a>
          <?php else: ?>
            <button class="btn btn-brand btn-lg btn-block book-go" type="submit" id="book-btn" disabled>Continue to payment</button>
            <p class="hint text-center">The space is held for <?= Setting::int('payment_hold_minutes') ?> minutes while you pay.</p>
          <?php endif; ?>
          </div>
        </form>
      <div class="card mt-2 price-card">
        <h3>Prices</h3>
        <table class="rate-table">
          <?php foreach ($rates as $type => $rate): if (in_array($type, Slot::NON_BOOKABLE_TYPES, true)) { continue; } ?>
            <tr><td><?= icon(slot_type_icon($type), 14) ?> <?= e(slot_type_label($type)) ?> <span class="muted small">· <?= (int) ($slotTypeCounts[$type] ?? 0) ?> spaces</span></td><td><?= e(money($rate)) ?>/h</td></tr>
          <?php endforeach; ?>
        </table>
        <p class="hint">Grace period <?= Setting::int('grace_period_minutes') ?> min · free cancellation until <?= Setting::int('free_cancel_hours') ?>h before · overstay <?= e(Setting::get('overstay_rate_multiplier')) ?>× rate.</p>
      </div>
    </aside>
    <div class="stack">
      <section class="card" id="slots">
        <div class="card-head">
          <div><h2>Choose your space</h2><p class="card-sub" id="window-label">Pick a time to see which spaces are free.</p></div>
          <span class="badge badge-grey" id="summary"></span>
        </div>
        <div id="warnings"></div>
        <div class="floor-tabs" id="floor-tabs">
          <?php foreach ($floors as $i => $fl): ?><button type="button" data-floor="<?= e($fl) ?>" class="<?= $i === 0 ? 'active' : '' ?>"><?= e(Slot::floorName($fl)) ?></button><?php endforeach; ?>
        </div>
        <div id="slot-map"><div class="lot"><p style="color:#a3a3ab;margin:0">Loading spaces…</p></div></div>
        <noscript><div class="alert alert-warning mt-2">Please enable JavaScript to pick a parking space.</div></noscript>
        <div class="slot-legend">
          <span><i style="background:#0f5c3a;border:2px solid #18a565"></i>Available</span>
          <span><i style="background:#5a4310"></i>Reserved</span>
          <span><i style="background:#5b1c20"></i>Occupied now</span>
          <span><i style="background:#34353a;border:1px dashed #777"></i>Not for your vehicle</span>
          <span><i style="background:#34353a"></i>Not bookable</span>
        </div>
      </section>

      <section class="card about-card"><h2>About this car park</h2><?php if ($facility['description']): ?><p><?= nl2br(e($facility['description'])) ?></p><?php endif; ?>
        <p class="muted small mb-0"><?= icon('radio', 14) ?> Live from sensors at <?= e(fmt_time(now())) ?>: <?= (int) $stats['occupied'] ?> of <?= (int) $stats['total'] ?> spaces have a car in them.</p>
        <?php if ($amenities): ?><div class="amenities mt-2"><?php foreach ($amenities as $a): ?><span class="tag"><?= icon(['cctv' => 'cctv', 'security_guard' => 'shield', 'covered' => 'umbrella', 'ev_charging' => 'plug', 'wheelchair_access' => 'accessible', 'washroom' => 'droplet', 'lift' => 'elevator', 'car_wash' => 'droplet', 'valet' => 'key', 'open_24h' => 'clock'][$a] ?? 'check', 14) ?> <?= e(amenity_label($a)) ?></span><?php endforeach; ?></div><?php endif; ?>
      </section>

      <section class="card reviews-card">
        <div class="card-head"><h2>Reviews</h2><?php if ($rating['avg'] !== null): ?><span><?= stars($rating['avg'], 16) ?></span><?php endif; ?></div>
        <?php if (!$reviews): ?><p class="muted mb-0">No reviews yet. Customers can review after a completed booking.</p><?php endif; ?>
        <div class="divider-list">
          <?php foreach ($reviews as $r): ?>
            <div style="padding:14px 0">
              <div class="row-between"><strong><?= e($r['full_name']) ?></strong><span class="row" style="gap:8px"><?= stars((float) $r['rating'], 13) ?><span class="muted small"><?= e(time_ago($r['created_at'])) ?></span></span></div>
              <?php if ($r['comment']): ?><p class="mb-0 mt-1"><?= e($r['comment']) ?></p><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    </div>
  </div>
</div>
<?php if (!$user || $user['role'] === 'customer'): ?>
<div class="book-bar" id="book-bar">
  <div class="grow"><strong id="bar-title">Pick a space</strong><span id="bar-sub">Tap a green space on the map</span></div>
  <button class="btn btn-brand" type="button" id="bar-go">See spaces</button>
</div>
<?php endif; ?>
<?php
$scripts = ['vendor/leaflet/leaflet.js', 'js/booking.js'];
$inlineScript = '<script>document.addEventListener("DOMContentLoaded",function(){
var m=WP.map(document.getElementById("map"),{zoom:16,center:[' . (float) $facility['latitude'] . ',' . (float) $facility['longitude'] . ']});
if(m){WP.marker(m,' . (float) $facility['latitude'] . ',' . (float) $facility['longitude'] . ',"P","",' . json_encode('<strong>' . e($facility['name']) . '</strong>') . ',"Here");}
WPBooking.init({facility:' . $fid . ',slot:' . input_int('slot') . '});});</script>';
require __DIR__ . '/includes/footer.php';
