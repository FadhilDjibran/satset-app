<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['admin', 'pengelola']);

if (empty($_SESSION['admin_reports'])) {
  $_SESSION['admin_reports'] = [
    ['id' => 12, 'date' => '27-11-2026', 'reporter' => 'Dewi Lestari (P)', 'reported' => 'Budi Santoso (D)',  'order' => '#45', 'category' => 'Menunggu terlalu lama', 'status' => 'Baru'],
    ['id' => 11, 'date' => '26-11-2026', 'reporter' => 'Rina Amelia (D)',  'reported' => 'Rizky Pratama (P)', 'order' => '#40', 'category' => 'Tidak membayar',        'status' => 'Baru'],
    ['id' => 10, 'date' => '26-11-2026', 'reporter' => 'Sari Wulandari (P)','reported'=> 'Siti Aminah (D)',   'order' => '#38', 'category' => 'Perilaku tidak sopan',  'status' => 'Baru'],
    ['id' => 9,  'date' => '24-11-2026', 'reporter' => 'Budi Santoso (D)', 'reported' => 'Raka Pratama (P)',  'order' => '#31', 'category' => 'Sengketa tarif',        'status' => 'Ditinjau'],
    ['id' => 8,  'date' => '20-11-2026', 'reporter' => 'Dewi Lestari (P)', 'reported' => 'Dimas Hidayat (D)', 'order' => '#22', 'category' => 'Pembatalan',            'status' => 'Selesai'],
  ];
}

$reports = $_SESSION['admin_reports'];
$newCount = count(array_filter($reports, fn($r) => $r['status'] === 'Baru'));

$active = 'laporan';
render_top('Laporan Masuk', $active);
?>
<style>
  .rep-in-wrap { max-width: 1180px; margin: 0 auto; padding: 30px 24px 56px; }
  .rep-in-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
  .rep-in-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .rep-in-sub { margin: 4px 0 0; font-size: 0.84rem; color: #64748B; }
  .rep-filters { display: flex; gap: 8px; flex-wrap: wrap; }
  .rep-fbtn { border: none; background: #E6F7F5; color: #0F766E; font-size: 0.8rem; font-weight: 700; padding: 7px 14px; border-radius: 999px; cursor: pointer; }
  .rep-fbtn.active { background: #00A896; color: #FFFFFF; }
  .rep-in-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; overflow: hidden; }
  .rep-in-scroll { width: 100%; overflow-x: auto; }
  .rep-in-tbl { width: 100%; border-collapse: collapse; min-width: 820px; font-size: 0.84rem; }
  .rep-in-tbl thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.78rem; padding: 13px 16px; white-space: nowrap; }
  .rep-in-tbl tbody td { padding: 15px 16px; border-bottom: 1px solid #F1F5F9; color: #1E293B; vertical-align: middle; }
  .rep-in-tbl tbody tr:last-child td { border-bottom: none; }
  .st-tag { display: inline-block; padding: 4px 11px; border-radius: 999px; font-size: 0.73rem; font-weight: 700; }
  .st-baru     { background: #FEF3C7; color: #B45309; }
  .st-ditinjau { background: #CCFBF1; color: #0F766E; }
  .st-selesai  { background: #DCFCE7; color: #15803D; }
  .st-ditolak  { background: #FEE2E2; color: #B91C1C; }
  .btn-tinjau { display: inline-block; padding: 7px 18px; border-radius: 9px; background: #00A896; color: #FFFFFF; text-decoration: none; font-size: 0.8rem; font-weight: 700; box-shadow: 0 3px 10px rgba(0, 168, 150, 0.22); }
  .btn-buka   { display: inline-block; padding: 6px 18px; border-radius: 9px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; text-decoration: none; font-size: 0.8rem; font-weight: 700; }
</style>

<main class="rep-in-wrap">
  <div class="rep-in-head">
    <div>
      <h2 class="rep-in-title">Laporan Masuk</h2>
      <p class="rep-in-sub"><?= (int)$newCount ?> laporan baru menunggu ditinjau.</p>
    </div>
    <div class="rep-filters">
      <button type="button" class="rep-fbtn active" data-st="Semua">Semua</button>
      <button type="button" class="rep-fbtn" data-st="Baru">Baru (<?= (int)$newCount ?>)</button>
      <button type="button" class="rep-fbtn" data-st="Ditinjau">Ditinjau</button>
      <button type="button" class="rep-fbtn" data-st="Selesai">Selesai</button>
      <button type="button" class="rep-fbtn" data-st="Ditolak">Ditolak</button>
    </div>
  </div>

  <div class="rep-in-card">
    <div class="rep-in-scroll">
      <table class="rep-in-tbl" id="repInTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Tanggal</th>
            <th>Pelapor</th>
            <th>Terlapor</th>
            <th>Pesanan</th>
            <th>Kategori</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reports as $r):
            $st = $r['status'];
            $sCls = match ($st) {
              'Ditinjau' => 'st-ditinjau',
              'Selesai'  => 'st-selesai',
              'Ditolak'  => 'st-ditolak',
              default    => 'st-baru',
            };
          ?>
            <tr data-st="<?= htmlspecialchars($st) ?>">
              <td><?= (int)$r['id'] ?></td>
              <td><?= htmlspecialchars($r['date']) ?></td>
              <td><?= htmlspecialchars($r['reporter']) ?></td>
              <td><?= htmlspecialchars($r['reported']) ?></td>
              <td><?= htmlspecialchars($r['order']) ?></td>
              <td><?= htmlspecialchars($r['category']) ?></td>
              <td><span class="st-tag <?= $sCls ?>"><?= htmlspecialchars($st) ?></span></td>
              <td style="text-align:right;">
                <?php if ($st === 'Baru'): ?>
                  <a href="<?= base_url('pengelola/tinjau-laporan.php?id=' . (int)$r['id']) ?>" class="btn-tinjau">Tinjau</a>
                <?php else: ?>
                  <a href="<?= base_url('pengelola/tinjau-laporan.php?id=' . (int)$r['id']) ?>" class="btn-buka">Buka</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
(function(){
  var btns = document.querySelectorAll('.rep-fbtn');
  var rows = document.querySelectorAll('#repInTable tbody tr');
  btns.forEach(function(b){
    b.addEventListener('click', function(){
      btns.forEach(function(x){ x.classList.remove('active'); });
      b.classList.add('active');
      var st = b.getAttribute('data-st');
      rows.forEach(function(tr){
        tr.style.display = (st === 'Semua' || tr.getAttribute('data-st') === st) ? '' : 'none';
      });
    });
  });
})();
</script>
<?php render_bottom('', $active); ?>