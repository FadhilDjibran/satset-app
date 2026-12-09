<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['driver', 'pengemudi']);
$uid = (int)$pg['id_pengguna'];

$db = koneksiDatabase();

// Helper hitung jarak Haversine (km)
$haversineKm = static function (float $lat1, float $lng1, float $lat2, float $lng2): float {
    $R = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
};

// Ambil pengaturan sistem (radius pencarian & komisi)
$pengaturan = [];
try {
    foreach ($db->query("SELECT kunci, nilai FROM pengaturan")->fetchAll() as $r) {
        $pengaturan[$r['kunci']] = $r['nilai'];
    }
} catch (Throwable $e) {}
// radius_pesanan_km sudah dalam km (seeder: 5)
$radiusCariKm = max(0.5, (float)($pengaturan['radius_pesanan_km'] ?? 5));
$persenKomisi = (float)($pengaturan['persen_komisi'] ?? 10);

// Endpoint internal JSON untuk mengambil daftar pesanan searah dari DB asli
if (($_GET['ajax'] ?? '') === 'pesanan') {
    header('Content-Type: application/json; charset=utf-8');
    $stDrv = $db->prepare("SELECT * FROM driver WHERE id_driver = ?");
    $stDrv->execute([$uid]);
    $drv = $stDrv->fetch() ?: [];

    $tampilkanSemua = (($_GET['semua'] ?? '0') === '1');
    $dLat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : (float)($drv['posisi_lat'] ?? -7.2575);
    $dLng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : (float)($drv['posisi_lng'] ?? 112.7521);
    $hLat = $drv['titik_pulang_lat'] !== null ? (float)$drv['titik_pulang_lat'] : null;
    $hLng = $drv['titik_pulang_lng'] !== null ? (float)$drv['titik_pulang_lng'] : null;

    $sql = "SELECT ps.id_pesanan, ps.jemput_lat, ps.jemput_lng, ps.jemput_alamat,
                   ps.tujuan_lat, ps.tujuan_lng, ps.tujuan_alamat,
                   ps.harga_ajuan, ps.batas_waktu,
                   GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), ps.batas_waktu)) AS sisa_detik,
                   dp.jarak_km, dp.estimasi_menit, dp.tarif_rekomendasi, dp.harga_min, dp.harga_maks,
                   u.nama AS nama_penumpang, vr.rata_rata AS rata_rating_penumpang
            FROM pesanan ps
            JOIN pengguna u ON u.id_pengguna = ps.id_penumpang
            LEFT JOIN detail_pesanan dp ON dp.id_pesanan = ps.id_pesanan
            LEFT JOIN v_rating_pengguna vr ON vr.id_pengguna = ps.id_penumpang
            WHERE ps.status = 'mencari_driver'
              AND ps.batas_waktu > NOW()
              AND ps.id_penumpang <> ?
            ORDER BY ps.dibuat_pada DESC
            LIMIT 40";
    $st = $db->prepare($sql);
    $st->execute([$uid]);
    $rows = $st->fetchAll();

    $hasil = [];
    // Toleransi radius jemput khusus Mode Searah: 2,5x dari radius normal
    $radiusSearahKm = $radiusCariKm * 2.5;

    foreach ($rows as $r) {
        $jLat = (float)$r['jemput_lat'];
        $jLng = (float)$r['jemput_lng'];
        $tLat = (float)$r['tujuan_lat'];
        $tLng = (float)$r['tujuan_lng'];

        $jarakKeJemput = $haversineKm($dLat, $dLng, $jLat, $jLng);
        // Saat mode searah aktif (!$tampilkanSemua), izinkan jarak jemput hingga 2,5x radius
        if (!$tampilkanSemua && $jarakKeJemput > $radiusSearahKm) {
            continue;
        }

        // Filter searah (BR-16): jarak tujuan ke titik pulang < jarak titik jemput ke titik pulang
        if (!$tampilkanSemua && $hLat !== null && $hLng !== null) {
            $jemputKePulang = $haversineKm($jLat, $jLng, $hLat, $hLng);
            $tujuanKePulang = $haversineKm($tLat, $tLng, $hLat, $hLng);
            if ($tujuanKePulang >= $jemputKePulang) {
                continue;
            }
        }

        $hasil[] = [
            'id_pesanan'            => (int)$r['id_pesanan'],
            'nama_penumpang'        => $r['nama_penumpang'],
            'rata_rating_penumpang' => $r['rata_rating_penumpang'] !== null ? (float)$r['rata_rating_penumpang'] : null,
            'jemput_lat'            => $jLat,
            'jemput_lng'            => $jLng,
            'jemput_alamat'         => $r['jemput_alamat'],
            'tujuan_lat'            => $tLat,
            'tujuan_lng'            => $tLng,
            'tujuan_alamat'         => $r['tujuan_alamat'],
            'harga_ajuan'           => (int)$r['harga_ajuan'],
            'harga_min'             => (int)($r['harga_min'] ?? 5000),
            'harga_maks'            => (int)($r['harga_maks'] ?? 10000000),
            'jarak_km'              => round((float)($r['jarak_km'] ?? $haversineKm($jLat, $jLng, $tLat, $tLng)), 1),
            'estimasi_menit'        => (int)($r['estimasi_menit'] ?? 10),
            'jarak_ke_jemput_km'    => round($jarakKeJemput, 1),
            'sisa_detik'            => (int)$r['sisa_detik'],
            'persen_komisi'         => $persenKomisi,
        ];
    }

    echo json_encode(['ok' => true, 'data' => $hasil]);
    exit;
}

