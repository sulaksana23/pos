# Changelog

Nomor versi mengikuti [Semantic Versioning](https://semver.org/) dan disamakan dengan versi Rust.

## 0.7.1 - 2026-12-27

### Diubah

- Di ponsel dan tablet, sidebar tersembunyi dan dibuka lewat tombol menu di kiri atas. Bilah bawah di ponsel cukup berisi lima jalan pintas.
- Daftar panjang seperti transaksi, produk, dan pelanggan tampil sebagai kartu di ponsel, jadi tidak perlu digeser ke samping.
- Tombol keranjang di kasir menjadi bilah yang menampilkan jumlah barang dan total.
- Tombol dan kolom isian lebih besar di layar sentuh. iPhone tidak lagi memperbesar halaman saat kolom ditekan.

### Diperbaiki

- Panel keranjang di ponsel tidak lagi tertutup kepala halaman dan bilah bawah.
- Pustaka tanggal Carbon diperbarui ke 3.17.0 untuk menutup dua celah keamanan.

## 0.7.0 - 2026-12-26

### Baru

- Impor produk dari Excel lewat file CSV. Produk baru ditambahkan dan yang sudah ada diperbarui berdasarkan SKU. Kategori yang belum ada dibuat otomatis.
- Semua baris diperiksa dulu. Bila ada yang salah, tidak ada yang disimpan dan nomor barisnya ditampilkan.
- Ekspor semua produk ke file yang sama, untuk diubah lalu diimpor lagi.
- Langkah awal di Dashboard untuk toko baru: data toko, produk, akun kasir, dan penjualan pertama. Hilang setelah ada penjualan.

### Diperbaiki

- Impor stok kini membaca CSV dari Excel berbahasa Indonesia, yang memakai titik koma.

### Perlu diketahui

- Stok produk yang sudah ada tidak berubah lewat impor produk; pakai menu Stok agar alasannya tercatat.

## 0.6.0 - 2026-12-26

### Baru

- Kiriman stok harus diterima dulu. Stok keluar dari cabang asal saat dikirim, dan baru masuk setelah cabang tujuan menghitung barangnya. Kekurangannya tercatat di kiriman dan di riwayat stok.
- Kasir bisa menerima kiriman untuk cabangnya, dengan pemberitahuan di Dashboard. Mengirim dan membatalkan tetap khusus admin.
- Kiriman yang belum diterima bisa dibatalkan; stok dan tanggal kedaluwarsanya kembali.
- Harga per cabang untuk kasir, pesanan tersimpan, dan pesanan lewat QR meja, diisi di halaman edit produk. Yang kosong mengikuti harga jual biasa.

### Perlu diketahui

- Barang di jalan tidak masuk stok cabang mana pun, tetapi tetap dihitung dalam harga beli rata-rata.
- Harga grosir berlaku di cabang selama lebih murah dari harga cabang itu.
- Bila ada yang kurang, tanggal kedaluwarsa terlama dianggap sampai lebih dulu.
- Cabang yang masih punya kiriman belum diterima tidak bisa dinonaktifkan.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`. Kiriman lama dianggap sudah diterima. Setelah itu buat backup baru.

## 0.5.0 - 2026-12-26

### Baru

- Beberapa cabang dalam satu aplikasi. Stok, penjualan, dapur, meja, reservasi, shift, tutup kasir, beban, pembelian, dan kedaluwarsa dihitung per cabang. Produk, harga, pelanggan, kasbon, voucher, dan supplier dipakai bersama.
- Setiap cabang bisa punya alamat, telepon, printer, dan zona waktu sendiri. Yang kosong mengikuti Pengaturan.
- Kasir bekerja di cabangnya sendiri. Admin berpindah cabang lewat pilihan di atas halaman.
- Kirim Stok antarcabang, lengkap dengan tanggal kedaluwarsanya.
- Laporan Penjualan menampilkan omzet dan beban semua cabang.

### Perlu diketahui

- Data yang sudah ada masuk ke cabang pertama, bernama "Pusat". Namanya bisa diganti di menu Cabang.
- Toko dengan satu cabang tidak perlu mengubah apa pun; pilihan cabang baru muncul setelah cabang kedua ditambahkan.
- Harga beli rata-rata dihitung dari stok semua cabang, karena harga dipakai bersama.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`. Setelah itu buat backup baru, karena backup lama belum memuat data cabang.

## 0.4.0 - 2026-12-26

### Baru

- Shift per kasir: uang awal, uang masuk dan keluar laci, lalu selisih saat shift ditutup. Di Pengaturan, kasir bisa diwajibkan membuka shift sebelum mencatat penjualan.
- Tanggal kedaluwarsa per barang masuk, diisi saat membuat atau menerima pembelian, atau untuk stok yang sudah ada.
- Halaman Kedaluwarsa untuk melihat dan membuang barang yang lewat tanggal, dengan peringatan di Dashboard dan tanda di layar Kasir.

### Perlu diketahui

- Sisa stok per tanggal adalah perkiraan: barang dengan tanggal terlama dianggap terjual lebih dulu.
- Uang masuk dan keluar laci hanya memengaruhi shift, tidak masuk Tutup Kasir harian atau Arus Kas.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`.

## 0.3.0 - 2026-12-26

### Baru

- Barcode produk: pindai langsung di layar Kasir, dan cetak label dari halaman Produk.
- Kasbon pelanggan: metode bayar Kasbon, cicilan, daftar utang, dan pengingat WhatsApp.
- Harga grosir per produk, berlaku otomatis mulai jumlah tertentu.
- Struk bisa dikirim lewat WhatsApp dari layar Kasir dan detail transaksi.
- Zona waktu toko (WIB, WITA, WIT) di menu Pengaturan; database tetap menyimpan UTC.
- Nomor versi tampil di menu samping.

### Diperbaiki

- Menu bawah di HP sekarang memuat semua menu dan bisa digeser.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`.
- Zona waktu bawaan adalah WITA, dan `POS_BACKUP_TIME` memakai jam toko.
