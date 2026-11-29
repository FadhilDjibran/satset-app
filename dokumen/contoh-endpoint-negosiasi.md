# Negosiasi penumpang dan driver

URL dasar lokal `http://localhost/satset/gerbang/xhr/`. Gunakan ID dari respons sebelumnya. ID dan waktu di bawah merupakan contoh.

| Endpoint | Kapan FE memanggilnya |
|---|---|
| `POST kirim-tawaran.php` | Saat pengguna menekan tombol kirim, tawar balik, atau tolak |
| `GET pantau-tawaran.php?id_pesanan=8` | Saat membuka layar negosiasi dan selama menunggu respons |

## Menyiapkan database

**Database yang sudah memakai skema SATSET sebelumnya.** Pilih database aplikasi di phpMyAdmin, lalu salin dan jalankan hanya dua perintah `ALTER TABLE` dalam blok komentar `PEMBARUAN NEGOSIASI UNTUK DATABASE SATSET LAMA` di awal [migration.sql](../basisdata/migration.sql). Jalankan sekali jika kolom `maks_ronde` belum tersedia. Pesanan dan tawaran lama mendapat `maks_ronde = 3` sesuai aturan historis. ID, nominal, giliran, dan status lama dipertahankan.

**Instalasi baru.** Impor [migration.sql](../basisdata/migration.sql), kemudian [data_awal.sql](../basisdata/seeders/data_awal.sql). Skema ini sudah memuat perubahan negosiasi.

Saat membuat pesanan, backend menyalin `pengaturan.maks_ronde` (1–3) ke `pesanan.maks_ronde`. Setiap tawaran mengambil batas dari pesanan tersebut. Database menghitung `tawaran_terakhir` dari kesamaan `ronde` dengan batas itu. Perubahan pengaturan admin berlaku untuk pesanan berikutnya.

## Alur Postman dengan dua sesi

1. Siapkan dua sesi. Untuk pengujian manual di Postman, matikan cookie jar pada request, lalu gunakan header `Cookie: SATSETSESSID={{sesi_penumpang}}` atau `Cookie: SATSETSESSID={{sesi_driver}}` sesuai aktor. Dengan begitu login kedua tidak menimpa sesi pertama.
2. Panggil `POST login.php` masing-masing dengan body JSON berisi `email` dan `password`. Akun demo penumpang `rina@satset.test` dan driver `budi@satset.test` memakai password `satset123`. Ambil nilai cookie dari header respons `Set-Cookie` dan token masing-masing dari `data.csrf_token`. Kirim header `X-CSRF-Token` milik sesi yang sama pada setiap perubahan.
3. Sebagai driver, kirim posisi dekat titik jemput dan aktifkan status online. Sebagai penumpang, buat pesanan dengan harga dalam rentang estimasi. Simpan `id_pesanan`, `harga_min`, dan `harga_maks`. [Ketersediaan driver](contoh-endpoint-ketersediaan-driver.md) · [Pemesanan penumpang](contoh-endpoint-pemesanan.md)
4. Driver memilih pesanan dari `GET pesanan-sekitar.php`, lalu mengirim tawaran pertama. Penumpang membuka polling untuk melihat tawaran dari semua driver. Setelah mengirim tawaran pertamanya, driver boleh membuka polling pesanan itu untuk melihat riwayatnya sendiri.
5. Gunakan `pasangan[].tawaran_terbaru.id_tawaran` saat menekan aksi yang ada di `pasangan[].aksi_diizinkan`. Segarkan polling setelah aksi atau respons 409. Hentikan hitung mundur ketika status pesanan meninggalkan `mencari_driver`.

## Kirim, tawar balik, dan tolak

Ketiga aksi memakai `POST kirim-tawaran.php`. Pilih **Body → raw → JSON**, **x-www-form-urlencoded**, atau **form-data** dengan field teks. Setiap contoh berisi semua field yang diterima untuk aksinya. Identitas dan peran berasal dari sesi.

**Driver mengajukan Rp35.000**. Harga boleh sama dengan `harga_ajuan`. Harga awal penumpang memakai ronde 0. Maksimal ronde mengikuti maks_ronde, sehingga nilai 3 mengizinkan driver menawar di ronde 1 dan 3.

