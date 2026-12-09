/* Beranda driver: status online, kirim posisi, daftar pesanan sekitar, kirim tawaran / terima awal / tolak,
   dan menanggapi tawar balik penumpang. */
(function () {
  var cfg = window.SATSET_DRIVER, S = window.Satset, map = window.satsetMap;
  if (!cfg || !S) return;
  var sw = document.getElementById('online'), lbl = document.getElementById('onlineLbl');
  var list = document.getElementById('orderList'), msg = document.getElementById('statusMsg');
  if (!sw || !lbl || !list || !msg) return;

  var online = !!cfg.online, stopLoop = null, busy = false;
  var pair = {}, probed = {}, hidden = {}, orders = [], counter = {}, rincianCache = {};
  var layer = map ? L.layerGroup().addTo(map) : null, me = null, lastPos = 0, manual = null;

  var pin = function (c) {
    return typeof window.satsetPin === 'function'
      ? window.satsetPin(c)
      : L.divIcon({ className: '', iconSize: [18, 18], html: '<span class="mk" style="background:' + c + '"></span>' });
  };

  function ambilRincian(harga) {
    var h = Number(harga) || 0;
    if (!h || rincianCache[h]) return Promise.resolve(rincianCache[h] || null);
    return S.api('rincian-pendapatan.php?harga=' + encodeURIComponent(h))
      .then(function (d) {
        if (d) rincianCache[h] = d;
        return d;
      })
      .catch(function () { return null; });
  }

  function hitungRincianLokal(harga, o) {
    var h = Number(harga) || 0;
    var cached = rincianCache[h];
    if (cached) {
      var k = Number(cached.komisi != null ? cached.komisi : (cached.potongan_komisi != null ? cached.potongan_komisi : 0));
      var b = Number(cached.pendapatan_bersih != null ? cached.pendapatan_bersih : (cached.bersih != null ? cached.bersih : (h - k)));
      return { harga: h, komisi: k, bersih: b };
    }
    var persen = Number((o && o.persen_komisi) || cfg.persen_komisi || 10);
    var komisi = Math.round(h * persen / 100);
    return { harga: h, komisi: komisi, bersih: Math.max(0, h - komisi) };
  }

  function posisi() {
    return new Promise(function (ok, no) {
      if (manual) return ok({ latitude: manual[0], longitude: manual[1] });
      function gagal() {
        msg.dataset.gps = 'gagal';
        no(new Error('GPS tidak tersedia. Klik peta untuk menentukan posisimu (mode uji coba).'));
      }
      if (!navigator.geolocation) return gagal();
      navigator.geolocation.getCurrentPosition(function (p) { ok(p.coords); }, gagal,
        { enableHighAccuracy: true, maximumAge: 10000, timeout: 10000 });
    });
  }

  function kirimPosisi() {
    return posisi().then(function (c) {
      lastPos = Date.now();
      var ll = [c.latitude, c.longitude];
      if (map) {
        if (me) me.setLatLng(ll);
        else {
          me = L.marker(ll, { icon: pin('#0b3b3a'), zIndexOffset: 900 }).addTo(map).bindTooltip('Posisimu');
          map.setView(ll, 14);
        }
      }
      return S.api('kirim-posisi.php', { method: 'PUT', body: { posisi_lat: c.latitude, posisi_lng: c.longitude } })
        .then(function (d) {
          // BR-17: Mode Searah dimatikan otomatis oleh backend saat driver tiba di titik pulang
          if (d && d.mode_searah_dimatikan) S.toast('Kamu sudah tiba di titik pulang. Mode Searah dimatikan otomatis.', true);
          return d;
        });
    });
  }

  function setOnline(v) {
    online = v;
    sw.checked = v;
    lbl.textContent = v ? 'Online' : 'Offline';
    list.style.opacity = v ? 1 : 0.4;
    if (stopLoop) { stopLoop(); stopLoop = null; }
    if (v) {
      msg.textContent = 'Mencari pesanan di sekitarmu…';
      stopLoop = S.poll(tick, 5000);
      tick();
    } else {
      msg.textContent = 'Kamu offline. Aktifkan status online untuk menerima pesanan.';
      list.innerHTML = '';
      if (layer) layer.clearLayers();
    }
  }

  sw.addEventListener('change', function () {
    var want = sw.checked;
    sw.disabled = true;
    (want
      ? kirimPosisi().then(function () { return S.api('ketersediaan-driver.php', { method: 'PUT', body: { status_online: true } }); })
      : S.api('ketersediaan-driver.php', { method: 'PUT', body: { status_online: false } }))
      .then(function () { setOnline(want); })
      .catch(function (e) {
        S.toast(e.message);
        setOnline(!want);
        msg.textContent = e.message;
      })
      .then(function () { sw.disabled = false; });
  });


  // Timer sisa waktu pesanan: dihitung dari batas yang diterima server, jadi tetap mundur antar-polling.
  var batasWaktu = {}, totalWaktu = {};
  function catatBatas(list) {
    var now = Date.now();
    (list || []).forEach(function (o) {
      var s = Math.max(0, Number(o.sisa_detik) || 0);
      batasWaktu[o.id_pesanan] = now + s * 1000;
      totalWaktu[o.id_pesanan] = Math.max(totalWaktu[o.id_pesanan] || 120, s);
    });
  }
  function sisaDetik(id) {
    return Math.max(0, Math.round(((batasWaktu[id] || 0) - Date.now()) / 1000));
  }
  function fmtSisa(s) { return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }
  function labelTerakhir(t) { return t && t.tawaran_terakhir ? '<small class="tag-last">Tawaran terakhir</small>' : ''; }
  setInterval(function () {
    var els = document.querySelectorAll('[data-sisa-id]');
    for (var i = 0; i < els.length; i++) {
      var id = els[i].getAttribute('data-sisa-id'), s = sisaDetik(id);
      var tx = els[i].querySelector('.sisa-txt'), bar = els[i].querySelector('.sisa-bar');
      if (tx) tx.textContent = s > 0 ? fmtSisa(s) : 'habis';
      if (bar) bar.style.width = Math.max(0, Math.min(100, s / (totalWaktu[id] || 120) * 100)) + '%';
    }
  }, 1000);

  function nama(o) { return o.jemput_alamat || (Number(o.jemput_lat).toFixed(4) + ', ' + Number(o.jemput_lng).toFixed(4)); }
  function nama2(o) { return o.tujuan_alamat || (Number(o.tujuan_lat).toFixed(4) + ', ' + Number(o.tujuan_lng).toFixed(4)); }

  function card(o, i) {
    var pr = pair[o.id_pesanan], t = pr && pr.tawaran_terbaru, aksi = pr ? (pr.aksi_diizinkan || []) : null;
    var harga = t ? t.harga : o.harga_ajuan;
    var tag = !t ? 'Harga penumpang' : (t.pengaju === 'driver' ? 'Tawaranmu' : 'Tawar balik penumpang');
    var sisa = sisaDetik(o.id_pesanan);

    // Rating penumpang ("Baru" jika belum ada rating)
    var pnp = o.penumpang || {};
    var namaPnp = pnp.nama || o.nama_penumpang || ('Penumpang #' + o.id_pesanan);
    var ratingRaw = Number(pnp.rata_rating != null ? pnp.rata_rating : (o.rata_rating_penumpang != null ? o.rata_rating_penumpang : o.rata_rating));
    var ratingBadge = ratingRaw > 0 ? ('★ ' + ratingRaw.toFixed(1).replace(/\.0$/, '')) : 'Baru';

    // Rincian pendapatan bersih
    var rincian = hitungRincianLokal(harga, o);

    var h = '<article class="card offer' + (i === 0 ? ' hl' : '') + '" data-id="' + o.id_pesanan + '">' +
      '<div class="offer-top"><span class="avatar lg">' + S.esc(namaPnp.slice(0, 2).toUpperCase()) + '</span>' +
      '<div class="who"><b>' + S.esc(namaPnp) + ' · <span style="color:#0f766e;font-weight:700">' + ratingBadge + '</span></b>' +
      '<small>' + o.jarak_ke_jemput_km + ' km dari kamu · ' + o.jarak_km + ' km · ± ' + o.estimasi_menit + ' mnt</small></div>' +
      '<div class="amt"><b>' + S.rupiah(harga) + '</b><small class="tag">' + tag + '</small>' + labelTerakhir(t) + '</div></div>' +
      '<div class="trip"><small><i class="dot a"></i>' + S.esc(nama(o)) + '</small><small><i class="dot b"></i>' + S.esc(nama2(o)) + '</small></div>' +
      '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;margin:6px 0;font-size:12px;display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap">' +
        '<span>Tarif: <b>' + S.rupiah(rincian.harga) + '</b></span>' +
        '<span>Komisi: <b style="color:#b91c1c">−' + S.rupiah(rincian.komisi) + '</b></span>' +
        '<span>Bersih diterima: <b style="color:#0f766e">' + S.rupiah(rincian.bersih) + '</b></span>' +
      '</div>' +
      '<div data-sisa-id="' + o.id_pesanan + '"><small class="muted">Sisa waktu <b class="sisa-txt">' + fmtSisa(sisa) + '</b> · rentang ' + S.rupiah(o.harga_min) + ' – ' + S.rupiah(o.harga_maks) + '</small>' +
      '<div class="progress sisa-progress"><i class="sisa-bar" style="animation:none;width:' + Math.max(0, Math.min(100, sisa / (totalWaktu[o.id_pesanan] || 120) * 100)) + '%"></i></div></div>';
    if (!pr) {
      var d2 = Number(o.harga_ajuan) + 2000, d5 = Number(o.harga_ajuan) + 5000;
      h += '<div class="btns three">' +
        '<button class="btn ghost" data-act="kirim" data-h="' + d2 + '"' + (d2 > Number(o.harga_maks) ? ' disabled' : '') + '>+2.000</button>' +
        '<button class="btn ghost" data-act="kirim" data-h="' + d5 + '"' + (d5 > Number(o.harga_maks) ? ' disabled' : '') + '>+5.000</button>' +
        '<button class="btn" data-act="terima_awal">Terima</button></div>' +
        '<button class="btn ghost" style="padding:8px" data-act="tolak_awal">Tolak</button>';
    } else if (aksi.length) {
      h += '<div class="btns">';
      if (aksi.indexOf('tolak') > -1) h += '<button class="btn ghost" data-act="tolak" data-t="' + t.id_tawaran + '">Tolak</button>';
      if (aksi.indexOf('terima') > -1) h += '<button class="btn" data-act="terima" data-t="' + t.id_tawaran + '">Terima ' + S.rupiah(t.harga) + '</button>';
      h += '</div>';
      if (aksi.indexOf('tawar_balik') > -1) {
        h += counter[t.id_tawaran]
          ? '<div class="btns"><input type="number" class="counter" min="' + o.harga_min + '" max="' + o.harga_maks + '" step="1000" value="' + (Number(t.harga) + 2000) + '" style="padding:10px;border:1.5px solid var(--line);border-radius:10px;font:inherit"><button class="btn" data-act="kirim-balik" data-t="' + t.id_tawaran + '">Kirim</button></div>'
          : '<button class="btn ghost" data-act="buka-balik" data-t="' + t.id_tawaran + '">Tawar balik</button>';
      }
    } else {
      h += '<small class="muted">' + (t.status === 'ditolak' ? 'Tawaran ditolak.' : 'Menunggu respons penumpang…') + '</small>';
    }
    return h + '</article>';
  }

  function render() {
    if (document.activeElement && document.activeElement.classList.contains('counter')) return;
    var vis = orders.filter(function (o) { return !hidden[o.id_pesanan]; });
    list.innerHTML = vis.length ? vis.map(card).join('') : '<p class="muted center" style="padding:18px 0">Belum ada pesanan di sekitarmu.</p>';
    msg.textContent = vis.length ? '' : 'Mencari pesanan di sekitarmu…';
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
    if (!online) return Promise.resolve();
    return S.api('ketersediaan-driver.php').then(function (k) {
      if (k.sedang_menjalankan_pesanan) { location.href = S.base + '/pengemudi/perjalanan.php'; throw new Error('redirect'); }
      if (!k.status_online) { setOnline(false); throw new Error('offline'); }
      if (!k.posisi_masih_baru || Date.now() - lastPos > 20000) return kirimPosisi().catch(function () {});
    }).then(function () {
      return S.api('pesanan-sekitar.php?batas=20');
    }).then(function (rows) {
      orders = Array.isArray(rows) ? rows : [];
      catatBatas(orders);
      return Promise.all(orders.map(function (o) {
        var id = o.id_pesanan;
        var hargaAktif = (pair[id] && pair[id].tawaran_terbaru) ? pair[id].tawaran_terbaru.harga : o.harga_ajuan;
        ambilRincian(hargaAktif);
        if (probed[id] && !pair[id]) return null;
        return S.api('pantau-tawaran.php?id_pesanan=' + id).then(function (d) {
          probed[id] = true;
          pair[id] = (d.pasangan || [])[0] || null;
          if (pair[id] && pair[id].tawaran_terbaru) {
            ambilRincian(pair[id].tawaran_terbaru.harga);
          }
        }).catch(function (e) { if (e && e.status === 404) probed[id] = true; });
      }));
    }).then(render).catch(function (e) {
      if (e && (e.message === 'redirect' || e.message === 'offline')) return;
      msg.textContent = e && e.message ? e.message : 'Gagal memuat pesanan.';
    });
  }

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
      .catch(function (err) { S.toast(err.message); })
      .then(function () { busy = false; return tick(); });
  });

  if (map) map.on('click', function (e) {
    if (!navigator.geolocation || msg.dataset.gps === 'gagal' || manual) {
      manual = [e.latlng.lat, e.latlng.lng];
      kirimPosisi().then(function () {
        S.toast('Posisi uji coba diatur. Aktifkan Online untuk menerima pesanan.', true);
        tick();
      }).catch(function (er) { S.toast(er.message); });
    }
  });

  setOnline(online);
  if (online) kirimPosisi().catch(function () {});
})();