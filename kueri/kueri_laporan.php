<?php
/**
 * Perintah SQL (PDO): Laporan dan sanksi.
 * Modul : Bantuan
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

/** Daftar laporan untuk admin, terbaru dulu; $status null = semua. */
function daftarLaporanAdmin(?string $status, int $batas, int $offset): array
{
    $sql = 'SELECT l.id_laporan, l.id_pesanan, l.kategori, l.status, l.dibuat_pada,
                   pel.nama AS nama_pelapor, pel.peran AS peran_pelapor,
                   ter.nama AS nama_terlapor, ter.peran AS peran_terlapor
            FROM laporan l
            JOIN pengguna pel ON pel.id_pengguna = l.id_pelapor
            JOIN pengguna ter ON ter.id_pengguna = l.id_terlapor'
        . ($status === null ? '' : ' WHERE l.status = :status')
        . ' ORDER BY l.dibuat_pada DESC, l.id_laporan DESC LIMIT :batas OFFSET :offset';
    $perintah = koneksiDatabase()->prepare($sql);
    if ($status !== null) {
        $perintah->bindValue(':status', $status);
    }
    $perintah->bindValue(':batas', $batas, PDO::PARAM_INT);
    $perintah->bindValue(':offset', $offset, PDO::PARAM_INT);
    $perintah->execute();
    return $perintah->fetchAll();
}

/** [status => jumlah] untuk lencana filter. */
function hitungLaporanPerStatus(): array
{
    $hasil = koneksiDatabase()->query('SELECT status, COUNT(*) AS jumlah FROM laporan GROUP BY status')->fetchAll();
    return array_column($hasil, 'jumlah', 'status');
}

/** Kunci baris laporan sebelum keputusan agar dua admin tidak menimpa satu sama lain. */
function kunciLaporan(int $id): bool
{
    $perintah = koneksiDatabase()->prepare('SELECT id_laporan FROM laporan WHERE id_laporan = :id FOR UPDATE');
    $perintah->execute(['id' => $id]);
    return $perintah->fetchColumn() !== false;
}

/** Detail laporan beserta pihak, pesanan, dan sanksi (jika ada). */
function cariLaporanDetail(int $id): ?array
{
    $perintah = koneksiDatabase()->prepare(
        'SELECT l.id_laporan, l.id_pesanan, l.id_pelapor, l.id_terlapor, l.kategori, l.deskripsi,
                l.foto_bukti_url, l.status, l.catatan_admin, l.dibuat_pada, l.ditinjau_pada, l.diselesaikan_pada,
                pel.nama AS nama_pelapor, pel.peran AS peran_pelapor,
                ter.nama AS nama_terlapor, ter.peran AS peran_terlapor, ter.status_akun AS status_akun_terlapor,
                ps.jemput_alamat, ps.tujuan_alamat, ps.harga_ajuan, ps.harga_disepakati, ps.dibuat_pada AS waktu_pesanan,
                s.jenis AS jenis_sanksi, s.alasan AS alasan_sanksi, s.waktu_berakhir AS sanksi_berakhir
         FROM laporan l
         JOIN pengguna pel ON pel.id_pengguna = l.id_pelapor
         JOIN pengguna ter ON ter.id_pengguna = l.id_terlapor
         JOIN pesanan ps ON ps.id_pesanan = l.id_pesanan
         LEFT JOIN sanksi s ON s.id_laporan = l.id_laporan
         WHERE l.id_laporan = :id'
    );
    $perintah->execute(['id' => $id]);
    return $perintah->fetch() ?: null;
}

function hitungLaporanSebelumnya(int $idTerlapor, int $kecualiLaporan): int
{
    $perintah = koneksiDatabase()->prepare('SELECT COUNT(*) FROM laporan WHERE id_terlapor = :t AND id_laporan <> :k');
    $perintah->execute(['t' => $idTerlapor, 'k' => $kecualiLaporan]);
    return (int) $perintah->fetchColumn();
}

