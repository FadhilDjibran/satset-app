<?php
/**
 * Ubah status perjalanan; saat selesai, potong komisi.
 * Modul : Perjalanan
 * Peran : Driver
 * FR    : FR-21, FR-26
 * BR    : BR-22
 */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/perjalanan.php';

$request = new Request();
if ($request->method() !== 'POST') {
    header('Allow: POST');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode POST.']);
}

try {
    $driver = wajibLogin('driver');
    wajibTokenCsrf();
    session_write_close();

    if ($_GET !== []) {
        throw new InvalidArgumentException('Perubahan status tidak menerima parameter URL.');
    }
    $input = $request->all();
    if ($request->files() !== []) {
        throw new InvalidArgumentException('Perubahan status tidak menerima file.');
    }
    $data = ubahStatusPerjalanan((int) $driver['id_pengguna'], $input);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
} catch (FormatRequestTidakDidukung $exception) {
    kirimJson(415, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (KonflikPesanan $exception) {
    kirimJson(409, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Perjalanan belum dapat diproses.']);
}

