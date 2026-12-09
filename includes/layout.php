<?php
require_once __DIR__ . '/auth.php';
mulaiSesi();

function rp($n){ return 'Rp ' . number_format((int)$n, 0, ',', '.'); }

// Nilai peran di DB: penumpang | driver | admin (nilai Inggris lama tetap dikenali)
function role_folder($role){
    return match($role) {
        'driver', 'pengemudi'  => 'pengemudi',
        'admin', 'pengelola'   => 'pengelola',
        default                => 'penumpang',
    };
}

// ===== CSRF: satu token per sesi ($_SESSION['csrf_token'], sama dengan yang dipakai endpoint xhr) =====
function csrf_token(): string {
    mulaiSesi();
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
$__csrf = csrf_token();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals($__csrf, $sent)) {
        http_response_code(419);
        die('<p style="font-family:sans-serif;padding:24px">Sesi formulir kedaluwarsa atau tidak valid. '
          . '<a href="javascript:history.back()">Kembali</a> lalu coba lagi.</p>');
    }
}
// Sisipkan token ke setiap <form method="post"> secara otomatis
ob_start(function ($html) use ($__csrf) {
    return preg_replace(
        '/(<form\b[^>]*\bmethod\s*=\s*["\']post["\'][^>]*>)/i',
        '$1<input type="hidden" name="csrf" value="' . $__csrf . '">',
        $html
    );
});

// Tipe gambar ditentukan dari ISI file (aturan sama dengan rangka/unggahan.php). '' jika bukan JPG/PNG/WebP.
function upload_image_ext($tmp){
    if (!is_string($tmp) || !is_uploaded_file($tmp)) return '';
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $map  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    return (isset($map[$mime]) && @getimagesize($tmp) !== false) ? $map[$mime] : '';
}

/**
 * Penjaga halaman: sesi harus valid, akun masih 'aktif' di DB (rangka/penjaga.php),
 * dan peran sesuai. Mengisi $_SESSION['user'] untuk dipakai halaman.
 */
function require_login($allowed_roles){
    $allowed = (array)$allowed_roles;
    try {
        $p = penggunaDariSesi();
    } catch (Throwable $e) {
        error_log((string)$e);
        http_response_code(503);
        die('<p style="font-family:sans-serif;padding:24px">Layanan belum siap. Periksa koneksi database dan berkas <b>.env</b>.</p>');
    }
    if ($p === null || !in_array($p['peran'], $allowed, true)) {
        header('Location: ' . base_url('akses/masuk.php')); exit;
    }
    $_SESSION['user'] = [
        'id'       => (int)$p['id_pengguna'],
        'name'     => $p['nama'],
        'email'    => $p['email'],
        'identity' => $p['email'],
        'phone'    => $p['nomor_hp'],
        'role'     => $p['peran'],
        'avatar'   => $p['foto_url'] ?? '',
    ];
    return $p;
}

/** Pesanan yang sedang berjalan (belum selesai/batal) milik penumpang atau driver, atau null. */
function pesananAktif(int $idPengguna, string $peran): ?array {
    $kolom = $peran === 'driver' ? 'id_driver' : 'id_penumpang';
    $st = koneksiDatabase()->prepare("SELECT id_pesanan AS id, status FROM pesanan
        WHERE $kolom = ? AND status IN ('mencari_driver','disepakati','menuju_jemput','penumpang_naik','berjalan')
        ORDER BY id_pesanan DESC LIMIT 1");
    $st->execute([$idPengguna]);
    return $st->fetch() ?: null;
}

/** Inisial dari nama (maks. 2 huruf). */
function inisial(string $nama): string {
    $p = preg_split('/\s+/', trim($nama));
    return strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (isset($p[1]) ? mb_substr($p[1], 0, 1) : ''));
}

/** Tulis konfigurasi ke JS dengan aman. */
function js_config(string $nama, array $data): string {
    return '<script>window.' . $nama . ' = ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';</script>';
}

