<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['driver']);
require_once dirname(__DIR__, 2) . '/logika/pesanan.php';
require_once dirname(__DIR__, 2) . '/logika/perjalanan.php';
$uid = (int)$pg['id_pengguna'];

$id = (int)($_GET['id_pesanan'] ?? 0);
if ($id <= 0) {
    $a = pesananAktif($uid, 'driver');
    if (!$a) { header('Location: ' . base_url('pengemudi/beranda.php')); exit; }
    $id = (int)$a['id'];
}

// Ubah status perjalanan (tombol utama) -> logika/perjalanan.php
$completedMsg = '';
$errorMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'status') {
    try {
        $hasil = ubahStatusPerjalanan($uid, ['id_pesanan' => $id, 'status' => (string)($_POST['status'] ?? '')]);
        if (($hasil['status'] ?? '') === 'selesai') {
            $completedMsg = $hasil['pesan_komisi'] ?? 'Perjalanan selesai! Komisi dipotong dari saldo dompet.';
        }
    } catch (InvalidArgumentException $e) {
        $errorMsg = $e->getMessage();
    } catch (Throwable $e) {
        error_log((string)$e);
        $errorMsg = $e instanceof RuntimeException ? $e->getMessage() : 'Status tidak dapat diubah saat ini.';
    }
}

try {
    $trip = pantauPerjalanan($uid, 'driver', $id);
} catch (Throwable $e) {
    header('Location: ' . base_url('pengemudi/beranda.php')); exit;
}
$status  = $trip['status'];
$aksi    = $trip['aksi_diizinkan'] ?? [];
$det     = $trip['detail_pesanan'] ?? [];
$fare    = (int)($trip['harga_disepakati'] ?? $trip['harga_ajuan']);
$komisi  = (int)($det['nominal_komisi'] ?? 0);
$persen  = rtrim(rtrim((string)($det['persen_komisi'] ?? '0'), '0'), '.');
$bersih  = (int)($det['pendapatan_bersih'] ?? ($fare - $komisi));
$passName = $trip['penumpang']['nama'] ?? 'Penumpang';
$passInit = inisial($passName);
$note    = (string)($trip['catatan'] ?? '');
$alamatT = $trip['tujuan_alamat'] ?: sprintf('%.5f, %.5f', $trip['tujuan_lat'], $trip['tujuan_lng']);
$alamatJ = $trip['jemput_alamat'] ?: sprintf('%.5f, %.5f', $trip['jemput_lat'], $trip['jemput_lng']);
$stageLabel = ['disepakati' => 'Siap berangkat', 'menuju_jemput' => 'Menuju jemput', 'penumpang_naik' => 'Penumpang naik',
               'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan', 'kedaluwarsa' => 'Kedaluwarsa'][$status] ?? $status;
$tombol = ['menuju_jemput' => 'Mulai menuju jemput', 'penumpang_naik' => 'Penumpang sudah naik',
           'berjalan' => 'Mulai perjalanan', 'selesai' => 'Selesaikan Perjalanan'];
$next = null;
foreach ($aksi as $a) { if (isset($tombol[$a])) { $next = $a; break; } }
$seg2 = in_array($status, ['penumpang_naik', 'berjalan', 'selesai'], true);
$seg3 = $status === 'selesai';

