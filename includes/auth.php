<?php
/**
 * Jembatan antara halaman web (gerbang/*) dan fondasi backend:
 *  - koneksi & .env  -> rangka/koneksi.php (tabel `pengguna`, bukan `users`)
 *  - sesi & penjaga  -> rangka/sesi.php, rangka/penjaga.php
 *  - login/registrasi-> logika/akun.php
 */
require_once __DIR__ . '/../rangka/muat.php';
require_once __DIR__ . '/../rangka/koneksi.php';
require_once __DIR__ . '/../rangka/sesi.php';
require_once __DIR__ . '/../rangka/penjaga.php';
require_once __DIR__ . '/../logika/akun.php';

/**
 * Alamat dasar (path) folder gerbang/. Dari APP_URL di .env; jika kosong,
 * dideteksi dari SCRIPT_NAME sehingga tidak bergantung nama folder instalasi.
 */
function base_url($path = ''){
    static $base = null;
    if ($base === null) {
        $app = konfigurasiEnv('APP_URL');
        if ($app !== null && $app !== '') {
            $base = rtrim((string) parse_url($app, PHP_URL_PATH), '/');
        } else {
            $script = $_SERVER['SCRIPT_NAME'] ?? '';
            $pos = strpos($script, '/gerbang/');
            $base = $pos === false ? '' : substr($script, 0, $pos + strlen('/gerbang'));
        }
    }
    return $base . ($path ? '/' . ltrim($path, '/') : '');
}

function auth_page_top($title){
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title) ?> — Satset</title>
<link rel="stylesheet" href="<?= base_url('statis/style.css') ?>">
</head>
<body class="login-body">
<div class="login">
  <section class="hero">
    <div class="logo big">SATSET</div>
    <small>Semua Jalan. Semua Satset.</small>
    <h1>Kamu yang tentukan<br>harga, kami yang antar.</h1>
    <p>Ajukan tarif, pilih driver dengan tawaran terbaik, lalu berangkat. Tanpa tarif paksa.</p>
    <div class="feat">
      <div><b>Nego</b><span>Tawar harga</span></div>
      <div><b>Live</b><span>Lacak driver</span></div>
      <div><b>Roda 4</b><span>Motor &amp; mobil</span></div>
    </div>
  </section>
  <section class="form-side">
<?php
}
function auth_page_bottom(){
    echo "  </section>\n</div>\n</body>\n</html>\n";
}