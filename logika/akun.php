<?php
/**
 * Registrasi, login, sesi, dan pembatasan peran.
 * Modul : Akun
 * Peran : Semua
 * FR    : FR-01, FR-02, FR-03, FR-04 (+ atur ulang kata sandi, di luar FR)
 * BR    : BR-01, BR-02, BR-04
 */

require_once __DIR__ . '/../kueri/kueri_pengguna.php';
require_once __DIR__ . '/../rangka/sesi.php';
require_once __DIR__ . '/pengguna.php';
require_once __DIR__ . '/laporan.php';

/** Service registrasi publik; tidak membutuhkan atau membuat sesi login. */
function registrasiDriver(array $input, ?array $foto = null, ?array $fotoKendaraan = null): array
{
    return registrasiAkun($input, 'driver', $foto, $fotoKendaraan);
}

function registrasiPenumpang(array $input, ?array $foto = null): array
{
    return registrasiAkun($input, 'penumpang', $foto);
}

/** Peran berasal dari endpoint, bukan dari body yang dikirim guest. */
function registrasiAkun(array $input, string $peran, ?array $foto = null, ?array $fotoKendaraan = null): array
{
    if (!in_array($peran, ['driver', 'penumpang'], true)) {
        throw new InvalidArgumentException('Registrasi hanya untuk driver atau penumpang.');
    }
    $kendaraan = null;
    if ($peran === 'driver') {
        $kendaraan = $input['kendaraan'] ?? null;
        // JSON object dan grup form-data kendaraan[...] memakai struktur yang sama.
        if ($kendaraan instanceof stdClass) {
            $kendaraan = (array) $kendaraan;
        }
        if (!is_array($kendaraan)) {
            throw new InvalidArgumentException('Data kendaraan wajib diisi saat registrasi driver.');
        }
        unset($input['kendaraan']);
    }
    $diizinkan = ['nama', 'email', 'nomor_hp', 'password', 'foto_url'];
    foreach ($input as $kolom => $_) {
        if (!in_array($kolom, $diizinkan, true)) {
            throw new InvalidArgumentException("Kolom {$kolom} tidak diizinkan pada registrasi. Peran dan status akun ditentukan sistem.");
        }
    }
    $input['peran'] = $peran;
    $input['status_akun'] = 'aktif';

    return buatPengguna($input, $foto, $kendaraan, $fotoKendaraan);
}

function loginPengguna(array $data): ?array
{
    if (!is_string($data['email'] ?? null) || !filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL)
        || !is_string($data['password'] ?? null) || $data['password'] === '') {
        throw new InvalidArgumentException('Email valid dan password wajib diisi.');
    }
    $akun = cariPenggunaUntukLogin(trim($data['email']));
    if ($akun !== null && $akun['status_akun'] === 'ditangguhkan') {
        // Penangguhan yang masa berlakunya sudah habis dipulihkan saat login (BR-29)
        if (pulihkanPenangguhanKedaluwarsa((int) $akun['id_pengguna']) > 0) {
            $akun['status_akun'] = 'aktif';
        }
    }
    // Hash pengganti membuat pemeriksaan tetap dilakukan jika email tidak ditemukan.
    $hash = $akun['kata_sandi_hash'] ?? '$2y$12$hNCGErcRthKAzUdzcWDpkeJ4c6OLGyziyLheTKjPe7GmpTkI1rFJi';
    $cocok = password_verify($data['password'], $hash);
    if (!$cocok || $akun === null || $akun['status_akun'] !== 'aktif') {
        return null;
    }

    mulaiSesi();
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('ID sesi tidak dapat diperbarui.');
    }
    $_SESSION = [
        'pengguna_id' => (int) $akun['id_pengguna'],
        'aktivitas_pada' => time(),
        'csrf_token' => bin2hex(random_bytes(32)),
    ];
    return ['pengguna' => cariPengguna((int) $akun['id_pengguna']), 'csrf_token' => $_SESSION['csrf_token']];
}

