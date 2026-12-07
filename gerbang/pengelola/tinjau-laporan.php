<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['admin', 'pengelola']);
require_once dirname(__DIR__, 2) . '/logika/laporan.php';

$reportId = (int)($_GET['id'] ?? 0);
$msg = '';
$err = '';
$statusMulai = null;

// Simpan keputusan: status, sanksi ke tabel sanksi (BR-28, BR-29), alasan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reportId > 0) {
  try {
    putuskanLaporan($reportId, (int)$pg['id_pengguna'], [
      'status'         => $_POST['status'] ?? '',
      'sanksi'         => $_POST['sanction'] ?? 'tidak_ada',
      'berlaku_sampai' => trim($_POST['valid_until'] ?? ''),
      'alasan'         => $_POST['decision_note'] ?? '',
    ]);
    $msg = 'Keputusan laporan #' . $reportId . ' berhasil disimpan.';
  } catch (InvalidArgumentException | KonflikLaporan $e) {
    $err = $e->getMessage();
  } catch (LaporanTidakDitemukan $e) {
    $err = $e->getMessage();
  } catch (Throwable $e) {
    error_log((string)$e);
    $err = 'Keputusan belum dapat disimpan.';
  }
}

try {
  $lap = ambilDetailLaporanAdmin($reportId);
} catch (Throwable $e) {
  header('Location: ' . base_url('pengelola/laporan.php')); exit;
}

$peranLabel = ['penumpang' => 'Penumpang', 'driver' => 'Driver', 'admin' => 'Admin'];
$sanksiLabel = [
  'peringatan'            => 'Peringatan tertulis',
  'penangguhan_sementara' => 'Penangguhan sementara',
  'penonaktifan'          => 'Nonaktifkan akun',
];
$final = in_array($lap['status'], ['selesai', 'ditolak'], true);
$harga = $lap['harga_disepakati'] ?? $lap['harga_ajuan'];
$detail = [
  'id'            => (int)$lap['id_laporan'],
  'category'      => LABEL_KATEGORI_LAPORAN[$lap['kategori']] ?? $lap['kategori'],
  'status'        => LABEL_STATUS_LAPORAN[$lap['status']] ?? $lap['status'],
  'status_key'    => $lap['status'],
  'reporter_name' => $lap['nama_pelapor'],
  'reporter_role' => $peranLabel[$lap['peran_pelapor']] ?? $lap['peran_pelapor'],
  'reported_name' => $lap['nama_terlapor'],
  'reported_role' => $peranLabel[$lap['peran_terlapor']] ?? $lap['peran_terlapor'],
  'prev_reports'  => (int)$lap['laporan_sebelumnya'],
  'order_code'    => '#' . (int)$lap['id_pesanan'],
  'route'         => ($lap['jemput_alamat'] ?: 'Titik jemput') . ' → ' . ($lap['tujuan_alamat'] ?: 'Tujuan'),
  'price'         => (int)$harga,
  'order_time'    => date('d-m-Y H:i', strtotime($lap['waktu_pesanan'])),
  'description'   => $lap['deskripsi'],
  'foto'          => $lap['foto_bukti_url'],
  'sanction'      => $lap['jenis_sanksi'] ? ($sanksiLabel[$lap['jenis_sanksi']] ?? $lap['jenis_sanksi']) : 'Tidak ada sanksi',
  'valid_until'   => $lap['sanksi_berakhir'] ? date('d-m-Y', strtotime($lap['sanksi_berakhir'])) : '',
  'decision_note' => (string)$lap['catatan_admin'],
];

