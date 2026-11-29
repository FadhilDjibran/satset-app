# Ketersediaan driver

Gunakan URL dasar `http://localhost/satset/gerbang/xhr/`.

| Urutan | Request di Postman | Kegunaan |
|---|---|---|
| 1 | `POST login.php` | Login dengan akun driver dan simpan cookie `SATSETSESSID` |
| 2 | `PUT kirim-posisi.php` | Simpan lokasi terakhir, termasuk ketika offline |
| 3 | `PUT ketersediaan-driver.php` | Ubah status ke online setelah posisi tersimpan |
| 4 | `GET pesanan-sekitar.php?batas=20&offset=0` | Cari pesanan yang tersedia |
| 5 | `GET pesanan-sekitar.php?id_pesanan=8` | Ambil detail satu pesanan yang masih tersedia |

`GET ketersediaan-driver.php` dapat dipanggil kapan saja untuk melihat status sendiri. ID driver diambil dari sesi. Kirim header `X-CSRF-Token` dengan nilai `data.csrf_token` dari respons login pada setiap PUT.

## Posisi dan status online

Di Postman pilih **Body → raw → JSON** untuk PUT posisi.

```json
{"posisi_lat": -7.3335, "posisi_lng": 112.788}
```

Untuk PUT ketersediaan kirim body berikut.

```json
{"status_online": true}
```

Nilai `false` mengubah status menjadi offline. Nilai 0 dan 1 juga diterima. Untuk form teks, pakai `status_online=0` atau `status_online=1`. Kedua PUT mendukung `application/x-www-form-urlencoded` dan `multipart/form-data` teks melalui Request. PUT multipart memerlukan PHP 8.4+.

GET ketersediaan dan kedua PUT mengembalikan bentuk berikut.

```json
{
  "berhasil": true,
  "data": {
    "status_online": true,
    "posisi_lat": -7.3335,
    "posisi_lng": 112.788,
    "posisi_diperbarui": "2026-11-29 10:00:00",
    "posisi_masih_baru": true,
    "sedang_menjalankan_pesanan": false
  }
}
```

Driver perlu akun aktif, kendaraan aktif, dan posisi valid dengan usia maksimal **120 detik** untuk mengaktifkan status online. Batas ini ditetapkan oleh `BATAS_USIA_POSISI_DRIVER_DETIK` di `logika/driver.php`. Waktu posisi dicatat oleh database. Jika posisi menjadi terlalu lama, kirim posisi baru. Status online tersimpan tetap terlihat, sementara pencarian mengembalikan 409 hingga posisi diperbarui. Driver yang sedang menjalankan pesanan juga mendapat 409 saat mencari pesanan baru. Status offline menghentikan pencarian dan perjalanan yang sudah disepakati tetap berjalan.

## Pesanan sekitar

GET daftar mengembalikan array dengan bentuk berikut. Pesanan diurutkan dari titik jemput terdekat, kemudian waktu pembuatan terbaru dan ID terbesar. Default `batas` adalah 20 dengan maksimum 100, dan `offset` dimulai dari 0.

```json
{
  "berhasil": true,
  "data": [
    {
      "id_pesanan": 8,
      "jemput_lat": -7.33,
      "jemput_lng": 112.79,
      "jemput_alamat": "Depan gerbang kampus",
      "tujuan_lat": -7.29,
      "tujuan_lng": 112.76,
      "tujuan_alamat": "Pintu utama stasiun",
      "harga_ajuan": 40000,
      "catatan": "Saya memakai jaket biru",
      "status": "mencari_driver",
      "batas_waktu": "2026-11-29 10:02:00",
      "dibuat_pada": "2026-11-29 10:00:00",
      "sisa_detik": 95,
      "jarak_ke_jemput_km": 0.45,
      "jarak_km": 8.27,
      "estimasi_menit": 11,
      "tarif_rekomendasi": 43080,
      "harga_min": 30156,
      "harga_maks": 56004
    }
  ]
}
```

Untuk detail, gunakan `id_pesanan` sebagai satu-satunya parameter. Respons `data` berupa objek dengan field kartu yang sama, ditambah `rute_geojson` (objek atau `null`) dan `penumpang` (berisi `nama` dan `foto_url`). Leaflet dapat menggambar rute jika objek GeoJSON tersedia.

`radius_pesanan_km` membatasi jarak garis lengkung dari driver ke titik jemput menggunakan Haversine. Filter membandingkan jarak sebelum pembulatan dan menerima jarak tepat pada batas. Nilai tampil `jarak_ke_jemput_km` dibulatkan hingga dua desimal. `jarak_km` adalah jarak rute jemput–tujuan yang disimpan saat pemesanan. Pesanan yang sudah melewati `batas_waktu` langsung hilang dari hasil pencarian meski status di database masih `mencari_driver`.

Di frontend, kirim posisi awal sebelum mengaktifkan status online. Perbarui posisi, misalnya setiap 30 detik ketika driver masih aktif, dan minta daftar secara berkala, misalnya setiap 5 detik di halaman pencarian. Mulai request berikutnya setelah request sebelumnya selesai. Jika daftar mengembalikan 409, tampilkan pesan server dan lanjutkan setelah syaratnya terpenuhi. Gunakan `sisa_detik` untuk tampilan timer dan muat ulang daftar saat timer habis.

| Status | Arti |
|---|---|
| 200 | Berhasil. Daftar tanpa hasil berisi `[]` |
| 401 | Sesi tidak valid |
| 403 | Peran atau CSRF tidak sesuai |
| 404 | Detail pesanan sudah tidak tersedia |
| 405 | Metode tidak didukung. Lihat header `Allow` |
| 409 | Periksa status online, kendaraan, posisi, atau pesanan aktif driver |
| 415 | Format body tidak didukung |
| 422 | Parameter atau body tidak valid |
| 500 | Konfigurasi atau kesalahan internal |

## Service untuk halaman PHP

Contoh dari `gerbang/pengemudi/` memakai ID pengguna dari sesi. Pada handler yang mengubah data, periksa juga token CSRF sebelum memanggil service.

```php
require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../logika/pesanan.php';

$pengguna = penggunaDariSesi();
if ($pengguna === null || $pengguna['peran'] !== 'driver') {
    http_response_code($pengguna === null ? 401 : 403);
    return;
}
$idDriver = (int) $pengguna['id_pengguna'];
try {
    $status = ambilKetersediaanDriver($idDriver);
    $pesanan = ambilPesananSekitarDriver($idDriver, ['batas' => 20, 'offset' => 0]);
} catch (KonflikKetersediaanDriver $e) {
    $pesan = $e->getMessage(); // Escape saat merender ke HTML.
}
```

Untuk mengubah ketersediaan panggil `perbaruiKetersediaanDriver($idDriver, ['status_online' => true])`. Untuk menyimpan lokasi panggil `perbaruiPosisiDriver($idDriver, ['posisi_lat' => $lat, 'posisi_lng' => $lng])`.
