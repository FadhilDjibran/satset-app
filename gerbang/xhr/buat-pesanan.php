<?php
/**
 * Buat pesanan dengan harga yang diajukan.
 * Modul : Pemesanan
 * Peran : Penumpang
 * FR    : FR-08
 * BR    : BR-05, BR-06
 */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/pesanan.php';

$request = new Request();
if ($request->method() !== 'POST') {
    header('Allow: POST');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode POST.']);
}

try {
    $penumpang = wajibLogin('penumpang');
    $idPenumpang = (int) $penumpang['id_pengguna'];
    wajibTokenCsrf();
    session_write_close();

    if ($_GET !== []) {
        throw new InvalidArgumentException('Pembuatan pesanan tidak menerima parameter URL.');
    }
    $input = $request->all();
    if ($request->files() !== []) {
        throw new InvalidArgumentException('Pesanan tidak menerima file.');
    }
    $data = buatPesananPenumpang($idPenumpang, $input);
    kirimJson(201, ['berhasil' => true, 'data' => $data]);
} catch (FormatRequestTidakDidukung $exception) {
    kirimJson(415, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (AksesPesananDitolak $exception) {
    kirimJson(403, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (KonflikPesanan $exception) {
    kirimJson(409, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException | RuteTidakTersedia $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (LayananRuteTimeout $exception) {
    kirimJson(504, ['berhasil' => false, 'pesan' => 'Layanan rute terlalu lama merespons. Coba lagi.']);
} catch (LayananRuteGagal $exception) {
    error_log((string) $exception);
    kirimJson(502, ['berhasil' => false, 'pesan' => 'Layanan rute belum dapat digunakan. Coba lagi.']);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Pesanan belum dapat diproses.']);
}

