<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
auth_page_top('Lupa sandi');
?>
    <div class="login-card">
      <div class="logo mobile-only">SATSET</div>
      <h2>Lupa kata sandi?</h2>
      <p class="muted">Pengaturan ulang sandi lewat email belum tersedia. Hubungi pengelola SATSET agar akunmu diatur ulang, lalu masuk dengan sandi baru dan ganti lewat menu Profil.</p>
      <a class="btn" href="<?= base_url('akses/masuk.php') ?>">Kembali ke halaman masuk</a>
    </div>
<?php auth_page_bottom();
