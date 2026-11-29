<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

$faq = [
  ['Cara memesan dan menawar harga', 'Pilih titik jemput dan tujuan di peta, atur harga dalam rentang wajar, lalu tekan Cari Driver. Tawar-menawar maksimal 3 ronde.'],
  ['Membatalkan pesanan', 'Buka menu Tawaran, lalu tolak semua tawaran atau tekan tombol batal sebelum driver tiba.'],
  ['Pembayaran tunai', 'Saat ini tunai dan e-wallet tersedia. Kamu bisa mengubahnya langsung di halaman Pesan sebelum mencari driver.'],
  ['Rating dan keamanan', 'Setelah perjalanan selesai, kamu bisa memberi rating 1–5 bintang untuk driver atau menggunakan fitur Laporkan jika ada kendala.'],
  ['Cara melapor masalah', 'Tekan tombol "+ Buat Laporan", pilih nomor pesanan dan kategori masalah, lalu kirim laporan untuk ditinjau tim kami.'],
];

// DEMO: simpan laporan baru ke session; ganti dengan query database jika sudah siap
if (empty($_SESSION['reports'])) {
  $_SESSION['reports'] = [
    ['order' => '#21', 'category' => 'Menunggu terlalu lama', 'date' => '25-11-2026', 'status' => 'Ditinjau', 'note' => ''],
    ['order' => '#14', 'category' => 'Sengketa tarif', 'date' => '18-11-2026', 'status' => 'Selesai', 'note' => ''],
    ['order' => '#9',  'category' => 'Perilaku tidak sopan', 'date' => '10-11-2026', 'status' => 'Ditolak', 'note' => ''],
    ['order' => '#3',  'category' => 'Lainnya', 'date' => '02-11-2026', 'status' => 'Baru', 'note' => ''],
  ];
}

$reportError = '';
$reportSuccess = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_report') {
  $orderCode = trim($_POST['order_code'] ?? '');
  $category  = trim($_POST['category'] ?? '');
  $note      = trim($_POST['note'] ?? '');

  if ($orderCode === '' || $category === '') {
    $reportError = 'Nomor pesanan dan kategori wajib diisi.';
  } else {
    if ($orderCode[0] !== '#') {
      $orderCode = '#' . $orderCode;
    }
    array_unshift($_SESSION['reports'], [
      'order'    => $orderCode,
      'category' => $category,
      'date'     => date('d-m-Y'),
      'status'   => 'Baru',
      'note'     => $note,
    ]);
    $reportSuccess = true;
  }
}

