<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$pg = require_login(['driver']);
require_once dirname(__DIR__, 2) . '/logika/dompet.php';

$dompet  = ambilDompet($pg);
$balance = (int)$dompet['saldo'];
try {
    $mingguan = ambilPendapatanDriver($pg, [
        'tanggal_mulai'   => date('Y-m-d', strtotime('-6 days')),
        'tanggal_selesai' => date('Y-m-d'),
    ])['ringkasan'];
} catch (Throwable $e) {
    $mingguan = [];
}
$weeklyNet  = (int)($mingguan['total_bersih_diketahui'] ?? 0);
$weeklyComm = (int)($mingguan['total_komisi_diketahui'] ?? 0);

// Baris: [tanggal, jenis, keterangan, nominal bertanda, saldo sesudah]
$transactions = [];
foreach (ambilTransaksiDompet($pg, ['batas' => 50]) as $t) {
    $komisi = $t['jenis'] === 'komisi';
    $transactions[] = [
        date('d-m-Y H:i', strtotime($t['dibuat_pada'])),
        $komisi ? 'Komisi' : 'Top-up',
        $t['keterangan'] ?: ($komisi ? 'Pesanan #' . $t['id_pesanan'] : 'Oleh ' . ($t['nama_admin'] ?: 'Admin SATSET')),
        $komisi ? -(int)$t['nominal'] : (int)$t['nominal'],
        (int)$t['saldo_sesudah'],
    ];
}

$active = 'wallet';
render_top('Dompet', $active);
?>
<style>
  .wallet-wrap {
    max-width: 1180px;
    width: 100%;
    box-sizing: border-box;
    margin: 0 auto;
    padding: 32px 24px 56px;
  }
  .wallet-grid {
    display: grid;
    grid-template-columns: 300px minmax(0, 1fr);
    gap: 32px;
    align-items: start;
  }
  .wallet-grid > * {
    min-width: 0;
  }
  .wallet-left-title {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 800;
    color: #064E47;
    line-height: 1.25;
  }
  .wallet-left-sub {
    margin: 4px 0 18px;
    font-size: 0.82rem;
    color: #64748B;
  }
  .balance-hero-card {
    background: #064E47;
    color: #FFFFFF;
    border-radius: 16px;
    padding: 20px 22px;
    box-shadow: 0 8px 20px rgba(6, 78, 71, 0.14);
    margin-bottom: 14px;
  }
  .balance-hero-lbl {
    font-size: 0.78rem;
    color: #A7F3D0;
    margin-bottom: 8px;
  }
  .balance-hero-val {
    font-size: 1.85rem;
    font-weight: 800;
    line-height: 1.15;
    margin-bottom: 14px;
    word-break: break-word;
  }
  .balance-hero-note {
    font-size: 0.74rem;
    color: #D1FAE5;
    opacity: 0.9;
  }
  .stats-pair {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 12px;
    margin-bottom: 14px;
  }
  .mini-stat-card {
    background: #FFFFFF;
    border: 1px solid #E2ECEA;
    border-radius: 14px;
    padding: 14px 14px;
    min-width: 0;
  }
  .mini-stat-lbl {
    font-size: 0.74rem;
    color: #64748B;
    line-height: 1.35;
    margin-bottom: 8px;
  }
  .mini-stat-val {
    font-size: 1.02rem;
    font-weight: 800;
    color: #064E47;
    white-space: nowrap;
  }
  .wallet-warn-box {
    background: #FFFBEB;
    border: 1px solid #FDE68A;
    border-radius: 12px;
    padding: 13px 15px;
    font-size: 0.76rem;
    line-height: 1.5;
    color: #92400E;
  }
  .tx-heading {
    margin: 0 0 18px;
    font-size: 1.35rem;
    font-weight: 800;
    color: #064E47;
    line-height: 1.25;
  }
  .tx-card {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
    max-width: 100%;
  }
  .tx-scroll {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
  .tx-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 620px;
    font-size: 0.84rem;
  }
  .tx-table thead th {
    background: #064E47;
    color: #FFFFFF;
    text-align: left;
    font-weight: 700;
    font-size: 0.78rem;
    padding: 13px 16px;
    white-space: nowrap;
  }
  .tx-table tbody td {
    padding: 15px 16px;
    border-bottom: 1px solid #F1F5F9;
    color: #1E293B;
    vertical-align: middle;
  }
  .tx-table tbody tr:last-child td {
    border-bottom: none;
  }
  .tx-table tbody tr:hover {
    background: #F8FAFC;
  }
  .tx-badge {
    display: inline-block;
    padding: 3px 11px;
    border-radius: 999px;
    font-size: 0.73rem;
    font-weight: 700;
    white-space: nowrap;
  }
  .tx-komisi {
    background: #FEE2E2;
    color: #B91C1C;
  }
  .tx-topup {
    background: #DCFCE7;
    color: #15803D;
  }
  .amt-minus {
    color: #DC2626;
    font-weight: 600;
    white-space: nowrap;
  }
  .amt-plus {
    color: #15803D;
    font-weight: 600;
    white-space: nowrap;
  }
  .col-after {
    color: #0F172A;
    font-weight: 500;
    white-space: nowrap;
  }
  @media (max-width: 920px) {
    .wallet-grid {
      grid-template-columns: minmax(0, 1fr);
      gap: 24px;
    }
  }
  @media (max-width: 520px) {
    .wallet-wrap {
      padding: 20px 14px 48px;
    }
    .stats-pair {
      grid-template-columns: 1fr;
    }
  }
