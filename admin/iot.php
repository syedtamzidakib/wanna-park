<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');
$all = Database::fetchAll("SELECT * FROM parking_facilities WHERE status = 'approved' ORDER BY name");
$facility = null;
foreach ($all as $f) {
    if ((int) $f['id'] === input_int('facility')) {
        $facility = $f;
    }
}
$facility = $facility ?? ($all[0] ?? null);
$health = [];
foreach ($all as $f) {
    $health[] = ['f' => $f, 'h' => SensorIngestService::health((int) $f['id'])];
}
$problem = Database::fetchAll(
    "SELECT se.*, s.slot_code, f.name AS facility_name FROM sensors se JOIN parking_slots s ON s.id = se.slot_id JOIN parking_facilities f ON f.id = se.facility_id
      WHERE se.status <> 'online' OR se.battery_percent < 20 OR se.last_seen_at IS NULL OR se.last_seen_at < :t ORDER BY se.status DESC, se.battery_percent LIMIT 30",
    ['t' => now()->modify('-' . Setting::int('sensor_stale_minutes') . ' minutes')->format('Y-m-d H:i:s')]
);
$readings = Database::fetchAll(
    'SELECT r.*, s.slot_code, f.name AS facility_name, se.device_eui FROM sensor_readings r JOIN parking_slots s ON s.id = r.slot_id
       JOIN parking_facilities f ON f.id = s.facility_id LEFT JOIN sensors se ON se.id = r.sensor_id ORDER BY r.id DESC LIMIT 12'
);
page_title('Sensor network');
$active = 'iot';
require dirname(__DIR__) . '/includes/app_header.php';
?>
<div class="page-head">
  <div><h1>Sensor network</h1><p>Simulated LoRaWAN parking sensors. The same ingest API (<span class="mono">api/iot/ingest.php</span>) can accept real hardware later.</p></div>
  <?php if (count($all) > 1): ?><form method="get"><select class="input input-sm" name="facility" data-autosubmit aria-label="Car park"><?php foreach ($all as $f): ?><option value="<?= (int) $f['id'] ?>" <?= $facility && (int) $facility['id'] === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['name']) ?></option><?php endforeach; ?></select></form><?php endif; ?>
</div>
<section class="card card-flush mb-3">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Car park</th><th class="num">Sensors</th><th class="num">Online</th><th class="num">Stale</th><th class="num">Offline / fault</th><th class="num">Low battery</th><th class="num">Avg RSSI</th><th>Last uplink</th></tr></thead>
    <tbody><?php foreach ($health as ['f' => $f, 'h' => $h]): ?>
      <tr><td><a class="link" href="<?= e(url('admin/iot.php', ['facility' => $f['id']])) ?>"><?= e($f['name']) ?></a></td><td class="num"><?= (int) $h['total'] ?></td><td class="num"><?= (int) $h['online'] ?></td>
        <td class="num"><?= (int) $h['stale'] ? '<span class="badge badge-amber">' . (int) $h['stale'] . '</span>' : '0' ?></td><td class="num"><?= ((int) $h['offline'] + (int) $h['fault']) ? '<span class="badge badge-red">' . ((int) $h['offline'] + (int) $h['fault']) . '</span>' : '0' ?></td>
        <td class="num"><?= (int) $h['low_battery'] ?></td><td class="num"><?= $h['avg_rssi'] ? round((float) $h['avg_rssi']) . ' dBm' : '—' ?></td><td><?= $h['last_seen'] ? e(time_ago($h['last_seen'])) : 'never' ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php if ($facility): ?>
  <h2 style="font-size:1.2rem" class="mb-2"><?= e($facility['name']) ?> — live</h2>
  <?php require dirname(__DIR__) . '/includes/occupancy_board.php'; ?>
<?php endif; ?>
<div class="grid grid-2 mt-3">
  <section class="card">
    <h3>Sensors needing maintenance</h3>
    <?php if (!$problem): ?><p class="small muted mb-0">All sensors healthy.</p><?php endif; ?>
    <?php foreach ($problem as $s): ?>
      <div class="row-between small mb-1"><span><strong><?= e($s['slot_code']) ?></strong> · <?= e($s['facility_name']) ?><br><span class="mono muted"><?= e($s['device_eui']) ?></span></span>
        <span class="text-right"><?= status_badge($s['status']) ?><br><span class="muted">🔋<?= (int) $s['battery_percent'] ?>% · <?= $s['last_seen_at'] ? e(time_ago($s['last_seen_at'])) : 'never' ?></span></span></div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <h3>Latest uplinks</h3>
    <div class="table-wrap"><table class="table" data-rows="6">
      <thead><tr><th>Time</th><th>Space</th><th>Payload</th><th>Reading</th><th>Radio</th></tr></thead>
      <tbody><?php foreach ($readings as $r): ?>
        <tr class="small"><td class="nowrap"><?= e(fmt_time($r['received_at'])) ?>:<?= e(dt($r['received_at'])->format('s')) ?></td><td><?= e($r['slot_code']) ?><div class="cell-sub"><?= e(label($r['source'])) ?></div></td>
          <td class="mono"><?= e($r['raw_payload'] ?? '—') ?></td><td><?= $r['is_occupied'] ? 'occupied' : 'empty' ?> · <?= (int) $r['battery'] ?>%</td><td><?= $r['rssi'] !== null ? (int) $r['rssi'] . ' dBm' : '—' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <p class="small muted mb-0">Payload = 4-byte LoRa frame: flags, battery %, magnetic field delta (µT).</p>
  </section>
</div>
<?php require dirname(__DIR__) . '/includes/app_footer.php';