$reports = $_SESSION['reports'];
$active = 'bantuan';
render_top('Bantuan', $active);
?>
<style>
  .help-wrap { max-width: 1180px; margin: 0 auto; padding: 32px 24px 48px; }
  .help-grid { display: grid; grid-template-columns: 390px 1fr; gap: 32px; align-items: start; }
  .section-title { margin: 0; font-size: 1.45rem; font-weight: 800; color: #064E47; line-height: 1.25; }
  .section-sub { margin: 4px 0 18px; font-size: 0.85rem; color: #64748B; }
  .faq-list { border: 1px solid #E2E8F0; border-radius: 12px; background: #FFFFFF; overflow: hidden; }
  .faq-item { border-bottom: 1px solid #EEF2F6; }
  .faq-item:last-child { border-bottom: none; }
  .faq-trigger { width: 100%; background: #FFFFFF; border: none; padding: 15px 18px; display: flex; align-items: center; justify-content: space-between; gap: 12px; text-align: left; cursor: pointer; font-size: 0.9rem; font-weight: 700; color: #0F172A; }
  .faq-trigger:hover { background: #F8FAFC; }
  .faq-sign { color: #00A896; font-size: 1.05rem; font-weight: 700; line-height: 1; flex-shrink: 0; }
  .faq-panel { display: none; padding: 0 18px 15px; font-size: 0.83rem; line-height: 1.55; color: #475569; }
  .faq-item.open .faq-panel { display: block; }
  .reports-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
  .reports-head .section-sub { margin-bottom: 0; }
  .btn-add-report { background: #00A896; color: #FFFFFF; border: none; border-radius: 10px; padding: 10px 16px; font-size: 0.85rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 168, 150, 0.22); transition: background 0.15s ease; white-space: nowrap; }
  .btn-add-report:hover { background: #008F80; }
  .report-form-box { display: none; background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 12px; padding: 16px 18px; margin-bottom: 16px; }
  .report-form-box.open { display: block; }
  .report-form-grid { display: grid; grid-template-columns: 140px 1fr; gap: 12px; margin-bottom: 12px; }
  .report-field label { display: block; font-size: 0.78rem; font-weight: 700; color: #0F172A; margin-bottom: 5px; }
  .report-field input, .report-field select, .report-field textarea { width: 100%; padding: 9px 12px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 0.84rem; color: #0F172A; box-sizing: border-box; background: #FFFFFF; }
  .report-form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; }
  .btn-cancel-report { background: #F1F5F9; color: #475569; border: none; border-radius: 8px; padding: 8px 14px; font-size: 0.82rem; font-weight: 700; cursor: pointer; }
  .btn-save-report { background: #064E47; color: #FFFFFF; border: none; border-radius: 8px; padding: 8px 16px; font-size: 0.82rem; font-weight: 700; cursor: pointer; }
  .report-card { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03); }
  .report-scroll { width: 100%; overflow-x: auto; }
  .report-table { width: 100%; border-collapse: collapse; min-width: 540px; font-size: 0.85rem; }
  .report-table thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.8rem; padding: 13px 18px; white-space: nowrap; }
  .report-table tbody td { padding: 15px 18px; border-bottom: 1px solid #F1F5F9; color: #1E293B; vertical-align: middle; }
  .report-table tbody tr:last-child td { border-bottom: none; }
  .rep-badge { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 0.75rem; font-weight: 700; white-space: nowrap; }
  .rep-ditinjau { background: #E0F2FE; color: #0369A1; }
  .rep-selesai { background: #DCFCE7; color: #15803D; }
  .rep-ditolak { background: #FEE2E2; color: #B91C1C; }
  .rep-baru { background: #FEF3C7; color: #B45309; }
  .rep-alert-ok { font-size: 0.8rem; color: #15803D; font-weight: 600; margin-bottom: 10px; }
  .rep-alert-err { font-size: 0.8rem; color: #DC2626; font-weight: 600; margin-bottom: 10px; }
  @media (max-width: 920px) { .help-grid { grid-template-columns: 1fr; } .report-form-grid { grid-template-columns: 1fr; } }
</style>

<main class="help-wrap">
  <div class="help-grid">
    <section aria-label="Pusat Bantuan">
      <h3 class="section-title">Pusat Bantuan</h3>
      <p class="section-sub">Panduan singkat memakai SATSET.</p>

      <div class="faq-list" id="faqList">
        <?php foreach ($faq as $idx => $f):
          $isOpen = ($idx === 0);
        ?>
          <div class="faq-item <?= $isOpen ? 'open' : '' ?>">
            <button type="button" class="faq-trigger" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
              <span><?= htmlspecialchars($f[0]) ?></span>
              <span class="faq-sign"><?= $isOpen ? '−' : '+' ?></span>
            </button>
            <div class="faq-panel"><?= htmlspecialchars($f[1]) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section aria-label="Laporan Saya">
      <div class="reports-head">
        <div>
          <h3 class="section-title">Laporan Saya</h3>
          <p class="section-sub">Pantau status laporan yang kamu kirim.</p>
        </div>
        <button type="button" class="btn-add-report" id="btnToggleReport">+ Buat Laporan</button>
      </div>

      <?php if ($reportSuccess): ?>
        <div class="rep-alert-ok">Laporan berhasil dikirim dan tercatat dengan status Baru.</div>
      <?php endif; ?>
      <?php if ($reportError): ?>
        <div class="rep-alert-err"><?= htmlspecialchars($reportError) ?></div>
      <?php endif; ?>

      <form method="post" class="report-form-box <?= $reportError ? 'open' : '' ?>" id="reportFormBox">
        <input type="hidden" name="action" value="create_report">
        <div class="report-form-grid">
          <div class="report-field">
            <label for="orderCode">Pesanan</label>
            <input type="text" id="orderCode" name="order_code" placeholder="#22" required value="<?= htmlspecialchars($_POST['order_code'] ?? '') ?>">
          </div>
          <div class="report-field">
            <label for="reportCategory">Kategori</label>
            <select id="reportCategory" name="category" required>
              <option value="Menunggu terlalu lama">Menunggu terlalu lama</option>
              <option value="Sengketa tarif">Sengketa tarif</option>
              <option value="Perilaku tidak sopan">Perilaku tidak sopan</option>
              <option value="Lainnya">Lainnya</option>
            </select>
          </div>
        </div>
        <div class="report-field">
          <label for="reportNote">Keterangan (opsional)</label>
          <textarea id="reportNote" name="note" rows="2" placeholder="Ceritakan kendala yang dialami..."><?= htmlspecialchars($_POST['note'] ?? '') ?></textarea>
        </div>
        <div class="report-form-actions">
          <button type="button" class="btn-cancel-report" id="btnCancelReport">Batal</button>
          <button type="submit" class="btn-save-report">Kirim Laporan</button>
        </div>
      </form>

      <div class="report-card">
        <div class="report-scroll">
          <table class="report-table">
            <thead>
              <tr>
                <th>Pesanan</th>
                <th>Kategori</th>
                <th>Tanggal</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($reports as $rep):
                $st = $rep['status'];
                $stClass = match ($st) {
                  'Selesai'  => 'rep-selesai',
                  'Ditolak'  => 'rep-ditolak',
                  'Baru'     => 'rep-baru',
                  default    => 'rep-ditinjau',
                };
              ?>
              <tr>
                <td><?= htmlspecialchars($rep['order']) ?></td>
                <td><?= htmlspecialchars($rep['category']) ?></td>
                <td><?= htmlspecialchars($rep['date']) ?></td>
                <td><span class="rep-badge <?= $stClass ?>"><?= htmlspecialchars($st) ?></span></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </div>
</main>

<script>
(function(){
  var triggers = document.querySelectorAll('.faq-trigger');
  triggers.forEach(function(btn){
    btn.addEventListener('click', function(){
      var item = btn.closest('.faq-item');
      var sign = btn.querySelector('.faq-sign');
      var isOpen = item.classList.contains('open');

      document.querySelectorAll('#faqList .faq-item').forEach(function(other){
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

  var toggleBtn = document.getElementById('btnToggleReport');
  var cancelBtn = document.getElementById('btnCancelReport');
  var formBox   = document.getElementById('reportFormBox');
  if (toggleBtn && formBox) {
    toggleBtn.addEventListener('click', function(){
      formBox.classList.toggle('open');
    });
  }
  if (cancelBtn && formBox) {
    cancelBtn.addEventListener('click', function(){
      formBox.classList.remove('open');
    });
  }
})();
</script>
<?php render_bottom('', $active); ?>