/** Baris riwayat untuk tabel halaman: [tanggal, rute, nama lawan, harga, status, id_pesanan, bisa_rating, bersih|null] */
function baris_riwayat(array $pg, string $lawan): array {
    require_once __DIR__ . '/../logika/perjalanan.php';
    $label = ['selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan', 'kedaluwarsa' => 'Kedaluwarsa'];
    $rows = [];
    foreach (ambilRiwayatPesanan($pg, ['batas' => 100]) as $p) {
        $rows[] = [
            date('d-m-Y H:i', strtotime($p['dibuat_pada'])),
            ($p['jemput_alamat'] ?: 'Titik jemput') . ' → ' . ($p['tujuan_alamat'] ?: 'Tujuan'),
            $p[$lawan]['nama'] ?? '–',
            (int)($p['harga_disepakati'] ?? $p['harga_ajuan']),
            $label[$p['status']] ?? $p['status'],
            (int)$p['id_pesanan'],
            $p['status'] === 'selesai' && empty($p['sudah_memberi_rating']),
            isset($p['detail_pesanan']['pendapatan_bersih']) ? (int)$p['detail_pesanan']['pendapatan_bersih'] : null,
        ];
    }
    return $rows;
}

/** Proses halaman profil (semua peran): ambil profil, simpan nama/HP/foto, ganti kata sandi. Mengembalikan variabel untuk tampilan. */
function proses_profil(array $pg): array {
    require_once __DIR__ . '/../logika/profil.php';
    $uid = (int)$pg['id_pengguna'];
    $r = ['profileMsg' => '', 'profileErr' => '', 'passMsg' => '', 'passErr' => '', 'openPass' => false];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $aksi = $_POST['action'] ?? 'update_profile';
        if ($aksi === 'update_profile') {
            $input = ['nama' => trim($_POST['name'] ?? ''), 'nomor_hp' => preg_replace('/[\s\-().]/', '', $_POST['phone'] ?? '')];
            try {
                $foto = (!empty($_FILES['avatar']['name']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK)
                    ? fotoDariBerkasPengguna(['foto_url' => $_FILES['avatar']]) : null;
                perbaruiProfil($uid, $input, $foto);
                $r['profileMsg'] = 'Perubahan profil berhasil disimpan.';
            } catch (InvalidArgumentException $e) {
                $r['profileErr'] = $e->getMessage();
            } catch (PDOException $e) {
                $r['profileErr'] = $e->getCode() === '23000' ? 'No. HP ini sudah dipakai akun lain.' : 'Profil tidak dapat disimpan.';
                error_log((string)$e);
            } catch (Throwable $e) {
                error_log((string)$e);
                $r['profileErr'] = 'Profil tidak dapat disimpan.';
            }
        } elseif ($aksi === 'change_password') {
            $r['openPass'] = true;
            $lama = $_POST['current_password'] ?? ''; $baru = $_POST['new_password'] ?? ''; $konf = $_POST['confirm_password'] ?? '';
            if ($lama === '' || $baru === '' || $konf === '') {
                $r['passErr'] = 'Semua kolom kata sandi wajib diisi.';
            } elseif (strlen($baru) < 8) {
                $r['passErr'] = 'Kata sandi baru minimal 8 karakter.';
            } elseif ($baru !== $konf) {
                $r['passErr'] = 'Konfirmasi kata sandi tidak sama.';
            } else {
                $row = cariPenggunaUntukLogin($pg['email']);
                if (!$row || !password_verify($lama, $row['kata_sandi_hash'])) {
                    $r['passErr'] = 'Kata sandi saat ini salah.';
                } else {
                    try {
                        perbaruiPengguna($uid, ['password' => $baru]);
                        $r['passMsg'] = 'Kata sandi berhasil diperbarui.'; $r['openPass'] = false;
                    } catch (Throwable $e) {
                        error_log((string)$e); $r['passErr'] = 'Kata sandi tidak dapat diperbarui.';
                    }
                }
            }
        }
    }
    $p  = ambilProfil($uid);
    $rr = $p['ringkasan_rating'] ?? null;
    $r['nameVal']    = $p['nama'];
    $r['phoneVal']   = $p['nomor_hp'];
    $r['emailVal']   = $p['email'];
    $r['avatarPath'] = $p['foto_url'] ?? '';
    $r['ratingSummary'] = ($rr && (int)$rr['jumlah_rating'] > 0)
        ? '★ ' . str_replace('.', ',', (string)round((float)$rr['rata_rata'], 1)) . ' dari ' . (int)$rr['jumlah_rating'] . ' rating'
        : 'Belum ada rating';
    return $r;
}

