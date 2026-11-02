# POS & Warehouse

Aplikasi kasir dan manajemen stok berbasis web untuk mengelola penjualan, pembelian, produk, pelanggan, pemasok, gudang, dan laporan toko.

![Peta fitur POS & Warehouse](docs/pos-feature-map.svg)

## Teknologi

| Bagian | Teknologi |
|---|---|
| Backend | PHP 8.4, Laravel 13 |
| Panel admin | Filament 5, Livewire 4 |
| Database utama | MariaDB 11.8 |
| Web server | Nginx |
| Asset frontend | Vite 8, Tailwind CSS 4 |
| Deployment | Docker Compose |

## Menjalankan Project

### Prasyarat

- Git
- Docker Engine
- Docker Compose plugin v2.20 atau lebih baru

### Instalasi cepat

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos
./deploy.sh
```

Setelah container aktif, jalankan migrasi dan data contoh:

```bash
./docker.sh artisan migrate --force
./docker.sh artisan db:seed --force
```

Buka panel admin di `http://localhost/admin`.

Untuk panduan deployment, konfigurasi `.env`, troubleshooting, dan perintah lanjutan, lihat [INSTALLATION.md](./INSTALLATION.md).

### Akun demo lokal

Seeder membuat akun berikut:

| Email | Password |
|---|---|
| `test@example.com` | `password` |

Akun ini hanya untuk development/demo. Jangan gunakan kredensial default pada server produksi. Buat akun admin dengan password kuat dan hapus atau ganti akun demo sebelum aplikasi dibuka ke publik.

## Fitur Saat Ini

### Kasir

- Cari produk berdasarkan nama, SKU, atau barcode; kecocokan barcode/SKU dapat langsung masuk ke keranjang.
- Pilih gudang dan pelanggan, ubah jumlah item, diskon, pajak, metode pembayaran, dan nominal pembayaran.
- Metode pembayaran yang tercatat: tunai, transfer, QRIS, debit, dan kredit.
- Validasi stok saat transaksi, penyimpanan checkout dalam transaksi database, pengurangan stok satu kali, dan pencatatan mutasi.
- Notifikasi transaksi berhasil/gagal, reset keranjang, dan tautan struk siap cetak setelah pembayaran.
- Transaksi lunas dapat dibatalkan penuh; seluruh jumlah item dikembalikan ke stok dan dicatat sebagai mutasi. Pengembalian dana tetap diproses terpisah.

### Produk dan data toko

- Kelola produk, kategori, SKU/barcode, harga beli/jual, dan batas peringatan stok.
- Kelola gudang, pemasok, pelanggan, serta akun pengguna melalui panel admin.

### Gudang dan pembelian

- Saldo stok dicatat per produk dan gudang.
- Transfer antar-gudang memperbarui saldo asal dan tujuan secara atomik serta menulis satu catatan mutasi.
- Stok opname menerima jumlah fisik dan alasan penyesuaian, lalu mencatat selisih positif atau negatif.
- Mutasi penjualan, penerimaan pembelian, transfer, penyesuaian, dan pemulihan retur tampil di daftar audit baca-saja.
- PO memiliki alur **Draft → Dipesan → Diterima** atau **Dibatalkan**. Penerimaan menambah stok dalam transaksi; PO terkunci setelah dipesan.
- Peringatan produk dengan stok di bawah batas minimum.

### Dashboard dan laporan

- Ringkasan KPI penjualan, margin, rata-rata transaksi, produk aktif, dan stok rendah.
- Grafik penjualan serta tabel transaksi/pembelian terbaru dan produk terlaris.
- Laporan harian per tanggal dan ekspor CSV.
- Daftar transaksi menyediakan pencarian, filter, dan ekspor.

### Antarmuka

- Panel Filament responsif dengan dukungan mode gelap.
- Halaman kasir khusus dengan katalog produk, keranjang, pembayaran, dan shortcut `F2` / `F9`.
- Struk dapat dibuka dari checkout atau daftar transaksi, lalu dicetak memakai dialog cetak browser.
- Pencarian global panel dapat dibuka dengan `Ctrl+K` atau `Cmd+K`.

### Arsitektur aplikasi

