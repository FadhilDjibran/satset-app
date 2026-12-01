<?php
/**
 * Panduan bantuan.
 * Modul : Bantuan
 * Peran : Admin (Pengelola)
 * FR    : FR-27
 */


require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['admin', 'pengelola']);

$panduanAdmin = [
  [
    'Alur Peninjauan Laporan Masuk',
    'Buka menu Laporan untuk melihat daftar aduan baru dari penumpang maupun pengemudi. Klik Tinjau pada laporan terkait, periksa kronologi pesanan serta foto bukti yang diunggah, lalu perbarui status menjadi Ditinjau, Selesai, atau Ditolak.'
  ],
  [
    'Pemberian Sanksi & Penangguhan Akun',
    'Jika pelanggaran terbukti pada halaman Tinjau Laporan, tetapkan jenis sanksi (peringatan atau penangguhan sementara/permanen) beserta alasan dan masa berlakunya. Sistem akan mencatat riwayat sanksi dan otomatis membatasi akses akun terlapor.'
  ],
  [
    'Verifikasi Pengemudi & Kendaraan',
    'Pastikan setiap pengemudi baru memiliki data identitas, STNK/plat nomor, serta merek dan warna kendaraan yang valid di menu Pengguna sebelum akun diaktifkan untuk menerima pesanan.'
  ],
  [
    'Pengelolaan Komisi & Saldo Dompet Driver',
    'Setiap perjalanan selesai memotong saldo dompet pengemudi sesuai persentase komisi aktif. Pengemudi dengan saldo di bawah batas minimum komisi tidak dapat menawar atau menerima pesanan sampai melakukan top-up.'
  ],
  [
    'Pengaturan Parameter Sistem',
    'Pengelola dapat menyesuaikan persentase komisi, tarif dasar per kilometer, radius pencarian pengemudi, batas waktu negosiasi, dan radius tiba Mode Searah langsung melalui panel Pengaturan Sistem di halaman Dasbor.'
  ],
];

$active = 'bantuan';
render_top('Panduan Bantuan Pengelola', $active);
?>
<style>
  .adm-help-wrap { max-width: 1120px; margin: 0 auto; padding: 30px 24px 56px; }
  .adm-help-head { margin-bottom: 22px; }
  .adm-help-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .adm-help-sub { margin: 4px 0 0; font-size: 0.85rem; color: #64748B; }
  .adm-help-grid { display: grid; grid-template-columns: 1.45fr 1fr; gap: 24px; align-items: start; }
  .faq-list { border: 1px solid #E2ECEA; border-radius: 14px; background: #FFFFFF; overflow: hidden; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03); }
  .faq-item { border-bottom: 1px solid #EEF2F6; }
  .faq-item:last-child { border-bottom: none; }
  .faq-trigger { width: 100%; background: #FFFFFF; border: none; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; text-align: left; cursor: pointer; font-size: 0.92rem; font-weight: 700; color: #0F172A; }
  .faq-trigger:hover { background: #F8FAFC; }
  .faq-sign { color: #00A896; font-size: 1.1rem; font-weight: 700; line-height: 1; flex-shrink: 0; }
  .faq-panel { display: none; padding: 0 20px 16px; font-size: 0.85rem; line-height: 1.6; color: #475569; }
  .faq-item.open .faq-panel { display: block; }
  .sop-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; padding: 20px 22px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03); }
  .sop-card h4 { margin: 0 0 8px; font-size: 1rem; font-weight: 800; color: #064E47; }
  .sop-card p { margin: 0 0 16px; font-size: 0.84rem; line-height: 1.55; color: #475569; }
  .sop-links { display: flex; flex-direction: column; gap: 10px; }
  .sop-link { display: flex; align-items: center; justify-content: space-between; padding: 11px 14px; border-radius: 10px; background: #F4FBF9; border: 1px solid #CCFBF1; color: #064E47; font-size: 0.85rem; font-weight: 700; text-decoration: none; transition: background 0.15s ease; }
  .sop-link:hover { background: #CCFBF1; }
  @media (max-width: 860px) { .adm-help-grid { grid-template-columns: 1fr; } }
</style>

<main class="adm-help-wrap">
  <div class="adm-help-head">
    <h2 class="adm-help-title">Panduan Pengelola</h2>
    <p class="adm-help-sub">Standar operasional moderasi laporan, verifikasi pengguna, dan parameter sistem SATSET.</p>
  </div>

  <div class="adm-help-grid">
    <section aria-label="SOP Operasional Admin">
      <div class="faq-list" id="adminFaqList">
        <?php foreach ($panduanAdmin as $idx => $item):
          $isOpen = ($idx === 0);
        ?>
          <div class="faq-item <?= $isOpen ? 'open' : '' ?>">
            <button type="button" class="faq-trigger" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
              <span><?= htmlspecialchars($item[0]) ?></span>
              <span class="faq-sign"><?= $isOpen ? '−' : '+' ?></span>
            </button>
            <div class="faq-panel"><?= htmlspecialchars($item[1]) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <aside class="sop-card">
      <h4>Pintasan Modul Pengelola</h4>
      <p>Akses langsung halaman operasional untuk menindaklanjuti antrean moderasi dan pengaturan aplikasi.</p>
      <div class="sop-links">
        <a href="<?= base_url('pengelola/laporan.php') ?>" class="sop-link">
          <span>Tinjau Laporan Masuk</span>
          <span>→</span>
        </a>
        <a href="<?= base_url('pengelola/pengguna.php') ?>" class="sop-link">
          <span>Kelola Akun Penumpang &amp; Driver</span>
          <span>→</span>
        </a>
        <a href="<?= base_url('pengelola/dompet.php') ?>" class="sop-link">
          <span>Pantau Komisi &amp; Saldo Dompet</span>
          <span>→</span>
        </a>
        <a href="<?= base_url('pengelola/dasbor.php#pengaturanSistem') ?>" class="sop-link">
          <span>Ubah Parameter Sistem</span>
          <span>→</span>
        </a>
      </div>
    </aside>
  </div>
</main>

<script>
(function(){
  var triggers = document.querySelectorAll('#adminFaqList .faq-trigger');
  triggers.forEach(function(btn){
    btn.addEventListener('click', function(){
      var item = btn.closest('.faq-item');
      var sign = btn.querySelector('.faq-sign');
      var isOpen = item.classList.contains('open');

      document.querySelectorAll('#adminFaqList .faq-item').forEach(function(other){
        other.classList.remove('open');
        var otherSign = other.querySelector('.faq-sign');
        var otherBtn = other.querySelector('.faq-trigger');
        if (otherSign) otherSign.textContent = '+';
        if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
      });

      if (!isOpen) {
        item.classList.add('open');
        if (sign) sign.textContent = '−';
        btn.setAttribute('aria-expanded', 'true');
      }
    });
  });
})();
</script>
<?php render_bottom('', $active); ?>