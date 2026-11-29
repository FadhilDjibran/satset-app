<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

$user     = &$_SESSION['user'];
$nameVal  = $user['name'] ?? 'Andini Nur';
$phoneVal = $user['phone'] ?? '081234567890';
$emailVal = $user['email'] ?? ($user['identity'] ?? 'andini@email.com');
$roleText = 'Penumpang';
$ratingSummary = $user['rating_summary'] ?? '★ 4,9 dari 12 perjalanan';
$avatarPath = $user['avatar'] ?? '';

$profileMsg = '';
$profileErr = '';
$passMsg    = '';
$passErr    = '';
$openPass   = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? 'update_profile';

  if ($action === 'update_profile') {
    $newName  = trim($_POST['name'] ?? '');
    $newPhone = preg_replace('/[^0-9+\s-]/', '', $_POST['phone'] ?? '');

    if ($newName === '') {
      $profileErr = 'Nama lengkap wajib diisi.';
    } elseif ($newPhone !== '' && !preg_match('/^[0-9+\s-]{8,18}$/', $newPhone)) {
      $profileErr = 'Format no. HP tidak valid.';
    } else {
      if (!empty($_FILES['avatar']['name']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
          $profileErr = 'Foto harus berformat JPG, PNG, atau WEBP.';
        } elseif (($_FILES['avatar']['size'] ?? 0) > 3 * 1024 * 1024) {
          $profileErr = 'Ukuran foto maksimal 3 MB.';
        } else {
          // Simpan ke gerbang/unggahan/profil/ sesuai struktur BE
          $dir = dirname(__DIR__) . '/unggahan/profil';
          if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
          }
          $fileName = 'u_' . ($user['id'] ?? 'curr') . '_' . time() . '.' . $ext;
          if (@move_uploaded_file($_FILES['avatar']['tmp_name'], $dir . '/' . $fileName)) {
            $avatarPath = 'unggahan/profil/' . $fileName;
            $user['avatar'] = $avatarPath;
          }
        }
      }

      if ($profileErr === '') {
        $user['name']  = $newName;
        $user['phone'] = $newPhone;
        $nameVal  = $newName;
        $phoneVal = $newPhone;
        $profileMsg = 'Perubahan profil berhasil disimpan.';
      }
    }
  } elseif ($action === 'change_password') {
    $openPass = true;
    $currPass = $_POST['current_password'] ?? '';
    $newPass  = $_POST['new_password'] ?? '';
    $confPass = $_POST['confirm_password'] ?? '';

    if ($currPass === '' || $newPass === '' || $confPass === '') {
      $passErr = 'Semua kolom kata sandi wajib diisi.';
    } elseif (strlen($newPass) < 8) {
      $passErr = 'Kata sandi baru minimal 8 karakter.';
    } elseif ($newPass !== $confPass) {
      $passErr = 'Konfirmasi kata sandi tidak sama.';
    } else {
      // DEMO: ganti dengan verifikasi & update password di database
      $user['password_hash'] = password_hash($newPass, PASSWORD_DEFAULT);
      $passMsg = 'Kata sandi berhasil diperbarui.';
      $openPass = false;
    }
  }
}

$parts = preg_split('/\s+/', trim($nameVal));
$initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'N'), 0, 1));

