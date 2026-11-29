# Perjalanan dan Pelacakan

Gunakan URL dasar `http://localhost/satset/gerbang/xhr/`. Mulai dari pesanan berstatus `disepakati`. Gunakan ID pesanan dari respons Kesepakatan. [Panduan membuat kesepakatan di Postman](contoh-endpoint-kesepakatan.md)

| Endpoint | Sesi yang berhak |
|---|---|
| `POST ubah-status.php` | Driver yang ditugaskan |
| `PUT kirim-posisi.php` | Driver yang mengirim posisi sendiri |
| `GET pantau-perjalanan.php?id_pesanan=8` | Penumpang pemilik atau driver yang ditugaskan |
| `GET pantau-posisi.php?id_pesanan=8` | Penumpang pemilik atau driver yang ditugaskan |

Setiap pengguna memakai cookie `SATSETSESSID` dari loginnya sendiri. Tambahkan header `X-CSRF-Token` dari sesi yang sama pada POST dan PUT. Pilih **Body → raw → JSON**. Endpoint perubahan status juga menerima x-www-form-urlencoded dan form-data teks. Polling memakai cookie sesi.

## Pengujian dari kesepakatan sampai selesai

1. Buka `GET pantau-perjalanan.php?id_pesanan=8` dengan sesi driver. Status awal `disepakati` dan `aksi_diizinkan` berisi `["menuju_jemput"]`.
2. Dengan sesi driver, panggil `POST ubah-status.php` dengan ID dan status berikut.

   ```json
   {"id_pesanan":8,"status":"menuju_jemput"}
   ```

3. Driver mengirim posisi lewat `PUT kirim-posisi.php`. Request ini juga berlaku ketika driver offline. Penumpang membaca posisi dengan `GET pantau-posisi.php?id_pesanan=8`.

   ```json
   {"posisi_lat":-7.33,"posisi_lng":112.79}
   ```

4. Driver memakai lagi `POST ubah-status.php` dengan ID yang sama dan status berikut secara berurutan. Waktu `waktu_dijemput` dicatat ketika driver menandai penumpang sudah naik. Timer pencarian boleh habis setelah kesepakatan.

   | Status target | Kapan dikirim |
   |---|---|
   | `penumpang_naik` | Penumpang sudah masuk kendaraan |
   | `berjalan` | Driver mulai menuju tujuan |
   | `selesai` | Perjalanan berakhir dan komisi diproses |

5. Panggil kedua endpoint polling untuk memeriksa status akhir dan memastikan posisi tidak lagi ditampilkan.

Perubahan status berhasil mengembalikan HTTP 200 dan detail yang mengikuti bentuk `pesanan-driver.php`, ditambah `aksi_diizinkan`. Jika komisi tertunda, respons driver juga memuat `pesan_komisi`. Cuplikan respons setelah penumpang naik berikut memakai waktu contoh.

```json
{
  "berhasil": true,
  "data": {
    "id_pesanan": 8,
    "status": "penumpang_naik",
    "aksi_diizinkan": ["berjalan"],
    "detail_pesanan": {
      "waktu_dijemput": "2026-11-29 10:20:00",
      "waktu_selesai": null,
      "status_komisi": "belum"
    }
  }
}
```

Untuk driver, elemen `aksi_diizinkan` merupakan nilai `status` yang dapat dikirim selanjutnya. Penumpang memperoleh `["batalkan"]` pada status `mencari_driver`, `disepakati`, atau `menuju_jemput` dan menggunakan `POST batalkan-pesanan.php?id_pesanan=8`. Tahap selanjutnya mengembalikan daftar aksi kosong bagi penumpang.

Contoh cuplikan respons polling perjalanan dari sesi penumpang.

```json
{
  "berhasil": true,
  "data": {
    "id_pesanan": 8,
    "status": "menuju_jemput",
    "harga_disepakati": 28000,
    "penumpang": {"nama": "Rina Putri", "foto_url": null},
    "driver": {"id_driver": 4, "nama": "Budi Santoso", "foto_url": null},
    "aksi_diizinkan": ["batalkan"]
  }
}
```

