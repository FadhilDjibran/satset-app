<?php
/**
 * Ronde, giliran, penolakan, dan pemantauan negosiasi.
 * Modul : Tawar-menawar
 * Peran : Penumpang, Driver
 * FR    : FR-10 s.d. FR-15
 * BR    : BR-08 s.d. BR-14
 */

require_once __DIR__ . '/pesanan.php';

/** Identitas berasal dari sesi yang sudah diautentikasi oleh pemanggil. */
function kirimTawaran(int $idPengguna, string $peran, array $input): array
{
    wajibPeranNegosiasi($peran);
    $aksi = $input['aksi'] ?? null;
    $kolom = match ($aksi) {
        'kirim' => ['aksi', 'id_pesanan', 'harga'],
        'tawar_balik' => ['aksi', 'id_tawaran', 'harga'],
        'tolak' => ['aksi', 'id_tawaran'],
        default => throw new InvalidArgumentException('Aksi negosiasi tidak dikenal.'),
    };
    if (array_diff_key($input, array_flip($kolom)) !== []) {
        throw new InvalidArgumentException('Field tidak sesuai dengan aksi negosiasi.');
    }
    $harga = $aksi === 'tolak' ? null : validasiBilanganPesanan($input['harga'] ?? null, 'harga', 1, 2147483647);
    $idTawaran = null;
    if ($aksi === 'kirim') {
        if ($peran !== 'driver') {
            throw new AksesPesananDitolak('Tawaran pertama hanya dapat dikirim oleh driver.');
        }
        $idDriver = $idPengguna;
        $idPesanan = validasiBilanganPesanan($input['id_pesanan'] ?? null, 'id_pesanan', 1, 4294967295);
        $pesanan = cariPesananNegosiasi($idPesanan);
        if ($pesanan === null) {
            throw new PesananTidakDitemukan('Pesanan tidak ditemukan.');
        }
        $idPenumpang = $pesanan['id_penumpang'];
    } else {
        $idTawaran = validasiBilanganPesanan($input['id_tawaran'] ?? null, 'id_tawaran', 1, 4294967295);
        $pasangan = cariPasanganTawaran($idTawaran);
        $pemilik = $peran === 'driver' ? 'id_driver' : 'id_penumpang';
        if ($pasangan === null || $pasangan[$pemilik] !== $idPengguna) {
            throw new PesananTidakDitemukan('Tawaran tidak ditemukan.');
        }
        $idDriver = $pasangan['id_driver'];
        $idPenumpang = $pasangan['id_penumpang'];
        $idPesanan = $pasangan['id_pesanan'];
    }

    // Pencarian ID di atas tidak membuka snapshot transaksi. Semua keputusan memakai data setelah kunci.
    $hasil = dalamTransaksiPesanan(static function () use ($idPenumpang, $idPesanan, $idDriver, $idTawaran, $aksi, $peran, $harga): ?array {
        $penumpangAktif = kunciPenumpangAktif($idPenumpang);
        $pesanan = wajibPesananMilikPenumpang($idPenumpang, $idPesanan, true);
        $driver = cariKetersediaanDriverAktif($idDriver, true);
        if ($aksi === 'kirim') {
            cariIdKendaraanAktifDriver($idDriver, true);
        }
        if (kedaluwarsakanPesananJikaLewatBatas($idPenumpang, $idPesanan)) {
            return null;
        }
        if ($pesanan['status'] !== 'mencari_driver') {
            throw new KonflikPesanan('Pesanan sudah tidak mencari driver.');
        }
        if (!$penumpangAktif || $driver === null) {
            throw new KonflikPesanan('Akun peserta negosiasi sudah tidak aktif.');
        }

        $terbaru = cariTawaranTerbaru($idPesanan, $idDriver);
        if ($aksi === 'kirim') {
            if ($terbaru !== null) {
                throw new KonflikPesanan('Driver sudah mengirim tawaran pada pesanan ini.');
            }
            $kandidat = cariKandidatPesananDriver($idDriver, 1, 0, $idPesanan);
            $detail = $kandidat[0] ?? null;
        } else {
            wajibResponsTawaran($terbaru, $idTawaran, $idDriver, $peran, $aksi);
            $detail = $aksi === 'tolak' ? null : cariRentangHargaPesanan($idPesanan);
        }
        if (kedaluwarsakanPesananJikaLewatBatas($idPenumpang, $idPesanan)) {
            return null;
        }
        if ($harga !== null) {
            if ($detail === null) {
                if ($aksi === 'kirim') {
                    throw new PesananTidakDitemukan('Pesanan tidak tersedia dalam radius driver.');
                }
                throw new RuntimeException('Rentang harga pesanan tidak tersedia.');
            }
            if ($harga < $detail['harga_min'] || $harga > $detail['harga_maks']) {
                throw new InvalidArgumentException("harga harus antara Rp{$detail['harga_min']} dan Rp{$detail['harga_maks']}.");
            }
        }
        if ($idTawaran !== null && !ubahStatusTawaranMenunggu($idTawaran, $aksi === 'tolak' ? 'ditolak' : 'diganti')) {
            throw new KonflikPesanan('Tawaran sudah berubah.');
        }
        if ($aksi !== 'tolak') {
            try {
                tambahTawaran($idPesanan, $idDriver, ($terbaru['ronde'] ?? 0) + 1, $pesanan['maks_ronde'], $peran, $harga);
            } catch (PDOException $exception) {
                if (($exception->errorInfo[1] ?? null) === 1062
                    && str_contains($exception->errorInfo[2] ?? '', 'uq_tawaran_ronde')) {
                    throw new KonflikPesanan('Ronde ini sudah terisi.', 0, $exception);
                }
                throw $exception;
            }
        }
        $tawaran = cariTawaranTerbaru($idPesanan, $idDriver);
        $tawaran['tawaran_terakhir'] = (bool) $tawaran['tawaran_terakhir'];
        return $tawaran;
    });
    if ($hasil === null) {
        throw new KonflikPesanan('Pesanan sudah kedaluwarsa.');
    }
    return $hasil;
}

