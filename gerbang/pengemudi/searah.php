<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['driver', 'pengemudi']);

if (empty($_SESSION['searah']) || !isset($_SESSION['searah']['home_lat']) || !isset($_SESSION['searah']['orders'][0]['lat'])) {
  $_SESSION['searah'] = [
    'active'       => true,
    'home_label'   => 'Rumah • Sidoarjo',
    'home_address' => 'Perum. Pondok Jati, Sidoarjo',
    'home_lat'     => -7.4461,
    'home_lng'     => 112.7183,
    'orders'       => [
      [
        'id'        => 101,
        'passenger' => 'Rizky Pratama',
        'route'     => 'Rungkut → Waru',
        'distance'  => '9 km',
        'rating'    => '★ 4,7',
        'price'     => 35000,
        'lat'       => -7.3315,
        'lng'       => 112.7685,
      ],
      [
        'id'        => 102,
        'passenger' => 'Sari Wulandari',
        'route'     => 'Kertajaya → Gedangan',
        'distance'  => '14 km',
        'rating'    => 'Baru',
        'price'     => 28000,
        'lat'       => -7.3720,
        'lng'       => 112.7320,
      ],
    ],
  ];
}

$searah = &$_SESSION['searah'];
$flash  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $act = $_POST['action'] ?? '';

  if ($act === 'update_home') {
    $newAddr = trim($_POST['home_address'] ?? '');
    if ($newAddr !== '') {
      $searah['home_address'] = $newAddr;
      $parts = explode(',', $newAddr);
      $searah['home_label'] = 'Rumah • ' . trim(end($parts));
      $flash = 'Titik pulang diperbarui ke ' . $searah['home_address'] . '.';
    }
  } elseif ($act === 'toggle_mode') {
    $searah['active'] = !($searah['active'] ?? true);
    if (!$searah['active']) {
      header('Location: ' . base_url('pengemudi/beranda.php'));
      exit;
    }
  } elseif ($act === 'accept_order') {
    $oid = (int)($_POST['order_id'] ?? 0);
    foreach ($searah['orders'] as $ord) {
      if ((int)$ord['id'] === $oid) {
        $_SESSION['accepted'] = [
          'passenger' => $ord['passenger'],
          'rating'    => $ord['rating'],
          'payment'   => 'bayar tunai',
          'dest'      => $ord['route'],
          'distance'  => $ord['distance'] . ' • ± 18 mnt lagi',
          'price'     => $ord['price'],
          'stage'     => 'Berjalan',
          'note'      => 'Pesanan diterima dari Mode Searah (' . $searah['home_label'] . ').',
        ];
        header('Location: ' . base_url('pengemudi/perjalanan.php'));
        exit;
      }
    }
  } elseif ($act === 'bid_order') {
    $oid = (int)($_POST['order_id'] ?? 0);
    $bid = (int)preg_replace('/[^0-9]/', '', $_POST['bid_price'] ?? '0');
    if ($oid > 0 && $bid > 0) {
      $flash = 'Tawaran ' . rp($bid) . ' dikirim untuk pesanan #' . $oid . '.';
    }
  }
}

