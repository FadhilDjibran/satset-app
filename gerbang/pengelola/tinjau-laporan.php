<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['admin', 'pengelola']);

$reportId = (int)($_GET['id'] ?? 12);

// DEMO: detail laporan #12 sesuai gambar
$detail = $_SESSION['report_detail_' .$reportId] ?? [
  'id'             => $reportId,
  'category'       => 'Menunggu terlalu lama',
  'status'         => 'Ditinjau',
  'reporter_name'  => 'Dewi Lestari',
  'reporter_role'  => 'Penumpang',
  'reported_name'  => 'Budi Santoso',
  'reported_role'  => 'Driver',
  'prev_reports'   => 2,
  'order_code'     => '#45',
  'route'          => 'Rungkut Madya → Tunjungan Plaza',
  'price'          => 45000,
  'order_time'     => '27-11-2026 16:48',
  'description'    => 'Driver datang 25 menit setelah kesepakatan tanpa kabar. Posisi di peta tidak bergerak selama 15 menit.',
  'sanction'       => 'Penangguhan sementara',
  'valid_until'    => '04-12-2026',
  'decision_note'  => 'Keterlambatan berulang tanpa pemberitahuan.',
];

$msg = '';$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {$newStatus = $_POST['status'] ?? $detail['status'];
  $sanction  =$_POST['sanction'] ?? 'Tidak ada sanksi';
  $until     = trim($_POST['valid_until'] ?? '');
  $reason    = trim($_POST['decision_note'] ?? '');

  if ($reason === '') {$err = 'Alasan keputusan wajib diisi.';
  } else {
    $detail['status']        =$newStatus;
    $detail['sanction']      =$sanction;
    $detail['valid_until']   =$until;
    $detail['decision_note'] =$reason;
    $_SESSION['report_detail_' . $reportId] =$detail;

    if (!empty($_SESSION['admin_reports'])) {
      foreach ($_SESSION['admin_reports'] as &$r) {
        if ((int)$r['id'] ===$reportId) {
          $r['status'] =$newStatus;
          break;
        }
      }
      unset($r);
    }
    $msg = 'Keputusan laporan #' . $reportId . ' berhasil disimpan.';
  }
}

$repInit = strtoupper(substr($detail['reporter_name'], 0, 1)) . strtoupper(substr(strstr($detail['reporter_name'], ' ') ?: ' L', 1, 1));$tgtInit = strtoupper(substr($detail['reported_name'], 0, 1)) . strtoupper(substr(strstr($detail['reported_name'], ' ') ?: ' S', 1, 1));

