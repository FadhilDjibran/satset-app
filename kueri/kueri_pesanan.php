<?php
/**
 * Perintah SQL (PDO): Pesanan, catatan, pesanan sekitar, dan penyaringan searah.
 * Modul : Pemesanan, Mode Searah
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

const KOLOM_PESANAN = 'p.id_pesanan, p.id_penumpang, p.id_driver, p.id_kendaraan,
    p.jemput_lat, p.jemput_lng, p.jemput_alamat, p.tujuan_lat, p.tujuan_lng, p.tujuan_alamat,
    p.harga_ajuan, p.harga_disepakati, p.catatan, p.status, p.batas_waktu, p.dibuat_pada, p.diperbarui_pada';

function cariPesananAktifPenumpang(int $idPenumpang): ?int
{
    $perintah = koneksiDatabase()->prepare('SELECT id_pesanan FROM pesanan WHERE kunci_penumpang_aktif = :id');
    $perintah->execute(['id' => $idPenumpang]);
    $id = $perintah->fetchColumn();
    return $id === false ? null : (int) $id;
}

function tambahPesananPenumpang(int $idPenumpang, array $data, int $durasi): int
{
    $db = koneksiDatabase();
    $perintah = $db->prepare("INSERT INTO pesanan
        (id_penumpang, jemput_lat, jemput_lng, jemput_alamat, tujuan_lat, tujuan_lng, tujuan_alamat,
         harga_ajuan, catatan, status, batas_waktu)
        VALUES (:id_penumpang, :jemput_lat, :jemput_lng, :jemput_alamat, :tujuan_lat, :tujuan_lng, :tujuan_alamat,
         :harga_ajuan, :catatan, 'mencari_driver', TIMESTAMPADD(SECOND, :durasi, CURRENT_TIMESTAMP))");
    $perintah->execute([...$data, 'id_penumpang' => $idPenumpang, 'durasi' => $durasi]);
    return (int) $db->lastInsertId();
}

function daftarPesananPenumpang(int $idPenumpang, ?string $status, int $batas, int $offset): array
{
    $sql = 'SELECT ' . KOLOM_PESANAN . ' FROM pesanan p WHERE p.id_penumpang = :id';
    if ($status !== null) {
        $sql .= ' AND p.status = :status';
    }
    $perintah = koneksiDatabase()->prepare($sql . ' ORDER BY p.dibuat_pada DESC, p.id_pesanan DESC LIMIT :batas OFFSET :offset');
    $perintah->bindValue(':id', $idPenumpang, PDO::PARAM_INT);
    $perintah->bindValue(':batas', $batas, PDO::PARAM_INT);
    $perintah->bindValue(':offset', $offset, PDO::PARAM_INT);
    if ($status !== null) {
        $perintah->bindValue(':status', $status);
    }
    $perintah->execute();
    return $perintah->fetchAll();
}

function cariPesananPenumpang(int $idPenumpang, int $idPesanan, bool $kunci = false): ?array
{
    $sql = 'SELECT ' . KOLOM_PESANAN . ' FROM pesanan p
        WHERE p.id_pesanan = :pesanan AND p.id_penumpang = :penumpang';
    $perintah = koneksiDatabase()->prepare($sql . ($kunci ? ' FOR UPDATE' : ''));
    $perintah->execute(['pesanan' => $idPesanan, 'penumpang' => $idPenumpang]);
    return $perintah->fetch() ?: null;
}

function ubahCatatanPesanan(int $idPesanan, ?string $catatan): void
{
    koneksiDatabase()->prepare('UPDATE pesanan SET catatan = :catatan WHERE id_pesanan = :id')
        ->execute(['catatan' => $catatan, 'id' => $idPesanan]);
}

function tandaiPesananDibatalkan(int $idPesanan): void
{
    koneksiDatabase()->prepare("UPDATE pesanan SET status = 'dibatalkan' WHERE id_pesanan = :id")
        ->execute(['id' => $idPesanan]);
}

function tandaiPesananKedaluwarsa(int $idPenumpang, int $idPesanan): bool
{
    $perintah = koneksiDatabase()->prepare("UPDATE pesanan SET status = 'kedaluwarsa'
        WHERE id_pesanan = :pesanan AND id_penumpang = :penumpang
        AND status = 'mencari_driver' AND batas_waktu <= CURRENT_TIMESTAMP");
    $perintah->execute(['pesanan' => $idPesanan, 'penumpang' => $idPenumpang]);
    return $perintah->rowCount() === 1;
}

