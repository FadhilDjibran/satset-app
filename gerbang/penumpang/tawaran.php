<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

if (empty($_SESSION['order'])) {
    header('Location: ' . base_url('penumpang/pesan.php')); exit;
}
$o = $_SESSION['order'];

// DEMO: data statis. Ganti dengan data dari database.
$drivers = [
  ['id'=>1,'name'=>'Budi Santoso','rate'=>'4,9','trip'=>'1.240 trip','veh'=>'Honda Vario · L 1234 AB','eta'=>'3 mnt','price'=>$o['price'],'tag'=>'Harga kamu'],
  ['id'=>2,'name'=>'Rina Amelia','rate'=>'4,8','trip'=>'860 trip','veh'=>'Yamaha NMAX · L 5678 CD','eta'=>'5 mnt','price'=>$o['price']+5000,'tag'=>'Lebih tinggi'],
  ['id'=>3,'name'=>'Dimas Hidayat','rate'=>'4,7','trip'=>'540 trip','veh'=>'Honda Beat · L 9012 EF','eta'=>'7 mnt','price'=>$o['price']+8000,'tag'=>'Lebih tinggi'],
];
if (isset($_GET['accept'])) {
    foreach ($drivers as $d) {
        if ($d['id'] === (int)$_GET['accept']) {
            $_SESSION['accepted'] = $d;
            $_SESSION['trip_stage'] = 'pickup';
        }
    }
    header('Location: ' . base_url('penumpang/perjalanan.php')); exit;
}
$acc = $_SESSION['accepted'] ?? null;

$active = 'tawaran';
render_top('Tawaran Driver', $active);
?>
<main class="app">
  <aside class="panel">
    <?php if ($acc): ?>
      <div class="banner ok">
        <b><?= htmlspecialchars($acc['name']) ?> menuju lokasimu</b>
        <span>Tiba sekitar <?= $acc['eta'] ?> · <?= rp($acc['price']) ?></span>
      </div>
    <?php endif; ?>
    <div class="head-row">
      <h3 class="title">Tawaran Driver</h3><span class="badge"><?= count($drivers) ?> tawaran</span>
    </div>
    <p class="muted"><?= htmlspecialchars($o['pickup']) ?> → <?= htmlspecialchars($o['dest']) ?> · <b><?= rp($o['price']) ?></b></p>
    <div class="progress"><i></i></div>
    <div class="muted small right">Menunggu tawaran…</div>

    <?php foreach ($drivers as $i => $d): ?>
    <article class="card offer <?= $i===0?'hl':'' ?>" data-offer>
      <div class="offer-top">
        <span class="avatar lg"><?= strtoupper(substr($d['name'],0,1)) . strtoupper(substr(strstr($d['name'],' ') ?: ' X',1,1)) ?></span>
        <div class="who"><b><?= htmlspecialchars($d['name']) ?></b>
          <small>★ <?= $d['rate'] ?> · <?= $d['trip'] ?></small></div>
        <div class="amt"><b><?= rp($d['price']) ?></b><small class="tag"><?= $d['tag'] ?></small></div>
      </div>
      <small class="muted">🏍 <?= $d['veh'] ?> · <?= $d['eta'] ?></small>
      <div class="btns">
        <button type="button" class="btn ghost" data-dismiss>Tolak</button>
        <a class="btn" href="<?= base_url('penumpang/tawaran.php?accept=' . $d['id']) ?>">Terima</a>
      </div>
    </article>
    <?php endforeach; ?>

    <button class="btn ghost full" type="button">Naikkan tawaran +Rp 2.000</button>
  </aside>
  <div id="map" data-mode="offers"></div>
</main>
<?php render_bottom('', $active); ?>