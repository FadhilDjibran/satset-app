<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['admin']);
require_once dirname(__DIR__, 2) . '/logika/pengguna.php';

$flash = '';
$flashErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $act = $_POST['action'] ?? '';
  $uid = (int)($_POST['user_id'] ?? 0);
  if ($uid > 0 && in_array($act, ['suspend', 'activate'], true)) {
    try {
      $target = ambilDetailPengguna($uid);
      if ($target['peran'] === 'admin') {
        $flashErr = 'Akun pengelola tidak dapat diubah dari sini.';
      } elseif ($act === 'suspend') {
        // Dicatat di tabel sanksi: alasan + masa berlaku (BR-29)
        tangguhkanPengguna($uid, (int)$pg['id_pengguna'], trim($_POST['until'] ?? ''), trim($_POST['reason'] ?? ''));
        $flash = 'Akun ' . $target['nama'] . ' berhasil ditangguhkan.';
      } else {
        perbaruiPengguna($uid, ['status_akun' => 'aktif']);
        $flash = 'Akun ' . $target['nama'] . ' kembali diaktifkan.';
      }
    } catch (InvalidArgumentException $e) {
      $flashErr = $e->getMessage();
    } catch (Throwable $e) {
      error_log((string)$e);
      $flashErr = 'Status akun tidak dapat diubah.';
    }
  }
}

$peran = (($_GET['peran'] ?? '') === 'driver') ? 'driver' : 'penumpang';
$statusLabel = ['aktif' => 'Aktif', 'ditangguhkan' => 'Ditangguhkan', 'nonaktif' => 'Nonaktif'];
// Penangguhan yang masa berlakunya sudah habis dipulihkan otomatis sebelum daftar ditampilkan
try { pulihkanPenangguhanKedaluwarsa(); } catch (Throwable $e) { error_log((string)$e); }

