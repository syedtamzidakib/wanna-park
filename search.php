<?php
require __DIR__ . '/includes/bootstrap.php';

$filters = [
    'q'         => (string) input('q', ''),
    'type'      => (string) input('type', ''),
    'slot_type' => (string) input('slot_type', ''),
    'sort'      => (string) input('sort', ''),
    'open24'    => (string) input('open24', ''),
    'lat'       => input('lat'),
    'lng'       => input('lng'),
];
// Results are for the time the driver chose, and for their own vehicle when we know it.
[$from, $to] = $filters['window'] = requested_window();
$user = current_user();
if ($user && $user['role'] === 'customer' && $filters['slot_type'] === '') {
    $filters['vehicle'] = Vehicle::forUser((int) $user['id'])[0] ?? null;
}
$minutes = PricingService::minutesBetween($from, $to);
$results = Facility::search($filters);
// Keep the requested time window so the facility page opens pre-filled.
$timeQuery = input('start') ? ['date' => $from->format('Y-m-d'), 'start' => $from->format('H:i'), 'duration' => $minutes] : [];
$mapData = array_map(static fn ($f) => [
    'id' => (int) $f['id'], 'name' => $f['name'], 'lat' => (float) $f['latitude'], 'lng' => (float) $f['longitude'],
    'free' => $f['window']['free'], 'open' => $f['window']['open'], 'closed' => 'Closed at this time', 'car' => $f['car_rate'], 'bike' => $f['bike_rate'], 'area' => $f['area'],
], $results);

page_title('Find parking');
$navActive = 'search';
$withMap = true;
require __DIR__ . '/includes/header.php';
?>
<div class="search-layout">
  <section class="search-list">
    <form method="get" class="mb-2" id="search-form">
      <?php if ($filters['lat'] !== null): ?><input type="hidden" name="lat" value="<?= e($filters['lat']) ?>"><input type="hidden" name="lng" value="<?= e($filters['lng']) ?>"><?php endif; ?>
      <div class="row mb-2">
        <div class="input-icon grow"><?= icon('search', 18) ?><input class="input" name="q" value="<?= e($filters['q']) ?>" placeholder="Search area or car park"></div>
        <button class="btn" type="submit">Search</button>
      </div>
      <details class="when">
        <summary><?= icon('calendar', 16) ?> <strong><?= e(fmt_date($from, 'D, j M')) ?> · <?= e(fmt_time($from)) ?> · <?= e(fmt_minutes($minutes)) ?></strong> <span class="link">Change time</span></summary>
        <div class="when-fields">
          <div class="field"><label for="date">Date</label><input class="input" type="date" id="date" name="date" value="<?= e($from->format('Y-m-d')) ?>" min="<?= e(now()->format('Y-m-d')) ?>" max="<?= e(now()->modify('+' . Setting::int('max_advance_days') . ' days')->format('Y-m-d')) ?>"></div>
          <div class="field"><label for="start">Arrive at</label><input class="input" type="time" id="start" name="start" step="900" value="<?= e($from->format('H:i')) ?>"></div>
          <div class="field"><label for="duration">How long?</label><select class="input" id="duration" name="duration"><?php foreach (duration_options() + [$minutes => fmt_minutes($minutes)] as $m => $l): ?><option value="<?= $m ?>" <?= $m === $minutes ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
          <button class="btn" type="submit">Update</button>
        </div>
      </details>
      <div class="filters">
        <select class="input input-sm" name="type" data-autosubmit aria-label="Place type">
          <option value="">All places</option>
          <?php foreach (Facility::TYPES as $t): ?><option value="<?= e($t) ?>" <?= $filters['type'] === $t ? 'selected' : '' ?>><?= e(facility_type_label($t)) ?></option><?php endforeach; ?>
        </select>
        <select class="input input-sm" name="slot_type" data-autosubmit aria-label="Space type">
          <option value="">Any space</option>
          <?php foreach (['normal', 'ev', 'accessible', 'motorcycle', 'family', 'vip'] as $t): ?><option value="<?= e($t) ?>" <?= $filters['slot_type'] === $t ? 'selected' : '' ?>><?= e(slot_type_label($t)) ?></option><?php endforeach; ?>
        </select>
        <select class="input input-sm" name="sort" data-autosubmit aria-label="Sort">
          <option value="">Recommended</option>
          <option value="availability" <?= $filters['sort'] === 'availability' ? 'selected' : '' ?>>Most spaces free</option>
          <option value="price" <?= $filters['sort'] === 'price' ? 'selected' : '' ?>>Lowest price</option>
          <option value="rating" <?= $filters['sort'] === 'rating' ? 'selected' : '' ?>>Top rated</option>
          <?php if ($filters['lat'] !== null): ?><option value="distance" <?= $filters['sort'] === 'distance' ? 'selected' : '' ?>>Nearest</option><?php endif; ?>
        </select>
        <label class="check" style="align-items:center"><input type="checkbox" name="open24" value="1" <?= $filters['open24'] ? 'checked' : '' ?> data-autosubmit> Open 24h</label>
        <button class="btn btn-outline btn-sm" type="button" id="near-me"><?= icon('crosshair', 16) ?> Near me</button>
      </div>
    </form>

    <div class="row-between mb-2">
      <h1 class="mb-0" style="font-size:1.35rem"><?= count($results) ?> car park<?= count($results) === 1 ? '' : 's' ?> <?= $filters['q'] !== '' ? 'for “' . e($filters['q']) . '”' : 'in Sylhet' ?></h1>
    </div>

    <?php if (!$results): ?>
      <?= empty_state('search', 'No car parks match', 'Try a different area or remove a filter.', '<a class="btn btn-outline" href="' . e(url('search.php')) . '">Clear filters</a>') ?>
    <?php endif; ?>
    <?php foreach ($results as $f): ?>
      <a class="facility-card" data-id="<?= (int) $f['id'] ?>" href="<?= e(url('facility.php', array_merge(['id' => $f['id']], $timeQuery))) ?>">
        <?= facility_thumb($f) ?>
        <div>
          <div class="row-between" style="align-items:flex-start">
            <h3><?= e($f['name']) ?></h3>
            <?php if ($f['distance_km'] !== null): ?><span class="tag"><?= icon('navigation', 12) ?> <?= e((string) $f['distance_km']) ?> km</span><?php endif; ?>
          </div>
          <div class="facility-meta">
            <span><?= icon('map-pin', 14) ?> <?= e($f['area']) ?></span>
            <span><?= icon('clock', 14) ?> <?= e(Facility::hoursLabel($f)) ?></span>
            <?php if ($f['avg_rating']): ?><span><?= stars((float) $f['avg_rating'], 12) ?> <?= number_format((float) $f['avg_rating'], 1) ?></span><?php endif; ?>
          </div>
          <div class="facility-foot mt-1">
            <?= window_label($f['window']) ?>
            <?= price_label($f) ?>
          </div>
        </div>
      </a>
    <?php endforeach; ?>
  </section>
  <aside class="search-map"><div id="map"></div></aside>
