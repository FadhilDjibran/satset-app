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
    p.harga_ajuan, p.maks_ronde, p.harga_disepakati, p.catatan, p.status, p.batas_waktu, p.dibuat_pada, p.diperbarui_pada';

function cariPesananNegosiasi(int $idPesanan, bool $kunci = false): ?array
{
    $sql = 'SELECT id_pesanan, id_penumpang, id_driver, status, batas_waktu, harga_ajuan, maks_ronde,
        GREATEST(0, TIMESTAMPDIFF(SECOND, CURRENT_TIMESTAMP, batas_waktu)) AS sisa_detik
        FROM pesanan WHERE id_pesanan = :id';
    $perintah = koneksiDatabase()->prepare($sql . ($kunci ? ' FOR UPDATE' : ''));
    $perintah->execute(['id' => $idPesanan]);
    return $perintah->fetch() ?: null;
}

function cariPesananAktifPenumpang(int $idPenumpang): ?int
{
    $perintah = koneksiDatabase()->prepare('SELECT id_pesanan FROM pesanan WHERE kunci_penumpang_aktif = :id');
    $perintah->execute(['id' => $idPenumpang]);
    $id = $perintah->fetchColumn();
    return $id === false ? null : (int) $id;
}

function adaPesananAktifDriver(int $idDriver): bool
{
    $perintah = koneksiDatabase()->prepare('SELECT 1 FROM pesanan WHERE kunci_driver_aktif = :id');
    $perintah->execute(['id' => $idDriver]);
    return $perintah->fetchColumn() !== false;
}

function cariPesananSekitar(float $lat, float $lng, float $radiusKm, int $batas, int $offset, ?int $idPesanan = null): array
{
    // BR-33: catatan sengaja tidak diambil di sini; hanya driver yang tawarannya disepakati yang melihatnya.
    // Haversine memakai radius bumi rata-rata dalam km. Batasi argumen ASIN untuk galat pembulatan.
    $detail = $idPesanan === null ? '' : ', p.maks_ronde, u.status_akun AS status_penumpang, d.rute_geojson, u.nama AS nama_penumpang, u.foto_url AS foto_penumpang';
    $gabungPenumpang = $idPesanan === null ? '' : 'JOIN pengguna u ON u.id_pengguna = p.id_penumpang';
    $filterId = $idPesanan === null ? '' : 'AND p.id_pesanan = :id';
    $sql = "SELECT kandidat.* FROM (
        SELECT p.id_pesanan, p.jemput_lat, p.jemput_lng, p.jemput_alamat, p.tujuan_lat, p.tujuan_lng,
               p.tujuan_alamat, p.harga_ajuan, p.status, p.batas_waktu, p.dibuat_pada,
               TIMESTAMPDIFF(SECOND, CURRENT_TIMESTAMP, p.batas_waktu) AS sisa_detik,
               (SELECT v.rata_rata FROM v_rating_pengguna v WHERE v.id_pengguna = p.id_penumpang) AS rata_rating_penumpang,
               d.jarak_km, d.estimasi_menit, d.tarif_rekomendasi, d.harga_min, d.harga_maks,
               6371 * 2 * ASIN(SQRT(LEAST(1,
                   POW(SIN(RADIANS(p.jemput_lat - :lat_selisih) / 2), 2)
                   + COS(RADIANS(:lat)) * COS(RADIANS(p.jemput_lat))
                   * POW(SIN(RADIANS(p.jemput_lng - :lng) / 2), 2)
               ))) AS jarak_ke_jemput_km
               {$detail}
          FROM pesanan p
          JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
          {$gabungPenumpang}
         WHERE p.status = 'mencari_driver' AND p.batas_waktu > CURRENT_TIMESTAMP {$filterId}
    ) kandidat
    WHERE kandidat.jarak_ke_jemput_km <= :radius + 0e0
    ORDER BY kandidat.jarak_ke_jemput_km ASC, kandidat.dibuat_pada DESC, kandidat.id_pesanan DESC
    LIMIT :batas OFFSET :offset";
    $perintah = koneksiDatabase()->prepare($sql);
    $perintah->bindValue(':lat_selisih', (string) $lat);
    $perintah->bindValue(':lat', (string) $lat);
    $perintah->bindValue(':lng', (string) $lng);
    $perintah->bindValue(':radius', json_encode($radiusKm, JSON_THROW_ON_ERROR));
    $perintah->bindValue(':batas', $batas, PDO::PARAM_INT);
    $perintah->bindValue(':offset', $offset, PDO::PARAM_INT);
    if ($idPesanan !== null) {
        $perintah->bindValue(':id', $idPesanan, PDO::PARAM_INT);
    }
    $perintah->execute();
    return $perintah->fetchAll();
}

