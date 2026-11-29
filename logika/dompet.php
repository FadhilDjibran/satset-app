<?php
/**
 * Saldo, top-up, rincian pendapatan, dan komisi.
 * Modul : Dompet
 * Peran : Driver, Admin
 * FR    : FR-23 s.d. FR-26
 * BR    : BR-20 s.d. BR-25
 */

require_once __DIR__ . '/../kueri/kueri_dompet.php';
require_once __DIR__ . '/../kueri/kueri_transaksi.php';
require_once __DIR__ . '/../kueri/kueri_pengaturan.php';
require_once __DIR__ . '/../kueri/kueri_detail_pesanan.php';
require_once __DIR__ . '/../kueri/kueri_pesanan.php';
require_once __DIR__ . '/../rangka/validasi.php';

class AksesDompetDitolak extends RuntimeException
{
}

class DompetTidakDitemukan extends RuntimeException
{
}

class KonflikDompet extends RuntimeException
{
}

/** Transaksi database dikelola service pembuatan akun, bukan service ini. */
function buatDompetAwalDriver(int $idDriver): void
{
    $saldo = filter_var(ambilNilaiPengaturan('saldo_awal_driver'), FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    if ($saldo === false) {
        throw new RuntimeException('Pengaturan saldo awal driver belum valid.');
    }
    $idDompet = tambahDompetDriver($idDriver, $saldo);
    if ($saldo > 0) {
        catatSaldoAwalDompet($idDompet, $saldo);
    }
}

/** Pemanggil mengunci pesanan dan detailnya serta mengelola transaksi database. */
function potongKomisiPerjalanan(int $idDriver, int $idPesanan, int $nominal): string
{
    if ($nominal === 0) {
        return 'dipotong';
    }

    $dompet = kunciDompetDriver($idDriver);
    if ($dompet === null) {
        throw new RuntimeException('Dompet driver tidak ditemukan.');
    }
    if ($dompet['saldo'] < $nominal) {
        return 'tertunda';
    }

    $sisa = $dompet['saldo'] - $nominal;
    simpanSaldoDompet($dompet['id_dompet'], $sisa);
    catatPotonganKomisi($dompet['id_dompet'], $idPesanan, $nominal, $dompet['saldo'], $sisa);
    return 'dipotong';
}

function komisiPerjalananLengkap(array $detail): bool
{
    return isset($detail['persen_komisi'], $detail['nominal_komisi'], $detail['pendapatan_bersih']);
}

/** Identitas pengguna harus berasal dari autentikasi pemanggil. */
function wajibPeranDompet(array $pengguna, array $peran): void
{
    if (!in_array($pengguna['peran'], $peran, true)) {
        throw new AksesDompetDitolak('Akses hanya untuk ' . implode(' atau ', $peran) . '.');
    }
}

function validasiKolomDompet(array $input, array $kolom): void
{
    if (array_diff_key($input, array_flip($kolom)) !== []) {
        throw new InvalidArgumentException('Parameter tidak dikenal untuk operasi dompet ini.');
    }
}

function idInputDompet(array $input, string $kolom): int
{
    return validasiBilanganBulat($input[$kolom] ?? null, $kolom, 1, 4294967295);
}

function paginasiDompet(array $input): array
{
    return [
        validasiBilanganBulat(array_key_exists('batas', $input) ? $input['batas'] : 20, 'batas', 1, 100),
        validasiBilanganBulat(array_key_exists('offset', $input) ? $input['offset'] : 0, 'offset', 0, PHP_INT_MAX),
    ];
}

function periodeDompet(array $input): array
{
    $periode = [];
    foreach (['tanggal_mulai' => 'mulai', 'tanggal_selesai' => 'akhir'] as $kolom => $batas) {
        if (!array_key_exists($kolom, $input)) {
            continue;
        }
        $tanggal = $input[$kolom];
        if (!is_string($tanggal) || !preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $tanggal, $bagian)
            || !checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            throw new InvalidArgumentException("{$kolom} harus berupa tanggal valid dengan format YYYY-MM-DD.");
        }
        $periode[$batas] = $tanggal . ($batas === 'mulai' ? ' 00:00:00' : ' 23:59:59');
    }
    if (isset($periode['mulai'], $periode['akhir']) && $periode['mulai'] > $periode['akhir']) {
        throw new InvalidArgumentException('Tanggal selesai harus sama dengan atau setelah tanggal mulai.');
    }
    return $periode;
}

function ambilDompet(array $pengguna, array $input = []): array
{
    wajibPeranDompet($pengguna, ['driver', 'admin']);
    $idDriver = null;
    if ($pengguna['peran'] === 'driver') {
        validasiKolomDompet($input, []);
        $idDriver = (int) $pengguna['id_pengguna'];
    } elseif (array_key_exists('id_driver', $input)) {
        validasiKolomDompet($input, ['id_driver']);
        $idDriver = idInputDompet($input, 'id_driver');
    } else {
        validasiKolomDompet($input, ['batas', 'offset']);
    }
    [$batas, $offset] = paginasiDompet($input);
    $daftar = daftarDompetDriver($idDriver, $batas, $offset);
    foreach ($daftar as &$dompet) {
        if ($dompet['nominal_tertunda_diketahui'] !== null) {
            $dompet['nominal_tertunda_diketahui'] = (int) $dompet['nominal_tertunda_diketahui'];
        }
    }
    if ($idDriver === null) {
        return $daftar;
    }
    return $daftar[0] ?? throw new DompetTidakDitemukan('Dompet driver tidak ditemukan.');
}