$active = 'laporan';
render_top('Tinjau Laporan #' . $reportId,$active);
?>
<style>
  .rev-wrap { max-width: 1180px; margin: 0 auto; padding: 26px 24px 56px; }
  .rev-grid { display: grid; grid-template-columns: 1fr 340px; gap: 26px; align-items: start; }
  .breadcrumb { font-size: 0.78rem; color: #64748B; margin-bottom: 4px; }
  .breadcrumb a { color: #64748B; text-decoration: none; }
  .breadcrumb a:hover { text-decoration: underline; }
  .rev-title-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
  .rev-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .rev-status-badge { background: #CCFBF1; color: #0F766E; font-size: 0.75rem; font-weight: 700; padding: 4px 12px; border-radius: 999px; }
  .party-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px; }
  .party-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; padding: 14px 16px; }
  .party-lbl { font-size: 0.74rem; color: #64748B; margin-bottom: 10px; }
  .party-body { display: flex; align-items: center; gap: 12px; }
  .party-av { width: 38px; height: 38px; border-radius: 50%; background: #A7E3DC; color: #064E47; font-size: 0.82rem; font-weight: 800; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .party-name { font-size: 0.92rem; font-weight: 800; color: #0F172A; }
  .party-sub  { font-size: 0.74rem; color: #64748B; margin-top: 2px; }
  .evidence-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; padding: 18px 20px; }
  .ev-meta-lbl { font-size: 0.75rem; color: #64748B; }
  .ev-route { font-size: 0.92rem; font-weight: 800; color: #064E47; margin: 3px 0 14px; }
  .ev-sec-lbl { font-size: 0.75rem; color: #64748B; margin-bottom: 5px; }
  .ev-desc { font-size: 0.85rem; color: #1E293B; line-height: 1.5; margin: 0 0 16px; }
  .ev-photos { display: flex; gap: 12px; flex-wrap: wrap; }
  .ev-photo-slot { width: 128px; height: 84px; border-radius: 12px; background: #E6F2F0; }

  .decision-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 16px; padding: 20px; }
  .decision-card h4 { margin: 0 0 14px; font-size: 1rem; font-weight: 800; color: #064E47; }
  .dec-lbl { display: block; font-size: 0.76rem; font-weight: 700; color: #0F172A; margin-bottom: 7px; }
  .st-pills { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
  .st-radio { display: none; }
  .st-chip { padding: 6px 12px; border-radius: 999px; background: #E6F7F5; color: #0F766E; font-size: 0.75rem; font-weight: 700; cursor: pointer; }
  .st-radio:checked + .st-chip { background: #00A896; color: #FFFFFF; }
  .dec-input, .dec-select, .dec-textarea { width: 100%; padding: 10px 12px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.83rem; color: #0F172A; background: #FFFFFF; box-sizing: border-box; margin-bottom: 13px; font-family: inherit; }
  .dec-textarea { min-height: 76px; resize: vertical; }
  .btn-save-dec { width: 100%; padding: 12px; border: none; border-radius: 11px; background: #00A896; color: #FFFFFF; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 168, 150, 0.24); }
  .dec-hint { margin: 10px 0 0; font-size: 0.73rem; color: #64748B; }
  .alert-ok { background: #DCFCE7; color: #15803D; font-size: 0.78rem; font-weight: 700; padding: 9px 12px; border-radius: 9px; margin-bottom: 12px; }
  .alert-err { background: #FEE2E2; color: #B91C1C; font-size: 0.78rem; font-weight: 700; padding: 9px 12px; border-radius: 9px; margin-bottom: 12px; }
  @media (max-width: 900px) {
    .rev-grid { grid-template-columns: 1fr; }
    .party-grid { grid-template-columns: 1fr; }
  }
</style>

<main class="rev-wrap">
  <div class="rev-grid">
    <div>
      <div class="breadcrumb"><a href="<?= base_url('pengelola/laporan.php') ?>">Laporan</a> › #<?= (int)$detail['id'] ?></div>
      <div class="rev-title-row">
        <h2 class="rev-title"><?= htmlspecialchars($detail['category']) ?></h2>
        <span class="rev-status-badge"><?= htmlspecialchars($detail['status']) ?></span>
      </div>

      <div class="party-grid">
        <div class="party-card">
          <div class="party-lbl">Pelapor (<?= htmlspecialchars($detail['reporter_role']) ?>)</div>
          <div class="party-body">
            <span class="party-av"><?= htmlspecialchars($repInit) ?></span>
            <div class="party-name"><?= htmlspecialchars($detail['reporter_name']) ?></div>
          </div>
        </div>
        <div class="party-card">
          <div class="party-lbl">Terlapor (<?= htmlspecialchars($detail['reported_role']) ?>)</div>
          <div class="party-body">
            <span class="party-av"><?= htmlspecialchars($tgtInit) ?></span>
            <div>
              <div class="party-name"><?= htmlspecialchars($detail['reported_name']) ?></div>
              <div class="party-sub"><?= (int)$detail['prev_reports'] ?> laporan sebelumnya</div>
            </div>
          </div>
        </div>
      </div>

      <div class="evidence-card">
        <div class="ev-meta-lbl">Pesanan <?= htmlspecialchars($detail['order_code']) ?></div>
        <div class="ev-route">
          <?= htmlspecialchars($detail['route']) ?> • <?= rp($detail['price']) ?> • <?= htmlspecialchars($detail['order_time']) ?>
        </div>

        <div class="ev-sec-lbl">Deskripsi</div>
        <p class="ev-desc"><?= htmlspecialchars($detail['description']) ?></p>

        <div class="ev-sec-lbl">Foto bukti</div>
        <div class="ev-photos">
          <div class="ev-photo-slot"></div>
          <div class="ev-photo-slot"></div>
        </div>
      </div>
    </div>

    <form method="post" class="decision-card">
      <h4>Keputusan</h4>
      <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
      <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

      <span class="dec-lbl">Ubah status</span>
      <div class="st-pills">
        <?php foreach (['Baru', 'Ditinjau', 'Selesai', 'Ditolak'] as $idx =>$stOpt): ?>
          <input type="radio" name="status" id="dst_<?= $idx ?>" class="st-radio" value="<?= $stOpt ?>" <?= $detail['status'] ===$stOpt ? 'checked' : '' ?>>
          <label for="dst_<?= $idx ?>" class="st-chip"><?= $stOpt ?></label>
        <?php endforeach; ?>
      </div>

      <label for="sanctionSel" class="dec-lbl">Sanksi untuk terlapor</label>
      <select id="sanctionSel" name="sanction" class="dec-select">
        <?php foreach (['Tidak ada sanksi', 'Peringatan tertulis', 'Penangguhan sementara', 'Nonaktifkan akun'] as $sOpt): ?>
          <option value="<?= $sOpt ?>" <?= $detail['sanction'] === $sOpt ? 'selected' : '' ?>><?= $sOpt ?></option>
        <?php endforeach; ?>
      </select>

      <label for="validUntil" class="dec-lbl">Berlaku sampai</label>
      <input type="text" id="validUntil" name="valid_until" class="dec-input" value="<?= htmlspecialchars($detail['valid_until']) ?>">

      <label for="decReason" class="dec-lbl">Alasan (wajib)</label>
      <textarea id="decReason" name="decision_note" class="dec-textarea" required><?= htmlspecialchars($detail['decision_note']) ?></textarea>

      <button type="submit" class="btn-save-dec">Simpan Keputusan</button>
      <p class="dec-hint">Sanksi hanya dapat diberikan setelah status Ditinjau.</p>
    </form>
  </div>
</main>
<?php render_bottom('', $active); ?>