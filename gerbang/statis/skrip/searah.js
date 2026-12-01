/* Mode searah pengemudi: atur titik tujuan searah (atur-searah.php), pantau pesanan searah (pesanan-sekitar.php),
   dan kirim/terima/tolak/tawar balik tawaran (kirim-tawaran.php). */
(function () {
  var cfg = window.SATSET_SEARAH || window.SATSET_DRIVER || {};
  var S = window.Satset, map = window.satsetMap;
  if (!S) return;

  var form = document.getElementById('searahForm') || document.querySelector('form[data-searah]') || document.querySelector('form');
  var inTujuan = (form && (form.querySelector('[name=tujuan]') || form.querySelector('[name=dest]') || form.querySelector('[name=tujuan_alamat]')))
    || document.getElementById('searahDest') || document.getElementById('tujuan');
  var inLat = document.getElementById('tujuan_lat') || (form && form.querySelector('[name=tujuan_lat]'));
  var inLng = document.getElementById('tujuan_lng') || (form && form.querySelector('[name=tujuan_lng]'));
  var btnAktif = document.getElementById('btnAktifkanSearah') || document.getElementById('toggleSearah') || (form && form.querySelector('button[type=submit]'));
  var btnNonaktif = document.getElementById('btnNonaktifkanSearah') || document.getElementById('stopSearah');
  var statusEl = document.getElementById('searahStatus') || document.getElementById('statusMsg');
  var list = document.getElementById('orderList') || document.getElementById('searahOrderList');

  var aktif = !!(cfg.aktif || cfg.searah_aktif || cfg.online);
  var destLL = null, curLL = null, busy = false, stopPoll = null;
  var orders = [], pair = {}, probed = {}, hidden = {}, counter = {};
  var layer = map ? L.layerGroup().addTo(map) : null;
  var mkDest = null, mkMe = null;

  if (cfg.tujuan && Array.isArray(cfg.tujuan) && cfg.tujuan.length === 2) {
    destLL = [Number(cfg.tujuan[0]), Number(cfg.tujuan[1])];
  } else if (inLat && inLng && inLat.value && inLng.value) {
    destLL = [parseFloat(inLat.value), parseFloat(inLng.value)];
  }

  var pin = function (c) {
    return typeof window.satsetPin === 'function'
      ? window.satsetPin(c)
      : L.divIcon({ className: '', iconSize: [18, 18], html: '<span class="mk" style="background:' + c + '"></span>' });
  };

  function fmtCoord(ll) {
    return Number(ll[0]).toFixed(5) + ', ' + Number(ll[1]).toFixed(5);
  }

  function reverse(ll) {
    return fetch('https://nominatim.openstreetmap.org/reverse?format=json&zoom=18&lat=' + ll[0] + '&lon=' + ll[1])
      .then(function (r) { return r.json(); })
      .then(function (d) { return (d && d.display_name) ? d.display_name.split(',').slice(0, 3).join(',').trim() : fmtCoord(ll); })
      .catch(function () { return fmtCoord(ll); });
  }

  function geocode(q) {
    return fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q + ', Surabaya'))
      .then(function (r) { return r.json(); })
      .then(function (l) { return (l && l[0]) ? [parseFloat(l[0].lat), parseFloat(l[0].lon)] : null; })
      .catch(function () { return null; });
  }

  function setDest(ll, text) {
    destLL = [Number(ll[0]), Number(ll[1])];
    if (inLat) inLat.value = destLL[0];
    if (inLng) inLng.value = destLL[1];
    if (text != null && inTujuan) inTujuan.value = text;
    if (map) {
      if (mkDest) mkDest.setLatLng(destLL);
      else mkDest = L.marker(destLL, { icon: pin('#0b3b3a'), draggable: true }).addTo(map).bindTooltip('Tujuan searah');
      mkDest.off('dragend').on('dragend', function () {
        var p = mkDest.getLatLng();
        destLL = [p.lat, p.lng];
        if (inLat) inLat.value = destLL[0];
        if (inLng) inLng.value = destLL[1];
        if (inTujuan) inTujuan.value = fmtCoord(destLL);
        reverse(destLL).then(function (t) {
          if (inTujuan && destLL && Math.abs(destLL[0] - p.lat) < 1e-6) inTujuan.value = t;
        });
      });
    }
  }

  function setStatus(txt) {
    if (statusEl) statusEl.textContent = txt || '';
  }

  function posisi() {
    return new Promise(function (ok, no) {
      if (curLL) return ok({ latitude: curLL[0], longitude: curLL[1] });
      if (!navigator.geolocation) return no(new Error('GPS tidak tersedia. Klik peta untuk mengatur posisi.'));
      navigator.geolocation.getCurrentPosition(
        function (p) { ok(p.coords); },
        function () { no(new Error('Izin lokasi ditolak. Klik peta untuk mengatur posisi.')); },
        { enableHighAccuracy: true, maximumAge: 10000, timeout: 10000 }
      );
    });
  }

  function kirimPosisi() {
    return posisi().then(function (c) {
      curLL = [Number(c.latitude), Number(c.longitude)];
      if (map) {
        if (mkMe) mkMe.setLatLng(curLL);
        else mkMe = L.marker(curLL, { icon: pin('#0f766e'), zIndexOffset: 900 }).addTo(map).bindTooltip('Posisimu');
      }
      return S.api('kirim-posisi.php', { method: 'PUT', body: { posisi_lat: curLL[0], posisi_lng: curLL[1] } }).catch(function () {});
    });
  }

  function nama1(o) { return o.jemput_alamat || (Number(o.jemput_lat).toFixed(4) + ', ' + Number(o.jemput_lng).toFixed(4)); }
  function nama2(o) { return o.tujuan_alamat || (Number(o.tujuan_lat).toFixed(4) + ', ' + Number(o.tujuan_lng).toFixed(4)); }

  function card(o, i) {
    var pr = pair[o.id_pesanan], t = pr && pr.tawaran_terbaru, aksi = pr ? (pr.aksi_diizinkan || []) : null;
    var harga = t ? t.harga : o.harga_ajuan;
    var tag = !t ? 'Harga penumpang' : (t.pengaju === 'driver' ? 'Tawaranmu' : 'Tawar balik penumpang');
    var sisa = Math.max(0, Number(o.sisa_detik) || 0);
    var h = '<article class="card offer' + (i === 0 ? ' hl' : '') + '" data-id="' + o.id_pesanan + '">' +
      '<div class="offer-top"><span class="avatar lg">#' + o.id_pesanan + '</span>' +
      '<div class="who"><b>Pesanan #' + o.id_pesanan + '</b><small>' + o.jarak_ke_jemput_km + ' km dari kamu · ' + o.jarak_km + ' km · ± ' + o.estimasi_menit + ' mnt</small></div>' +
      '<div class="amt"><b>' + S.rupiah(harga) + '</b><small class="tag">' + tag + '</small></div></div>' +
      '<div class="trip"><small><i class="dot a"></i>' + S.esc(nama1(o)) + '</small><small><i class="dot b"></i>' + S.esc(nama2(o)) + '</small></div>' +
      '<small class="muted">Sisa waktu ' + Math.floor(sisa / 60) + ':' + ('0' + (sisa % 60)).slice(-2) + ' · rentang ' + S.rupiah(o.harga_min) + ' – ' + S.rupiah(o.harga_maks) + '</small>';

    if (!pr) {
      var d2 = Number(o.harga_ajuan) + 2000, d5 = Number(o.harga_ajuan) + 5000;
      h += '<div class="btns three">' +
        '<button type="button" class="btn ghost" data-act="kirim" data-h="' + d2 + '"' + (d2 > Number(o.harga_maks) ? ' disabled' : '') + '>+2.000</button>' +
        '<button type="button" class="btn ghost" data-act="kirim" data-h="' + d5 + '"' + (d5 > Number(o.harga_maks) ? ' disabled' : '') + '>+5.000</button>' +
        '<button type="button" class="btn" data-act="terima_awal">Terima</button></div>' +
        '<button type="button" class="btn ghost" style="padding:8px" data-act="tolak_awal">Tolak</button>';
    } else if (aksi.length) {
      h += '<div class="btns">';
      if (aksi.indexOf('tolak') > -1) h += '<button type="button" class="btn ghost" data-act="tolak" data-t="' + t.id_tawaran + '">Tolak</button>';
      if (aksi.indexOf('terima') > -1) h += '<button type="button" class="btn" data-act="terima" data-t="' + t.id_tawaran + '">Terima ' + S.rupiah(t.harga) + '</button>';
      h += '</div>';
      if (aksi.indexOf('tawar_balik') > -1) {
        h += counter[t.id_tawaran]
          ? '<div class="btns"><input type="number" class="counter" min="' + o.harga_min + '" max="' + o.harga_maks + '" step="1000" value="' + (Number(t.harga) + 2000) + '" style="padding:10px;border:1.5px solid var(--line);border-radius:10px;font:inherit"><button type="button" class="btn" data-act="kirim-balik" data-t="' + t.id_tawaran + '">Kirim</button></div>'
          : '<button type="button" class="btn ghost" data-act="buka-balik" data-t="' + t.id_tawaran + '">Tawar balik</button>';
      }
    } else {
      h += '<small class="muted">' + (t.status === 'ditolak' ? 'Tawaran ditolak.' : 'Menunggu respons penumpang…') + '</small>';
    }
    return h + '</article>';
  }

  function render() {
    if (!list) return;
    if (document.activeElement && document.activeElement.classList.contains('counter')) return;
    var vis = orders.filter(function (o) { return !hidden[o.id_pesanan]; });
    list.innerHTML = vis.length ? vis.map(card).join('') : '<p class="muted center" style="padding:18px 0">Belum ada pesanan searah di sekitarmu.</p>';
    if (aktif) setStatus(vis.length ? '' : 'Mencari pesanan searah…');
    if (layer) {
      layer.clearLayers();
      vis.forEach(function (o) {
        L.marker([o.jemput_lat, o.jemput_lng], { icon: pin('#0d9488') })
          .addTo(layer)
          .bindTooltip('#' + o.id_pesanan + ' ' + S.rupiah(o.harga_ajuan));
      });
    }
  }

  function tick() {
    if (!aktif) return Promise.resolve();
    return kirimPosisi().then(function () {
      return S.api('pesanan-sekitar.php?batas=20&searah=1');
    }).then(function (rows) {
      orders = Array.isArray(rows) ? rows : [];
      return Promise.all(orders.map(function (o) {
        var id = o.id_pesanan;
        if (probed[id] && !pair[id]) return null;
        return S.api('pantau-tawaran.php?id_pesanan=' + id).then(function (d) {
          probed[id] = true;
          pair[id] = (d.pasangan || [])[0] || null;
        }).catch(function (e) { if (e && e.status === 404) probed[id] = true; });
      }));
    }).then(render).catch(function (e) {
      setStatus(e && e.message ? e.message : 'Gagal memuat pesanan searah.');
    });
  }

  function startPoll() {
    if (stopPoll) { stopPoll(); stopPoll = null; }
    if (!aktif) return;
    setStatus('Mode searah aktif. Mencari pesanan…');
    tick();
    stopPoll = S.poll(tick, 5000);
  }

  function stopPolling() {
    if (stopPoll) { stopPoll(); stopPoll = null; }
    if (list) list.innerHTML = '';
    if (layer) layer.clearLayers();
    setStatus('Mode searah nonaktif.');
  }

  function simpanSearah(enable) {
    if (busy) return;
    var promiseDest = Promise.resolve(destLL);
    if (enable && !destLL && inTujuan && inTujuan.value.trim()) {
      promiseDest = geocode(inTujuan.value.trim()).then(function (ll) {
        if (ll) setDest(ll, inTujuan.value.trim());
        return ll;
      });
    }
    busy = true;
    promiseDest.then(function (ll) {
      if (enable && !ll) {
        S.toast('Pilih atau ketik tujuan searah terlebih dahulu.');
        throw new Error('no-dest');
      }
      var payload = enable
        ? { aktif: true, status_searah: true, tujuan_lat: ll[0], tujuan_lng: ll[1], tujuan_alamat: inTujuan ? inTujuan.value.trim() : null }
        : { aktif: false, status_searah: false };
      return S.api('atur-searah.php', { method: 'POST', body: payload });
    }).then(function () {
      aktif = enable;
      S.toast(enable ? 'Mode searah diaktifkan.' : 'Mode searah dimatikan.', true);
      if (aktif) startPoll(); else stopPolling();
    }).catch(function (e) {
      if (e && e.message === 'no-dest') return;
      S.toast(e && e.message ? e.message : 'Gagal memperbarui mode searah.');
    }).then(function () { busy = false; });
  }

  if (inTujuan) {
    inTujuan.addEventListener('change', function () {
      var q = inTujuan.value.trim();
      if (!q) { destLL = null; return; }
      geocode(q).then(function (ll) {
        if (ll) {
          setDest(ll);
          if (map) map.setView(ll, 14);
        } else {
          S.toast('Alamat "' + q + '" tidak ditemukan. Klik peta untuk memilih tujuan.');
        }
      });
    });
  }

  if (map) {
    map.on('click', function (e) {
      var ll = [e.latlng.lat, e.latlng.lng];
      if (!destLL || (inTujuan && document.activeElement === inTujuan)) {
        setDest(ll, fmtCoord(ll));
        reverse(ll).then(function (t) { if (inTujuan && destLL && fmtCoord(destLL) === fmtCoord(ll)) inTujuan.value = t; });
      } else {
        curLL = ll;
        if (mkMe) mkMe.setLatLng(ll);
        else mkMe = L.marker(ll, { icon: pin('#0f766e'), zIndexOffset: 900 }).addTo(map).bindTooltip('Posisimu');
        kirimPosisi().then(function () { if (aktif) tick(); });
      }
    });
  }

  if (form) {
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      simpanSearah(true);
    });
  }
  if (btnAktif && (!form || btnAktif.type !== 'submit')) {
    btnAktif.addEventListener('click', function () { simpanSearah(true); });
  }
  if (btnNonaktif) {
    btnNonaktif.addEventListener('click', function () { simpanSearah(false); });
  }

  if (list) {
    list.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-act]');
      if (!b || b.disabled || busy) return;
      var art = b.closest('article');
      if (!art) return;
      var id = parseInt(art.dataset.id, 10), act = b.dataset.act, body, t = parseInt(b.dataset.t, 10);
      if (act === 'buka-balik') { counter[t] = true; return render(); }
      if (act === 'kirim') body = { aksi: 'kirim', id_pesanan: id, harga: parseInt(b.dataset.h, 10) };
      else if (act === 'terima_awal' || act === 'tolak_awal') body = { aksi: act, id_pesanan: id };
      else if (act === 'terima' || act === 'tolak') body = { aksi: act, id_tawaran: t };
      else if (act === 'kirim-balik') { body = { aksi: 'tawar_balik', id_tawaran: t, harga: parseInt(art.querySelector('.counter').value, 10) }; delete counter[t]; }
      if (!body) return;
      busy = true;
      S.api('kirim-tawaran.php', { method: 'POST', body: body })
        .then(function () {
          if (act === 'tolak_awal') hidden[id] = true;
          if (act === 'terima_awal' || act === 'terima') {
            S.toast('Kesepakatan tercapai.', true);
            setTimeout(function () { location.href = S.base + '/pengemudi/perjalanan.php?id_pesanan=' + id; }, 500);
            return;
          }
          S.toast('Terkirim.', true);
          delete probed[id];
          delete pair[id];
        })
        .catch(function (err) { S.toast(err && err.message ? err.message : 'Gagal mengirim tawaran.'); })
        .then(function () { busy = false; return tick(); });
    });
  }

  if (destLL) setDest(destLL);
  if (aktif) startPoll(); else setStatus('Klik peta atau ketik tujuan lalu aktifkan mode searah.');
})();