<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['penumpang']);
require_once dirname(__DIR__, 2) . '/logika/pesanan.php';
$uid = (int)$pg['id_pengguna'];

$id = (int)($_GET['id_pesanan'] ?? 0);
if ($id <= 0) {
    $a = pesananAktif($uid, 'penumpang');
    if (!$a) { header('Location: ' . base_url('penumpang/beranda.php')); exit; }
    $id = (int)$a['id'];
}
try {
    $o = ambilDetailPesananPenumpang($uid, $id);
} catch (Throwable $e) {
    header('Location: ' . base_url('penumpang/beranda.php')); exit;
}
if ($o['status'] === 'mencari_driver') {
    header('Location: ' . base_url('penumpang/tawaran.php?id_pesanan=' . $id)); exit;
}

$noteSaved = false;
$noteError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['action'] ?? '';
    if ($aksi === 'save_note') {
        $catatan = trim($_POST['note'] ?? '');
        try {
            $o = simpanCatatanPesananPenumpang($uid, $id, ['catatan' => $catatan === '' ? null : $catatan]);
            $noteSaved = true;
        } catch (InvalidArgumentException $e) {
            $noteError = $e->getMessage();
        } catch (Throwable $e) {
            error_log((string)$e);
            $noteError = 'Catatan tidak dapat disimpan pada status pesanan ini.';
        }
    } elseif ($aksi === 'cancel') {
        try { batalkanPesananPenumpang($uid, $id); } catch (Throwable $e) { error_log((string)$e); }
        header('Location: ' . base_url('penumpang/beranda.php?batal=1')); exit;
    }
}

$status = $o['status'];
$stage  = match (true) {
    in_array($status, ['disepakati', 'menuju_jemput'], true)  => 'pickup',
    in_array($status, ['penumpang_naik', 'berjalan'], true)   => 'riding',
    $status === 'selesai'                                     => 'done',
    default                                                   => 'cancel',
};
$bisaBatal = in_array($status, ['disepakati', 'menuju_jemput'], true);
$note      = (string)($o['catatan'] ?? '');
$driver    = $o['driver'] ?? [];
$kend      = $o['kendaraan'] ?? [];
$drvName   = $driver['nama'] ?? 'Driver';
$initials  = inisial($drvName);
$vehName   = trim(($kend['merek'] ?? '') . ' ' . ($kend['model'] ?? ''));
$vehPlate  = $kend['plat_nomor'] ?? '';
$price     = $o['harga_disepakati'] ?? $o['harga_ajuan'];
$alamatJ   = $o['jemput_alamat'] ?: sprintf('%.5f, %.5f', $o['jemput_lat'], $o['jemput_lng']);
$alamatT   = $o['tujuan_alamat'] ?: sprintf('%.5f, %.5f', $o['tujuan_lat'], $o['tujuan_lng']);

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
        <h2 class="track-heading" id="trackHead">Driver menuju kamu</h2>
        <p class="track-sub" id="trackSub"><?= $status === 'disepakati' ? 'Driver bersiap menuju titik jemputmu' : 'Driver sedang menuju titik jemput' ?></p>
      <?php elseif ($stage === 'riding'): ?>
        <h2 class="track-heading" id="trackHead">Sedang dalam perjalanan</h2>
        <p class="track-sub" id="trackSub">Menuju <?= htmlspecialchars($alamatT) ?></p>
      <?php elseif ($stage === 'done'): ?>
        <h2 class="track-heading" id="trackHead">Perjalanan selesai</h2>
        <p class="track-sub">Terima kasih telah menggunakan SATSET</p>
      <?php else: ?>
        <h2 class="track-heading" id="trackHead"><?= $status === 'kedaluwarsa' ? 'Pesanan kedaluwarsa' : 'Pesanan dibatalkan' ?></h2>
        <p class="track-sub"><a href="<?= base_url('penumpang/beranda.php') ?>">Buat pesanan baru</a></p>
      <?php endif; ?>
    </div>

    <div class="stepper">
      <span class="step-item <?= $stage === 'pickup' ? 'active' : 'done' ?>">
        <span>Menuju jemput</span>
        <i class="step-bar"></i>
      </span>
      <span class="step-item <?= $stage === 'riding' ? 'active' : ($stage === 'done' ? 'done' : '') ?>">
        <span>Berjalan</span>
        <i class="step-bar"></i>
      </span>
      <span class="step-item <?= $stage === 'done' ? 'active' : '' ?>">
        <span>Selesai</span>
        <i class="step-bar"></i>
      </span>
    </div>

    <div class="info-box">
      <div class="driver-row">
        <div class="driver-meta">
          <span class="driver-avatar"><?= htmlspecialchars($initials) ?></span>
          <div>
            <div class="driver-name"><?= htmlspecialchars($drvName) ?></div>
            <div class="driver-sub"><?= htmlspecialchars(trim($vehName . (!empty($kend['warna']) ? ' · ' . $kend['warna'] : ''))) ?></div>
          </div>
        </div>
        <?php if ($vehPlate !== ''): ?>
          <span class="plate-pill"><?= htmlspecialchars($vehPlate) ?></span>
        <?php endif; ?>
      </div>
      <div class="price-row">
        <span class="price-label">Harga sepakat</span>
        <span class="price-val"><?= rp($price) ?></span>
      </div>
    </div>

    <div class="info-box">
      <div class="route-step">
        <i class="dot-pickup"></i>
        <div>
          <div class="route-lbl">Titik jemput</div>
          <div class="route-addr"><?= htmlspecialchars($alamatJ) ?></div>
        </div>
      </div>
      <div class="route-step">
        <i class="dot-dest"></i>
        <div>
          <div class="route-lbl">Tujuan</div>
          <div class="route-addr"><?= htmlspecialchars($alamatT) ?></div>
        </div>
      </div>
    </div>

    <?php if ($stage === 'done' && empty($o['sudah_memberi_rating'])): ?>
      <a href="<?= base_url('penumpang/rating.php?id_pesanan=' . $id) ?>" class="btn-rating-go">Beri Rating Driver →</a>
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
    <?php if ($bisaBatal): ?>
    <form method="post" onsubmit="return confirm('Batalkan pesanan ini?')" style="margin:0">
      <input type="hidden" name="action" value="cancel">
      <button type="submit" class="btn-outline-teal" style="width:100%;border-color:#b42318;color:#b42318">Batalkan pesanan</button>
    </form>
    <?php endif; ?>
  </aside>

  <div class="track-map-wrap">
    <div id="map" data-mode="tracking"></div>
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
<?php
$cfg = js_config('SATSET_TRIP', [
    'peran' => 'penumpang', 'id' => $id, 'status' => $status,
    'jemput' => [(float)$o['jemput_lat'], (float)$o['jemput_lng']],
    'tujuan' => [(float)$o['tujuan_lat'], (float)$o['tujuan_lng']],
    'rute' => $o['detail_pesanan']['rute_geojson'] ?? null,
]);
render_bottom($cfg . '<script src="' . base_url('statis/skrip/posisi.js') . '"></script>', $active); ?>