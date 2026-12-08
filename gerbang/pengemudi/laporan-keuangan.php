<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_once dirname(__DIR__, 2) . '/includes/keuangan.php';
$pg = require_login(['driver']);
require_once dirname(__DIR__, 2) . '/logika/dompet.php';

$per = kx_periode();
$tgl = array_filter(['tanggal_mulai' => $per['dari'], 'tanggal_selesai' => $per['sampai']]);
try {
    $pend      = kx_pendapatan(fn($b, $o) => ambilPendapatanDriver($pg, $tgl + ['batas' => $b, 'offset' => $o]));
    $transaksi = kx_semua(fn($b, $o) => ambilTransaksiDompet($pg, $tgl + ['batas' => $b, 'offset' => $o]));
    $saldo     = (int)ambilDompet($pg)['saldo'];
} catch (Throwable $e) {
    error_log((string)$e);
    $pend = ['ringkasan' => [], 'perjalanan' => []]; $transaksi = []; $saldo = 0;
}

if (($_GET['format'] ?? '') === 'csv') {
    kx_csv('laporan-keuangan-' . date('Ymd') . '.csv', ['Waktu', 'Jenis', 'Pesanan', 'Nominal', 'Saldo sesudah', 'Keterangan'], kx_csv_transaksi($transaksi));
}

$active = 'dompet';
render_top('Laporan Keuangan', $active);
echo kx_css();
?>
<main class="kx-wrap">
  <div class="kx-tabs">
    <a class="kx-tab" href="<?= base_url('pengemudi/dompet.php') ?>">Dompet</a>
    <a class="kx-tab on" href="<?= base_url('pengemudi/laporan-keuangan.php') ?>">Laporan Keuangan</a>
  </div>
  <div class="kx-head">
    <div>
      <h2 class="kx-title">Laporan Keuangan</h2>
      <p class="kx-sub">Periode: <?= htmlspecialchars($per['label']) ?></p>
    </div>
    <div class="kx-noprint">
      <a class="kx-btn ghost" href="<?= htmlspecialchars('?' . http_build_query(array_merge($_GET, ['format' => 'csv']))) ?>">Unduh CSV</a>
      <button class="kx-btn" type="button" onclick="window.print()">Cetak</button>
    </div>
  </div>
  <?= kx_laporan_html(['saldo' => $saldo, 'ringkas' => $pend['ringkasan'], 'perjalanan' => $pend['perjalanan'], 'transaksi' => $transaksi, 'per' => $per, 'param' => []]) ?>
</main>
<?php render_bottom('', $active); ?>
