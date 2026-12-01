<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['passenger', 'penumpang']);
$uid = (int)$pg['id_pengguna'];

$db = koneksiDatabase();

// Ambil pesanan penumpang yang sudah memiliki driver (prioritaskan yang sedang berlangsung)
$stOrders = $db->prepare(
    "SELECT ps.id_pesanan, ps.id_driver, ps.jemput_alamat, ps.tujuan_alamat, ps.status,
            dr.nama AS nama_driver,
            (SELECT COUNT(*) FROM laporan lp WHERE lp.id_pesanan = ps.id_pesanan AND lp.id_pelapor = ?) AS sudah_dilaporkan
     FROM pesanan ps
     JOIN pengguna dr ON dr.id_pengguna = ps.id_driver
     WHERE ps.id_penumpang = ?
       AND ps.id_driver IS NOT NULL
     ORDER BY FIELD(ps.status, 'berjalan', 'penumpang_naik', 'menuju_jemput', 'disepakati', 'selesai', 'dibatalkan', 'kedaluwarsa'),
              ps.id_pesanan DESC
     LIMIT 30"
);
$stOrders->execute([$uid, $uid]);
$rawOrders = $stOrders->fetchAll();

$statusBerjalan = ['disepakati', 'menuju_jemput', 'penumpang_naik', 'berjalan'];
$orders = [];
$orderMap = [];
foreach ($rawOrders as $r) {
    $oid = (int)$r['id_pesanan'];
    $asal = $r['jemput_alamat'] ?: 'Titik Jemput';
    $tujuan = $r['tujuan_alamat'] ?: 'Tujuan';
    $isAktif = in_array($r['status'], $statusBerjalan, true);
    $tag = $isAktif ? ' [Sedang Berlangsung]' : ($r['sudah_dilaporkan'] > 0 ? ' [Sudah Dilaporkan]' : '');
    $label = '#' . $oid . ' • ' . $asal . ' → ' . $tujuan . ' • ' . $r['nama_driver'] . $tag;

    $item = [
        'id'               => $oid,
        'id_terlapor'      => (int)$r['id_driver'],
        'label'            => $label,
        'is_aktif'         => $isAktif,
        'sudah_dilaporkan' => ((int)$r['sudah_dilaporkan'] > 0),
    ];
    $orders[] = $item;
    $orderMap[$oid] = $item;
}

// Mapping label tampilan -> ENUM kolom `laporan.kategori` di migration.sql
$categories = [
    'Menunggu terlalu lama' => 'menunggu_terlalu_lama',
    'Perilaku tidak sopan'  => 'perilaku_tidak_sopan',
    'Order bermasalah'      => 'order_bermasalah',
    'Sengketa tarif'        => 'sengketa_tarif',
    'Pembatalan'            => 'pembatalan',
    'Tidak ditemukan'       => 'penumpang_atau_driver_tidak_ditemukan',
    'Tidak membayar'        => 'tidak_membayar',
    'Lainnya'               => 'lainnya',
];

$preselectId = (int)($_POST['id_pesanan'] ?? ($_GET['id_pesanan'] ?? ($orders[0]['id'] ?? 0)));
if (!isset($orderMap[$preselectId]) && !empty($orders)) {
    $preselectId = $orders[0]['id'];
}

