<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

if (empty($_SESSION['order'])) {
    header('Location: ' . base_url('penumpang/pesan.php')); exit;
}
if (empty($_SESSION['accepted'])) {
    header('Location: ' . base_url('penumpang/tawaran.php')); exit;
}

$o   = $_SESSION['order'];
$acc = $_SESSION['accepted'];

$error = '';
$ratingVal = isset($_POST['rating']) ? (int)$_POST['rating'] : 4;
if ($ratingVal < 1 || $ratingVal > 5) {
    $ratingVal = 4;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'submit';

    if ($action === 'skip') {
        unset($_SESSION['order'], $_SESSION['accepted'], $_SESSION['trip_stage'], $_SESSION['driver_note']);
        header('Location: ' . base_url('penumpang/pesan.php?rated=skipped')); exit;
    }

    if ($ratingVal < 1 || $ratingVal > 5) {
        $error = 'Silakan pilih rating bintang 1 sampai 5.';
    } else {
        // DEMO: simpan rating ke session/riwayat. Ganti dengan penyimpanan ke database jika sudah siap.
        $_SESSION['last_rating'] = [
            'driver_id' => $acc['id'] ?? null,
            'driver'    => $acc['name'],
            'rating'    => $ratingVal,
            'price'     => $acc['price'],
            'pickup'    => $o['pickup'],
            'dest'      => $o['dest'],
            'date'      => date('d M Y'),
        ];
        unset($_SESSION['order'], $_SESSION['accepted'], $_SESSION['trip_stage'], $_SESSION['driver_note']);
        header('Location: ' . base_url('penumpang/pesan.php?rated=1')); exit;
    }
}

$firstNameParts = explode(' ', trim($acc['name']));
$firstName      = $firstNameParts[0] ?? $acc['name'];
$initials       = strtoupper(substr($acc['name'], 0, 1)) . strtoupper(substr(strstr($acc['name'], ' ') ?: ' X', 1, 1));
$tripDate       = htmlspecialchars($o['date'] ?? date('d M Y'));

$active = 'perjalanan';
render_top('Beri Rating', $active);
?>
<style>
  .rating-page { min-height: calc(100vh - 64px); background: #F4F9F8; display: flex; align-items: center; justify-content: center; padding: 32px 16px; }
  .rating-card { width: 100%; max-width: 440px; background: #FFFFFF; border: 1px solid #E6F0EE; border-radius: 20px; padding: 32px 28px 28px; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05); text-align: center; }
  .status-pill { display: inline-block; background: #DCFCE7; color: #15803D; font-size: 0.75rem; font-weight: 700; padding: 5px 12px; border-radius: 999px; margin-bottom: 18px; }
  .rating-avatar { width: 56px; height: 56px; border-radius: 50%; background: #CCFBF1; color: #0F766E; font-weight: 800; font-size: 1.05rem; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; }
  .rating-title { margin: 0; font-size: 1.25rem; font-weight: 800; color: #0F172A; line-height: 1.3; }
  .rating-meta { margin: 8px 0 22px; font-size: 0.8rem; color: #64748B; line-height: 1.45; }
  .stars-wrap { display: flex; justify-content: center; gap: 8px; margin-bottom: 10px; }
  .star-btn { background: none; border: none; padding: 2px; cursor: pointer; font-size: 2rem; line-height: 1; color: #CBD5E1; transition: transform 0.12s ease, color 0.12s ease; }
  .star-btn:hover { transform: scale(1.12); }
  .star-btn.active { color: #F59E0B; }
  .rating-caption { font-size: 0.85rem; font-weight: 700; color: #1E293B; margin-bottom: 22px; }
  .btn-rating-submit { width: 100%; padding: 13px 16px; border: none; border-radius: 12px; background: #00A896; color: #FFFFFF; font-size: 0.95rem; font-weight: 700; cursor: pointer; box-shadow: 0 6px 16px rgba(0, 168, 150, 0.25); transition: background 0.2s ease; }
  .btn-rating-submit:hover { background: #008F80; }
  .btn-skip { display: inline-block; margin-top: 14px; background: none; border: none; color: #64748B; font-size: 0.82rem; font-weight: 600; cursor: pointer; padding: 4px 8px; }
  .btn-skip:hover { color: #0F172A; }
  .rating-err { color: #DC2626; font-size: 0.8rem; margin-bottom: 12px; font-weight: 600; }
</style>

<main class="rating-page">
  <form method="post" class="rating-card" id="ratingForm">
    <span class="status-pill">Perjalanan selesai</span>

    <div class="rating-avatar"><?= htmlspecialchars($initials) ?></div>

    <h2 class="rating-title">Bagaimana perjalanan dengan <?= htmlspecialchars($firstName) ?>?</h2>
    <p class="rating-meta">
      <?= htmlspecialchars($o['pickup']) ?> → <?= htmlspecialchars($o['dest']) ?> · <?= rp($acc['price']) ?> · <?= $tripDate ?>
    </p>

    <input type="hidden" name="rating" id="ratingInput" value="<?= $ratingVal ?>">

    <div class="stars-wrap" role="radiogroup" aria-label="Pilih rating 1 sampai 5 bintang">
      <?php for ($s = 1; $s <= 5; $s++): ?>
        <button
          type="button"
          class="star-btn <?= $s <= $ratingVal ? 'active' : '' ?>"
          data-star="<?= $s ?>"
          aria-label="<?= $s ?> bintang"
        >★</button>
      <?php endfor; ?>
    </div>

    <div class="rating-caption" id="ratingCaption"></div>

    <?php if ($error): ?>
      <div class="rating-err"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <button type="submit" name="action" value="submit" class="btn-rating-submit">Kirim Rating</button>

    <div>
      <button type="submit" name="action" value="skip" class="btn-skip" formnovalidate>Lewati</button>
    </div>
  </form>
</main>

<script>
(function(){
  var labels = {
    1: 'Kurang memuaskan',
    2: 'Cukup',
    3: 'Lumayan',
    4: 'Bagus',
    5: 'Sangat memuaskan'
  };
  var input = document.getElementById('ratingInput');
  var caption = document.getElementById('ratingCaption');
  var stars = document.querySelectorAll('.star-btn');

  function renderStars(val) {
    var n = parseInt(val, 10) || 4;
    input.value = n;
    stars.forEach(function(btn){
      var s = parseInt(btn.getAttribute('data-star'), 10);
      btn.classList.toggle('active', s <= n);
    });
    if (caption) {
      caption.textContent = n + ' dari 5 — ' + (labels[n] || 'Bagus');
    }
  }

  stars.forEach(function(btn){
    btn.addEventListener('click', function(){
      renderStars(btn.getAttribute('data-star'));
    });
  });

  renderStars(input.value);
})();
</script>
<?php render_bottom('', $active); ?>