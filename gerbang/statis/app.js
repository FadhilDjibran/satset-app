/* Peta dasar Leaflet. Titik, rute, dan marker ditambahkan oleh skrip tiap halaman (statis/skrip/*.js). */
(function () {
  window.satsetPin = function (c) {
    if (!window.L) return null;
    return L.divIcon({ className: '', iconSize: [18, 18], html: '<span class="mk" style="background:' + c + '"></span>' });
  };
  var el = document.getElementById('map');
  if (el && window.L) {
    var map = L.map('map', { zoomControl: false }).setView([-7.2575, 112.7521], 12);
    L.control.zoom({ position: 'bottomright' }).addTo(map);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);
    window.satsetMap = map;
    setTimeout(function () { map.invalidateSize(); }, 200);
    window.addEventListener('resize', function () { map.invalidateSize(); });
  }
})();