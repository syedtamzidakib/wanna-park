/* Interactive slot map + live quote on the car-park page. */
(function () {
  'use strict';
  var ICONS = { ev: '⚡', accessible: '♿', motorcycle: '🏍', vip: '★', family: '👪', staff: '🔑', emergency: '✚' };

  var WPBooking = window.WPBooking = {
    state: { facility: 0, slots: [], selected: null, want: 0, floor: null, reqId: 0 },

    init: function (opts) {
      var s = this.state;
      s.facility = opts.facility;
      s.want = opts.slot || 0; // a space picked before logging in
      var firstFloor = document.querySelector('#floor-tabs button');
      s.floor = firstFloor ? firstFloor.getAttribute('data-floor') : null;
      ['date', 'start', 'duration', 'vehicle_id'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) { el.addEventListener('change', function () { WPBooking.load(); }); }
      });
      document.querySelectorAll('#floor-tabs button').forEach(function (b) {
        b.addEventListener('click', function () {
          WPBooking.showFloor(b.getAttribute('data-floor'));
          WPBooking.render();
        });
      });
      var fav = document.getElementById('fav-btn');
      if (fav) {
        fav.addEventListener('click', function () {
          WP.api('api/favorite.php', { body: { facility: fav.dataset.facility } }).then(function (r) {
            if (!r.ok) { WP.toast(r.error, 'error'); return; }
            fav.querySelector('span').textContent = r.saved ? 'Saved' : 'Save';
            WP.toast(r.saved ? 'Saved to your places' : 'Removed from saved places', 'success');
          });
        });
      }
      var form = document.getElementById('book-form');
      form.addEventListener('submit', function (e) {
        if (!document.getElementById('slot_id').value) { e.preventDefault(); WP.toast('Pick a green space first.', 'error'); }
      });
      var go = document.getElementById('bar-go');
      if (go) {
        go.addEventListener('click', function () {
          if (!s.selected) { document.getElementById('slots').scrollIntoView({ behavior: 'smooth' }); return; }
          (document.getElementById('book-btn') || document.getElementById('book-link')).click();
        });
      }
      this.load();
    },

    showFloor: function (floor) {
      this.state.floor = floor;
      document.querySelectorAll('#floor-tabs button').forEach(function (x) { x.classList.toggle('active', x.getAttribute('data-floor') === floor); });
    },

    /* Log in / sign up / add vehicle links bring the driver back to this car park, time and space. */
    keepLinks: function () {
      var val = function (id) { return document.getElementById(id).value; }, x = this.state.selected;
      var back = 'facility.php?id=' + this.state.facility + '&date=' + val('date') + '&start=' + val('start') + '&duration=' + val('duration') + (x ? '&slot=' + x.id : '');
      document.querySelectorAll('[data-keep]').forEach(function (a) {
        a.href = WP.url(a.getAttribute('data-keep') + '?return=' + encodeURIComponent(back));
      });
    },

    params: function () {
      var v = document.getElementById('vehicle_id');
      return 'facility=' + this.state.facility +
        '&date=' + encodeURIComponent(document.getElementById('date').value) +
        '&start=' + encodeURIComponent(document.getElementById('start').value) +
        '&duration=' + encodeURIComponent(document.getElementById('duration').value) +
        (v ? '&vehicle=' + encodeURIComponent(v.value) : '');
    },

    load: function () {
      var s = this.state, id = ++s.reqId;
      WP.api('api/availability.php?' + this.params()).then(function (r) {
        if (id !== s.reqId) { return; }
        var warn = document.getElementById('warnings');
        if (!r.ok) { warn.innerHTML = '<div class="alert alert-error">' + WP.esc(r.error) + '</div>'; s.slots = []; s.selected = null; WPBooking.render(); return; }
        warn.innerHTML = (r.warnings || []).map(function (w) { return '<div class="alert alert-warning">' + WP.esc(w) + '</div>'; }).join('');
        s.slots = r.slots;
        s.window = r.window;
        document.getElementById('window-label').textContent = r.window.label + ' · billed ' + r.window.billed_label;
        var avail = (r.summary.available || 0);
        document.getElementById('summary').textContent = avail + ' free for this time';
        document.getElementById('summary').className = 'badge ' + (avail ? 'badge-green' : 'badge-red');
        // keep the selection if it is still available
        if (s.selected) {
          var still = s.slots.filter(function (x) { return x.id === s.selected.id && x.state === 'available'; })[0];
          s.selected = still || null;
          if (!still) { WP.toast('Your selected space is not free for the new time — please pick another.', 'info'); }
        }
        if (s.want) {
          var picked = s.slots.filter(function (x) { return x.id === s.want; })[0];
          s.want = 0;
          if (picked && picked.state === 'available') { s.selected = picked; WPBooking.showFloor(picked.floor); }
          else if (picked) { WP.toast('Space ' + picked.code + ' is not available for this booking. Please pick another.', 'info'); }
        }
        WPBooking.render();
      });
    },

    render: function () {
      var s = this.state, host = document.getElementById('slot-map');
      var slots = s.slots.filter(function (x) { return x.floor === s.floor; });
      if (!slots.length) { host.innerHTML = '<div class="lot"><p style="color:#a3a3ab;margin:0">No spaces on this floor.</p></div>'; this.updateSelection(); return; }
      var zones = {};
      slots.forEach(function (x) { (zones[x.zone] = zones[x.zone] || []).push(x); });
      var html = '<div class="lot">';
      var keys = Object.keys(zones);
      keys.forEach(function (z, i) {
        var list = zones[z];
        var free = list.filter(function (x) { return x.state === 'available'; }).length;
        html += '<div class="lot-zone"><div class="lot-zone-label"><span>Zone ' + WP.esc(z) + ' · ' + WP.esc(list[0].type_label) + '</span><span>' + free + ' free</span></div><div class="lot-row">';
        list.forEach(function (x) {
          var sel = s.selected && s.selected.id === x.id;
          var title = x.code + ' · ' + x.type_label + (x.rate ? ' · ৳' + x.rate + '/h' : '') + (x.reason ? ' — ' + x.reason : '');
          html += '<button type="button" class="slot s-' + x.state + (sel ? ' is-selected' : '') + '" data-id="' + x.id + '" title="' + WP.esc(title) + '" ' +
            (x.state === 'available' ? '' : 'aria-disabled="true"') + '>' +
            (ICONS[x.type] ? '<span aria-hidden="true">' + ICONS[x.type] + '</span>' : '') + WP.esc(x.code.replace(/^[^-]+-/, '')) +
            '<small>' + (x.state === 'available' ? '৳' + x.rate : (x.state === 'booked' ? 'Reserved' : (x.state === 'occupied' ? 'Occupied' : (x.state === 'restricted' ? 'N/A' : '—')))) + '</small></button>';
        });
        html += '</div></div>';
        if (i < keys.length - 1) { html += '<div class="lot-drive" aria-hidden="true"></div>'; }
      });
      host.innerHTML = html + '</div>';
      host.querySelectorAll('.slot.s-available').forEach(function (b) {
        b.addEventListener('click', function () {
          var id = +b.getAttribute('data-id');
          s.selected = s.slots.filter(function (x) { return x.id === id; })[0];
          WPBooking.render();
        });
      });
      host.querySelectorAll('.slot:not(.s-available)').forEach(function (b) {
        b.addEventListener('click', function () { WP.toast(b.getAttribute('title'), 'info'); });
      });
      this.updateSelection();
    },

    updateSelection: function () {
      var s = this.state, x = s.selected;
      var box = document.getElementById('selected-slot'), btn = document.getElementById('book-btn');
      document.getElementById('slot_id').value = x ? x.id : '';
      box.classList.toggle('has-slot', !!x);
      document.getElementById('sel-code').textContent = x ? x.code : 'No space selected';
      document.getElementById('sel-type').textContent = x ? x.type_label + ' space · ' + x.floor : 'Tap a green space on the map';
      var q = document.getElementById('quote');
      if (x && s.window) {
        q.hidden = false;
        document.getElementById('q-rate').textContent = '৳' + x.rate + ' per hour';
        document.getElementById('q-billed').textContent = s.window.billed_label;
        document.getElementById('q-total').textContent = WP.money(x.price);
      } else { q.hidden = true; }
      var bar = document.getElementById('book-bar'), link = document.getElementById('book-link');
      if (bar) {
        bar.classList.toggle('has-slot', !!x);
        document.getElementById('bar-title').textContent = x ? x.code + ' · ' + WP.money(x.price) : 'Pick a space';
        document.getElementById('bar-sub').textContent = x && s.window ? s.window.label : 'Tap a green space on the map';
        document.getElementById('bar-go').textContent = !x ? 'See spaces' : (link ? link.getAttribute('data-short') : 'Continue');
      }
      this.keepLinks();
      if (btn) { btn.disabled = !x; btn.textContent = x ? 'Continue to payment · ' + WP.money(x.price) : 'Continue to payment'; }
    }
  };
})();
