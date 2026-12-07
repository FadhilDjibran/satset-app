<?php
/**
 * Perintah SQL (PDO): Penghasilan platform dari komisi perjalanan selesai.
 * Modul : Dompet, Admin
 * Peran : -
 * FR    : FR-37
 */

require_once __DIR__ . '/../rangka/koneksi.php';

// Perjalanan selesai beserta komisi yang sudah dipotong dari saldo driver.
// Satu pesanan paling banyak punya satu transaksi komisi (uq_transaksi_komisi_pesanan).
const DASAR_PENGHASILAN = "FROM pesanan p
    JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
    LEFT JOIN transaksi t ON t.id_pesanan = p.id_pesanan AND t.jenis = 'komisi'";

/** Syarat perjalanan selesai dalam periode. Kunci $periode: mulai dan akhir, seperti validasiPeriodeTanggal(). */
function syaratPenghasilan(array $periode): string
{
    $syarat = " WHERE p.status = 'selesai' AND d.waktu_selesai IS NOT NULL";
    if (isset($periode['mulai'])) {
        $syarat .= ' AND d.waktu_selesai >= :mulai';
    }
    if (isset($periode['akhir'])) {
        $syarat .= ' AND d.waktu_selesai <= :akhir';
    }
    return $syarat;
}

function ringkasanPenghasilan(array $periode): array
{
    $perintah = koneksiDatabase()->prepare("SELECT COUNT(*) AS jumlah_perjalanan,
        COALESCE(SUM(p.harga_disepakati), 0) AS total_nilai,
        COALESCE(SUM(t.nominal), 0) AS komisi_diterima,
        COALESCE(SUM(CASE WHEN d.status_komisi = 'tertunda' THEN d.nominal_komisi END), 0) AS komisi_tertunda,
        COUNT(CASE WHEN d.status_komisi = 'tertunda' THEN 1 END) AS jumlah_tertunda "
        . DASAR_PENGHASILAN . syaratPenghasilan($periode));
    $perintah->execute($periode);
    return $perintah->fetch();
}

/**
 * Rincian per hari, per bulan, atau per driver. Nama kelompok sudah divalidasi pemanggil dan
 * ungkapan SQL di bawah berasal dari daftar tetap ini, bukan dari masukan.
 * Mengembalikan ['rincian' => [...], 'total_baris' => n].
 */
function rincianPenghasilan(string $kelompok, array $periode, int $batas, int $offset): array
{
    [$label, $idDriver, $gabung, $kelompokSql, $urut] = match ($kelompok) {
        'harian' => ["DATE_FORMAT(d.waktu_selesai, '%Y-%m-%d')", 'NULL', '',
            "DATE_FORMAT(d.waktu_selesai, '%Y-%m-%d')", 'label DESC'],
        'bulanan' => ["DATE_FORMAT(d.waktu_selesai, '%Y-%m')", 'NULL', '',
            "DATE_FORMAT(d.waktu_selesai, '%Y-%m')", 'label DESC'],
        'driver' => ['u.nama', 'p.id_driver', ' JOIN pengguna u ON u.id_pengguna = p.id_driver',
            'p.id_driver, u.nama', 'komisi_diterima DESC, label ASC'],
    };
    $dasar = DASAR_PENGHASILAN . $gabung . syaratPenghasilan($periode);

    $perintah = koneksiDatabase()->prepare("SELECT {$label} AS label, {$idDriver} AS id_driver,
        COUNT(*) AS jumlah_perjalanan,
        COALESCE(SUM(p.harga_disepakati), 0) AS total_nilai,
        COALESCE(SUM(t.nominal), 0) AS komisi_diterima "
        . $dasar . " GROUP BY {$kelompokSql} ORDER BY {$urut} LIMIT {$batas} OFFSET {$offset}");
    $perintah->execute($periode);
    $rincian = $perintah->fetchAll();

    $jumlah = koneksiDatabase()->prepare("SELECT COUNT(*) FROM (SELECT 1 " . $dasar . " GROUP BY {$kelompokSql}) AS kelompok");
    $jumlah->execute($periode);
    return ['rincian' => $rincian, 'total_baris' => (int) $jumlah->fetchColumn()];
}
