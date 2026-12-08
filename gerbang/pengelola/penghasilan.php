<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_once dirname(__DIR__, 2) . '/includes/keuangan.php';
$pg = require_login(['admin']);

$db  = koneksiDatabase();
$per = kx_periode();
$w = "p.status = 'selesai' AND d.waktu_selesai IS NOT NULL";
$par = [];
if ($per['mulai']) { $w .= ' AND d.waktu_selesai >= :mulai'; $par['mulai'] = $per['mulai']; }
if ($per['akhir']) { $w .= ' AND d.waktu_selesai <= :akhir'; $par['akhir'] = $per['akhir']; }

$q = $db->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(p.harga_disepakati),0) AS nilai, COALESCE(SUM(d.nominal_komisi),0) AS komisi,
                          COALESCE(SUM(d.pendapatan_bersih),0) AS bersih,
                          COALESCE(SUM(CASE WHEN d.status_komisi = 'tertunda' THEN d.nominal_komisi END),0) AS tertunda
                   FROM pesanan p JOIN detail_pesanan d USING (id_pesanan) WHERE $w");
$q->execute($par);
$r = $q->fetch();

$q = $db->prepare("SELECT p.id_driver, u.nama, (SELECT MAX(k.plat_nomor) FROM kendaraan k WHERE k.id_driver = p.id_driver) AS plat,
                          COUNT(*) AS n, SUM(p.harga_disepakati) AS nilai, SUM(d.nominal_komisi) AS komisi, SUM(d.pendapatan_bersih) AS bersih
                   FROM pesanan p JOIN detail_pesanan d USING (id_pesanan) JOIN pengguna u ON u.id_pengguna = p.id_driver
                   WHERE $w GROUP BY p.id_driver, u.nama ORDER BY komisi DESC, u.nama");
$q->execute($par);
$perDriver = $q->fetchAll();

$q = $db->prepare("SELECT DATE(d.waktu_selesai) AS tgl, COUNT(*) AS n, SUM(p.harga_disepakati) AS nilai, SUM(d.nominal_komisi) AS komisi
                   FROM pesanan p JOIN detail_pesanan d USING (id_pesanan) WHERE $w
                   GROUP BY DATE(d.waktu_selesai) ORDER BY tgl DESC LIMIT 62");
$q->execute($par);
$harian = $q->fetchAll();
$maks = max(1, ...array_map(fn($x) => (int)$x['komisi'], $harian ?: [['komisi' => 0]]));

if (($_GET['format'] ?? '') === 'csv') {
    $baris = [];
    foreach ($perDriver as $x) { $baris[] = [$x['nama'], $x['plat'], (int)$x['n'], (int)$x['nilai'], (int)$x['komisi'], (int)$x['bersih']]; }
    kx_csv('penghasilan-' . date('Ymd') . '.csv', ['Driver', 'Plat', 'Perjalanan', 'Nilai transaksi', 'Komisi', 'Pendapatan bersih driver'], $baris);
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
    <div class="kx-kpi"><small>Total komisi</small><b><?= rp($r['komisi']) ?></b><span>penghasilan platform</span></div>
    <div class="kx-kpi"><small>Perjalanan selesai</small><b><?= (int)$r['n'] ?></b><span>pada periode ini</span></div>
    <div class="kx-kpi"><small>Nilai transaksi</small><b><?= rp($r['nilai']) ?></b><span>dibayar penumpang ke driver</span></div>
    <div class="kx-kpi"><small>Rata-rata komisi</small><b><?= rp($r['n'] ? round($r['komisi'] / $r['n']) : 0) ?></b><span>per perjalanan</span></div>
  </div>
  <?php if ((int)$r['tertunda'] > 0): ?>
    <div class="kx-card" style="border-color:#FCD34D;background:#FFFBEB">Komisi tertunda senilai <b><?= rp($r['tertunda']) ?></b> belum masuk karena saldo driver kurang.</div>
  <?php endif; ?>

  <div class="kx-card">
    <h4>Penghasilan per driver</h4>
    <div class="kx-scroll"><table class="kx-tbl">
      <thead><tr><th>Driver</th><th>Plat</th><th class="r">Perjalanan</th><th class="r">Nilai transaksi</th><th class="r">Komisi</th><th class="r">Bersih driver</th><th></th></tr></thead>
      <tbody>
        <?php if (!$perDriver): ?><tr><td colspan="7" class="kx-empty">Belum ada perjalanan selesai pada periode ini.</td></tr><?php endif; ?>
        <?php foreach ($perDriver as $x): ?>
          <tr>
            <td><b><?= htmlspecialchars($x['nama']) ?></b></td>
            <td><?= htmlspecialchars($x['plat'] ?: '–') ?></td>
            <td class="r"><?= (int)$x['n'] ?></td>
            <td class="r"><?= rp($x['nilai']) ?></td>
            <td class="r"><b><?= rp($x['komisi']) ?></b></td>
            <td class="r"><?= rp($x['bersih']) ?></td>
            <td class="r"><a class="kx-back" href="<?= base_url('pengelola/laporan-keuangan.php?id_driver=' . (int)$x['id_driver']) ?>">Laporan</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($perDriver): ?><tfoot><tr><td colspan="2">Total</td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= rp($r['nilai']) ?></td><td class="r"><?= rp($r['komisi']) ?></td><td class="r"><?= rp($r['bersih']) ?></td><td></td></tr></tfoot><?php endif; ?>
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
            <td><?= date('d-m-Y', strtotime($x['tgl'])) ?></td>
            <td class="r"><?= (int)$x['n'] ?></td>
            <td class="r"><?= rp($x['nilai']) ?></td>
            <td class="r"><b><?= rp($x['komisi']) ?></b></td>
            <td><div class="kx-bar"><i style="width:<?= round(100 * (int)$x['komisi'] / $maks) ?>%"></i></div></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</main>
<?php render_bottom('', $active); ?>
