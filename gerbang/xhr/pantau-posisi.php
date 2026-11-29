<?php
/**
 * Ambil posisi driver yang ditugaskan pada pesanan.
 * Modul : Perjalanan
 * Peran : Penumpang, Driver
 * FR    : FR-20
 */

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

    if (!in_array($pengguna['peran'], ['penumpang', 'driver'], true)) {
        throw new AksesPesananDitolak('Perjalanan hanya dapat diakses oleh penumpang dan driver.');
    }
    if (array_keys($_GET) !== ['id_pesanan']) {
        throw new InvalidArgumentException('Kirim hanya id_pesanan pada URL.');
    }
    $idPesanan = validasiBilanganPesanan($request->query('id_pesanan'), 'id_pesanan', 1, 4294967295);
    $data = pantauPosisiPerjalanan((int) $pengguna['id_pengguna'], $pengguna['peran'], $idPesanan);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
} catch (AksesPesananDitolak $exception) {
    kirimJson(403, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Perjalanan belum dapat diproses.']);
}

