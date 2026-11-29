<?php
/**
 * Simpan rating perjalanan.
 * Modul : Rating
 * Peran : Penumpang, Driver
 * FR    : FR-33, FR-34
 * BR    : BR-30
 */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/rating.php';

$request = new Request();
if ($request->method() !== 'POST') {
    header('Allow: POST');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode POST.']);
}

try {
    $pengguna = wajibLogin();
    if (!in_array($pengguna['peran'], ['penumpang', 'driver'], true)) {
        throw new AksesPesananDitolak('Rating hanya dapat diberikan oleh penumpang dan driver.');
    }
    wajibTokenCsrf();
    session_write_close();

    if ($_GET !== []) {
        throw new InvalidArgumentException('Kirim data rating melalui body request.');
    }
    $input = $request->all();
    if ($request->files() !== []) {
        throw new InvalidArgumentException('Rating tidak menerima file.');
    }
    $data = kirimRating($pengguna, $input);
    kirimJson(201, ['berhasil' => true, 'data' => $data]);
} catch (FormatRequestTidakDidukung $exception) {
    kirimJson(415, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (AksesPesananDitolak $exception) {
    kirimJson(403, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (KonflikPesanan $exception) {
    kirimJson(409, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Data rating belum dapat diproses.']);
}
