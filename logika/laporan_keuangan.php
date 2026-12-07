<?php
/**
 * Laporan keuangan per driver: saldo, top-up, komisi, dan pendapatan bersih per periode.
 * Modul : Dompet
 * Peran : Driver, Admin
 * FR    : FR-38
 * BR    : BR-22, BR-23, BR-35
 */

require_once __DIR__ . '/dompet.php';
require_once __DIR__ . '/../kueri/kueri_laporan_keuangan.php';
require_once __DIR__ . '/../rangka/validasi.php';

/** Periode bawaan: awal bulan ini sampai hari ini, dalam WIB seperti zona waktu koneksi database. */
function periodeBawaanKeuangan(array $periode): array
{
    $sekarang = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $periode['mulai'] ??= $sekarang->format('Y-m-01') . ' 00:00:00';
    $periode['akhir'] ??= $sekarang->format('Y-m-d') . ' 23:59:59';
    if ($periode['mulai'] > $periode['akhir']) {
        throw new InvalidArgumentException('Tanggal selesai harus sama dengan atau setelah tanggal mulai.');
    }
    return $periode;
}

/**
 * Driver hanya melihat laporan miliknya. Admin wajib mengirim id_driver.
 * Hanya perjalanan berstatus selesai yang dihitung; komisi tertunda dilaporkan terpisah.
 */
function ambilLaporanKeuanganDriver(array $pengguna, array $input = []): array
{
    wajibPeranDompet($pengguna, ['driver', 'admin']);
    $kolom = ['tanggal_mulai', 'tanggal_selesai', 'batas', 'offset'];
    $admin = $pengguna['peran'] === 'admin';
    if ($admin) {
        $kolom[] = 'id_driver';
    }
    validasiKolomDompet($input, $kolom);
    $idDriver = $admin ? idInputDompet($input, 'id_driver') : (int) $pengguna['id_pengguna'];
    $periode = periodeBawaanKeuangan(validasiPeriodeTanggal($input));
    [$batas, $offset] = validasiPaginasi($input);

    return dalamTransaksiDatabase(static function () use ($idDriver, $periode, $batas, $offset): array {
        $driver = cariDriverLaporan($idDriver) ?? throw new DompetTidakDitemukan('Driver tidak ditemukan.');
        $ringkasan = ringkasanPerjalananDriver($idDriver, $periode);
        foreach ($ringkasan as $kolom => $nilai) {
            $ringkasan[$kolom] = (int) $nilai;
        }
        $totalBaris = $ringkasan['jumlah_perjalanan'];
        $ringkasan = ['saldo_sekarang' => saldoDompetDriver($idDriver)] + $ringkasan
            + ['topup' => totalTopupAdmin($idDriver, $periode)];

        $perjalanan = daftarPerjalananLaporan($idDriver, $periode, $batas, $offset);
        foreach ($perjalanan as &$baris) {
            $baris['id_pesanan'] = (int) $baris['id_pesanan'];
            foreach (['harga_disepakati', 'nominal_komisi', 'pendapatan_bersih'] as $kolom) {
                $baris[$kolom] = $baris[$kolom] === null ? null : (int) $baris[$kolom];
            }
        }
        unset($baris);

        return [
            'driver' => [
                'id_driver' => (int) $driver['id_driver'],
                'nama' => $driver['nama'],
                'plat_nomor' => $driver['plat_nomor'],
            ],
            'periode' => [
                'tanggal_mulai' => substr($periode['mulai'], 0, 10),
                'tanggal_selesai' => substr($periode['akhir'], 0, 10),
            ],
            'ringkasan' => $ringkasan,
            'perjalanan' => $perjalanan,
            'total_baris' => $totalBaris,
        ];
    });
}
