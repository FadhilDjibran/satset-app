/* Halaman perjalanan Satset: render marker jemput/tujuan/driver, rute, dan update status/posisi. */
(function () {
  var cfg = window.SATSET_PERJALANAN || window.SATSET_PESANAN || {};
  var S = window.Satset;
  if (!S) return;

  var mapElId = cfg.mapId || (document.getElementById('tripLeafletMap') ? 'tripLeafletMap' : 'map');
  var mapEl = document.getElementById(mapElId);
  var map = (mapElId === 'map' && window.satsetMap) ? window.satsetMap : null;

  if (!map && mapEl && typeof L !== 'undefined') {
    var center = Array.isArray(cfg.jemput) ? cfg.jemput : [-7.2575, 112.7521];
    map = L.map(mapElId).setView(center, 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);
  }

  var statusEl = document.getElementById('statusPerjalanan') || document.getElementById('statusMsg');
  var listEl = document.getElementById('logPerjalanan') || document.getElementById('offerList');

  var pin = function (c) {
    return typeof window.satsetPin === 'function'
      ? window.satsetPin(c)
      : L.divIcon({ className: '', iconSize: [18, 18], html: '<span class="mk" style="background:' + c + '"></span>' });
  };

  function isValidLatLng(ll) {
    return Array.isArray(ll) && ll.length === 2
      && Number.isFinite(Number(ll[0])) && Number.isFinite(Number(ll[1]));
  }

  function renderMap() {
    if (!map) return;
    var bounds = [];

    if (isValidLatLng(cfg.jemput)) {
      var j = [Number(cfg.jemput[0]), Number(cfg.jemput[1])];
      L.marker(j, { icon: pin('#0f766e') }).addTo(map).bindTooltip('Titik Jemput');
      bounds.push(j);
    }

    if (isValidLatLng(cfg.tujuan)) {
      var t = [Number(cfg.tujuan[0]), Number(cfg.tujuan[1])];
      L.marker(t, { icon: pin('#0b3b3a') }).addTo(map).bindTooltip('Titik Tujuan');
      bounds.push(t);
    }

    if (cfg.rute) {
      try {
        var rLayer = L.geoJSON(cfg.rute, { style: { color: '#00A896', weight: 5 } }).addTo(map);
        if (rLayer.getBounds && rLayer.getBounds().isValid()) {
          map.fitBounds(rLayer.getBounds(), { padding: [40, 40] });
          setTimeout(function () { map.invalidateSize(); }, 150);
          return;
        }
      } catch (e) {
        console.error('Gagal menggambar rute perjalanan:', e);
      }
    }

    if (bounds.length > 1) {
      map.fitBounds(bounds, { padding: [40, 40] });
    } else if (bounds.length === 1) {
      map.setView(bounds[0], 15);
    }

    setTimeout(function () { map.invalidateSize(); }, 150);
  }

  function kirimPosisiDriver() {
    if (cfg.peran !== 'driver' && cfg.role !== 'driver') return;
    if (!navigator.geolocation) return;
    navigator.geolocation.getCurrentPosition(function (pos) {
      var ll = [pos.coords.latitude, pos.coords.longitude];
      S.api('kirim-posisi.php', {
        method: 'PUT',
        body: { posisi_lat: ll[0], posisi_lng: ll[1] }
      }).catch(function () {});
    }, function () {}, { enableHighAccuracy: true, maximumAge: 10000, timeout: 10000 });
  }

  renderMap();

  if (cfg.peran === 'driver' || cfg.role === 'driver') {
    kirimPosisiDriver();
    S.poll(kirimPosisiDriver, 6000);
  }

  if (statusEl && cfg.status) {
    statusEl.textContent = 'Status: ' + cfg.status;
  }
  if (listEl && !listEl.innerHTML.trim() && cfg.id) {
    listEl.innerHTML = '<p class="muted small">Pesanan #' + S.esc(cfg.id) + ' sedang berlangsung.</p>';
  }
})();