</div>
<?php
$scripts = ['vendor/leaflet/leaflet.js'];
$userPos = $filters['lat'] !== null ? json_encode([(float) $filters['lat'], (float) $filters['lng']]) : 'null';
$inlineScript = '<script>document.addEventListener("DOMContentLoaded",function(){
var data=' . json_encode($mapData, JSON_HEX_TAG | JSON_HEX_AMP) . ', me=' . $userPos . ', q=' . json_encode($timeQuery ? '&' . http_build_query($timeQuery) : '') . ';
var m=WP.map(document.getElementById("map"),{zoom:13,scroll:true});var b=[];var markers={};
data.forEach(function(f){markers[f.id]=WP.facilityMarker(m,f,q);b.push([f.lat,f.lng]);});
if(me){L.circleMarker(me,{radius:8,color:"#fff",weight:3,fillColor:"#2f6fe4",fillOpacity:1}).addTo(m).bindPopup("You are here");b.push(me);}
if(b.length){m.fitBounds(b,{padding:[50,50],maxZoom:15,animate:false});}
WP.spread(m,Object.values(markers));
document.querySelectorAll(".facility-card").forEach(function(c){c.addEventListener("mouseenter",function(){var mk=markers[c.dataset.id];if(mk){mk.openPopup();}});});
document.getElementById("near-me").addEventListener("click",function(){if(!navigator.geolocation){WP.toast("Location is not available in this browser","error");return;}
navigator.geolocation.getCurrentPosition(function(p){var u=new URL(location.href);u.searchParams.set("lat",p.coords.latitude.toFixed(5));u.searchParams.set("lng",p.coords.longitude.toFixed(5));u.searchParams.set("sort","distance");location.href=u.toString();},
function(){var u=new URL(location.href);u.searchParams.set("lat","24.8949");u.searchParams.set("lng","91.8687");u.searchParams.set("sort","distance");WP.toast("Location blocked — using Sylhet city centre (Court Point) instead","info");setTimeout(function(){location.href=u.toString();},900);},{timeout:6000});});
});</script>';
require __DIR__ . '/includes/footer.php';
