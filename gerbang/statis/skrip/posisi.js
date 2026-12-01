/* Pelacakan posisi driver secara langsung untuk halaman penumpang/perjalanan.php */
(function () {
  var cfg = window.SATSET_TRIP;
  var S = window.Satset;
  if (!cfg || !S || typeof L === 'undefined') return;

  var mapEl = document.getElementById('map');
  var map = window.satsetMap;
  if (!map && mapEl) {
    var center = Array.isArray(cfg.jemput) ? cfg.jemput : [-7.2575, 112.7521];
    map = L.map('map').setView(center, 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);
  }
  if (!map) return;

  var pin = function (c) {
    return typeof window.satsetPin === 'function'
      ? window.satsetPin(c)
      : L.divIcon({ className: '', iconSize: [18, 18], html: '<span class="mk" style="background:' + c + '"></span>' });
  };

  var driverIcon = L.divIcon({
    className: '',
    iconSize: [34, 34],
    iconAnchor: [17, 17],
    html: '<div style="width:34px;height:34px;border-radius:50%;background:#064E47;color:#fff;border:3px solid #fff;box-shadow:0 4px 12px rgba(0,0,0,.3);display:flex;align-items:center;justify-content:center;font-size:16px">🛵</div>'
  });

  var bounds = [];
  if (Array.isArray(cfg.jemput) && cfg.jemput.length === 2) {
    L.marker(cfg.jemput, { icon: pin('#00A896') }).addTo(map).bindTooltip('Titik Jemput');
    bounds.push(cfg.jemput);
  }
  if (Array.isArray(cfg.tujuan) && cfg.tujuan.length === 2) {
    L.marker(cfg.tujuan, { icon: pin('#064E47') }).addTo(map).bindTooltip('Titik Tujuan');
    bounds.push(cfg.tujuan);
  }
  if (cfg.rute) {
    try {
      var rLayer = L.geoJSON(cfg.rute, { style: { color: '#00A896', weight: 5, opacity: 0.85 } }).addTo(map);
      if (rLayer.getBounds && rLayer.getBounds().isValid()) {
        map.fitBounds(rLayer.getBounds(), { padding: [45, 45] });
      }
    } catch (e) {
      console.error('Gagal menggambar rute:', e);
    }
  } else if (bounds.length > 1) {
    map.fitBounds(bounds, { padding: [45, 45] });
  }
  setTimeout(function () { map.invalidateSize(); }, 150);

  var driverMarker = null;
  var animFrame = null;
  var statusSekarang = cfg.status;

  function gerakkanMarker(lat, lng) {
    var target = L.latLng(lat, lng);
    if (!driverMarker) {
      driverMarker = L.marker(target, { icon: driverIcon, zIndexOffset: 1000 })
        .addTo(map)
        .bindTooltip('Driver kamu');
      return;
    }
    var awal = driverMarker.getLatLng();
    if (awal.distanceTo(target) < 1) {
      driverMarker.setLatLng(target);
      return;
    }
    if (animFrame) cancelAnimationFrame(animFrame);
    var mulai = performance.now();
    var durasi = 900;
    function langkah(waktu) {
      var t = Math.min(1, (waktu - mulai) / durasi);
      var curLat = awal.lat + (target.lat - awal.lat) * t;
      var curLng = awal.lng + (target.lng - awal.lng) * t;
      driverMarker.setLatLng([curLat, curLng]);
      if (t < 1) animFrame = requestAnimationFrame(langkah);
    }
    animFrame = requestAnimationFrame(langkah);
  }

  function perbaruiUIStatus(status) {
    if (!status || status === statusSekarang) return;
    statusSekarang = status;

    var head = document.getElementById('trackHead');
    var sub = document.getElementById('trackSub');
    var steps = document.querySelectorAll('.stepper .step-item');
    var cancelForm = document.querySelector('form input[name="action"][value="cancel"]');

    if (status === 'disepakati' || status === 'menuju_jemput') {
      if (head) head.textContent = 'Driver menuju kamu';
      if (sub) sub.textContent = status === 'disepakati' ? 'Driver bersiap menuju titik jemputmu' : 'Driver sedang menuju titik jemput';
    } else if (status === 'penumpang_naik' || status === 'berjalan') {
      if (head) head.textContent = 'Sedang dalam perjalanan';
      if (sub) sub.textContent = 'Menuju titik tujuan';
      if (steps.length >= 2) {
        steps[0].className = 'step-item done';
        steps[1].className = 'step-item active';
      }
      if (cancelForm && cancelForm.parentElement) {
        cancelForm.parentElement.style.display = 'none';
      }
    } else if (status === 'selesai') {
      location.reload();
    } else if (status === 'dibatalkan' || status === 'kedaluwarsa') {
      location.reload();
    }
  }

  function pantau() {
    var reqPerjalanan = S.api('pantau-perjalanan.php?id_pesanan=' + encodeURIComponent(cfg.id))
      .then(function (d) {
        if (!d) return;
        if (d.status) perbaruiUIStatus(d.status);
        var pos = d.posisi_driver || d.driver || d;
        var lat = Number(pos.posisi_lat != null ? pos.posisi_lat : pos.lat);
        var lng = Number(pos.posisi_lng != null ? pos.posisi_lng : pos.lng);
        if (Number.isFinite(lat) && Number.isFinite(lng) && (lat !== 0 || lng !== 0)) {
          gerakkanMarker(lat, lng);
        }
      })
      .catch(function () {});

    var reqPosisi = S.api('pantau-posisi.php?id_pesanan=' + encodeURIComponent(cfg.id))
      .then(function (p) {
        if (!p) return;
        var lat = Number(p.posisi_lat != null ? p.posisi_lat : p.lat);
        var lng = Number(p.posisi_lng != null ? p.posisi_lng : p.lng);
        if (Number.isFinite(lat) && Number.isFinite(lng) && (lat !== 0 || lng !== 0)) {
          gerakkanMarker(lat, lng);
        }
      })
      .catch(function () {});

    return Promise.all([reqPerjalanan, reqPosisi]);
  }

  pantau();
  if (['disepakati', 'menuju_jemput', 'penumpang_naik', 'berjalan'].indexOf(cfg.status) > -1) {
    S.poll(pantau, 3000);
  }
})();