/** Simpan keputusan admin; ditinjau_pada hanya terisi sekali, diselesaikan_pada hanya untuk status akhir. */
function ubahKeputusanLaporan(int $id, string $status, int $idAdmin, string $catatan): void
{
    koneksiDatabase()->prepare(
        "UPDATE laporan
         SET status = :status, id_admin_peninjau = :admin, catatan_admin = :catatan,
             ditinjau_pada = COALESCE(ditinjau_pada, NOW()),
             diselesaikan_pada = IF(:status_akhir IN ('selesai', 'ditolak'), NOW(), NULL)
         WHERE id_laporan = :id"
    )->execute(['status' => $status, 'admin' => $idAdmin, 'catatan' => $catatan, 'status_akhir' => $status, 'id' => $id]);
}

/** $data: id_laporan (boleh null), id_pengguna, id_admin, jenis, alasan, waktu_berakhir (boleh null). */
function tambahSanksi(array $data): int
{
    koneksiDatabase()->prepare(
        'INSERT INTO sanksi (id_laporan, id_pengguna, id_admin, jenis, alasan, waktu_berakhir)
         VALUES (:id_laporan, :id_pengguna, :id_admin, :jenis, :alasan, :waktu_berakhir)'
    )->execute([
        'id_laporan' => $data['id_laporan'],
        'id_pengguna' => $data['id_pengguna'],
        'id_admin' => $data['id_admin'],
        'jenis' => $data['jenis'],
        'alasan' => $data['alasan'],
        'waktu_berakhir' => $data['waktu_berakhir'],
    ]);
    return (int) koneksiDatabase()->lastInsertId();
}

/** True jika waktu (Y-m-d H:i:s) sudah lewat atau sama dengan NOW() di database. */
function waktuSudahLewat(string $waktu): bool
{
    $perintah = koneksiDatabase()->prepare('SELECT :waktu <= NOW()');
    $perintah->execute(['waktu' => $waktu]);
    return (bool) $perintah->fetchColumn();
}

/** Penangguhan yang masih berlaku untuk daftar pengguna: [id_pengguna => [waktu_berakhir, alasan]]. */
function daftarPenangguhanBerlaku(array $idPengguna): array
{
    if ($idPengguna === []) {
        return [];
    }
    $penanda = implode(',', array_fill(0, count($idPengguna), '?'));
    $perintah = koneksiDatabase()->prepare(
        "SELECT id_pengguna, waktu_berakhir, alasan
         FROM sanksi
         WHERE jenis = 'penangguhan_sementara' AND waktu_berakhir > NOW() AND id_pengguna IN ($penanda)
         ORDER BY waktu_berakhir ASC"
    );
    $perintah->execute(array_values($idPengguna));
    $hasil = [];
    foreach ($perintah->fetchAll() as $baris) {
        // urut naik, jadi baris terakhir per pengguna = masa berlaku terpanjang
        $hasil[(int) $baris['id_pengguna']] = ['waktu_berakhir' => $baris['waktu_berakhir'], 'alasan' => $baris['alasan']];
    }
    return $hasil;
}

/**
 * Aktifkan kembali akun 'ditangguhkan' yang semua penangguhannya sudah berakhir.
 * Akun yang ditangguhkan tanpa catatan sanksi (data lama) tidak disentuh.
 */
function pulihkanPenangguhanKedaluwarsa(?int $idPengguna = null): int
{
    $sql = "UPDATE pengguna p SET p.status_akun = 'aktif'
            WHERE p.status_akun = 'ditangguhkan'
              AND EXISTS (SELECT 1 FROM sanksi s WHERE s.id_pengguna = p.id_pengguna AND s.jenis = 'penangguhan_sementara')
              AND NOT EXISTS (SELECT 1 FROM sanksi s WHERE s.id_pengguna = p.id_pengguna
                              AND s.jenis = 'penangguhan_sementara' AND s.waktu_berakhir > NOW())"
        . ($idPengguna === null ? '' : ' AND p.id_pengguna = :id');
    $perintah = koneksiDatabase()->prepare($sql);
    $perintah->execute($idPengguna === null ? [] : ['id' => $idPengguna]);
    return $perintah->rowCount();
}
