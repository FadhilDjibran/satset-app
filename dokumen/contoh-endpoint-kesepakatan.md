# Kesepakatan harga

Gunakan URL dasar `http://localhost/satset/gerbang/xhr/`. Semua aksi harga memakai `POST kirim-tawaran.php`. Harga final diambil dari harga yang tersimpan untuk pesanan atau tawaran yang dipilih.

## Pengujian di Postman

1. Login melalui `POST login.php` sebagai Rina (penumpang), Budi (driver A), lalu Andi (driver B). Email demo masing-masing `rina@satset.test`, `budi@satset.test`, dan `andi@satset.test`, dengan password `satset123`. Simpan nilai cookie `SATSETSESSID` dan `data.csrf_token` masing-masing. Jika memakai cookie manual, matikan cookie jar di Postman.
2. Pada setiap request pilih header `Cookie: SATSETSESSID={{sesi_aktor}}`. Pada POST dan PUT mutasi tambahkan `X-CSRF-Token: {{csrf_aktor}}` dari login yang sama. Pilih Body → raw → JSON. Endpoint aksi juga menerima form teks.
3. Kedua driver mengirim `PUT kirim-posisi.php` dekat titik jemput dan `PUT ketersediaan-driver.php` dengan `{"status_online":true}`. Perbarui posisi jika lebih dari 120 detik sebelum merespons harga awal.
4. Rina memanggil `POST hitung-rute.php`, mengisi sendiri harga dalam rentang hasil estimasi, lalu `POST buat-pesanan.php`. Simpan `data.id_pesanan`. Contoh di bawah memakai ID 8 dan harga awal Rp28.000. Sesuaikan seluruh ID dan nominal dengan hasil pengujian.
5. Kedua driver membuka `GET pesanan-sekitar.php?id_pesanan=8`. Field `kesempatan` bernilai 1 untuk harga awal. Tampilkan tombol dari `aksi_diizinkan`. Harga awal adalah ronde 0. Driver dapat menerima, menolak, atau mengirim ronde 1.
6. Pilih salah satu skenario berikut. Gunakan pesanan baru untuk menguji skenario berikutnya setelah kesepakatan atau pembatalan.

| Skenario | Aktor dan urutan body POST | Hasil |
|---|---|---|
| Driver B langsung menerima | A mengirim `{"aksi":"kirim","id_pesanan":8,"harga":35000}`, lalu B mengirim `{"aksi":"terima_awal","id_pesanan":8}` | B memperoleh pesanan seharga Rp28.000. Tawaran A menjadi `ditolak` |
| Driver menolak di awal | A mengirim `{"aksi":"tolak_awal","id_pesanan":8}` | HTTP 200, riwayat A berisi harga awal dengan status `ditolak`. B masih dapat menawar atau menerima |
| Penumpang menerima harga driver | A menawar Rp35.000, lalu Rina mengirim `{"aksi":"terima","id_tawaran":12}` memakai ID hasil POST A | A memperoleh pesanan seharga Rp35.000 |
| Ronde 0 sampai 3 | Rina membuat pesanan Rp28.000, A menawar Rp35.000, Rina mengirim `{"aksi":"tawar_balik","id_tawaran":12,"harga":30000}`. A merespons ID terbaru dengan `{"aksi":"terima","id_tawaran":13}` atau `{"aksi":"tolak","id_tawaran":13}` | Harga Rp30.000 adalah ronde 2. A masih dapat menawar di ronde 3, kemudian Rina menerima atau menolak |

Pengaturan maks_ronde membatasi ronde tawar balik setelah harga awal ronde 0. Dengan nilai 3, urutannya penumpang 0, driver 1, penumpang 2, driver 3. Penerimaan dan penolakan berhasil mengembalikan 200. Tawaran baru mendapat 201. Ketika dua pihak berebut pesanan, satu kesepakatan dapat tersimpan. Pihak yang kalah mendapat 409 dan dapat menyegarkan polling. Mengulangi penerimaan identik mengembalikan data kesepakatan yang sudah tersimpan.

## Respons dan detail perjalanan

Contoh respons penerimaan langsung oleh B dengan komisi 20%.

