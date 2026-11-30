<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';

if (isset($_SESSION['pengguna_id'])) {
    header('Location: ' . base_url(penggunaDariSesi() ? 'index.php' : 'akses/daftar.php')); exit;
}

$error = '';
$role  = 'penumpang';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role  = ($_POST['role'] ?? '') === 'driver' ? 'driver' : 'penumpang';
    $nama  = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $hp    = preg_replace('/[\s\-().]/', '', $_POST['phone'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if ($pass !== $pass2) {
        $error = 'Konfirmasi kata sandi tidak sama.';
    } else {
        $input = ['nama' => $nama, 'email' => $email, 'nomor_hp' => $hp, 'password' => $pass];
        try {
            if ($role === 'driver') {
                $input['kendaraan'] = [
                    'merek'       => trim($_POST['merek'] ?? ''),
                    'model'       => trim($_POST['model'] ?? '') ?: null,
                    'plat_nomor'  => trim($_POST['plate'] ?? ''),
                    'warna'       => trim($_POST['warna'] ?? ''),
                    'jumlah_roda' => 4,
                ];
                registrasiDriver($input);
            } else {
                registrasiPenumpang($input);
            }
            header('Location: ' . base_url('akses/masuk.php?registered=1')); exit;
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $error = 'Email atau no. HP ini sudah terdaftar.';
            } else {
                error_log((string)$e);
                $error = 'Gagal menyimpan akun. Coba lagi.';
            }
        } catch (Throwable $e) {
            error_log((string)$e);
            $error = 'Terjadi kesalahan server. Coba lagi.';
        }
    }
}
auth_page_top('Daftar');
?>
<style>
  .reg-card { width: 100%; max-width: 480px; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
  .reg-card h2 { font-size: 1.8rem; font-weight: 700; color: #111; margin-bottom: 0.3rem; }
  .reg-card .subtitle { color: #888; font-size: 0.85rem; margin-bottom: 1.5rem; }
  .tabs-container { display: flex; background: #EAF7F5; padding: 4px; border-radius: 30px; margin-bottom: 1.5rem; }
  .tabs-container input[type="radio"] { display: none; }
  .tabs-container label { flex: 1; text-align: center; padding: 10px; cursor: pointer; font-size: 0.9rem; font-weight: 600; color: #555; border-radius: 25px; transition: all 0.2s ease; }
  .tabs-container input[id="r1"]:checked ~ label[for="r1"],
  .tabs-container input[id="r2"]:checked ~ label[for="r2"] { background: #ffffff; color: #111; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08); }
  .field-row { display: flex; gap: 1rem; }
  .field-row .field { flex: 1; }
  .field { display: flex; flex-direction: column; margin-bottom: 1.1rem; position: relative; }
  .field span { font-size: 0.8rem; font-weight: 600; color: #333; margin-bottom: 0.4rem; }
  .field input, .field select { padding: 11px 14px; border: 1px solid #E2E8F0; border-radius: 8px; font-size: 0.9rem; outline: none; transition: border-color 0.2s; background: #fff; }
  .field input:focus, .field select:focus { border-color: #00A896; }
  .field .show-pass { position: absolute; right: 14px; top: 33px; font-size: 0.8rem; color: #00A896; cursor: pointer; font-weight: 600; border: none; background: none; padding: 0; }
  .field.error-border input { border-color: #E53E3E !important; }
  .err-msg { color: #E53E3E; font-size: 0.78rem; margin-top: 0.35rem; font-weight: 500; }
  .btn-submit { width: 100%; padding: 13px; background: #00A896; color: white; border: none; border-radius: 30px; font-size: 0.95rem; font-weight: 700; cursor: pointer; margin-top: 0.8rem; box-shadow: 0 4px 14px rgba(0, 168, 150, 0.35); transition: background 0.2s; }
  .btn-submit:hover { background: #008F80; }
  .footer-text { text-align: center; margin-top: 1.4rem; font-size: 0.85rem; color: #666; }
  .footer-text a { color: #00A896; text-decoration: none; font-weight: 700; }
  @media (max-width: 600px) { .field-row { flex-direction: column; gap: 0; } }
</style>

<form method="post" class="reg-card" id="regForm">
  <h2>Buat akun baru</h2>
  <p class="subtitle">Peran tidak dapat diubah setelah mendaftar.</p>

  <div class="tabs-container">
    <input type="radio" name="role" id="r1" value="penumpang" <?= $role==='penumpang'?'checked':'' ?>>
    <label for="r1">Penumpang</label>

    <input type="radio" name="role" id="r2" value="driver" <?= $role==='driver'?'checked':'' ?>>
    <label for="r2">Driver</label>
  </div>

  <div class="field">
    <span>Nama lengkap</span>
    <input name="name" required placeholder="Andini Nur" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
  </div>

  <div class="field-row">
    <div class="field">
      <span>Email</span>
      <input type="email" name="email" placeholder="andini@email.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
    </div>
    <div class="field">
      <span>No. HP</span>
      <input type="tel" name="phone" placeholder="0812 3456 7890" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
    </div>
  </div>

  <div class="drv-only" style="display:none">
    <div class="field-row">
      <div class="field"><span>Merek kendaraan</span>
        <input name="merek" placeholder="Toyota" value="<?= htmlspecialchars($_POST['merek'] ?? '') ?>"></div>
      <div class="field"><span>Model (opsional)</span>
        <input name="model" placeholder="Avanza" value="<?= htmlspecialchars($_POST['model'] ?? '') ?>"></div>
    </div>
    <div class="field-row">
      <div class="field"><span>Plat nomor</span>
        <input name="plate" placeholder="L 1234 AB" value="<?= htmlspecialchars($_POST['plate'] ?? '') ?>"></div>
      <div class="field"><span>Warna</span>
        <input name="warna" placeholder="Hitam" value="<?= htmlspecialchars($_POST['warna'] ?? '') ?>"></div>
    </div>
    <p class="subtitle" style="margin-top:-6px">SATSET melayani kendaraan roda 4.</p>
  </div>

  <div class="field">
    <span>Kata Sandi</span>
    <input type="password" name="password" id="p1" minlength="8" required placeholder="••••••••">
    <button type="button" class="show-pass" onclick="togglePass('p1')">Lihat</button>
  </div>

  <div class="field <?= $error ? 'error-border' : '' ?>">
    <span>Ulangi Kata Sandi</span>
    <input type="password" name="password2" id="p2" minlength="8" required placeholder="••••••">
    <?php if ($error): ?>
      <div class="err-msg"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
  </div>

  <button class="btn-submit" type="submit">Daftar</button>
  <p class="footer-text">Sudah punya akun? <a href="<?= base_url('akses/masuk.php') ?>"><b>Masuk</b></a></p>
</form>

<script>
(function(){
  var f=document.getElementById('regForm'), box=f.querySelector('.drv-only');
  function sync(){ box.style.display = f.role.value==='driver' ? 'block':'none'; }
  f.querySelectorAll('input[name=role]').forEach(function(r){r.addEventListener('change',sync)}); sync();
})();

function togglePass(id) {
  var x = document.getElementById(id);
  x.type = x.type === "password" ? "text" : "password";
}
</script>
<?php auth_page_bottom(); ?>