function wajibPeranNegosiasi(string $peran): void
{
    if (!in_array($peran, ['penumpang', 'driver'], true)) {
        throw new AksesPesananDitolak('Negosiasi hanya untuk penumpang dan driver.');
    }
}

function aksiResponsTawaran(array $tawaran, string $peran): array
{
    if ($tawaran['status'] !== 'menunggu' || $tawaran['pengaju'] === $peran) {
        return [];
    }
    return $tawaran['tawaran_terakhir'] ? ['tolak'] : ['tawar_balik', 'tolak'];
}

function wajibResponsTawaran(?array $terbaru, int $idTawaran, int $idDriver, string $peran, string $aksi): void
{
    if ($terbaru === null || $terbaru['id_tawaran'] !== $idTawaran || $terbaru['status'] !== 'menunggu') {
        throw new KonflikPesanan('Tawaran sudah direspons atau diganti.');
    }
    if (adaPesananAktifDriver($idDriver)) {
        throw new KonflikPesanan('Driver sedang menjalankan pesanan lain.');
    }
    if (!in_array($aksi, aksiResponsTawaran($terbaru, $peran), true)) {
        throw new KonflikPesanan($terbaru['pengaju'] === $peran
            ? 'Tunggu respons pihak lawan.' : 'Batas ronde pesanan sudah tercapai.');
    }
}

function pantauTawaran(int $idPengguna, string $peran, int $idPesanan): array
{
    wajibPeranNegosiasi($peran);
    validasiBilanganPesanan($idPesanan, 'id_pesanan', 1, 4294967295);
    return dalamTransaksiPesanan(static function () use ($idPengguna, $peran, $idPesanan): array {
        $pesanan = cariPesananNegosiasi($idPesanan, true);
        $idDriver = $peran === 'driver' ? $idPengguna : null;
        if ($pesanan === null || ($peran === 'penumpang' && $pesanan['id_penumpang'] !== $idPengguna)
            || ($idDriver !== null && cariTawaranTerbaru($idPesanan, $idDriver) === null)) {
            throw new PesananTidakDitemukan('Pesanan tidak ditemukan.');
        }
        // Baca jam database kembali setelah menunggu kunci pesanan.
        $pesanan = cariPesananNegosiasi($idPesanan);
        if ($pesanan['status'] === 'mencari_driver' && $pesanan['sisa_detik'] === 0) {
            kedaluwarsakanPesananJikaLewatBatas($pesanan['id_penumpang'], $idPesanan);
            $pesanan['status'] = 'kedaluwarsa';
        }
        $penumpang = cariPengguna($pesanan['id_penumpang']);
        $pasangan = [];
        foreach (daftarRiwayatTawaran($idPesanan, $idDriver) as $baris) {
            $id = $baris['id_driver'];
            $bolehMerespons = $pesanan['status'] === 'mencari_driver' && $penumpang['status_akun'] === 'aktif'
                && $baris['status_akun'] === 'aktif' && !$baris['driver_sibuk'];
            $pasangan[$id] ??= [
                'driver' => ['id_driver' => $id, 'nama' => $baris['nama'], 'foto_url' => $baris['foto_url']],
                'riwayat' => [],
            ];
            unset($baris['nama'], $baris['foto_url'], $baris['status_akun'], $baris['driver_sibuk']);
            $baris['tawaran_terakhir'] = (bool) $baris['tawaran_terakhir'];
            $pasangan[$id]['riwayat'][] = $baris;
            $pasangan[$id]['tawaran_terbaru'] = $baris;
            $pasangan[$id]['aksi_diizinkan'] = $bolehMerespons ? aksiResponsTawaran($baris, $peran) : [];
        }
        unset($pesanan['id_penumpang']);
        return [...$pesanan, 'penumpang' => ['nama' => $penumpang['nama'], 'foto_url' => $penumpang['foto_url']],
            'pasangan' => array_values($pasangan)];
    });
}