$active = 'perjalanan';
render_top('Perjalanan Aktif', $active);
?>
<style>
  .act-trip-split { display: grid; grid-template-columns: 1fr 370px; min-height: calc(100vh - 64px); background: #F4F9F8; }
  .at-map-pane { position: relative; min-height: 540px; }
  #tripLeafletMap { width: 100%; height: 100%; min-height: 540px; z-index: 1; }
  .lf-dest-pill { background: #064E47; color: #fff; font-size: 11px; font-weight: 700; padding: 5px 11px; border-radius: 999px; white-space: nowrap; border: 2px solid #fff; box-shadow: 0 3px 10px rgba(0,0,0,0.22); }
  .lf-pax-pill { background: #00A896; color: #fff; font-size: 11px; font-weight: 700; padding: 5px 11px; border-radius: 999px; white-space: nowrap; border: 2px solid #fff; box-shadow: 0 3px 10px rgba(0,0,0,0.22); }
  .at-side { background: #FFFFFF; border-left: 1px solid #E2ECEA; padding: 22px 20px; display: flex; flex-direction: column; gap: 14px; }
  .at-stage-pill { display: inline-block; align-self: flex-start; background: #CCFBF1; color: #0F766E; font-size: 0.74rem; font-weight: 700; padding: 4px 12px; border-radius: 999px; }
  .at-title { margin: 0; font-size: 1.25rem; font-weight: 800; color: #064E47; }
  .at-sub { margin: -8px 0 2px; font-size: 0.78rem; color: #64748B; }
  .pax-box { border: 1px solid #E2ECEA; border-radius: 14px; padding: 14px; }
  .pax-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
  .pax-left { display: flex; align-items: center; gap: 10px; }
  .pax-av { width: 36px; height: 36px; border-radius: 50%; background: #A7E3DC; color: #064E47; font-size: 0.78rem; font-weight: 800; display: flex; align-items: center; justify-content: center; }
  .pax-name { font-size: 0.9rem; font-weight: 800; color: #0F172A; }
  .pax-meta { font-size: 0.73rem; color: #64748B; }
  .pax-fare { font-size: 0.98rem; font-weight: 800; color: #064E47; white-space: nowrap; }
  .pax-note { margin-top: 10px; background: #EBF7F5; border-radius: 9px; padding: 9px 11px; font-size: 0.75rem; color: #0F172A; line-height: 1.4; }
  .earn-box { border: 1px solid #E2ECEA; border-radius: 14px; padding: 14px; }
  .earn-title { font-size: 0.8rem; font-weight: 800; color: #064E47; margin-bottom: 10px; }
  .earn-row { display: flex; justify-content: space-between; font-size: 0.78rem; margin-bottom: 6px; color: #475569; }
  .earn-row.minus span:last-child { color: #DC2626; font-weight: 600; }
  .earn-total { display: flex; justify-content: space-between; border-top: 1px solid #EEF2F6; padding-top: 8px; margin-top: 6px; font-size: 0.84rem; font-weight: 800; color: #064E47; }
  .stepper-bar { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 4px; }
  .step-seg { height: 3px; border-radius: 999px; background: #E2E8F0; }
  .step-seg.done { background: #00A896; }
  .step-lbls { display: grid; grid-template-columns: repeat(3, 1fr); font-size: 0.68rem; color: #94A3B8; margin-top: 4px; }
  .step-lbls span:nth-child(2) { text-align: center; color: #0F766E; font-weight: 700; }
  .step-lbls span:nth-child(3) { text-align: right; }
  .btn-finish-trip { width: 100%; padding: 13px 14px; border: none; border-radius: 11px; background: #00A896; color: #FFFFFF; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 168, 150, 0.24); text-align: center; text-decoration: none; display: block; }
  .btn-finish-trip:hover { background: #008F80; }
  .lnk-report-issue { display: block; text-align: center; font-size: 0.76rem; color: #64748B; text-decoration: none; margin-top: -4px; }
  .lnk-report-issue:hover { text-decoration: underline; }
  .at-done-banner { background: #DCFCE7; color: #15803D; font-size: 0.78rem; font-weight: 700; padding: 9px 12px; border-radius: 10px; }
  @media (max-width: 920px) { .act-trip-split { grid-template-columns: 1fr; } .at-map-pane, #tripLeafletMap { min-height: 360px; } }
</style>

<main class="act-trip-split">
  <section class="at-map-pane" aria-label="Peta Perjalanan Aktif">
    <div id="tripLeafletMap"></div>
  </section>

  <aside class="at-side">
    <span class="at-stage-pill"><?= htmlspecialchars($stageLabel) ?></span>
    <h2 class="at-title">Antar ke <?= htmlspecialchars($alamatT) ?></h2>
    <p class="at-sub">Jemput di <?= htmlspecialchars($alamatJ) ?></p>

    <?php if ($errorMsg): ?>
      <div class="at-done-banner" style="background:#fee4e2;color:#b42318"><?= htmlspecialchars($errorMsg) ?></div>
    <?php endif; ?>
    <?php if ($completedMsg): ?>
      <div class="at-done-banner"><?= htmlspecialchars($completedMsg) ?></div>
    <?php endif; ?>

    <div class="pax-box">
      <div class="pax-top">
        <div class="pax-left">
          <span class="pax-av"><?= htmlspecialchars($passInit) ?></span>
          <div>
            <div class="pax-name"><?= htmlspecialchars($passName) ?></div>
            <div class="pax-meta">bayar tunai</div>
          </div>
        </div>
        <div class="pax-fare"><?= rp($fare) ?></div>
      </div>
      <?php if ($note !== ''): ?>
        <div class="pax-note"><b>Catatan penumpang:</b> <?= htmlspecialchars($note) ?></div>
      <?php endif; ?>
    </div>

    <div class="earn-box">
      <div class="earn-title">Rincian pendapatan</div>
      <div class="earn-row"><span>Harga sepakat</span><span><?= rp($fare) ?></span></div>
      <div class="earn-row minus"><span>Komisi <?= $persen ?>% (dari saldo)</span><span>− <?= rp($komisi) ?></span></div>
      <div class="earn-total"><span>Diterima</span><span><?= rp($bersih) ?></span></div>
    </div>

    <div>
      <div class="stepper-bar">
        <div class="step-seg done"></div>
        <div class="step-seg <?= $seg2 ? 'done' : '' ?>"></div>
        <div class="step-seg <?= $seg3 ? 'done' : '' ?>"></div>
      </div>
      <div class="step-lbls">
        <span>Menuju jemput</span>
        <span><?= htmlspecialchars($stageLabel) ?></span>
        <span>Selesai</span>
      </div>
    </div>

    <?php if ($status === 'selesai'): ?>
      <a href="<?= base_url('pengemudi/rating.php?id_pesanan=' . $id) ?>" class="btn-finish-trip">Beri Rating Penumpang →</a>
    <?php elseif ($next): ?>
      <form method="post" style="margin:0;">
        <input type="hidden" name="action" value="status">
        <input type="hidden" name="status" value="<?= htmlspecialchars($next) ?>">
        <button type="submit" class="btn-finish-trip"><?= htmlspecialchars($tombol[$next]) ?></button>
      </form>
    <?php else: ?>
      <a href="<?= base_url('pengemudi/beranda.php') ?>" class="btn-finish-trip">Kembali ke beranda</a>
    <?php endif; ?>

    <a href="<?= base_url('pengemudi/laporan.php') ?>" class="lnk-report-issue">Laporkan masalah</a>
  </aside>
</main>

<?php
$cfg = js_config('SATSET_PERJALANAN', [
    'id'     => $id,
    'mapId'  => 'tripLeafletMap',
    'peran'  => 'driver',
    'status' => $status,
    'jemput' => (isset($trip['jemput_lat'], $trip['jemput_lng']))
        ? [(float)$trip['jemput_lat'], (float)$trip['jemput_lng']]
        : null,
    'tujuan' => (isset($trip['tujuan_lat'], $trip['tujuan_lng']))
        ? [(float)$trip['tujuan_lat'], (float)$trip['tujuan_lng']]
        : null,
    'rute'   => $det['rute_geojson'] ?? ($trip['rute_geojson'] ?? null),
]);
render_bottom($cfg . '<script src="' . base_url('statis/skrip/perjalanan.js') . '"></script>', $active);