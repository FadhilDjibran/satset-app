<?php
/**
 * Pesanan dan catatan pesanan.
 * Modul : Pemesanan
 * Peran : Penumpang
 * FR    : FR-06, FR-08, FR-09, FR-35, FR-36
 * BR    : BR-05, BR-07, BR-32, BR-33, BR-34
 */

require_once __DIR__ . '/../rangka/validasi.php';
require_once __DIR__ . '/peta.php';
require_once __DIR__ . '/driver.php';
require_once __DIR__ . '/../kueri/kueri_pesanan.php';
require_once __DIR__ . '/../kueri/kueri_detail_pesanan.php';
require_once __DIR__ . '/../kueri/kueri_tawaran.php';
require_once __DIR__ . '/../kueri/kueri_pengguna.php';
require_once __DIR__ . '/../kueri/kueri_kendaraan.php';

const STATUS_PESANAN_AKTIF = ['mencari_driver', 'disepakati', 'menuju_jemput', 'penumpang_naik', 'berjalan'];
const STATUS_PESANAN = [...STATUS_PESANAN_AKTIF, 'selesai', 'dibatalkan', 'kedaluwarsa'];
const STATUS_PESANAN_BISA_DIUBAH = ['mencari_driver', 'disepakati', 'menuju_jemput'];

class PesananTidakDitemukan extends RuntimeException
{
}

class KonflikPesanan extends RuntimeException
{
}

class AksesPesananDitolak extends RuntimeException
{
}

/** ID penumpang untuk service publik berasal dari autentikasi pemanggil. */
function buatPesananPenumpang(int $idPenumpang, array $input): array
{
    $kolomKoordinat = array_flip(['jemput_lat', 'jemput_lng', 'tujuan_lat', 'tujuan_lng']);
    $kolomTambahan = array_flip(['jemput_alamat', 'tujuan_alamat', 'harga_ajuan', 'catatan']);
    if (array_diff_key($input, $kolomKoordinat, $kolomTambahan) !== []) {
        throw new InvalidArgumentException('Data pemesanan memuat field yang tidak diizinkan.');
    }
    $titik = validasiKoordinatPerjalanan(array_intersect_key($input, $kolomKoordinat));
    $data = [
        ...$titik,
        'jemput_alamat' => validasiTeksPesanan($input['jemput_alamat'] ?? null, 'jemput_alamat', 255),
        'tujuan_alamat' => validasiTeksPesanan($input['tujuan_alamat'] ?? null, 'tujuan_alamat', 255),
        'harga_ajuan' => validasiBilanganPesanan($input['harga_ajuan'] ?? null, 'harga_ajuan', 1, 2147483647),
        'catatan' => validasiCatatanPesanan($input['catatan'] ?? null),
    ];

    if (prosesKedaluwarsaPesananPenumpang($idPenumpang)) {
        throw new KonflikPesanan('Kamu masih memiliki pesanan aktif.');
    }
    // Ambil rute tanpa menahan kunci dari transaksi database.
    $estimasi = hitungEstimasiPerjalanan($titik);
    if ($data['harga_ajuan'] < $estimasi['harga_min'] || $data['harga_ajuan'] > $estimasi['harga_maks']) {
        throw new InvalidArgumentException("harga_ajuan harus antara Rp{$estimasi['harga_min']} dan Rp{$estimasi['harga_maks']}.");
    }

    return dalamTransaksiPesanan(static function () use ($idPenumpang, $data, $estimasi): array {
        // Serialkan pembuatan untuk penumpang yang sama, termasuk saat belum ada pesanan aktif.
        if (!kunciPenumpangAktif($idPenumpang)) {
            throw new AksesPesananDitolak('Akun penumpang tidak aktif atau tidak ditemukan.');
        }
        if (periksaPesananAktifPenumpang($idPenumpang)) {
            throw new KonflikPesanan('Kamu masih memiliki pesanan aktif.');
        }
        $durasi = filter_var(ambilNilaiPengaturan('durasi_timer_detik'), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($durasi === false) {
            throw new RuntimeException('Pengaturan durasi_timer_detik belum tersedia atau tidak valid.');
        }
        $maksRonde = filter_var(ambilNilaiPengaturan('maks_ronde'), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 3]]);
        if ($maksRonde === false) {
            throw new RuntimeException('Pengaturan maks_ronde belum tersedia atau tidak valid.');
        }
        try {
            $idPesanan = tambahPesananPenumpang($idPenumpang, $data, $durasi, $maksRonde);
        } catch (PDOException $exception) {
            // Constraint skema tetap melindungi jalur penulisan lain yang tidak memakai kunci akun.
            if (($exception->errorInfo[1] ?? null) === 1062
                && str_contains($exception->errorInfo[2] ?? '', 'uq_pesanan_penumpang_aktif')) {
                throw new KonflikPesanan('Kamu masih memiliki pesanan aktif.', 0, $exception);
            }
            throw $exception;
        }
        tambahDetailPesanan($idPesanan, $estimasi);
        return susunDetailPesananPenumpang(wajibPesananMilikPenumpang($idPenumpang, $idPesanan));
    });
}