Polling perjalanan memuat koordinat, alamat, catatan, kendaraan, serta waktu dan estimasi tersimpan. Ringkasan komisi dalam polling tersedia bagi driver terpilih. `detail_pesanan.rute_geojson` adalah jalur dari titik jemput ke tujuan dan bisa kosong pada data lama. Gunakan koordinat dari polling posisi untuk marker driver di Leaflet. Kedua polling membaca data database.

## Polling posisi

```json
{
  "berhasil": true,
  "data": {
    "id_pesanan": 8,
    "status": "menuju_jemput",
    "pelacakan_aktif": true,
    "posisi_lat": -7.33,
    "posisi_lng": 112.79,
    "posisi_diperbarui": "2026-11-29 10:18:00",
    "usia_posisi_detik": 5,
    "posisi_masih_baru": true
  }
}
```

Pelacakan aktif untuk pesanan dengan driver pada status `disepakati`, `menuju_jemput`, `penumpang_naik`, atau `berjalan`. Usia posisi dihitung dari jam database. Jika posisi belum tersedia, koordinat bernilai `null` dan `posisi_masih_baru` bernilai `false`. Posisi lebih dari 120 detik tetap ditampilkan sebagai posisi terakhir dan ditandai lama. Jika pesanan tanpa driver, selesai, dibatalkan, atau kedaluwarsa, respons menampilkan status pesanan dengan `pelacakan_aktif: false` dan seluruh field lokasi serta waktunya bernilai `null`.

## Komisi dan hasil request

- Penyelesaian menggunakan komisi tersimpan pada saat kesepakatan. Pada saldo cukup, backend memotong saldo dan membuat satu transaksi komisi dengan saldo sebelum dan sesudah.
- Pada saldo kurang, perjalanan selesai dengan `status_komisi: tertunda`. Driver mendapat `pesan_komisi`. Saldo dan riwayat dompet tetap utuh.
- Komisi nol diselesaikan dengan `status_komisi: dipotong` sebagai penanda kewajiban telah selesai. Transaksi baru hanya dibuat untuk nominal positif.
- Perjalanan lama dengan detail tersedia dan salinan komisi tidak lengkap dapat selesai dengan status komisi `tertunda`. Driver mendapat pesan bahwa data kesepakatan belum lengkap. Jika baris detail pesanan sendiri hilang, pencatatan naik atau selesai mengembalikan 409 karena waktu tahap memerlukan baris detail.
- Retry untuk status yang sama dengan status sekarang mengembalikan 200. Retry selesai membaca hasil tersimpan. Lompatan status atau request untuk tahap yang sudah lewat mendapat 409.
- Sesi tidak valid mendapat 401. Peran atau token CSRF yang salah mendapat 403. Akses ke pesanan pihak lain mendapat 404. Metode salah mendapat 405 dengan header `Allow`. Format body yang tidak didukung mendapat 415. Field, nilai status, atau ID yang salah mendapat 422.

Mutasi mengunci pesanan dahulu. Tahap penumpang naik atau selesai kemudian mengunci detail pesanan. Penyelesaian dengan komisi positif mengunci dompet sebelum mengubah saldo dan mencatat transaksi. Operasi komisi berikutnya perlu mengikuti urutan pesanan → detail pesanan → dompet. Operasi saldo saja mengunci dompet. Satu transaksi database mencakup status, waktu, dan perubahan komisi. Struktur database SATSET yang ada sudah mendukung modul ini.

## Pemanggilan dari halaman PHP

Setelah memverifikasi sesi, peran, dan token CSRF untuk mutasi, gunakan identitas sesi dan ID pesanan yang telah divalidasi.

```php
require_once __DIR__ . '/../../logika/perjalanan.php';

$idPengguna = (int) $pengguna['id_pengguna'];
$detail = pantauPerjalanan($idPengguna, $pengguna['peran'], $idPesanan);
$posisi = pantauPosisiPerjalanan($idPengguna, $pengguna['peran'], $idPesanan);

// Pada handler POST milik driver.
$hasil = ubahStatusPerjalanan($idPengguna, [
    'id_pesanan' => $idPesanan,
    'status' => 'menuju_jemput',
]);
```

Handler halaman dapat menangani `KonflikPesanan`, `PesananTidakDitemukan`, dan kesalahan input untuk menampilkan pesan sesuai tampilan halaman.
