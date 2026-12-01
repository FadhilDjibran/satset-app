<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$p = require_login(['penumpang']);
require_once dirname(__DIR__, 2) . '/logika/pesanan.php';
$uid = (int)$p['id_pengguna'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = function_exists('csrf_token') ? csrf_token() : $_SESSION['csrf_token'];

$id = (int)($_GET['id_pesanan'] ?? 0);
if ($id <= 0) {
    $a = pesananAktif($uid, 'penumpang');
    if (!$a) { header('Location: ' . base_url('penumpang/beranda.php')); exit; }
    $id = (int)$a['id'];
}
try {
    $o = ambilDetailPesananPenumpang($uid, $id);
} catch (Throwable $e) {
    header('Location: ' . base_url('penumpang/beranda.php')); exit;
}

// Batalkan pesanan (form biasa dengan token CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    $validCsrf = function_exists('verifikasi_csrf')
        ? verifikasi_csrf($postedToken)
        : hash_equals($csrfToken, $postedToken);

    if (!$validCsrf) {
        http_response_code(403);
        die('Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman.');
    }

    try { batalkanPesananPenumpang($uid, $id); } catch (Throwable $e) { error_log((string)$e); }
    header('Location: ' . base_url('penumpang/beranda.php?batal=1')); exit;
}

// Sudah ada kesepakatan / perjalanan berjalan -> halaman perjalanan
if (!in_array($o['status'], ['mencari_driver', 'dibatalkan', 'kedaluwarsa'], true)) {
    header('Location: ' . base_url('penumpang/perjalanan.php?id_pesanan=' . $id)); exit;
}

$det = $o['detail_pesanan'] ?? [];
$alamatJ = $o['jemput_alamat'] ?: sprintf('%.5f, %.5f', $o['jemput_lat'], $o['jemput_lng']);
$alamatT = $o['tujuan_alamat'] ?: sprintf('%.5f, %.5f', $o['tujuan_lat'], $o['tujuan_lng']);
$total = max(1, strtotime($o['batas_waktu']) - strtotime($o['dibuat_pada']));
$sisa = max(0, strtotime($o['batas_waktu']) - time());

$active = 'tawaran';
render_top('Tawaran Driver', $active);
?>
<main class="app">
  <aside class="panel">
    <div id="banner"></div>
    <div class="head-row">
      <h3 class="title">Tawaran Driver</h3><span class="badge" id="countBadge">0 tawaran</span>
    </div>
    <p class="muted"><?= htmlspecialchars($alamatJ) ?> → <?= htmlspecialchars($alamatT) ?> · <b><?= rp($o['harga_ajuan']) ?></b></p>
    <div class="progress"><i id="progBar" style="animation:none;width:100%"></i></div>
    <div class="muted small right" id="waitLabel">Menunggu tawaran…</div>

    <div id="offerList"></div>

    <form method="post" onsubmit="return confirm('Batalkan pesanan ini?')">
      <input type="hidden" name="action" value="cancel">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
      <button class="btn ghost full" type="submit">Batalkan pesanan</button>
    </form>
  </aside>
  <div id="map" data-mode="offers"></div>
</main>
<?php
$cfg = js_config('SATSET_PESANAN', [
    'id' => $id, 'status' => $o['status'], 'total' => $total, 'sisa' => $sisa,
    'jemput' => [(float)$o['jemput_lat'], (float)$o['jemput_lng']],
    'tujuan' => [(float)$o['tujuan_lat'], (float)$o['tujuan_lng']],
    'rute' => $det['rute_geojson'] ?? null,
    'hargaMin' => (int)($det['harga_min'] ?? 5000), 'hargaMaks' => (int)($det['harga_maks'] ?? 10000000),
    'hargaAjuan' => (int)$o['harga_ajuan'],
]);
render_bottom($cfg . '<script src="' . base_url('statis/skrip/tawaran.js') . '"></script>', $active); ?>