function nav_items($role){
    $folder = role_folder($role);
    if ($folder === 'pengemudi') {
        return [
            'beranda'    => ['Peta Pesanan', base_url('pengemudi/beranda.php'),  '🗺️'],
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
            'kelola_penumpang' => ['Penumpang', base_url('pengelola/pengguna.php?peran=penumpang'), '👥'],
            'kelola_driver'    => ['Driver',    base_url('pengelola/pengguna.php?peran=driver'),    '🛵'],
            'laporan'  => ['Laporan',  base_url('pengelola/laporan.php'),  '🚨'],
            'dompet'   => ['Dompet',   base_url('pengelola/dompet.php'),   '💰'],
            'penghasilan' => ['Penghasilan', base_url('pengelola/penghasilan.php'), '📈'],
            'riwayat'  => ['Riwayat',  base_url('pengelola/riwayat.php'),  '🕘'],
            'bantuan'  => ['Bantuan',  base_url('pengelola/bantuan.php'),  '❓'],
            'profil'   => ['Profil',   base_url('pengelola/profil.php'),   '👤'],
        ];
    }
    // Default: penumpang
    return [
        'beranda'    => ['Beranda',    base_url('penumpang/beranda.php'),    '🏠'],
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
<meta name="base-url" content="<?= htmlspecialchars(base_url()) ?>">
<meta name="csrf-token" content="<?= htmlspecialchars(csrf_token()) ?>">
<script>
(function(){var t=document.querySelector('meta[name="csrf-token"]').content,f=window.fetch;
window.fetch=function(u,o){o=o||{};var m=(o.method||'GET').toUpperCase();
if(m!=='GET'&&m!=='HEAD'&&!/^https?:\/\//i.test(String(u))){var h=new Headers(o.headers||{});
if(!h.has('X-CSRF-Token'))h.set('X-CSRF-Token',t);o.headers=h;}return f.call(this,u,o);};})();
</script>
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

function nav_utama_hp($folder){
    // Item yang tampil langsung di menu bawah HP; sisanya masuk tombol "Lainnya".
    return match($folder){
        'pengemudi' => ['beranda', 'searah', 'perjalanan', 'dompet'],
        'pengelola' => ['dasbor', 'laporan', 'penghasilan', 'dompet'],
        default     => ['beranda', 'tawaran', 'perjalanan', 'riwayat'],
    };
}

function render_bottom($script = '', $active = ''){
    $u = $_SESSION['user'] ?? null;
    if ($u): $role = $u['role'];
        $items = nav_items($role);
        $utama = nav_utama_hp(role_folder($role));
        $lain = array_diff_key($items, array_flip($utama));
        $lainAktif = isset($lain[$active]);
?>
<nav class="bottom-nav" id="bottomNav">
  <?php foreach ($utama as $k): if (!isset($items[$k])) continue; $it = $items[$k]; ?>
    <a href="<?= $it[1] ?>" class="<?= $active===$k?'on':'' ?>"><span><?= $it[2] ?></span><?= $it[0] ?></a>
  <?php endforeach; ?>
  <button type="button" class="bn-more <?= $lainAktif?'on':'' ?>" id="bnMore" aria-expanded="false" aria-controls="bnSheet"><span>⋯</span>Lainnya</button>
</nav>
<div class="bn-sheet" id="bnSheet" hidden>
  <?php foreach ($lain as $k => $it): ?>
    <a href="<?= $it[1] ?>" class="<?= $active===$k?'on':'' ?>"><span><?= $it[2] ?></span><?= $it[0] ?></a>
  <?php endforeach; ?>
  <a href="<?= base_url('akses/keluar.php') ?>"><span>🚪</span>Keluar</a>
</div>
<script>
(function () {
  var b = document.getElementById('bnMore'), sh = document.getElementById('bnSheet');
  if (!b || !sh) return;
  function tutup() { sh.hidden = true; b.setAttribute('aria-expanded', 'false'); }
  b.addEventListener('click', function (e) {
    e.stopPropagation();
    sh.hidden = !sh.hidden;
    b.setAttribute('aria-expanded', sh.hidden ? 'false' : 'true');
  });
  document.addEventListener('click', function (e) { if (!sh.contains(e.target)) tutup(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });
})();
</script>
<?php endif; ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= base_url('statis/skrip/api.js') ?>"></script>
<script src="<?= base_url('statis/app.js') ?>"></script>
<?= $script ?>
</body>
</html>
<?php
}