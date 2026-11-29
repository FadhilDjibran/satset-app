<?php
require_once dirname(__DIR__) . '/includes/layout.php';

// Jika sudah login, langsung arahkan ke beranda sesuai peran
if (!empty($_SESSION['user'])) {
  $r = $_SESSION['user']['role'] ?? 'passenger';
  if (in_array($r, ['admin', 'pengelola'], true)) {
    header('Location: ' . base_url('pengelola/dasbor.php')); exit;
  } elseif (in_array($r, ['driver', 'pengemudi'], true)) {
    header('Location: ' . base_url('pengemudi/beranda.php')); exit;
  } else {
    header('Location: ' . base_url('penumpang/beranda.php')); exit;
  }
}

$error    = '';
$identity = '';
$rolePick = $_GET['role'] ?? 'passenger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $identity = trim($_POST['identity'] ?? '');
  $password = $_POST['password'] ?? '';
  $rolePick = $_POST['role'] ?? 'passenger';

  if ($identity === '' || $password === '') {
    $error = 'Email/No. HP dan kata sandi wajib diisi.';
  } else {
    $loggedUser = null;

    // 1. Cek ke database MySQL (tabel `pengguna`) jika koneksi $pdo / $conn tersedia
    if (isset($pdo) && $pdo instanceof PDO) {
      $stmt = $pdo->prepare("SELECT * FROM pengguna WHERE email = ? OR no_hp = ? LIMIT 1");
      $stmt->execute([$identity, $identity]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($row && password_verify($password, $row['password_hash'] ?? ($row['kata_sandi'] ?? ''))) {
        $dbRole = $row['peran'] ?? ($row['role'] ?? $rolePick);
        $status = $row['status'] ?? 'Aktif';

        if (str_starts_with($status, 'Ditangguhkan') || $status === 'Nonaktif') {
          $_SESSION['suspended_info'] = [
            'name'   => $row['nama'] ?? ($row['name'] ?? $identity),
            'status' => $status,
            'reason' => $row['alasan_sanksi'] ?? 'Pelanggaran ketentuan layanan SATSET',
          ];
          header('Location: ' . base_url('akun-ditangguhkan.php')); exit;
        }

        $loggedUser = [
          'id'    => $row['id'],
          'name'  => $row['nama'] ?? ($row['name'] ?? 'Pengguna SATSET'),
          'email' => $row['email'] ?? $identity,
          'phone' => $row['no_hp'] ?? ($row['phone'] ?? ''),
          'role'  => $dbRole,
        ];
      }
    }

    // 2. Fallback akun demo bawaan (termasuk admin@satset.test) jika belum terhubung PDO
    if (!$loggedUser) {
      $demoAccounts = [
        'admin@satset.test' => [
          'id'    => 1,
          'name'  => 'Admin SATSET',
          'email' => 'admin@satset.test',
          'phone' => '081200000001',
          'role'  => 'admin',
          'hash'  => '$2y$10$5jQXTDVUY53BI1K41FM5B.sR9QOlZ40cggqQAx3d8pT14C691Ox/m',
        ],
        'budi@satset.test' => [
          'id'    => 2,
          'name'  => 'Budi Santoso',
          'email' => 'budi@satset.test',
          'phone' => '081200000004',
          'role'  => 'driver',
          'pass'  => '12345678',
        ],
        'dewi@satset.test' => [
          'id'    => 3,
          'name'  => 'Dewi Lestari',
          'email' => 'dewi@satset.test',
          'phone' => '081200000002',
          'role'  => 'passenger',
          'pass'  => '12345678',
        ],
      ];

      $key = strtolower($identity);
      if (isset($demoAccounts[$key])) {
        $acc = $demoAccounts[$key];
        $valid = (!empty($acc['hash']) && password_verify($password, $acc['hash']))
              || (!empty($acc['pass']) && $password === $acc['pass']);
        if ($valid) {
          $loggedUser = [
            'id'    => $acc['id'],
            'name'  => $acc['name'],
            'email' => $acc['email'],
            'phone' => $acc['phone'],
            'role'  => $acc['role'],
          ];
        }
      }
    }

    if ($loggedUser) {
      $_SESSION['user'] = $loggedUser;
      $r = $loggedUser['role'];
      if (in_array($r, ['admin', 'pengelola'], true)) {
        header('Location: ' . base_url('pengelola/dasbor.php')); exit;
      } elseif (in_array($r, ['driver', 'pengemudi'], true)) {
        header('Location: ' . base_url('pengemudi/beranda.php')); exit;
      } else {
        header('Location: ' . base_url('penumpang/beranda.php')); exit;
      }
    } else {
      $error = 'Email/No. HP atau kata sandi tidak cocok.';
    }
  }
}

