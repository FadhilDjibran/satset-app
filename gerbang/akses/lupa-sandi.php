<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';

$error = '';
$terkirim = false;
$tautanLokal = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $tautanLokal = mintaResetSandi($_POST['identity'] ?? '');
        $terkirim = true;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log((string)$e);
        $error = 'Permintaan belum dapat diproses. Coba lagi nanti.';
    }
}
auth_page_top('Lupa sandi');
?>
    <form method="post" class="login-card">
      <div class="logo mobile-only">SATSET</div>
      <h2>Lupa kata sandi?</h2>
      <?php if ($terkirim): ?>
        <p class="ok">Jika email itu terdaftar, tautan atur ulang kata sandi sudah dikirim. Tautan berlaku <?= (int)MASA_BERLAKU_RESET_MENIT ?> menit dan hanya bisa dipakai sekali.</p>
        <?php if ($tautanLokal): ?>
          <p class="muted">Mode lokal (APP_ENV=lokal), server email belum dipakai. Buka tautan ini:<br>
            <a href="<?= htmlspecialchars($tautanLokal) ?>"><?= htmlspecialchars($tautanLokal) ?></a></p>
        <?php endif; ?>
      <?php else: ?>
        <p class="muted">Masukkan email akunmu. Kami kirim tautan untuk membuat kata sandi baru.</p>
        <label class="field"><span>Email</span>
          <input type="email" name="identity" placeholder="nama@email.com" required value="<?= htmlspecialchars($_POST['identity'] ?? '') ?>"></label>
        <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <button class="btn" type="submit">Kirim tautan</button>
      <?php endif; ?>
      <p class="muted center"><a href="<?= base_url('akses/masuk.php') ?>"><b>Kembali ke halaman masuk</b></a></p>
    </form>
<?php auth_page_bottom();