$repInit = strtoupper(substr($detail['reporter_name'], 0, 1)) . strtoupper(substr(strstr($detail['reporter_name'], ' ') ?: ' L', 1, 1));
$tgtInit = strtoupper(substr($detail['reported_name'], 0, 1)) . strtoupper(substr(strstr($detail['reported_name'], ' ') ?: ' S', 1, 1));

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
        <?php if ($detail['foto']): ?>
          <a href="<?= htmlspecialchars(base_url($detail['foto'])) ?>" target="_blank" rel="noopener">
            <img src="<?= htmlspecialchars(base_url($detail['foto'])) ?>" alt="Foto bukti laporan" style="max-width:100%;max-height:260px;border-radius:12px;display:block;">
          </a>
        <?php else: ?>
          <p class="ev-desc" style="color:#64748B">Pelapor tidak melampirkan foto bukti.</p>
        <?php endif; ?>
      </div>
    </div>

    <form method="post" class="decision-card">
      <h4>Keputusan</h4>
      <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
      <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

      <?php if ($final): ?>
        <span class="dec-lbl">Status</span>
        <p class="ev-desc" style="margin-bottom:12px"><?= htmlspecialchars($detail['status']) ?> — laporan sudah final dan tidak dapat diubah.</p>
        <span class="dec-lbl">Sanksi untuk terlapor</span>
        <p class="ev-desc" style="margin-bottom:12px"><?= htmlspecialchars($detail['sanction']) ?><?= $detail['valid_until'] !== '' ? ' (sampai ' . htmlspecialchars($detail['valid_until']) . ')' : '' ?></p>
        <span class="dec-lbl">Alasan</span>
        <p class="ev-desc"><?= htmlspecialchars($detail['decision_note']) ?></p>
      <?php else: ?>
        <span class="dec-lbl">Ubah status</span>
        <div class="st-pills">
          <?php foreach (['ditinjau' => 'Ditinjau', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak'] as $val => $lbl):
            $dipilih = ($_POST['status'] ?? ($detail['status_key'] === 'baru' ? 'ditinjau' : $detail['status_key'])) === $val; ?>
            <input type="radio" name="status" id="dst_<?= $val ?>" class="st-radio" value="<?= $val ?>" <?= $dipilih ? 'checked' : '' ?>>
            <label for="dst_<?= $val ?>" class="st-chip"><?= $lbl ?></label>
          <?php endforeach; ?>
        </div>

        <label for="sanctionSel" class="dec-lbl">Sanksi untuk terlapor</label>
        <select id="sanctionSel" name="sanction" class="dec-select">
          <?php foreach (['tidak_ada' => 'Tidak ada sanksi', 'peringatan' => 'Peringatan tertulis', 'penangguhan_sementara' => 'Penangguhan sementara', 'penonaktifan' => 'Nonaktifkan akun'] as $val => $lbl): ?>
            <option value="<?= $val ?>" <?= ($_POST['sanction'] ?? 'tidak_ada') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>

        <div id="validUntilWrap" style="display:none">
          <label for="validUntil" class="dec-lbl">Berlaku sampai</label>
          <input type="date" id="validUntil" name="valid_until" class="dec-input" value="<?= htmlspecialchars($_POST['valid_until'] ?? '') ?>">
        </div>

        <label for="decReason" class="dec-lbl">Alasan (wajib, minimal 10 karakter jika ada sanksi)</label>
        <textarea id="decReason" name="decision_note" class="dec-textarea" required><?= htmlspecialchars($_POST['decision_note'] ?? $detail['decision_note']) ?></textarea>

        <button type="submit" class="btn-save-dec">Simpan Keputusan</button>
        <p class="dec-hint">Sanksi hanya dapat diberikan setelah status Ditinjau, dan dijatuhkan saat laporan diselesaikan.</p>
      <?php endif; ?>
    </form>
  </div>
</main>
<script>
(function(){
  var sel = document.getElementById('sanctionSel');
  var wrap = document.getElementById('validUntilWrap');
  var inp = document.getElementById('validUntil');
  if (!sel || !wrap) return;
  var besok = new Date(Date.now() + 86400000);
  inp.min = besok.getFullYear() + '-' + String(besok.getMonth() + 1).padStart(2, '0') + '-' + String(besok.getDate()).padStart(2, '0');
  function sync() {
    var tampil = sel.value === 'penangguhan_sementara';
    wrap.style.display = tampil ? 'block' : 'none';
    inp.required = tampil;
  }
  sel.addEventListener('change', sync);
  sync();
})();
</script>
<?php render_bottom('', $active); ?>