// ---------------------------------------------------------------------
// Atur ulang kata sandi: minta tautan -> buka tautan -> sandi baru.
// ---------------------------------------------------------------------

const MASA_BERLAKU_RESET_MENIT = 30;
const BATAS_PERMINTAAN_RESET_PER_JAM = 3;

class TokenResetTidakSah extends RuntimeException
{
}

/**
 * Buat tautan atur ulang untuk email ini. Selalu diam jika email tidak terdaftar atau
 * permintaan terlalu sering, supaya pemanggil tidak bisa menebak email yang terdaftar.
 * Mengembalikan tautan hanya bila APP_ENV=lokal (untuk uji tanpa server email).
 */
function mintaResetSandi(string $email): ?string
{
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Masukkan email yang valid.');
    }
    $akun = cariPenggunaUntukReset($email);
    if ($akun === null || hitungPermintaanReset((int) $akun['id_pengguna'], 60) >= BATAS_PERMINTAAN_RESET_PER_JAM) {
        return null;
    }

    $token = bin2hex(random_bytes(32));
    dalamTransaksiDatabase(static function () use ($akun, $token): void {
        hanguskanTokenReset((int) $akun['id_pengguna']);
        tambahTokenReset((int) $akun['id_pengguna'], hash('sha256', $token), MASA_BERLAKU_RESET_MENIT);
    });

    $tautan = rtrim((string) (konfigurasiEnv('APP_URL') ?? ''), '/') . '/akses/reset-sandi.php?token=' . $token;
    $isi = "Halo {$akun['nama']},\n\nKami menerima permintaan atur ulang kata sandi SATSET. Buka tautan berikut dalam "
        . MASA_BERLAKU_RESET_MENIT . " menit:\n{$tautan}\n\nJika bukan kamu yang meminta, abaikan email ini.";
    $terkirim = @mail($akun['email'], 'Atur ulang kata sandi SATSET', $isi, "Content-Type: text/plain; charset=UTF-8\r\nFrom: SATSET <no-reply@satset.local>");
    if (!$terkirim) {
        error_log('Email atur ulang sandi gagal dikirim (mail() belum dikonfigurasi?).');
    }
    return konfigurasiEnv('APP_ENV') === 'lokal' ? $tautan : null;
}

/** True jika token masih sah; dipakai halaman reset untuk menampilkan form. */
function tokenResetMasihSah(string $token): bool
{
    return preg_match('/^[0-9a-f]{64}$/', $token) === 1 && cariTokenResetSah(hash('sha256', $token)) !== null;
}

/** Ganti kata sandi dengan token sekali pakai; semua token pengguna itu dihanguskan. */
function aturUlangSandi(string $token, string $sandiBaru, string $konfirmasi): void
{
    if ($sandiBaru !== $konfirmasi) {
        throw new InvalidArgumentException('Konfirmasi kata sandi tidak sama.');
    }
    if (strlen($sandiBaru) < 8 || strlen($sandiBaru) > 72) {
        throw new InvalidArgumentException('Kata sandi harus 8-72 karakter.');
    }
    if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
        throw new TokenResetTidakSah('Tautan atur ulang tidak valid atau sudah kedaluwarsa.');
    }
    dalamTransaksiDatabase(static function () use ($token, $sandiBaru): void {
        $reset = cariTokenResetSah(hash('sha256', $token), true);
        if ($reset === null) {
            throw new TokenResetTidakSah('Tautan atur ulang tidak valid atau sudah kedaluwarsa.');
        }
        ubahPengguna((int) $reset['id_pengguna'], ['kata_sandi_hash' => password_hash($sandiBaru, PASSWORD_DEFAULT)]);
        tandaiTokenResetDipakai((int) $reset['id_reset']);
        hanguskanTokenReset((int) $reset['id_pengguna']);
    });
}
