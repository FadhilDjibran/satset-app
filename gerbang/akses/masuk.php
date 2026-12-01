<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once dirname(__DIR__, 2) . '/includes/layout.php';

// Sudah login -> ke dashboard peran masing-masing. Sesi kedaluwarsa -> muat ulang halaman (token baru).
if (isset($_SESSION['pengguna_id'])) {
    header('Location: ' . base_url(penggunaDariSesi() ? 'index.php' : 'akses/masuk.php')); exit;
}

$labelPeran = ['penumpang' => 'penumpang', 'driver' => 'driver', 'admin' => 'pengelola'];
$error = '';
$role  = 'penumpang';
if (isset($_GET['sebagai'], $_GET['akun']) && isset($labelPeran[$_GET['sebagai']], $labelPeran[$_GET['akun']])) {
    $role  = $_GET['sebagai'];
    $error = 'Akun ini terdaftar sebagai ' . $labelPeran[$_GET['akun']] . '. Pilih tab yang sesuai lalu masuk lagi.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedRole = $_POST['role'] ?? 'penumpang';
    $role  = isset($labelPeran[$postedRole]) ? $postedRole : 'penumpang';
    $email = trim($_POST['identity'] ?? '');
    try {
        $hasil = loginPengguna(['email' => $email, 'password' => $_POST['password'] ?? '']);
        if ($hasil === null) {
            $error = 'Email atau kata sandi salah, atau akun tidak aktif.';
        } elseif ($hasil['pengguna']['peran'] !== $role) {
            $akun = $hasil['pengguna']['peran'];
            hapusSesi();
            header('Location: ' . base_url('akses/masuk.php?sebagai=' . $role . '&akun=' . $akun)); exit;
        } else {
            header('Location: ' . base_url('index.php')); exit;
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log((string)$e);
        $error = 'Terjadi kesalahan server. Periksa koneksi database dan berkas .env.';
    }
}
auth_page_top('Masuk');
?>
    <form method="post" class="login-card">
      <div class="logo mobile-only">SATSET</div>
      <h2>Masuk ke akunmu</h2>
      <p class="muted">Lanjut pesan, atau mulai terima orderan.</p>
      <?php if (isset($_GET['registered'])): ?><p class="ok">Akun berhasil dibuat. Silakan masuk.</p><?php endif; ?>
      <?php if (isset($_GET['reset'])): ?><p class="ok">Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.</p><?php endif; ?>

      <div class="tabs three">
        <input type="radio" name="role" id="r1" value="penumpang" <?= $role==='penumpang'?'checked':'' ?>><label for="r1">Penumpang</label>
        <input type="radio" name="role" id="r2" value="driver" <?= $role==='driver'?'checked':'' ?>><label for="r2">Driver</label>
        <input type="radio" name="role" id="r3" value="admin" <?= $role==='admin'?'checked':'' ?>><label for="r3">Pengelola</label>
      </div>

      <label class="field"><span>Email</span>
        <input type="email" name="identity" placeholder="nama@email.com" required value="<?= htmlspecialchars($_POST['identity'] ?? '') ?>"></label>
      <label class="field"><span>Kata sandi</span>
        <input type="password" name="password" placeholder="••••••••" required></label>

      <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
      <div class="row"><label class="check"><input type="checkbox" checked> Ingat saya</label><a href="<?= base_url('akses/lupa-sandi.php') ?>">Lupa sandi?</a></div>
      <button class="btn" type="submit">Masuk</button>
      <p class="muted center">Belum punya akun? <a href="<?= base_url('akses/daftar.php') ?>"><b>Daftar sekarang</b></a></p>
    </form>
<?php auth_page_bottom(); ?>