<?php
/**
 * Kirim, tolak, atau tawar balik.
 * Modul : Tawar-menawar
 * Peran : Penumpang, Driver
 * FR    : FR-11, FR-13, FR-14
 * BR    : BR-08, BR-09, BR-10, BR-12
 */

require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../rangka/request.php';
require_once __DIR__ . '/../../logika/negosiasi.php';

$request = new Request();
if ($request->method() !== 'POST') {
    header('Allow: POST');
    kirimJson(405, ['berhasil' => false, 'pesan' => 'Gunakan metode POST.']);
}

try {
    $pengguna = wajibLogin();
    wajibPeranNegosiasi($pengguna['peran']);
    wajibTokenCsrf();
    session_write_close();

    if ($_GET !== []) {
        throw new InvalidArgumentException('Kirim field negosiasi melalui body.');
    }
    $input = $request->all();
    if ($request->files() !== []) {
        throw new InvalidArgumentException('Negosiasi tidak menerima file.');
    }
    $data = kirimTawaran((int) $pengguna['id_pengguna'], $pengguna['peran'], $input);
    kirimJson(in_array($input['aksi'], ['kirim', 'tawar_balik'], true) ? 201 : 200, ['berhasil' => true, 'data' => $data]);
} catch (FormatRequestTidakDidukung $exception) {
    kirimJson(415, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (KonflikPesanan | KonflikKetersediaanDriver $exception) {
    kirimJson(409, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (AksesPesananDitolak $exception) {
    kirimJson(403, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (PesananTidakDitemukan $exception) {
    kirimJson(404, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (InvalidArgumentException $exception) {
    kirimJson(422, ['berhasil' => false, 'pesan' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    kirimJson(500, ['berhasil' => false, 'pesan' => 'Tawaran belum dapat diproses.']);
}