$active = 'profil';
render_top('Profil', $active);
?>
<style>
  .profile-wrap { max-width: 960px; margin: 0 auto; padding: 36px 24px 60px; }
  .profile-grid { display: grid; grid-template-columns: 270px 1fr; gap: 28px; align-items: start; }
  .id-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 16px; padding: 28px 20px; text-align: center; box-shadow: 0 4px 18px rgba(15, 23, 42, 0.02); }
  .avatar-circle { width: 84px; height: 84px; border-radius: 50%; background: #A7E3DC; color: #064E47; font-size: 1.55rem; font-weight: 800; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; overflow: hidden; }
  .avatar-circle img { width: 100%; height: 100%; object-fit: cover; }
  .btn-change-photo { display: inline-block; background: none; border: none; color: #00A896; font-size: 0.78rem; font-weight: 700; cursor: pointer; padding: 0; margin-bottom: 10px; }
  .btn-change-photo:hover { text-decoration: underline; }
  .id-name { margin: 0 0 8px; font-size: 1.05rem; font-weight: 800; color: #0F172A; }
  .role-badge { display: inline-block; background: #E6F7F5; color: #0F766E; font-size: 0.74rem; font-weight: 700; padding: 4px 12px; border-radius: 999px; margin-bottom: 14px; }
  .id-rating { font-size: 0.78rem; color: #64748B; margin: 0; }
  .profile-main-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; line-height: 1.25; }
  .profile-main-sub { margin: 4px 0 18px; font-size: 0.84rem; color: #64748B; }
  .form-panel { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 16px; padding: 24px 26px; box-shadow: 0 4px 18px rgba(15, 23, 42, 0.02); }
  .p-field { margin-bottom: 16px; }
  .p-field label { display: block; font-size: 0.8rem; font-weight: 700; color: #0F172A; margin-bottom: 6px; }
  .p-input { width: 100%; padding: 11px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.88rem; color: #0F172A; background: #FFFFFF; box-sizing: border-box; outline: none; transition: border-color 0.15s ease; }
  .p-input:focus { border-color: #00A896; }
  .p-input[readonly] { background: #F1F5F9; color: #64748B; border-color: #E2E8F0; cursor: not-allowed; }
  .btn-save-profile { width: 100%; margin-top: 8px; padding: 13px 16px; border: none; border-radius: 12px; background: #00A896; color: #FFFFFF; font-size: 0.92rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 14px rgba(0, 168, 150, 0.25); transition: background 0.15s ease; }
  .btn-save-profile:hover { background: #008F80; }
  .security-card { margin-top: 14px; background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; padding: 16px 24px; }
  .security-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
  .security-title { margin: 0; font-size: 0.88rem; font-weight: 700; color: #0F172A; }
  .btn-change-pass { background: none; border: none; color: #00A896; font-size: 0.82rem; font-weight: 700; cursor: pointer; padding: 0; }
  .btn-change-pass:hover { text-decoration: underline; }
  .pass-form-box { display: none; margin-top: 16px; padding-top: 16px; border-top: 1px solid #EEF2F6; }
  .pass-form-box.open { display: block; }
  .btn-pass-submit { background: #064E47; color: #FFFFFF; border: none; border-radius: 10px; padding: 10px 18px; font-size: 0.84rem; font-weight: 700; cursor: pointer; }
  .alert-ok { background: #DCFCE7; color: #15803D; font-size: 0.8rem; font-weight: 700; padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
  .alert-err { background: #FEE2E2; color: #B91C1C; font-size: 0.8rem; font-weight: 700; padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }
  @media (max-width: 780px) { .profile-grid { grid-template-columns: 1fr; } }
</style>

<main class="profile-wrap">
  <div class="profile-grid">
    <aside class="id-card">
      <div class="avatar-circle" id="avatarPreview">
        <?php if ($avatarPath !== ''): ?>
          <img src="<?= htmlspecialchars(base_url($avatarPath)) ?>" alt="Foto profil">
        <?php else: ?>
          <?= htmlspecialchars($initials) ?>
        <?php endif; ?>
      </div>
      <button type="button" class="btn-change-photo" id="btnPickPhoto">Ganti foto</button>
      <h3 class="id-name"><?= htmlspecialchars($nameVal) ?></h3>
      <span class="role-badge"><?= htmlspecialchars($roleText) ?></span>
      <p class="id-rating"><?= htmlspecialchars($ratingSummary) ?></p>
    </aside>

    <section>
      <h2 class="profile-main-title">Profil</h2>
      <p class="profile-main-sub">Email dan peran tidak dapat diubah.</p>

      <form method="post" enctype="multipart/form-data" class="form-panel" id="profileForm">
        <input type="hidden" name="action" value="update_profile">
        <input type="file" name="avatar" id="avatarInput" accept=".jpg,.jpeg,.png,.webp,image/*" style="display:none;">

        <?php if ($profileMsg): ?>
          <div class="alert-ok"><?= htmlspecialchars($profileMsg) ?></div>
        <?php endif; ?>
        <?php if ($profileErr): ?>
          <div class="alert-err"><?= htmlspecialchars($profileErr) ?></div>
        <?php endif; ?>

        <div class="p-field">
          <label for="profName">Nama lengkap</label>
          <input type="text" id="profName" name="name" class="p-input" required value="<?= htmlspecialchars($nameVal) ?>">
        </div>

        <div class="p-field">
          <label for="profPhone">No. HP</label>
          <input type="tel" id="profPhone" name="phone" class="p-input" value="<?= htmlspecialchars($phoneVal) ?>">
        </div>

        <div class="p-field">
          <label for="profEmail">Email</label>
          <input type="email" id="profEmail" class="p-input" readonly value="<?= htmlspecialchars($emailVal) ?>">
        </div>

        <button type="submit" class="btn-save-profile">Simpan Perubahan</button>
      </form>

      <div class="security-card">
        <div class="security-head">
          <h3 class="security-title">Kata sandi</h3>
          <button type="button" class="btn-change-pass" id="btnTogglePass">Ubah kata sandi</button>
        </div>

        <?php if ($passMsg): ?>
          <div class="alert-ok" style="margin-top:12px;margin-bottom:0;"><?= htmlspecialchars($passMsg) ?></div>
        <?php endif; ?>

        <form method="post" class="pass-form-box <?= $openPass ? 'open' : '' ?>" id="passFormBox">
          <input type="hidden" name="action" value="change_password">
          <?php if ($passErr): ?>
            <div class="alert-err"><?= htmlspecialchars($passErr) ?></div>
          <?php endif; ?>

          <div class="p-field">
            <label for="currPass">Kata sandi saat ini</label>
            <input type="password" id="currPass" name="current_password" class="p-input" required>
          </div>
          <div class="p-field">
            <label for="newPass">Kata sandi baru (min. 8 karakter)</label>
            <input type="password" id="newPass" name="new_password" class="p-input" minlength="8" required>
          </div>
          <div class="p-field">
            <label for="confPass">Ulangi kata sandi baru</label>
            <input type="password" id="confPass" name="confirm_password" class="p-input" minlength="8" required>
          </div>
          <button type="submit" class="btn-pass-submit">Perbarui Kata Sandi</button>
        </form>
      </div>
    </section>
  </div>
</main>

<script>
(function(){
  var pickBtn = document.getElementById('btnPickPhoto');
  var fileInp = document.getElementById('avatarInput');
  var preview = document.getElementById('avatarPreview');

  if (pickBtn && fileInp) {
    pickBtn.addEventListener('click', function(){
      fileInp.click();
    });
    fileInp.addEventListener('change', function(){
      var file = fileInp.files && fileInp.files[0];
      if (!file || !preview) return;
      var reader = new FileReader();
      reader.onload = function(ev){
        preview.innerHTML = '<img src="' + ev.target.result + '" alt="Preview foto">';
      };
      reader.readAsDataURL(file);
    });
  }

  var togglePass = document.getElementById('btnTogglePass');
  var passBox = document.getElementById('passFormBox');
  if (togglePass && passBox) {
    togglePass.addEventListener('click', function(){
      passBox.classList.toggle('open');
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>