```json
{"aksi":"kirim","id_pesanan":8,"harga":35000}
```

Respons 201 untuk kesempatan kedua pada pesanan dengan batas ronde 2.

```json
{"berhasil":true,"data":{"id_tawaran":12,"id_pesanan":8,"id_driver":4,"ronde":1,"kesempatan":2,"batas_kesempatan":3,"pengaju":"driver","harga":35000,"status":"menunggu","tawaran_terakhir":false,"dibuat_pada":"2026-11-29 10:00:10"}}
```

**Penumpang menawar balik Rp32.000** dengan merujuk ID tawaran driver.

```json
{"aksi":"tawar_balik","id_tawaran":12,"harga":32000}
```

Respons 201. Dalam transaksi yang sama, tawaran 12 berubah menjadi `diganti`.

```json
{"berhasil":true,"data":{"id_tawaran":13,"id_pesanan":8,"id_driver":4,"ronde":2,"kesempatan":3,"batas_kesempatan":3,"pengaju":"penumpang","harga":32000,"status":"menunggu","tawaran_terakhir":true,"dibuat_pada":"2026-11-29 10:00:20"}}
```

**Driver menolak tawaran penumpang**. Penolakan juga dapat dilakukan oleh penumpang ketika driver mengajukan tawaran terakhir yang masih menunggu.

```json
{"aksi":"tolak","id_tawaran":13}
```

Respons 200. Baris tawaran yang sama berubah status.

```json
{"berhasil":true,"data":{"id_tawaran":13,"id_pesanan":8,"id_driver":4,"ronde":2,"kesempatan":3,"batas_kesempatan":3,"pengaju":"penumpang","harga":32000,"status":"ditolak","tawaran_terakhir":true,"dibuat_pada":"2026-11-29 10:00:20"}}
```

Penolakan menutup pasangan pesanan dan driver tersebut secara permanen. Driver lain tetap memiliki giliran dan batas ronde masing-masing. Penerimaan harga dan penetapan driver dijelaskan dalam [panduan Kesepakatan](contoh-endpoint-kesepakatan.md).

## Polling dan tombol FE

Contoh `GET pantau-tawaran.php?id_pesanan=8` dari sesi driver setelah tawar balik penumpang dan sebelum penolakan.

```json
{
  "berhasil": true,
  "data": {
    "id_pesanan": 8, "status": "mencari_driver", "harga_ajuan": 35000,
    "batas_waktu": "2026-11-29 10:02:00", "sisa_detik": 98, "maks_ronde": 2,
    "penumpang": {"nama":"Rina Putri","foto_url":null},
    "pasangan": [{
      "driver": {"id_driver":4,"nama":"Budi Santoso","foto_url":null},
      "riwayat": [
        {"id_tawaran":12,"id_pesanan":8,"id_driver":4,"ronde":1,"kesempatan":2,"batas_kesempatan":3,"pengaju":"driver","harga":35000,"status":"diganti","tawaran_terakhir":false,"dibuat_pada":"2026-11-29 10:00:10"},
        {"id_tawaran":13,"id_pesanan":8,"id_driver":4,"ronde":2,"kesempatan":3,"batas_kesempatan":3,"pengaju":"penumpang","harga":32000,"status":"menunggu","tawaran_terakhir":true,"dibuat_pada":"2026-11-29 10:00:20"}
      ],
      "tawaran_terbaru": {"id_tawaran":13,"id_pesanan":8,"id_driver":4,"ronde":2,"kesempatan":3,"batas_kesempatan":3,"pengaju":"penumpang","harga":32000,"status":"menunggu","tawaran_terakhir":true,"dibuat_pada":"2026-11-29 10:00:20"},
      "aksi_diizinkan": ["terima","tolak"]
    }]
  }
}
```

