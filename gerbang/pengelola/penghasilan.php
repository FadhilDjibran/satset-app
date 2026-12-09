<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_once dirname(__DIR__, 2) . '/includes/keuangan.php';
require_once dirname(__DIR__, 2) . '/logika/penghasilan.php';
$pg = require_login(['admin']);

$per = kx_periode();
$data = ambilDataHalamanPenghasilan(['mulai' => $per['mulai'], 'akhir' => $per['akhir']]);
$r = $data['ringkasan'];
$perDriver = $data['per_driver'];
$harian = $data['harian'];
$maks = max(1, ...array_map(fn($x) => (int)$x['komisi_diterima'], $harian ?: [['komisi_diterima' => 0]]));

if (($_GET['format'] ?? '') === 'csv') {
    $baris = [];
    foreach ($perDriver as $x) { $baris[] = [$x['label'], $x['plat'], (int)$x['jumlah_perjalanan'], (int)$x['total_nilai'], (int)$x['komisi_diterima'], (int)$x['komisi_tertunda'], (int)$x['pendapatan_bersih']]; }
    kx_csv('penghasilan-' . date('Ymd') . '.csv', ['Driver', 'Plat', 'Perjalanan', 'Nilai transaksi', 'Komisi diterima', 'Komisi tertunda', 'Pendapatan bersih driver'], $baris);
}

$active = 'penghasilan';
render_top('Penghasilan', $active);
echo kx_css();
?>
<main class="kx-wrap">
  <div class="kx-head">
    <div>
      <h2 class="kx-title">Penghasilan Platform</h2>
      <p class="kx-sub">Komisi dari perjalanan selesai · Periode: <?= htmlspecialchars($per['label']) ?></p>
    </div>
    <div class="kx-noprint">
      <a class="kx-btn ghost" href="<?= htmlspecialchars('?' . http_build_query(array_merge($_GET, ['format' => 'csv']))) ?>">Unduh CSV</a>
      <button class="kx-btn" type="button" onclick="window.print()">Cetak</button>
    </div>
  </div>

  <?= kx_filter($per) ?>

  <div class="kx-kpis">
    <div class="kx-kpi"><small>Total komisi</small><b><?= rp($r['komisi_diterima']) ?></b><span>sudah terpotong dari saldo driver</span></div>
    <div class="kx-kpi"><small>Perjalanan selesai</small><b><?= (int)$r['jumlah_perjalanan'] ?></b><span>pada periode ini</span></div>
    <div class="kx-kpi"><small>Nilai transaksi</small><b><?= rp($r['total_nilai']) ?></b><span>dibayar penumpang ke driver</span></div>
    <div class="kx-kpi"><small>Rata-rata komisi</small><b><?= rp($r['jumlah_perjalanan'] ? round($r['komisi_diterima'] / $r['jumlah_perjalanan']) : 0) ?></b><span>per perjalanan</span></div>
  </div>
  <?php if ((int)$r['komisi_tertunda'] > 0): ?>
    <div class="kx-card" style="border-color:#FCD34D;background:#FFFBEB">Komisi tertunda senilai <b><?= rp($r['komisi_tertunda']) ?></b> (<?= (int)$r['jumlah_tertunda'] ?> perjalanan) belum masuk karena saldo driver kurang.</div>
  <?php endif; ?>

  <div class="kx-card">
    <h4>Penghasilan per driver</h4>
    <div class="kx-scroll"><table class="kx-tbl">
      <thead><tr><th>Driver</th><th>Plat</th><th class="r">Perjalanan</th><th class="r">Nilai transaksi</th><th class="r">Komisi</th><th class="r">Bersih driver</th><th></th></tr></thead>
      <tbody>
        <?php if (!$perDriver): ?><tr><td colspan="7" class="kx-empty">Belum ada perjalanan selesai pada periode ini.</td></tr><?php endif; ?>
        <?php foreach ($perDriver as $x): ?>
          <tr>
            <td><b><?= htmlspecialchars($x['label']) ?></b></td>
            <td><?= htmlspecialchars($x['plat'] ?: '–') ?></td>
            <td class="r"><?= (int)$x['jumlah_perjalanan'] ?></td>
            <td class="r"><?= rp($x['total_nilai']) ?></td>
            <td class="r"><b><?= rp($x['komisi_diterima']) ?></b></td>
            <td class="r"><?= rp($x['pendapatan_bersih']) ?></td>
            <td class="r"><a class="kx-back" href="<?= base_url('pengelola/laporan-keuangan.php?id_driver=' . (int)$x['id_driver']) ?>">Laporan</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($perDriver): ?><tfoot><tr><td colspan="2">Total</td><td class="r"><?= (int)$r['jumlah_perjalanan'] ?></td><td class="r"><?= rp($r['total_nilai']) ?></td><td class="r"><?= rp($r['komisi_diterima']) ?></td><td class="r"><?= rp(array_sum(array_column($perDriver, 'pendapatan_bersih'))) ?></td><td></td></tr></tfoot><?php endif; ?>
    </table></div>
  </div>

  <div class="kx-card">
    <h4>Penghasilan per hari</h4>
    <div class="kx-scroll"><table class="kx-tbl">
      <thead><tr><th>Tanggal</th><th class="r">Perjalanan</th><th class="r">Nilai transaksi</th><th class="r">Komisi</th><th style="width:30%"></th></tr></thead>
      <tbody>
        <?php if (!$harian): ?><tr><td colspan="5" class="kx-empty">Belum ada data.</td></tr><?php endif; ?>
        <?php foreach ($harian as $x): ?>
          <tr>
            <td><?= date('d-m-Y', strtotime($x['label'])) ?></td>
            <td class="r"><?= (int)$x['jumlah_perjalanan'] ?></td>
            <td class="r"><?= rp($x['total_nilai']) ?></td>
            <td class="r"><b><?= rp($x['komisi_diterima']) ?></b></td>
            <td><div class="kx-bar"><i style="width:<?= round(100 * (int)$x['komisi_diterima'] / $maks) ?>%"></i></div></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</main>
<?php render_bottom('', $active); ?>
