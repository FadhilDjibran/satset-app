<?php
/** SQL tabel driver. Status/posisi/mode memakai nilai default skema. */
require_once __DIR__ . '/../rangka/koneksi.php';

const KOLOM_POSISI_DRIVER = 'd.posisi_lat, d.posisi_lng, d.posisi_diperbarui,
    TIMESTAMPDIFF(SECOND, d.posisi_diperbarui, CURRENT_TIMESTAMP) AS usia_posisi_detik';

function tambahDriver(int $idPengguna): void
{
    koneksiDatabase()->prepare('INSERT INTO driver (id_driver) VALUES (:id)')
        ->execute(['id' => $idPengguna]);
}

function cariDriver(int $id, bool $kunci = false): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT * FROM driver WHERE id_driver = :id' . ($kunci ? ' FOR UPDATE' : ''));
    $perintah->execute(['id' => $id]);
    return $perintah->fetch() ?: null;
}

function cariKetersediaanDriverAktif(int $id, bool $kunci = false): ?array
{
    $sql = "SELECT d.status_online, " . KOLOM_POSISI_DRIVER . "
        FROM driver d JOIN pengguna p ON p.id_pengguna = d.id_driver
        WHERE d.id_driver = :id AND p.peran = 'driver' AND p.status_akun = 'aktif'";
    $perintah = koneksiDatabase()->prepare($sql . ($kunci ? ' FOR UPDATE' : ''));
    $perintah->execute(['id' => $id]);
    return $perintah->fetch() ?: null;
}

function cariPosisiDriver(int $idDriver): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT ' . KOLOM_POSISI_DRIVER . ' FROM driver d WHERE d.id_driver = :id');
    $perintah->execute(['id' => $idDriver]);
    return $perintah->fetch() ?: null;
}

function ubahStatusOnlineDriver(int $id, bool $online): void
{
    koneksiDatabase()->prepare('UPDATE driver SET status_online = :online WHERE id_driver = :id')
        ->execute(['id' => $id, 'online' => (int) $online]);
}

function ubahPosisiDriver(int $id, float $lat, float $lng): void
{
    koneksiDatabase()->prepare('UPDATE driver
        SET posisi_lat = :lat, posisi_lng = :lng, posisi_diperbarui = CURRENT_TIMESTAMP WHERE id_driver = :id')
        ->execute(['id' => $id, 'lat' => $lat, 'lng' => $lng]);
}

function matikanModeSearah(int $id): void
{
    koneksiDatabase()->prepare('UPDATE driver SET mode_searah_aktif = 0, mode_searah_sejak = NULL WHERE id_driver = :id')
        ->execute(['id' => $id]);
}