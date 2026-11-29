<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['driver', 'pengemudi']);

if (empty($_SESSION['accepted'])) {
  $_SESSION['accepted'] = [
    'passenger' => 'Andini Nur',
    'rating'    => '★ 4,9',
    'payment'   => 'bayar tunai',
    'dest'      => 'Antar ke Tunjungan Plaza',
    'distance'  => '12,4 km • ± 26 mnt lagi',
    'price'     => 45000,
    'stage'     => 'Berjalan',
    'note'      => 'Tunggu di depan gerbang utama, jaket biru.',
  ];
}

$trip = &$_SESSION['accepted'];
$fare = (int)($trip['price'] ?? 45000);
$commissionRate = 0.20;
$commission = (int)round($fare * $commissionRate);
$netIncome = $fare - $commission;

$completedMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $act = $_POST['action'] ?? '';
  if ($act === 'complete_trip') {
    $trip['stage'] = 'Selesai';
    if (isset($_SESSION['driver_wallet'])) {
      $_SESSION['driver_wallet']['balance'] = max(0, ($_SESSION['driver_wallet']['balance'] ?? 91000) - $commission);
      $_SESSION['driver_wallet']['weekly_net'] = ($_SESSION['driver_wallet']['weekly_net'] ?? 412000) + $netIncome;
      $_SESSION['driver_wallet']['weekly_comm'] = ($_SESSION['driver_wallet']['weekly_comm'] ?? 103000) + $commission;
    }
    $completedMsg = 'Perjalanan selesai! Komisi ' . rp($commission) . ' dipotong dari saldo dompet.';
  }
}

$passName = $trip['passenger'] ?? 'Andini Nur';
$parts = preg_split('/\s+/', trim($passName));
$passInit = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'N'), 0, 1));
$stage = $trip['stage'] ?? 'Berjalan';