$orders = $searah['orders'] ?? [];
$active = 'searah';
render_top('Mode Searah', $active);
?>
<style>
  .sr-split { display: grid; grid-template-columns: 1fr 370px; min-height: calc(100vh - 64px); background: #F4F9F8; }
  .sr-map-pane { position: relative; min-height: 540px; }
  #searahLeafletMap { width: 100%; height: 100%; min-height: 540px; z-index: 1; }
  .sr-status-pill { position: absolute; top: 16px; left: 54px; z-index: 500; display: inline-flex; align-items: center; gap: 7px; background: #DCFCE7; color: #15803D; border: 1px solid #BBF7D0; padding: 6px 13px; border-radius: 999px; font-size: 0.76rem; font-weight: 700; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.1); }
  .sr-dot { width: 8px; height: 8px; border-radius: 50%; background: #16A34A; }
  .lf-badge-home { background: #064E47; color: #fff; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 999px; white-space: nowrap; box-shadow: 0 3px 8px rgba(0,0,0,0.2); border: 2px solid #fff; }
  .lf-badge-order { background: #00A896; color: #fff; font-size: 11px; font-weight: 800; padding: 4px 9px; border-radius: 8px; white-space: nowrap; box-shadow: 0 3px 8px rgba(0,0,0,0.2); border: 2px solid #fff; }
  .lf-driver-dot { width: 28px; height: 28px; border-radius: 50%; background: #064E47; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 13px; border: 3px solid #fff; box-shadow: 0 4px 10px rgba(0,0,0,0.25); }
  .sr-side { background: #FFFFFF; border-left: 1px solid #E2ECEA; padding: 22px 20px; display: flex; flex-direction: column; gap: 14px; }
  .sr-side-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
  .sr-side-title { margin: 0; font-size: 1.25rem; font-weight: 800; color: #064E47; }
  .sr-count-badge { background: #E6F7F5; color: #0F766E; font-size: 0.74rem; font-weight: 700; padding: 4px 10px; border-radius: 999px; white-space: nowrap; }
  .sr-side-sub { margin: -8px 0 2px; font-size: 0.78rem; color: #64748B; }
  .home-dest-box { border: 1px solid #E2ECEA; border-radius: 12px; padding: 11px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px; }
  .hd-lbl { font-size: 0.7rem; color: #64748B; }
  .hd-val { font-size: 0.84rem; font-weight: 800; color: #0F172A; margin-top: 2px; }
  .btn-ubah-home { background: none; border: none; color: #00A896; font-size: 0.8rem; font-weight: 700; cursor: pointer; padding: 0; }
  .home-edit-form { display: none; gap: 8px; }
  .home-edit-form.open { display: flex; }
  .home-edit-form input { flex: 1; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 0.82rem; }
  .home-edit-form button { padding: 8px 12px; border: none; border-radius: 8px; background: #00A896; color: #FFFFFF; font-weight: 700; font-size: 0.8rem; cursor: pointer; }
  .sr-order-card { border: 1px solid #E2ECEA; border-radius: 14px; padding: 14px 15px; background: #FFFFFF; cursor: pointer; transition: border-color 0.15s; }
  .sr-order-card:hover, .sr-order-card.featured { border: 1.5px solid #00A896; box-shadow: 0 6px 18px rgba(0, 168, 150, 0.08); }
  .soc-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; }
  .soc-name { font-size: 0.92rem; font-weight: 800; color: #0F172A; }
  .soc-meta { font-size: 0.74rem; color: #64748B; margin-top: 2px; }
  .soc-price { font-size: 0.95rem; font-weight: 800; color: #064E47; white-space: nowrap; }
  .soc-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 12px; }
  .btn-tawar { width: 100%; padding: 9px 12px; border-radius: 9px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-size: 0.82rem; font-weight: 700; cursor: pointer; }
  .btn-terima { width: 100%; padding: 9px 12px; border-radius: 9px; border: none; background: #00A896; color: #FFFFFF; font-size: 0.82rem; font-weight: 700; cursor: pointer; }
  .btn-off-searah { width: 100%; padding: 12px 14px; border-radius: 11px; border: none; background: #064E47; color: #FFFFFF; font-size: 0.86rem; font-weight: 700; cursor: pointer; margin-top: auto; }
  .sr-flash { background: #DCFCE7; color: #15803D; font-size: 0.78rem; font-weight: 700; padding: 8px 12px; border-radius: 9px; }
  @media (max-width: 920px) { .sr-split { grid-template-columns: 1fr; } .sr-map-pane, #searahLeafletMap { min-height: 360px; } }
</style>

<main class="sr-split">
  <section class="sr-map-pane" aria-label="Peta Mode Searah">
    <span class="sr-status-pill"><i class="sr-dot"></i> Mode Searah aktif • menuju Rumah</span>
    <div id="searahLeafletMap"></div>
  </section>

  <aside class="sr-side">
    <div class="sr-side-top">
      <h2 class="sr-side-title">Pesanan searah</h2>
      <span class="sr-count-badge"><?= count($orders) ?> pesanan</span>
    </div>
    <p class="sr-side-sub">Hanya pesanan yang tujuannya lebih dekat ke titik pulangmu.</p>

    <?php if ($flash): ?><div class="sr-flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

    <div class="home-dest-box">
      <div>
        <div class="hd-lbl">Titik pulang</div>
        <div class="hd-val"><?= htmlspecialchars($searah['home_address']) ?></div>
      </div>
      <button type="button" class="btn-ubah-home" id="btnToggleHomeEdit">Ubah</button>
    </div>

    <form method="post" class="home-edit-form" id="homeEditForm">
      <input type="hidden" name="action" value="update_home">
      <input type="text" name="home_address" value="<?= htmlspecialchars($searah['home_address']) ?>" required>
      <button type="submit">Simpan</button>
    </form>

    <?php foreach ($orders as $idx => $ord): ?>
      <div class="sr-order-card <?= $idx === 0 ? 'featured' : '' ?>" data-lat="<?= (float)($ord['lat'] ?? -7.3315) ?>" data-lng="<?= (float)($ord['lng'] ?? 112.7685) ?>">
        <div class="soc-head">
          <div>
            <div class="soc-name"><?= htmlspecialchars($ord['passenger']) ?></div>
            <div class="soc-meta"><?= htmlspecialchars($ord['route']) ?> • <?= htmlspecialchars($ord['distance']) ?> • <?= htmlspecialchars($ord['rating']) ?></div>
          </div>
          <div class="soc-price"><?= rp($ord['price']) ?></div>
        </div>
        <div class="soc-actions">
          <form method="post" style="margin:0;">
            <input type="hidden" name="action" value="bid_order">
            <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
            <input type="hidden" name="bid_price" value="<?= (int)($ord['price'] - 2000) ?>">
            <button type="submit" class="btn-tawar">Tawar</button>
          </form>
          <form method="post" style="margin:0;">
            <input type="hidden" name="action" value="accept_order">
            <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
            <button type="submit" class="btn-terima">Terima</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>

    <form method="post" style="margin:0;margin-top:auto;">
      <input type="hidden" name="action" value="toggle_mode">
      <button type="submit" class="btn-off-searah">Selesai — matikan Mode Searah</button>
    </form>
  </aside>
</main>

<?php
$ordersJson = json_encode($orders, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
$homeLabelJson = json_encode($searah['home_label'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
$script = <<<JS
<script>
(function(){
  var btnUbah = document.getElementById('btnToggleHomeEdit');
  var formHome = document.getElementById('homeEditForm');
  if (btnUbah && formHome) {
    btnUbah.addEventListener('click', function(){ formHome.classList.toggle('open'); });
  }

  if (typeof L !== 'undefined' && document.getElementById('searahLeafletMap')) {
    var driverPos = [-7.2892, 112.7344]; // Posisi awal driver (Surabaya)
    var homePos   = [{$searah['home_lat']}, {$searah['home_lng']}];
    var orders    = {$ordersJson};
    var homeLabel = {$homeLabelJson};

    var map = L.map('searahLeafletMap').setView([-7.365, 112.735], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);

    // Marker Posisi Driver
    L.marker(driverPos, {
      icon: L.divIcon({ className: '', html: '<div class="lf-driver-dot">➤</div>', iconSize: [28, 28], iconAnchor: [14, 14] })
    }).addTo(map).bindPopup('<b>Posisi Kamu (Driver)</b>');

    // Marker Titik Pulang
    L.marker(homePos, {
      icon: L.divIcon({ className: '', html: '<div class="lf-badge-home">⌂ ' + homeLabel + '</div>', iconAnchor: [55, 14] })
    }).addTo(map).bindPopup('<b>Titik Pulang</b><br>' + homeLabel);

    // Garis arah pulang (putus-putus)
    L.polyline([driverPos, homePos], { color: '#064E47', weight: 3, dashArray: '6, 8', opacity: 0.75 }).addTo(map);

    // Marker tiap orderan searah
    orders.forEach(function(o){
      var m = L.marker([o.lat, o.lng], {
        icon: L.divIcon({
          className: '',
          html: '<div class="lf-badge-order">Rp ' + Number(o.price).toLocaleString('id-ID') + '</div>',
          iconAnchor: [35, 14]
        })
      }).addTo(map);
      m.bindPopup('<b>' + o.passenger + '</b><br>' + o.route + '<br><b>Rp ' + Number(o.price).toLocaleString('id-ID') + '</b>');
    });

    // Klik kartu orderan untuk fokus ke pin peta
    document.querySelectorAll('.sr-order-card[data-lat]').forEach(function(card){
      card.addEventListener('click', function(){
        var lat = parseFloat(card.getAttribute('data-lat'));
        var lng = parseFloat(card.getAttribute('data-lng'));
        if (!isNaN(lat) && !isNaN(lng)) map.flyTo([lat, lng], 14);
      });
    });
  }
})();
</script>
JS;
render_bottom($script, $active);
?>