- Pada ronde di bawah batas, lawan pengaju melihat `["terima","tawar_balik","tolak"]`. Pengaju melihat `[]`. Pada ronde batas, lawan hanya melihat `["terima","tolak"]`.
- Pemilik yang belum mendapat tawaran menerima 200 dengan `pasangan: []`. Driver yang belum ikut mendapat 404. Admin mendapat 403.
- `sisa_detik` dihitung dari `batas_waktu` dan jam database, paling sedikit nol. Tawaran tidak memperpanjang waktu. Pembatalan menutup semua tawaran menunggu menjadi `ditolak`. Setelah batas waktu tercapai, pemeriksaan pesanan mengubah pesanan dan tawaran menunggu menjadi `kedaluwarsa`. Riwayat masih dapat dibaca dan `aksi_diizinkan` kosong.
- Saat tawaran pertama, backend memeriksa akun aktif, status online, kendaraan aktif, posisi terbaru, radius jemput, dan perjalanan aktif. Untuk respons berikutnya, backend memeriksa peserta, akun aktif, ketersediaan driver dari perjalanan lain, status pesanan, batas waktu, giliran, dan harga. Posisi GPS yang sudah lama tidak menggugurkan pasangan yang sedang bernegosiasi.
- Harga harus bilangan bulat positif dalam rentang inklusif `detail_pesanan.harga_min` sampai `harga_maks`. Pengiriman ulang terhadap tawaran lama menghasilkan 409.

| HTTP | Arti untuk FE |
|---|---|
| 401 / 403 | Periksa sesi, peran, atau pasangan cookie dan token CSRF |
| 404 | ID tidak ditemukan atau berada di luar akses pengguna |
| 405 / 415 | Periksa metode dari header `Allow` atau format body |
| 409 | Kondisi sudah berubah, giliran salah, driver tidak memenuhi syarat, atau waktu habis |
| 422 | Periksa field, ID, dan harga |
| 500 | Backend gagal membaca konfigurasi atau memproses data |

Contoh konflik giliran.

```json
{"berhasil":false,"pesan":"Tunggu respons pihak lawan."}
```

## Pemanggilan langsung dari halaman PHP

Contoh handler untuk halaman `gerbang/penumpang/tawaran.php`. Form HTML mengirim `aksi`, `id_tawaran`, `harga` jika menawar balik, serta field tersembunyi `csrf_token` dari sesi. Halaman memanggil layanan melalui PHP.

```php
require_once __DIR__ . '/../../rangka/penjaga.php';
require_once __DIR__ . '/../../logika/negosiasi.php';

$pengguna = wajibLogin('penumpang');
$tokenSesi = $_SESSION['csrf_token'];
session_write_close();
$id = (int) $pengguna['id_pengguna'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = $_POST;
    $token = $input['csrf_token'] ?? null;
    unset($input['csrf_token']);
    if (!is_string($token) || !hash_equals($tokenSesi, $token)) {
        http_response_code(403);
        return;
    }
    if ($_FILES !== []) {
        throw new InvalidArgumentException('Negosiasi tidak menerima file.');
    }
    $tawaran = kirimTawaran($id, $pengguna['peran'], $input);
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $idPesanan = validasiBilanganPesanan($_GET['id_pesanan'] ?? null, 'id_pesanan', 1, 4294967295);
    $data = pantauTawaran($id, $pengguna['peran'], $idPesanan);
}
```

Halaman driver dapat memakai kedua fungsi yang sama dengan identitas dari `wajibLogin('driver')`. Pemanggil menangani array hasil atau exception sesuai tampilan halaman.

## Urutan penguncian untuk modul Kesepakatan

Mutasi mencari identitas pasangan terlebih dahulu. Di dalam transaksi, urutannya adalah akun penumpang → pesanan → driver beserta akun → kendaraan aktif jika diperlukan → perubahan tawaran. Semua penulis tawaran pada pesanan yang sama harus mengunci pesanan sebelum memeriksa ronde. Penugasan perjalanan perlu mengunci driver sebelum memeriksa perjalanan aktif. Pembatalan dan kedaluwarsa memakai kunci pesanan yang sama sebelum menutup tawaran menunggu.

Backend membaca waktu database lagi sesudah memperoleh kunci. Kedaluwarsa disimpan sebelum mengembalikan 409. Penggantian tawaran dan pembuatan ronde berikutnya memakai satu transaksi. Constraint unik `(id_pesanan, id_driver, ronde)` turut mencegah duplikasi.
