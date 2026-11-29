<?php
/** Detail pesanan yang ditugaskan kepada driver dari sesi. */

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

    if (array_keys($_GET) !== ['id_pesanan']) {
        throw new InvalidArgumentException('Kirim hanya id_pesanan pada URL.');
    }
    $idPesanan = validasiBilanganPesanan($request->query('id_pesanan'), 'id_pesanan', 1, 4294967295);
    $data = ambilDetailPesananDriver($idDriver, $idPesanan);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Pesanan belum dapat diproses.']);
}

