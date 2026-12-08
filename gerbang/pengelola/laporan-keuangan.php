<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_once dirname(__DIR__, 2) . '/includes/keuangan.php';
$pg = require_login(['admin']);
require_once dirname(__DIR__, 2) . '/logika/dompet.php';

$idDriver = (int)($_GET['id_driver'] ?? 0);
$db = koneksiDatabase();
$st = $db->prepare("SELECT p.id_pengguna, p.nama, p.email, d.saldo,
                           (SELECT MAX(k.plat_nomor) FROM kendaraan k WHERE k.id_driver = p.id_pengguna) AS plat
                    FROM pengguna p JOIN dompet d ON d.id_driver = p.id_pengguna
                    WHERE p.id_pengguna = ? AND p.peran = 'driver'");
$st->execute([$idDriver]);
$drv = $st->fetch();
if (!$drv) { header('Location: ' . base_url('pengelola/dompet.php')); exit; }

$per = kx_periode();
$tgl = array_filter(['tanggal_mulai' => $per['dari'], 'tanggal_selesai' => $per['sampai']]);
$periodeSql = array_filter(['mulai' => $per['mulai'], 'akhir' => $per['akhir']]);
try {
    $transaksi = kx_semua(fn($b, $o) => ambilTransaksiDompet($pg, $tgl + ['id_driver' => $idDriver, 'batas' => $b, 'offset' => $o]));
    $pend      = kx_pendapatan(fn($b, $o) => pendapatanPerjalananSelesai($idDriver, $periodeSql, $b, $o));
} catch (Throwable $e) {
    error_log((string)$e);
    $transaksi = []; $pend = ['ringkasan' => [], 'perjalanan' => []];
}

if (($_GET['format'] ?? '') === 'csv') {
    kx_csv('laporan-keuangan-driver-' . $idDriver . '-' . date('Ymd') . '.csv', ['Waktu', 'Jenis', 'Pesanan', 'Nominal', 'Saldo sesudah', 'Keterangan'], kx_csv_transaksi($transaksi));
}

$active = 'dompet';
render_top('Laporan Keuangan Driver', $active);
echo kx_css();
?>
<main class="kx-wrap">
  <a class="kx-back" href="<?= base_url('pengelola/dompet.php') ?>">← Dompet Driver</a>
  <div class="kx-head" style="margin-top:8px">
    <div>
      <h2 class="kx-title">Laporan Keuangan — <?= htmlspecialchars($drv['nama']) ?></h2>
      <p class="kx-sub"><?= htmlspecialchars($drv['plat'] ?: '–') ?> · <?= htmlspecialchars($drv['email']) ?> · Periode: <?= htmlspecialchars($per['label']) ?></p>
    </div>
    <div class="kx-noprint">
      <a class="kx-btn ghost" href="<?= htmlspecialchars('?' . http_build_query(array_merge($_GET, ['format' => 'csv']))) ?>">Unduh CSV</a>
      <button class="kx-btn" type="button" onclick="window.print()">Cetak</button>
    </div>
  </div>
  <?= kx_laporan_html(['saldo' => $drv['saldo'], 'ringkas' => $pend['ringkasan'], 'perjalanan' => $pend['perjalanan'], 'transaksi' => $transaksi, 'per' => $per, 'param' => ['id_driver' => $idDriver]]) ?>
</main>
<?php render_bottom('', $active); ?>
