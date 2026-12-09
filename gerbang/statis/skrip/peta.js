/* Peta pemesanan penumpang: pilih titik jemput & tujuan, estimasi rute (hitung-rute.php), buat pesanan (buat-pesanan.php). */
(function () {
  var map = window.satsetMap, form = document.getElementById('orderForm');
  if (!map || !form || !window.Satset) return;
  var S = window.Satset;
  var inJ = form.querySelector('[name=pickup]'), inT = form.querySelector('[name=dest]');
  var inCatatan = document.getElementById('catatan'), catatanErr = document.getElementById('catatanErr');
  var price = document.getElementById('price'), priceLbl = document.getElementById('priceLabel');
  var hint = document.getElementById('hint'), btn = document.getElementById('submitBtn');
  var distLbl = document.getElementById('distLabel'), durLbl = document.getElementById('durLabel');

  var pin = function (c) {
    return typeof window.satsetPin === 'function'
      ? window.satsetPin(c)
      : L.divIcon({ className: '', iconSize: [18, 18], html: '<span class="mk" style="background:' + c + '"></span>' });
  };

  function mengandungKontak(teks) {
    if (!teks) return false;
    var bersih = teks.replace(/[\s\-().]/g, '');
    if (/(?:\+?62|0)8\d{7,11}/.test(bersih)) return true;
    if (/\d{9,}/.test(bersih)) return true;
    // Samakan dengan server (mengandungKontakPribadi): kata umum seperti "nomor" dibolehkan untuk patokan ("rumah nomor 12").
    if (/\b(?:wa|whatsapp|telegram|instagram)\b/i.test(teks)) return true;
    if (/(?:^|\s)@[a-z0-9._]{3,}/i.test(teks)) return true;
    return false;
  }

  function validasiCatatan() {
    if (!inCatatan) return true;
    var tidakValid = mengandungKontak(inCatatan.value);
    if (catatanErr) catatanErr.style.display = tidakValid ? 'block' : 'none';
    inCatatan.style.borderColor = tidakValid ? '#b91c1c' : '';
    return !tidakValid;
  }

  if (inCatatan) {
    inCatatan.addEventListener('input', validasiCatatan);
  }

  var st = { A: null, B: null, aktif: 'A', est: null, layer: null, seq: 0, geoSeq: { A: 0, B: 0 }, lastText: { A: '', B: '' } };
  var mk = {
    A: L.marker([0, 0], { icon: pin('#0f766e'), draggable: true }),
    B: L.marker([0, 0], { icon: pin('#0b3b3a'), draggable: true })
  };
  var inp = { A: inJ, B: inT };

  function label(ll) { return ll[0].toFixed(5) + ', ' + ll[1].toFixed(5); }
  function reverse(ll) {
    return fetch('https://nominatim.openstreetmap.org/reverse?format=json&zoom=18&lat=' + ll[0] + '&lon=' + ll[1])
      .then(function (r) { return r.json(); })
      .then(function (d) { return (d && d.display_name) ? d.display_name.split(',').slice(0, 3).join(',').trim() : label(ll); })
      .catch(function () { return label(ll); });
  }
  function geocode(q) {
    return fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q + ', Surabaya'))
      .then(function (r) { return r.json(); })
      .then(function (l) { return (l && l[0]) ? [parseFloat(l[0].lat), parseFloat(l[0].lon)] : null; })
      .catch(function () { return null; });
  }

  function setPoint(k, ll, text) {
    st[k] = ll;
    mk[k].setLatLng(ll).addTo(map);
    if (text != null) inp[k].value = text;
    st.lastText[k] = inp[k].value.trim();
    return estimate();
  }
  function setFromMap(k, ll) {
    inp[k].value = label(ll);
    st.lastText[k] = inp[k].value.trim();
    var p = setPoint(k, ll);
    reverse(ll).then(function (t) {
      if (st[k] === ll) {
        inp[k].value = t;
        st.lastText[k] = t.trim();
      }
    });
    return p;
  }

  function resolveField(k, showMissingToast) {
    var q = inp[k].value.trim();
    if (!q) {
      st[k] = null;
      st.lastText[k] = '';
      return estimate();
    }
    if (st[k] && st.lastText[k] === q) return Promise.resolve(st[k]);

    var g = ++st.geoSeq[k];
    lock('Mencari alamat…');
    hint.textContent = 'Mencari koordinat "' + q + '"…';
    return geocode(q).then(function (ll) {
      if (g !== st.geoSeq[k]) return null;
      if (ll) {
        st[k] = ll;
        mk[k].setLatLng(ll).addTo(map);
        st.lastText[k] = q;
        return estimate();
      }
      st[k] = null;
      if (showMissingToast) S.toast('Alamat "' + q + '" tidak ditemukan. Klik peta untuk memilih titik.');
      return estimate();
    });
  }

  map.on('click', function (e) {
    var ll = [e.latlng.lat, e.latlng.lng];
    var k = !st.A ? 'A' : (!st.B ? 'B' : st.aktif);
    setFromMap(k, ll);
    st.aktif = k === 'A' ? 'B' : 'A';
  });
  ['A', 'B'].forEach(function (k) {
    inp[k].addEventListener('focus', function () { st.aktif = k; });
    inp[k].addEventListener('change', function () { resolveField(k, true); });
    inp[k].addEventListener('blur', function () { resolveField(k, false); });
    mk[k].on('dragend', function () { setFromMap(k, [mk[k].getLatLng().lat, mk[k].getLatLng().lng]); });
  });

  var me = document.getElementById('useMyLoc');
  if (me) me.addEventListener('click', function () {
    if (!navigator.geolocation) return S.toast('Peramban tidak mendukung lokasi.');
    navigator.geolocation.getCurrentPosition(function (p) {
      setFromMap('A', [p.coords.latitude, p.coords.longitude]);
      st.aktif = 'B';
      map.setView([p.coords.latitude, p.coords.longitude], 15);
    }, function () { S.toast('Izin lokasi ditolak. Klik peta untuk memilih titik jemput.'); });
  });

  function clamp(v) {
    var lo = st.est ? Number(st.est.harga_min) || 5000 : 5000;
    var hi = st.est ? Number(st.est.harga_maks) || 10000000 : 10000000;
    return Math.min(hi, Math.max(lo, v));
  }
  function showPrice(v) { price.value = v; priceLbl.textContent = S.rupiah(v); }
  document.querySelectorAll('[data-step]').forEach(function (b) {
    b.addEventListener('click', function () { showPrice(clamp(parseInt(price.value || '0', 10) + parseInt(b.dataset.step, 10))); });
  });

  var LABEL = 'Cari Driver — Satset';
  function lock(txt) { btn.disabled = true; btn.textContent = txt; }

  function estimate() {
    st.est = null;
    if (!st.A || !st.B) {
      lock(st.A ? 'Pilih titik tujuan dulu' : 'Pilih titik jemput dulu');
      return Promise.resolve(null);
    }
    var n = ++st.seq;
    lock('Menghitung rute…');
    hint.textContent = 'Menghitung rute…';
    return S.api('hitung-rute.php', {
      method: 'POST',
      body: { jemput_lat: st.A[0], jemput_lng: st.A[1], tujuan_lat: st.B[0], tujuan_lng: st.B[1] }
    }).then(function (d) {
      if (n !== st.seq) return null;
      st.est = d;
      distLbl.textContent = String(d.jarak_km).replace('.', ',') + ' km';
      durLbl.textContent = '± ' + d.estimasi_menit + ' mnt';
      hint.textContent = 'Rekomendasi ' + S.rupiah(d.tarif_rekomendasi) + ' · rentang ' + S.rupiah(d.harga_min) + ' – ' + S.rupiah(d.harga_maks);
      showPrice(clamp(Math.round(Number(d.tarif_rekomendasi) / 1000) * 1000));
      btn.disabled = false;
      btn.textContent = LABEL;
      try {
        if (st.layer) map.removeLayer(st.layer);
        if (d.rute_geojson) {
          st.layer = L.geoJSON(d.rute_geojson, { style: { color: '#0d9488', weight: 5 } }).addTo(map);
          map.fitBounds(st.layer.getBounds(), { padding: [40, 40] });
        }
      } catch (err) { console.error('Gagal menggambar rute:', err); }
      return d;
    }).catch(function (e) {
      if (n !== st.seq) return null;
      console.error('hitung-rute gagal:', e);
      hint.textContent = e.message || 'Gagal menghitung rute.';
      lock('Rute belum tersedia — ubah titik');
      return null;
    });
  }

  function kirimPesanan() {
    if (!st.est || !st.A || !st.B) return;
    if (!validasiCatatan()) {
      S.toast('Catatan tidak boleh berisi nomor HP atau informasi kontak.');
      if (inCatatan) inCatatan.focus();
      return;
    }
    lock('Mencari driver…');
    var catatanVal = inCatatan ? inCatatan.value.trim().slice(0, 150) : '';
    var body = {
      jemput_lat: st.A[0], jemput_lng: st.A[1], jemput_alamat: inJ.value.trim().slice(0, 255) || null,
      tujuan_lat: st.B[0], tujuan_lng: st.B[1], tujuan_alamat: inT.value.trim().slice(0, 255) || null,
      harga_ajuan: parseInt(price.value, 10),
      catatan: catatanVal || null
    };
    S.api('buat-pesanan.php', { method: 'POST', body: body })
      .then(function (d) { location.href = S.base + '/penumpang/tawaran.php?id_pesanan=' + d.id_pesanan; })
      .catch(function (e) { S.toast(e.message); hint.textContent = e.message; btn.disabled = false; btn.textContent = LABEL; });
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (!validasiCatatan()) {
      S.toast('Catatan tidak boleh berisi nomor HP atau informasi kontak.');
      if (inCatatan) inCatatan.focus();
      return;
    }
    if (st.est && st.A && st.B) {
      kirimPesanan();
      return;
    }
    Promise.all([resolveField('A', true), resolveField('B', true)]).then(function () {
      if (st.est && st.A && st.B) kirimPesanan();
    });
  });

  if (inJ.value.trim() || inT.value.trim()) {
    Promise.all([resolveField('A', false), resolveField('B', false)]);
  } else {
    lock('Pilih titik jemput dulu');
  }
})();