<?php
/**
 * Daftar pesanan di sekitar driver (JSON).
 * Modul : Tawar-menawar
 * Peran : Driver
 * FR    : FR-10
 * BR    : BR-13, BR-14
 */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/pesanan.php';

$request = new Request();
$metode = $request->method();
if ($metode !== 'GET') {
    header('Allow: GET');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode GET.']);
}

try {
    $driver = wajibLogin('driver');
    $idDriver = (int) $driver['id_pengguna'];
    session_write_close();

    $data = ambilPesananSekitarDriver($idDriver, $_GET);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (KonflikKetersediaanDriver $exception) {
    kirimJson(409, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Pesanan sekitar belum dapat diproses.']);
}

