<?php
require __DIR__ . '/includes/bootstrap.php';

$facilities = Facility::search([]);
$totals = ['facilities' => count($facilities), 'spaces' => 0, 'free' => 0, 'reservable' => 0];
foreach ($facilities as $f) {
    $totals['spaces'] += $f['stats']['total'];
    $totals['free'] += $f['is_open_now'] ? $f['stats']['available'] : 0;
    $totals['reservable'] += $f['stats']['reservable'];
}
$completed = (int) Database::value("SELECT COUNT(*) FROM bookings WHERE status = 'completed'");
$areas = Facility::areas();
$typesAvailable = array_count_values(array_column($facilities, 'facility_type'));
$readings = Database::fetchAll(
    "SELECT r.raw_payload, r.rssi, r.snr, r.is_occupied, r.received_at, s.slot_code, f.name
       FROM sensor_readings r JOIN parking_slots s ON s.id = r.slot_id JOIN parking_facilities f ON f.id = s.facility_id
      WHERE r.source = 'simulator' ORDER BY r.received_at DESC, r.id DESC LIMIT 5"
);
$mapData = array_map(static fn ($f) => [
    'id' => (int) $f['id'], 'name' => $f['name'], 'area' => $f['area'], 'lat' => (float) $f['latitude'], 'lng' => (float) $f['longitude'],
    'free' => $f['stats']['available'], 'open' => $f['is_open_now'], 'car' => $f['car_rate'], 'bike' => $f['bike_rate'],
], $facilities);
$defaultStart = round_up_quarter(now()->modify('+30 minutes'));

