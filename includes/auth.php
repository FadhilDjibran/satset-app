<?php
// ===== Koneksi MySQL (PDO). Database & tabel dibuat otomatis saat pertama dipakai. =====
function db(){
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = require __DIR__ . '/../config.php';
    try {
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$c['name']}`");
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            role ENUM('passenger','driver','admin') NOT NULL,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(20) NULL,
            password_hash VARCHAR(255) NOT NULL,
            plate VARCHAR(15) NULL,
            vehicle ENUM('Motor','Mobil') NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_email_role (email, role),
            KEY idx_phone (phone)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (PDOException $e) {
        http_response_code(500);
        die('<p style="font-family:sans-serif;padding:24px">Koneksi database gagal. Pastikan MySQL menyala dan isi <b>config.php</b> sudah benar.<br><small>'
            . htmlspecialchars($e->getMessage()) . '</small></p>');
    }
    return $pdo;
}

function base_url($path = ''){
    static $base = null;
    if ($base === null) {
        $c = require __DIR__ . '/../config.php';
        $base = rtrim($c['base_url'], '/');
    }
    return $base . ($path ? '/' . ltrim($path, '/') : '');
}

// Cari akun berdasarkan email ATAU no. HP, per peran
function find_user($identity, $role){
    $st = db()->prepare("SELECT id, role, name, email AS identity, password_hash AS hash
                         FROM users WHERE role = ? AND (email = ? OR phone = ?) LIMIT 1");
    $st->execute([$role, strtolower(trim($identity)), trim($identity)]);
    return $st->fetch() ?: null;
}

function email_taken($email, $role){
    $st = db()->prepare("SELECT 1 FROM users WHERE email = ? AND role = ? LIMIT 1");
    $st->execute([strtolower($email), $role]);
    return (bool)$st->fetchColumn();
}

function create_user($role, $name, $email, $phone, $password, $plate = null, $vehicle = null){
    $st = db()->prepare("INSERT INTO users (role, name, email, phone, password_hash, plate, vehicle)
                         VALUES (?, ?, ?, ?, ?, ?, ?)");
    $st->execute([$role, $name, strtolower($email), $phone ?: null,
                  password_hash($password, PASSWORD_DEFAULT), $plate, $vehicle]);
    return (int)db()->lastInsertId();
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