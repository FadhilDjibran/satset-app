<?php
/** Lihat dan ubah ketersediaan driver yang login. */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/driver.php';

$request = new Request();
$metode = $request->method();
if (!in_array($metode, ['GET', 'PUT'], true)) {
    header('Allow: GET, PUT');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan GET untuk melihat atau PUT untuk mengubah ketersediaan.']);
}

try {
    $driver = wajibLogin('driver');
    if ($metode === 'PUT') {
        wajibTokenCsrf();
    }
    $idDriver = (int) $driver['id_pengguna'];
    session_write_close();

    if ($_GET !== []) {
        throw new InvalidArgumentException('Ketersediaan driver tidak menerima parameter URL.');
    }
    if ($metode === 'GET') {
        kirimJson(200, ['berhasil' => true, 'data' => ambilKetersediaanDriver($idDriver)]);
    }

    $input = $request->all();
    if ($request->files() !== []) {
        throw new InvalidArgumentException('Ketersediaan driver tidak menerima file.');
    }
    $data = perbaruiKetersediaanDriver($idDriver, $input);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
} catch (FormatRequestTidakDidukung $exception) {
    kirimJson(415, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (KonflikKetersediaanDriver $exception) {
    kirimJson(409, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Ketersediaan driver belum dapat diproses.']);
}
