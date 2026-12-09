/* Live occupancy board: polls api/occupancy.php and drives the sensor simulator. */
(function () {
  'use strict';
  var WPOcc = window.WPOcc = {
    fid: 0, role: 'partner', data: null, floor: null, selected: null, timer: 0, auto: 0, prev: {},

    init: function (fid, role) {
      this.fid = fid; this.role = role;
      var self = this;
      document.querySelectorAll('[data-sim="tick"]').forEach(function (b) { b.addEventListener('click', function () { self.tick(b); }); });
      document.querySelectorAll('[data-scenario]').forEach(function (b) {
        b.addEventListener('click', function () { self.sim({ action: 'scenario', scenario: b.getAttribute('data-scenario') }, b); });
      });
      var auto = document.getElementById('sim-auto');
      auto.addEventListener('change', function () {
        clearInterval(self.auto);
        if (auto.checked) { self.tick(); self.auto = setInterval(function () { self.tick(); }, 6000); }
      });
      var hr = document.getElementById('sim-hour');
      hr.addEventListener('input', function () {
        document.getElementById('sim-hour-label').textContent = hr.value === '-1' ? 'now' : (('0' + hr.value).slice(-2) + ':00');
      });
      hr.addEventListener('change', function () { if (hr.value !== '-1') { self.tick(null, true); } });
      this.load();
      this.timer = setInterval(function () { if (!document.hidden) { self.load(); } }, 10000);
    },

    tick: function (btn, converge) {
      var hr = document.getElementById('sim-hour').value;
      var body = { action: 'tick' };
      if (hr !== '-1') { body.hour = hr; }
      if (converge) { body.converge = 1; }
      this.sim(body, btn, !btn && !converge);
    },

    sim: function (body, btn, quiet) {
      var self = this;
      body.facility = this.fid;
      if (btn) { btn.disabled = true; }
      WP.api('api/iot/simulate.php', { body: body }).then(function (r) {
        if (btn) { btn.disabled = false; }
        if (!r.ok) { WP.toast(r.error, 'error'); return; }
        if (!quiet) { WP.toast(r.message, 'success'); }
        self.load();
      });
    },

    load: function () {
      var self = this;
      WP.api('api/occupancy.php?facility=' + this.fid).then(function (r) {
        if (!r.ok) { document.getElementById('occ-board').innerHTML = '<div class="alert alert-error">' + WP.esc(r.error) + '</div>'; return; }
        self.data = r; self.render();
      });
    },

    render: function () {
      var r = this.data, self = this, st = r.stats, h = r.health;
      var set = function (k, v) { var el = document.querySelector('#occ-stats [data-k="' + k + '"]'); if (el) { el.textContent = v; } };
      set('available', st.available); set('occupied', st.occupied); set('reserved_now', st.reserved_now);
      set('occupancy_pct', st.occupancy_pct + '% of ' + st.total + ' spaces');
      set('sensors', (+h.online) + ' / ' + (+h.total));
      set('sensor_foot', (+h.stale + +h.offline + +h.fault) ? (+h.stale) + ' stale · ' + (+h.offline) + ' offline · ' + (+h.fault) + ' fault' : 'all reporting');
      document.getElementById('occ-time').textContent = r.time;

      // floors
      var floors = [];
      r.slots.forEach(function (s) { if (floors.indexOf(s.floor) < 0) { floors.push(s.floor); } });
      if (!this.floor || floors.indexOf(this.floor) < 0) { this.floor = floors[0]; }
      var ft = document.getElementById('occ-floors');
      ft.innerHTML = floors.length > 1 ? floors.map(function (f) {
        var name = r.slots.filter(function (s) { return s.floor === f; })[0].floor_name;
        return '<button type="button" class="' + (f === self.floor ? 'active' : '') + '" data-f="' + WP.esc(f) + '">' + WP.esc(name) + '</button>';
      }).join('') : '';
      ft.querySelectorAll('button').forEach(function (b) { b.onclick = function () { self.floor = b.getAttribute('data-f'); self.render(); }; });

      // board grouped by zone
      var zones = {}, order = [];
      r.slots.filter(function (s) { return s.floor === self.floor; }).forEach(function (s) {
        if (!zones[s.zone]) { zones[s.zone] = []; order.push(s.zone); }
        zones[s.zone].push(s);
      });
      var html = '';
      order.forEach(function (z) {
        html += '<div class="small muted mb-1 mt-2"><strong>Zone ' + WP.esc(z) + '</strong></div><div class="occ-grid">';
        zones[z].forEach(function (s) {
          var key = s.verdict.code + s.occupancy, changed = self.prev[s.id] !== undefined && self.prev[s.id] !== key;
          self.prev[s.id] = key;
          html += '<button type="button" class="occ t-' + s.verdict.tone + (changed ? ' flash' : '') + '" data-id="' + s.id + '" title="' + WP.esc(s.verdict.explain) + '">' +
            '<span class="code">' + WP.esc(s.code.replace(/^[^-]+-/, '')) + '</span>' +
            '<span class="st">' + WP.esc(s.verdict.label) + '</span>' +
            (s.booking ? '<span class="muted">' + WP.esc(s.booking.plate.slice(-7)) + '</span>' : '<span class="muted">' + WP.esc(s.type === 'normal' ? '' : s.type_label) + '</span>') +
            (s.verdict.stale ? '<span class="stale" title="Sensor stale/offline">⚠</span>' : '') +
            '<span class="bar"></span></button>';
        });
        html += '</div>';
      });
      var board = document.getElementById('occ-board');
      board.innerHTML = html || '<p class="muted">No spaces on this floor.</p>';
      board.querySelectorAll('.occ').forEach(function (b) { b.onclick = function () { self.selected = +b.getAttribute('data-id'); self.detail(); }; });

      // issues
      document.getElementById('occ-issue-count').textContent = r.issues.length;
      document.getElementById('occ-issues').innerHTML = r.issues.length ? r.issues.map(function (i) {
        return '<div class="row mb-1" style="align-items:flex-start"><span class="badge ' + (i.verdict.severity === 'critical' ? 'badge-red' : 'badge-violet') + '">' + WP.esc(i.code) + '</span>' +
          '<div class="small"><strong>' + WP.esc(i.verdict.label) + '</strong> — ' + WP.esc(i.verdict.explain) +
          ' <a class="link" href="#" data-open="' + i.id + '">Details</a></div></div>';
      }).join('') : '<p class="small muted mb-0">Everything matches — bookings and sensors agree.</p>';
      document.querySelectorAll('[data-open]').forEach(function (a) {
        a.onclick = function (e) { e.preventDefault(); self.selected = +a.getAttribute('data-open'); var s = self.find(self.selected); if (s) { self.floor = s.floor; self.render(); } };
      });
      if (this.selected) { this.detail(); }
    },

    find: function (id) { return (this.data.slots.filter(function (s) { return s.id === id; })[0]) || null; },

    detail: function () {
      var s = this.find(this.selected), self = this, box = document.getElementById('occ-detail');
      if (!s) { return; }
      var desk = this.role === 'admin' ? 'admin/bookings.php?q=' : 'partner/checkin.php?q=';
      var h = '<div class="row-between"><h3 class="mb-0">' + WP.esc(s.code) + '</h3><span class="badge badge-' + ({ green: 'green', amber: 'amber', red: 'red', violet: 'violet', grey: 'grey' }[s.verdict.tone]) + '">' + WP.esc(s.verdict.label) + '</span></div>' +
        '<p class="small mt-1">' + WP.esc(s.verdict.explain) + '</p>' +
        '<dl class="kv"><div><dt>Type</dt><dd>' + WP.esc(s.type_label) + (s.reservable ? '' : ' · not bookable online') + '</dd></div>' +
        '<div><dt>Sensor reading</dt><dd>' + WP.esc(s.occupancy) + (s.source ? ' <span class="muted">(' + WP.esc(s.source) + (s.updated ? ', ' + WP.esc(s.updated) : '') + ')</span>' : '') + '</dd></div>';
      if (s.booking) {
        h += '<div><dt>Booking</dt><dd><a class="link" href="' + WP.url(desk + encodeURIComponent(s.booking.code)) + '">' + WP.esc(s.booking.code) + '</a> · ' + WP.esc(s.booking.status) + '<br><span class="plate">' + WP.esc(s.booking.plate) + '</span> ' + WP.esc(s.booking.time) + '</dd></div>';
      }
      if (s.sensor) {
        h += '<div><dt>Device</dt><dd class="mono small">' + WP.esc(s.sensor.eui) + '</dd></div>' +
          '<div><dt>Radio</dt><dd>' + WP.esc(s.sensor.status) + ' · 🔋' + s.sensor.battery + '%' + (s.sensor.rssi !== null ? ' · RSSI ' + s.sensor.rssi + ' dBm' : '') + (s.sensor.snr !== null ? ' · SNR ' + WP.esc(s.sensor.snr) : '') + '<br><span class="muted small">last uplink ' + WP.esc(s.sensor.seen) + '</span></dd></div>';
      }
      h += '</dl>';
      if (s.sensor) {
        h += '<button class="btn btn-outline btn-block mt-2" type="button" id="occ-toggle">' + (s.occupancy === 'occupied' ? 'Simulate: car leaves' : 'Simulate: car arrives') + '</button>';
      } else {
        h += '<p class="small muted mt-2 mb-0">No sensor installed on this space.</p>';
      }
      box.innerHTML = h;
      var t = document.getElementById('occ-toggle');
      if (t) { t.onclick = function () { self.sim({ action: 'toggle', slot: s.id }, t); }; }
      document.querySelectorAll('.occ').forEach(function (b) { b.classList.toggle('is-selected', +b.getAttribute('data-id') === s.id); });
    }
  };
})();
