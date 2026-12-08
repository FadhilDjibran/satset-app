<?php
/** Pembantu halaman keuangan (penghasilan admin, laporan keuangan admin & driver). */

/** Periode dari query string: ?periode=7|30|bulan|semua atau ?dari=YYYY-MM-DD&sampai=YYYY-MM-DD */
function kx_periode(): array {
    $hariIni = new DateTimeImmutable('today');
    $valid = static function ($v) {
        $d = is_string($v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    };
    $dari = $valid($_GET['dari'] ?? null);
    $sampai = $valid($_GET['sampai'] ?? null);
    if ($dari || $sampai) {
        $kode = 'custom';
    } else {
        $kode = $_GET['periode'] ?? '30';
        if (!in_array($kode, ['7', '30', 'bulan', 'semua'], true)) $kode = '30';
        if ($kode === '7')      { $dari = $hariIni->modify('-6 days')->format('Y-m-d');  $sampai = $hariIni->format('Y-m-d'); }
        if ($kode === '30')     { $dari = $hariIni->modify('-29 days')->format('Y-m-d'); $sampai = $hariIni->format('Y-m-d'); }
        if ($kode === 'bulan')  { $dari = $hariIni->format('Y-m-01');                     $sampai = $hariIni->format('Y-m-d'); }
    }
    if ($dari && $sampai && $dari > $sampai) { [$dari, $sampai] = [$sampai, $dari]; }
    $fmt = static fn($d) => date('d-m-Y', strtotime($d));
    $label = $kode === 'semua' ? 'Semua waktu'
           : ($dari && $sampai ? $fmt($dari) . ' s.d. ' . $fmt($sampai)
           : ($dari ? 'Sejak ' . $fmt($dari) : 'Sampai ' . $fmt($sampai)));
    return ['kode' => $kode, 'dari' => $dari, 'sampai' => $sampai,
            'mulai' => $dari ? $dari . ' 00:00:00' : null, 'akhir' => $sampai ? $sampai . ' 23:59:59' : null, 'label' => $label];
}

function kx_css(): string {
    return <<<'CSS'
<style>
.kx-wrap{max-width:1180px;margin:0 auto;padding:28px 24px 90px}
.kx-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:18px}
.kx-title{margin:0;font-size:1.5rem;font-weight:800;color:#064E47}
.kx-sub{margin:4px 0 0;font-size:.84rem;color:#64748B}
.kx-back{font-size:.82rem;color:#0F766E;text-decoration:none;font-weight:700}
.kx-filter{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:18px}
.kx-pill{border:1px solid #CBD5E1;background:#fff;color:#334155;border-radius:999px;padding:7px 14px;font-size:.8rem;font-weight:700;text-decoration:none;cursor:pointer}
.kx-pill.on{background:#00A896;border-color:#00A896;color:#fff}
.kx-date{display:flex;gap:6px;align-items:center;margin-left:auto;flex-wrap:wrap}
.kx-date input{padding:7px 10px;border:1px solid #CBD5E1;border-radius:9px;font-size:.8rem}
.kx-btn{background:#00A896;color:#fff;border:0;border-radius:9px;padding:8px 14px;font-size:.8rem;font-weight:700;cursor:pointer;text-decoration:none;display:inline-block}
.kx-btn.ghost{background:#fff;color:#0F766E;border:1px solid #00A896}
.kx-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:18px}
.kx-kpi{background:#fff;border:1px solid #E2ECEA;border-radius:14px;padding:16px 18px}
.kx-kpi small{display:block;color:#64748B;font-size:.78rem;margin-bottom:6px}
.kx-kpi b{font-size:1.45rem;color:#064E47;font-weight:800}
.kx-kpi b.neg{color:#C2410C}
.kx-kpi span{display:block;font-size:.74rem;color:#94A3B8;margin-top:4px}
.kx-card{background:#fff;border:1px solid #E2ECEA;border-radius:14px;padding:18px 20px;margin-bottom:18px}
.kx-card h4{margin:0 0 12px;font-size:1rem;font-weight:800;color:#064E47}
.kx-scroll{overflow-x:auto}
.kx-tbl{width:100%;border-collapse:collapse;font-size:.84rem}
.kx-tbl th{text-align:left;color:#64748B;font-weight:700;font-size:.76rem;padding:8px 10px;border-bottom:1px solid #E2ECEA;white-space:nowrap}
.kx-tbl td{padding:10px;border-bottom:1px solid #F1F5F9;color:#0F172A;vertical-align:middle}
.kx-tbl td.r,.kx-tbl th.r{text-align:right}
.kx-tbl tfoot td{font-weight:800;color:#064E47;border-top:2px solid #E2ECEA;border-bottom:0}
.kx-in{color:#15803D;font-weight:700}.kx-out{color:#C2410C;font-weight:700}
.kx-tag{display:inline-block;padding:3px 9px;border-radius:999px;font-size:.72rem;font-weight:700;background:#E6F7F5;color:#0F766E}
.kx-tag.warn{background:#FEF3C7;color:#B45309}
.kx-bar{height:8px;border-radius:6px;background:#E2F4F1;min-width:80px;overflow:hidden}.kx-bar i{display:block;height:100%;background:#00A896}
.kx-empty{text-align:center;color:#64748B;padding:22px 0}
.kx-tabs{display:flex;gap:6px;border-bottom:1px solid #E2ECEA;margin:0 0 18px}
.kx-tab{padding:10px 18px;font-size:.88rem;font-weight:700;color:#64748B;text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px}
.kx-tab.on{color:#0F766E;border-bottom-color:#00A896}
@media(max-width:800px){.kx-kpis{grid-template-columns:1fr 1fr}.kx-date{margin-left:0}.kx-wrap{padding:20px 14px 90px}}
@media print{.top,.bottom-nav,.kx-filter,.kx-back,.kx-noprint{display:none!important}.kx-wrap{padding:0}}
</style>
CSS;
}

/** Bilah filter periode. $param = parameter tambahan yang dipertahankan (mis. id_driver). */
function kx_filter(array $per, array $param = []): string {
    $url = static fn(array $q) => htmlspecialchars('?' . http_build_query($param + $q));
    $pil = ['7' => '7 hari', '30' => '30 hari', 'bulan' => 'Bulan ini', 'semua' => 'Semua'];
    $h = '<div class="kx-filter">';
    foreach ($pil as $k => $t) {
        $h .= '<a class="kx-pill' . ($per['kode'] === (string)$k ? ' on' : '') . '" href="' . $url(['periode' => $k]) . '">' . $t . '</a>';
    }
    $h .= '<form method="get" class="kx-date">';
    foreach ($param as $k => $v) { $h .= '<input type="hidden" name="' . htmlspecialchars($k) . '" value="' . htmlspecialchars((string)$v) . '">'; }
    $h .= '<input type="date" name="dari" value="' . htmlspecialchars((string)$per['dari']) . '" aria-label="Dari tanggal">'
        . '<span style="color:#64748B">s.d.</span>'
        . '<input type="date" name="sampai" value="' . htmlspecialchars((string)$per['sampai']) . '" aria-label="Sampai tanggal">'
        . '<button class="kx-btn" type="submit">Terapkan</button></form></div>';
    return $h;
}

/** Kirim CSV lalu hentikan skrip (dipanggil sebelum ada keluaran HTML). */
function kx_csv(string $nama, array $judul, array $baris): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nama . '"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, $judul);
    foreach ($baris as $b) { fputcsv($o, $b); }
    fclose($o);
    exit;
}

function kx_label_jenis(string $j): string { return $j === 'topup' ? 'Top-up' : 'Komisi'; }

/**
 * Isi laporan keuangan satu driver (dipakai halaman driver & admin).
 * $d: saldo, ringkas (hasil pendapatanPerjalananSelesai), perjalanan[], transaksi[], per, param[]
 */
function kx_laporan_html(array $d): string {
    $r = $d['ringkas'];
    $topup = $komisi = 0;
    foreach ($d['transaksi'] as $t) { if ($t['jenis'] === 'topup') $topup += (int)$t['nominal']; else $komisi += (int)$t['nominal']; }
    $h = kx_filter($d['per'], $d['param']);
    $h .= '<div class="kx-kpis">'
        . '<div class="kx-kpi"><small>Saldo dompet sekarang</small><b' . ((int)$d['saldo'] < 10000 ? ' class="neg"' : '') . '>' . rp($d['saldo']) . '</b></div>'
        . '<div class="kx-kpi"><small>Pendapatan bersih</small><b>' . rp($r['total_bersih_diketahui'] ?? 0) . '</b><span>dari ' . (int)($r['jumlah_perjalanan'] ?? 0) . ' perjalanan selesai</span></div>'
        . '<div class="kx-kpi"><small>Komisi dipotong</small><b class="neg">' . rp($komisi) . '</b><span>Total komisi perjalanan: ' . rp($r['total_komisi_diketahui'] ?? 0) . '</span></div>'
        . '<div class="kx-kpi"><small>Top-up</small><b>' . rp($topup) . '</b><span>pada periode ini</span></div>'
        . '</div>';
    if (!empty($r['jumlah_tertunda'])) {
        $h .= '<div class="kx-card" style="border-color:#FCD34D;background:#FFFBEB"><b>' . (int)$r['jumlah_tertunda'] . ' komisi tertunda</b> senilai ' . rp($r['nominal_tertunda_diketahui'] ?? 0)
            . ' menunggu saldo dompet cukup.</div>';
    }
    // Perjalanan selesai
    $h .= '<div class="kx-card"><h4>Rincian perjalanan selesai</h4><div class="kx-scroll"><table class="kx-tbl"><thead><tr>'
        . '<th>Selesai</th><th>Pesanan</th><th class="r">Harga</th><th class="r">Komisi</th><th class="r">Bersih</th><th>Komisi</th></tr></thead><tbody>';
    if (!$d['perjalanan']) $h .= '<tr><td colspan="6" class="kx-empty">Belum ada perjalanan selesai pada periode ini.</td></tr>';
    foreach ($d['perjalanan'] as $p) {
        $tag = ['dipotong' => '<span class="kx-tag">Dipotong</span>', 'tertunda' => '<span class="kx-tag warn">Tertunda</span>'][$p['status_komisi']] ?? '<span class="kx-tag warn">Belum</span>';
        $h .= '<tr><td>' . date('d-m-Y H:i', strtotime($p['waktu_selesai'])) . '</td><td>#' . (int)$p['id_pesanan'] . '</td>'
            . '<td class="r">' . rp($p['harga_disepakati']) . '</td><td class="r">' . ($p['nominal_komisi'] === null ? '–' : rp($p['nominal_komisi'])) . '</td>'
            . '<td class="r"><b>' . ($p['pendapatan_bersih'] === null ? '–' : rp($p['pendapatan_bersih'])) . '</b></td><td>' . $tag . '</td></tr>';
    }
    $h .= '</tbody></table></div></div>';
    // Mutasi dompet
    $h .= '<div class="kx-card"><h4>Mutasi dompet</h4><div class="kx-scroll"><table class="kx-tbl"><thead><tr>'
        . '<th>Waktu</th><th>Jenis</th><th>Keterangan</th><th class="r">Nominal</th><th class="r">Saldo sesudah</th></tr></thead><tbody>';
    if (!$d['transaksi']) $h .= '<tr><td colspan="5" class="kx-empty">Belum ada mutasi pada periode ini.</td></tr>';
    foreach ($d['transaksi'] as $t) {
        $in = $t['jenis'] === 'topup';
        $ket = $t['keterangan'] ?: ($in ? 'Top-up saldo' : 'Komisi pesanan #' . (int)$t['id_pesanan']);
        $h .= '<tr><td>' . date('d-m-Y H:i', strtotime($t['dibuat_pada'])) . '</td><td>' . kx_label_jenis($t['jenis']) . '</td><td>' . htmlspecialchars($ket) . '</td>'
            . '<td class="r ' . ($in ? 'kx-in' : 'kx-out') . '">' . ($in ? '+' : '−') . rp($t['nominal']) . '</td><td class="r">' . rp($t['saldo_sesudah']) . '</td></tr>';
    }
    return $h . '</tbody></table></div></div>';
}

/** Baris CSV mutasi dompet. */
function kx_csv_transaksi(array $transaksi): array {
    $baris = [];
    foreach ($transaksi as $t) {
        $baris[] = [date('Y-m-d H:i:s', strtotime($t['dibuat_pada'])), kx_label_jenis($t['jenis']), $t['id_pesanan'] ? '#' . $t['id_pesanan'] : '',
                    ($t['jenis'] === 'topup' ? '' : '-') . (int)$t['nominal'], (int)$t['saldo_sesudah'], (string)($t['keterangan'] ?? '')];
    }
    return $baris;
}

/** Ambil semua baris bertahap (backend membatasi 100 baris per permintaan), maksimal $maks baris. */
function kx_semua(callable $ambil, int $maks = 500): array {
    $hasil = [];
    for ($offset = 0; $offset < $maks; $offset += 100) {
        $baris = $ambil(100, $offset);
        $hasil = array_merge($hasil, $baris);
        if (count($baris) < 100) break;
    }
    return $hasil;
}

/** Sama seperti kx_semua untuk fungsi pendapatan: ['ringkasan' => ..., 'perjalanan' => [...]]. */
function kx_pendapatan(callable $ambil, int $maks = 500): array {
    $hasil = ['ringkasan' => [], 'perjalanan' => []];
    for ($offset = 0; $offset < $maks; $offset += 100) {
        $h = $ambil(100, $offset);
        if ($offset === 0) $hasil['ringkasan'] = $h['ringkasan'];
        $hasil['perjalanan'] = array_merge($hasil['perjalanan'], $h['perjalanan']);
        if (count($h['perjalanan']) < 100) break;
    }
    return $hasil;
}
