/* Halaman tawaran penumpang: pantau tawaran driver (pantau-tawaran.php), terima/tolak/tawar balik (kirim-tawaran.php). */
(function () {
  var cfg = window.SATSET_PESANAN, S = window.Satset, map = window.satsetMap;
  if (!cfg || !S) return;

  var list = document.getElementById('offerList');
  var badge = document.getElementById('countBadge');
  var waitLbl = document.getElementById('waitLabel');
  var progBar = document.getElementById('progBar');
  var banner = document.getElementById('banner');
  if (!list) return;

  var busy = false, counterOpen = {};
  var pin = function (c) {
    return typeof window.satsetPin === 'function'
      ? window.satsetPin(c)
      : L.divIcon({ className: '', iconSize: [18, 18], html: '<span class="mk" style="background:' + c + '"></span>' });
  };

  if (map) {
    if (Array.isArray(cfg.jemput)) {
      L.marker(cfg.jemput, { icon: pin('#0f766e') }).addTo(map).bindTooltip('Jemput');
    }
    if (Array.isArray(cfg.tujuan)) {
      L.marker(cfg.tujuan, { icon: pin('#0b3b3a') }).addTo(map).bindTooltip('Tujuan');
    }
    if (cfg.rute) {
      try {
        var rLayer = L.geoJSON(cfg.rute, { style: { color: '#0d9488', weight: 5 } }).addTo(map);
        map.fitBounds(rLayer.getBounds(), { padding: [40, 40] });
      } catch (e) { console.error('Gagal menggambar rute:', e); }
    }
  }

  function formatSisa(s) {
    var sec = Math.max(0, parseInt(s || 0, 10));
    var m = Math.floor(sec / 60), d = sec % 60;
    return m + ':' + ('0' + d).slice(-2);
  }

  function renderOffers(data) {
    var items = [];
    if (Array.isArray(data)) items = data;
    else if (data && Array.isArray(data.pasangan)) items = data.pasangan;
    else if (data && Array.isArray(data.tawaran)) items = data.tawaran;

    if (badge) badge.textContent = items.length + ' tawaran';

    if (data && data.status && data.status !== 'mencari_driver') {
      if (data.status === 'disepakati' || data.status === 'menuju_jemput' || data.status === 'penumpang_naik' || data.status === 'berjalan') {
        location.href = S.base + '/penumpang/perjalanan.php?id_pesanan=' + cfg.id;
        return;
      }
      if (banner) {
        banner.innerHTML = '<div class="banner">Pesanan berstatus: <b>' + S.esc(data.status) + '</b></div>';
      }
    }

    if (data && data.status && data.status !== 'mencari_driver') {
    if (['disepakati', 'menuju_jemput', 'penumpang_naik', 'berjalan'].indexOf(data.status) > -1) {
        location.href = S.base + '/penumpang/perjalanan.php?id_pesanan=' + cfg.id;
        return;
    }
    if (banner) {
        banner.innerHTML = '<div class="banner">Pesanan berstatus: <b>' + S.esc(data.status) + '</b></div>';
    }
    }

    if (!items.length) {
      list.innerHTML = '<p class="muted center" style="padding:16px 0">Belum ada tawaran driver masuk…</p>';
      return;
    }

    list.innerHTML = items.map(function (pr) {
      var t = pr.tawaran_terbaru || pr;
      var drv = pr.driver || t.driver || {};
      var idT = t.id_tawaran || pr.id_tawaran;
      var harga = Number(t.harga || pr.harga || cfg.hargaAjuan || 0);
      var aksi = pr.aksi_diizinkan || [];
      var namaDrv = drv.nama || pr.nama_driver || ('Driver #' + (t.id_driver || drv.id_driver || ''));
      var plat = drv.plat_nomor || pr.plat_nomor || '';
      var rating = drv.rata_rating ? ('★ ' + drv.rata_rating) : '';
      var meta = [plat, rating].filter(Boolean).join(' · ');
      var tag = t.pengaju === 'driver' ? 'Tawaran driver' : (t.pengaju === 'penumpang' ? 'Tawar balikmu' : 'Harga tawaran');

      var html = '<article class="card offer" data-tawaran="' + idT + '">' +
        '<div class="offer-top">' +
        '<span class="avatar lg">' + S.esc((namaDrv || 'D').slice(0, 2).toUpperCase()) + '</span>' +
        '<div class="who"><b>' + S.esc(namaDrv) + '</b>' + (meta ? '<small>' + S.esc(meta) + '</small>' : '') + '</div>' +
        '<div class="amt"><b>' + S.rupiah(harga) + '</b><small class="tag">' + tag + '</small></div>' +
        '</div>';

      if (aksi.length) {
        html += '<div class="btns">';
        if (aksi.indexOf('tolak') > -1) {
          html += '<button type="button" class="btn ghost" data-act="tolak" data-t="' + idT + '">Tolak</button>';
        }
        if (aksi.indexOf('terima') > -1) {
          html += '<button type="button" class="btn" data-act="terima" data-t="' + idT + '">Terima ' + S.rupiah(harga) + '</button>';
        }
        html += '</div>';

        if (aksi.indexOf('tawar_balik') > -1) {
          if (counterOpen[idT]) {
            html += '<div class="btns" style="margin-top:8px">' +
              '<input type="number" class="counter-input" min="' + cfg.hargaMin + '" max="' + cfg.hargaMaks + '" step="1000" value="' + (harga - 2000) + '" style="padding:10px;border:1.5px solid var(--line);border-radius:10px;font:inherit;flex:1">' +
              '<button type="button" class="btn" data-act="kirim-balik" data-t="' + idT + '">Kirim</button>' +
              '</div>';
          } else {
            html += '<button type="button" class="btn ghost full" style="margin-top:8px" data-act="buka-balik" data-t="' + idT + '">Tawar balik</button>';
          }
        }
      } else if (t.status) {
        html += '<small class="muted">Status: ' + S.esc(t.status) + '</small>';
      }

      return html + '</article>';
    }).join('');
  }

  function muat() {
    return S.api('pantau-tawaran.php?id_pesanan=' + encodeURIComponent(cfg.id))
      .then(renderOffers)
      .catch(function (e) {
        if (waitLbl) waitLbl.textContent = e && e.message ? e.message : 'Gagal memuat tawaran.';
      });
  }

  list.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[data-act]');
    if (!b || b.disabled || busy) return;
    var act = b.dataset.act;
    var idT = parseInt(b.dataset.t, 10);

    if (act === 'buka-balik') {
      counterOpen[idT] = true;
      muat();
      return;
    }

    var body = null;
    if (act === 'terima' || act === 'tolak') {
      body = { aksi: act, id_tawaran: idT };
    } else if (act === 'kirim-balik') {
      var art = b.closest('article');
      var inp = art ? art.querySelector('.counter-input') : null;
      var val = inp ? parseInt(inp.value, 10) : 0;
      if (!val) return S.toast('Masukkan nominal tawar balik yang valid.');
      body = { aksi: 'tawar_balik', id_tawaran: idT, harga: val };
      delete counterOpen[idT];
    }
    if (!body) return;

    busy = true;
    S.api('kirim-tawaran.php', { method: 'POST', body: body })
      .then(function () {
        S.toast('Respons terkirim.', true);
        if (act === 'terima') {
          setTimeout(function () {
            location.href = S.base + '/penumpang/perjalanan.php?id_pesanan=' + cfg.id;
          }, 400);
          return;
        }
        return muat();
      })
      .catch(function (err) {
        S.toast(err && err.message ? err.message : 'Gagal mengirim respons.');
      })
      .then(function () { busy = false; });
  });

  muat();
  S.poll(muat, 3000);
})();