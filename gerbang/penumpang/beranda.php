<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$p = require_login(['penumpang']);

// Pesanan yang masih berjalan -> tawarkan untuk melanjutkan (satu penumpang hanya boleh punya satu pesanan aktif)
$aktif = pesananAktif((int)$p['id_pengguna'], 'penumpang');
$linkAktif = $aktif ? base_url('penumpang/' . ($aktif['status'] === 'mencari_driver' ? 'tawaran' : 'perjalanan') . '.php?id_pesanan=' . (int)$aktif['id']) : null;

$active = 'beranda';
render_top('Beranda', $active);
?>
<main class="app">
  <aside class="panel">
    <h3 class="title">Mau ke mana hari ini?</h3>
    <p class="muted">Ketik alamat atau klik peta, lalu tentukan sendiri harganya.</p>

    <?php if ($linkAktif): ?>
      <div class="banner ok" style="display:flex;flex-direction:row;justify-content:space-between;align-items:center;gap:8px">
        <span><b>Kamu masih punya pesanan aktif</b></span>
        <a href="<?= $linkAktif ?>" style="color:#fff;font-weight:700;text-decoration:underline">Lihat</a>
      </div>
    <?php endif; ?>
    <?php if (isset($_GET['batal'])): ?><p class="ok">Pesanan dibatalkan.</p><?php endif; ?>

    <form method="post" id="orderForm" onsubmit="return false">
      <div class="card route">
        <label class="loc"><i class="dot a"></i>
          <span><small>Jemput <button type="button" id="useMyLoc" class="pill-static" style="border:0;padding:2px 8px;margin-left:6px">📍 Lokasiku</button></small>
            <input name="pickup" placeholder="Ketik alamat atau klik peta" autocomplete="off" required></span></label>
        <label class="loc"><i class="dot b"></i>
          <span><small>Tujuan</small><input name="dest" placeholder="Ketik alamat atau klik peta" autocomplete="off" required></span></label>
      </div>

      <div class="card" style="margin-top:10px">
        <label class="loc">
          <span style="width:100%">
            <small>Catatan untuk driver (opsional)</small>
            <input type="text" name="catatan" id="catatan" maxlength="150" placeholder="Patokan jemput, warna baju, dll. (Dilarang cantumkan no. HP)" autocomplete="off">
            <small id="catatanErr" style="color:#b91c1c;display:none;margin-top:4px">Catatan tidak boleh berisi nomor HP atau kontak.</small>
          </span>
        </label>
      </div>

      <div class="pills">
        <span class="pill-static" id="distLabel">– km</span>
        <span class="pill-static" id="durLabel">– mnt</span>
      </div>

      <div class="card price">
        <small>Tawar harga kamu</small>
        <div class="stepper">
          <button type="button" data-step="-2000">−</button>
          <input type="hidden" name="price" id="price" value="0">
          <strong id="priceLabel">Rp 0</strong>
          <button type="button" data-step="2000" class="plus">+</button>
        </div>
        <div class="hint"><span id="hint">Pilih titik jemput dan tujuan untuk melihat rekomendasi harga.</span></div>
      </div>

      <div class="pay"><span>Bayar: <b>Tunai</b></span></div>
      <button class="btn" type="submit" id="submitBtn" disabled>Cari Driver — Satset</button>
    </form>
  </aside>
  <div id="map" data-mode="route"></div>
</main>
<?php render_bottom('<script src="' . base_url('statis/skrip/peta.js') . '"></script>', $active); ?>