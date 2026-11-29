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

function pendapatanPerjalananSelesai(int $idDriver, array $periode, int $batas, int $offset): array
{
    $from = " FROM pesanan p JOIN detail_pesanan d USING (id_pesanan)
        WHERE p.status = 'selesai' AND d.waktu_selesai IS NOT NULL AND p.id_driver = :driver";
    if (isset($periode['mulai'])) {
        $from .= ' AND d.waktu_selesai >= :mulai';
    }
    if (isset($periode['akhir'])) {
        $from .= ' AND d.waktu_selesai <= :akhir';
    }
    $parameter = ['driver' => $idDriver, ...$periode];
    $ringkasan = koneksiDatabase()->prepare("SELECT COUNT(*) AS jumlah_perjalanan,
        IF(COUNT(*) = 0, 0, SUM(p.harga_disepakati)) AS total_harga_disepakati,
        IF(COUNT(*) = 0, 0, SUM(d.nominal_komisi)) AS total_komisi_diketahui,
        IF(COUNT(*) = 0, 0, SUM(d.pendapatan_bersih)) AS total_bersih_diketahui,
        COUNT(CASE WHEN d.status_komisi = 'tertunda' THEN 1 END) AS jumlah_tertunda,
        IF(COUNT(CASE WHEN d.status_komisi = 'tertunda' THEN 1 END) = 0, 0,
            SUM(CASE WHEN d.status_komisi = 'tertunda' THEN d.nominal_komisi END)) AS nominal_tertunda_diketahui,
        COUNT(*) - COUNT(CASE WHEN d.persen_komisi IS NOT NULL AND d.nominal_komisi IS NOT NULL
            AND d.pendapatan_bersih IS NOT NULL THEN 1 END) AS jumlah_belum_lengkap" . $from);
    $ringkasan->execute($parameter);
    $daftar = koneksiDatabase()->prepare('SELECT p.id_pesanan, p.harga_disepakati, d.nominal_komisi,
        d.persen_komisi, d.pendapatan_bersih, d.status_komisi, d.waktu_selesai' . $from
        . " ORDER BY d.waktu_selesai DESC, p.id_pesanan DESC LIMIT {$batas} OFFSET {$offset}");
    $daftar->execute($parameter);
    return ['ringkasan' => $ringkasan->fetch(), 'perjalanan' => $daftar->fetchAll()];
}

function tandaiKomisiDipotong(int $idPesanan): void
{
    koneksiDatabase()->prepare("UPDATE detail_pesanan SET status_komisi = 'dipotong' WHERE id_pesanan = :id")
        ->execute(['id' => $idPesanan]);
}