$active = 'perjalanan';
render_top('Perjalanan Aktif', $active);
?>
<style>
  .act-trip-split { display: grid; grid-template-columns: 1fr 370px; min-height: calc(100vh - 64px); background: #F4F9F8; }
  .at-map-pane { position: relative; min-height: 540px; }
  #tripLeafletMap { width: 100%; height: 100%; min-height: 540px; z-index: 1; }
  .lf-dest-pill { background: #064E47; color: #fff; font-size: 11px; font-weight: 700; padding: 5px 11px; border-radius: 999px; white-space: nowrap; border: 2px solid #fff; box-shadow: 0 3px 10px rgba(0,0,0,0.22); }
  .lf-pax-pill { background: #00A896; color: #fff; font-size: 11px; font-weight: 700; padding: 5px 11px; border-radius: 999px; white-space: nowrap; border: 2px solid #fff; box-shadow: 0 3px 10px rgba(0,0,0,0.22); }
  .at-side { background: #FFFFFF; border-left: 1px solid #E2ECEA; padding: 22px 20px; display: flex; flex-direction: column; gap: 14px; }
  .at-stage-pill { display: inline-block; align-self: flex-start; background: #CCFBF1; color: #0F766E; font-size: 0.74rem; font-weight: 700; padding: 4px 12px; border-radius: 999px; }
  .at-title { margin: 0; font-size: 1.25rem; font-weight: 800; color: #064E47; }
  .at-sub { margin: -8px 0 2px; font-size: 0.78rem; color: #64748B; }
  .pax-box { border: 1px solid #E2ECEA; border-radius: 14px; padding: 14px; }
  .pax-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
  .pax-left { display: flex; align-items: center; gap: 10px; }
  .pax-av { width: 36px; height: 36px; border-radius: 50%; background: #A7E3DC; color: #064E47; font-size: 0.78rem; font-weight: 800; display: flex; align-items: center; justify-content: center; }
  .pax-name { font-size: 0.9rem; font-weight: 800; color: #0F172A; }
  .pax-meta { font-size: 0.73rem; color: #64748B; }
  .pax-fare { font-size: 0.98rem; font-weight: 800; color: #064E47; white-space: nowrap; }
  .pax-note { margin-top: 10px; background: #EBF7F5; border-radius: 9px; padding: 9px 11px; font-size: 0.75rem; color: #0F172A; line-height: 1.4; }
  .earn-box { border: 1px solid #E2ECEA; border-radius: 14px; padding: 14px; }
  .earn-title { font-size: 0.8rem; font-weight: 800; color: #064E47; margin-bottom: 10px; }
  .earn-row { display: flex; justify-content: space-between; font-size: 0.78rem; margin-bottom: 6px; color: #475569; }
  .earn-row.minus span:last-child { color: #DC2626; font-weight: 600; }
  .earn-total { display: flex; justify-content: space-between; border-top: 1px solid #EEF2F6; padding-top: 8px; margin-top: 6px; font-size: 0.84rem; font-weight: 800; color: #064E47; }
  .stepper-bar { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 4px; }
  .step-seg { height: 3px; border-radius: 999px; background: #E2E8F0; }
  .step-seg.done { background: #00A896; }
  .step-lbls { display: grid; grid-template-columns: repeat(3, 1fr); font-size: 0.68rem; color: #94A3B8; margin-top: 4px; }
  .step-lbls span:nth-child(2) { text-align: center; color: #0F766E; font-weight: 700; }
  .step-lbls span:nth-child(3) { text-align: right; }
  .btn-finish-trip { width: 100%; padding: 13px 14px; border: none; border-radius: 11px; background: #00A896; color: #FFFFFF; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 168, 150, 0.24); text-align: center; text-decoration: none; display: block; }
  .btn-finish-trip:hover { background: #008F80; }
  .lnk-report-issue { display: block; text-align: center; font-size: 0.76rem; color: #64748B; text-decoration: none; margin-top: -4px; }
  .lnk-report-issue:hover { text-decoration: underline; }
  .at-done-banner { background: #DCFCE7; color: #15803D; font-size: 0.78rem; font-weight: 700; padding: 9px 12px; border-radius: 10px; }
  @media (max-width: 920px) { .act-trip-split { grid-template-columns: 1fr; } .at-map-pane, #tripLeafletMap { min-height: 360px; } }
</style>

<main class="act-trip-split">
  <section class="at-map-pane" aria-label="Peta Perjalanan Aktif">
    <div id="tripLeafletMap"></div>
  </section>

  <aside class="at-side">
    <span class="at-stage-pill">Penumpang naik • <?= htmlspecialchars($stage) ?></span>
    <h2 class="at-title"><?= htmlspecialchars($trip['dest'] ?? 'Antar ke Tunjungan Plaza') ?></h2>
    <p class="at-sub"><?= htmlspecialchars($trip['distance'] ?? '12,4 km • ± 26 mnt lagi') ?></p>

    <?php if ($completedMsg): ?>
      <div class="at-done-banner"><?= htmlspecialchars($completedMsg) ?></div>
    <?php endif; ?>

    <div class="pax-box">
      <div class="pax-top">
        <div class="pax-left">
          <span class="pax-av"><?= htmlspecialchars($passInit) ?></span>
          <div>
            <div class="pax-name"><?= htmlspecialchars($passName) ?></div>
            <div class="pax-meta"><?= htmlspecialchars($trip['rating'] ?? '★ 4,9') ?> • <?= htmlspecialchars($trip['payment'] ?? 'bayar tunai') ?></div>
          </div>
        </div>
        <div class="pax-fare"><?= rp($fare) ?></div>
      </div>
      <?php if (!empty($trip['note'])): ?>
        <div class="pax-note"><b>Catatan penumpang:</b> <?= htmlspecialchars($trip['note']) ?></div>
      <?php endif; ?>
    </div>

    <div class="earn-box">
      <div class="earn-title">Rincian pendapatan</div>
      <div class="earn-row"><span>Harga sepakat</span><span><?= rp($fare) ?></span></div>
      <div class="earn-row minus"><span>Komisi 20% (dari saldo)</span><span>− <?= rp($commission) ?></span></div>
      <div class="earn-total"><span>Diterima</span><span><?= rp($netIncome) ?></span></div>
    </div>

    <div>
      <div class="stepper-bar">
        <div class="step-seg done"></div>
        <div class="step-seg <?= in_array($stage, ['Berjalan', 'Selesai'], true) ? 'done' : '' ?>"></div>
        <div class="step-seg <?= $stage === 'Selesai' ? 'done' : '' ?>"></div>
      </div>
      <div class="step-lbls">
        <span>Menuju jemput</span>
        <span><?= htmlspecialchars($stage) ?></span>
        <span>Selesai</span>
      </div>
    </div>

    <?php if ($stage === 'Selesai'): ?>
      <a href="<?= base_url('pengemudi/rating.php') ?>" class="btn-finish-trip">Beri Rating Penumpang →</a>
    <?php else: ?>
      <form method="post" style="margin:0;">
        <input type="hidden" name="action" value="complete_trip">
        <button type="submit" class="btn-finish-trip">Selesaikan Perjalanan</button>
      </form>
    <?php endif; ?>

    <a href="<?= base_url('pengemudi/laporan.php') ?>" class="lnk-report-issue">Laporkan masalah</a>
  </aside>
</main>

<?php
$paxJson  = json_encode($passName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
$destJson = json_encode($trip['dest'] ?? 'Tujuan', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
$script = <<<JS
<script>
(function(){
  if (typeof L !== 'undefined' && document.getElementById('tripLeafletMap')) {
    var pickupPos = [-7.3295, 112.7681]; // Titik jemput (Rungkut)
    var destPos   = [-7.2624, 112.7381]; // Titik tujuan (Tunjungan Plaza)
    var paxName   = {$paxJson};
    var destLabel = {$destJson};

    var map = L.map('tripLeafletMap');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);

    var routeCoords = [
      pickupPos,
      [-7.3120, 112.7580],
      [-7.2890, 112.7480],
      destPos
    ];
    var routeLine = L.polyline(routeCoords, { color: '#00A896', weight: 5, opacity: 0.9 }).addTo(map);

    L.marker(pickupPos, {
      icon: L.divIcon({ className: '', html: '<div class="lf-pax-pill">● ' + paxName + '</div>', iconAnchor: [45, 14] })
    }).addTo(map).bindPopup('<b>Titik Jemput</b><br>' + paxName);

    L.marker(destPos, {
      icon: L.divIcon({ className: '', html: '<div class="lf-dest-pill">🏁 ' + destLabel + '</div>', iconAnchor: [60, 14] })
    }).addTo(map).bindPopup('<b>Tujuan</b><br>' + destLabel);

    map.fitBounds(routeLine.getBounds(), { padding: [55, 55] });
  }
})();
</script>
JS;
render_bottom($script, $active);
?>