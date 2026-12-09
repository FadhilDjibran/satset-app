<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['admin']);

$labelStatus = [
    'mencari_driver' => 'Mencari driver',
    'disepakati'     => 'Berjalan',
    'menuju_jemput'  => 'Berjalan',
    'penumpang_naik' => 'Berjalan',
    'berjalan'       => 'Berjalan',
    'selesai'        => 'Selesai',
    'dibatalkan'     => 'Dibatalkan',
    'kedaluwarsa'    => 'Kedaluwarsa',
];

// Mapping pilihan dropdown status ke nilai kolom `status` di database
$petaFilterStatus = [
    'Mencari driver' => ['mencari_driver'],
    'Berjalan'       => ['disepakati', 'menuju_jemput', 'penumpang_naik', 'berjalan'],
    'Selesai'        => ['selesai'],
    'Kedaluwarsa'    => ['kedaluwarsa'],
    'Dibatalkan'     => ['dibatalkan'],
];

// Ambil parameter filter dari query string (GET)
$mulai  = trim((string)($_GET['mulai'] ?? ''));
$akhir  = trim((string)($_GET['akhir'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'Semua'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai)) {
    $mulai = '';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $akhir)) {
    $akhir = '';
}
if ($mulai !== '' && $akhir !== '' && $mulai > $akhir) {
    [$mulai, $akhir] = [$akhir, $mulai];
}
if (!isset($petaFilterStatus[$status])) {
    $status = 'Semua';
}

// Bangun kondisi WHERE berdasarkan filter tanggal & status
$where  = [];
$params = [];

if ($mulai !== '') {
    $where[]  = 'o.dibuat_pada >= ?';
    $params[] = $mulai . ' 00:00:00';
}
if ($akhir !== '') {
    $where[]  = 'o.dibuat_pada <= ?';
    $params[] = $akhir . ' 23:59:59';
}
if ($status !== 'Semua') {
    $dbStatuses   = $petaFilterStatus[$status];
    $placeholders = implode(', ', array_fill(0, count($dbStatuses), '?'));
    $where[]      = "o.status IN ($placeholders)";
    array_push($params, ...$dbStatuses);
}

$sql = "SELECT o.id_pesanan, o.dibuat_pada, pn.nama AS penumpang, dr.nama AS driver, o.jemput_alamat, o.tujuan_alamat,
               COALESCE(o.harga_disepakati, o.harga_ajuan) AS harga, dp.nominal_komisi, o.status
        FROM pesanan o
        JOIN pengguna pn ON pn.id_pengguna = o.id_penumpang
        LEFT JOIN pengguna dr ON dr.id_pengguna = o.id_driver
        LEFT JOIN detail_pesanan dp ON dp.id_pesanan = o.id_pesanan";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY o.id_pesanan DESC LIMIT 300';

$st = koneksiDatabase()->prepare($sql);
$st->execute($params);

$allTrips = [];
foreach ($st->fetchAll() as $r) {
    $allTrips[] = [
        (int)$r['id_pesanan'],
        date('d-m-Y H:i', strtotime($r['dibuat_pada'])),
        $r['penumpang'],
        $r['driver'] ?? '–',
        ($r['jemput_alamat'] ?: 'Titik jemput') . ' → ' . ($r['tujuan_alamat'] ?: 'Tujuan'),
        (int)$r['harga'],
        $r['nominal_komisi'] !== null ? (int)$r['nominal_komisi'] : null,
        $labelStatus[$r['status']] ?? $r['status'],
    ];
}

