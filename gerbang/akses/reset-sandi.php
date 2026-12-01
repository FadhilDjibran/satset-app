<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$sah = false;
try {
    $sah = tokenResetMasihSah($token);
} catch (Throwable $e) {
    error_log((string)$e);
    $error = 'Layanan belum siap. Coba lagi nanti.';
}

if ($sah && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        aturUlangSandi($token, (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? ''));
        header('Location: ' . base_url('akses/masuk.php?reset=1')); exit;
    } catch (InvalidArgumentException | TokenResetTidakSah $e) {
        $error = $e->getMessage();
        $sah = tokenResetMasihSah($token);
    } catch (Throwable $e) {
        error_log((string)$e);
        $error = 'Kata sandi belum dapat diubah. Coba lagi nanti.';
    }
}
auth_page_top('Atur ulang sandi');
?>
    <?php if ($sah): ?>
    <form method="post" class="login-card">
      <div class="logo mobile-only">SATSET</div>
      <h2>Buat kata sandi baru</h2>
      <p class="muted">Minimal 8 karakter.</p>
      <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
      <label class="field"><span>Kata sandi baru</span>
        <input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
      <label class="field"><span>Ulangi kata sandi</span>
        <input type="password" name="password2" minlength="8" maxlength="72" autocomplete="new-password" required></label>
      <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
      <button class="btn" type="submit">Simpan kata sandi</button>
    </form>
    <?php else: ?>
    <div class="login-card">
      <div class="logo mobile-only">SATSET</div>
      <h2>Tautan tidak berlaku</h2>
      <p class="err"><?= htmlspecialchars($error ?: 'Tautan atur ulang tidak valid, sudah dipakai, atau sudah kedaluwarsa.') ?></p>
      <a class="btn" href="<?= base_url('akses/lupa-sandi.php') ?>">Minta tautan baru</a>
    </div>
    <?php endif; ?>
<?php auth_page_bottom();