$selectedCategory = $_POST['category'] ?? 'Menunggu terlalu lama';
if (!isset($categories[$selectedCategory])) {
    $selectedCategory = 'Menunggu terlalu lama';
}
$description = $_POST['description'] ?? '';
$error       = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'submit';

    if ($action === 'cancel') {
        $back = $preselectId > 0 && isset($orderMap[$preselectId]) && $orderMap[$preselectId]['is_aktif']
            ? base_url('penumpang/perjalanan.php?id_pesanan=' . $preselectId)
            : base_url('penumpang/bantuan.php');
        header('Location: ' . $back);
        exit;
    }

    if ($preselectId <= 0 || !isset($orderMap[$preselectId])) {
        $error = 'Tidak ada pesanan yang valid untuk dilaporkan.';
    } elseif ($orderMap[$preselectId]['sudah_dilaporkan']) {
        $error = 'Kamu sudah pernah mengirim laporan untuk pesanan #' . $preselectId . '.';
    } elseif (trim($description) === '') {
        $error = 'Deskripsi laporan wajib diisi.';
    } else {
        $proofPath = null;
        if (!empty($_FILES['proof']['name']) && ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $ext = function_exists('upload_image_ext')
                ? upload_image_ext($_FILES['proof']['tmp_name'])
                : strtolower(pathinfo($_FILES['proof']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                $error = 'Foto bukti harus berformat JPG atau PNG.';
            } elseif (($_FILES['proof']['size'] ?? 0) > 5 * 1024 * 1024) {
                $error = 'Ukuran foto bukti maksimal 5 MB.';
            } else {
                $uploadDir = dirname(__DIR__) . '/unggahan/laporan';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0775, true);
                }
                $safeName = bin2hex(random_bytes(16)) . '.' . $ext;
                if (@move_uploaded_file($_FILES['proof']['tmp_name'], $uploadDir . '/' . $safeName)) {
                    $proofPath = 'unggahan/laporan/' . $safeName;
                }
            }
        }

        if ($error === '') {
            try {
                $ins = $db->prepare(
                    "INSERT INTO laporan (id_pesanan, id_pelapor, id_terlapor, kategori, deskripsi, foto_bukti_url, status)
                     VALUES (?, ?, ?, ?, ?, ?, 'baru')"
                );
                $ins->execute([
                    $preselectId,
                    $uid,
                    $orderMap[$preselectId]['id_terlapor'],
                    $categories[$selectedCategory],
                    trim($description),
                    $proofPath,
                ]);

                header('Location: ' . base_url('penumpang/bantuan.php?reported=1'));
                exit;
            } catch (Throwable $e) {
                error_log((string)$e);
                $error = 'Gagal menyimpan laporan. Pastikan pesanan belum pernah dilaporkan sebelumnya.';
            }
        }
    }
}

