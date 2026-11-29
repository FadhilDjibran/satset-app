<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['driver', 'pengemudi']);

// DEMO: data statis
$orders = [
  ['name'=>'Andini N.','from'=>'Jl. Margomulyo Indah 1','to'=>'Tunjungan Plaza','dist'=>'2,1 km','bid'=>40000],
  ['name'=>'Dwiq R.','from'=>'Pakuwon Mall','to'=>'Stasiun Gubeng','dist'=>'4,8 km','bid'=>25000],
  ['name'=>'Safri H.','from'=>'Pasar Atom','to'=>'Ciputra World','dist'=>'3,2 km','bid'=>22000],
];

$active = 'beranda';
render_top('Beranda Pengemudi', $active);
?>
<main class="app">
  <aside class="panel">
    <div class="head-row">
      <h3 class="title">Pesanan di sekitar</h3>
      <label class="switch"><input type="checkbox" id="online" checked><span></span><em id="onlineLbl">Online</em></label>
    </div>

    <div style="margin-bottom:12px;">
      <a href="<?= base_url('pengemudi/searah.php') ?>" class="btn ghost full" style="display:block;text-align:center;text-decoration:none;">
        🧭 Aktifkan Mode Searah
      </a>
    </div>

    <div class="stats">
      <div class="card"><small>Pendapatan hari ini</small><b>Rp 185.000</b></div>
      <div class="card"><small>Pesanan</small><b>7</b></div>
    </div>

    <div id="orderList">
    <?php foreach ($orders as $i => $r): ?>
    <article class="card offer <?= $i===0?'hl':'' ?>">
      <div class="offer-top">
        <span class="avatar lg"><?= strtoupper(substr($r['name'],0,2)) ?></span>
        <div class="who"><b><?= htmlspecialchars($r['name']) ?></b><small><?= $r['dist'] ?> dari kamu</small></div>
        <div class="amt"><b><?= rp($r['bid']) ?></b><small class="tag">Tawaran</small></div>
      </div>
      <div class="trip">
        <small><i class="dot a"></i><?= htmlspecialchars($r['from']) ?></small>
        <small><i class="dot b"></i><?= htmlspecialchars($r['to']) ?></small>
      </div>
      <div class="btns three">
        <button class="btn ghost" data-counter="2000">+2.000</button>
        <button class="btn ghost" data-counter="5000">+5.000</button>
        <a class="btn" href="<?= base_url('pengemudi/perjalanan.php') ?>" style="text-align:center;text-decoration:none;">Terima</a>
      </div>
    </article>
    <?php endforeach; ?>
    </div>
  </aside>
  <div id="map" data-mode="driver"></div>
</main>
<?php render_bottom('', $active); ?>