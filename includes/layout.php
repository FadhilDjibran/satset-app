<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth.php';

function rp($n){ return 'Rp ' . number_format((int)$n, 0, ',', '.'); }

// Helper untuk menentukan folder role (mendukung value Inggris di DB maupun Indonesia)
function role_folder($role){
    return match($role) {
        'driver', 'pengemudi'  => 'pengemudi',
        'admin', 'pengelola'   => 'pengelola',
        default                => 'penumpang',
    };
}

function require_login($allowed_roles){
    $allowed = (array)$allowed_roles;
    if (empty($_SESSION['user']) || !in_array($_SESSION['user']['role'], $allowed, true)) {
        header('Location: ' . base_url('akses/masuk.php')); exit;
    }
}

function nav_items($role){
    $folder = role_folder($role);
    if ($folder === 'pengemudi') {
        return [
            'beranda'    => ['Beranda',    base_url('pengemudi/beranda.php'),    '🏠'],
            'searah'     => ['Searah',     base_url('pengemudi/searah.php'),     '🧭'],
            'perjalanan' => ['Perjalanan', base_url('pengemudi/perjalanan.php'), '🛵'],
            'dompet'     => ['Dompet',     base_url('pengemudi/dompet.php'),     '💰'],
            'kendaraan'  => ['Kendaraan',  base_url('pengemudi/kendaraan.php'),  '🏍️'],
            'riwayat'    => ['Riwayat',    base_url('pengemudi/riwayat.php'),    '🕘'],
            'bantuan'    => ['Bantuan',    base_url('pengemudi/bantuan.php'),    '❓'],
            'profil'     => ['Profil',     base_url('pengemudi/profil.php'),     '👤'],
        ];
    }
    if ($folder === 'pengelola') {
        return [
            'dasbor'   => ['Dasbor',   base_url('pengelola/dasbor.php'),   '📊'],
            'pengguna' => ['Pengguna', base_url('pengelola/pengguna.php'), '👥'],
            'laporan'  => ['Laporan',  base_url('pengelola/laporan.php'),  '🚨'],
            'dompet'   => ['Dompet',   base_url('pengelola/dompet.php'),   '💰'],
            'riwayat'  => ['Riwayat',  base_url('pengelola/riwayat.php'),  '🕘'],
            'bantuan'  => ['Bantuan',  base_url('pengelola/bantuan.php'),  '❓'],
            'profil'   => ['Profil',   base_url('pengelola/profil.php'),   '👤'],
        ];
    }
    // Default: penumpang
    return [
        'beranda'    => ['Beranda',    base_url('penumpang/beranda.php'),    '🏠'],
        'pesan'      => ['Pesan',      base_url('penumpang/pesan.php'),      '🧭'],
        'tawaran'    => ['Tawaran',    base_url('penumpang/tawaran.php'),    '🛵'],
        'perjalanan' => ['Perjalanan', base_url('penumpang/perjalanan.php'), '📍'],
        'riwayat'    => ['Riwayat',    base_url('penumpang/riwayat.php'),    '🕘'],
        'bantuan'    => ['Bantuan',    base_url('penumpang/bantuan.php'),    '❓'],
        'profil'     => ['Profil',     base_url('penumpang/profil.php'),     '👤'],
    ];
}

function render_top($title, $active = ''){
    $u = $_SESSION['user'] ?? null;
    $role = $u['role'] ?? 'passenger';
    $folder = role_folder($role);
    $home = $folder === 'pengelola' ? base_url('pengelola/dasbor.php') : base_url($folder . '/beranda.php');
    $labelRole = match($folder) {
        'pengemudi' => 'Pengemudi',
        'pengelola' => 'Pengelola',
        default     => 'Penumpang',
    };
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= htmlspecialchars($title) ?> — Satset</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="<?= base_url('statis/style.css') ?>">
</head>
<body>
<header class="top">
  <a class="logo" href="<?= $home ?>">SATSET</a>
  <nav class="nav">
    <?php foreach (nav_items($role) as $k => $it): ?>
      <a href="<?= $it[1] ?>" class="<?= $active===$k?'on':'' ?>"><?= $it[0] ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="top-right">
    <span class="chip"><?= $labelRole ?>
      <span class="avatar"><?= strtoupper(substr($u['name'] ?? 'U', 0, 2)) ?></span></span>
    <a class="btn-out" href="<?= base_url('akses/keluar.php') ?>">Keluar</a>
  </div>
</header>
<?php
}

function render_bottom($script = '', $active = ''){
    $u = $_SESSION['user'] ?? null;
    if ($u): $role = $u['role']; ?>
<nav class="bottom-nav">
  <?php foreach (nav_items($role) as $k => $it): ?>
    <a href="<?= $it[1] ?>" class="<?= $active===$k?'on':'' ?>"><span><?= $it[2] ?></span><?= $it[0] ?></a>
  <?php endforeach; ?>
  <a href="<?= base_url('akses/keluar.php') ?>"><span>🚪</span>Keluar</a>
</nav>
<?php endif; ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= base_url('statis/app.js') ?>"></script>
<?= $script ?>
</body>
</html>
<?php
}