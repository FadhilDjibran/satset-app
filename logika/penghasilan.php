<?php
/**
 * Laporan penghasilan platform: komisi dari perjalanan selesai per periode.
 * Modul : Dompet, Admin
 * Peran : Admin
 * FR    : FR-37
 * BR    : BR-22, BR-35
 */

require_once __DIR__ . '/dompet.php';
require_once __DIR__ . '/../kueri/kueri_penghasilan.php';
require_once __DIR__ . '/../kueri/kueri_pengaturan.php';
require_once __DIR__ . '/../rangka/validasi.php';

const KELOMPOK_LAPORAN_PENGHASILAN = ['harian', 'bulanan', 'driver'];

/** Periode bawaan: awal bulan ini sampai hari ini, dalam WIB seperti zona waktu koneksi database. */
function periodeBawaanPenghasilan(array $periode): array
{
    $sekarang = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $periode['mulai'] ??= $sekarang->format('Y-m-01') . ' 00:00:00';
    $periode['akhir'] ??= $sekarang->format('Y-m-d') . ' 23:59:59';
    if ($periode['mulai'] > $periode['akhir']) {
        throw new InvalidArgumentException('Tanggal selesai harus sama dengan atau setelah tanggal mulai.');
    }
    return $periode;
}

/** Hanya admin. Hanya perjalanan berstatus selesai yang dihitung; komisi tertunda dilaporkan terpisah. */
function ambilLaporanPenghasilan(array $pengguna, array $input = []): array
{
    wajibPeranDompet($pengguna, ['admin']);
    validasiKolomDompet($input, ['tanggal_mulai', 'tanggal_selesai', 'kelompok', 'batas', 'offset']);
    $kelompok = $input['kelompok'] ?? 'harian';
    if (!is_string($kelompok) || !in_array($kelompok, KELOMPOK_LAPORAN_PENGHASILAN, true)) {
        throw new InvalidArgumentException('kelompok harus harian, bulanan, atau driver.');
    }
    $periode = periodeBawaanPenghasilan(validasiPeriodeTanggal($input));
    [$batas, $offset] = validasiPaginasi($input + ['batas' => 31]);

    return dalamTransaksiDatabase(static function () use ($kelompok, $periode, $batas, $offset): array {
        $ringkasan = ringkasanPenghasilan($periode);
        foreach ($ringkasan as $kolom => $nilai) {
            $ringkasan[$kolom] = (int) $nilai;
        }
        $persen = ambilNilaiPengaturan('persen_komisi');
        $ringkasan['persen_komisi'] = is_numeric($persen) ? $persen + 0 : null;

        $hasil = rincianPenghasilan($kelompok, $periode, $batas, $offset);
        foreach ($hasil['rincian'] as &$baris) {
            $baris['id_driver'] = $baris['id_driver'] === null ? null : (int) $baris['id_driver'];
            foreach (['jumlah_perjalanan', 'total_nilai', 'komisi_diterima'] as $kolom) {
                $baris[$kolom] = (int) $baris[$kolom];
            }
        }
        unset($baris);

        return [
            'periode' => [
                'tanggal_mulai' => substr($periode['mulai'], 0, 10),
                'tanggal_selesai' => substr($periode['akhir'], 0, 10),
            ],
            'kelompok' => $kelompok,
            'ringkasan' => $ringkasan,
            'rincian' => $hasil['rincian'],
            'total_baris' => $hasil['total_baris'],
        ];
    });
}