// Pastikan baris driver tersedia
$stDrv = $db->prepare("SELECT * FROM driver WHERE id_driver = ?");
$stDrv->execute([$uid]);
$drv = $stDrv->fetch();
if (!$drv) {
    $db->prepare("INSERT INTO driver (id_driver, status_online) VALUES (?, 0)")->execute([$uid]);
    $stDrv->execute([$uid]);
    $drv = $stDrv->fetch();
}

$flash = '';
$error = '';

// Simpan pengaturan Mode Searah & Titik Pulang langsung ke tabel `driver`
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'save_searah') {
        $alamat = trim($_POST['titik_pulang_alamat'] ?? '');
        $lat    = isset($_POST['titik_pulang_lat']) && $_POST['titik_pulang_lat'] !== '' ? (float)$_POST['titik_pulang_lat'] : null;
        $lng    = isset($_POST['titik_pulang_lng']) && $_POST['titik_pulang_lng'] !== '' ? (float)$_POST['titik_pulang_lng'] : null;

        if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            $error = 'Titik pulang belum valid. Ketik alamat yang valid atau klik lokasi rumahmu di peta.';
        } else {
            if ($alamat === '') {
                $alamat = sprintf('%.5f, %.5f', $lat, $lng);
            }
            $upd = $db->prepare(
                "UPDATE driver
                 SET mode_searah_aktif = 1,
                     status_online = 1,
                     titik_pulang_lat = ?,
                     titik_pulang_lng = ?,
                     titik_pulang_alamat = ?,
                     mode_searah_sejak = COALESCE(mode_searah_sejak, NOW())
                 WHERE id_driver = ?"
            );
            $upd->execute([$lat, $lng, mb_substr($alamat, 0, 255), $uid]);
            $flash = 'Mode Searah aktif menuju ' . $alamat . '.';
        }
    } elseif ($act === 'off_searah') {
        $upd = $db->prepare(
            "UPDATE driver
             SET mode_searah_aktif = 0,
                 mode_searah_sejak = NULL
             WHERE id_driver = ?"
        );
        $upd->execute([$uid]);
        header('Location: ' . base_url('pengemudi/beranda.php'));
        exit;
    }

    // Muat ulang data driver terbaru
    $stDrv->execute([$uid]);
    $drv = $stDrv->fetch();
}

