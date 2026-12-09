<?php
/**
 * Ronde, giliran, penolakan, dan pemantauan negosiasi.
 * Modul : Tawar-menawar
 * Peran : Penumpang, Driver
 * FR    : FR-10 s.d. FR-15
 * BR    : BR-08 s.d. BR-14
 */

require_once __DIR__ . '/pesanan.php';
require_once __DIR__ . '/../kueri/kueri_dompet.php';

/** Identitas berasal dari sesi yang sudah diautentikasi oleh pemanggil. */
function kirimTawaran(int $idPengguna, string $peran, array $input): array
{
    wajibPeranNegosiasi($peran);
    $aksi = $input['aksi'] ?? null;
    $kolom = match ($aksi) {
        'kirim' => ['aksi', 'id_pesanan', 'harga'],
        'tawar_balik' => ['aksi', 'id_tawaran', 'harga'],
        'terima_awal', 'tolak_awal' => ['aksi', 'id_pesanan'],
        'terima', 'tolak' => ['aksi', 'id_tawaran'],
        default => throw new InvalidArgumentException('Aksi negosiasi tidak dikenal.'),
    };
    if (array_diff_key($input, array_flip($kolom)) !== []) {
        throw new InvalidArgumentException('Field tidak sesuai dengan aksi negosiasi.');
    }
    $harga = !in_array('harga', $kolom, true) ? null : validasiBilanganPesanan($input['harga'] ?? null, 'harga', 1, 2147483647);
    $idTawaran = null;
    if (in_array('id_pesanan', $kolom, true)) {
        if ($peran !== 'driver') {
            throw new AksesPesananDitolak('Hanya driver yang dapat merespons harga awal.');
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
    try {
        $hasil = dalamTransaksiPesanan(static function () use ($idPenumpang, $idPesanan, $idDriver, $idTawaran, $aksi, $peran, $harga): ?array {
            $penumpangAktif = kunciPenumpangAktif($idPenumpang);
            $pesanan = wajibPesananMilikPenumpang($idPenumpang, $idPesanan, true);
            $driver = cariKetersediaanDriverAktif($idDriver, true);
            $menerima = in_array($aksi, ['terima', 'terima_awal'], true);
            $idKendaraan = ($idTawaran === null || $menerima) ? cariIdKendaraanAktifDriver($idDriver, true) : null;
            if (kedaluwarsakanPesananJikaLewatBatas($idPenumpang, $idPesanan)) {
                return null;
            }
            $terbaru = cariTawaranTerbaru($idPesanan, $idDriver);
            if ($pesanan['status'] !== 'mencari_driver') {
                if ($menerima && $pesanan['id_driver'] === $idDriver && $terbaru !== null
                    && $terbaru['status'] === 'diterima' && $terbaru['pengaju'] !== $peran) {
                    $hargaAwal = $terbaru['ronde'] === 0 && $terbaru['pengaju'] === 'penumpang';
                    if (($hargaAwal && $aksi === 'terima_awal') || (!$hargaAwal && $idTawaran === $terbaru['id_tawaran'])) {
                        return cariKesepakatan($idPesanan);
                    }
                }
                throw new KonflikPesanan('Pesanan sudah tidak mencari driver.');
            }
            if (!$penumpangAktif || $driver === null) {
                throw new KonflikPesanan('Akun peserta negosiasi sudah tidak aktif.');
            }
            if ($idTawaran === null) {
                if (!in_array($aksi, aksiAwalPesanan($pesanan['maks_ronde'], $terbaru), true)) {
                    throw new KonflikPesanan('Kesempatan untuk aksi awal ini sudah tertutup.');
                }
                $kandidat = cariKandidatPesananDriver($idDriver, 1, 0, $idPesanan);
                $detail = $kandidat[0] ?? null;
            } else {
                wajibResponsTawaran($terbaru, $idTawaran, $idDriver, $peran, $aksi);
                $detail = $harga === null ? null : cariRentangHargaPesanan($idPesanan);
            }
            if (kedaluwarsakanPesananJikaLewatBatas($idPenumpang, $idPesanan)) {
                return null;
            }
            if ($idTawaran === null && $detail === null) {
                throw new PesananTidakDitemukan('Pesanan tidak tersedia dalam radius driver.');
            }
            if ($harga !== null && ($detail === null || $harga < $detail['harga_min'] || $harga > $detail['harga_maks'])) {
                if ($detail === null) {
                    throw new RuntimeException('Rentang harga pesanan tidak tersedia.');
                }
                throw new InvalidArgumentException("harga harus antara Rp{$detail['harga_min']} dan Rp{$detail['harga_maks']}.");
            }
            // BR-24: driver tidak boleh menawar atau mengambil pesanan yang komisinya melebihi saldo.
            if ($menerima || ($peran === 'driver' && $harga !== null)) {
                wajibSaldoCukupKomisi($idDriver, $menerima ? ($terbaru['harga'] ?? $pesanan['harga_ajuan']) : $harga, $peran);
            }
            if ($menerima) {
                if ($idKendaraan === null) {
                    throw new KonflikPesanan('Driver memerlukan kendaraan aktif untuk menerima pesanan.');
                }
                $hargaFinal = $terbaru['harga'] ?? $pesanan['harga_ajuan'];
                if (!tetapkanDriverPesanan($idPesanan, $idDriver, $idKendaraan, $hargaFinal)) {
                    kedaluwarsakanPesananJikaLewatBatas($idPenumpang, $idPesanan);
                    return null;
                }
                catatKomisiKesepakatan($idPesanan, $hargaFinal);
            }
            if ($aksi === 'terima_awal' || $aksi === 'tolak_awal') {
                tambahTawaran($idPesanan, $idDriver, 0, $pesanan['maks_ronde'], 'penumpang',
                    $pesanan['harga_ajuan'], $menerima ? 'diterima' : 'ditolak');
            } else {
                $status = match ($aksi) {
                    'tolak' => 'ditolak',
                    'terima' => 'diterima',
                    default => 'diganti',
                };
                if ($idTawaran !== null && !ubahStatusTawaranMenunggu($idTawaran, $status)) {
                    throw new KonflikPesanan('Tawaran sudah berubah.');
                }
                if ($harga !== null) {
                    tambahTawaran($idPesanan, $idDriver, ($terbaru['ronde'] ?? 0) + 1, $pesanan['maks_ronde'], $peran, $harga);
                }
            }
            if ($menerima) {
                tutupTawaranMenunggu($idPesanan, false);
                return cariKesepakatan($idPesanan);
            }
            return sajikanTawaran(cariTawaranTerbaru($idPesanan, $idDriver));
        });
    } catch (PDOException $exception) {
        if (($exception->errorInfo[1] ?? null) === 1062
            && preg_match('/uq_tawaran_ronde|uq_tawaran_satu_diterima|uq_pesanan_driver_aktif/', $exception->errorInfo[2] ?? '')) {
            throw new KonflikPesanan('Tawaran atau penugasan driver sudah berubah.', 0, $exception);
        }
        throw $exception;
    }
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
    return $tawaran['tawaran_terakhir'] ? ['terima', 'tolak'] : ['terima', 'tawar_balik', 'tolak'];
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
                'driver' => [
                    'id_driver' => $id, 'nama' => $baris['nama'], 'foto_url' => $baris['foto_url'],
                    // BR-31: null berarti driver belum punya rating, frontend menampilkan "Baru".
                    'rata_rating' => $baris['rata_rating'] === null ? null : (float) $baris['rata_rating'],
                    'jarak_km' => $baris['jarak_ke_jemput_km'] === null ? null : round((float) $baris['jarak_ke_jemput_km'], 2),
                    'kendaraan' => $baris['plat_nomor'] === null ? null : [
                        'merek' => $baris['merek'], 'model' => $baris['model'],
                        'warna' => $baris['warna'], 'plat_nomor' => $baris['plat_nomor'],
                    ],
                ],
                'riwayat' => [],
            ];
            $kendaraanAktif = (bool) $baris['kendaraan_aktif'];
            unset($baris['kendaraan_aktif'], $baris['nama'], $baris['foto_url'], $baris['status_akun'], $baris['driver_sibuk'],
                $baris['merek'], $baris['model'], $baris['warna'], $baris['plat_nomor'], $baris['rata_rating'], $baris['jarak_ke_jemput_km']);
            $baris = sajikanTawaran($baris);
            $pasangan[$id]['riwayat'][] = $baris;
            $pasangan[$id]['tawaran_terbaru'] = $baris;
            $aksi = $bolehMerespons ? aksiResponsTawaran($baris, $peran) : [];
            $pasangan[$id]['aksi_diizinkan'] = $kendaraanAktif ? $aksi : array_values(array_diff($aksi, ['terima']));
        }
        $pesanan['kesempatan_awal'] = 1;
        $pesanan['kesepakatan'] = $pesanan['id_driver'] !== null && ($idDriver === null || $pesanan['id_driver'] === $idDriver)
            ? cariKesepakatan($idPesanan) : null;
        if ($pesanan['kesepakatan'] !== null) {
            $sepakat = $pesanan['kesepakatan'];
            $driver = cariPengguna($sepakat['id_driver']);
            $kendaraan = $sepakat['id_kendaraan'] === null ? null : cariKendaraan($sepakat['id_kendaraan']);
            $pesanan['kesepakatan']['driver'] = array_intersect_key($driver, array_flip(['nama', 'foto_url']));
            $pesanan['kesepakatan']['kendaraan'] = $kendaraan === null ? null : array_intersect_key($kendaraan,
                array_flip(['merek', 'model', 'warna', 'plat_nomor', 'foto_url']));
        }
        unset($pesanan['id_penumpang'], $pesanan['id_driver']);
        return [...$pesanan, 'penumpang' => ['nama' => $penumpang['nama'], 'foto_url' => $penumpang['foto_url']],
            'pasangan' => array_values($pasangan)];
    });
}

