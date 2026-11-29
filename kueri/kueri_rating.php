<?php
/**
 * Perintah SQL (PDO): Rating.
 * Modul : Rating
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

function daftarRatingPesanan(int $idPesanan): array
{
    $perintah = koneksiDatabase()->prepare('SELECT r.id_rating, r.id_pesanan, r.id_pemberi, r.id_penerima,
        r.skor, r.ulasan, r.dibuat_pada, p.nama AS nama_pemberi, p.foto_url AS foto_pemberi,
        t.nama AS nama_penerima, t.foto_url AS foto_penerima
        FROM rating r JOIN pengguna p ON p.id_pengguna = r.id_pemberi
        JOIN pengguna t ON t.id_pengguna = r.id_penerima
        WHERE r.id_pesanan = :pesanan ORDER BY r.id_rating');
    $perintah->execute(['pesanan' => $idPesanan]);
    return $perintah->fetchAll();
}

function cariRatingPemberi(int $idPesanan, int $idPemberi): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT id_rating, id_pesanan, id_pemberi, id_penerima,
        skor, ulasan, dibuat_pada FROM rating WHERE id_pesanan = :pesanan AND id_pemberi = :pemberi');
    $perintah->execute(['pesanan' => $idPesanan, 'pemberi' => $idPemberi]);
    return $perintah->fetch() ?: null;
}

function tambahRatingPesanan(int $idPesanan, int $idPemberi, int $idPenerima, int $skor, ?string $ulasan): void
{
    koneksiDatabase()->prepare('INSERT INTO rating (id_pesanan, id_pemberi, id_penerima, skor, ulasan)
        VALUES (:pesanan, :pemberi, :penerima, :skor, :ulasan)')->execute([
            'pesanan' => $idPesanan, 'pemberi' => $idPemberi, 'penerima' => $idPenerima,
            'skor' => $skor, 'ulasan' => $ulasan,
        ]);
}

function hitungRatingDiterima(int $idPengguna): array
{
    $perintah = koneksiDatabase()->prepare('SELECT COUNT(*) AS jumlah_rating, ROUND(AVG(skor), 2) AS rata_rata,
        COUNT(CASE WHEN skor = 1 THEN 1 END) AS skor_1, COUNT(CASE WHEN skor = 2 THEN 1 END) AS skor_2,
        COUNT(CASE WHEN skor = 3 THEN 1 END) AS skor_3, COUNT(CASE WHEN skor = 4 THEN 1 END) AS skor_4,
        COUNT(CASE WHEN skor = 5 THEN 1 END) AS skor_5 FROM rating WHERE id_penerima = :id');
    $perintah->execute(['id' => $idPengguna]);
    $hasil = $perintah->fetch();
    $hasil['rata_rata'] = $hasil['rata_rata'] === null ? null : (float) $hasil['rata_rata'];
    return $hasil;
}
