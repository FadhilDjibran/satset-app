<?php
/**
 * Aturan penyaringan pesanan searah.
 * Modul : Mode Searah
 * Peran : Driver
 * FR    : FR-16 s.d. FR-19
 * BR    : BR-15 s.d. BR-19
 */

require_once __DIR__ . '/../kueri/kueri_driver.php';
require_once __DIR__ . '/../kueri/kueri_pengaturan.php';

/** Jarak garis lengkung (Haversine) dalam meter. */
function jarakMeter(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 6371000.0 * 2 * asin(min(1.0, sqrt($a)));
}

/**
 * BR-17 / FR-18: matikan Mode Searah otomatis begitu posisi driver berada dalam
 * radius_tiba_pulang_m dari titik pulang. Panggil di dalam transaksi pembaruan posisi.
 * Mengembalikan true jika mode baru saja dimatikan.
 */
function matikanSearahJikaTiba(int $idDriver, float $lat, float $lng): bool
{
    $driver = cariDriver($idDriver, true);
    if ($driver === null || (int) $driver['mode_searah_aktif'] !== 1
        || $driver['titik_pulang_lat'] === null || $driver['titik_pulang_lng'] === null) {
        return false;
    }
    $radius = filter_var(ambilNilaiPengaturan('radius_tiba_pulang_m'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($radius === false) {
        // Jangan menggagalkan pembaruan posisi hanya karena parameter belum valid.
        error_log('Pengaturan radius_tiba_pulang_m belum tersedia atau tidak valid; Mode Searah tidak dimatikan otomatis.');
        return false;
    }
    $jarak = jarakMeter($lat, $lng, (float) $driver['titik_pulang_lat'], (float) $driver['titik_pulang_lng']);
    if ($jarak > $radius) {
        return false;
    }
    matikanModeSearah($idDriver);
    return true;
}
