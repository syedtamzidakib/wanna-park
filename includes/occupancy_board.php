<?php
/** Live occupancy board markup (partner & admin). Expects $facility. JS: assets/js/occupancy.js */
?>
<div class="grid grid-4 mb-3" id="occ-stats">
  <div class="stat"><div class="stat-label"><?= icon('check-circle', 16) ?> Free now</div><div class="stat-value" data-k="available">–</div><div class="stat-foot">bookable spaces</div></div>
  <div class="stat"><div class="stat-label"><?= icon('car', 16) ?> Occupied</div><div class="stat-value" data-k="occupied">–</div><div class="stat-foot" data-k="occupancy_pct">–</div></div>
  <div class="stat"><div class="stat-label"><?= icon('clock', 16) ?> Reserved now</div><div class="stat-value" data-k="reserved_now">–</div><div class="stat-foot">held, awaiting arrival</div></div>
  <div class="stat"><div class="stat-label"><?= icon('radio', 16) ?> Sensors online</div><div class="stat-value" data-k="sensors">–</div><div class="stat-foot" data-k="sensor_foot">–</div></div>
</div>

<div class="grid grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-head">
        <div><h3>Space map</h3><p class="small muted mb-0">Booking state and sensor reading combined. Updated <span id="occ-time">–</span> <span class="pulse" style="display:inline-block"></span></p></div>
        <div class="segmented" id="occ-floors" role="tablist"></div>
      </div>
      <div id="occ-board"><p class="muted">Loading…</p></div>
      <div class="legend mt-2">
        <span><i style="background:var(--brand)"></i>Free</span><span><i style="background:var(--amber)"></i>Reserved</span>
        <span><i style="background:var(--red)"></i>In use / occupied</span><span><i style="background:var(--violet)"></i>Needs attention</span><span><i style="background:var(--line-2)"></i>Out of service / no data</span>
      </div>
    </section>
    <section class="card">
      <div class="card-head"><h3>Needs attention</h3><span class="badge badge-violet" id="occ-issue-count">0</span></div>
      <div id="occ-issues"><p class="small muted mb-0">Everything matches.</p></div>
    </section>
  </div>
  <aside class="stack">
    <section class="card" id="occ-detail">
      <h3>Space details</h3>
      <p class="small muted mb-0">Click a space on the map to see its booking, sensor and what to do.</p>
    </section>
    <section class="card card-dark">
      <div class="row-between"><h3 class="mb-0" style="color:#fff"><?= icon('cpu', 18) ?> Sensor simulator</h3><span class="badge badge-amber">Demo</span></div>
      <p class="small muted">No hardware is connected. These controls send <strong>simulated LoRaWAN uplinks</strong> through the same ingest service a real gateway would use.</p>
      <div class="stack" style="gap:8px">
        <button class="btn btn-light btn-block" type="button" data-sim="tick"><?= icon('play', 16) ?> Run one sensor tick</button>
        <label class="check" style="color:#fff"><input type="checkbox" id="sim-auto"> Auto-tick every 6 seconds</label>
        <div class="field mb-0"><label for="sim-hour" style="color:#d0d0d5">Replay time of day: <strong id="sim-hour-label">now</strong></label>
          <input type="range" id="sim-hour" min="-1" max="23" step="1" value="-1" style="width:100%;accent-color:var(--brand)"></div>
        <p class="small muted mb-0">Scenarios — inject a problem to see how it is flagged:</p>
        <div class="row row-wrap">
          <button class="btn btn-sm btn-outline" style="color:#fff;border-color:#3a3b40" type="button" data-scenario="unauthorized">Car in reserved space</button>
          <button class="btn btn-sm btn-outline" style="color:#fff;border-color:#3a3b40" type="button" data-scenario="early_leave">Left without check-out</button>
          <button class="btn btn-sm btn-outline" style="color:#fff;border-color:#3a3b40" type="button" data-scenario="sensor_offline">Sensor goes offline</button>
          <button class="btn btn-sm btn-outline" style="color:#fff;border-color:#3a3b40" type="button" data-scenario="restore_sensors">Restore sensors</button>
        </div>
      </div>
    </section>
  </aside>
</div>
<?php
$scripts = ['js/occupancy.js'];
$inlineScript = '<script>document.addEventListener("DOMContentLoaded",function(){WPOcc.init(' . (int) $facility['id'] . ',' . json_encode(current_role()) . ');});</script>';
