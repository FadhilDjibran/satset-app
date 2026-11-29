# Pemesanan penumpang

Gunakan URL dasar `http://localhost/satset/gerbang/xhr/`. Login melalui `POST login.php` dengan akun penumpang. Postman akan menyimpan cookie `SATSETSESSID` untuk host yang sama. Untuk buat, ubah catatan, dan batal, kirim header `X-CSRF-Token` dengan nilai `data.csrf_token` dari respons login.

| Metode | Endpoint | Input | Status berhasil |
|---|---|---|---|
| POST | `buat-pesanan.php` | Lokasi, harga ajuan, dan catatan opsional di body | 201 |
| GET | `pesanan.php` | Filter opsional `status`, `batas`, `offset` | 200 |
| GET | `pesanan.php?id_pesanan=3` | ID pesanan pada URL | 200 |
| PUT | `simpan-catatan.php?id_pesanan=3` | Field `catatan` di body | 200 |
| POST | `batalkan-pesanan.php?id_pesanan=3` | ID pesanan pada URL | 200 |

## Buat pesanan di Postman

Pilih **Body → raw → JSON**. Atur `Content-Type: application/json` dan gunakan `X-CSRF-Token` dari login penumpang. Tentukan harga ajuan setelah melihat rentang dari `hitung-rute.php`.

```json
{
  "jemput_lat": -7.33,
  "jemput_lng": 112.79,
  "jemput_alamat": "Depan gerbang kampus",
  "tujuan_lat": -7.29,
  "tujuan_lng": 112.76,
  "tujuan_alamat": "Pintu utama stasiun",
  "harga_ajuan": 40000,
  "catatan": "Saya memakai jaket biru"
}
```

Koordinat dan harga ajuan dalam rupiah bulat wajib dikirim. Alamat opsional, maksimal 255 karakter UTF-8. Catatan opsional, maksimal 150 karakter. Keduanya menerima `null`. ID penumpang berasal dari sesi. Backend memanggil OSRM dan menghitung tarif ulang ketika pesanan dibuat. Jika rute atau pengaturan berubah sejak pratinjau, kirim ulang harga ajuan yang sesuai dengan rentang terbaru.

Respons `201` memakai bentuk yang sama dengan respons detail `200`. Contoh berikut menampilkan sebagian field. Angkanya bergantung pada hasil OSRM dan pengaturan.

```json
{
  "berhasil": true,
  "data": {
    "id_pesanan": 3,
    "id_penumpang": 2,
    "jemput_lat": -7.33,
    "jemput_lng": 112.79,
    "tujuan_lat": -7.29,
    "tujuan_lng": 112.76,
    "harga_ajuan": 40000,
    "harga_disepakati": null,
    "catatan": "Saya memakai jaket biru",
    "status": "mencari_driver",
    "batas_waktu": "2026-11-28 14:02:00",
    "detail_pesanan": {
      "jarak_km": 8.27,
      "estimasi_menit": 11,
      "tarif_rekomendasi": 43080,
      "harga_min": 30156,
      "harga_maks": 56004,
      "rute_geojson": {
        "type": "LineString",
        "coordinates": [[112.79, -7.33], [112.76, -7.29]]
      },
      "waktu_dibatalkan": null
    },
    "driver": null,
    "kendaraan": null
  }
}
```

Leaflet dapat menggambar garis dengan `L.geoJSON(hasil.data.detail_pesanan.rute_geojson)` jika rutenya tersedia. Sebagian pesanan lama memiliki `rute_geojson: null`. Jika driver dan kendaraan sudah ditetapkan, detail menyertakan nama dan foto driver serta merek, model, pelat, warna, dan foto kendaraan.

## Daftar, catatan, dan pembatalan

