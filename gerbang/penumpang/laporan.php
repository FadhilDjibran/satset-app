<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

// DEMO: ganti dengan query pesanan user dari database
$orders = [
  ['code' => '#21', 'label' => '#21 • Rungkut Madya → Tunjungan Plaza • Budi Santoso'],
  ['code' => '#14', 'label' => '#14 • UPN Veteran Jatim → Stasiun Gubeng • Rina Amelia'],
  ['code' => '#9',  'label' => '#9 • ITS Sukolilo → Pakuwon Mall • Dimas Hidayat'],
];

$categories = [
  'Tidak membayar',
  'Menunggu terlalu lama',
  'Perilaku tidak sopan',
  'Order bermasalah',
  'Sengketa tarif',
  'Pembatalan',
  'Tidak ditemukan',
  'Lainnya',
];

$selectedOrder    = $_POST['order_code'] ?? ($orders[0]['code'] ?? '#21');
$selectedCategory = $_POST['category'] ?? 'Menunggu terlalu lama';
if (!in_array($selectedCategory, $categories, true)) {
  $selectedCategory = 'Menunggu terlalu lama';
}
$description = $_POST['description'] ?? '';
$error       = '';

if (empty($_SESSION['reports'])) {
  $_SESSION['reports'] = [
    ['order' => '#21', 'category' => 'Menunggu terlalu lama', 'date' => '25-11-2026', 'status' => 'Ditinjau', 'note' => ''],
    ['order' => '#14', 'category' => 'Sengketa tarif', 'date' => '18-11-2026', 'status' => 'Selesai', 'note' => ''],
    ['order' => '#9',  'category' => 'Perilaku tidak sopan', 'date' => '10-11-2026', 'status' => 'Ditolak', 'note' => ''],
    ['order' => '#3',  'category' => 'Lainnya', 'date' => '02-11-2026', 'status' => 'Baru', 'note' => ''],
  ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? 'submit';

  if ($action === 'cancel') {
    header('Location: ' . base_url('penumpang/bantuan.php')); exit;
  }

  $cleanOrder = trim($selectedOrder);
  if ($cleanOrder === '') {
    $error = 'Silakan pilih pesanan terkait.';
  } elseif (trim($description) === '') {
    $error = 'Deskripsi laporan wajib diisi.';
  } else {
    $proofName = '';
    if (!empty($_FILES['proof']['name']) && ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
      $ext = strtolower(pathinfo($_FILES['proof']['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
        $error = 'Foto bukti harus berformat JPG atau PNG.';
      } elseif (($_FILES['proof']['size'] ?? 0) > 5 * 1024 * 1024) {
        $error = 'Ukuran foto bukti maksimal 5 MB.';
      } else {
        $proofName = basename($_FILES['proof']['name']);
      }
    }

    if ($error === '') {
      if ($proofName !== '') {
        // Simpan ke gerbang/unggahan/bukti-laporan/ sesuai struktur BE
        $uploadDir = dirname(__DIR__) . '/unggahan/bukti-laporan';
        if (!is_dir($uploadDir)) {
          @mkdir($uploadDir, 0775, true);
        }
        $safeName = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $proofName);
        if (@move_uploaded_file($_FILES['proof']['tmp_name'], $uploadDir . '/' . $safeName)) {
          $proofName = 'unggahan/bukti-laporan/' . $safeName;
        }
      }

      if ($cleanOrder[0] !== '#') {
        $cleanOrder = '#' . $cleanOrder;
      }

      array_unshift($_SESSION['reports'], [
        'order'    => $cleanOrder,
        'category' => $selectedCategory,
        'date'     => date('d-m-Y'),
        'status'   => 'Baru',
        'note'     => trim($description),
        'proof'    => $proofName,
      ]);

      header('Location: ' . base_url('penumpang/bantuan.php?reported=1')); exit;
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
  .form-btn-row { display: grid; grid-template-columns: 1fr 2fr; gap: 12px; margin-top: 22px; }
  .btn-batal { padding: 12px 16px; border-radius: 10px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-size: 0.9rem; font-weight: 700; cursor: pointer; transition: background 0.15s ease; }
  .btn-batal:hover { background: #F0FDFA; }
  .btn-kirim { padding: 12px 16px; border-radius: 10px; border: none; background: #00A896; color: #FFFFFF; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 168, 150, 0.24); transition: background 0.15s ease; }
  .btn-kirim:hover { background: #008F80; }
  @media (max-width: 560px) { .report-box-card { padding: 20px 18px; } .form-btn-row { grid-template-columns: 1fr; } }
</style>

<main class="report-page-wrap">
  <h2 class="report-page-title">Buat Laporan</h2>
  <p class="report-page-sub">Laporan ditinjau admin. Satu laporan untuk satu pesanan.</p>

  <form method="post" enctype="multipart/form-data" class="report-box-card" id="createReportForm">
    <?php if ($error): ?>
      <div class="form-err-box"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="form-block">
      <label for="orderSelect" class="form-block-label">Pesanan terkait</label>
      <select name="order_code" id="orderSelect" class="order-select">
        <?php foreach ($orders as $ord): ?>
          <option value="<?= htmlspecialchars($ord['code']) ?>" <?= $selectedOrder === $ord['code'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($ord['label']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-block">
      <span class="form-block-label">Kategori</span>
      <div class="cat-chips" role="radiogroup" aria-label="Kategori laporan">
        <?php foreach ($categories as $idx => $cat):
          $id = 'cat_' . $idx;
        ?>
          <input
            type="radio"
            name="category"
            id="<?= $id ?>"
            class="cat-radio"
            value="<?= htmlspecialchars($cat) ?>"
            <?= $selectedCategory === $cat ? 'checked' : '' ?>
          >
          <label for="<?= $id ?>" class="cat-chip"><?= htmlspecialchars($cat) ?></label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="form-block">
      <label for="reportDesc" class="form-block-label">Deskripsi</label>
      <textarea
        name="description"
        id="reportDesc"
        class="desc-textarea"
        placeholder="Driver datang 25 menit setelah kesepakatan tanpa kabar."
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