$withMap = true;
$bodyClass = 'home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
  <div class="container hero-grid">
    <div>
      <span class="eyebrow"><?= icon('map-pin', 14) ?> Now live in Sylhet</span>
      <h1>Book your parking <span class="hl">before you arrive.</span></h1>
      <p class="hero-lead">See which car parks have space right now, reserve a specific slot for the time you need, pay in seconds and drive straight in with a QR code.</p>

      <form class="search-card" action="<?= e(url('search.php')) ?>" method="get">
        <div class="search-line">
          <div class="field">
            <label for="q">Where are you going?</label>
            <div class="input-icon"><?= icon('search', 18) ?>
              <input class="input" id="q" name="q" list="places" placeholder="Area or place — e.g. Zindabazar, Airport" autocomplete="off">
            </div>
            <datalist id="places">
              <?php foreach ($areas as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?>
              <?php foreach ($facilities as $f): ?><option value="<?= e($f['name']) ?>"><?php endforeach; ?>
            </datalist>
          </div>
        </div>
        <div class="form-row form-row-3">
          <div class="field"><label for="date">Date</label><input class="input" type="date" id="date" name="date" value="<?= e($defaultStart->format('Y-m-d')) ?>" min="<?= e(now()->format('Y-m-d')) ?>" max="<?= e(now()->modify('+' . Setting::int('max_advance_days') . ' days')->format('Y-m-d')) ?>"></div>
          <div class="field"><label for="start">Arrive</label><input class="input" type="time" id="start" name="start" step="900" value="<?= e($defaultStart->format('H:i')) ?>"></div>
          <div class="field"><label for="duration">Stay</label>
            <select class="input" id="duration" name="duration">
              <?php foreach ([60 => '1 hour', 90 => '1.5 hours', 120 => '2 hours', 180 => '3 hours', 240 => '4 hours', 360 => '6 hours', 480 => '8 hours', 720 => '12 hours'] as $m => $l): ?>
                <option value="<?= $m ?>" <?= $m === 120 ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <button class="btn btn-lg btn-block" type="submit"><?= icon('search', 18) ?> Find parking</button>
      </form>

      <div class="hero-trust">
        <span><?= icon('shield', 16) ?> Slot guaranteed — no double booking</span>
        <span><?= icon('qr', 16) ?> QR check-in</span>
        <span><?= icon('repeat', 16) ?> Free cancellation up to <?= (int) Setting::int('free_cancel_hours') ?>h before</span>
      </div>
    </div>

    <div class="live-panel" aria-label="Live parking availability map">
      <div class="live-map"><div class="map-fallback"></div><div class="map" id="hero-map"></div></div>
      <div class="live-chip"><span class="pulse"></span> Live availability · <?= (int) $totals['free'] ?> free now</div>
      <div class="live-overlay">
        <?php foreach (array_slice($facilities, 0, 3) as $f): ?>
          <a class="live-card" href="<?= e(url('facility.php', ['id' => $f['id']])) ?>">
            <span class="pin"><?= icon(facility_type_icon($f['facility_type']), 18) ?></span>
            <span class="grow"><strong style="display:block;font-size:.92rem"><?= e($f['name']) ?></strong><small style="color:#9b9ba3"><?= e($f['area']) ?> · car <?= e(money($f['car_rate'] ?? 0)) ?>/h</small></span>
            <span class="count"><strong><?= $f['is_open_now'] ? (int) $f['stats']['available'] : '–' ?></strong><small><?= $f['is_open_now'] ? 'free' : 'closed' ?></small></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<section class="container">
  <div class="stats-strip">
    <div><strong><?= (int) $totals['facilities'] ?></strong><span>Partner car parks live</span></div>
    <div><strong><?= number_format($totals['spaces']) ?></strong><span>Parking spaces tracked</span></div>
    <div><strong style="color:var(--free-ink)"><?= number_format($totals['free']) ?></strong><span>Bookable spaces free right now</span></div>
    <div><strong><?= number_format($completed) ?></strong><span>Parking sessions completed</span></div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head">
      <h2>Where are you heading?</h2>
      <p>Wanna Park works with the places you actually drive to — malls, hospitals, offices, the airport and more.</p>
    </div>
    <div class="services">
      <?php foreach ([
          ['shopping_complex', 'Shopping', 'Malls & markets'], ['hospital', 'Hospitals', 'Open 24 hours'],
          ['airport', 'Airport', 'Park & fly'], ['office', 'Offices', 'Daily & visitor parking'],
          ['hotel', 'Hotels', 'Valet & premium'], ['university', 'Campus', 'Budget & motorcycle'],
          ['event_venue', 'Events', 'Coming soon'], ['private', 'Private lots', 'Coming soon'],
      ] as [$type, $title, $sub]):
          $n = $typesAvailable[$type] ?? 0; ?>
        <a class="service<?= $n ? '' : ' is-soon' ?>" href="<?= e(url('search.php', ['type' => $type])) ?>">
          <span class="icon-box"><?= icon(facility_type_icon($type), 22) ?></span>
          <span><strong><?= e($title) ?></strong><br><small><?= $n ? $n . ' car park' . ($n > 1 ? 's' : '') : e($sub) ?></small></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section section-soft" id="how">
  <div class="container">
    <div class="section-head">
      <h2>From search to parked in four steps</h2>
      <p>No more circling the block. Know exactly where you'll park, how long you can stay and what it costs — before you leave home.</p>
    </div>
    <div class="steps">
      <div class="step"><div class="step-num">1</div><h3>Search</h3><p>Pick an area and time. See live free spaces, prices and distance on the map.</p></div>
      <div class="step"><div class="step-num">2</div><h3>Choose your slot</h3><p>Tap a green space on the floor map — EV, accessible, family or motorcycle.</p></div>
      <div class="step"><div class="step-num">3</div><h3>Pay &amp; get a QR</h3><p>Pay with bKash, Nagad or card (demo) and receive your Booking ID and QR code.</p></div>
      <div class="step"><div class="step-num">4</div><h3>Scan in, park, leave</h3><p>Staff scan your QR at the gate. Check out when you leave — extend from your phone if you need more time.</p></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="row-between mb-3">
      <div class="section-head mb-0"><h2>Popular car parks in Sylhet</h2><p>Availability updates live from each car park's sensors.</p></div>
      <a class="btn btn-outline" href="<?= e(url('search.php')) ?>">See all on the map <?= icon('arrow-right', 16) ?></a>
    </div>
    <div class="grid grid-2 popular">
      <?php foreach (array_slice($facilities, 0, 4) as $f): ?>
        <a class="facility-card" href="<?= e(url('facility.php', ['id' => $f['id']])) ?>">
          <?= facility_thumb($f) ?>
          <div>
            <h3><?= e($f['name']) ?></h3>
            <div class="facility-meta">
              <span><?= icon('map-pin', 14) ?> <?= e($f['area']) ?></span>
              <span><?= icon('clock', 14) ?> <?= e(Facility::hoursLabel($f)) ?></span>
              <?php if ($f['avg_rating']): ?><span><?= icon('star', 14) ?> <?= number_format((float) $f['avg_rating'], 1) ?> (<?= (int) $f['review_count'] ?>)</span><?php endif; ?>
            </div>
            <?= capacity_meter($f['stats']) ?>
            <div class="facility-foot mt-1">
              <?= availability_label($f['stats'], $f['is_open_now']) ?>
              <?= price_label($f) ?>
            </div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section section-dark" id="iot">
  <div class="container split">
    <div>
      <span class="eyebrow"><?= icon('radio', 14) ?> Smart parking layer</span>
      <h2 style="font-size:clamp(1.75rem,3.2vw,2.5rem);font-weight:800;letter-spacing:-0.035em">A booking says a slot is yours.<br>A sensor says a car is actually there.</h2>
      <p class="muted" style="font-size:1.0625rem">Wanna Park tracks both, separately. When they disagree — a stranger in your reserved space, a car that overstayed, someone who left without checking out — the car park sees it instantly and can act.</p>
      <ul class="check-list wide-only">
        <li><?= icon('check-circle', 18) ?> <span>One LoRa sensor per space reports occupancy, battery and signal.</span></li>
        <li><?= icon('check-circle', 18) ?> <span>Live occupancy dashboards and discrepancy alerts for partners.</span></li>
        <li><?= icon('check-circle', 18) ?> <span>Hardware-ready: the simulator speaks the same 4-byte LoRa frame a real gateway would send.</span></li>
      </ul>
      <span class="demo-label"><?= icon('info', 12) ?> University demo: sensors are simulated in software</span>
    </div>
    <details class="iot-demo">
      <summary><strong>See the raw sensor data</strong><span class="muted small">For the technically curious</span></summary>
      <p class="mt-2"><span class="badge badge-green">Simulated gateway SYL-GW-01</span></p>
      <?php if ($readings): foreach ($readings as $r): ?>
        <div class="iot-row">
          <span><strong><?= e($r['slot_code']) ?></strong> <span class="muted">· <?= e($r['name']) ?></span></span>
          <span class="row" style="gap:14px"><code><?= e($r['raw_payload'] ?? '—') ?></code><span class="muted small"><?= (int) $r['rssi'] ?> dBm</span><?= $r['is_occupied'] ? '<span class="badge badge-red">Occupied</span>' : '<span class="badge badge-green">Empty</span>' ?></span>
        </div>
      <?php endforeach; else: ?>
        <p class="muted">No readings yet — start the simulator from a partner dashboard.</p>
      <?php endif; ?>
    </details>
  </div>
</section>

<section class="section">
  <div class="container split">
    <div>
      <h2 style="font-size:clamp(1.75rem,3.2vw,2.5rem);font-weight:800;letter-spacing:-0.035em">Own a car park? Fill it smarter.</h2>
      <p class="muted" style="font-size:1.0625rem">Shopping complexes, hospitals, hotels and offices use Wanna Park to sell spaces in advance, check drivers in with a scan and see occupancy floor by floor. You keep <?= 100 - Setting::int('platform_commission_percent') ?>% of every booking.</p>
      <ul class="check-list wide-only">
        <li><?= icon('check', 18) ?> Decide which spaces are bookable — keep staff, VIP and emergency bays separate</li>
        <li><?= icon('check', 18) ?> Set your own hourly price for each slot type</li>
        <li><?= icon('check', 18) ?> QR check-in, overstay charges and reports built in</li>
      </ul>
      <a class="btn btn-lg" href="<?= e(url('partner-register.php')) ?>">Become a parking partner <?= icon('arrow-right', 18) ?></a>
    </div>
    <div class="card" style="background:var(--bg-soft);border:0">
      <h3>Clear rules for everyone</h3>
      <p class="muted small">Current platform policy (set by Wanna Park admin)</p>
      <table class="rate-table">
        <tr><td>Grace period for late arrival</td><td><?= Setting::int('grace_period_minutes') ?> min</td></tr>
        <tr><td>Full refund if cancelled</td><td><?= Setting::int('free_cancel_hours') ?>h+ before start</td></tr>
        <tr><td>Late cancellation refund</td><td><?= Setting::int('late_cancel_refund_percent') ?>%</td></tr>
        <tr><td>Overstay (after <?= Setting::int('overstay_buffer_minutes') ?> min buffer)</td><td><?= e(Setting::get('overstay_rate_multiplier')) ?>× hourly rate</td></tr>
        <tr><td>Billing</td><td><?= Setting::int('billing_block_minutes') ?>-min blocks, min <?= fmt_minutes(Setting::int('min_booking_minutes')) ?></td></tr>
        <tr><td>Book ahead</td><td>up to <?= Setting::int('max_advance_days') ?> days</td></tr>
      </table>
    </div>
  </div>
</section>

<?php
$scripts = ['vendor/leaflet/leaflet.js'];
$inlineScript = '<script>document.addEventListener("DOMContentLoaded",function(){var data=' . json_encode($mapData, JSON_HEX_TAG | JSON_HEX_AMP) . ';
var m=WP.map(document.getElementById("hero-map"),{dark:true,zoom:13,zoomControl:false});if(!m)return;
var b=[],pins=[];data.forEach(function(f){pins.push(WP.facilityMarker(m,f,""));b.push([f.lat,f.lng]);});
if(b.length){m.fitBounds(b,{paddingTopLeft:[40,80],paddingBottomRight:[40,24],maxZoom:14,animate:false});}WP.spread(m,pins);});</script>';
require __DIR__ . '/includes/footer.php';