function tambahPesananPenumpang(int $idPenumpang, array $data, int $durasi, int $maksRonde): int
{
    $db = koneksiDatabase();
    $perintah = $db->prepare("INSERT INTO pesanan
        (id_penumpang, jemput_lat, jemput_lng, jemput_alamat, tujuan_lat, tujuan_lng, tujuan_alamat,
         harga_ajuan, catatan, status, batas_waktu, maks_ronde)
        VALUES (:id_penumpang, :jemput_lat, :jemput_lng, :jemput_alamat, :tujuan_lat, :tujuan_lng, :tujuan_alamat,
         :harga_ajuan, :catatan, 'mencari_driver', TIMESTAMPADD(SECOND, :durasi, CURRENT_TIMESTAMP), :maks_ronde)");
    $perintah->execute([...$data, 'id_penumpang' => $idPenumpang, 'durasi' => $durasi, 'maks_ronde' => $maksRonde]);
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

function cariPesananDriver(int $idDriver, int $idPesanan, bool $kunci = false): ?array
{
    $sql = 'SELECT ' . KOLOM_PESANAN . ' FROM pesanan p WHERE p.id_driver = :driver AND p.id_pesanan = :pesanan';
    $perintah = koneksiDatabase()->prepare($sql . ($kunci ? ' FOR UPDATE' : ''));
    $perintah->execute(['driver' => $idDriver, 'pesanan' => $idPesanan]);
    return $perintah->fetch() ?: null;
}

function simpanStatusPerjalanan(int $idPesanan, string $status): void
{
    koneksiDatabase()->prepare('UPDATE pesanan SET status = :status WHERE id_pesanan = :id')
        ->execute(['id' => $idPesanan, 'status' => $status]);
}

function tetapkanDriverPesanan(int $idPesanan, int $idDriver, int $idKendaraan, int $harga): bool
{
    $perintah = koneksiDatabase()->prepare("UPDATE pesanan SET id_driver = :driver, id_kendaraan = :kendaraan,
        harga_disepakati = :harga, status = 'disepakati'
        WHERE id_pesanan = :pesanan AND status = 'mencari_driver' AND batas_waktu > CURRENT_TIMESTAMP");
    $perintah->execute(['driver' => $idDriver, 'kendaraan' => $idKendaraan, 'harga' => $harga, 'pesanan' => $idPesanan]);
    return $perintah->rowCount() === 1;
}

/** Kunci pesanan sebelum detail dan dompet untuk pelunasan otomatis. */
function kunciPesananSelesaiDriver(int $idDriver): array
{
    $perintah = koneksiDatabase()->prepare("SELECT id_pesanan FROM pesanan
        WHERE id_driver = :driver AND status = 'selesai' ORDER BY id_pesanan FOR UPDATE");
    $perintah->execute(['driver' => $idDriver]);
    return $perintah->fetchAll(PDO::FETCH_COLUMN);
}

function daftarRiwayatPesanan(array $filter, ?int $idPemberi, int $batas, int $offset): array
{
    // Kedaluwarsa yang belum diproses dapat langsung terlihat di riwayat.
    $status = "CASE WHEN p.status = 'mencari_driver' AND p.batas_waktu <= CURRENT_TIMESTAMP
        THEN 'kedaluwarsa' ELSE p.status END";
    $kolom = KOLOM_PESANAN . ", {$status} AS status_riwayat";
    $sambungan = '';
    $parameter = [];
    if (!isset($filter['id_pesanan'])) {
        $kolom .= ', d.waktu_selesai, d.waktu_dibatalkan, pen.nama AS nama_penumpang,
            pen.foto_url AS foto_penumpang, dr.nama AS nama_driver, dr.foto_url AS foto_driver,
            EXISTS (SELECT 1 FROM rating r
                WHERE r.id_pesanan = p.id_pesanan AND r.id_pemberi = :pemberi) AS sudah_memberi_rating';
        $sambungan = ' JOIN pengguna pen ON pen.id_pengguna = p.id_penumpang
            LEFT JOIN pengguna dr ON dr.id_pengguna = p.id_driver
            LEFT JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan';
        $parameter['pemberi'] = $idPemberi;
    }
    $sql = "SELECT {$kolom} FROM pesanan p{$sambungan}
        WHERE {$status} IN ('selesai', 'dibatalkan', 'kedaluwarsa')";
    foreach (['id_pesanan', 'id_penumpang', 'id_driver'] as $nama) {
        if (isset($filter[$nama])) {
            $sql .= " AND p.{$nama} = :{$nama}";
            $parameter[$nama] = $filter[$nama];
        }
    }
    if (isset($filter['status'])) {
        $sql .= " AND {$status} = :status";
        $parameter['status'] = $filter['status'];
    }
    if (isset($filter['mulai'])) {
        $sql .= ' AND p.dibuat_pada >= :mulai';
        $parameter['mulai'] = $filter['mulai'];
    }
    if (isset($filter['akhir'])) {
        $sql .= ' AND p.dibuat_pada <= :akhir';
        $parameter['akhir'] = $filter['akhir'];
    }
    $perintah = koneksiDatabase()->prepare($sql . " ORDER BY p.dibuat_pada DESC, p.id_pesanan DESC LIMIT {$batas} OFFSET {$offset}");
    $perintah->execute($parameter);
    return $perintah->fetchAll();
}
