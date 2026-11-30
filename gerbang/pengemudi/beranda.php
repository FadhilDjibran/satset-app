<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['driver']);
require_once dirname(__DIR__, 2) . '/logika/driver.php';
require_once dirname(__DIR__, 2) . '/logika/dompet.php';
$uid = (int)$pg['id_pengguna'];

// Sedang menjalankan pesanan -> langsung ke layar perjalanan
$aktif = pesananAktif($uid, 'driver');
if ($aktif) { header('Location: ' . base_url('pengemudi/perjalanan.php?id_pesanan=' . (int)$aktif['id'])); exit; }

$ket = ambilKetersediaanDriver($uid);
$hari = date('Y-m-d');
try {
    $ringkas = ambilPendapatanDriver($pg, ['tanggal_mulai' => $hari, 'tanggal_selesai' => $hari])['ringkasan'];
} catch (Throwable $e) {
    $ringkas = ['jumlah_perjalanan' => 0, 'total_bersih_diketahui' => 0];
}

$active = 'beranda';
render_top('Beranda Pengemudi', $active);
?>
<main class="app">
  <aside class="panel">
    <div class="head-row">
      <h3 class="title">Pesanan di sekitar</h3>
      <label class="switch"><input type="checkbox" id="online" <?= $ket['status_online'] ? 'checked' : '' ?>><span></span><em id="onlineLbl"><?= $ket['status_online'] ? 'Online' : 'Offline' ?></em></label>
    </div>

    <div style="margin-bottom:12px;">
      <a href="<?= base_url('pengemudi/searah.php') ?>" class="btn ghost full" style="display:block;text-align:center;text-decoration:none;">
        🧭 Aktifkan Mode Searah
      </a>
    </div>

    <div class="stats">
      <div class="card"><small>Pendapatan hari ini</small><b><?= rp($ringkas['total_bersih_diketahui'] ?? 0) ?></b></div>
      <div class="card"><small>Pesanan</small><b><?= (int)($ringkas['jumlah_perjalanan'] ?? 0) ?></b></div>
    </div>

    <p class="muted small" id="statusMsg"></p>
    <div id="orderList"></div>
  </aside>
  <div id="map" data-mode="driver"></div>
</main>
<?php
$cfg = js_config('SATSET_DRIVER', ['online' => (bool)$ket['status_online']]);
render_bottom($cfg . '<script src="' . base_url('statis/skrip/driver.js') . '"></script>', $active); ?>
