<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['admin']);

$labelStatus = ['mencari_driver' => 'Mencari driver', 'disepakati' => 'Berjalan', 'menuju_jemput' => 'Berjalan',
                'penumpang_naik' => 'Berjalan', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai',
                'dibatalkan' => 'Dibatalkan', 'kedaluwarsa' => 'Kedaluwarsa'];
$allTrips = [];
$q = koneksiDatabase()->query(
  "SELECT o.id_pesanan, o.dibuat_pada, pn.nama AS penumpang, dr.nama AS driver, o.jemput_alamat, o.tujuan_alamat,
          COALESCE(o.harga_disepakati, o.harga_ajuan) AS harga, dp.nominal_komisi, o.status
   FROM pesanan o
   JOIN pengguna pn ON pn.id_pengguna = o.id_penumpang
   LEFT JOIN pengguna dr ON dr.id_pengguna = o.id_driver
   LEFT JOIN detail_pesanan dp ON dp.id_pesanan = o.id_pesanan
   ORDER BY o.id_pesanan DESC LIMIT 300");
foreach ($q->fetchAll() as $r) {
  $allTrips[] = [(int)$r['id_pesanan'], date('d-m H:i', strtotime($r['dibuat_pada'])), $r['penumpang'], $r['driver'] ?? '–',
                 ($r['jemput_alamat'] ?: 'Titik jemput') . ' → ' . ($r['tujuan_alamat'] ?: 'Tujuan'), (int)$r['harga'],
                 $r['nominal_komisi'] !== null ? (int)$r['nominal_komisi'] : null, $labelStatus[$r['status']] ?? $r['status']];
}

// Fitur Unduh CSV langsung jalan
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="riwayat-perjalanan-satset.csv"');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['ID', 'Tanggal', 'Penumpang', 'Driver', 'Rute', 'Harga', 'Komisi', 'Status']);
  foreach ($allTrips as $t) {
    fputcsv($out, [$t[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6] ?? 0, $t[7]]);
  }
  fclose($out);
  exit;
}

$active = 'riwayat';
render_top('Riwayat Perjalanan', $active);
?>
<style>
  .ahist-wrap { max-width: 1180px; margin: 0 auto; padding: 30px 24px 56px; }
  .ahist-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
  .ahist-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .ahist-sub { margin: 4px 0 0; font-size: 0.84rem; color: #64748B; }
  .ahist-tools { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
  .date-range-inp, .status-sel { padding: 9px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.83rem; color: #334155; background: #FFFFFF; outline: none; }
  .btn-csv { padding: 9px 16px; border-radius: 10px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-size: 0.83rem; font-weight: 700; text-decoration: none; }
  .btn-csv:hover { background: #F0FDFA; }
  .ahist-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; overflow: hidden; }
  .ahist-scroll { width: 100%; overflow-x: auto; }
  .ahist-tbl { width: 100%; border-collapse: collapse; min-width: 820px; font-size: 0.84rem; }
  .ahist-tbl thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.78rem; padding: 13px 16px; white-space: nowrap; }
  .ahist-tbl tbody td { padding: 15px 16px; border-bottom: 1px solid #F1F5F9; color: #1E293B; vertical-align: middle; }
  .ahist-tbl tbody tr:last-child td { border-bottom: none; }
  .t-pill { display: inline-block; padding: 4px 11px; border-radius: 999px; font-size: 0.73rem; font-weight: 700; white-space: nowrap; }
  .tp-wait   { background: #FEF3C7; color: #B45309; }
  .tp-run    { background: #CCFBF1; color: #0F766E; }
  .tp-done   { background: #DCFCE7; color: #15803D; }
  .tp-exp    { background: #FEF3C7; color: #B45309; }
  .tp-cancel { background: #FEE2E2; color: #B91C1C; }
</style>

<main class="ahist-wrap">
  <div class="ahist-head">
    <div>
      <h2 class="ahist-title">Riwayat Perjalanan</h2>
      <p class="ahist-sub">Semua perjalanan, hanya untuk dilihat.</p>
    </div>
    <div class="ahist-tools">
      <input type="text" class="date-range-inp" value="01-11 s.d. 27-11-2026" aria-label="Rentang tanggal">
      <select id="adminTripStatusFilter" class="status-sel">
        <option value="Semua">Semua status</option>
        <option value="Mencari driver">Mencari driver</option>
        <option value="Berjalan">Berjalan</option>
        <option value="Selesai">Selesai</option>
        <option value="Kedaluwarsa">Kedaluwarsa</option>
        <option value="Dibatalkan">Dibatalkan</option>
      </select>
      <a href="<?= base_url('pengelola/riwayat.php?export=csv') ?>" class="btn-csv">Unduh CSV</a>
    </div>
  </div>

  <div class="ahist-card">
    <div class="ahist-scroll">
      <table class="ahist-tbl" id="adminHistoryTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Tanggal</th>
            <th>Penumpang</th>
            <th>Driver</th>
            <th>Rute</th>
            <th>Harga</th>
            <th>Komisi</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allTrips as $t):
            [$id, $tgl, $penumpang, $driver, $rute, $harga, $komisi, $status] = $t;
            $pCls = match ($status) {
              'Berjalan'    => 'tp-run',
              'Selesai'     => 'tp-done',
              'Dibatalkan'  => 'tp-cancel',
              'Kedaluwarsa' => 'tp-exp',
              default       => 'tp-wait',
            };
          ?>
            <tr data-status="<?= htmlspecialchars($status) ?>">
              <td><?= (int)$id ?></td>
              <td><?= htmlspecialchars($tgl) ?></td>
              <td><?= htmlspecialchars($penumpang) ?></td>
              <td><?= htmlspecialchars($driver) ?></td>
              <td><?= htmlspecialchars($rute) ?></td>
              <td><?= rp($harga) ?></td>
              <td><?= $komisi !== null ? rp($komisi) : '–' ?></td>
              <td><span class="t-pill <?= $pCls ?>"><?= htmlspecialchars($status) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
(function(){
  var sel = document.getElementById('adminTripStatusFilter');
  var rows = document.querySelectorAll('#adminHistoryTable tbody tr');
  if (sel) {
    sel.addEventListener('change', function(){
      var val = sel.value;
      rows.forEach(function(tr){
        tr.style.display = (val === 'Semua' || tr.getAttribute('data-status') === val) ? '' : 'none';
      });
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>