```json
{"berhasil":true,"data":{"id_pesanan":8,"id_driver":5,"id_kendaraan":2,"harga_disepakati":28000,"waktu_disepakati":"2026-11-29 10:01:15","persen_komisi":"20.00","nominal_komisi":5600,"pendapatan_bersih":22400}}
```

Rina dan B dapat membuka `GET pantau-tawaran.php?id_pesanan=8`. Berikut cuplikan field untuk FE dari sesi B.

```json
{
  "status":"disepakati",
  "kesempatan_awal":1,
  "maks_ronde":3,
  "pasangan":[{"driver":{"id_driver":5,"nama":"Andi Wijaya","foto_url":null},"tawaran_terbaru":{"ronde":0,"kesempatan":1,"batas_kesempatan":4,"status":"diterima","harga":28000},"aksi_diizinkan":[]}],
  "kesepakatan":{"id_driver":5,"id_kendaraan":2,"harga_disepakati":28000,"waktu_disepakati":"2026-11-29 10:01:15","driver":{"nama":"Andi Wijaya","foto_url":null},"kendaraan":{"merek":"Honda","model":"Brio","plat_nomor":"W 5678 CD","warna":"Putih","foto_url":null}}
}
```

A melihat status pesanan, riwayat pasangannya sendiri, dan `kesepakatan: null`. Driver yang belum ikut memperoleh 404 pada polling. Admin mendapat 403.

B membuka `GET pesanan-driver.php?id_pesanan=8` untuk memperoleh titik jemput, tujuan, catatan, rute, harga, kendaraan, dan nama publik penumpang. Contoh cuplikan `data` berikut memperlihatkan field untuk layar jemput.

```json
{"id_pesanan":8,"status":"disepakati","harga_disepakati":28000,"jemput_lat":-7.33,"jemput_lng":112.79,"catatan":"Tunggu di gerbang","penumpang":{"nama":"Rina Putri","foto_url":null}}
```

Driver lain mendapat 404 pada detail perjalanan itu. Penumpang menggunakan `GET pesanan.php?id_pesanan=8` untuk pesanan miliknya.

## Komisi, waktu, dan data lama

Backend mengambil persentase komisi pada saat kesepakatan, menghitung komisi hingga rupiah terdekat (setengah rupiah dibulatkan naik), lalu menyimpan persentase, nominal, pendapatan bersih dan waktu database. Saldo driver baru terkait dengan tahap penyelesaian perjalanan. Kesepakatan menyimpan `status_komisi = belum`. Setelah pesanan berstatus `disepakati`, timer pencarian selesai.

Skema SATSET yang sudah memiliki `pesanan.maks_ronde` dan `tawaran.maks_ronde` langsung mendukung modul ini. Untuk instalasi sebelum modul Negosiasi, jalankan dua ALTER TABLE di blok pembaruan negosiasi pada [migration.sql](../basisdata/migration.sql). Instalasi baru menggunakan skema lengkap dan seeder.

Harga awal yang diterima atau ditolak langsung dicatat di ronde 0 dengan pengaju penumpang. Driver menawar pertama di ronde 1. Field kesempatan bernilai ronde + 1 dan batas_kesempatan bernilai maks_ronde + 1. Riwayat yang sudah tersimpan mempertahankan nomor rondenya. Database lama perlu menjalankan ALTER TABLE pada blok PEMBARUAN KESEPAKATAN UNTUK RONDE AWAL 0 di migration.sql. Database lokal sudah diperbarui.

## Halaman PHP dalam proyek

Setelah handler halaman memverifikasi sesi, peran, dan token CSRF untuk POST, panggil service dengan ID dan peran dari sesi. Contoh dari halaman driver di `gerbang/pengemudi/` menggunakan ID yang telah divalidasi.

```php
require_once __DIR__ . '/../../logika/negosiasi.php';

$hasil = kirimTawaran((int) $pengguna['id_pengguna'], $pengguna['peran'], [
    'aksi' => 'terima_awal',
    'id_pesanan' => $idPesanan,
]);
$perjalanan = ambilDetailPesananDriver((int) $pengguna['id_pengguna'], $idPesanan);
```

Halaman menangani `KonflikPesanan` atau `KonflikKetersediaanDriver` jika kondisi berubah sebelum tombol ditekan. Gunakan `pantauTawaran($idPengguna, $peran, $idPesanan)` untuk memuat status terbaru.
