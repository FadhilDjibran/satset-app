<?php
/**
 * Perintah SQL (PDO): Saldo dan riwayat transaksi.
 * Modul : Dompet
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

function tambahDompetDriver(int $idDriver, int $saldo): int
{
    $db = koneksiDatabase();
    $db->prepare('INSERT INTO dompet (id_driver, saldo) VALUES (:id, :saldo)')
        ->execute(['id' => $idDriver, 'saldo' => $saldo]);
    return (int) $db->lastInsertId();
}

function kunciDompetDriver(int $idDriver): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT id_dompet, saldo FROM dompet WHERE id_driver = :id FOR UPDATE');
    $perintah->execute(['id' => $idDriver]);
    return $perintah->fetch() ?: null;
}

function simpanSaldoDompet(int $idDompet, int $saldo): void
{
    koneksiDatabase()->prepare('UPDATE dompet SET saldo = :saldo WHERE id_dompet = :id')
        ->execute(['id' => $idDompet, 'saldo' => $saldo]);
}

function daftarDompetDriver(?int $idDriver, int $batas, int $offset): array
{
    $sql = "SELECT w.id_dompet, w.id_driver, u.nama, u.foto_url, u.status_akun, w.saldo, w.diperbarui_pada,
        COUNT(d.id_pesanan) AS jumlah_tertunda,
        IF(COUNT(d.id_pesanan) = 0, 0, SUM(d.nominal_komisi)) AS nominal_tertunda_diketahui,
        COUNT(d.id_pesanan) - COUNT(CASE WHEN d.nominal_komisi IS NOT NULL AND d.pendapatan_bersih IS NOT NULL
            AND d.persen_komisi IS NOT NULL THEN 1 END) AS jumlah_tertunda_belum_lengkap
        FROM dompet w JOIN pengguna u ON u.id_pengguna = w.id_driver
        LEFT JOIN pesanan p ON p.id_driver = w.id_driver AND p.status = 'selesai'
        LEFT JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan AND d.status_komisi = 'tertunda'";
    $parameter = [];
    if ($idDriver !== null) {
        $sql .= ' WHERE w.id_driver = :driver';
        $parameter['driver'] = $idDriver;
    }
    $perintah = koneksiDatabase()->prepare($sql . " GROUP BY w.id_dompet, w.id_driver, u.nama, u.foto_url,
        u.status_akun, w.saldo, w.diperbarui_pada ORDER BY w.id_driver LIMIT {$batas} OFFSET {$offset}");
    $perintah->execute($parameter);
    return $perintah->fetchAll();
}
