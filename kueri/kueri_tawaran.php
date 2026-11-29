<?php
/**
 * Perintah SQL (PDO): Tawaran dan ronde.
 * Modul : Tawar-menawar
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

const KOLOM_TAWARAN = 't.id_tawaran, t.id_pesanan, t.id_driver, t.ronde, t.pengaju,
    t.maks_ronde, t.harga, t.status, t.tawaran_terakhir, t.dibuat_pada';

function cariPasanganTawaran(int $idTawaran): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT t.id_pesanan, t.id_driver, p.id_penumpang
        FROM tawaran t JOIN pesanan p ON p.id_pesanan = t.id_pesanan WHERE t.id_tawaran = :id');
    $perintah->execute(['id' => $idTawaran]);
    return $perintah->fetch() ?: null;
}

function cariTawaranTerbaru(int $idPesanan, int $idDriver): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT ' . KOLOM_TAWARAN . ' FROM tawaran t
        WHERE t.id_pesanan = :pesanan AND t.id_driver = :driver ORDER BY t.ronde DESC LIMIT 1');
    $perintah->execute(['pesanan' => $idPesanan, 'driver' => $idDriver]);
    return $perintah->fetch() ?: null;
}

function daftarRiwayatTawaran(int $idPesanan, ?int $idDriver): array
{
    $sql = 'SELECT ' . KOLOM_TAWARAN . ', u.nama, u.foto_url, u.status_akun,
        EXISTS (SELECT 1 FROM kendaraan k WHERE k.kunci_aktif = t.id_driver) AS kendaraan_aktif,
        EXISTS (SELECT 1 FROM pesanan p WHERE p.kunci_driver_aktif = t.id_driver) AS driver_sibuk
        FROM tawaran t JOIN pengguna u ON u.id_pengguna = t.id_driver WHERE t.id_pesanan = :pesanan';
    $parameter = ['pesanan' => $idPesanan];
    if ($idDriver !== null) {
        $sql .= ' AND t.id_driver = :driver';
        $parameter['driver'] = $idDriver;
    }
    $perintah = koneksiDatabase()->prepare($sql . ' ORDER BY t.id_driver, t.ronde');
    $perintah->execute($parameter);
    return $perintah->fetchAll();
}

function tambahTawaran(int $idPesanan, int $idDriver, int $ronde, int $maksRonde, string $pengaju, int $harga, string $status = 'menunggu'): void
{
    $perintah = koneksiDatabase()->prepare('INSERT INTO tawaran (id_pesanan, id_driver, ronde, maks_ronde, pengaju, harga, status)
        VALUES (:pesanan, :driver, :ronde, :maks, :pengaju, :harga, :status)');
    $perintah->execute(['pesanan' => $idPesanan, 'driver' => $idDriver, 'ronde' => $ronde,
        'maks' => $maksRonde, 'pengaju' => $pengaju, 'harga' => $harga, 'status' => $status]);
}

function ubahStatusTawaranMenunggu(int $idTawaran, string $status): bool
{
    $perintah = koneksiDatabase()->prepare("UPDATE tawaran SET status = :status
        WHERE id_tawaran = :id AND status = 'menunggu'");
    $perintah->execute(['id' => $idTawaran, 'status' => $status]);
    return $perintah->rowCount() === 1;
}

function tutupTawaranMenunggu(int $idPesanan, bool $kedaluwarsa): void
{
    koneksiDatabase()->prepare("UPDATE tawaran SET status = :status
        WHERE id_pesanan = :id AND status = 'menunggu'")
        ->execute(['id' => $idPesanan, 'status' => $kedaluwarsa ? 'kedaluwarsa' : 'ditolak']);
}