// Fitur Unduh CSV mengikuti filter aktif
if (($_GET['export'] ?? '') === 'csv') {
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

// Susun URL ekspor CSV yang membawa parameter filter saat ini
$csvParams = array_filter([
    'mulai'  => $mulai,
    'akhir'  => $akhir,
    'status' => $status !== 'Semua' ? $status : '',
    'export' => 'csv',
], static fn($v) => $v !== '');
$csvUrl = base_url('pengelola/riwayat.php') . '?' . http_build_query($csvParams);

$active = 'riwayat';
render_top('Riwayat Perjalanan', $active);
?>
<style>
  .ahist-wrap { max-width: 1180px; margin: 0 auto; padding: 30px 24px 56px; }
  .ahist-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
  .ahist-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .ahist-sub { margin: 4px 0 0; font-size: 0.84rem; color: #64748B; }
  .ahist-tools { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
  .date-range-grp { display: inline-flex; align-items: center; gap: 6px; }
  .date-range-sep { font-size: 0.8rem; color: #64748B; }
  .date-range-inp, .status-sel { padding: 9px 12px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.83rem; color: #334155; background: #FFFFFF; outline: none; font-family: inherit; }
  .btn-filter { padding: 9px 15px; border-radius: 10px; border: none; background: #064E47; color: #FFFFFF; font-size: 0.83rem; font-weight: 700; cursor: pointer; }
  .btn-filter:hover { background: #043B35; }
  .btn-reset { padding: 9px 12px; border-radius: 10px; border: 1px solid #CBD5E1; background: #F8FAFC; color: #475569; font-size: 0.83rem; font-weight: 600; text-decoration: none; }
  .btn-csv { padding: 9px 16px; border-radius: 10px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-size: 0.83rem; font-weight: 700; text-decoration: none; }
  .btn-csv:hover { background: #F0FDFA; }
  .ahist-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; overflow: hidden; }
  .ahist-scroll { width: 100%; overflow-x: auto; }
  .ahist-tbl { width: 100%; border-collapse: collapse; min-width: 820px; font-size: 0.84rem; }
  .ahist-tbl thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.78rem; padding: 13px 16px; white-space: nowrap; }
  .ahist-tbl tbody td { padding: 15px 16px; border-bottom: 1px solid #F1F5F9; color: #1E293B; vertical-align: middle; }
  .ahist-tbl tbody tr:last-child td { border-bottom: none; }
  .ahist-empty { text-align: center; color: #64748B; padding: 28px 16px !important; }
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
      <p class="ahist-sub">Semua perjalanan, hanya untuk dilihat (<?= count($allTrips) ?> data ditampilkan).</p>
    </div>
    <form method="get" action="<?= htmlspecialchars(base_url('pengelola/riwayat.php')) ?>" class="ahist-tools" id="adminTripFilterForm">
      <div class="date-range-grp">
        <input type="date" name="mulai" class="date-range-inp" value="<?= htmlspecialchars($mulai) ?>" aria-label="Tanggal mulai">
        <span class="date-range-sep">s.d.</span>
        <input type="date" name="akhir" class="date-range-inp" value="<?= htmlspecialchars($akhir) ?>" aria-label="Tanggal akhir">
      </div>
      <select name="status" id="adminTripStatusFilter" class="status-sel">
        <?php foreach (['Semua' => 'Semua status', 'Mencari driver' => 'Mencari driver', 'Berjalan' => 'Berjalan', 'Selesai' => 'Selesai', 'Kedaluwarsa' => 'Kedaluwarsa', 'Dibatalkan' => 'Dibatalkan'] as $val => $lbl): ?>
          <option value="<?= htmlspecialchars($val) ?>"<?= $status === $val ? ' selected' : '' ?>><?= htmlspecialchars($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn-filter">Terapkan</button>
      <?php if ($mulai !== '' || $akhir !== '' || $status !== 'Semua'): ?>
        <a href="<?= htmlspecialchars(base_url('pengelola/riwayat.php')) ?>" class="btn-reset">Reset</a>
      <?php endif; ?>
      <a href="<?= htmlspecialchars($csvUrl) ?>" class="btn-csv">Unduh CSV</a>
    </form>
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
          <?php if (!$allTrips): ?>
            <tr><td colspan="8" class="ahist-empty">Tidak ada perjalanan yang sesuai dengan filter.</td></tr>
          <?php endif; ?>
          <?php foreach ($allTrips as $t):
            [$id, $tgl, $penumpang, $driver, $rute, $harga, $komisi, $stLabel] = $t;
            $pCls = match ($stLabel) {
              'Berjalan'    => 'tp-run',
              'Selesai'     => 'tp-done',
              'Dibatalkan'  => 'tp-cancel',
              'Kedaluwarsa' => 'tp-exp',
              default       => 'tp-wait',
            };
          ?>
            <tr data-status="<?= htmlspecialchars($stLabel) ?>">
              <td><?= (int)$id ?></td>
              <td><?= htmlspecialchars($tgl) ?></td>
              <td><?= htmlspecialchars($penumpang) ?></td>
              <td><?= htmlspecialchars($driver) ?></td>
              <td><?= htmlspecialchars($rute) ?></td>
              <td><?= rp($harga) ?></td>
              <td><?= $komisi !== null ? rp($komisi) : '–' ?></td>
              <td><span class="t-pill <?= $pCls ?>"><?= htmlspecialchars($stLabel) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
(function(){
  var form = document.getElementById('adminTripFilterForm');
  var sel = document.getElementById('adminTripStatusFilter');
  if (form && sel) {
    sel.addEventListener('change', function(){
      form.submit();
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>