function catatKomisiKesepakatan(int $idPesanan, int $harga): void
{
    [$persen, $komisi] = hitungKomisi($harga);
    simpanKomisiKesepakatan($idPesanan, $persen, $komisi, $harga - $komisi);
}

/** Dipanggil dalam transaksi negosiasi, sebelum tawaran disimpan atau pesanan ditetapkan. */
function wajibSaldoCukupKomisi(int $idDriver, int $harga, string $peran): void
{
    [, $komisi] = hitungKomisi($harga);
    $dompet = kunciDompetDriver($idDriver);
    if ($komisi > 0 && ($dompet === null || $dompet['saldo'] < $komisi)) {
        // Penumpang tidak diberi tahu soal saldo driver.
        throw new KonflikPesanan($peran === 'driver'
            ? "Saldo dompet tidak cukup untuk komisi Rp{$komisi}. Minta top-up ke pengelola."
            : 'Driver belum dapat mengambil pesanan ini. Pilih tawaran lain.');
    }
}

/** Persentase dari pengaturan dan nominal komisi (dibulatkan ke rupiah terdekat) untuk satu harga. */
function hitungKomisi(int $harga): array
{
    $persen = ambilNilaiPengaturan('persen_komisi');
    if ($persen === null || !preg_match('/^\d+(?:\.\d{1,2})?$/D', $persen)) {
        throw new RuntimeException('Pengaturan persen_komisi tidak valid.');
    }
    [$utuh, $pecahan] = array_pad(explode('.', $persen), 2, '');
    if ((int) $utuh > 100) {
        throw new RuntimeException('Persentase komisi melebihi 100.');
    }
    $basisPoin = (int) $utuh * 100 + (int) str_pad($pecahan, 2, '0');
    if ($basisPoin > 10000) {
        throw new RuntimeException('Persentase komisi melebihi 100.');
    }
    return [$persen, intdiv($harga * $basisPoin + 5000, 10000)];
}

function sajikanTawaran(array $baris): array
{
    $baris['kesempatan'] = $baris['ronde'] + 1;
    $baris['batas_kesempatan'] = $baris['maks_ronde'] + 1;
    $baris['tawaran_terakhir'] = (bool) $baris['tawaran_terakhir'];
    return $baris;
}
