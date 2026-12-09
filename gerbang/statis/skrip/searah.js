/* Mode searah pengemudi: atur titik tujuan searah, pantau pesanan searah dari DB,
   dan kirim/terima/tolak/tawar balik tawaran (kirim-tawaran.php). */
(function () {
  var cfg = window.SATSET_SEARAH || window.SATSET_DRIVER || {};
  var S = window.Satset;
  if (!S) return;

  var mapEl = document.getElementById('searahMap') || document.getElementById('map');
  var map = window.satsetMap;
  if (!map && mapEl && typeof L !== 'undefined') {
    var center = Array.isArray(cfg.tujuan) ? cfg.tujuan : (Array.isArray(cfg.posisi) ? cfg.posisi : [-7.2892, 112.7344]);
    map = L.map(mapEl.id).setView(center, 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);
  }

  var form = document.getElementById('searahForm');
  var btnToggleEdit = document.getElementById('btnToggleHomeEdit');
  var inTujuan = document.getElementById('searahDest');
  var inLat = document.getElementById('tujuan_lat');
  var inLng = document.getElementById('tujuan_lng');
  var statusEl = document.getElementById('searahStatus');
  var list = document.getElementById('orderList');
  var countBadge = document.getElementById('searahCountBadge');
  var subEl = document.getElementById('searahSub');

  if (btnToggleEdit && form) {
    btnToggleEdit.addEventListener('click', function () {
      form.classList.toggle('open');
    });
  }

  var aktif = !!(cfg.aktif || cfg.searah_aktif);
  var tampilkanSemua = false;
  var destLL = (Array.isArray(cfg.tujuan) && cfg.tujuan.length === 2) ? [Number(cfg.tujuan[0]), Number(cfg.tujuan[1])] : null;
  var curLL = (Array.isArray(cfg.posisi) && cfg.posisi.length === 2) ? [Number(cfg.posisi[0]), Number(cfg.posisi[1])] : [-7.2892, 112.7344];
  var busy = false, stopPoll = null, lastKirim = 0;
  var orders = [], pair = {}, probed = {}, hidden = {}, counter = {}, rincianCache = {};
  var layer = map ? L.layerGroup().addTo(map) : null;
  var mkDest = null, mkMe = null, lineHome = null;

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
    return fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q + ', Jawa Timur'))
      .then(function (r) { return r.json(); })
      .then(function (l) { return (l && l[0]) ? [parseFloat(l[0].lat), parseFloat(l[0].lon)] : null; })
      .catch(function () { return null; });
  }

  function gambarGarisPulang() {
    if (!map) return;
    if (lineHome) {
      map.removeLayer(lineHome);
      lineHome = null;
    }
    if (curLL && destLL) {
      lineHome = L.polyline([curLL, destLL], { color: '#064E47', weight: 3, dashArray: '6, 8', opacity: 0.75 }).addTo(map);
    }
  }

  function setDest(ll, text) {
    destLL = [Number(ll[0]), Number(ll[1])];
    if (inLat) inLat.value = destLL[0];
    if (inLng) inLng.value = destLL[1];
    if (text != null && inTujuan) inTujuan.value = text;
    if (map) {
      if (mkDest) mkDest.setLatLng(destLL);
      else {
        mkDest = L.marker(destLL, { icon: pin('#064E47'), draggable: true })
          .addTo(map)
          .bindTooltip('Titik Pulang');
      }
      mkDest.off('dragend').on('dragend', function () {
        var p = mkDest.getLatLng();
        destLL = [p.lat, p.lng];
        if (inLat) inLat.value = destLL[0];
        if (inLng) inLng.value = destLL[1];
        if (inTujuan) inTujuan.value = fmtCoord(destLL);
        gambarGarisPulang();
        reverse(destLL).then(function (t) {
          if (inTujuan && destLL && Math.abs(destLL[0] - p.lat) < 1e-6) inTujuan.value = t;
        });
      });
      gambarGarisPulang();
    }
  }

  if (destLL) {
    setDest(destLL, cfg.tujuan_alamat || null);
  }

  if (map) {
    mkMe = L.marker(curLL, { icon: pin('#0f766e'), zIndexOffset: 900 }).addTo(map).bindTooltip('Posisi Kamu');
    gambarGarisPulang();

    map.on('click', function (e) {
      var ll = [e.latlng.lat, e.latlng.lng];
      if (form) form.classList.add('open');
      setDest(ll, fmtCoord(ll));
      reverse(ll).then(function (t) {
        if (inTujuan && destLL && Math.abs(destLL[0] - ll[0]) < 1e-6) inTujuan.value = t;
      });
      S.toast('Titik pulang dipilih. Tekan Simpan / Aktifkan Mode Searah.', true);
    });
  }

  if (inTujuan && form) {
    inTujuan.addEventListener('change', function () {
      var q = inTujuan.value.trim();
      if (!q) return;
      geocode(q).then(function (ll) {
        if (ll) {
          setDest(ll, q);
          if (map) map.flyTo(ll, 14);
        }
      });
    });

    form.addEventListener('submit', function (ev) {
      if (inLat && inLng && inLat.value && inLng.value) return;
      ev.preventDefault();
      var q = inTujuan.value.trim();
      if (!q) return S.toast('Masukkan alamat titik pulang atau klik peta.');
      geocode(q).then(function (ll) {
        if (!ll) return S.toast('Alamat tidak ditemukan. Silakan klik titik pulang di peta.');
        setDest(ll, q);
        form.submit();
      });
    });
  }

  function ambilRincian(harga) {
    var h = Number(harga) || 0;
    if (!h || rincianCache[h]) return Promise.resolve(rincianCache[h] || null);
    return S.api('rincian-pendapatan.php?harga=' + encodeURIComponent(h))
      .then(function (d) { if (d) rincianCache[h] = d; return d; })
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

  function kirimPosisi() {
    lastKirim = Date.now();
    if (!navigator.geolocation) return Promise.resolve();
    return new Promise(function (ok) {
      navigator.geolocation.getCurrentPosition(function (p) {
        curLL = [Number(p.coords.latitude), Number(p.coords.longitude)];
        if (map && mkMe) mkMe.setLatLng(curLL);
        gambarGarisPulang();
        S.api('kirim-posisi.php', { method: 'PUT', body: { posisi_lat: curLL[0], posisi_lng: curLL[1] } })
          .then(function (d) {
            // BR-17: backend mematikan Mode Searah otomatis saat driver tiba di titik pulang
            if (d && d.mode_searah_dimatikan) {
              aktif = false;
              if (stopPoll) stopPoll();
              S.toast('Kamu sudah tiba di titik pulang. Mode Searah dimatikan otomatis.', true);
              setTimeout(function () { window.location.href = S.base + '/pengemudi/beranda.php'; }, 1800);
            }
          })
          .catch(function () {})
          .then(ok);
      }, ok, { enableHighAccuracy: true, maximumAge: 10000, timeout: 8000 });
    });
  }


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

  function nama1(o) { return o.jemput_alamat || (Number(o.jemput_lat).toFixed(4) + ', ' + Number(o.jemput_lng).toFixed(4)); }
  function nama2(o) { return o.tujuan_alamat || (Number(o.tujuan_lat).toFixed(4) + ', ' + Number(o.tujuan_lng).toFixed(4)); }

  function card(o, i) {
    var pr = pair[o.id_pesanan], t = pr && pr.tawaran_terbaru, aksi = pr ? (pr.aksi_diizinkan || []) : null;
    var harga = t ? t.harga : o.harga_ajuan;
    var tag = !t ? 'Harga penumpang' : (t.pengaju === 'driver' ? 'Tawaranmu' : 'Tawar balik penumpang');
    var sisa = sisaDetik(o.id_pesanan);

    var namaPnp = o.nama_penumpang || ('Penumpang #' + o.id_pesanan);
    var ratingRaw = Number(o.rata_rating_penumpang || 0);
    var ratingBadge = ratingRaw > 0 ? ('★ ' + ratingRaw.toFixed(1).replace(/\.0$/, '')) : 'Baru';
    var rincian = hitungRincianLokal(harga, o);

    var h = '<article class="card offer' + (i === 0 ? ' hl' : '') + '" data-id="' + o.id_pesanan + '" data-lat="' + o.jemput_lat + '" data-lng="' + o.jemput_lng + '">' +
      '<div class="offer-top"><span class="avatar lg">' + S.esc(namaPnp.slice(0, 2).toUpperCase()) + '</span>' +
      '<div class="who"><b>' + S.esc(namaPnp) + ' · <span style="color:#0f766e;font-weight:700">' + ratingBadge + '</span></b>' +
      '<small>' + o.jarak_ke_jemput_km + ' km dari kamu · ' + o.jarak_km + ' km · ± ' + o.estimasi_menit + ' mnt</small></div>' +
      '<div class="amt"><b>' + S.rupiah(harga) + '</b><small class="tag">' + tag + '</small>' + labelTerakhir(t) + '</div></div>' +
      '<div class="trip"><small><i class="dot a"></i>' + S.esc(nama1(o)) + '</small><small><i class="dot b"></i>' + S.esc(nama2(o)) + '</small></div>' +
      '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;margin:6px 0;font-size:12px;display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap">' +
        '<span>Tarif: <b>' + S.rupiah(rincian.harga) + '</b></span>' +
        '<span>Komisi: <b style="color:#b91c1c">−' + S.rupiah(rincian.komisi) + '</b></span>' +
        '<span>Bersih: <b style="color:#0f766e">' + S.rupiah(rincian.bersih) + '</b></span>' +
      '</div>' +
      '<div data-sisa-id="' + o.id_pesanan + '"><small class="muted">Sisa waktu <b class="sisa-txt">' + fmtSisa(sisa) + '</b> · rentang ' + S.rupiah(o.harga_min) + ' – ' + S.rupiah(o.harga_maks) + '</small>' +
      '<div class="progress sisa-progress"><i class="sisa-bar" style="animation:none;width:' + Math.max(0, Math.min(100, sisa / (totalWaktu[o.id_pesanan] || 120) * 100)) + '%"></i></div></div>';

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
    if (countBadge) countBadge.textContent = vis.length + ' pesanan';

    if (!aktif) {
      list.innerHTML = '<div class="sr-empty-box"><p>Aktifkan Mode Searah dengan menentukan titik pulangmu di atas untuk mulai menyaring pesanan searah.</p></div>';
      return;
    }

    if (!vis.length) {
      if (!tampilkanSemua) {
        list.innerHTML = '<div class="sr-empty-box">' +
          '<p>Belum ada pesanan yang searah menuju titik pulangmu saat ini.</p>' +
          '<button type="button" class="btn-show-all" id="btnTampilkanSemua">Tampilkan semua pesanan sekitar</button>' +
          '</div>';
      } else {
        list.innerHTML = '<div class="sr-empty-box">' +
          '<p>Belum ada pesanan aktif di sekitarmu saat ini.</p>' +
          '<button type="button" class="btn-show-all" id="btnFilterSearah">Kembali ke filter searah</button>' +
          '</div>';
      }
    } else {
      var bannerFilter = tampilkanSemua
        ? '<div style="display:flex;justify-content:space-between;align-items:center;background:#FEF3C7;color:#92400E;padding:8px 12px;border-radius:9px;font-size:12px;margin-bottom:10px">' +
            '<span>Menampilkan semua pesanan sekitar</span>' +
            '<button type="button" id="btnFilterSearah" style="background:none;border:0;color:#064E47;font-weight:700;text-decoration:underline;cursor:pointer">Filter searah</button>' +
          '</div>'
        : '';
      list.innerHTML = bannerFilter + vis.map(card).join('');
    }

    if (layer) {
      layer.clearLayers();
      vis.forEach(function (o) {
        L.marker([o.jemput_lat, o.jemput_lng], { icon: pin('#0d9488') })
          .addTo(layer)
          .bindTooltip('#' + o.id_pesanan + ' · ' + o.nama_penumpang + ' · ' + S.rupiah(o.harga_ajuan));
      });
    }
  }

  function tick() {
    if (!aktif) {
      render();
      return Promise.resolve();
    }
    // Perbarui posisi berkala agar backend bisa mematikan Mode Searah saat driver tiba (BR-17)
    if (Date.now() - lastKirim > 20000) {
      return kirimPosisi().then(function () { return aktif ? tick() : null; });
    }
    var url = (cfg.ajax_url || (S.base + '/pengemudi/searah.php?ajax=pesanan'))
      + '&semua=' + (tampilkanSemua ? '1' : '0')
      + '&lat=' + encodeURIComponent(curLL[0])
      + '&lng=' + encodeURIComponent(curLL[1]);

    return fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        orders = (res && Array.isArray(res.data)) ? res.data : [];
        catatBatas(orders);
        return Promise.all(orders.map(function (o) {
          var id = o.id_pesanan;
          var hargaAktif = (pair[id] && pair[id].tawaran_terbaru) ? pair[id].tawaran_terbaru.harga : o.harga_ajuan;
          ambilRincian(hargaAktif);
          if (probed[id] && !pair[id]) return null;
          return S.api('pantau-tawaran.php?id_pesanan=' + id).then(function (d) {
            probed[id] = true;
            pair[id] = (d.pasangan || [])[0] || null;
          }).catch(function (e) { if (e && e.status === 404) probed[id] = true; });
        }));
      })
      .then(render)
      .catch(function (e) {
        if (statusEl) statusEl.textContent = (e && e.message) ? e.message : 'Gagal memuat pesanan searah.';
      });
  }

  if (list) {
    list.addEventListener('click', function (e) {
      if (e.target && e.target.id === 'btnTampilkanSemua') {
        tampilkanSemua = true;
        if (subEl) subEl.textContent = 'Menampilkan semua pesanan aktif di sekitarmu.';
        tick();
        return;
      }
      if (e.target && e.target.id === 'btnFilterSearah') {
        tampilkanSemua = false;
        if (subEl) subEl.textContent = 'Hanya pesanan yang tujuannya lebih dekat ke titik pulangmu.';
        tick();
        return;
      }

      var b = e.target.closest('button[data-act]');
      if (!b) {
        var cardEl = e.target.closest('article[data-lat]');
        if (cardEl && map) {
          var lat = parseFloat(cardEl.dataset.lat), lng = parseFloat(cardEl.dataset.lng);
          if (!isNaN(lat) && !isNaN(lng)) map.flyTo([lat, lng], 15);
        }
        return;
      }

      if (b.disabled || busy) return;
      var art = b.closest('article');
      if (!art) return;
      var id = parseInt(art.dataset.id, 10), act = b.dataset.act, body, t = parseInt(b.dataset.t, 10);

      if (act === 'buka-balik') { counter[t] = true; return render(); }
      if (act === 'kirim') body = { aksi: 'kirim', id_pesanan: id, harga: parseInt(b.dataset.h, 10) };
      else if (act === 'terima_awal' || act === 'tolak_awal') body = { aksi: act, id_pesanan: id };
      else if (act === 'terima' || act === 'tolak') body = { aksi: act, id_tawaran: t };
      else if (act === 'kirim-balik') {
        body = { aksi: 'tawar_balik', id_tawaran: t, harga: parseInt(art.querySelector('.counter').value, 10) };
        delete counter[t];
      }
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
  }

  if (aktif) {
    kirimPosisi().then(tick);
    stopPoll = S.poll(tick, 5000);
  } else {
    render();
  }
})();