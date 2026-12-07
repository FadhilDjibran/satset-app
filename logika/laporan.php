<?php
/**
 * Laporan, status, dan sanksi.
 * Modul : Bantuan
 * Peran : Semua
 * FR    : FR-28, FR-29, FR-30
 * BR    : BR-26 s.d. BR-29
 */

require_once __DIR__ . '/../kueri/kueri_laporan.php';
require_once __DIR__ . '/../kueri/kueri_pengguna.php';

class LaporanTidakDitemukan extends RuntimeException
{
}

/** Aturan alur yang dilanggar (laporan sudah final, sanksi sebelum ditinjau, dst.). */
class KonflikLaporan extends RuntimeException
{
}

const LABEL_KATEGORI_LAPORAN = [
    'tidak_membayar' => 'Tidak membayar',
    'menunggu_terlalu_lama' => 'Menunggu terlalu lama',
    'perilaku_tidak_sopan' => 'Perilaku tidak sopan',
    'order_bermasalah' => 'Order bermasalah',
    'sengketa_tarif' => 'Sengketa tarif',
    'pembatalan' => 'Pembatalan',
    'penumpang_atau_driver_tidak_ditemukan' => 'Tidak ditemukan',
    'lainnya' => 'Lainnya',
];

const LABEL_STATUS_LAPORAN = ['baru' => 'Baru', 'ditinjau' => 'Ditinjau', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak'];

/** Pilihan sanksi di form tinjau -> nilai ENUM sanksi.jenis (null = tidak ada sanksi). */
const JENIS_SANKSI_FORM = [
    'tidak_ada' => null,
    'peringatan' => 'peringatan',
    'penangguhan_sementara' => 'penangguhan_sementara',
    'penonaktifan' => 'penonaktifan',
];

/** Daftar laporan masuk untuk admin (FR-30). */
function ambilDaftarLaporanAdmin(?string $status = null, int $batas = 100, int $offset = 0): array
{
    if ($status !== null && !isset(LABEL_STATUS_LAPORAN[$status])) {
        throw new InvalidArgumentException('Status laporan tidak valid.');
    }
    if ($batas < 1 || $batas > 200 || $offset < 0) {
        throw new InvalidArgumentException('Batas harus 1-200 dan offset tidak boleh negatif.');
    }
    return daftarLaporanAdmin($status, $batas, $offset);
}

/** Jumlah laporan per status, semua status selalu ada (0 jika kosong). */
function ambilJumlahLaporanPerStatus(): array
{
    $hasil = array_fill_keys(array_keys(LABEL_STATUS_LAPORAN), 0);
    foreach (hitungLaporanPerStatus() as $status => $jumlah) {
        $hasil[$status] = (int) $jumlah;
    }
    return $hasil;
}

function ambilDetailLaporanAdmin(int $id): array
{
    if ($id < 1) {
        throw new InvalidArgumentException('id laporan harus bilangan bulat positif.');
    }
    $laporan = cariLaporanDetail($id);
    if ($laporan === null) {
        throw new LaporanTidakDitemukan('Laporan tidak ditemukan.');
    }
    $laporan['laporan_sebelumnya'] = hitungLaporanSebelumnya((int) $laporan['id_terlapor'], $id);
    return $laporan;
}

/**
 * Keputusan admin atas satu laporan: ubah status + (opsional) sanksi untuk terlapor.
 * $input: status (ditinjau|selesai|ditolak), sanksi (kunci JENIS_SANKSI_FORM),
 *         berlaku_sampai (Y-m-d, wajib untuk penangguhan), alasan (wajib).
 */
function putuskanLaporan(int $idLaporan, int $idAdmin, array $input): array
{
    $status = (string) ($input['status'] ?? '');
    if (!in_array($status, ['ditinjau', 'selesai', 'ditolak'], true)) {
        throw new InvalidArgumentException('Status keputusan harus Ditinjau, Selesai, atau Ditolak.');
    }
    $kunciSanksi = (string) ($input['sanksi'] ?? 'tidak_ada');
    if (!array_key_exists($kunciSanksi, JENIS_SANKSI_FORM)) {
        throw new InvalidArgumentException('Jenis sanksi tidak valid.');
    }
    $jenis = JENIS_SANKSI_FORM[$kunciSanksi];
    $alasan = trim((string) ($input['alasan'] ?? ''));
    if ($alasan === '') {
        throw new InvalidArgumentException('Alasan keputusan wajib diisi.');
    }

    dalamTransaksiDatabase(static function () use ($idLaporan, $idAdmin, $status, $jenis, $alasan, $input): void {
        if (!kunciLaporan($idLaporan)) {
            throw new LaporanTidakDitemukan('Laporan tidak ditemukan.');
        }
        $laporan = ambilDetailLaporanAdmin($idLaporan);
        if (in_array($laporan['status'], ['selesai', 'ditolak'], true)) {
            throw new KonflikLaporan('Laporan sudah ' . strtolower(LABEL_STATUS_LAPORAN[$laporan['status']]) . ' dan tidak dapat diubah lagi.');
        }
        if ($jenis !== null) {
            // BR-28: sanksi hanya setelah laporan benar-benar ditinjau, dan dijatuhkan saat laporan diselesaikan.
            if ($laporan['status'] !== 'ditinjau') {
                throw new KonflikLaporan('Sanksi hanya dapat diberikan setelah status Ditinjau. Simpan status Ditinjau dulu, lalu putuskan.');
            }
            if ($status !== 'selesai') {
                throw new KonflikLaporan('Sanksi diberikan bersamaan dengan status Selesai.');
            }
        }

        ubahKeputusanLaporan($idLaporan, $status, $idAdmin, $alasan);
        if ($jenis !== null) {
            beriSanksiPengguna(
                (int) $laporan['id_terlapor'],
                $idAdmin,
                $jenis,
                $alasan,
                $jenis === 'penangguhan_sementara' ? (string) ($input['berlaku_sampai'] ?? '') : null,
                $idLaporan
            );
        }
    });

    return ambilDetailLaporanAdmin($idLaporan);
}

/**
 * Catat sanksi (BR-29: alasan tertulis, penangguhan punya masa berlaku) dan terapkan ke akun.
 * Dipakai keputusan laporan dan Kelola Pengguna ($idLaporan null). Panggil di dalam transaksi.
 */
function beriSanksiPengguna(int $idPengguna, int $idAdmin, string $jenis, string $alasan, ?string $berlakuSampai, ?int $idLaporan): int
{
    $alasan = trim($alasan);
    if (mb_strlen($alasan, 'UTF-8') < 10) {
        throw new InvalidArgumentException('Alasan sanksi minimal 10 karakter (BR-29).');
    }
    if (!in_array($jenis, ['peringatan', 'penangguhan_sementara', 'penonaktifan'], true)) {
        throw new InvalidArgumentException('Jenis sanksi tidak valid.');
    }
    $target = cariPengguna($idPengguna);
    if ($target === null) {
        throw new InvalidArgumentException('Pengguna yang dikenai sanksi tidak ditemukan.');
    }
    if ($target['peran'] === 'admin') {
        throw new InvalidArgumentException('Akun pengelola tidak dapat dikenai sanksi.');
    }

    $waktuBerakhir = null;
    if ($jenis === 'penangguhan_sementara') {
        $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $berlakuSampai);
        $galat = DateTimeImmutable::getLastErrors();
        if ($tanggal === false || ($galat !== false && ($galat['warning_count'] > 0 || $galat['error_count'] > 0))) {
            throw new InvalidArgumentException('Masa berlaku penangguhan wajib diisi dengan tanggal yang valid.');
        }
        $waktuBerakhir = $tanggal->setTime(23, 59, 59)->format('Y-m-d H:i:s');
        if (waktuSudahLewat($waktuBerakhir)) {
            throw new InvalidArgumentException('Masa berlaku penangguhan harus setelah hari ini.');
        }
    }

    $idSanksi = tambahSanksi([
        'id_laporan' => $idLaporan,
        'id_pengguna' => $idPengguna,
        'id_admin' => $idAdmin,
        'jenis' => $jenis,
        'alasan' => $alasan,
        'waktu_berakhir' => $waktuBerakhir,
    ]);
    if ($jenis === 'penangguhan_sementara') {
        ubahPengguna($idPengguna, ['status_akun' => 'ditangguhkan']);
    } elseif ($jenis === 'penonaktifan') {
        ubahPengguna($idPengguna, ['status_akun' => 'nonaktif']);
    }
    return $idSanksi;
}
