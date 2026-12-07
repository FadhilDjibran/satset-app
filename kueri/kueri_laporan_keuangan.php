<?php
/**
 * Perintah SQL (PDO): Laporan keuangan per driver.
 * Modul : Dompet
 * Peran : -
 * FR    : FR-38
 */

require_once __DIR__ . '/../rangka/koneksi.php';

/** Driver beserta plat kendaraan aktifnya (kosong bila belum ada kendaraan aktif). */
function cariDriverLaporan(int $idDriver): ?array
{
    $perintah = koneksiDatabase()->prepare("SELECT u.id_pengguna AS id_driver, u.nama, k.plat_nomor
        FROM pengguna u LEFT JOIN kendaraan k ON k.kunci_aktif = u.id_pengguna
        WHERE u.id_pengguna = :id AND u.peran = 'driver'");
    $perintah->execute(['id' => $idDriver]);
    return $perintah->fetch() ?: null;
}

/** Perjalanan selesai milik satu driver dalam periode. Kunci $periode: mulai dan akhir. */
function syaratPerjalananLaporan(array $periode): string
{
    $syarat = " FROM pesanan p JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
        WHERE p.status = 'selesai' AND d.waktu_selesai IS NOT NULL AND p.id_driver = :driver";
    if (isset($periode['mulai'])) {
        $syarat .= ' AND d.waktu_selesai >= :mulai';
    }
    if (isset($periode['akhir'])) {
        $syarat .= ' AND d.waktu_selesai <= :akhir';
    }
    return $syarat;
}

function ringkasanPerjalananDriver(int $idDriver, array $periode): array
{
    $perintah = koneksiDatabase()->prepare("SELECT COUNT(*) AS jumlah_perjalanan,
        COALESCE(SUM(p.harga_disepakati), 0) AS total_harga,
        COALESCE(SUM(d.nominal_komisi), 0) AS komisi,
        COALESCE(SUM(d.pendapatan_bersih), 0) AS pendapatan_bersih,
        COALESCE(SUM(CASE WHEN d.status_komisi = 'tertunda' THEN d.nominal_komisi END), 0) AS komisi_tertunda,
        COUNT(CASE WHEN d.status_komisi = 'tertunda' THEN 1 END) AS jumlah_tertunda"
        . syaratPerjalananLaporan($periode));
    $perintah->execute(['driver' => $idDriver, ...$periode]);
    return $perintah->fetch();
}

function daftarPerjalananLaporan(int $idDriver, array $periode, int $batas, int $offset): array
{
    $perintah = koneksiDatabase()->prepare('SELECT p.id_pesanan, d.waktu_selesai, p.jemput_alamat, p.tujuan_alamat,
        p.harga_disepakati, d.nominal_komisi, d.pendapatan_bersih, d.status_komisi'
        . syaratPerjalananLaporan($periode)
        . " ORDER BY d.waktu_selesai DESC, p.id_pesanan DESC LIMIT {$batas} OFFSET {$offset}");
    $perintah->execute(['driver' => $idDriver, ...$periode]);
    return $perintah->fetchAll();
}

function saldoDompetDriver(int $idDriver): int
{
    $perintah = koneksiDatabase()->prepare('SELECT saldo FROM dompet WHERE id_driver = :id');
    $perintah->execute(['id' => $idDriver]);
    return (int) $perintah->fetchColumn();
}

/** Top-up oleh admin dalam periode. Saldo awal sistem (tanpa admin) tidak dihitung sebagai top-up. */
function totalTopupAdmin(int $idDriver, array $periode): int
{
    $sql = "SELECT COALESCE(SUM(t.nominal), 0) FROM transaksi t JOIN dompet w ON w.id_dompet = t.id_dompet
        WHERE w.id_driver = :driver AND t.jenis = 'topup' AND t.id_admin IS NOT NULL";
    if (isset($periode['mulai'])) {
        $sql .= ' AND t.dibuat_pada >= :mulai';
    }
    if (isset($periode['akhir'])) {
        $sql .= ' AND t.dibuat_pada <= :akhir';
    }
    $perintah = koneksiDatabase()->prepare($sql);
    $perintah->execute(['driver' => $idDriver, ...$periode]);
    return (int) $perintah->fetchColumn();
}