$searahAktif = ((int)($drv['mode_searah_aktif'] ?? 0) === 1);
$homeLat     = $drv['titik_pulang_lat'] !== null ? (float)$drv['titik_pulang_lat'] : null;
$homeLng     = $drv['titik_pulang_lng'] !== null ? (float)$drv['titik_pulang_lng'] : null;
$homeAlamat  = (string)($drv['titik_pulang_alamat'] ?? '');
$posLat      = $drv['posisi_lat'] !== null ? (float)$drv['posisi_lat'] : -7.2892;
$posLng      = $drv['posisi_lng'] !== null ? (float)$drv['posisi_lng'] : 112.7344;

$active = 'searah';
render_top('Mode Searah', $active);
?>
<style>
  .sr-split { display: grid; grid-template-columns: 1fr 410px; min-height: calc(100vh - 64px); background: #F4F9F8; }
  .sr-map-pane { position: relative; min-height: 540px; }
  #searahMap { width: 100%; height: 100%; min-height: 540px; z-index: 1; }
  .sr-status-pill { position: absolute; top: 16px; left: 54px; z-index: 500; display: inline-flex; align-items: center; gap: 7px; background: #DCFCE7; color: #15803D; border: 1px solid #BBF7D0; padding: 6px 13px; border-radius: 999px; font-size: 0.76rem; font-weight: 700; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.1); }
  .sr-status-pill.off { background: #FEF3C7; color: #B45309; border-color: #FDE68A; }
  .sr-dot { width: 8px; height: 8px; border-radius: 50%; background: #16A34A; }
  .sr-status-pill.off .sr-dot { background: #D97706; }
  .sr-side { background: #FFFFFF; border-left: 1px solid #E2ECEA; padding: 22px 20px; display: flex; flex-direction: column; gap: 14px; overflow-y: auto; }
  .sr-side-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
  .sr-side-title { margin: 0; font-size: 1.25rem; font-weight: 800; color: #064E47; }
  .sr-count-badge { background: #E6F7F5; color: #0F766E; font-size: 0.74rem; font-weight: 700; padding: 4px 10px; border-radius: 999px; white-space: nowrap; }
  .sr-side-sub { margin: -8px 0 2px; font-size: 0.78rem; color: #64748B; }
  .home-dest-box { border: 1px solid #E2ECEA; border-radius: 12px; padding: 12px 14px; background: #F8FAFC; }
  .hd-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
  .hd-lbl { font-size: 0.72rem; font-weight: 700; color: #64748B; }
  .hd-val { font-size: 0.85rem; font-weight: 800; color: #0F172A; margin-top: 2px; }
  .btn-ubah-home { background: none; border: none; color: #00A896; font-size: 0.8rem; font-weight: 700; cursor: pointer; padding: 0; }
  .home-edit-form { display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #E2E8F0; }
  .home-edit-form.open { display: flex; }
  .home-edit-form input[type="text"] { width: 100%; padding: 9px 11px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 0.83rem; box-sizing: border-box; }
  .home-edit-hint { font-size: 0.73rem; color: #64748B; margin: 0; }
  .btn-simpan-home { padding: 9px 14px; border: none; border-radius: 8px; background: #00A896; color: #FFFFFF; font-weight: 700; font-size: 0.82rem; cursor: pointer; }
  .btn-off-searah { width: 100%; padding: 12px 14px; border-radius: 11px; border: none; background: #064E47; color: #FFFFFF; font-size: 0.86rem; font-weight: 700; cursor: pointer; }
  .sr-flash { background: #DCFCE7; color: #15803D; font-size: 0.78rem; font-weight: 700; padding: 8px 12px; border-radius: 9px; }
  .sr-err { background: #FEE2E2; color: #B91C1C; font-size: 0.78rem; font-weight: 700; padding: 8px 12px; border-radius: 9px; }
  .sr-empty-box { border: 1px dashed #CBD5E1; border-radius: 12px; padding: 22px 16px; text-align: center; background: #F8FAFC; }
  .sr-empty-box p { margin: 0 0 12px; font-size: 0.84rem; color: #475569; }
  .btn-show-all { padding: 9px 16px; border-radius: 9px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-size: 0.82rem; font-weight: 700; cursor: pointer; }
  .btn-show-all:hover { background: #F0FDFA; }
  @media (max-width: 920px) { .sr-split { grid-template-columns: 1fr; } .sr-map-pane, #searahMap { min-height: 360px; } }
</style>

<main class="sr-split">
  <section class="sr-map-pane" aria-label="Peta Mode Searah">
    <span class="sr-status-pill <?= $searahAktif ? '' : 'off' ?>" id="searahPill">
      <i class="sr-dot"></i>
      <span id="searahPillText"><?= $searahAktif ? 'Mode Searah aktif • menuju titik pulang' : 'Mode Searah belum aktif' ?></span>
    </span>
    <div id="searahMap"></div>
  </section>

  <aside class="sr-side">
    <div class="sr-side-top">
      <h2 class="sr-side-title">Pesanan searah</h2>
      <span class="sr-count-badge" id="searahCountBadge">0 pesanan</span>
    </div>
    <p class="sr-side-sub" id="searahSub">Hanya pesanan yang tujuannya lebih dekat ke titik pulangmu.</p>

    <?php if ($flash): ?><div class="sr-flash"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="sr-err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="home-dest-box">
      <div class="hd-top">
        <div>
          <div class="hd-lbl">Titik pulang</div>
          <div class="hd-val" id="homeAddrDisplay"><?= $homeAlamat !== '' ? htmlspecialchars($homeAlamat) : 'Belum ditetapkan (klik peta)' ?></div>
        </div>
        <button type="button" class="btn-ubah-home" id="btnToggleHomeEdit"><?= $homeAlamat !== '' ? 'Ubah' : 'Atur' ?></button>
      </div>

      <form method="post" class="home-edit-form <?= (!$searahAktif || $homeLat === null) ? 'open' : '' ?>" id="searahForm">
        <input type="hidden" name="action" value="save_searah">
        <input type="hidden" name="titik_pulang_lat" id="tujuan_lat" value="<?= $homeLat !== null ? htmlspecialchars((string)$homeLat) : '' ?>">
        <input type="hidden" name="titik_pulang_lng" id="tujuan_lng" value="<?= $homeLng !== null ? htmlspecialchars((string)$homeLng) : '' ?>">
        <input type="text" name="titik_pulang_alamat" id="searahDest" placeholder="Ketik alamat pulang atau klik peta..." value="<?= htmlspecialchars($homeAlamat) ?>" required>
        <p class="home-edit-hint">Tip: Klik langsung pada peta untuk menentukan pin titik pulang.</p>
        <button type="submit" class="btn-simpan-home" id="btnAktifkanSearah">
          <?= $searahAktif ? 'Simpan Titik Pulang' : 'Aktifkan Mode Searah' ?>
        </button>
      </form>
    </div>

    <div id="searahStatus" class="muted small"></div>
    <div id="orderList"></div>

    <?php if ($searahAktif): ?>
      <form method="post" style="margin:0;margin-top:auto;">
        <input type="hidden" name="action" value="off_searah">
        <button type="submit" class="btn-off-searah" id="btnNonaktifkanSearah">Selesai — matikan Mode Searah</button>
      </form>
    <?php endif; ?>
  </aside>
</main>

<?php
$cfg = js_config('SATSET_SEARAH', [
    'aktif'         => $searahAktif,
    'posisi'        => [$posLat, $posLng],
    'tujuan'        => ($homeLat !== null && $homeLng !== null) ? [$homeLat, $homeLng] : null,
    'tujuan_alamat' => $homeAlamat,
    'persen_komisi' => $persenKomisi,
    'ajax_url'      => base_url('pengemudi/searah.php?ajax=pesanan'),
]);
render_bottom($cfg . '<script src="' . base_url('statis/skrip/searah.js') . '"></script>', $active);
?>