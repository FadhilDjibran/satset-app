<?php
/**
 * Status, posisi, dan riwayat perjalanan.
 * Modul : Perjalanan
 * Peran : Driver, Penumpang
 * FR    : FR-20, FR-21, FR-22
 */

require_once __DIR__ . '/pesanan.php';
require_once __DIR__ . '/dompet.php';

const TRANSISI_PERJALANAN = [
    'disepakati' => 'menuju_jemput',
    'menuju_jemput' => 'penumpang_naik',
    'penumpang_naik' => 'berjalan',
    'berjalan' => 'selesai',
];

/** ID driver berasal dari autentikasi pemanggil. */
function ubahStatusPerjalanan(int $idDriver, array $input): array
{
    if (array_diff_key($input, ['id_pesanan' => true, 'status' => true]) !== []) {
        throw new InvalidArgumentException('Kirim hanya id_pesanan dan status.');
    }
    $idPesanan = validasiBilanganPesanan($input['id_pesanan'] ?? null, 'id_pesanan', 1, 4294967295);
    $target = $input['status'] ?? null;
    if (!in_array($target, TRANSISI_PERJALANAN, true)) {
        throw new InvalidArgumentException('Status target perjalanan tidak valid.');
    }

    return dalamTransaksiPesanan(static function () use ($idDriver, $idPesanan, $target): array {
        $pesanan = wajibPesananPerjalanan($idDriver, 'driver', $idPesanan, true);
        if ($pesanan['status'] === $target) {
            return susunPemantauanPerjalanan($pesanan, 'driver');
        }
        if ((TRANSISI_PERJALANAN[$pesanan['status']] ?? null) !== $target) {
            throw new KonflikPesanan('Perubahan status tidak sesuai dengan tahap perjalanan saat ini.');
        }

        simpanStatusPerjalanan($idPesanan, $target);
        if ($target === 'penumpang_naik' || $target === 'selesai') {
            $detail = cariDetailPesanan($idPesanan, true);
            if ($detail === null) {
                throw new KonflikPesanan('Detail pesanan belum tersedia untuk mencatat waktu perjalanan.');
            }
            if ($target === 'penumpang_naik') {
                catatWaktuJemputPesanan($idPesanan);
            } else {
                selesaikanKomisiPerjalanan($pesanan, $detail);
            }
        }

        return susunPemantauanPerjalanan(wajibPesananPerjalanan($idDriver, 'driver', $idPesanan), 'driver');
    });
}

/** Pesanan dan detail terkunci sebelum memeriksa komisi atau mengubah saldo. */
function selesaikanKomisiPerjalanan(array $pesanan, array $detail): void
{
    $idPesanan = $pesanan['id_pesanan'];
    if ($detail['status_komisi'] !== 'belum' || adaTransaksiKomisiPesanan($idPesanan)) {
        throw new KonflikPesanan('Komisi pesanan sudah memiliki catatan. Periksa riwayat sebelum menyelesaikan perjalanan.');
    }
    $statusKomisi = komisiPerjalananLengkap($detail)
        ? potongKomisiPerjalanan($pesanan['id_driver'], $idPesanan, $detail['nominal_komisi'])
        : 'tertunda';
    catatPerjalananSelesai($idPesanan, $statusKomisi);
}

function komisiPerjalananLengkap(array $detail): bool
{
    return isset($detail['persen_komisi'], $detail['nominal_komisi'], $detail['pendapatan_bersih']);
}

function wajibPesananPerjalanan(int $idPengguna, string $peran, int $idPesanan, bool $kunci = false): array
{
    $pesanan = match ($peran) {
        'penumpang' => cariPesananPenumpang($idPengguna, $idPesanan, $kunci),
        'driver' => cariPesananDriver($idPengguna, $idPesanan, $kunci),
        default => throw new AksesPesananDitolak('Perjalanan hanya dapat diakses oleh penumpang dan driver.'),
    };
    if ($pesanan === null) {
        throw new PesananTidakDitemukan('Pesanan tidak ditemukan.');
    }
    return $pesanan;
}

function pantauPerjalanan(int $idPengguna, string $peran, int $idPesanan): array
{
    return dalamTransaksiPesanan(static function () use ($idPengguna, $peran, $idPesanan): array {
        return susunPemantauanPerjalanan(wajibPesananPerjalanan($idPengguna, $peran, $idPesanan), $peran);
    });
}

function susunPemantauanPerjalanan(array $pesanan, string $peran): array
{
    $data = susunDetailPesananDenganPenumpang($pesanan);
    $status = $pesanan['status'];
    $data['aksi_diizinkan'] = [];
    if ($peran === 'penumpang') {
        unset($data['detail_pesanan']['persen_komisi'], $data['detail_pesanan']['nominal_komisi'],
            $data['detail_pesanan']['pendapatan_bersih'], $data['detail_pesanan']['status_komisi']);
        if (in_array($status, STATUS_PESANAN_BISA_DIUBAH, true)) {
            $data['aksi_diizinkan'][] = 'batalkan';
        }
    } else {
        if (isset(TRANSISI_PERJALANAN[$status])) {
            $data['aksi_diizinkan'][] = TRANSISI_PERJALANAN[$status];
        }
        $detail = $data['detail_pesanan'];
        if (($detail['status_komisi'] ?? null) === 'tertunda') {
            $data['pesan_komisi'] = komisiPerjalananLengkap($detail)
                ? 'Komisi tertunda karena saldo dompet belum mencukupi.'
                : 'Komisi tertunda karena rincian komisi saat kesepakatan belum lengkap.';
        }
    }
    return $data;
}

function pantauPosisiPerjalanan(int $idPengguna, string $peran, int $idPesanan): array
{
    return dalamTransaksiPesanan(static function () use ($idPengguna, $peran, $idPesanan): array {
        $pesanan = wajibPesananPerjalanan($idPengguna, $peran, $idPesanan);
        $aktif = $pesanan['id_driver'] !== null && isset(TRANSISI_PERJALANAN[$pesanan['status']]);
        $posisi = $aktif ? cariPosisiDriver($pesanan['id_driver']) : null;

        return [
            'id_pesanan' => $idPesanan,
            'status' => $pesanan['status'],
            'pelacakan_aktif' => $aktif,
            'posisi_lat' => isset($posisi['posisi_lat']) ? (float) $posisi['posisi_lat'] : null,
            'posisi_lng' => isset($posisi['posisi_lng']) ? (float) $posisi['posisi_lng'] : null,
            'posisi_diperbarui' => $posisi['posisi_diperbarui'] ?? null,
            'usia_posisi_detik' => $posisi['usia_posisi_detik'] ?? null,
            'posisi_masih_baru' => $posisi !== null && posisiDriverMasihBaru($posisi),
        ];
    });
}

