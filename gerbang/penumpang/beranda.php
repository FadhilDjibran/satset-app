<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['order'] = [
        'pickup' => trim($_POST['pickup'] ?? ''),
        'dest'   => trim($_POST['dest'] ?? ''),
        'price'  => max(5000, (int)($_POST['price'] ?? 40000)),
        'type'   => $_POST['type'] ?? 'Motor',
    ];
    unset($_SESSION['accepted']);
    header('Location: ' . base_url('penumpang/tawaran.php')); exit;
}
$o = $_SESSION['order'] ?? ['pickup' => 'Jl. Margomulyo Indah 1', 'dest' => 'Tunjungan Plaza', 'price' => 40000, 'type' => 'Motor'];

$active = 'beranda';
render_top('Beranda', $active);
?>
<main class="app">
  <aside class="panel">
    <h3 class="title">Mau ke mana hari ini?</h3>
    <p class="muted">Pilih lokasi, lalu tentukan sendiri harganya.</p>

    <form method="post" action="<?= base_url('penumpang/pesan.php') ?>" id="orderForm">
      <div class="card route">
        <label class="loc"><i class="dot a"></i>
          <span><small>Jemput</small><input name="pickup" value="<?= htmlspecialchars($o['pickup']) ?>" required></span></label>
        <label class="loc"><i class="dot b"></i>
          <span><small>Tujuan</small><input name="dest" value="<?= htmlspecialchars($o['dest']) ?>" required></span></label>
      </div>

      <div class="pills">
        <label><input type="radio" name="type" value="Motor" <?= $o['type']==='Motor'?'checked':'' ?>><span>Motor</span></label>
        <label><input type="radio" name="type" value="Mobil" <?= $o['type']==='Mobil'?'checked':'' ?>><span>Mobil</span></label>
        <span class="pill-static" id="distLabel">12,4 km</span>
        <span class="pill-static" id="durLabel">± 28 mnt</span>
      </div>

      <div class="card price">
        <small>Tawar harga kamu</small>
        <div class="stepper">
          <button type="button" data-step="-2000">−</button>
          <input type="hidden" name="price" id="price" value="<?= (int)$o['price'] ?>">
          <strong id="priceLabel"><?= rp($o['price']) ?></strong>
          <button type="button" data-step="2000" class="plus">+</button>
        </div>
        <div class="hint"><span>Rekomendasi Rp 38.000 – 45.000</span></div>
      </div>

      <div class="pay"><span>Bayar: <b id="payLabel">Tunai</b></span><a href="#" id="payChange">Ubah</a></div>
      <button class="btn" type="submit">Cari Driver — Satset</button>
    </form>
  </aside>
  <div id="map" data-mode="route"></div>
</main>
<?php render_bottom('', $active); ?>