function ambilTransaksiDompet(array $pengguna, array $input = []): array
{
    wajibPeranDompet($pengguna, ['driver', 'admin']);
    $admin = $pengguna['peran'] === 'admin';
    $driver = $admin ? null : (int) $pengguna['id_pengguna'];
    if (array_key_exists('id_transaksi', $input)) {
        validasiKolomDompet($input, ['id_transaksi']);
        return cariTransaksiDompet(idInputDompet($input, 'id_transaksi'), $driver)
            ?? throw new DompetTidakDitemukan('Transaksi tidak ditemukan.');
    }

    $kolom = ['jenis', 'tanggal_mulai', 'tanggal_selesai', 'batas', 'offset'];
    if ($admin) {
        $kolom[] = 'id_driver';
        if (array_key_exists('id_driver', $input)) {
            $driver = idInputDompet($input, 'id_driver');
        }
    }
    validasiKolomDompet($input, $kolom);
    if (array_key_exists('jenis', $input) && !in_array($input['jenis'], ['topup', 'komisi'], true)) {
        throw new InvalidArgumentException('Jenis transaksi harus topup atau komisi.');
    }
    return daftarTransaksiDompet($driver, $input['jenis'] ?? null, periodeDompet($input), ...paginasiDompet($input));
}

function topupDompet(array $pengguna, array $input): array
{
    wajibPeranDompet($pengguna, ['admin']);
    validasiKolomDompet($input, ['id_driver', 'nominal', 'keterangan']);
    $admin = (int) $pengguna['id_pengguna'];
    $driver = idInputDompet($input, 'id_driver');
    $nominal = validasiBilanganBulat($input['nominal'] ?? null, 'nominal', 1, 2147483647);
    $keterangan = $input['keterangan'] ?? null;
    if ($keterangan !== null && (!is_string($keterangan) || !mb_check_encoding($keterangan, 'UTF-8')
        || mb_strlen($keterangan, 'UTF-8') > 255)) {
        throw new InvalidArgumentException('Keterangan harus berupa teks maksimal 255 karakter.');
    }

    return dalamTransaksiDatabase(static function () use ($admin, $driver, $nominal, $keterangan): array {
        $tertunda = kunciKomisiTertundaDriver($driver);
        $dompet = kunciDompetDriver($driver);
        if ($dompet === null) {
            throw new DompetTidakDitemukan('Dompet driver tidak ditemukan.');
        }
        $sebelum = $dompet['saldo'];
        if ($nominal > 2147483647 - $sebelum) {
            throw new KonflikDompet('Saldo akhir melebihi batas dompet.');
        }
        $sesudah = $sebelum + $nominal;
        simpanSaldoDompet($dompet['id_dompet'], $sesudah);
        $id = catatTopupAdmin($admin, $dompet['id_dompet'], $nominal, $sebelum, $sesudah, $keterangan);
        lunasiKomisiTertundaDriver($driver, $tertunda);
        return cariTransaksiDompet($id, $driver);
    });
}

function ambilPendapatanDriver(array $pengguna, array $input = []): array
{
    wajibPeranDompet($pengguna, ['driver']);
    validasiKolomDompet($input, ['tanggal_mulai', 'tanggal_selesai', 'batas', 'offset']);
    $periode = periodeDompet($input);
    [$batas, $offset] = paginasiDompet($input);
    return dalamTransaksiDatabase(static function () use ($pengguna, $periode, $batas, $offset): array {
        $data = pendapatanPerjalananSelesai((int) $pengguna['id_pengguna'], $periode, $batas, $offset);
        foreach ($data['ringkasan'] as $kolom => $nilai) {
            $data['ringkasan'][$kolom] = $nilai === null ? null : (int) $nilai;
        }
        return $data;
    });
}

/** Dipanggil dalam transaksi topup, sebelum mengunci dompet. */
function kunciKomisiTertundaDriver(int $idDriver): array
{
    $tertunda = [];
    foreach (kunciPesananSelesaiDriver($idDriver) as $id) {
        $detail = cariDetailPesanan((int) $id, true);
        if ($detail !== null && $detail['status_komisi'] === 'tertunda') {
            if (adaTransaksiKomisiPesanan((int) $id)) {
                throw new KonflikDompet('Komisi tertunda sudah memiliki transaksi potongan. Periksa riwayat pesanan.');
            }
            if (komisiPerjalananLengkap($detail)) {
                $tertunda[] = $detail;
            }
        }
    }
    usort($tertunda, static fn (array $a, array $b): int =>
        [$a['waktu_selesai'], $a['id_pesanan']] <=> [$b['waktu_selesai'], $b['id_pesanan']]);
    return $tertunda;
}

/** Pesanan, detail, dan dompet sudah terkunci oleh transaksi topup. */
function lunasiKomisiTertundaDriver(int $idDriver, array $tertunda): void
{
    foreach ($tertunda as $detail) {
        $status = potongKomisiPerjalanan($idDriver, $detail['id_pesanan'], $detail['nominal_komisi']);
        if ($status === 'tertunda') {
            break;
        }
        tandaiKomisiDipotong($detail['id_pesanan']);
    }
}