function ambilDaftarPesananPenumpang(int $idPenumpang, array $filter = []): array
{
    if (array_diff_key($filter, array_flip(['status', 'batas', 'offset'])) !== []) {
        throw new InvalidArgumentException('Filter daftar hanya boleh status, batas, atau offset.');
    }
    $status = $filter['status'] ?? null;
    if (array_key_exists('status', $filter) && !in_array($status, STATUS_PESANAN, true)) {
        throw new InvalidArgumentException('Status pesanan tidak valid.');
    }
    $batas = validasiBilanganPesanan($filter['batas'] ?? 20, 'batas', 1, 100);
    $offset = validasiBilanganPesanan($filter['offset'] ?? 0, 'offset', 0, PHP_INT_MAX);
    prosesKedaluwarsaPesananPenumpang($idPenumpang);
    return array_map('normalisasiDataPesanan', daftarPesananPenumpang($idPenumpang, $status, $batas, $offset));
}

function ambilDetailPesananPenumpang(int $idPenumpang, int $idPesanan): array
{
    validasiBilanganPesanan($idPesanan, 'id_pesanan', 1, 4294967295);
    prosesKedaluwarsaPesananPenumpang($idPenumpang);
    return dalamTransaksiPesanan(static function () use ($idPenumpang, $idPesanan): array {
        return susunDetailPesananPenumpang(wajibPesananMilikPenumpang($idPenumpang, $idPesanan));
    });
}

