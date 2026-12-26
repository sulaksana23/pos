# Changelog

Nomor versi mengikuti [Semantic Versioning](https://semver.org/) dan disamakan dengan versi Rust.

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
