# Riwayat dan rating

Gunakan `http://localhost/satset/gerbang/xhr` sebagai nilai variabel Postman `base`.

| Metode dan endpoint | Hak akses |
| --- | --- |
| `GET riwayat-pesanan.php` | Penumpang dan driver melihat pesanan sendiri. Admin melihat seluruh riwayat. |
| `POST kirim-rating.php` | Penumpang dan driver memberi satu rating kepada lawan perjalanan setelah pesanan selesai. |
| `GET ringkasan-rating.php` | Penumpang dan driver melihat rating yang diterima sendiri. Admin wajib mengirim `id_pengguna` milik penumpang atau driver. |
| `GET profil.php` | Profil penumpang dan driver memuat `ringkasan_rating` dengan perhitungan yang sama. |

## Urutan uji di Postman

1. Login melalui `POST {{base}}/login.php`. Simpan cookie sesi penumpang, driver, dan admin secara terpisah. Gunakan `data.csrf_token` dari sesi yang sama sebagai header `X-CSRF-Token` saat mengirim rating.
2. Pilih pesanan selesai yang belum diberi rating. Jika perlu, buat pesanan baru dan selesaikan melalui alur kesepakatan dan penyelesaian perjalanan yang biasa. Gunakan ID hasil pengujian sebagai pengganti angka 8 pada contoh.
3. Panggil `GET {{base}}/riwayat-pesanan.php?id_pesanan=8` dari sesi penumpang. Penanda `boleh_memberi_rating` bernilai `true` jika kedua peserta tercatat dan penumpang belum memberi rating.
4. Kirim rating dari sesi penumpang, lalu buka detail dari sesi driver. Driver sudah dapat melihat `rating_diterima` dan dapat mengirim rating balik. Kirim rating driver dan buka detail dari kedua sesi untuk membandingkan `rating_diberikan` dan `rating_diterima`.
5. Ulangi pengiriman dari salah satu sesi. Hasilnya `409` dan skor sebelumnya tetap tersimpan. Coba membuka detail sebagai pengguna lain untuk memeriksa respons `404`.
6. Sebagai admin, buka detail pesanan. Properti `rating` berisi penilaian dari kedua arah dengan nama dan foto pemberi serta penerima. Lalu buka `ringkasan-rating.php?id_pengguna=4` dan bandingkan dengan hasil dari sesi driver pemilik akun tanpa parameter.

## Riwayat

Contoh daftar `GET {{base}}/riwayat-pesanan.php?status=selesai&tanggal_mulai=2026-11-01&tanggal_selesai=2026-11-30&batas=20&offset=0`.

- Status yang tersedia adalah `selesai`, `dibatalkan`, dan `kedaluwarsa`.
- Tanggal berformat `YYYY-MM-DD` mengacu pada **waktu pesanan dibuat** dalam WIB, dengan tanggal akhir termasuk sampai pukul 23.59.59.
- Hasil diurutkan menurut `dibuat_pada DESC, id_pesanan DESC`. Gunakan `batas` dari 1 sampai 100 (default 20) dan `offset` mulai dari 0.
- Admin dapat menggabungkan filter `id_penumpang` dan `id_driver`. Kirim hanya `id_pesanan` saat mengambil detail.
- Pesanan yang masih mencari driver dan telah melewati batas waktu ditampilkan sebagai `kedaluwarsa` saat dibaca. Alur pemesanan dan negosiasi memproses perubahan status yang tersimpan.
- Data driver atau kendaraan yang belum tersedia bernilai `null`. Pesanan lama tanpa baris detail tetap bisa dibuka.
- Penumpang dapat melihat tarif pesanan. Informasi komisi dan pendapatan driver tersedia sesuai hak akses perjalanan.

