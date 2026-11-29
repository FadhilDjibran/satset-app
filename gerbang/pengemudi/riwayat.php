<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['driver', 'pengemudi']);

$rows = [
  ['27-11-2026 16:48', 'Rungkut Madya → Tunjungan Plaza', 'Andini Nur • ★ 5', 45000, 'Selesai'],
  ['25-11-2026 07:10', 'UPN Veteran Jatim → Stasiun Gubeng', 'Budi Santoso • ★ 4', 32000, 'Selesai'],
  ['22-11-2026 19:02', 'Galaxy Mall → Bandara Juanda', '–', 50000, 'Kedaluwarsa'],
  ['20-11-2026 12:30', 'ITS Sukolilo → Pakuwon Mall', 'Citra Dewi', 55000, 'Dibatalkan'],
  ['18-11-2026 08:15', 'Rungkut Madya → Kampus UNAIR', 'Dimas Hidayat • ★ 5', 38000, 'Selesai'],
];

$active = 'riwayat';
render_top('Riwayat Orderan', $active);
?>
<style>
  .history-wrap { max-width: 1180px; margin: 0 auto; padding: 32px 24px 48px; }
  .history-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 22px; }
  .history-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .history-sub { margin: 4px 0 0; font-size: 0.85rem; color: #64748B; }
  .filter-pills { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .filter-btn { border: none; background: #E6F7F5; color: #0F766E; font-size: 0.8rem; font-weight: 700; padding: 7px 14px; border-radius: 999px; cursor: pointer; }
  .filter-btn.active { background: #00A896; color: #FFFFFF; }
  .table-card { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; overflow: hidden; }
  .table-scroll { width: 100%; overflow-x: auto; }
  .history-table { width: 100%; border-collapse: collapse; min-width: 720px; font-size: 0.85rem; }
  .history-table thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.8rem; padding: 13px 18px; }
  .history-table tbody td { padding: 15px 18px; border-bottom: 1px solid #F1F5F9; color: #1E293B; }
  .col-price { font-weight: 800; color: #0F172A; }
  .col-net { font-weight: 700; color: #0F766E; }
  .status-badge { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 0.75rem; font-weight: 700; }
  .st-selesai { background: #DCFCE7; color: #15803D; }
  .st-kedaluwarsa { background: #FEF3C7; color: #B45309; }
  .st-dibatalkan { background: #FEE2E2; color: #B91C1C; }
</style>

<main class="history-wrap">
  <div class="history-head">
    <div>
      <h3 class="history-title">Riwayat Orderan</h3>
      <p class="history-sub">Semua orderanmu, terbaru di atas.</p>
    </div>
    <div class="filter-pills">
      <button type="button" class="filter-btn active" data-filter="Semua">Semua</button>
      <button type="button" class="filter-btn" data-filter="Selesai">Selesai</button>
      <button type="button" class="filter-btn" data-filter="Dibatalkan">Dibatalkan</button>
      <button type="button" class="filter-btn" data-filter="Kedaluwarsa">Kedaluwarsa</button>
    </div>
  </div>

  <div class="table-card">
    <div class="table-scroll">
      <table class="history-table" id="historyTable">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>Rute</th>
            <th>Penumpang</th>
            <th>Harga</th>
            <th>Diterima</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $routeParts = explode('→', $r[1], 2);
            $status = $r[4];
            $badgeClass = $status === 'Selesai' ? 'st-selesai' : ($status === 'Kedaluwarsa' ? 'st-kedaluwarsa' : 'st-dibatalkan');
            $netReceived = (int)round($r[3] * 0.8);
          ?>
          <tr data-status="<?= htmlspecialchars($status) ?>">
            <td><?= htmlspecialchars($r[0]) ?></td>
            <td><b><?= htmlspecialchars(trim($routeParts[0])) ?></b> → <?= htmlspecialchars(trim($routeParts[1] ?? '')) ?></td>
            <td><?= htmlspecialchars($r[2]) ?></td>
            <td class="col-price"><?= rp($r[3]) ?></td>
            <td class="col-net"><?= $status === 'Selesai' ? rp($netReceived) : '–' ?></td>
            <td><span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars($status) ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
(function(){
  var buttons = document.querySelectorAll('.filter-btn'), rows = document.querySelectorAll('#historyTable tbody tr[data-status]');
  buttons.forEach(function(btn){
    btn.addEventListener('click', function(){
      var filter = btn.getAttribute('data-filter');
      buttons.forEach(function(b){ b.classList.remove('active'); });
      btn.classList.add('active');
      rows.forEach(function(tr){ tr.style.display = (filter === 'Semua' || tr.getAttribute('data-status') === filter) ? '' : 'none'; });
    });
  });
})();
</script>
<?php render_bottom('', $active); ?>