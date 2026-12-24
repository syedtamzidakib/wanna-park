/* Wanna Park — shared front-end behaviour (no framework). */
(function () {
  'use strict';

  var meta = function (n) { var m = document.querySelector('meta[name="' + n + '"]'); return m ? m.content : ''; };
  var WP = window.WP = {
    base: meta('base-url'),
    csrf: meta('csrf-token'),
    url: function (p) { return WP.base + '/' + String(p).replace(/^\//, ''); },
    money: function (n) { return '৳' + Math.round(n).toLocaleString('en-US'); },
    esc: function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); },

    /** JSON fetch helper that sends the CSRF token and parses errors. */
    api: function (path, opts) {
      opts = opts || {};
      var init = { method: opts.method || 'GET', headers: { 'Accept': 'application/json', 'X-CSRF-Token': WP.csrf }, credentials: 'same-origin' };
      if (opts.body) {
        init.method = opts.method || 'POST';
        init.headers['Content-Type'] = 'application/x-www-form-urlencoded';
        init.body = new URLSearchParams(opts.body).toString();
      }
      return fetch(WP.url(path), init).then(function (r) {
        return r.json().catch(function () { return { ok: false, error: 'Unexpected server response (' + r.status + ')' }; });
      }).catch(function () { return { ok: false, error: 'Network error — is Apache running?' }; });
    },

    toast: function (message, type) {
      var stack = document.querySelector('.flash-stack');
      if (!stack) { stack = document.createElement('div'); stack.className = 'flash-stack'; document.body.appendChild(stack); }
      var el = document.createElement('div');
      el.className = 'alert alert-' + (type || 'info');
      el.innerHTML = '<div>' + WP.esc(message) + '</div><button class="flash-close" type="button" aria-label="Dismiss">✕</button>';
      stack.appendChild(el);
      el.querySelector('button').onclick = function () { el.remove(); };
      setTimeout(function () { el.remove(); }, 5000);
    },

    /** Leaflet map with OSM tiles; shows a friendly note when offline. */
    map: function (el, opts) {
      if (!window.L || !el) { return null; }
      opts = opts || {};
      var map = L.map(el, { zoomControl: opts.zoomControl !== false, scrollWheelZoom: !!opts.scroll, attributionControl: true }).setView(opts.center || [24.8949, 91.8687], opts.zoom || 13);
      // OpenStreetMap tiles need no API key. The dark look is a CSS filter (.tiles-dark), not a paid dark tile set.
      var tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        className: opts.dark ? 'tiles-dark' : '',
        attribution: '&copy; OpenStreetMap contributors'
      }).addTo(map);
      var failed = 0;
      tiles.on('tileerror', function () {
        failed++;
        if (failed === 4 && !el.querySelector('.map-offline')) {
          var n = document.createElement('div');
          n.className = 'map-offline';
          n.style.cssText = 'position:absolute;top:12px;right:12px;z-index:600;background:#fff;color:#0b0b0c;padding:6px 10px;border-radius:8px;font-size:12px;font-weight:600;box-shadow:0 2px 8px rgba(0,0,0,.2)';
          n.textContent = 'Map tiles need internet — markers still work';
          el.appendChild(n);
        }
      });
      return map;
    },

    /** Nudge overlapping pins apart so every one can be read and tapped; redone after each zoom. */
    spread: function (map, markers) {
      var run = function () {
        var pins = markers.map(function (m) {
          var el = m.getElement().querySelector('.wp-marker'), p = map.latLngToLayerPoint(m.getLatLng());
          return { el: el, x: p.x, y: p.y, x0: p.x, y0: p.y, w: el.offsetWidth + 4, h: el.offsetHeight + 4 };
        });
        for (var pass = 0, moved = true; moved && pass < 60; pass++) {
          moved = false;
          for (var i = 0; i < pins.length; i++) {
            for (var j = i + 1; j < pins.length; j++) {
              var a = pins[i], b = pins[j], dx = b.x - a.x, dy = b.y - a.y;
              var ox = (a.w + b.w) / 2 - Math.abs(dx), oy = (a.h + b.h) / 2 - Math.abs(dy);
              if (ox <= 0.5 || oy <= 0.5) { continue; }
              moved = true;
              if (ox < oy) { var sx = (dx < 0 ? -ox : ox) / 2; a.x -= sx; b.x += sx; } else { var sy = (dy < 0 ? -oy : oy) / 2; a.y -= sy; b.y += sy; }
            }
          }
        }
        pins.forEach(function (p) {
          p.el.style.setProperty('--dx', Math.round(p.x - p.x0) + 'px');
          p.el.style.setProperty('--dy', Math.round(p.y - p.y0) + 'px');
          p.el.classList.toggle('moved', Math.abs(p.x - p.x0) + Math.abs(p.y - p.y0) > 6);
        });
      };
      map.on('zoomend', run);
      run();
    },

    /** Pin for a car park in a list: free spaces + car price, or "Closed". */
    facilityMarker: function (map, f, query) {
      var cls = !f.open ? 'closed' : (f.free === 0 ? 'full' : (f.free <= 3 ? 'low' : ''));
      var prices = [];
      if (f.car !== null) { prices.push('Car ' + WP.money(f.car) + '/h'); }
      if (f.bike !== null) { prices.push('Motorcycle ' + WP.money(f.bike) + '/h'); }
      return WP.marker(map, f.lat, f.lng, f.open ? f.free : '–', cls,
        '<strong>' + WP.esc(f.name) + '</strong><br>' + WP.esc(f.area) + ' · ' + (f.open ? f.free + ' free' : (f.closed || 'Closed now')) + '<br>' + prices.join(' · ') +
        '<br><a href="' + WP.esc(WP.url('facility.php?id=' + f.id + query)) + '">View &amp; book →</a>',
        f.open ? (f.car !== null ? WP.money(f.car) : 'P') : 'Closed');
    },

    marker: function (map, lat, lng, label, cls, popup, tail) {
      var icon = L.divIcon({ className: 'wp-icon', html: '<div class="wp-marker ' + (cls || '') + '"><b>' + WP.esc(label) + '</b>' + WP.esc(tail || 'P') + '</div>', iconSize: [0, 0] });
      var m = L.marker([lat, lng], { icon: icon, riseOnHover: true }).addTo(map);
      if (popup) { m.bindPopup(popup); }
      return m;
    },

    qr: function (el, text, size) {
      if (!window.qrcode) { el.textContent = text; return; }
      var q = window.qrcode(0, 'M');
      q.addData(text);
      q.make();
      el.innerHTML = q.createSvgTag({ cellSize: size || 6, margin: 2, scalable: true });
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    // Light / dark mode (the first paint is handled by includes/theme_head.php)
    var root = document.documentElement;
    var applyTheme = function (t) {
      root.setAttribute('data-theme', t);
      document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
        var text = t === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
        b.setAttribute('aria-label', text);
        b.title = text;
      });
    };
    var savedTheme = function () { try { return localStorage.getItem('wp-theme'); } catch (e) { return null; } };
    var system = window.matchMedia('(prefers-color-scheme: dark)');
    applyTheme(root.getAttribute('data-theme') || 'light');
    document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
      b.addEventListener('click', function () {
        var t = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('wp-theme', t); } catch (e) { /* private mode: lasts for this page */ }
        applyTheme(t);
      });
    });
    system.addEventListener('change', function (e) { if (!savedTheme()) { applyTheme(e.matches ? 'dark' : 'light'); } });
    window.addEventListener('storage', function (e) { if (e.key === 'wp-theme' && e.newValue) { applyTheme(e.newValue); } });

    // Mobile nav + sidebar
    document.querySelectorAll('[data-toggle-nav]').forEach(function (b) {
      b.addEventListener('click', function () { document.getElementById('topnav').classList.toggle('open'); });
    });
    document.querySelectorAll('[data-toggle-side]').forEach(function (b) {
      b.addEventListener('click', function () { document.body.classList.toggle('side-open'); });
    });
    document.body.addEventListener('click', function (e) {
      if (document.body.classList.contains('side-open') && !e.target.closest('.sidebar') && !e.target.closest('[data-toggle-side]')) {
        document.body.classList.remove('side-open');
      }
    });

    // Flash messages
    document.querySelectorAll('[data-flash]').forEach(function (el) {
      var btn = el.querySelector('[data-dismiss]');
      if (btn) { btn.addEventListener('click', function () { el.remove(); }); }
      if (!el.classList.contains('alert-error')) { setTimeout(function () { el.remove(); }, 6000); }
    });

    // Confirm before destructive submits: <form data-confirm="Are you sure?">
    document.querySelectorAll('form[data-confirm]').forEach(function (f) {
      f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); } });
    });

    // Confirm a specific button: <button data-confirm-click="Sure?">
    document.querySelectorAll('[data-confirm-click]').forEach(function (b) {
      b.addEventListener('click', function (e) { if (!window.confirm(b.getAttribute('data-confirm-click'))) { e.preventDefault(); } });
    });

    // Prevent double submit
    document.querySelectorAll('form[method="post"]').forEach(function (f) {
      f.addEventListener('submit', function (e) {
        if (e.defaultPrevented) { return; }
        var b = f.querySelector('button[type="submit"]:not([formnovalidate])');
        if (b) { setTimeout(function () { b.disabled = true; b.dataset.label = b.innerHTML; b.innerHTML = 'Please wait…'; }, 0); }
      });
    });

    // Tables: on phones every row becomes a small card (labels come from the header row); long lists open 20 rows at a time
    document.querySelectorAll('.table').forEach(function (t) {
      var labels = [].map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
      var rows = [].slice.call(t.querySelectorAll('tbody tr')), step = +t.getAttribute('data-rows') || 20;
      if (!labels.length) { return; }
      rows.forEach(function (tr) {
        [].forEach.call(tr.children, function (td, i) {
          var action = !labels[i] || labels[i] === 'Actions';
          td.setAttribute('data-label', action ? '' : labels[i]);
          td.classList.toggle('cell-actions', action);
          td.classList.toggle('is-empty', !td.textContent.trim() && !td.querySelector('input:not([type=hidden]),select,button,a,svg,.meter'));
        });
      });
      t.classList.add('is-ready');
      t.classList.toggle('is-wide', labels.length > 7);
      if (rows.length <= step + 3) { return; }
      rows.slice(step).forEach(function (tr) { tr.classList.add('is-more'); });
      var bar = document.createElement('div'), more = document.createElement('button');
      var label = function () {
        var left = t.querySelectorAll('.is-more').length;
        more.textContent = left > step ? 'Show ' + step + ' more (' + left + ' left)' : 'Show the last ' + left;
      };
      bar.className = 'table-more';
      more.type = 'button';
      more.className = 'btn btn-outline';
      more.addEventListener('click', function () {
        [].slice.call(t.querySelectorAll('.is-more'), 0, step).forEach(function (tr) { tr.classList.remove('is-more'); });
        if (t.querySelector('.is-more')) { label(); } else { bar.remove(); }
      });
      label();
      bar.appendChild(more);
      t.parentNode.insertAdjacentElement('afterend', bar);
    });

    // Auto-submit filters
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
      el.addEventListener('change', function () { el.form.submit(); });
    });

    // QR codes
    document.querySelectorAll('[data-qr]').forEach(function (el) { WP.qr(el, el.getAttribute('data-qr'), 6); });

    // Countdown timers: <span data-countdown="2026-01-01T10:00:00+06:00" data-reload>
    document.querySelectorAll('[data-countdown]').forEach(function (el) {
      var target = new Date(el.getAttribute('data-countdown')).getTime();
      var tick = function () {
        var s = Math.max(0, Math.floor((target - Date.now()) / 1000));
        var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60);
        el.textContent = h ? h + 'h ' + String(m).padStart(2, '0') + 'm' : m + ':' + String(s % 60).padStart(2, '0');
        if (s === 0) {
          clearInterval(t);
          if (el.hasAttribute('data-reload')) { setTimeout(function () { location.reload(); }, 800); }
        }
      };
      var t = setInterval(tick, 1000);
      tick();
    });

    // Copy buttons
    document.querySelectorAll('[data-copy]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (navigator.clipboard) { navigator.clipboard.writeText(b.getAttribute('data-copy')); }
        WP.toast('Copied to clipboard', 'success');
      });
    });

    // Demo account quick-fill on the login page
    document.querySelectorAll('[data-fill-login]').forEach(function (b) {
      b.addEventListener('click', function () {
        var p = b.getAttribute('data-fill-login').split('|');
        document.getElementById('email').value = p[0];
        document.getElementById('password').value = p[1];
        document.getElementById('password').focus();
      });
    });

    // Print
    document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  });
})();