</style>

<main class="wallet-wrap">
  <style>.kx-tabs{display:flex;gap:6px;border-bottom:1px solid #E2ECEA;margin:0 0 16px;overflow-x:auto}.kx-tab{padding:10px 18px;font-size:.88rem;font-weight:700;color:#64748B;text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px;white-space:nowrap}.kx-tab.on{color:#0F766E;border-bottom-color:#00A896}</style>
  <div class="kx-tabs">
    <a class="kx-tab on" href="<?= base_url('pengemudi/dompet.php') ?>">Dompet</a>
    <a class="kx-tab" href="<?= base_url('pengemudi/laporan-keuangan.php') ?>">Laporan Keuangan</a>
  </div>
  <div class="wallet-grid">
    <!-- Kolom Kiri: Ringkasan Dompet -->
    <aside aria-label="Ringkasan Dompet">
      <h2 class="wallet-left-title">Dompet</h2>
      <p class="wallet-left-sub">Komisi dipotong dari saldo saat perjalanan selesai.</p>

      <div class="balance-hero-card">
        <div class="balance-hero-lbl">Saldo saat ini</div>
        <div class="balance-hero-val"><?= rp($balance) ?></div>
        <div class="balance-hero-note">Top-up hanya melalui admin (simulasi).</div>
      </div>

      <div class="stats-pair">
        <div class="mini-stat-card">
          <div class="mini-stat-lbl">Pendapatan bersih<br>minggu ini</div>
          <div class="mini-stat-val"><?= rp($weeklyNet) ?></div>
        </div>
        <div class="mini-stat-card">
          <div class="mini-stat-lbl">Komisi minggu ini</div>
          <div class="mini-stat-val"><?= rp($weeklyComm) ?></div>
        </div>
      </div>

      <div class="wallet-warn-box">
        Bila saldo kurang dari komisi suatu pesanan, kamu tidak dapat menerima atau menawar pesanan itu.
      </div>
    </aside>

    <!-- Kolom Kanan: Riwayat Transaksi -->
    <section aria-label="Riwayat Transaksi">
      <h3 class="tx-heading">Riwayat Transaksi</h3>

      <div class="tx-card">
        <div class="tx-scroll">
          <table class="tx-table">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Jenis</th>
                <th>Keterangan</th>
                <th>Jumlah</th>
                <th>Saldo sesudah</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($transactions as $t):
                [$tgl, $jenis, $ket, $jumlah, $sesudah] = $t;
                $isTopup = strtolower($jenis) === 'top-up';
                $badgeClass = $isTopup ? 'tx-topup' : 'tx-komisi';
                $absFmt = rp(abs((int)$jumlah));
                $jumlahText = ($jumlah < 0 ? '− ' : '+ ') . $absFmt;
                $jumlahClass = $jumlah < 0 ? 'amt-minus' : 'amt-plus';
              ?>
              <tr>
                <td><?= htmlspecialchars($tgl) ?></td>
                <td><span class="tx-badge <?= $badgeClass ?>"><?= htmlspecialchars($jenis) ?></span></td>
                <td><?= htmlspecialchars($ket) ?></td>
                <td class="<?= $jumlahClass ?>"><?= $jumlahText ?></td>
                <td class="col-after"><?= rp((int)$sesudah) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </div>
</main>
<?php render_bottom('', $active); ?>