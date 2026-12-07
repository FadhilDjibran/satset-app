<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['admin']);

$db = koneksiDatabase();
$one = static fn(string $sql) => (int)$db->query($sql)->fetchColumn();
$stats = [
  'total_users'   => $one("SELECT COUNT(*) FROM pengguna WHERE peran <> 'admin'"),
  'online_driver' => $one("SELECT COUNT(*) FROM driver WHERE status_online = 1"),
  'today_orders'  => $one("SELECT COUNT(*) FROM pesanan WHERE DATE(dibuat_pada) = CURDATE()"),
  'new_reports'   => $one("SELECT COUNT(*) FROM laporan WHERE status = 'baru'"),
];

$grup = ['Selesai' => ['selesai'], 'Berjalan' => ['disepakati', 'menuju_jemput', 'penumpang_naik', 'berjalan'],
         'Mencari driver' => ['mencari_driver'], 'Dibatalkan' => ['dibatalkan'], 'Kedaluwarsa' => ['kedaluwarsa']];
$warna = ['Selesai' => '#00B49E', 'Berjalan' => '#00B49E', 'Mencari driver' => '#00B49E', 'Dibatalkan' => '#D97706', 'Kedaluwarsa' => '#D97706'];
$hitung = [];
foreach ($db->query("SELECT status, COUNT(*) n FROM pesanan WHERE DATE(dibuat_pada) = CURDATE() GROUP BY status")->fetchAll() as $r) {
  $hitung[$r['status']] = (int)$r['n'];
}
$statusBreakdown = [];
foreach ($grup as $label => $daftar) {
  $statusBreakdown[] = ['label' => $label, 'count' => array_sum(array_map(fn($s) => $hitung[$s] ?? 0, $daftar)), 'color' => $warna[$label]];
}
$maxCount = max(1, max(array_column($statusBreakdown, 'count')));

$labelStatus = ['mencari_driver' => 'Mencari driver', 'disepakati' => 'Berjalan', 'menuju_jemput' => 'Berjalan', 'penumpang_naik' => 'Berjalan',
                'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan', 'kedaluwarsa' => 'Kedaluwarsa'];
