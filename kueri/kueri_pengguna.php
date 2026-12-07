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

function daftarPengguna(int $batas = 20, int $offset = 0): array
{
    if ($batas < 1 || $batas > 100 || $offset < 0) {
        throw new InvalidArgumentException('Batas harus 1-100 dan offset tidak boleh negatif.');
    }

    $perintah = koneksiDatabase()->prepare('SELECT ' . KOLOM_PENGGUNA_PUBLIK . ' FROM pengguna ORDER BY id_pengguna DESC LIMIT :batas OFFSET :offset');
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

// ---- Atur ulang kata sandi (tabel reset_sandi; hanya hash token yang disimpan) ----

function cariPenggunaUntukReset(string $email): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT id_pengguna, nama, email FROM pengguna WHERE email = :email');
    $perintah->execute(['email' => $email]);
    return $perintah->fetch() ?: null;
}

function hitungPermintaanReset(int $idPengguna, int $menit): int
{
    $perintah = koneksiDatabase()->prepare('SELECT COUNT(*) FROM reset_sandi WHERE id_pengguna = :id AND dibuat_pada > DATE_SUB(NOW(), INTERVAL :menit MINUTE)');
    $perintah->execute(['id' => $idPengguna, 'menit' => $menit]);
    return (int) $perintah->fetchColumn();
}

/** Hanguskan semua token yang belum dipakai milik pengguna (token terbaru selalu satu-satunya yang sah). */
function hanguskanTokenReset(int $idPengguna): void
{
    koneksiDatabase()->prepare('UPDATE reset_sandi SET dipakai_pada = NOW() WHERE id_pengguna = :id AND dipakai_pada IS NULL')
        ->execute(['id' => $idPengguna]);
}

function tambahTokenReset(int $idPengguna, string $tokenHash, int $menitBerlaku): void
{
    koneksiDatabase()->prepare('INSERT INTO reset_sandi (id_pengguna, token_hash, kedaluwarsa_pada) VALUES (:id, :hash, DATE_ADD(NOW(), INTERVAL :menit MINUTE))')
        ->execute(['id' => $idPengguna, 'hash' => $tokenHash, 'menit' => $menitBerlaku]);
}

/** Token yang masih sah (belum dipakai dan belum kedaluwarsa). */
function cariTokenResetSah(string $tokenHash, bool $kunci = false): ?array
{
    $perintah = koneksiDatabase()->prepare(
        'SELECT id_reset, id_pengguna FROM reset_sandi WHERE token_hash = :hash AND dipakai_pada IS NULL AND kedaluwarsa_pada > NOW()'
        . ($kunci ? ' FOR UPDATE' : '')
    );
    $perintah->execute(['hash' => $tokenHash]);
    return $perintah->fetch() ?: null;
}

function tandaiTokenResetDipakai(int $idReset): void
{
    koneksiDatabase()->prepare('UPDATE reset_sandi SET dipakai_pada = NOW() WHERE id_reset = :id')->execute(['id' => $idReset]);
}
