# Changelog

Nomor versi mengikuti [Semantic Versioning](https://semver.org/) dan disamakan dengan versi Rust.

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