Respons daftar berbentuk `{"berhasil":true,"data":[...]}`. Setiap item memuat status, lokasi jemput dan tujuan, harga, identitas publik peserta, waktu dibuat, `waktu_selesai`, `waktu_dibatalkan`, dan `sudah_memberi_rating`. Untuk admin, `sudah_memberi_rating` bernilai `null`. Detail berbentuk `{"berhasil":true,"data":{...}}` dan memakai struktur detail dari modul Perjalanan ditambah field rating. Sebelum peserta memberi atau menerima rating, field terkait bernilai `null`.

Contoh field rating pada respons detail dari sesi penumpang setelah kedua pihak memberi penilaian.

```json
{
  "id_pesanan": 8,
  "status": "selesai",
  "sudah_memberi_rating": true,
  "boleh_memberi_rating": false,
  "rating_diberikan": {"id_rating": 7, "id_pemberi": 2, "id_penerima": 4, "skor": 5},
  "rating_diterima": {"id_rating": 8, "id_pemberi": 4, "id_penerima": 2, "skor": 4}
}
```

## Kirim rating dua arah

Kirim `POST {{base}}/kirim-rating.php` dengan header `X-CSRF-Token`. Body mendukung JSON, x-www-form-urlencoded, dan form-data bertipe Text.

Contoh dari sesi penumpang.

```json
{"id_pesanan":8,"skor":5,"ulasan":"Perjalanan nyaman dan tepat waktu."}
```

Contoh dari sesi driver pada pesanan yang sama.

```json
{"id_pesanan":8,"skor":4}
```

Contoh respons `201` dari pengiriman penumpang.

```json
{"berhasil":true,"data":{"id_rating":7,"id_pesanan":8,"id_pemberi":2,"id_penerima":4,"skor":5,"ulasan":"Perjalanan nyaman dan tepat waktu.","dibuat_pada":"2026-11-29 10:30:00"}}
```

Skor harus bilangan bulat 1–5. Ulasan opsional dan menerima `null` atau teks UTF-8 hingga 255 karakter. Backend mengambil pemberi dari sesi dan penerima dari pesanan. Pesanan milik pengguna yang belum selesai atau rating berulang menghasilkan `409`. Peran atau token CSRF yang salah menghasilkan `403`. Format body yang tidak didukung menghasilkan `415`, sedangkan input tidak valid menghasilkan `422`. Guest mendapat `401`. Metode yang salah mendapat `405` dengan header `Allow`.

## Ringkasan rating

Contoh respons `GET {{base}}/ringkasan-rating.php` dari sesi driver.

```json
{"berhasil":true,"data":{"pengguna":{"id_pengguna":4,"nama":"Budi Santoso","peran":"driver","foto_url":null},"jumlah_rating":2,"rata_rata":4.5,"skor_1":0,"skor_2":0,"skor_3":0,"skor_4":1,"skor_5":1}}
```

Rata-rata dibulatkan dua desimal dan dinyatakan sebagai angka JSON. Untuk akun yang belum menerima rating, semua hitungan bernilai nol dan `rata_rata` bernilai `null`.

## Pemanggilan langsung dari PHP

Dari halaman di dalam `gerbang/`, muat service dan ambil akun dari autentikasi server. Sesuaikan jalur dengan letak halaman.

```php
require_once __DIR__ . '/../rangka/penjaga.php';
require_once __DIR__ . '/../logika/perjalanan.php';
require_once __DIR__ . '/../logika/rating.php';

$pengguna = wajibLogin('driver');
session_write_close();

$riwayat = ambilRiwayatPesanan($pengguna, ['status' => 'selesai', 'batas' => 10]);
$ringkasan = ambilRingkasanRating($pengguna);
```

Untuk mengirim rating dari halaman PHP, validasi POST, sesi, dan CSRF sebelum memanggil `kirimRating($pengguna, $input)`. Tangani exception di halaman pemanggil. Penyimpanan mengunci pesanan sebelum memeriksa rating dan memakai constraint `uq_rating_sekali` dari tabel `rating`.
