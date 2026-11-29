<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['driver', 'pengemudi']);

$user = &$_SESSION['user'];
$veh  = &$_SESSION['driver_vehicle'];

if (!is_array($veh)) {
  $veh = [
    'model' => $user['vehicle_model'] ?? 'Toyota Avanza',
    'plate' => $user['plate'] ?? 'L 1234 AB',
    'color' => $user['vehicle_color'] ?? 'Hitam',
    'type'  => $user['vehicle_type'] ?? 'Mobil • roda 4',
    'photo' => $user['vehicle_photo'] ?? '',
  ];
}

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $model = trim($_POST['model'] ?? '');
  $plate = strtoupper(trim($_POST['plate'] ?? ''));
  $color = trim($_POST['color'] ?? '');
  $type  = 'Mobil • roda 4';

  if ($model === '') {
    $err = 'Merek dan model wajib diisi.';
  } elseif (!preg_match('/^[A-Z]{1,2}\s?[0-9]{1,4}\s?[A-Z]{0,3}$/', $plate)) {
    $err = 'Format plat nomor tidak valid (contoh: L 1234 AB).';
  } elseif ($color === '') {
    $err = 'Warna kendaraan wajib diisi.';
  } else {
    $photoPath = $veh['photo'] ?? '';

    if (!empty($_FILES['vehicle_photo']['name']) && ($_FILES['vehicle_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
      $ext = strtolower(pathinfo($_FILES['vehicle_photo']['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $err = 'Foto kendaraan harus berformat JPG, PNG, atau WEBP.';
      } elseif (($_FILES['vehicle_photo']['size'] ?? 0) > 4 * 1024 * 1024) {
        $err = 'Ukuran foto kendaraan maksimal 4 MB.';
      } else {
        // Simpan ke gerbang/unggahan/kendaraan/ sesuai struktur BE
        $dir = dirname(__DIR__) . '/unggahan/kendaraan';
        if (!is_dir($dir)) {
          @mkdir($dir, 0775, true);
        }
        $fileName = 'v_' . ($user['id'] ?? 'drv') . '_' . time() . '.' . $ext;
        if (@move_uploaded_file($_FILES['vehicle_photo']['tmp_name'], $dir . '/' . $fileName)) {
          $photoPath = 'unggahan/kendaraan/' . $fileName;
        }
      }
    }

    if ($err === '') {
      $veh['model'] = $model;
      $veh['plate'] = $plate;
      $veh['color'] = $color;
      $veh['type']  = $type;
      $veh['photo'] = $photoPath;

      $user['vehicle_model'] = $model;
      $user['plate']         = $plate;
      $user['vehicle_color'] = $color;
      $user['vehicle_type']  = $type;
      $user['vehicle_photo'] = $photoPath;

      $msg = 'Data kendaraan berhasil disimpan.';
    }
  }
}

$active = 'kendaraan';
render_top('Kendaraan', $active);
?>
<style>
  .veh-wrap { max-width: 1180px; margin: 0 auto; padding: 24px 24px 56px; }
  .veh-notice { max-width: 820px; margin: 0 auto 24px; background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 10px; padding: 12px 18px; text-align: center; font-size: 0.8rem; color: #92400E; }
  .veh-notice b { font-weight: 700; }
  .veh-content-box { max-width: 780px; margin: 0 auto; }
  .veh-heading { margin: 0 0 18px; font-size: 1.45rem; font-weight: 800; color: #064E47; line-height: 1.25; }
  .veh-grid { display: grid; grid-template-columns: 205px 1fr; gap: 24px; align-items: start; }
  .veh-photo-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 16px; padding: 20px 14px; text-align: center; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.02); }
  .veh-photo-preview { width: 100%; min-height: 116px; border-radius: 12px; display: flex; flex-direction: column; align-items: center; justify-content: center; margin-bottom: 10px; overflow: hidden; }
  .veh-photo-preview img { width: 100%; max-height: 130px; object-fit: cover; border-radius: 10px; }
  .veh-car-icon { color: #00A896; margin-bottom: 8px; display: flex; align-items: center; justify-content: center; }
  .veh-photo-lbl { font-size: 0.76rem; color: #64748B; margin: 0; }
  .btn-upload-veh { background: none; border: none; color: #00A896; font-size: 0.8rem; font-weight: 700; cursor: pointer; padding: 2px 6px; }
  .btn-upload-veh:hover { text-decoration: underline; }
  .veh-form-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 16px; padding: 22px 24px; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.02); }
  .veh-field { margin-bottom: 14px; }
  .veh-field label { display: block; font-size: 0.78rem; font-weight: 700; color: #0F172A; margin-bottom: 6px; }
  .veh-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
  .veh-input { width: 100%; padding: 10px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.86rem; color: #0F172A; background: #FFFFFF; box-sizing: border-box; outline: none; transition: border-color 0.15s ease; }
  .veh-input:focus { border-color: #00A896; }
  .veh-input[readonly] { background: #F1F5F9; color: #64748B; border-color: #E2E8F0; cursor: not-allowed; }
  .btn-save-veh { width: 100%; margin-top: 8px; padding: 13px 16px; border: none; border-radius: 12px; background: #00A896; color: #FFFFFF; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 14px rgba(0, 168, 150, 0.25); transition: background 0.15s ease; }
  .btn-save-veh:hover { background: #008F80; }
  .veh-alert-ok { background: #DCFCE7; color: #15803D; font-size: 0.8rem; font-weight: 700; padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
  .veh-alert-err { background: #FEE2E2; color: #B91C1C; font-size: 0.8rem; font-weight: 700; padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
  @media (max-width: 720px) { .veh-grid { grid-template-columns: 1fr; } .veh-photo-card { max-width: 240px; } .veh-row-2 { grid-template-columns: 1fr; gap: 0; } }
</style>

<main class="veh-wrap">
  <div class="veh-notice">
    <b>Lengkapi data kendaraan agar bisa online.</b> Hanya kendaraan roda 4 yang diterima.
  </div>

  <div class="veh-content-box">
    <h2 class="veh-heading">Data Kendaraan</h2>

    <form method="post" enctype="multipart/form-data" class="veh-grid" id="vehicleForm">
      <input type="file" name="vehicle_photo" id="vehPhotoInput" accept=".jpg,.jpeg,.png,.webp,image/*" style="display:none;">

      <aside class="veh-photo-card">
        <div class="veh-photo-preview" id="vehPhotoPreview">
          <?php if (!empty($veh['photo'])): ?>
            <img src="<?= htmlspecialchars(base_url($veh['photo'])) ?>" alt="Foto kendaraan">
          <?php else: ?>
            <div class="veh-car-icon" aria-hidden="true">
              <svg width="46" height="28" viewBox="0 0 46 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M9 12L12.5 4.5C13.1 3.2 14.4 2.5 15.8 2.5H30.2C31.6 2.5 32.9 3.2 33.5 4.5L37 12" stroke="#00A896" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                <rect x="4" y="12" width="38" height="10" rx="3" stroke="#00A896" stroke-width="2.4"/>
                <circle cx="11.5" cy="22" r="3" fill="#FFFFFF" stroke="#00A896" stroke-width="2.2"/>
                <circle cx="34.5" cy="22" r="3" fill="#FFFFFF" stroke="#00A896" stroke-width="2.2"/>
                <line x1="16" y1="17" x2="30" y2="17" stroke="#00A896" stroke-width="2.2" stroke-linecap="round"/>
              </svg>
            </div>
            <p class="veh-photo-lbl">Foto kendaraan</p>
          <?php endif; ?>
        </div>
        <button type="button" class="btn-upload-veh" id="btnPickVehPhoto">Unggah foto</button>
      </aside>

      <div class="veh-form-card">
        <?php if ($msg): ?>
          <div class="veh-alert-ok"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>
        <?php if ($err): ?>
          <div class="veh-alert-err"><?= htmlspecialchars($err) ?></div>
        <?php endif; ?>

        <div class="veh-field">
          <label for="vehModel">Merek dan model</label>
          <input type="text" id="vehModel" name="model" class="veh-input" required placeholder="Toyota Avanza" value="<?= htmlspecialchars($veh['model'] ?? '') ?>">
        </div>

        <div class="veh-row-2">
          <div class="veh-field">
            <label for="vehPlate">Plat nomor</label>
            <input type="text" id="vehPlate" name="plate" class="veh-input" required placeholder="L 1234 AB" value="<?= htmlspecialchars($veh['plate'] ?? '') ?>">
          </div>
          <div class="veh-field">
            <label for="vehColor">Warna</label>
            <input type="text" id="vehColor" name="color" class="veh-input" required placeholder="Hitam" value="<?= htmlspecialchars($veh['color'] ?? '') ?>">
          </div>
        </div>

        <div class="veh-field">
          <label for="vehType">Jenis</label>
          <input type="text" id="vehType" class="veh-input" readonly value="<?= htmlspecialchars($veh['type'] ?? 'Mobil • roda 4') ?>">
        </div>

        <button type="submit" class="btn-save-veh">Simpan Data Kendaraan</button>
      </div>
    </form>
  </div>
</main>

<script>
(function(){
  var btn = document.getElementById('btnPickVehPhoto');
  var inp = document.getElementById('vehPhotoInput');
  var prev = document.getElementById('vehPhotoPreview');

  if (btn && inp) {
    btn.addEventListener('click', function(){ inp.click(); });
    inp.addEventListener('change', function(){
      var file = inp.files && inp.files[0];
      if (!file || !prev) return;
      var reader = new FileReader();
      reader.onload = function(ev){
        prev.innerHTML = '<img src="' + ev.target.result + '" alt="Preview kendaraan">';
      };
      reader.readAsDataURL(file);
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>