- **UI dan alur panel:** Filament Resources dan halaman Livewire.
- **Service:** checkout, pembatalan penjualan, transfer/penyesuaian stok, dan transisi status pembelian menjalankan aturan bisnis serta transaksi database.
- **Repository:** kontrak dan implementasi Eloquent untuk operasi stok, penjualan, dan pembelian.
- **Model/observer:** relasi data dan pencatatan efek perubahan status ke saldo serta mutasi stok.

## Struktur Project

```text
app/
├── Contracts/      # Kontrak repository
├── Data/           # DTO untuk input checkout
├── Filament/       # Pages, Resources, Widgets, dan UI panel
├── Models/         # Model dan relasi Eloquent
├── Observers/      # Efek perubahan status transaksi ke stok
├── Repositories/   # Implementasi akses data Eloquent
├── Services/       # Aturan bisnis dan alur transaksi
└── Providers/      # Binding repository dan observer
database/
├── migrations/     # Skema database
└── seeders/        # Data contoh development
docker/             # Konfigurasi image/container
resources/          # View Blade, CSS, dan JavaScript
tests/              # Smoke test dan test alur stok
docker-compose.yml  # Service aplikasi
docker.sh           # Helper Docker, Artisan, Composer, dan npm
deploy.sh           # Wizard setup dan deployment
PROJECT_FLOW.md     # Dokumentasi alur dan model data
INSTALLATION.md     # Panduan instalasi dan operasional
```

## Perintah Harian

```bash
./docker.sh up                    # Jalankan service
./docker.sh down                  # Hentikan service
./docker.sh restart               # Restart service
./docker.sh logs app              # Lihat log aplikasi
./docker.sh shell                 # Buka shell container aplikasi
./docker.sh artisan <perintah>    # Jalankan perintah Artisan
./docker.sh composer <perintah>  # Jalankan Composer
./docker.sh npm <perintah>       # Jalankan npm di container node
./docker.sh npm run build        # Build asset frontend
./docker.sh artisan test         # Jalankan test suite
```

Hati-hati dengan `./docker.sh fresh`: perintah ini menghapus dan membuat ulang tabel database, lalu menjalankan seeder. Jangan gunakan pada database produksi yang berisi data penting.

## Profil Docker

`app` dan `nginx` adalah service aplikasi. Service pendukung opsional ditentukan oleh `COMPOSE_PROFILES` pada `.env`.

| Profil | Kegunaan |
|---|---|
| `mariadb` | Database utama |
| `node` | Vite development server |
| `redis` | Cache/session Redis, opsional |
| `postgres` | PostgreSQL opsional |
| `python` | Service opsional; tidak digunakan fitur POS saat ini |

Contoh:

```env
COMPOSE_PROFILES=mariadb,node
```

## Status dan Batasan yang Perlu Diperhatikan

- Transaksi penjualan baru dibuat melalui halaman Kasir. Transaksi yang sudah dibayar tidak dapat diedit atau dihapus dari daftar.
- Retur yang tersedia adalah pembatalan penuh yang memulihkan semua item ke stok. Retur sebagian, pencatatan pengembalian dana, dan integrasi payment gateway belum tersedia.
- Metode pembayaran disimpan sebagai informasi transaksi; aplikasi belum menghubungkan transfer, QRIS, debit, atau kredit ke penyedia pembayaran eksternal.
- `reserved_qty` sudah diperhitungkan saat menghitung stok tersedia, tetapi belum ada modul pesanan yang membuat atau melepas reservasi.
- Struk dicetak lewat dialog browser. Cetak langsung ke printer thermal dan ekspor PDF belum tersedia.
- Akun demo dan data seeder ditujukan untuk development. Tinjau akun, password, konfigurasi debug, backup, serta hak akses sebelum production.

Lihat [PROJECT_FLOW.md](./PROJECT_FLOW.md) untuk detail model, status, alur transaksi, dan batasan saat ini.

## Pengembangan

Untuk kontribusi, gunakan branch fitur/perbaikan, pertahankan pola Laravel dan Filament yang sudah dipakai, lalu buka Pull Request ke `main`. Perubahan yang menyentuh uang atau stok harus menjaga transaksi atomik, validasi server-side, dan audit mutasi.

Sebelum membuka PR, jalankan pemeriksaan yang relevan:

```bash
./docker.sh artisan test
./docker.sh npm run build
```

## Lisensi

Project ini digunakan untuk kebutuhan POS & Warehouse internal. Pastikan izin penggunaan dan distribusi disepakati sebelum membagikan salinan di luar tim.