$recentOrders = [];
foreach ($db->query(
  "SELECT o.id_pesanan, pn.nama AS penumpang, dr.nama AS driver, o.tujuan_alamat, COALESCE(o.harga_disepakati, o.harga_ajuan) AS harga, o.status
   FROM pesanan o JOIN pengguna pn ON pn.id_pengguna = o.id_penumpang LEFT JOIN pengguna dr ON dr.id_pengguna = o.id_driver
   ORDER BY o.id_pesanan DESC LIMIT 4")->fetchAll() as $r) {
  $recentOrders[] = ['id' => (int)$r['id_pesanan'], 'passenger' => $r['penumpang'], 'driver' => $r['driver'] ?? '–',
                     'dest' => $r['tujuan_alamat'] ?: 'Tujuan', 'price' => (int)$r['harga'], 'status' => $labelStatus[$r['status']] ?? $r['status']];
}

// Ambil parameter sistem saat ini dari tabel pengaturan (fallback aman jika belum ada)
$cfgRows = [];
try {
  foreach ($db->query("SELECT kunci, nilai FROM pengaturan")->fetchAll() as $row) {
    $cfgRows[$row['kunci']] = $row['nilai'];
  }
} catch (Throwable $e) {}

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
  .dash-bottom { display: grid; grid-template-columns: 330px 1fr; gap: 20px; align-items: start; margin-bottom: 24px; }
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
  .cfg-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; padding: 22px 24px; }
  .cfg-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
  .cfg-head h4 { margin: 0; font-size: 1rem; font-weight: 800; color: #064E47; }
  .cfg-head p { margin: 2px 0 0; font-size: 0.82rem; color: #64748B; }
  .cfg-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
  .cfg-field label { display: block; font-size: 0.78rem; font-weight: 700; color: #0F172A; margin-bottom: 5px; }
  .cfg-field input { width: 100%; padding: 9px 12px; border: 1px solid #CBD5E1; border-radius: 9px; font-size: 0.85rem; color: #0F172A; box-sizing: border-box; }
  .cfg-field input:focus { outline: none; border-color: #00A896; }
  .cfg-actions { display: flex; justify-content: flex-end; align-items: center; gap: 12px; margin-top: 16px; }
  .btn-cfg-save { background: #00A896; color: #FFFFFF; border: none; border-radius: 10px; padding: 10px 18px; font-size: 0.85rem; font-weight: 700; cursor: pointer; }
  .btn-cfg-save:hover { background: #008F80; }
  @media (max-width: 960px) {
    .kpi-grid { grid-template-columns: repeat(2, 1fr); }
    .dash-bottom { grid-template-columns: 1fr; }
    .cfg-grid { grid-template-columns: 1fr; }
  }
</style>

<main class="adm-wrap">
  <div class="adm-head">
    <div>
      <h2 class="adm-title">Dasbor</h2>
      <p class="adm-sub">Ringkasan SATSET hari ini, <?= date('d F Y') ?>.</p>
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

  <section class="cfg-card" id="pengaturanSistem">
    <div class="cfg-head">
      <div>
        <h4>Kelola Parameter Sistem</h4>
        <p>Atur komisi aplikasi, tarif dasar, radius pencarian, dan batas waktu negosiasi.</p>
      </div>
    </div>

    <form id="formPengaturanSistem" onsubmit="return false">
      <div class="cfg-grid">
        <div class="cfg-field">
          <label for="cfgKomisi">Persentase Komisi (%)</label>
          <input type="number" id="cfgKomisi" name="persen_komisi" min="0" max="50" step="0.5" value="<?= htmlspecialchars($cfgRows['persen_komisi'] ?? '10') ?>">
        </div>
        <div class="cfg-field">
          <label for="cfgTarifKm">Tarif Rekomendasi per Km (Rp)</label>
          <input type="number" id="cfgTarifKm" name="tarif_per_km" min="1000" step="500" value="<?= htmlspecialchars($cfgRows['tarif_per_km'] ?? '3000') ?>">
        </div>
        <div class="cfg-field">
          <label for="cfgTarifDasar">Tarif Dasar Perjalanan (Rp)</label>
          <input type="number" id="cfgTarifDasar" name="tarif_dasar" min="0" step="500" value="<?= htmlspecialchars($cfgRows['tarif_dasar'] ?? '10000') ?>">
        </div>
        <div class="cfg-field">
          <label for="cfgRadiusPesanan">Radius Pesanan Sekitar Driver (km)</label>
          <input type="number" id="cfgRadiusPesanan" name="radius_pesanan_km" min="0.5" step="0.5" value="<?= htmlspecialchars($cfgRows['radius_pesanan_km'] ?? '5') ?>">
        </div>
        <div class="cfg-field">
          <label for="cfgTimer">Durasi Timer Negosiasi (detik)</label>
          <input type="number" id="cfgTimer" name="durasi_timer_detik" min="30" step="10" value="<?= htmlspecialchars($cfgRows['durasi_timer_detik'] ?? '120') ?>">
        </div>
        <div class="cfg-field">
          <label for="cfgRadiusPulang">Radius Tiba Mode Searah (m)</label>
          <input type="number" id="cfgRadiusPulang" name="radius_tiba_pulang_m" min="50" step="50" value="<?= htmlspecialchars($cfgRows['radius_tiba_pulang_m'] ?? '300') ?>">
        </div>
      </div>

      <div class="cfg-actions">
        <span id="cfgMsg" style="font-size:0.82rem;color:#64748B"></span>
        <button type="submit" class="btn-cfg-save" id="btnSaveCfg">Simpan Parameter</button>
      </div>
    </form>
  </section>
</main>

<script>
(function(){
  var form = document.getElementById('formPengaturanSistem');
  var btn = document.getElementById('btnSaveCfg');
  var msg = document.getElementById('cfgMsg');
  var S = window.Satset;
  if (!form || !S) return;

  // Sinkronkan nilai terbaru dari xhr/pengaturan.php saat halaman dimuat
  S.api('pengaturan.php').then(function(data){
    if (!data || typeof data !== 'object') return;
    var items = Array.isArray(data) ? data : (data.pengaturan || Object.keys(data).map(function(k){ return { kunci: k, nilai: data[k] }; }));
    items.forEach(function(it){
      if (!it || !it.kunci) return;
      var el = form.querySelector('[name="' + it.kunci + '"]');
      if (el && it.nilai != null) el.value = it.nilai;
    });
  }).catch(function(){});

  form.addEventListener('submit', function(){
    if (!btn) return;
    btn.disabled = true;
    btn.textContent = 'Menyimpan…';
    if (msg) msg.textContent = '';

    // Backend mengubah satu kunci per request: PUT pengaturan.php?kunci=<kunci> dengan body { nilai }
    var requests = [];
    form.querySelectorAll('input[name]').forEach(function(inp){
      requests.push(function(){
        return S.api('pengaturan.php?kunci=' + encodeURIComponent(inp.name), { method: 'PUT', body: { nilai: Number(inp.value) } })
          .catch(function(err){
            err.message = inp.name + ': ' + ((err && err.message) || 'gagal disimpan');
            throw err;
          });
      });
    });

    requests.reduce(function(chain, fn){ return chain.then(fn); }, Promise.resolve())
      .then(function(){
        S.toast('Parameter sistem berhasil diperbarui.', true);
        if (msg) {
          msg.style.color = '#0F766E';
          msg.textContent = 'Tersimpan.';
        }
      })
      .catch(function(err){
        var errMsg = (err && err.message) ? err.message : 'Gagal menyimpan parameter.';
        S.toast(errMsg);
        if (msg) {
          msg.style.color = '#B91C1C';
          msg.textContent = errMsg;
        }
      })
      .then(function(){
        btn.disabled = false;
        btn.textContent = 'Simpan Parameter';
      });
  });
})();
</script>
<?php render_bottom('', $active); ?>