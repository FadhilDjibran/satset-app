<?php
/**
 * Status, posisi, dan riwayat perjalanan.
 * Modul : Perjalanan
 * Peran : Driver, Penumpang
 * FR    : FR-20, FR-21, FR-22
 */

require_once __DIR__ . '/pesanan.php';
require_once __DIR__ . '/dompet.php';
require_once __DIR__ . '/../kueri/kueri_rating.php';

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

/** Identitas pengguna berasal dari autentikasi pemanggil. */
function ambilRiwayatPesanan(array $pengguna, array $input = []): array
{
    $peran = $pengguna['peran'];
    $id = (int) $pengguna['id_pengguna'];
    $lingkup = match ($peran) {
        'penumpang' => ['id_penumpang' => $id],
        'driver' => ['id_driver' => $id],
        'admin' => [],
        default => throw new AksesPesananDitolak('Riwayat tidak tersedia untuk peran ini.'),
    };
    if (array_key_exists('id_pesanan', $input)) {
        if (array_keys($input) !== ['id_pesanan']) {
            throw new InvalidArgumentException('Kirim hanya id_pesanan untuk detail riwayat.');
        }
        $idPesanan = validasiBilanganBulat($input['id_pesanan'], 'id_pesanan', 1, 4294967295);
        return dalamTransaksiPesanan(static function () use ($lingkup, $idPesanan, $id, $peran): array {
            $pesanan = daftarRiwayatPesanan([...$lingkup, 'id_pesanan' => $idPesanan], null, 1, 0)[0]
                ?? throw new PesananTidakDitemukan('Riwayat pesanan tidak ditemukan.');
            return susunDetailRiwayatPesanan($pesanan, $id, $peran);
        });
    }

    $kolom = ['status', 'tanggal_mulai', 'tanggal_selesai', 'batas', 'offset'];
    if ($peran === 'admin') {
        foreach (['id_penumpang', 'id_driver'] as $nama) {
            $kolom[] = $nama;
            if (array_key_exists($nama, $input)) {
                $lingkup[$nama] = validasiBilanganBulat($input[$nama], $nama, 1, 4294967295);
            }
        }
    }
    if (array_diff_key($input, array_flip($kolom)) !== []) {
        throw new InvalidArgumentException('Parameter daftar riwayat tidak dikenal.');
    }
    if (array_key_exists('status', $input)) {
        if (!in_array($input['status'], ['selesai', 'dibatalkan', 'kedaluwarsa'], true)) {
            throw new InvalidArgumentException('Status riwayat harus selesai, dibatalkan, atau kedaluwarsa.');
        }
        $lingkup['status'] = $input['status'];
    }

    $daftar = daftarRiwayatPesanan([...$lingkup, ...validasiPeriodeTanggal($input)],
        $peran === 'admin' ? null : $id, ...validasiPaginasi($input));
    return array_map(static function (array $pesanan) use ($peran): array {
        $data = normalisasiDataPesanan($pesanan);
        $data['status'] = $pesanan['status_riwayat'];
        $data['penumpang'] = ['id_penumpang' => $pesanan['id_penumpang'],
            'nama' => $pesanan['nama_penumpang'], 'foto_url' => $pesanan['foto_penumpang']];
        $data['driver'] = $pesanan['id_driver'] === null ? null : ['id_driver' => $pesanan['id_driver'],
            'nama' => $pesanan['nama_driver'], 'foto_url' => $pesanan['foto_driver']];
        $data['sudah_memberi_rating'] = $peran === 'admin' ? null : (bool) $pesanan['sudah_memberi_rating'];
        unset($data['status_riwayat'], $data['nama_penumpang'], $data['nama_driver'], $data['foto_penumpang'], $data['foto_driver']);
        return $data;
    }, $daftar);
}

function susunDetailRiwayatPesanan(array $pesanan, int $idPengguna, string $peran): array
{
    $pesanan['status'] = $pesanan['status_riwayat'];
    unset($pesanan['status_riwayat']);
    $data = susunPemantauanPerjalanan($pesanan, $peran);
    $rating = daftarRatingPesanan((int) $pesanan['id_pesanan']);
    $data['boleh_memberi_rating'] = false;
    if ($peran === 'admin') {
        $data['rating'] = $rating;
        return $data;
    }

    $data['rating_diberikan'] = null;
    $data['rating_diterima'] = null;
    foreach ($rating as $penilaian) {
        if ((int) $penilaian['id_pemberi'] === $idPengguna) {
            $data['rating_diberikan'] = $penilaian;
        }
        if ((int) $penilaian['id_penerima'] === $idPengguna) {
            $data['rating_diterima'] = $penilaian;
        }
    }
    $data['sudah_memberi_rating'] = $data['rating_diberikan'] !== null;
    $data['boleh_memberi_rating'] = $pesanan['status'] === 'selesai' && $pesanan['id_driver'] !== null
        && !$data['sudah_memberi_rating'];
    return $data;
}
