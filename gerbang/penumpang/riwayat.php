<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

// DEMO: ganti dengan query database
// Format: [Tanggal, Rute, Driver, Harga, Status]
$rows = [
  ['27-11-2026 16:48', 'Rungkut Madya → Tunjungan Plaza', 'Budi Santoso • ★ 5', 45000, 'Selesai'],
  ['25-11-2026 07:10', 'UPN Veteran Jatim → Stasiun Gubeng', 'Rina Amelia • ★ 4', 32000, 'Selesai'],
  ['22-11-2026 19:02', 'Galaxy Mall → Bandara Juanda', '–', 50000, 'Kedaluwarsa'],
  ['20-11-2026 12:30', 'ITS Sukolilo → Pakuwon Mall', 'Dimas Hidayat', 55000, 'Dibatalkan'],
  ['18-11-2026 08:15', 'Rungkut Madya → Kampus UNAIR', 'Budi Santoso • ★ 5', 38000, 'Selesai'],
];

$active = 'riwayat';
render_top('Riwayat', $active);
?>
<style>
  .history-wrap { max-width: 1180px; margin: 0 auto; padding: 32px 24px 48px; }
  .history-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 22px; }
  .history-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; line-height: 1.2; }
  .history-sub { margin: 4px 0 0; font-size: 0.85rem; color: #64748B; }
  .filter-pills { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .filter-btn { border: none; background: #E6F7F5; color: #0F766E; font-size: 0.8rem; font-weight: 700; padding: 7px 14px; border-radius: 999px; cursor: pointer; transition: all 0.15s ease; }
  .filter-btn:hover { background: #CCFBF1; }
  .filter-btn.active { background: #00A896; color: #FFFFFF; }
  .table-card { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03); }
  .table-scroll { width: 100%; overflow-x: auto; }
  .history-table { width: 100%; border-collapse: collapse; min-width: 720px; font-size: 0.85rem; }
  .history-table thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.8rem; padding: 13px 18px; white-space: nowrap; }
  .history-table tbody td { padding: 15px 18px; border-bottom: 1px solid #F1F5F9; color: #1E293B; vertical-align: middle; }
  .history-table tbody tr:last-child td { border-bottom: none; }
  .history-table tbody tr:hover { background: #F8FAFC; }
  .col-date { color: #334155; white-space: nowrap; }
  .col-route b { font-weight: 700; color: #0F172A; }
  .col-price { font-weight: 800; color: #0F172A; white-space: nowrap; }
  .status-badge { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 0.75rem; font-weight: 700; white-space: nowrap; }
  .st-selesai { background: #DCFCE7; color: #15803D; }
  .st-kedaluwarsa { background: #FEF3C7; color: #B45309; }
  .st-dibatalkan { background: #FEE2E2; color: #B91C1C; }
  .empty-row td { text-align: center; padding: 28px 18px; color: #64748B; }
</style>

<main class="history-wrap">
  <div class="history-head">
    <div>
      <h3 class="history-title">Riwayat Perjalanan</h3>
      <p class="history-sub">Semua perjalananmu, terbaru di atas.</p>
    </div>

    <div class="filter-pills" role="group" aria-label="Filter status riwayat">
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
            <th>Driver</th>
            <th>Harga</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $routeParts = explode('→', $r[1], 2);
            $origin = trim($routeParts[0] ?? $r[1]);
            $dest   = trim($routeParts[1] ?? '');
            $status = $r[4];
            $badgeClass = $status === 'Selesai' ? 'st-selesai' : ($status === 'Kedaluwarsa' ? 'st-kedaluwarsa' : 'st-dibatalkan');
          ?>
          <tr data-status="<?= htmlspecialchars($status) ?>">
            <td class="col-date"><?= htmlspecialchars($r[0]) ?></td>
            <td class="col-route">
              <b><?= htmlspecialchars($origin) ?></b><?php if ($dest !== ''): ?> → <?= htmlspecialchars($dest) ?><?php endif; ?>
            </td>
            <td><?= htmlspecialchars($r[2]) ?></td>
            <td class="col-price"><?= rp($r[3]) ?></td>
            <td><span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars($status) ?></span></td>
          </tr>
          <?php endforeach; ?>
          <tr class="empty-row" id="emptyFilterRow" style="display:none;">
            <td colspan="5">Tidak ada riwayat dengan status ini.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
(function(){
  var buttons = document.querySelectorAll('.filter-btn');
  var rows = document.querySelectorAll('#historyTable tbody tr[data-status]');
  var emptyRow = document.getElementById('emptyFilterRow');

  buttons.forEach(function(btn){
    btn.addEventListener('click', function(){
      var filter = btn.getAttribute('data-filter');
      buttons.forEach(function(b){ b.classList.remove('active'); });
      btn.classList.add('active');

      var visibleCount = 0;
      rows.forEach(function(tr){
        var match = (filter === 'Semua' || tr.getAttribute('data-status') === filter);
        tr.style.display = match ? '' : 'none';
        if (match) visibleCount++;
      });

      if (emptyRow) {
        emptyRow.style.display = visibleCount === 0 ? '' : 'none';
      }
    });
  });
})();
</script>
<?php render_bottom('', $active); ?>