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

function cariDetailPesanan(int $idPesanan, bool $kunci = false): ?array
{
    $sql = 'SELECT id_pesanan, jarak_km, estimasi_menit, rute_geojson,
        tarif_rekomendasi, harga_min, harga_maks, persen_komisi, nominal_komisi, pendapatan_bersih,
        status_komisi, waktu_disepakati, waktu_dijemput, waktu_selesai, waktu_dibatalkan
        FROM detail_pesanan WHERE id_pesanan = :id';
    $perintah = koneksiDatabase()->prepare($sql . ($kunci ? ' FOR UPDATE' : ''));
    $perintah->execute(['id' => $idPesanan]);
    return $perintah->fetch() ?: null;
}

function catatWaktuJemputPesanan(int $idPesanan): void
{
    koneksiDatabase()->prepare('UPDATE detail_pesanan SET waktu_dijemput = COALESCE(waktu_dijemput, CURRENT_TIMESTAMP)
        WHERE id_pesanan = :id')->execute(['id' => $idPesanan]);
}

function catatPerjalananSelesai(int $idPesanan, string $statusKomisi): void
{
    koneksiDatabase()->prepare('UPDATE detail_pesanan SET waktu_selesai = CURRENT_TIMESTAMP,
        status_komisi = :status WHERE id_pesanan = :id')
        ->execute(['id' => $idPesanan, 'status' => $statusKomisi]);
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

function simpanKomisiKesepakatan(int $idPesanan, string $persen, int $komisi, int $bersih): void
{
    $perintah = koneksiDatabase()->prepare('UPDATE detail_pesanan SET persen_komisi = :persen,
        nominal_komisi = :komisi, pendapatan_bersih = :bersih, waktu_disepakati = CURRENT_TIMESTAMP
        WHERE id_pesanan = :id');
    $perintah->execute(['persen' => $persen, 'komisi' => $komisi, 'bersih' => $bersih, 'id' => $idPesanan]);
    if ($perintah->rowCount() !== 1) {
        throw new RuntimeException('Detail pesanan untuk kesepakatan tidak tersedia.');
    }
}

function cariKesepakatan(int $idPesanan): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT p.id_pesanan, p.id_driver, p.id_kendaraan, p.harga_disepakati,
        d.waktu_disepakati, d.persen_komisi, d.nominal_komisi, d.pendapatan_bersih
        FROM pesanan p JOIN detail_pesanan d USING (id_pesanan)
        WHERE p.id_pesanan = :id AND p.harga_disepakati IS NOT NULL');
    $perintah->execute(['id' => $idPesanan]);
    return $perintah->fetch() ?: null;
}