/** ID driver berasal dari autentikasi, sedangkan parameter mengikuti mode daftar atau detail. */
function ambilPesananSekitarDriver(int $idDriver, array $parameter = []): array
{
    $idPesanan = null;
    $batas = 20;
    $offset = 0;
    if (array_key_exists('id_pesanan', $parameter)) {
        if (count($parameter) !== 1) {
            throw new InvalidArgumentException('Gunakan id_pesanan tanpa parameter lain untuk melihat detail.');
        }
        $idPesanan = validasiBilanganPesanan($parameter['id_pesanan'], 'id_pesanan', 1, 4294967295);
        $batas = 1;
    } else {
        if (array_diff_key($parameter, ['batas' => true, 'offset' => true]) !== []) {
            throw new InvalidArgumentException('Parameter daftar hanya boleh batas atau offset.');
        }
        $batas = validasiBilanganPesanan($parameter['batas'] ?? $batas, 'batas', 1, 100);
        $offset = validasiBilanganPesanan($parameter['offset'] ?? $offset, 'offset', 0, PHP_INT_MAX);
    }

    $pesanan = cariKandidatPesananDriver($idDriver, $batas, $offset, $idPesanan);
    foreach ($pesanan as &$baris) {
        $baris = normalisasiDataPesanan($baris);
        $baris['jarak_km'] = (float) $baris['jarak_km'];
        $baris['jarak_ke_jemput_km'] = round((float) $baris['jarak_ke_jemput_km'], 2);
        $baris['sisa_detik'] = (int) $baris['sisa_detik'];
        // BR-31: null berarti penumpang belum punya rating, frontend menampilkan "Baru".
        $baris['rata_rating_penumpang'] = $baris['rata_rating_penumpang'] === null ? null : (float) $baris['rata_rating_penumpang'];
    }
    unset($baris);
    if ($idPesanan === null) {
        return $pesanan;
    }
    if ($pesanan === []) {
        throw new PesananTidakDitemukan('Pesanan tidak ditemukan atau sudah tidak tersedia.');
    }
    $detail = $pesanan[0];
    $detail['rute_geojson'] = $detail['rute_geojson'] === null
        ? null
        : json_decode($detail['rute_geojson'], false, 512, JSON_THROW_ON_ERROR);
    $detail['penumpang'] = ['nama' => $detail['nama_penumpang'], 'foto_url' => $detail['foto_penumpang']];
    $terbaru = cariTawaranTerbaru($idPesanan, $idDriver);
    $detail['kesempatan'] = 1;
    $detail['aksi_diizinkan'] = $detail['status_penumpang'] === 'aktif'
        ? aksiAwalPesanan($detail['maks_ronde'], $terbaru) : [];
    unset($detail['status_penumpang'], $detail['nama_penumpang'], $detail['foto_penumpang']);
    return $detail;
}

/** Daftar sekitar dan tawaran pertama memakai syarat ketersediaan serta radius yang sama. */
function cariKandidatPesananDriver(int $idDriver, int $batas, int $offset, ?int $idPesanan): array
{
    $driver = ambilKetersediaanDriver($idDriver);
    if (!$driver['status_online']) {
        throw new KonflikKetersediaanDriver('Ubah status menjadi online untuk melihat pesanan sekitar.');
    }
    if (!$driver['posisi_masih_baru']) {
        throw new KonflikKetersediaanDriver('Kirim posisi terbaru untuk melihat pesanan sekitar.');
    }
    if (cariIdKendaraanAktifDriver($idDriver) === null) {
        throw new KonflikKetersediaanDriver('Aktifkan kendaraan untuk melihat pesanan sekitar.');
    }
    if ($driver['sedang_menjalankan_pesanan']) {
        throw new KonflikKetersediaanDriver('Selesaikan pesanan aktif sebelum mencari pesanan baru.');
    }

    $nilaiRadius = ambilNilaiPengaturan('radius_pesanan_km');
    if ($nilaiRadius === null || !is_numeric($nilaiRadius) || !is_finite((float) $nilaiRadius) || (float) $nilaiRadius <= 0) {
        throw new RuntimeException('Pengaturan radius_pesanan_km belum tersedia atau tidak valid.');
    }
    return cariPesananSekitar($driver['posisi_lat'], $driver['posisi_lng'], (float) $nilaiRadius, $batas, $offset, $idPesanan);
}

function simpanCatatanPesananPenumpang(int $idPenumpang, int $idPesanan, array $input): array
{
    if (array_keys($input) !== ['catatan']) {
        throw new InvalidArgumentException('Kirim hanya field catatan. Gunakan null untuk mengosongkannya.');
    }
    $catatan = validasiCatatanPesanan($input['catatan']);
    return perubahanPesananPenumpang($idPenumpang, $idPesanan, static function (int $id) use ($catatan): void {
        ubahCatatanPesanan($id, $catatan);
    });
}

