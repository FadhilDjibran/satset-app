<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['admin', 'pengelola']);

if (empty($_SESSION['admin_users'])) {
  $_SESSION['admin_users'] = [
    ['id' => 1, 'name' => 'Budi Santoso',    'role' => 'Driver',    'email' => 'budi@satset.test', 'phone' => '081200000004', 'rating' => '★ 4,9', 'status' => 'Aktif', 'until' => '', 'reason' => ''],
    ['id' => 2, 'name' => 'Siti Aminah',     'role' => 'Driver',    'email' => 'siti@satset.test', 'phone' => '081200000005', 'rating' => 'Baru',  'status' => 'Ditangguhkan s.d. 30-11', 'until' => '30-11-2026', 'reason' => ''],
    ['id' => 3, 'name' => 'Dewi Lestari',    'role' => 'Penumpang', 'email' => 'dewi@satset.test', 'phone' => '081200000002', 'rating' => '★ 4,8', 'status' => 'Aktif', 'until' => '', 'reason' => ''],
    ['id' => 4, 'name' => 'Raka Pratama',    'role' => 'Penumpang', 'email' => 'raka@satset.test', 'phone' => '081200000003', 'rating' => 'Baru',  'status' => 'Aktif', 'until' => '', 'reason' => ''],
    ['id' => 5, 'name' => 'Joko Widodo P.',  'role' => 'Driver',    'email' => 'joko@email.com',   'phone' => '081377712345', 'rating' => '★ 2,1', 'status' => 'Nonaktif', 'until' => '', 'reason' => ''],
  ];
}

$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $act = $_POST['action'] ?? '';
  $uid = (int)($_POST['user_id'] ?? 0);

  if ($act === 'suspend' && $uid > 0) {
    $until  = trim($_POST['until'] ?? '04-12-2026');
    $reason = trim($_POST['reason'] ?? '');
    $shortDate = substr($until, 0, 5) ?: '04-12';
    foreach ($_SESSION['admin_users'] as &$u) {
      if ($u['id'] === $uid) {
        $u['status'] = 'Ditangguhkan s.d. ' . $shortDate;
        $u['until']  = $until;
        $u['reason'] = $reason;
        $flash = 'Akun ' . $u['name'] . ' berhasil ditangguhkan.';
        break;
      }
    }
    unset($u);
  } elseif ($act === 'activate' && $uid > 0) {
    foreach ($_SESSION['admin_users'] as &$u) {
      if ($u['id'] === $uid) {
        $u['status'] = 'Aktif';
        $u['until']  = '';
        $u['reason'] = '';
        $flash = 'Akun ' . $u['name'] . ' kembali diaktifkan.';
        break;
      }
    }
    unset($u);
  }
}

$users = $_SESSION['admin_users'];
$active = 'pengguna';
render_top('Kelola Pengguna', $active);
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
      <h2 class="usr-title">Kelola Pengguna</h2>
      <p class="usr-sub">Lihat, tangguhkan, atau aktifkan kembali akun.</p>
    </div>
    <div class="usr-tools">
      <input type="text" id="usrSearchInput" class="usr-search" placeholder="Cari nama, email, atau No. HP">
      <button type="button" class="role-pill active" data-role="Semua">Semua</button>
      <button type="button" class="role-pill" data-role="Penumpang">Penumpang</button>
      <button type="button" class="role-pill" data-role="Driver">Driver</button>
    </div>
  </div>

  <?php if ($flash): ?>
    <div class="flash-ok"><?= htmlspecialchars($flash) ?></div>
  <?php endif; ?>

  <div class="usr-card">
    <div class="usr-scroll">
      <table class="usr-tbl" id="usersTable">
        <thead>
          <tr>
            <th>Nama</th>
            <th>Peran</th>
            <th>Email</th>
            <th>No. HP</th>
            <th>Rating</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u):
            $isSusp = str_starts_with($u['status'], 'Ditangguhkan');
            $isNon  = $u['status'] === 'Nonaktif';$sCls   = $isSusp ? 'st-susp' : ($isNon ? 'st-non' : 'st-aktif');
          ?>
            <tr data-role="<?= htmlspecialchars($u['role']) ?>" data-search="<?= htmlspecialchars(strtolower($u['name'] . ' ' . $u['email'] . ' ' .$u['phone'])) ?>">
              <td><b><?= htmlspecialchars($u['name']) ?></b></td>
              <td><?= htmlspecialchars($u['role']) ?></td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td><?= htmlspecialchars($u['phone']) ?></td>
              <td><?= htmlspecialchars($u['rating']) ?></td>
              <td><span class="st-pill <?= $sCls ?>"><?= htmlspecialchars($u['status']) ?></span></td>
              <td>
                <span class="act-links">
                  <button type="button" class="lnk-detail" onclick="alert('Detail <?= htmlspecialchars(addslashes($u['name'])) ?> · <?= htmlspecialchars($u['role']) ?> (<?= htmlspecialchars($u['email']) ?>)')">Detail</button>
                  <?php if ($isSusp): ?>
                    <span>·</span>
                    <form method="post" style="display:inline;margin:0;">
                      <input type="hidden" name="action" value="activate">
                      <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" class="lnk-act">Aktifkan</button>
                    </form>
                  <?php elseif (!$isNon): ?>
                    <span>·</span>
                    <button type="button" class="lnk-susp" onclick="openSuspendBox(<?= (int)$u['id'] ?>, '<?= htmlspecialchars(addslashes($u['name'])) ?>')">Tangguhkan</button>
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
    <input type="hidden" name="user_id" id="suspendUserId" value="1">
    <h4 id="suspendTitle">Tangguhkan Budi Santoso</h4>
    <div class="sf-field">
      <label for="suspendUntil">Sampai tanggal</label>
      <input type="text" id="suspendUntil" name="until" class="sf-input" value="04-12-2026" required>
    </div>
    <div class="sf-field">
      <label for="suspendReason">Alasan</label>
      <input type="text" id="suspendReason" name="reason" class="sf-input" value="Laporan #21 terbukti" required>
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
  box.style.display = 'block';
}
(function(){
  var searchInp = document.getElementById('usrSearchInput');
  var pills = document.querySelectorAll('.role-pill');
  var rows = document.querySelectorAll('#usersTable tbody tr');
  var activeRole = 'Semua';

  function filterRows() {
    var q = (searchInp.value || '').toLowerCase().trim();
    rows.forEach(function(tr){
      var matchRole = activeRole === 'Semua' || tr.getAttribute('data-role') === activeRole;
      var matchText = !q || tr.getAttribute('data-search').indexOf(q) !== -1;
      tr.style.display = (matchRole && matchText) ? '' : 'none';
    });
  }

  pills.forEach(function(btn){
    btn.addEventListener('click', function(){
      pills.forEach(function(b){ b.classList.remove('active'); });
      btn.classList.add('active');
      activeRole = btn.getAttribute('data-role');
      filterRows();
    });
  });

  if (searchInp) searchInp.addEventListener('input', filterRows);
})();
</script>
<?php render_bottom('', $active); ?>