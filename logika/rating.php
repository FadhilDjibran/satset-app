<?php
/**
 * Rating dan rata-rata rating.
 * Modul : Rating
 * Peran : Penumpang, Driver
 * FR    : FR-33, FR-34
 * BR    : BR-30, BR-31
 */

require_once __DIR__ . '/pesanan.php';
require_once __DIR__ . '/../kueri/kueri_rating.php';

/** Identitas pemberi berasal dari autentikasi pemanggil. */
function kirimRating(array $pengguna, array $input): array
{
    $kolomPemilik = match ($pengguna['peran']) {
        'penumpang' => 'id_penumpang',
        'driver' => 'id_driver',
        default => throw new AksesPesananDitolak('Rating hanya dapat diberikan oleh penumpang dan driver.'),
    };
    $kolomPenerima = $kolomPemilik === 'id_penumpang' ? 'id_driver' : 'id_penumpang';
    if (array_diff_key($input, array_flip(['id_pesanan', 'skor', 'ulasan'])) !== []) {
        throw new InvalidArgumentException('Kirim hanya id_pesanan, skor, dan ulasan.');
    }
    $idPemberi = (int) $pengguna['id_pengguna'];
    $idPesanan = validasiBilanganBulat($input['id_pesanan'] ?? null, 'id_pesanan', 1, 4294967295);
    $skor = validasiBilanganBulat($input['skor'] ?? null, 'skor', 1, 5);
    $ulasan = validasiTeksPesanan($input['ulasan'] ?? null, 'ulasan', 255);

    return dalamTransaksiPesanan(static function () use ($idPesanan, $idPemberi, $kolomPemilik, $kolomPenerima, $skor, $ulasan): array {
        $pesanan = cariPesananNegosiasi($idPesanan, true);
        if ($pesanan === null || (int) $pesanan[$kolomPemilik] !== $idPemberi) {
            throw new PesananTidakDitemukan('Pesanan tidak ditemukan.');
        }
        if ($pesanan['status'] !== 'selesai' || $pesanan[$kolomPenerima] === null) {
            throw new KonflikPesanan('Rating hanya tersedia setelah perjalanan selesai dan kedua peserta tercatat.');
        }

        $pesanDuplikat = 'Anda sudah memberi rating untuk pesanan ini.';
        if (cariRatingPemberi($idPesanan, $idPemberi) !== null) {
            throw new KonflikPesanan($pesanDuplikat);
        }
        try {
            tambahRatingPesanan($idPesanan, $idPemberi, (int) $pesanan[$kolomPenerima], $skor, $ulasan);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062
                && str_contains($exception->errorInfo[2] ?? '', 'uq_rating_sekali')) {
                throw new KonflikPesanan($pesanDuplikat, 0, $exception);
            }
            throw $exception;
        }
        return cariRatingPemberi($idPesanan, $idPemberi);
    });
}

/** Identitas pengguna berasal dari autentikasi pemanggil. */
function ambilRingkasanRating(array $pengguna, array $input = []): array
{
    if ($pengguna['peran'] === 'admin') {
        if (array_keys($input) !== ['id_pengguna']) {
            throw new InvalidArgumentException('Kirim hanya id_pengguna pada URL.');
        }
        $id = validasiBilanganBulat($input['id_pengguna'], 'id_pengguna', 1, 4294967295);
        $target = cariPengguna($id);
        if ($target === null || !in_array($target['peran'], ['penumpang', 'driver'], true)) {
            throw new PesananTidakDitemukan('Pengguna tidak ditemukan.');
        }
    } else {
        if (!in_array($pengguna['peran'], ['penumpang', 'driver'], true)) {
            throw new AksesPesananDitolak('Ringkasan rating hanya tersedia untuk penumpang, driver, dan admin.');
        }
        if ($input !== []) {
            throw new InvalidArgumentException('Ringkasan rating memakai akun pada sesi login.');
        }
        $target = $pengguna;
    }

    return [
        'pengguna' => array_intersect_key($target, array_flip(['id_pengguna', 'nama', 'peran', 'foto_url'])),
        ...hitungRatingDiterima((int) $target['id_pengguna']),
    ];
}
