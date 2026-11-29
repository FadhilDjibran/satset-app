(function () {
  // ---- Peta (Leaflet + OSM) ----
  var el = document.getElementById('map');
  if (el && window.L) {
    var mode = el.dataset.mode;
    var A = [-7.2905, 112.7260], B = [-7.2620, 112.7390], ME = [-7.2760, 112.7330];
    var map = L.map('map', { zoomControl: false }).setView(ME, 13);
    L.control.zoom({ position: 'bottomright' }).addTo(map);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    var pin = function (c) {
      return L.divIcon({
        className: '',
        iconSize: [18, 18],
        html: '<span class="mk" style="background:' + c + '"></span>'
      });
    };

    if (mode === 'route' || mode === 'offers') {
      var mA = L.marker(A, { icon: pin('#0f766e') }).addTo(map);
      var mB = L.marker(B, { icon: pin('#0b3b3a') }).addTo(map);
      var line = L.polyline([A, B], { color: '#0d9488', weight: 5 }).addTo(map);

      function drawRoute(p1, p2) {
        mA.setLatLng(p1);
        mB.setLatLng(p2);
        line.setLatLngs([p1, p2]);
        fetch('https://router.project-osrm.org/route/v1/driving/' + p1[1] + ',' + p1[0] + ';' + p2[1] + ',' + p2[0] + '?overview=full&geometries=geojson')
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (!d.routes || !d.routes[0]) return;
            var rt = d.routes[0];
            line.setLatLngs(rt.geometry.coordinates.map(function (c) { return [c[1], c[0]]; }));
            map.fitBounds(line.getBounds(), { padding: [40, 40] });

            // Update jarak & estimasi waktu jika elemennya diberi id/class
            var kmEl = document.getElementById('distLabel');
            var minEl = document.getElementById('durLabel');
            if (kmEl) kmEl.textContent = (rt.distance / 1000).toFixed(1).replace('.', ',') + ' km';
            if (minEl) minEl.textContent = '± ' + Math.max(1, Math.round(rt.duration / 60)) + ' mnt';
          })
          .catch(function () {
            map.fitBounds(line.getBounds(), { padding: [40, 40] });
          });
      }

      drawRoute(A, B);

      function geocode(q, fallback) {
        if (!q || !q.trim()) return Promise.resolve(fallback);
        return fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q + ', Surabaya'))
          .then(function (r) { return r.json(); })
          .then(function (list) {
            return (list && list[0]) ? [parseFloat(list[0].lat), parseFloat(list[0].lon)] : fallback;
          })
          .catch(function () { return fallback; });
      }

      var pickupInp = document.querySelector('input[name="pickup"]');
      var destInp = document.querySelector('input[name="dest"]');
      if (pickupInp && destInp && mode === 'route') {
        var syncRoute = function () {
          Promise.all([geocode(pickupInp.value, A), geocode(destInp.value, B)])
            .then(function (res) {
              A = res[0];
              B = res[1];
              drawRoute(A, B);
            });
        };
        pickupInp.addEventListener('change', syncRoute);
        destInp.addEventListener('change', syncRoute);
      }

      if (mode === 'offers') {
        [[-7.284, 112.728], [-7.279, 112.739], [-7.270, 112.733]].forEach(function (p) {
          L.marker(p, { icon: pin('#14b8a6') }).addTo(map);
        });
      }
    }
    setTimeout(function () { map.invalidateSize(); }, 200);
    window.addEventListener('resize', function () { map.invalidateSize(); });
  }

  // ---- Stepper harga ----
  var price = document.getElementById('price');
  if (price) {
    var lbl = document.getElementById('priceLabel');
    document.querySelectorAll('[data-step]').forEach(function (b) {
      b.addEventListener('click', function () {
        var v = Math.max(5000, parseInt(price.value, 10) + parseInt(b.dataset.step, 10));
        price.value = v;
        lbl.textContent = 'Rp ' + v.toLocaleString('id-ID');
      });
    });
  }

  // ---- Tolak tawaran ----
  document.querySelectorAll('[data-dismiss]').forEach(function (b) {
    b.addEventListener('click', function () { b.closest('[data-offer]').remove(); });
  });

  // ---- Driver: online toggle, tawar, terima ----
  var on = document.getElementById('online');
  if (on) on.addEventListener('change', function () {
    document.getElementById('onlineLbl').textContent = on.checked ? 'Online' : 'Offline';
    document.getElementById('orderList').style.opacity = on.checked ? 1 : .4;
  });
  document.querySelectorAll('[data-counter]').forEach(function (b) {
    b.addEventListener('click', function () {
      var amt = b.closest('.card').querySelector('.amt b');
      var cur = parseInt(amt.textContent.replace(/\D/g, ''), 10) + parseInt(b.dataset.counter, 10);
      amt.textContent = 'Rp ' + cur.toLocaleString('id-ID');
    });
  });
  document.querySelectorAll('[data-accept]').forEach(function (b) {
    b.addEventListener('click', function () { b.textContent = 'Diterima ✓'; b.disabled = true; });
  });
})();

// ---- Ubah metode bayar ----
(function () {
  var b = document.getElementById('payChange'), l = document.getElementById('payLabel');
  if (!b) return;
  var m = ['Tunai', 'E-Wallet', 'Transfer'], i = 0;
  b.addEventListener('click', function (e) { e.preventDefault(); i = (i + 1) % m.length; l.textContent = m[i]; });
})();
