<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

if (empty($_SESSION['order'])) {
    header('Location: ' . base_url('penumpang/pesan.php')); exit;
}
if (empty($_SESSION['accepted'])) {
    header('Location: ' . base_url('penumpang/tawaran.php')); exit;
}

$o   = $_SESSION['order'];
$acc = $_SESSION['accepted'];

// Status perjalanan: 'pickup' (Menuju jemput), 'riding' (Berjalan), 'done' (Selesai)
$stage = $_SESSION['trip_stage'] ?? 'pickup';
if (isset($_GET['stage']) && in_array($_GET['stage'], ['pickup', 'riding', 'done'], true)) {
    $_SESSION['trip_stage'] = $_GET['stage'];
    header('Location: ' . base_url('penumpang/perjalanan.php')); exit;
}

// Simpan catatan untuk driver (maks. 150 karakter)
$noteSaved = false;
$noteError = '';
$note = $_SESSION['driver_note'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_note') {
    $inputNote = trim($_POST['note'] ?? '');
    if (mb_strlen($inputNote) > 150) {
        $noteError = 'Catatan maksimal 150 karakter.';
    } else {
        $_SESSION['driver_note'] = $inputNote;
        $note = $inputNote;
        $noteSaved = true;
    }
}

// Pecah info kendaraan & plat bila digabung format "Kendaraan · Plat"
$vehParts = explode('·', $acc['veh'] ?? '');
$vehName  = trim($vehParts[0] ?? ($acc['veh'] ?? 'Kendaraan'));
$vehPlate = trim($vehParts[1] ?? '');
$initials = strtoupper(substr($acc['name'], 0, 1)) . strtoupper(substr(strstr($acc['name'], ' ') ?: ' X', 1, 1));