function batalkanPesananPenumpang(int $idPenumpang, int $idPesanan): array
{
    return perubahanPesananPenumpang($idPenumpang, $idPesanan, static function (int $id): void {
        if (cariDetailPesanan($id) === null) {
            throw new RuntimeException('Detail pesanan diperlukan untuk mencatat pembatalan.');
        }
        tandaiPesananDibatalkan($id);
        catatWaktuBatalPesanan($id);
        tutupTawaranMenunggu($id, false);
    }, bolehSudahDibatalkan: true);
}

/** Commit kedaluwarsa meski catatan atau pembatalan ditolak karena waktu sudah habis. */
function perubahanPesananPenumpang(int $idPenumpang, int $idPesanan, callable $aksi, bool $bolehSudahDibatalkan = false): array
{
    validasiBilanganPesanan($idPesanan, 'id_pesanan', 1, 4294967295);
    $hasil = dalamTransaksiPesanan(static function () use ($idPenumpang, $idPesanan, $aksi, $bolehSudahDibatalkan): ?array {
        $pesanan = wajibPesananMilikPenumpang($idPenumpang, $idPesanan, true);
        if ($pesanan['status'] === 'mencari_driver' && kedaluwarsakanPesananJikaLewatBatas($idPenumpang, $idPesanan)) {
            return null;
        }
        if ($bolehSudahDibatalkan && $pesanan['status'] === 'dibatalkan') {
            return susunDetailPesananPenumpang($pesanan);
        }
        if (!in_array($pesanan['status'], STATUS_PESANAN_BISA_DIUBAH, true)) {
            throw new KonflikPesanan('Status pesanan saat ini tidak mengizinkan tindakan tersebut.');
        }
        $aksi($idPesanan);
        return susunDetailPesananPenumpang(wajibPesananMilikPenumpang($idPenumpang, $idPesanan));
    });
    if ($hasil === null) {
        throw new KonflikPesanan('Pesanan sudah kedaluwarsa.');
    }
    return $hasil;
}

/** Proses batas waktu penumpang dan kembalikan apakah masih ada pesanan aktif. */
function prosesKedaluwarsaPesananPenumpang(int $idPenumpang): bool
{
    return dalamTransaksiPesanan(static fn (): bool => periksaPesananAktifPenumpang($idPenumpang));
}

/** Dipanggil dalam transaksi. Ambil ID dahulu agar pencarian kosong tidak menahan gap lock. */
function periksaPesananAktifPenumpang(int $idPenumpang): bool
{
    $id = cariPesananAktifPenumpang($idPenumpang);
    if ($id === null) {
        return false;
    }
    $pesanan = cariPesananPenumpang($idPenumpang, $id, true);
    if ($pesanan === null || !in_array($pesanan['status'], STATUS_PESANAN_AKTIF, true)) {
        return false;
    }
    return $pesanan['status'] !== 'mencari_driver' || !kedaluwarsakanPesananJikaLewatBatas($idPenumpang, $id);
}

function kedaluwarsakanPesananJikaLewatBatas(int $idPenumpang, int $idPesanan): bool
{
    if (!tandaiPesananKedaluwarsa($idPenumpang, $idPesanan)) {
        return false;
    }
    tutupTawaranMenunggu($idPesanan, true);
    return true;
}

function wajibPesananMilikPenumpang(int $idPenumpang, int $idPesanan, bool $kunci = false): array
{
    $pesanan = cariPesananPenumpang($idPenumpang, $idPesanan, $kunci);
    if ($pesanan === null) {
        throw new PesananTidakDitemukan('Pesanan tidak ditemukan.');
    }
    return $pesanan;
}

