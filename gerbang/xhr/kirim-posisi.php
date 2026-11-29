<?php
/**
 * Kirim posisi driver secara berkala.
 * Modul : Perjalanan
 * Peran : Driver
 * FR    : FR-20
 */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/driver.php';

$request = new Request();
$metode = $request->method();
if ($metode !== 'PUT') {
    header('Allow: PUT');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode PUT.']);
}

try {
    $driver = wajibLogin('driver');
    wajibTokenCsrf();
    $idDriver = (int) $driver['id_pengguna'];
    session_write_close();

    if ($_GET !== []) {
        throw new InvalidArgumentException('Pembaruan posisi tidak menerima parameter URL.');
    }
    $input = $request->all();
    if ($request->files() !== []) {
        throw new InvalidArgumentException('Pembaruan posisi tidak menerima file.');
    }
    $data = perbaruiPosisiDriver($idDriver, $input);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
} catch (FormatRequestTidakDidukung $exception) {
    kirimJson(415, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (KonflikKetersediaanDriver $exception) {
    kirimJson(409, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Posisi driver belum dapat disimpan.']);
}