render_top('Masuk', 'login');
?>
<style>
  .auth-wrap { min-height: calc(100vh - 64px); background: #F4F9F8; display: flex; align-items: center; justify-content: center; padding: 32px 16px; }
  .auth-card { width: 100%; max-width: 420px; background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 18px; padding: 30px 28px; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.04); }
  .auth-title { margin: 0 0 6px; font-size: 1.45rem; font-weight: 800; color: #064E47; }
  .auth-sub { margin: 0 0 22px; font-size: 0.84rem; color: #64748B; }
  .a-field { margin-bottom: 15px; }
  .a-field label { display: block; font-size: 0.8rem; font-weight: 700; color: #0F172A; margin-bottom: 6px; }
  .a-input { width: 100%; padding: 11px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.88rem; color: #0F172A; box-sizing: border-box; outline: none; }
  .a-input:focus { border-color: #00A896; box-shadow: 0 0 0 3px rgba(0, 168, 150, 0.14); }
  .a-row-between { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; font-size: 0.8rem; }
  .a-link { color: #00A896; font-weight: 700; text-decoration: none; }
  .a-link:hover { text-decoration: underline; }
  .btn-auth { width: 100%; padding: 12px 16px; border: none; border-radius: 11px; background: #00A896; color: #FFFFFF; font-size: 0.94rem; font-weight: 700; cursor: pointer; box-shadow: 0 6px 16px rgba(0, 168, 150, 0.24); }
  .btn-auth:hover { background: #008F80; }
  .auth-err { background: #FEE2E2; color: #B91C1C; font-size: 0.8rem; font-weight: 700; padding: 10px 12px; border-radius: 9px; margin-bottom: 14px; }
  .auth-foot { text-align: center; margin-top: 18px; font-size: 0.82rem; color: #64748B; }
</style>

<main class="auth-wrap">
  <form method="post" class="auth-card">
    <h2 class="auth-title">Masuk ke SATSET</h2>
    <p class="auth-sub">Gunakan email atau nomor HP yang terdaftar.</p>

    <?php if ($error): ?>
      <div class="auth-err"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="a-field">
      <label for="loginIdentity">Email atau No. HP</label>
      <input type="text" id="loginIdentity" name="identity" class="a-input" placeholder="contoh: admin@satset.test" value="<?= htmlspecialchars($identity) ?>" required>
    </div>

    <div class="a-field">
      <label for="loginPassword">Kata sandi</label>
      <input type="password" id="loginPassword" name="password" class="a-input" placeholder="••••••••" required>
    </div>

    <div class="a-row-between">
      <span style="color:#64748B;">Penumpang, Driver, atau Admin</span>
      <a href="<?= base_url('lupa-sandi.php') ?>" class="a-link">Lupa sandi?</a>
    </div>

    <button type="submit" class="btn-auth">Masuk</button>

    <div class="auth-foot">
      Belum punya akun? <a href="<?= base_url('register.php') ?>" class="a-link">Daftar sekarang</a>
    </div>
  </form>
</main>
<?php render_bottom('', 'login'); ?>