`GET pesanan.php?status=mencari_driver&batas=20&offset=0` mengembalikan `{"berhasil": true, "data": [...]}`. Daftar hanya berisi pesanan penumpang yang login dan diurutkan dari yang terbaru berdasarkan waktu pembuatan, lalu ID. `batas` menerima 1 hingga 100 dengan default 20. `offset` mulai dari 0. Gunakan `id_pesanan` sendiri untuk mengambil detail.

Kirim `{"catatan": "Tunggu di gerbang sebelah timur"}` untuk mengubah catatan, atau `{"catatan": null}` untuk mengosongkannya. Untuk pembatalan, pilih **Body → none**. Kedua aksi mengembalikan detail terbaru dan diizinkan pada status `mencari_driver`, `disepakati`, atau `menuju_jemput`. Pembatalan menutup tawaran yang masih menunggu dan menyimpan waktu batal. Mengulang pembatalan mengembalikan kondisi terakhir beserta waktu batal pertama.

Backend menyimpan tarif, rentang harga, dan batas waktu saat pembuatan. Perubahan pengaturan berlaku pada pesanan baru. Kedaluwarsa diproses saat membuka daftar/detail atau mencoba membuat pesanan baru. Jika batas waktu sudah tercapai saat mencoba mengubah catatan atau membatalkan, pesanan yang masih mencari driver juga langsung ditandai kedaluwarsa. Tawaran yang masih menunggu ikut kedaluwarsa, sehingga penumpang bisa membuat pesanan baru. Pesanan yang sudah disepakati tetap dapat dilanjutkan setelah batas waktu negosiasi.

| Status HTTP | Arti |
|---|---|
| 401 | Sesi login tidak tersedia atau sudah tidak aktif |
| 403 | Peran tidak sesuai atau token CSRF tidak valid |
| 404 | Pesanan tidak ditemukan dalam data milik penumpang |
| 405 | Metode salah, dengan header `Allow` |
| 409 | Masih ada pesanan aktif atau status pesanan tidak mengizinkan aksi |
| 415 | Format body tidak didukung |
| 422 | Input atau harga tidak valid, atau tidak ada rute mobil |
| 502/504 | Layanan rute gagal atau melewati batas waktu |
| 500 | Konfigurasi atau kesalahan internal |

Respons gagal memiliki bentuk `{"berhasil": false, "pesan": "..."}`.

## Panggil dari halaman PHP

Untuk halaman dalam `gerbang/penumpang/`, muat middleware dan service berikut. Pemeriksaan sesi, peran, serta token CSRF dilakukan di handler halaman. Gunakan ID dari akun yang sudah diperiksa.

```php
require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../logika/pesanan.php';

$pengguna = penggunaDariSesi();
if ($pengguna === null || $pengguna['peran'] !== 'penumpang') {
    http_response_code($pengguna === null ? 401 : 403);
    return;
}
$idPenumpang = (int) $pengguna['id_pengguna'];

// Di handler form POST, ambil token lalu keluarkan dari body sebelum validasi service.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $input = $_POST;
    $token = $input['csrf_token'] ?? null;
    unset($input['csrf_token']);
    if (!is_string($token) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        return;
    }
    session_write_close();
    try {
        if ($_FILES !== []) {
            throw new InvalidArgumentException('Pesanan tidak menerima file.');
        }
        $pesanan = buatPesananPenumpang($idPenumpang, $input);
    } catch (InvalidArgumentException | KonflikPesanan | RuteTidakTersedia $e) {
        $pesan = $e->getMessage(); // Escape saat merender ke HTML.
    } catch (Throwable $e) {
        error_log((string) $e);
        $pesan = 'Pesanan belum dapat diproses.';
    }
}
```

Service lain yang dapat dipanggil langsung adalah `ambilDaftarPesananPenumpang($idPenumpang, $filter)`, `ambilDetailPesananPenumpang($idPenumpang, $idPesanan)`, `simpanCatatanPesananPenumpang($idPenumpang, $idPesanan, ['catatan' => $catatan])`, dan `batalkanPesananPenumpang($idPenumpang, $idPesanan)`.