$active = 'perjalanan';
render_top('Lacak Perjalanan', $active);
?>
<style>
  .track-layout { display: flex; min-height: calc(100vh - 64px); background: #fff; }
  .track-sidebar { width: 420px; max-width: 100%; padding: 24px 28px; background: #fff; border-right: 1px solid #E6ECEB; display: flex; flex-direction: column; gap: 18px; z-index: 2; }
  .track-heading { margin: 0; font-size: 1.55rem; font-weight: 800; color: #0F172A; line-height: 1.2; }
  .track-sub { margin: 4px 0 0; font-size: 0.85rem; color: #64748B; }
  .stepper { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
  .step-item { text-decoration: none; color: #94A3B8; font-size: 0.78rem; font-weight: 600; display: flex; flex-direction: column; gap: 6px; }
  .step-bar { height: 4px; border-radius: 999px; background: #E2E8F0; transition: background 0.2s ease; }
  .step-item.done .step-bar, .step-item.active .step-bar { background: #00A896; }
  .step-item.active { color: #008F80; }
  .info-box { border: 1px solid #E2E8F0; border-radius: 14px; padding: 14px 16px; background: #fff; }
  .driver-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-bottom: 12px; border-bottom: 1px solid #F1F5F9; }
  .driver-meta { display: flex; align-items: center; gap: 12px; min-width: 0; }
  .driver-avatar { width: 40px; height: 40px; border-radius: 50%; background: #CCFBF1; color: #0F766E; font-weight: 700; font-size: 0.85rem; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .driver-name { font-weight: 700; font-size: 0.95rem; color: #0F172A; }
  .driver-sub { font-size: 0.78rem; color: #64748B; margin-top: 2px; }
  .plate-pill { background: #064E47; color: #fff; font-size: 0.75rem; font-weight: 700; padding: 5px 10px; border-radius: 6px; white-space: nowrap; }
  .price-row { display: flex; align-items: baseline; justify-content: space-between; padding-top: 12px; }
  .price-label { font-size: 0.82rem; color: #64748B; }
  .price-val { font-size: 1.05rem; font-weight: 800; color: #065F56; }
  .route-step { display: flex; align-items: flex-start; gap: 12px; }
  .route-step + .route-step { margin-top: 12px; }
  .dot-pickup { width: 10px; height: 10px; border-radius: 50%; background: #00A896; margin-top: 5px; flex-shrink: 0; }
  .dot-dest { width: 10px; height: 10px; border-radius: 2px; background: #064E47; margin-top: 5px; flex-shrink: 0; }
  .route-lbl { font-size: 0.75rem; color: #64748B; }
  .route-addr { font-size: 0.9rem; font-weight: 700; color: #0F172A; margin-top: 2px; }
  .note-head { display: flex; justify-content: space-between; align-items: center; font-size: 0.8rem; margin-bottom: 6px; }
  .note-head label { font-weight: 700; color: #0F172A; }
  .note-head span { color: #64748B; }
  .note-input { width: 100%; padding: 10px 12px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.85rem; color: #0F172A; box-sizing: border-box; }
  .note-input:focus { outline: none; border-color: #00A896; }
  .action-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: auto; }
  .btn-outline-teal { padding: 11px 14px; border-radius: 10px; border: 1.5px solid #00A896; background: #fff; color: #008F80; font-weight: 700; font-size: 0.88rem; cursor: pointer; text-align: center; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; }
  .btn-solid-teal { padding: 11px 14px; border-radius: 10px; border: none; background: #064E47; color: #fff; font-weight: 700; font-size: 0.88rem; cursor: pointer; text-align: center; text-decoration: none; }
  .btn-rating-go { padding: 12px 14px; border-radius: 10px; border: none; background: #00A896; color: #fff; font-weight: 700; font-size: 0.9rem; text-align: center; text-decoration: none; display: block; }
  .msg-ok { font-size: 0.78rem; color: #0F766E; margin-top: 6px; }
  .msg-err { font-size: 0.78rem; color: #DC2626; margin-top: 6px; }
  .track-map-wrap { flex: 1; position: relative; min-height: 420px; }
  .track-map-wrap #map { width: 100%; height: 100%; min-height: 420px; }
  @media (max-width: 820px) { .track-layout { flex-direction: column; } .track-sidebar { width: 100%; border-right: none; border-bottom: 1px solid #E6ECEB; } }
</style>

<main class="track-layout">
  <aside class="track-sidebar">
    <div>
      <?php if ($stage === 'pickup'): ?>
        <h2 class="track-heading">Driver menuju kamu</h2>
        <p class="track-sub">Tiba dalam ± <?= htmlspecialchars($acc['eta']) ?> · 0,8 km</p>
      <?php elseif ($stage === 'riding'): ?>
        <h2 class="track-heading">Sedang dalam perjalanan</h2>
        <p class="track-sub">Menuju <?= htmlspecialchars($o['dest']) ?></p>
      <?php else: ?>
        <h2 class="track-heading">Perjalanan selesai</h2>
        <p class="track-sub">Terima kasih telah menggunakan SATSET</p>
      <?php endif; ?>
    </div>

    <div class="stepper">
      <a class="step-item <?= $stage === 'pickup' ? 'active' : 'done' ?>" href="<?= base_url('penumpang/perjalanan.php?stage=pickup') ?>">
        <span>Menuju jemput</span>
        <i class="step-bar"></i>
      </a>
      <a class="step-item <?= $stage === 'riding' ? 'active' : ($stage === 'done' ? 'done' : '') ?>" href="<?= base_url('penumpang/perjalanan.php?stage=riding') ?>">
        <span>Berjalan</span>
        <i class="step-bar"></i>
      </a>
      <a class="step-item <?= $stage === 'done' ? 'active' : '' ?>" href="<?= base_url('penumpang/perjalanan.php?stage=done') ?>">
        <span>Selesai</span>
        <i class="step-bar"></i>
      </a>
    </div>

    <div class="info-box">
      <div class="driver-row">
        <div class="driver-meta">
          <span class="driver-avatar"><?= htmlspecialchars($initials) ?></span>
          <div>
            <div class="driver-name"><?= htmlspecialchars($acc['name']) ?></div>
            <div class="driver-sub">★ <?= htmlspecialchars($acc['rate']) ?> · <?= htmlspecialchars($vehName) ?></div>
          </div>
        </div>
        <?php if ($vehPlate !== ''): ?>
          <span class="plate-pill"><?= htmlspecialchars($vehPlate) ?></span>
        <?php endif; ?>
      </div>
      <div class="price-row">
        <span class="price-label">Harga sepakat</span>
        <span class="price-val"><?= rp($acc['price']) ?></span>
      </div>
    </div>

    <div class="info-box">
      <div class="route-step">
        <i class="dot-pickup"></i>
        <div>
          <div class="route-lbl">Titik jemput</div>
          <div class="route-addr"><?= htmlspecialchars($o['pickup']) ?></div>
        </div>
      </div>
      <div class="route-step">
        <i class="dot-dest"></i>
        <div>
          <div class="route-lbl">Tujuan</div>
          <div class="route-addr"><?= htmlspecialchars($o['dest']) ?></div>
        </div>
      </div>
    </div>

    <?php if ($stage === 'done'): ?>
      <a href="<?= base_url('penumpang/rating.php') ?>" class="btn-rating-go">Beri Rating Driver →</a>
    <?php endif; ?>

    <form method="post" id="noteForm" style="display:flex;flex-direction:column;gap:14px;flex:1;">
      <input type="hidden" name="action" value="save_note">
      <div>
        <div class="note-head">
          <label for="driverNote">Catatan untuk driver</label>
          <span id="noteCounter">(<?= mb_strlen($note) ?>/150)</span>
        </div>
        <input
          type="text"
          id="driverNote"
          name="note"
          class="note-input"
          maxlength="150"
          placeholder="Tunggu di depan gerbang utama, jaket biru."
          value="<?= htmlspecialchars($note) ?>"
        >
        <?php if ($noteError): ?>
          <div class="msg-err"><?= htmlspecialchars($noteError) ?></div>
        <?php elseif ($noteSaved): ?>
          <div class="msg-ok">Catatan tersimpan.</div>
        <?php endif; ?>
      </div>

      <div class="action-pair">
        <a href="<?= base_url('penumpang/laporan.php') ?>" class="btn-outline-teal">Laporkan</a>
        <button type="submit" class="btn-solid-teal">Simpan catatan</button>
      </div>
    </form>
  </aside>

  <div class="track-map-wrap">
    <div
      id="map"
      data-mode="tracking"
      data-stage="<?= htmlspecialchars($stage) ?>"
      data-driver="<?= htmlspecialchars($acc['name']) ?>"
      data-eta="<?= htmlspecialchars($acc['eta']) ?>"
      data-pickup="<?= htmlspecialchars($o['pickup']) ?>"
      data-dest="<?= htmlspecialchars($o['dest']) ?>"
    ></div>
  </div>
</main>

<script>
(function(){
  var inp = document.getElementById('driverNote');
  var cnt = document.getElementById('noteCounter');
  if (inp && cnt) {
    inp.addEventListener('input', function(){
      cnt.textContent = '(' + inp.value.length + '/150)';
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>