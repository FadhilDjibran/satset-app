<?php
/** SQL detail perjalanan dan salinan estimasi pesanan. */

require_once __DIR__ . '/../rangka/koneksi.php';

function tambahDetailPesanan(int $idPesanan, array $estimasi): void
{
    $perintah = koneksiDatabase()->prepare('INSERT INTO detail_pesanan
        (id_pesanan, jarak_km, estimasi_menit, rute_geojson, tarif_rekomendasi, harga_min, harga_maks)
        VALUES (:id_pesanan, :jarak_km, :estimasi_menit, :rute_geojson, :tarif_rekomendasi, :harga_min, :harga_maks)');
    $perintah->execute([
        'id_pesanan' => $idPesanan,
        'jarak_km' => $estimasi['jarak_km'],
        'estimasi_menit' => $estimasi['estimasi_menit'],
        'rute_geojson' => json_encode($estimasi['rute_geojson'], JSON_THROW_ON_ERROR),
        'tarif_rekomendasi' => $estimasi['tarif_rekomendasi'],
        'harga_min' => $estimasi['harga_min'],
        'harga_maks' => $estimasi['harga_maks'],
    ]);
}

function cariDetailPesanan(int $idPesanan): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT id_pesanan, jarak_km, estimasi_menit, rute_geojson,
        tarif_rekomendasi, harga_min, harga_maks, persen_komisi, nominal_komisi, pendapatan_bersih,
        status_komisi, waktu_disepakati, waktu_dijemput, waktu_selesai, waktu_dibatalkan
        FROM detail_pesanan WHERE id_pesanan = :id');
    $perintah->execute(['id' => $idPesanan]);
    return $perintah->fetch() ?: null;
}

function cariRentangHargaPesanan(int $idPesanan): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT harga_min, harga_maks FROM detail_pesanan WHERE id_pesanan = :id');
    $perintah->execute(['id' => $idPesanan]);
    return $perintah->fetch() ?: null;
}

function catatWaktuBatalPesanan(int $idPesanan): void
{
    $perintah = koneksiDatabase()->prepare('UPDATE detail_pesanan SET waktu_dibatalkan = CURRENT_TIMESTAMP
        WHERE id_pesanan = :id');
    $perintah->execute(['id' => $idPesanan]);
}
