<?php
/**
 * Simpan atau ubah catatan pesanan.
 * Modul : Catatan Pesanan
 * Peran : Penumpang
 * FR    : FR-35
 * BR    : BR-32, BR-33, BR-34
 */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/pesanan.php';

$request = new Request();
if ($request->method() !== 'PUT') {
    header('Allow: PUT');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode PUT.']);
}

try {
    $penumpang = wajibLogin('penumpang');
    $idPenumpang = (int) $penumpang['id_pengguna'];
    wajibTokenCsrf();
    session_write_close();

    if (array_diff_key($_GET, ['id_pesanan' => true]) !== []) {
        throw new InvalidArgumentException('Parameter URL hanya boleh id_pesanan.');
    }
    $idPesanan = validasiBilanganPesanan($request->query('id_pesanan'), 'id_pesanan', 1, 4294967295);
    $input = $request->all();
    if ($request->files() !== []) {
        throw new InvalidArgumentException('Pesanan tidak menerima file.');
    }
    $data = simpanCatatanPesananPenumpang($idPenumpang, $idPesanan, $input);
    kirimJson(200, ['berhasil' => true, 'data' => $data]);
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

