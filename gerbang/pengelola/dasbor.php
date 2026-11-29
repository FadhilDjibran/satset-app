<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['admin', 'pengelola']);

// DEMO: ganti dengan query agregasi dari database
$stats = [
  'total_users'   => 128,
  'online_driver' => 17,
  'today_orders'  => 46,
  'new_reports'   => 3,
];

$statusBreakdown = [
  ['label' => 'Selesai',        'count' => 32, 'color' => '#00B49E'],
  ['label' => 'Berjalan',       'count' => 5,  'color' => '#00B49E'],
  ['label' => 'Mencari driver', 'count' => 4,  'color' => '#00B49E'],
  ['label' => 'Dibatalkan',     'count' => 3,  'color' => '#D97706'],
  ['label' => 'Kedaluwarsa',    'count' => 2,  'color' => '#D97706'],
];
$maxCount = max(1, max(array_column($statusBreakdown, 'count')));

$recentOrders = [
  ['id' => 46, 'passenger' => 'Raka Pratama',  'driver' => '–',            'dest' => 'Bandara Juanda',  'price' => 50000, 'status' => 'Mencari driver'],
  ['id' => 45, 'passenger' => 'Dewi Lestari',  'driver' => 'Budi Santoso', 'dest' => 'Tunjungan Plaza', 'price' => 45000, 'status' => 'Berjalan'],
  ['id' => 44, 'passenger' => 'Sari Wulandari','driver' => 'Siti Aminah',  'dest' => 'Stasiun Gubeng',  'price' => 32000, 'status' => 'Selesai'],
  ['id' => 43, 'passenger' => 'Rizky Pratama', 'driver' => 'Rina Amelia',  'dest' => 'Waru',            'price' => 35000, 'status' => 'Selesai'],
];

$active = 'dasbor';
render_top('Dasbor Pengelola', $active);
?>
<style>
  .adm-wrap { max-width: 1180px; margin: 0 auto; padding: 30px 24px 56px; }
  .adm-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 22px; }
  .adm-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .adm-sub { margin: 4px 0 0; font-size: 0.84rem; color: #64748B; }
  .db-pill { display: inline-flex; align-items: center; gap: 7px; background: #DCFCE7; color: #15803D; font-size: 0.78rem; font-weight: 700; padding: 6px 14px; border-radius: 999px; }
  .db-dot { width: 8px; height: 8px; border-radius: 50%; background: #16A34A; }
  .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 22px; }
  .kpi-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; padding: 18px 20px; }
  .kpi-lbl { font-size: 0.8rem; color: #64748B; margin-bottom: 8px; }
  .kpi-val { font-size: 1.75rem; font-weight: 800; color: #064E47; line-height: 1.1; }
  .kpi-val.danger { color: #C2410C; }
  .dash-bottom { display: grid; grid-template-columns: 330px 1fr; gap: 20px; align-items: start; }
  .status-box { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; padding: 20px; }
  .status-box h4 { margin: 0 0 16px; font-size: 0.95rem; font-weight: 800; color: #064E47; }
  .st-row { display: grid; grid-template-columns: 105px 1fr 24px; align-items: center; gap: 10px; margin-bottom: 13px; font-size: 0.8rem; }
  .st-row:last-child { margin-bottom: 0; }
  .st-name { color: #475569; }
  .st-track { height: 8px; background: #E6F4F1; border-radius: 999px; overflow: hidden; }
  .st-fill { height: 100%; border-radius: 999px; }
  .st-num { text-align: right; font-weight: 700; color: #0F172A; }
  .tbl-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; overflow: hidden; }
  .tbl-scroll { width: 100%; overflow-x: auto; }
  .adm-tbl { width: 100%; border-collapse: collapse; min-width: 620px; font-size: 0.84rem; }
  .adm-tbl thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.78rem; padding: 12px 16px; white-space: nowrap; }
  .adm-tbl tbody td { padding: 14px 16px; border-bottom: 1px solid #F1F5F9; color: #1E293B; }
  .adm-tbl tbody tr:last-child td { border-bottom: none; }
  .pill { display: inline-block; padding: 3px 11px; border-radius: 999px; font-size: 0.73rem; font-weight: 700; white-space: nowrap; }
  .pill-wait { background: #FEF3C7; color: #B45309; }
  .pill-run  { background: #CCFBF1; color: #0F766E; }
  .pill-done { background: #DCFCE7; color: #15803D; }
  @media (max-width: 960px) {
    .kpi-grid { grid-template-columns: repeat(2, 1fr); }
    .dash-bottom { grid-template-columns: 1fr; }
  }
</style>

<main class="adm-wrap">
  <div class="adm-head">
    <div>
      <h2 class="adm-title">Dasbor</h2>
      <p class="adm-sub">Ringkasan SATSET hari ini, 27 November 2026.</p>
    </div>
    <span class="db-pill"><i class="db-dot"></i> Basis data terhubung</span>
  </div>

  <div class="kpi-grid">
    <div class="kpi-card">
      <div class="kpi-lbl">Total pengguna</div>
      <div class="kpi-val"><?= (int)$stats['total_users'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-lbl">Driver online</div>
      <div class="kpi-val"><?= (int)$stats['online_driver'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-lbl">Pesanan hari ini</div>
      <div class="kpi-val"><?= (int)$stats['today_orders'] ?></div>
    </div>
    <div class="kpi-card">
      <div class="kpi-lbl">Laporan baru</div>
      <div class="kpi-val danger"><?= (int)$stats['new_reports'] ?></div>
    </div>
  </div>

  <div class="dash-bottom">
    <section class="status-box">
      <h4>Pesanan per status</h4>
      <?php foreach ($statusBreakdown as $sb):
        $pct = round(($sb['count'] / $maxCount) * 100);
      ?>
        <div class="st-row">
          <span class="st-name"><?= htmlspecialchars($sb['label']) ?></span>
          <div class="st-track"><div class="st-fill" style="width:<?= $pct ?>%;background:<?= $sb['color'] ?>"></div></div>
          <span class="st-num"><?= (int)$sb['count'] ?></span>
        </div>
      <?php endforeach; ?>
    </section>

    <section class="tbl-card">
      <div class="tbl-scroll">
        <table class="adm-tbl">
          <thead>
            <tr>
              <th>#</th>
              <th>Penumpang</th>
              <th>Driver</th>
              <th>Tujuan</th>
              <th>Harga</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentOrders as $ord):
              $pCls = $ord['status'] === 'Selesai' ? 'pill-done' : ($ord['status'] === 'Berjalan' ? 'pill-run' : 'pill-wait');
            ?>
              <tr>
                <td><?= (int)$ord['id'] ?></td>
                <td><?= htmlspecialchars($ord['passenger']) ?></td>
                <td><?= htmlspecialchars($ord['driver']) ?></td>
                <td><?= htmlspecialchars($ord['dest']) ?></td>
                <td><?= rp($ord['price']) ?></td>
                <td><span class="pill <?= $pCls ?>"><?= htmlspecialchars($ord['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</main>
<?php render_bottom('', $active); ?>