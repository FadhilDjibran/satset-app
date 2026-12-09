<?php
/**
 * Perintah SQL (PDO): Pengguna, profil, dan penangguhan.
 * Modul : Akun, Admin
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

// Hash kata sandi hanya dibaca oleh alur autentikasi, bukan respons profil.
const KOLOM_PENGGUNA_PUBLIK = 'id_pengguna, nama, email, nomor_hp, peran, status_akun, foto_url, dibuat_pada, diperbarui_pada';

/** Hanya dipakai logika login; jangan kembalikan password_hash sebagai JSON. */
function cariPenggunaUntukLogin(string $email): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT id_pengguna, kata_sandi_hash, status_akun FROM pengguna WHERE email = :email');
    $perintah->execute(['email' => $email]);
    return $perintah->fetch() ?: null;
}

function cariPengguna(int $id): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT ' . KOLOM_PENGGUNA_PUBLIK . ' FROM pengguna WHERE id_pengguna = :id');
    $perintah->execute(['id' => $id]);
    return $perintah->fetch() ?: null;
}

function kunciPenumpangAktif(int $id): bool
{
    $perintah = koneksiDatabase()->prepare("SELECT id_pengguna FROM pengguna
        WHERE id_pengguna = :id AND peran = 'penumpang' AND status_akun = 'aktif' FOR UPDATE");
    $perintah->execute(['id' => $id]);
    return $perintah->fetchColumn() !== false;
}

// Kolom daftar pengguna diberi awalan tabel karena daftar juga menggabung kendaraan (foto_url dan dibuat_pada ada di keduanya).
const KOLOM_DAFTAR_PENGGUNA = 'p.id_pengguna, p.nama, p.email, p.nomor_hp, p.peran, p.status_akun, p.foto_url, p.dibuat_pada, p.diperbarui_pada';

/**
 * Daftar pengguna, opsional hanya satu peran. Selain kolom akun, tiap baris memuat rata_rating (null bila belum pernah dinilai),
 * jumlah_pesanan (hanya penumpang) dan kolom kendaraan_* dari kendaraan aktif (hanya driver); selain itu null.
 */
function daftarPengguna(int $batas = 20, int $offset = 0, ?string $peran = null): array
{
    if ($batas < 1 || $batas > 100 || $offset < 0) {
        throw new InvalidArgumentException('Batas harus 1-100 dan offset tidak boleh negatif.');
    }

    $sql = 'SELECT ' . KOLOM_DAFTAR_PENGGUNA . ",
        (SELECT v.rata_rata FROM v_rating_pengguna v WHERE v.id_pengguna = p.id_pengguna) AS rata_rating,
        IF(p.peran = 'penumpang', (SELECT COUNT(*) FROM pesanan ps WHERE ps.id_penumpang = p.id_pengguna), NULL) AS jumlah_pesanan,
        k.merek AS kendaraan_merek, k.model AS kendaraan_model, k.plat_nomor AS kendaraan_plat, k.warna AS kendaraan_warna
        FROM pengguna p LEFT JOIN kendaraan k ON k.kunci_aktif = p.id_pengguna";
    if ($peran !== null) {
        $sql .= ' WHERE p.peran = :peran';
    }
    $perintah = koneksiDatabase()->prepare($sql . ' ORDER BY p.id_pengguna DESC LIMIT :batas OFFSET :offset');
    if ($peran !== null) {
        $perintah->bindValue(':peran', $peran);
    }
    $perintah->bindValue(':batas', $batas, PDO::PARAM_INT);
    $perintah->bindValue(':offset', $offset, PDO::PARAM_INT);
    $perintah->execute();
    return $perintah->fetchAll();
}

function tambahPengguna(array $data): int
{
    $perintah = koneksiDatabase()->prepare(
        'INSERT INTO pengguna (nama, email, nomor_hp, kata_sandi_hash, peran, foto_url, status_akun) VALUES (:nama, :email, :nomor_hp, :kata_sandi_hash, :peran, :foto_url, :status_akun)'
    );
    $perintah->execute([
        'nama' => $data['nama'],
        'email' => $data['email'],
        'nomor_hp' => $data['nomor_hp'],
        'kata_sandi_hash' => $data['kata_sandi_hash'],
        'peran' => $data['peran'],
        'foto_url' => $data['foto_url'] ?? null,
        'status_akun' => $data['status_akun'] ?? 'aktif',
    ]);
    return (int) koneksiDatabase()->lastInsertId();
}


function ubahPengguna(int $id, array $data): bool
{
    $diizinkan = ['nama', 'email', 'nomor_hp', 'kata_sandi_hash', 'foto_url', 'status_akun'];
    $kolom = array_intersect_key($data, array_flip($diizinkan));
    if ($kolom === []) {
        throw new InvalidArgumentException('Tidak ada kolom pengguna yang dapat diubah.');
    }

    $set = implode(', ', array_map(static fn ($nama) => "`{$nama}` = :{$nama}", array_keys($kolom)));
    $perintah = koneksiDatabase()->prepare("UPDATE pengguna SET {$set} WHERE id_pengguna = :id");
    $perintah->execute([...$kolom, 'id' => $id]);
    return $perintah->rowCount() > 0;
}

function hapusPengguna(int $id): bool
{
    // Tidak menghapus riwayat/FK. DELETE API bermakna penonaktifan akun.
    $perintah = koneksiDatabase()->prepare("UPDATE pengguna SET status_akun = 'nonaktif' WHERE id_pengguna = :id");
    $perintah->execute(['id' => $id]);
    return cariPengguna($id) !== null;
}
