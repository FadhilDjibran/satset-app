<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['admin']);
require_once dirname(__DIR__, 2) . '/logika/dompet.php';

$flash = '';
$flashErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'topup') {
  $drvId  = (int)($_POST['driver_id'] ?? 0);
  $amount = (int)preg_replace('/[^0-9]/', '', $_POST['amount'] ?? '0');
  try {
    topupDompet($pg, ['id_driver' => $drvId, 'nominal' => $amount, 'keterangan' => 'Top-up oleh admin']);
    $flash = 'Top-up ' . rp($amount) . ' berhasil.';
  } catch (InvalidArgumentException $e) {
    $flashErr = $e->getMessage();
  } catch (Throwable $e) {
    error_log((string)$e);
    $flashErr = 'Top-up gagal diproses.';
  }
}

$wallets = koneksiDatabase()->query(
  "SELECT p.id_pengguna AS id, p.nama AS name, COALESCE(MAX(k.plat_nomor), '–') AS plate, d.saldo AS balance,
          COALESCE((SELECT SUM(t.nominal) FROM transaksi t WHERE t.id_dompet = d.id_dompet AND t.jenis = 'komisi'
                    AND t.dibuat_pada >= DATE_FORMAT(NOW(), '%Y-%m-01')), 0) AS comm_month
   FROM pengguna p
   JOIN dompet d ON d.id_driver = p.id_pengguna
   LEFT JOIN kendaraan k ON k.id_driver = p.id_pengguna
   WHERE p.peran = 'driver'
   GROUP BY p.id_pengguna, p.nama, d.saldo
   ORDER BY p.nama"
)->fetchAll();
foreach ($wallets as &$w) { $w['id'] = (int)$w['id']; $w['balance'] = (int)$w['balance']; $w['comm_month'] = (int)$w['comm_month']; }
unset($w);
$firstDrv = $wallets[0] ?? ['id' => 0, 'name' => '–', 'plate' => '–', 'balance' => 0, 'comm_month' => 0];
$active = 'dompet';
render_top('Dompet Driver', $active);
?>
<style>
  .adw-wrap { max-width: 1180px; margin: 0 auto; padding: 30px 24px 56px; }
  .adw-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
  .adw-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .adw-sub { margin: 4px 0 0; font-size: 0.84rem; color: #64748B; }
  .adw-search { padding: 9px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.84rem; min-width: 240px; outline: none; }
  .adw-grid { display: grid; grid-template-columns: 1fr 330px; gap: 24px; align-items: start; }
  .adw-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; overflow: hidden; }
  .adw-scroll { width: 100%; overflow-x: auto; }
  .adw-tbl { width: 100%; border-collapse: collapse; min-width: 600px; font-size: 0.84rem; }
  .adw-tbl thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.78rem; padding: 13px 16px; white-space: nowrap; }
  .adw-tbl tbody td { padding: 16px; border-bottom: 1px solid #F1F5F9; color: #1E293B; vertical-align: middle; }
  .adw-tbl tbody tr:last-child td { border-bottom: none; }
  .adw-tbl tbody tr.selected { background: #F0FDFA; }
  .bal-low { color: #DC2626; font-weight: 800; }
  .tag-kurang { display: inline-block; margin-left: 6px; background: #FEE2E2; color: #B91C1C; font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; }
  .btn-topup-row { padding: 7px 16px; border-radius: 9px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-size: 0.8rem; font-weight: 700; cursor: pointer; }
  .btn-topup-row.active { background: #00A896; color: #FFFFFF; }

  .topup-panel { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 16px; padding: 20px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04); }
  .topup-panel h4 { margin: 0 0 3px; font-size: 1rem; font-weight: 800; color: #064E47; }
  .tp-curr { font-size: 0.78rem; color: #64748B; margin-bottom: 14px; }
  .tp-lbl { display: block; font-size: 0.76rem; font-weight: 700; color: #0F172A; margin-bottom: 6px; }
  .tp-input { width: 100%; padding: 10px 12px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.85rem; color: #0F172A; box-sizing: border-box; margin-bottom: 10px; }
  .nominal-chips { display: flex; gap: 8px; margin-bottom: 14px; }
  .nom-btn { flex: 1; padding: 7px 6px; border: none; border-radius: 999px; background: #E6F7F5; color: #0F766E; font-size: 0.75rem; font-weight: 700; cursor: pointer; }
  .nom-btn.active { background: #00A896; color: #FFFFFF; }
  .tp-after-row { display: flex; justify-content: space-between; align-items: center; font-size: 0.82rem; margin: 6px 0 14px; }
  .tp-after-row span { color: #64748B; }
  .tp-after-row b { color: #064E47; font-size: 0.92rem; }
  .btn-confirm-tp { width: 100%; padding: 12px; border: none; border-radius: 11px; background: #00A896; color: #FFFFFF; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 168, 150, 0.24); }
  .flash-ok { background: #DCFCE7; color: #15803D; font-size: 0.82rem; font-weight: 700; padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
  @media (max-width: 920px) { .adw-grid { grid-template-columns: 1fr; } }
  .btn-laporan-row{display:inline-block;margin-left:6px;padding:6px 12px;border:1px solid #00A896;border-radius:9px;color:#0F766E;background:#fff;font-size:.78rem;font-weight:700;text-decoration:none}
  .btn-laporan-row:hover{background:#E6F7F5}
</style>

<main class="adw-wrap">
  <div class="adw-head">
    <div>
      <h2 class="adw-title">Dompet Driver</h2>
      <p class="adw-sub">Top-up saldo bersifat simulasi; semua perubahan tercatat.</p>
    </div>
    <input type="text" id="drvWalletSearch" class="adw-search" placeholder="Cari driver">
  </div>

  <?php if ($flashErr): ?>
    <div class="flash-ok" style="background:#fee4e2;color:#b42318"><?= htmlspecialchars($flashErr) ?></div>
  <?php endif; ?>
  <?php if ($flash): ?><div class="flash-ok"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

  <div class="adw-grid">
    <div class="adw-card">
      <div class="adw-scroll">
        <table class="adw-tbl" id="drvWalletTable">
          <thead>
            <tr>
              <th>Driver</th>
              <th>Plat</th>
              <th>Saldo</th>
              <th>Komisi bulan ini</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($wallets as $idx => $w):
              $isLow = $w['balance'] < 10000;
            ?>
              <tr class="<?= $idx === 0 ? 'selected' : '' ?>" data-name="<?= htmlspecialchars(strtolower($w['name'] . ' ' . $w['plate'])) ?>">
                <td><b><?= htmlspecialchars($w['name']) ?></b></td>
                <td><?= htmlspecialchars($w['plate']) ?></td>
                <td>
                  <?php if ($isLow): ?>
                    <span class="bal-low"><?= rp($w['balance']) ?></span><span class="tag-kurang">Kurang</span>
                  <?php else: ?>
                    <b><?= rp($w['balance']) ?></b>
                  <?php endif; ?>
                </td>
                <td><?= rp($w['comm_month']) ?></td>
                <td style="text-align:right;">
                  <button
                    type="button"
                    class="btn-topup-row <?= $idx === 0 ? 'active' : '' ?>"
                    onclick="selectDriverTopup(this, <?= (int)$w['id'] ?>, '<?= htmlspecialchars(addslashes($w['name'])) ?>', <?= (int)$w['balance'] ?>)"
                  >Top-up</button>
                  <a class="btn-laporan-row" href="<?= base_url('pengelola/laporan-keuangan.php?id_driver=' . (int)$w['id']) ?>">Laporan</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <form method="post" class="topup-panel" id="topupPanelForm">
      <input type="hidden" name="action" value="topup">
      <input type="hidden" name="driver_id" id="tpDriverId" value="<?= (int)$firstDrv['id'] ?>">
      <input type="hidden" id="tpBaseBalance" value="<?= (int)$firstDrv['balance'] ?>">

      <h4 id="tpTitle">Top-up saldo <?= htmlspecialchars($firstDrv['name']) ?></h4>
      <div class="tp-curr" id="tpCurrText">Saldo sekarang <?= rp($firstDrv['balance']) ?></div>

      <label for="tpAmountInput" class="tp-lbl">Jumlah</label>
      <input type="text" id="tpAmountInput" name="amount" class="tp-input" value="Rp 50.000">

      <div class="nominal-chips">
        <button type="button" class="nom-btn" data-nom="20000">Rp 20.000</button>
        <button type="button" class="nom-btn active" data-nom="50000">Rp 50.000</button>
        <button type="button" class="nom-btn" data-nom="100000">Rp 100.000</button>
      </div>

      <label for="tpNoteInput" class="tp-lbl">Keterangan</label>
      <input type="text" id="tpNoteInput" name="note" class="tp-input" value="Top-up tunai di kantor">

      <div class="tp-after-row">
        <span>Saldo sesudah</span>
        <b id="tpAfterVal"><?= rp($firstDrv['balance'] + 50000) ?></b>
      </div>

      <button type="submit" class="btn-confirm-tp">Konfirmasi Top-up</button>
    </form>
  </div>
</main>

<script>
function formatRupiah(n) {
  return 'Rp ' + (Math.max(0, parseInt(n, 10) || 0)).toLocaleString('id-ID');
}
function recalcTopup() {
  var base = parseInt(document.getElementById('tpBaseBalance').value, 10) || 0;
  var raw  = (document.getElementById('tpAmountInput').value || '').replace(/[^0-9]/g, '');
  var add  = parseInt(raw, 10) || 0;
  document.getElementById('tpAfterVal').textContent = formatRupiah(base + add);
}
function selectDriverTopup(btn, id, name, balance) {
  document.querySelectorAll('#drvWalletTable tbody tr').forEach(function(r){ r.classList.remove('selected'); });
  document.querySelectorAll('.btn-topup-row').forEach(function(b){ b.classList.remove('active'); });
  btn.classList.add('active');
  btn.closest('tr').classList.add('selected');

  document.getElementById('tpDriverId').value = id;
  document.getElementById('tpBaseBalance').value = balance;
  document.getElementById('tpTitle').textContent = 'Top-up saldo ' + name;
  document.getElementById('tpCurrText').textContent = 'Saldo sekarang ' + formatRupiah(balance);
  recalcTopup();
}
(function(){
  var amtInp = document.getElementById('tpAmountInput');
  var chips  = document.querySelectorAll('.nom-btn');
  chips.forEach(function(c){
    c.addEventListener('click', function(){
      chips.forEach(function(x){ x.classList.remove('active'); });
      c.classList.add('active');
      amtInp.value = formatRupiah(c.getAttribute('data-nom'));
      recalcTopup();
    });
  });
  if (amtInp) amtInp.addEventListener('input', recalcTopup);

  var sInp = document.getElementById('drvWalletSearch');
  if (sInp) {
    sInp.addEventListener('input', function(){
      var q = sInp.value.toLowerCase().trim();
      document.querySelectorAll('#drvWalletTable tbody tr').forEach(function(tr){
        tr.style.display = (!q || tr.getAttribute('data-name').indexOf(q) !== -1) ? '' : 'none';
      });
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>