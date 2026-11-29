<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';

if (!empty($_SESSION['user'])) {
    header('Location: ' . base_url('index.php')); exit;
}

$error = '';
$role = 'passenger';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Mendukung role passenger, driver, maupun admin/pengelola
    $postedRole = $_POST['role'] ?? 'passenger';
    $role = in_array($postedRole, ['passenger', 'driver', 'admin'], true) ? $postedRole : 'passenger';
    
    $id   = trim($_POST['identity'] ?? '');
    $user = find_user($id, $role);
    if ($user && password_verify($_POST['password'] ?? '', $user['hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'       => $user['id'],
            'role'     => $user['role'],
            'name'     => $user['name'],
            'identity' => $user['identity']
        ];
        // Arahkan ke gerbang/index.php agar otomatis dilempar ke folder peran masing-masing
        header('Location: ' . base_url('index.php')); exit;
    }
    $labelRole = $role === 'driver' ? 'driver' : ($role === 'admin' ? 'pengelola' : 'penumpang');
    $error = 'Email/no. HP atau kata sandi salah, atau akun belum terdaftar sebagai ' . $labelRole . '.';
}
auth_page_top('Masuk');
?>
    <form method="post" class="login-card">
      <div class="logo mobile-only">SATSET</div>
      <h2>Masuk ke akunmu</h2>
      <p class="muted">Lanjut pesan, atau mulai terima orderan.</p>
      <?php if (isset($_GET['registered'])): ?><p class="ok">Akun berhasil dibuat. Silakan masuk.</p><?php endif; ?>
      <?php if (isset($_GET['reset'])): ?><p class="ok">Tautan reset kata sandi sudah dikirim.</p><?php endif; ?>

      <div class="tabs">
        <input type="radio" name="role" id="r1" value="passenger" <?= $role==='passenger'?'checked':'' ?>><label for="r1">Penumpang</label>
        <input type="radio" name="role" id="r2" value="driver" <?= $role==='driver'?'checked':'' ?>><label for="r2">Driver</label>
      </div>

      <label class="field"><span>Email atau no. HP</span>
        <input type="text" name="identity" placeholder="nama@email.com" required value="<?= htmlspecialchars($_POST['identity'] ?? '') ?>"></label>
      <label class="field"><span>Kata sandi</span>
        <input type="password" name="password" placeholder="••••••••" required></label>

      <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
      <div class="row"><label class="check"><input type="checkbox" checked> Ingat saya</label><a href="<?= base_url('akses/lupa-sandi.php') ?>">Lupa sandi?</a></div>
      <button class="btn" type="submit">Masuk</button>
      <p class="muted center">Belum punya akun? <a href="<?= base_url('akses/daftar.php') ?>"><b>Daftar sekarang</b></a></p>
    </form>
<?php auth_page_bottom(); ?>