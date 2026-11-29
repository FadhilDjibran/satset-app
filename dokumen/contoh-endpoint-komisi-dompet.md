# Komisi dan dompet

Endpoint relatif terhadap /satset/gerbang/xhr/.

| Metode | Endpoint | Akses |
| --- | --- | --- |
| GET | dompet.php | Driver melihat sendiri. Admin melihat daftar atau detail dengan id_driver. |
| GET | transaksi-dompet.php | Driver membaca sendiri. Admin dapat memfilter id_driver. |
| POST | topup-dompet.php | Admin, wajib CSRF |
| GET | rincian-pendapatan.php | Driver membaca sendiri |

Guest mendapat 401, penumpang 403, dan detail transaksi driver lain 404. Driver mengirim parameter id_driver mendapat 422.

### Uji Postman

1. Login admin dan driver memakai cookie sesi terpisah. Gunakan token dari respons login sebagai header X-CSRF-Token untuk POST.
2. Driver membuka GET dompet.php. Admin membandingkan dengan GET dompet.php?id_driver=4.
3. Admin mengirim POST topup-dompet.php dengan body berikut melalui JSON, x-www-form-urlencoded, atau form-data teks.

    {"id_driver":4,"nominal":50000,"keterangan":"Saldo simulasi"}

4. Respons 201 memuat data transaksi dengan id_transaksi, nominal, saldo_sebelum, saldo_sesudah, id_driver, id_admin, nama_admin, keterangan, dan dibuat_pada. Setiap POST yang berhasil menambah saldo dan membuat transaksi baru.
5. Driver membuka transaksi-dompet.php atau detail dengan id_transaksi. Admin boleh memfilter daftar dengan id_driver. Jenis transaksi adalah topup atau komisi.
6. Selesaikan perjalanan lewat POST ubah-status.php dengan body {"id_pesanan":8,"status":"selesai"} dari sesi driver. Komisi otomatis dipotong berdasarkan nominal yang disimpan saat kesepakatan. Pengiriman ulang status selesai aman dari pemotongan ganda.
7. Buka rincian-pendapatan.php untuk melihat perjalanan selesai serta ringkasannya. Topup hanya masuk riwayat saldo dompet.

### Filter dan validasi

Daftar dompet admin, transaksi, dan pendapatan mendukung batas 1–100 (default 20) dan offset minimal 0. Detail dompet admin menerima id_driver saja. Detail transaksi menerima id_transaksi saja.

Transaksi dan pendapatan mendukung tanggal_mulai serta tanggal_selesai dengan format YYYY-MM-DD, termasuk seluruh tanggal akhir dalam WIB. Transaksi memakai dibuat_pada, pendapatan memakai waktu_selesai. Ringkasan pendapatan dihitung sebelum pagination. Transaksi diurutkan dibuat_pada DESC, id_transaksi DESC.

Nominal topup harus integer rupiah positif, termasuk string integer dari form. Keterangan opsional maksimal 255 karakter. Saldo akhir maksimal 2.147.483.647. Field tambahan, parameter URL pada POST, dan file menghasilkan 422. Saldo melampaui batas menghasilkan 409. Admin boleh topup akun driver nonaktif atau ditangguhkan.

### Komisi otomatis

Penyelesaian perjalanan memotong saldo, mencatat transaksi komisi, dan mengubah status perjalanan dalam satu transaksi database. Komisi nol ditandai dipotong tanpa transaksi nominal nol.

Jika saldo kurang, perjalanan tetap selesai dengan status_komisi tertunda sesuai alur Perjalanan yang tersedia. Data lama dengan rincian komisi belum lengkap juga berstatus tertunda. Nilai nominal belum diketahui ditampilkan null. Gunakan jumlah_belum_lengkap pada pendapatan dan jumlah_tertunda_belum_lengkap pada dompet untuk menandai data parsial.

Setelah topup, sistem otomatis melunasi komisi tertunda dari perjalanan selesai paling lama, dengan ID pesanan sebagai pembeda waktu yang sama. Pelunasan berhenti ketika saldo tidak cukup untuk komisi berikutnya. Data dengan rincian komisi belum lengkap tetap tertunda dan dilewati. Waktu selesai pesanan dipertahankan.

Respons topup memuat saldo_sesudah transaksi penambahan saldo sebelum potongan otomatis. GET dompet.php menampilkan saldo akhir setelah potongan. Contoh saldo Rp3.000, komisi tertunda Rp5.000, dan topup Rp10.000 menghasilkan saldo akhir Rp8.000 serta status komisi dipotong.

### Pemanggilan langsung dari PHP

Halaman PHP dapat memuat rangka/penjaga.php serta logika/dompet.php, mengambil pengguna melalui wajibLogin(), kemudian memanggil ambilDompet($pengguna), ambilTransaksiDompet($pengguna, $filter), atau ambilPendapatanDriver($driver, $filter).

Aksi topup memakai topupDompet($admin, $input), yang mengembalikan objek transaksi. Halaman pemanggil wajib memvalidasi POST, sesi admin, serta CSRF. Identitas pelaku harus berasal dari autentikasi server.

### Penguncian

Topup mengunci pesanan selesai milik driver menurut ID, lalu detail pesanan, kemudian dompet. Penambahan saldo, transaksi topup, potongan komisi tertunda, dan perubahan status komisi dilakukan dalam satu commit. Penyelesaian perjalanan mengunci pesanan, detail pesanan, kemudian dompet. Constraint unik transaksi.id_pesanan melindungi satu potongan per pesanan. Kegagalan pencatatan membatalkan perubahan saldo.
