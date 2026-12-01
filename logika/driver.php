<?php
/** Pendaftaran, ketersediaan, dan posisi driver. */
require_once __DIR__ . '/../kueri/kueri_driver.php';
require_once __DIR__ . '/../kueri/kueri_kendaraan.php';
require_once __DIR__ . '/../kueri/kueri_pesanan.php';
require_once __DIR__ . '/dompet.php';
require_once __DIR__ . '/peta.php';
require_once __DIR__ . '/searah.php';

const BATAS_USIA_POSISI_DRIVER_DETIK = 120;

class KonflikKetersediaanDriver extends RuntimeException
{
}

/** Dipanggil dalam transaksi pembuatan akun. */
function siapkanDriverBaru(int $idPengguna): void
{
    tambahDriver($idPengguna);
    buatDompetAwalDriver($idPengguna);
}

function ambilKetersediaanDriver(int $idDriver): array
{
    $driver = wajibKetersediaanDriverAktif($idDriver);
    return [
        'status_online' => (bool) $driver['status_online'],
        'posisi_lat' => $driver['posisi_lat'] === null ? null : (float) $driver['posisi_lat'],
        'posisi_lng' => $driver['posisi_lng'] === null ? null : (float) $driver['posisi_lng'],
        'posisi_diperbarui' => $driver['posisi_diperbarui'],
        'posisi_masih_baru' => posisiDriverMasihBaru($driver),
        'sedang_menjalankan_pesanan' => adaPesananAktifDriver($idDriver),
    ];
}

function perbaruiKetersediaanDriver(int $idDriver, array $input): array
{
    if (array_keys($input) !== ['status_online'] || !in_array($input['status_online'], [true, false, 0, 1, '0', '1'], true)) {
        throw new InvalidArgumentException('Kirim hanya status_online berupa boolean atau 0/1.');
    }
    $online = (bool) $input['status_online'];

    return dalamTransaksiDriver(static function () use ($idDriver, $online): array {
        wajibKetersediaanDriverAktif($idDriver, true);
        if ($online) {
            if (cariIdKendaraanAktifDriver($idDriver, true) === null) {
                throw new KonflikKetersediaanDriver('Aktifkan kendaraan sebelum mengubah status menjadi online.');
            }
            // Ukur umur posisi setelah semua baris yang diperlukan terkunci.
            if (!posisiDriverMasihBaru(wajibKetersediaanDriverAktif($idDriver))) {
                throw new KonflikKetersediaanDriver('Kirim posisi terbaru sebelum mengubah status menjadi online.');
            }
        }
        ubahStatusOnlineDriver($idDriver, $online);
        return ambilKetersediaanDriver($idDriver);
    });
}

function perbaruiPosisiDriver(int $idDriver, array $input): array
{
    if (array_diff_key($input, ['posisi_lat' => true, 'posisi_lng' => true]) !== []) {
        throw new InvalidArgumentException('Kirim hanya posisi_lat dan posisi_lng.');
    }
    $lat = normalisasiKoordinat($input['posisi_lat'] ?? null, 'posisi_lat', 90);
    $lng = normalisasiKoordinat($input['posisi_lng'] ?? null, 'posisi_lng', 180);

    return dalamTransaksiDriver(static function () use ($idDriver, $lat, $lng): array {
        wajibKetersediaanDriverAktif($idDriver, true);
        ubahPosisiDriver($idDriver, $lat, $lng);
        $searahDimatikan = matikanSearahJikaTiba($idDriver, $lat, $lng);
        return ambilKetersediaanDriver($idDriver) + ['mode_searah_dimatikan' => $searahDimatikan];
    });
}

function wajibKetersediaanDriverAktif(int $idDriver, bool $kunci = false): array
{
    $driver = cariKetersediaanDriverAktif($idDriver, $kunci);
    if ($driver === null) {
        throw new KonflikKetersediaanDriver('Data driver aktif tidak ditemukan.');
    }
    return $driver;
}

function posisiDriverMasihBaru(array $driver): bool
{
    return $driver['posisi_lat'] !== null && abs((float) $driver['posisi_lat']) <= 90
        && $driver['posisi_lng'] !== null && abs((float) $driver['posisi_lng']) <= 180
        && $driver['usia_posisi_detik'] !== null
        && $driver['usia_posisi_detik'] >= 0 && $driver['usia_posisi_detik'] <= BATAS_USIA_POSISI_DRIVER_DETIK;
}

function dalamTransaksiDriver(callable $aksi): array
{
    $db = koneksiDatabase();
    $db->beginTransaction();
    try {
        $data = $aksi();
        $db->commit();
        return $data;
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}