$active = 'bantuan';
render_top('Buat Laporan', $active);
?>
<style>
  .report-page-wrap { max-width: 680px; margin: 0 auto; padding: 32px 20px 56px; }
  .report-page-title { margin: 0; font-size: 1.55rem; font-weight: 800; color: #064E47; line-height: 1.25; }
  .report-page-sub { margin: 4px 0 22px; font-size: 0.85rem; color: #64748B; }
  .report-box-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 16px; padding: 26px 28px; box-shadow: 0 6px 24px rgba(15, 23, 42, 0.03); }
  .form-block { margin-bottom: 20px; }
  .form-block-label { display: block; font-size: 0.82rem; font-weight: 700; color: #0F172A; margin-bottom: 8px; }
  .order-select { width: 100%; padding: 12px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.86rem; color: #475569; background: #FFFFFF; box-sizing: border-box; outline: none; }
  .order-select:focus { border-color: #00A896; color: #0F172A; }
  .cat-chips { display: flex; flex-wrap: wrap; gap: 8px; }
  .cat-radio { display: none; }
  .cat-chip { display: inline-block; padding: 7px 14px; border-radius: 999px; background: #E6F7F5; color: #0F766E; font-size: 0.8rem; font-weight: 700; cursor: pointer; transition: all 0.15s ease; user-select: none; }
  .cat-chip:hover { background: #CCFBF1; }
  .cat-radio:checked + .cat-chip { background: #00A896; color: #FFFFFF; }
  .desc-textarea { width: 100%; min-height: 92px; padding: 12px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.86rem; color: #0F172A; font-family: inherit; resize: vertical; box-sizing: border-box; outline: none; }
  .desc-textarea:focus { border-color: #00A896; }
  .dropzone-box { border: 1px solid #CBD5E1; border-radius: 10px; padding: 24px 16px; text-align: center; background: #FFFFFF; cursor: pointer; transition: border-color 0.15s ease, background 0.15s ease; }
  .dropzone-box:hover, .dropzone-box.dragover { border-color: #00A896; background: #F4FBF9; }
  .dropzone-text { font-size: 0.82rem; color: #64748B; margin: 0; }
  .dropzone-link { color: #00A896; font-weight: 700; text-decoration: underline; }
  .dropzone-file { margin-top: 8px; font-size: 0.78rem; font-weight: 700; color: #0F766E; }
  .form-err-box { background: #FEF2F2; border: 1px solid #FECACA; color: #B91C1C; border-radius: 10px; padding: 10px 14px; font-size: 0.82rem; font-weight: 600; margin-bottom: 16px; }
  .form-empty-box { background: #F8FAFC; border: 1px dashed #CBD5E1; color: #475569; border-radius: 10px; padding: 16px; font-size: 0.84rem; text-align: center; }
  .form-btn-row { display: grid; grid-template-columns: 1fr 2fr; gap: 12px; margin-top: 22px; }
  .btn-batal { padding: 12px 16px; border-radius: 10px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-size: 0.9rem; font-weight: 700; cursor: pointer; transition: background 0.15s ease; }
  .btn-batal:hover { background: #F0FDFA; }
  .btn-kirim { padding: 12px 16px; border-radius: 10px; border: none; background: #00A896; color: #FFFFFF; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 168, 150, 0.24); transition: background 0.15s ease; }
  .btn-kirim:hover { background: #008F80; }
  .btn-kirim:disabled { background: #94A3B8; box-shadow: none; cursor: not-allowed; }
  @media (max-width: 560px) { .report-box-card { padding: 20px 18px; } .form-btn-row { grid-template-columns: 1fr; } }
</style>

<main class="report-page-wrap">
  <h2 class="report-page-title">Buat Laporan</h2>
  <p class="report-page-sub">Laporan ditinjau admin. Satu laporan untuk satu pesanan.</p>

  <form method="post" enctype="multipart/form-data" class="report-box-card" id="createReportForm">
    <?php if ($error): ?>
      <div class="form-err-box"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (empty($orders)): ?>
      <div class="form-empty-box">
        Kamu belum memiliki pesanan aktif maupun riwayat perjalanan dengan driver untuk dilaporkan.
      </div>
      <div class="form-btn-row" style="grid-template-columns: 1fr;">
        <button type="submit" name="action" value="cancel" class="btn-batal" formnovalidate>Kembali</button>
      </div>
    <?php else: ?>
      <div class="form-block">
        <label for="orderSelect" class="form-block-label">Pesanan terkait</label>
        <select name="id_pesanan" id="orderSelect" class="order-select">
          <?php foreach ($orders as $ord): ?>
            <option value="<?= (int)$ord['id'] ?>" <?= $preselectId === $ord['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($ord['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-block">
        <span class="form-block-label">Kategori</span>
        <div class="cat-chips" role="radiogroup" aria-label="Kategori laporan">
          <?php $idx = 0; foreach ($categories as $labelCat => $enumVal):
            $id = 'cat_' . ($idx++);
          ?>
            <input
              type="radio"
              name="category"
              id="<?= $id ?>"
              class="cat-radio"
              value="<?= htmlspecialchars($labelCat) ?>"
              <?= $selectedCategory === $labelCat ? 'checked' : '' ?>
            >
            <label for="<?= $id ?>" class="cat-chip"><?= htmlspecialchars($labelCat) ?></label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-block">
        <label for="reportDesc" class="form-block-label">Deskripsi</label>
        <textarea
          name="description"
          id="reportDesc"
          class="desc-textarea"
          placeholder="Ceritakan kronologi kendala yang dialami pada pesanan ini..."
        ><?= htmlspecialchars($description) ?></textarea>
      </div>

      <div class="form-block">
        <span class="form-block-label">Foto bukti (opsional)</span>
        <input type="file" name="proof" id="proofInput" accept=".jpg,.jpeg,.png,image/jpeg,image/png" style="display:none;">
        <div class="dropzone-box" id="proofDropzone" role="button" tabindex="0" aria-label="Unggah foto bukti JPG atau PNG">
          <p class="dropzone-text">
            Seret foto ke sini atau <span class="dropzone-link">pilih berkas</span> (JPG/PNG)
          </p>
          <div class="dropzone-file" id="proofFileName"></div>
        </div>
      </div>

      <div class="form-btn-row">
        <button type="submit" name="action" value="cancel" class="btn-batal" formnovalidate>Batal</button>
        <button type="submit" name="action" value="submit" class="btn-kirim">Kirim Laporan</button>
      </div>
    <?php endif; ?>
  </form>
</main>

<script>
(function(){
  var dropzone = document.getElementById('proofDropzone');
  var fileInput = document.getElementById('proofInput');
  var fileLabel = document.getElementById('proofFileName');

  function showFileName(file) {
    if (!fileLabel) return;
    fileLabel.textContent = file ? 'Berkas dipilih: ' + file.name : '';
  }

  if (dropzone && fileInput) {
    dropzone.addEventListener('click', function(){ fileInput.click(); });
    dropzone.addEventListener('keydown', function(e){
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); }
    });
    fileInput.addEventListener('change', function(){
      showFileName(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
    });

    ['dragenter', 'dragover'].forEach(function(evName){
      dropzone.addEventListener(evName, function(e){ e.preventDefault(); e.stopPropagation(); dropzone.classList.add('dragover'); });
    });

    ['dragleave', 'drop'].forEach(function(evName){
      dropzone.addEventListener(evName, function(e){ e.preventDefault(); e.stopPropagation(); dropzone.classList.remove('dragover'); });
    });

    dropzone.addEventListener('drop', function(e){
      var dt = e.dataTransfer;
      if (dt && dt.files && dt.files.length > 0) {
        fileInput.files = dt.files;
        showFileName(dt.files[0]);
      }
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>