function susunDetailPesananPenumpang(array $pesanan): array
{
    $detail = cariDetailPesanan((int) $pesanan['id_pesanan']);
    if ($detail !== null) {
        $detail['jarak_km'] = (float) $detail['jarak_km'];
        $detail['rute_geojson'] = $detail['rute_geojson'] === null
            ? null
            : json_decode($detail['rute_geojson'], false, 512, JSON_THROW_ON_ERROR);
    }
    $driver = $pesanan['id_driver'] === null ? null : cariPengguna((int) $pesanan['id_driver']);
    $kendaraan = $pesanan['id_kendaraan'] === null ? null : cariKendaraan((int) $pesanan['id_kendaraan']);
    return [
        ...normalisasiDataPesanan($pesanan),
        'detail_pesanan' => $detail,
        'driver' => $driver === null ? null : [
            'id_driver' => (int) $driver['id_pengguna'],
            'nama' => $driver['nama'],
            'foto_url' => $driver['foto_url'],
        ],
        'kendaraan' => $kendaraan === null ? null : array_intersect_key($kendaraan,
            array_flip(['id_kendaraan', 'merek', 'model', 'plat_nomor', 'warna', 'foto_url'])),
    ];
}

function normalisasiDataPesanan(array $pesanan): array
{
    foreach (['jemput_lat', 'jemput_lng', 'tujuan_lat', 'tujuan_lng'] as $kolom) {
        $pesanan[$kolom] = (float) $pesanan[$kolom];
    }
    return $pesanan;
}

function validasiTeksPesanan(mixed $nilai, string $kolom, int $maks): ?string
{
    if ($nilai === null) {
        return null;
    }
    if (!is_string($nilai) || !mb_check_encoding($nilai, 'UTF-8') || mb_strlen($nilai, 'UTF-8') > $maks) {
        throw new InvalidArgumentException("{$kolom} harus berupa teks UTF-8 maksimal {$maks} karakter atau null.");
    }
    return $nilai;
}

/** BR-32 dan BR-34: maksimal 150 karakter, tanpa nomor telepon atau kontak pribadi. */
function validasiCatatanPesanan(mixed $nilai): ?string
{
    $catatan = validasiTeksPesanan($nilai, 'catatan', 150);
    if ($catatan !== null && mengandungKontakPribadi($catatan)) {
        throw new InvalidArgumentException('Catatan tidak boleh berisi nomor telepon atau kontak pribadi.');
    }
    return $catatan;
}

/** Kata umum seperti "nomor" sengaja dibolehkan karena dipakai untuk patokan ("rumah nomor 12"). */
function mengandungKontakPribadi(string $teks): bool
{
    // Nomor sering dipisah spasi, titik, atau strip, jadi pemisah dibuang sebelum mencari deretan angka.
    $rapat = preg_replace('/[\s\-().]/u', '', $teks);
    return preg_match('/(?:\+?62|0)8\d{7,11}|\d{9,}/', $rapat) === 1
        || preg_match('/\b(?:wa|whatsapp|telegram|instagram)\b|(?:^|\s)@[a-z0-9._]{3,}/iu', $teks) === 1;
}

function validasiBilanganPesanan(mixed $nilai, string $kolom, int $min, int $maks): int
{
    return validasiBilanganBulat($nilai, $kolom, $min, $maks);
}

function dalamTransaksiPesanan(callable $aksi): mixed
{
    return dalamTransaksiDatabase($aksi);
}

function aksiAwalPesanan(int $maksRonde, ?array $terbaru): array
{
    if ($terbaru !== null) {
        return [];
    }
    return ['terima_awal', 'tolak_awal', 'kirim'];
}

function ambilDetailPesananDriver(int $idDriver, int $idPesanan): array
{
    return dalamTransaksiPesanan(static function () use ($idDriver, $idPesanan): array {
        $pesanan = cariPesananDriver($idDriver, $idPesanan);
        if ($pesanan === null) {
            throw new PesananTidakDitemukan('Pesanan tidak ditemukan.');
        }
        return susunDetailPesananDenganPenumpang($pesanan);
    });
}

function susunDetailPesananDenganPenumpang(array $pesanan): array
{
    $penumpang = cariPengguna($pesanan['id_penumpang']);
    return [...susunDetailPesananPenumpang($pesanan),
        'penumpang' => ['nama' => $penumpang['nama'], 'foto_url' => $penumpang['foto_url']]];
}