$stList = koneksiDatabase()->prepare(
  "SELECT p.id_pengguna, p.nama, p.email, p.nomor_hp, p.status_akun, vr.rata_rata,
          (SELECT COUNT(*) FROM pesanan o WHERE o.id_penumpang = p.id_pengguna) AS jml_pesanan,
          (SELECT CONCAT_WS(' ', k.merek, k.model) FROM kendaraan k WHERE k.id_driver = p.id_pengguna ORDER BY k.id_kendaraan LIMIT 1) AS kendaraan,
          (SELECT k.plat_nomor FROM kendaraan k WHERE k.id_driver = p.id_pengguna ORDER BY k.id_kendaraan LIMIT 1) AS plat
   FROM pengguna p LEFT JOIN v_rating_pengguna vr ON vr.id_pengguna = p.id_pengguna
   WHERE p.peran = ? ORDER BY p.nama LIMIT 300");
$stList->execute([$peran]);
$daftar = $stList->fetchAll();
$ids = [];
foreach ($daftar as $u) {
  if ($u['status_akun'] === 'ditangguhkan') $ids[] = (int)$u['id_pengguna'];
}
$susp = daftarPenangguhanBerlaku($ids);
$users = [];
foreach ($daftar as $u) {
  $id = (int)$u['id_pengguna'];
  $statusKey = $statusLabel[$u['status_akun']] ?? $u['status_akun'];
  $status = $statusKey;
  $reason = '';
  if ($u['status_akun'] === 'ditangguhkan' && isset($susp[$id])) {
    $reason = $susp[$id]['alasan'];
    $status .= ' s.d. ' . date('d-m-Y', strtotime($susp[$id]['waktu_berakhir']));
  }
  $users[] = [
    'id'        => $id,
    'name'      => $u['nama'],
    'email'     => $u['email'],
    'phone'     => $u['nomor_hp'],
    'rating'    => $u['rata_rata'] !== null ? '★ ' . str_replace('.', ',', number_format((float)$u['rata_rata'], 1)) : 'Baru',
    'status'    => $status,
    'statusKey' => $statusKey,
    'reason'    => $reason,
    'pesanan'   => (int)$u['jml_pesanan'],
    'kendaraan' => $u['kendaraan'] ? trim($u['kendaraan'] . ' · ' . $u['plat']) : '–',
  ];
}
$judul  = $peran === 'driver' ? 'Kelola Driver' : 'Kelola Penumpang';
$active = $peran === 'driver' ? 'kelola_driver' : 'kelola_penumpang';

render_top($judul, $active);
?>
<style>
  .usr-wrap { max-width: 1180px; margin: 0 auto; padding: 30px 24px 80px; position: relative; }
  .usr-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
  .usr-title { margin: 0; font-size: 1.5rem; font-weight: 800; color: #064E47; }
  .usr-sub { margin: 4px 0 0; font-size: 0.84rem; color: #64748B; }
  .usr-tools { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
  .usr-search { padding: 9px 14px; border: 1px solid #CBD5E1; border-radius: 10px; font-size: 0.84rem; min-width: 230px; outline: none; }
  .usr-search:focus { border-color: #00A896; }
  .role-pill { border: none; background: #E6F7F5; color: #0F766E; font-size: 0.8rem; font-weight: 700; padding: 8px 14px; border-radius: 999px; cursor: pointer; }
  .role-pill.active { background: #00A896; color: #FFFFFF; }
  .usr-card { background: #FFFFFF; border: 1px solid #E2ECEA; border-radius: 14px; overflow: hidden; }
  .usr-scroll { width: 100%; overflow-x: auto; }
  .usr-tbl { width: 100%; border-collapse: collapse; min-width: 820px; font-size: 0.84rem; }
  .usr-tbl thead th { background: #064E47; color: #FFFFFF; text-align: left; font-weight: 700; font-size: 0.78rem; padding: 13px 16px; white-space: nowrap; }
  .usr-tbl tbody td { padding: 15px 16px; border-bottom: 1px solid #F1F5F9; color: #1E293B; vertical-align: middle; }
  .usr-tbl tbody tr:last-child td { border-bottom: none; }
  .rating-cell { white-space: nowrap; font-weight: 500; }
  .st-pill { display: inline-block; padding: 4px 11px; border-radius: 999px; font-size: 0.73rem; font-weight: 700; white-space: nowrap; }
  .st-aktif { background: #DCFCE7; color: #15803D; }
  .st-susp  { background: #FEF3C7; color: #B45309; }
  .st-non   { background: #FEE2E2; color: #B91C1C; }
  .act-links { display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; font-weight: 700; }
  .lnk-detail { color: #00A896; background: none; border: none; padding: 0; font-weight: 700; cursor: pointer; }
  .lnk-susp   { color: #C2410C; background: none; border: none; padding: 0; font-weight: 700; cursor: pointer; }
  .lnk-act    { color: #15803D; background: none; border: none; padding: 0; font-weight: 700; cursor: pointer; }
  .flash-ok { background: #DCFCE7; color: #15803D; font-size: 0.82rem; font-weight: 700; padding: 10px 14px; border-radius: 10px; margin-bottom: 14px; }

  .suspend-float {
    display: none;
    position: fixed;
    right: 28px;
    bottom: 24px;
    width: 330px;
    max-width: calc(100vw - 32px);
    background: #FFFFFF;
    border: 1px solid #E2ECEA;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 14px 36px rgba(15, 23, 42, 0.14);
    z-index: 40;
  }
  .suspend-float h4 { margin: 0 0 14px; font-size: 1rem; font-weight: 800; color: #064E47; }
  .sf-field { margin-bottom: 12px; }
  .sf-field label { display: block; font-size: 0.76rem; font-weight: 700; color: #0F172A; margin-bottom: 5px; }
  .sf-input { width: 100%; padding: 9px 12px; border: 1px solid #CBD5E1; border-radius: 9px; font-size: 0.84rem; box-sizing: border-box; }
  .sf-btns { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 14px; }
  .btn-sf-cancel { padding: 10px; border-radius: 9px; border: 1.5px solid #00A896; background: #FFFFFF; color: #008F80; font-weight: 700; font-size: 0.84rem; cursor: pointer; }
  .btn-sf-submit { padding: 10px; border-radius: 9px; border: none; background: #C2410C; color: #FFFFFF; font-weight: 700; font-size: 0.84rem; cursor: pointer; }
</style>

<main class="usr-wrap">
  <div class="usr-head">
    <div>
      <h2 class="usr-title"><?= htmlspecialchars($judul) ?></h2>
      <p class="usr-sub"><?= $peran === 'driver' ? 'Lihat driver, kendaraannya, dan tangguhkan atau aktifkan kembali akun.' : 'Lihat penumpang, jumlah pesanannya, dan tangguhkan atau aktifkan kembali akun.' ?></p>
    </div>
    <div class="usr-tools">
      <input type="text" id="usrSearchInput" class="usr-search" placeholder="Cari nama, email, atau No. HP">
      <button type="button" class="role-pill active" data-st="Semua">Semua</button>
      <button type="button" class="role-pill" data-st="Aktif">Aktif</button>
      <button type="button" class="role-pill" data-st="Ditangguhkan">Ditangguhkan</button>
      <button type="button" class="role-pill" data-st="Nonaktif">Nonaktif</button>
    </div>
  </div>

  <?php if ($flashErr): ?>
    <div class="flash-ok" style="background:#fee4e2;color:#b42318"><?= htmlspecialchars($flashErr) ?></div>
  <?php endif; ?>
  <?php if ($flash): ?>
    <div class="flash-ok"><?= htmlspecialchars($flash) ?></div>
  <?php endif; ?>

  <div class="usr-card">
    <div class="usr-scroll">
      <table class="usr-tbl" id="usersTable">
        <thead>
          <tr>
            <th>Nama</th>
            <th>Email</th>
            <th>No. HP</th>
            <th><?= $peran === 'driver' ? 'Kendaraan' : 'Pesanan' ?></th>
            <th>Rating</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$users): ?>
            <tr><td colspan="7" style="text-align:center;color:#64748B;padding:22px">Belum ada <?= $peran === 'driver' ? 'driver' : 'penumpang' ?> terdaftar.</td></tr>
          <?php endif; ?>
          <?php foreach ($users as $u):
            $isSusp = $u['statusKey'] === 'Ditangguhkan';
            $isNon  = $u['statusKey'] === 'Nonaktif';
            $sCls   = $isSusp ? 'st-susp' : ($isNon ? 'st-non' : 'st-aktif');
          ?>
            <tr data-st="<?= htmlspecialchars($u['statusKey']) ?>" data-search="<?= htmlspecialchars(strtolower($u['name'] . ' ' . $u['email'] . ' ' . $u['phone'])) ?>">
              <td><b><?= htmlspecialchars($u['name']) ?></b></td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td><?= htmlspecialchars($u['phone']) ?></td>
              <td><?= $peran === 'driver' ? htmlspecialchars($u['kendaraan']) : (int)$u['pesanan'] ?></td>
              <td class="rating-cell"><?= htmlspecialchars($u['rating']) ?></td>
              <td><span class="st-pill <?= $sCls ?>"<?= $u['reason'] !== '' ? ' title="Alasan: ' . htmlspecialchars($u['reason']) . '"' : '' ?>><?= htmlspecialchars($u['status']) ?></span></td>
              <td>
                <span class="act-links">
                  <?php if ($peran === 'driver'): ?>
                    <a class="lnk-detail" style="text-decoration:none" href="<?= base_url('pengelola/laporan-keuangan.php?id_driver=' . (int)$u['id']) ?>">Laporan</a>
                    <span>·</span>
                  <?php endif; ?>
                  <?php if ($isSusp): ?>
                    <form method="post" style="display:inline;margin:0;">
                      <input type="hidden" name="action" value="activate">
                      <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" class="lnk-act">Aktifkan</button>
                    </form>
                  <?php elseif (!$isNon): ?>
                    <button type="button" class="lnk-susp" onclick="openSuspendBox(<?= (int)$u['id'] ?>, '<?= htmlspecialchars(addslashes($u['name'])) ?>')">Tangguhkan</button>
                  <?php else: ?>
                    <span style="color:#94A3B8">–</span>
                  <?php endif; ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <form method="post" class="suspend-float" id="suspendFloatBox">
    <input type="hidden" name="action" value="suspend">
    <input type="hidden" name="user_id" id="suspendUserId" value="">
    <h4 id="suspendTitle">Tangguhkan akun</h4>
    <div class="sf-field">
      <label for="suspendUntil">Sampai tanggal</label>
      <input type="date" id="suspendUntil" name="until" class="sf-input" required>
    </div>
    <div class="sf-field">
      <label for="suspendReason">Alasan</label>
      <input type="text" id="suspendReason" name="reason" class="sf-input" placeholder="Minimal 10 karakter" minlength="10" maxlength="500" required>
    </div>
    <div class="sf-btns">
      <button type="button" class="btn-sf-cancel" onclick="document.getElementById('suspendFloatBox').style.display='none'">Batal</button>
      <button type="submit" class="btn-sf-submit">Tangguhkan</button>
    </div>
  </form>
</main>

<script>
function openSuspendBox(id, name) {
  var box = document.getElementById('suspendFloatBox');
  document.getElementById('suspendUserId').value = id;
  document.getElementById('suspendTitle').textContent = 'Tangguhkan ' + name;
  var until = document.getElementById('suspendUntil');
  var besok = new Date(Date.now() + 86400000);
  until.min = besok.getFullYear() + '-' + String(besok.getMonth() + 1).padStart(2, '0') + '-' + String(besok.getDate()).padStart(2, '0');
  until.value = '';
  document.getElementById('suspendReason').value = '';
  box.style.display = 'block';
}
(function(){
  var searchInp = document.getElementById('usrSearchInput');
  var pills = document.querySelectorAll('.role-pill');
  var rows = document.querySelectorAll('#usersTable tbody tr[data-st]');
  var aktifSt = 'Semua';

  function filterRows() {
    var q = (searchInp.value || '').toLowerCase().trim();
    rows.forEach(function(tr){
      var cocokSt = aktifSt === 'Semua' || tr.getAttribute('data-st') === aktifSt;
      var cocokTeks = !q || tr.getAttribute('data-search').indexOf(q) !== -1;
      tr.style.display = (cocokSt && cocokTeks) ? '' : 'none';
    });
  }
  pills.forEach(function(btn){
    btn.addEventListener('click', function(){
      pills.forEach(function(b){ b.classList.remove('active'); });
      btn.classList.add('active');
      aktifSt = btn.getAttribute('data-st');
      filterRows();
    });
  });
  if (searchInp) searchInp.addEventListener('input', filterRows);
})();
</script>
<?php render_bottom('', $active); ?>