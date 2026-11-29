<?php
/** Riwayat dan detail pesanan berdasarkan peran. */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/perjalanan.php';

$request = new Request();
if ($request->method() !== 'GET') {
    header('Allow: GET');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode GET.']);
}

try {
    $pengguna = wajibLogin();
    session_write_close();

    $data = ambilRiwayatPesanan($pengguna, $_GET);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
} catch (AksesPesananDitolak $exception) {
    kirimJson(403, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Data riwayat belum dapat diproses.']);
}
