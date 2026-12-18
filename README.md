# POS — Point of Sale Sederhana

Aplikasi **Point of Sale (POS)** berbasis **Laravel 13**, PHP 8.4, PostgreSQL 17, Tailwind CSS 4, dan Alpine.js. Dirancang untuk toko/kedai kecil–menengah: kasir cepat, stok otomatis berkurang, riwayat transaksi lengkap, struk siap cetak, dan laporan penjualan + laba kotor untuk pemilik.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-4169E1?logo=postgresql&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Docker](https://img.shields.io/badge/Docker_Compose-ready-2496ED?logo=docker&logoColor=white)
![Tests](https://img.shields.io/badge/tests-26_passed-16a34a)

![Dashboard POS](docs/screenshots/02-dashboard.png)

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Tangkapan Layar](#tangkapan-layar)
- [Arsitektur](#arsitektur)
- [Teknologi](#teknologi)
- [Skema Database](#skema-database)
- [Peran & Hak Akses](#peran--hak-akses)
- [Instalasi](#instalasi)
- [Akun Demo & Data Seeder](#akun-demo--data-seeder)
- [Daftar Rute](#daftar-rute)
- [Pengujian](#pengujian)
- [Struktur Proyek](#struktur-proyek)
- [Catatan Teknis](#catatan-teknis)
- [Batasan & Rencana Lanjutan](#batasan--rencana-lanjutan)

## Fitur Utama

### Autentikasi & Peran
- Login, register, logout dengan session Laravel dan proteksi CSRF.
- Dua peran: **Admin (pemilik)** dan **Kasir**. Register publik membuat akun kasir; admin mengelola produk dan laporan.
- Middleware `admin` menjaga seluruh aksi manajemen produk dan laporan di sisi server (bukan hanya menyembunyikan tombol).

### Dashboard
- Kartu statistik hari ini: penjualan, jumlah transaksi, item terjual, dan produk stok menipis.
- Tren penjualan dibandingkan hari kemarin.
- Grafik penjualan 7 hari terakhir.
- Produk terlaris 7 hari dan daftar produk yang perlu restock.
- Tabel 5 transaksi terakhir dengan tautan ke detail.

### Kasir (Point of Sale)
- Katalog produk aktif dengan pencarian nama/SKU/kategori (shortcut `/`).
- Keranjang dengan tambah/kurang qty, batas stok, hitung total dan kembalian otomatis.
- Transaksi disimpan dalam satu transaksi database dengan `lockForUpdate` pada baris produk.
- Item dengan produk sama digabung otomatis sebelum cek stok agar tidak bisa oversell.
- Nomor struk berurutan per hari (`TRX-YYYYMMDD-0001`) dengan retry saat bentrok.
- Modal sukses menampilkan ringkasan struk, tombol **Cetak Struk**, dan **Transaksi Baru**.
- Tampilan kasir responsif (desktop dan mobile).

### Produk
- CRUD lengkap khusus admin: nama, SKU unik, kategori, harga jual, harga beli (modal), stok, batas stok menipis, status aktif.
- Pencarian nama/SKU dan pagination server-side.
- Penanda stok menipis dan badge aktif/nonaktif.
- Produk yang sudah punya riwayat transaksi tidak bisa dihapus — nonaktifkan saja agar hilang dari kasir.

### Riwayat Transaksi & Struk
- Daftar transaksi dengan filter nomor struk, tanggal mulai, dan tanggal akhir, plus ringkasan jumlah transaksi/item/omzet sesuai filter.
- Kasir hanya melihat transaksinya sendiri; admin melihat seluruh transaksi.
- Halaman detail transaksi: item, harga, qty, subtotal, pembayaran, kembalian; admin melihat laba per item.
- Struk siap cetak ukuran 80mm (`@media print`) dengan tombol cetak browser.

### Laporan Penjualan (Admin)
- Ringkasan omzet, laba kotor, margin, modal terjual, jumlah transaksi, item terjual, dan rata-rata nilai transaksi.
- Grafik penjualan harian (hingga 31 hari terakhir dari periode).
- Produk terlaris beserta laba, penjualan per kasir, dan rincian harian.
- Preset periode: Hari ini, 7 hari, 30 hari, Bulan ini, atau rentang tanggal bebas (maks. 1 tahun).
- Ekspor rincian item terjual ke CSV (termasuk modal dan laba, BOM UTF-8 agar rapi di Excel).

### Demo Data
- `ProductSeeder`: 8 produk contoh dari beberapa kategori.
- `DemoTransactionSeeder`: transaksi contoh 7 hari terakhir agar dashboard dan laporan langsung terisi.
- `DatabaseSeeder`: membuat akun admin demo lalu menjalankan kedua seeder di atas.

## Tangkapan Layar

| Login | Kasir |
|---|---|
| ![Login](docs/screenshots/01-login.png) | ![Kasir](docs/screenshots/03-kasir.png) |

| Produk | Riwayat Transaksi |
|---|---|
| ![Produk](docs/screenshots/04-produk.png) | ![Riwayat transaksi](docs/screenshots/05-riwayat-transaksi.png) |

| Detail Transaksi | Struk 80mm |
|---|---|
| ![Detail transaksi](docs/screenshots/06-detail-transaksi.png) | ![Struk](docs/screenshots/07-struk.png) |

| Laporan Penjualan | Kasir (mobile) |
|---|---|
| ![Laporan](docs/screenshots/08-laporan.png) | ![Kasir mobile](docs/screenshots/09-kasir-mobile.png) |

## Arsitektur

![Arsitektur POS](docs/architecture.svg)

Alur ringkas:

1. Browser memuat halaman Blade + Tailwind CSS + Alpine.js melalui nginx (`:8081`).
2. nginx meneruskan permintaan PHP ke `app` (PHP-FPM 8.4) via FastCGI.
3. Middleware auth & role memeriksa sesi dan hak akses (admin/kasir).
4. Controller memproses aturan bisnis dan berkomunikasi dengan PostgreSQL 17.
5. Kasir memakai transaksi database + row lock untuk menjaga stok tetap konsisten.

## Teknologi

| Komponen | Versi / Pilihan |
|---|---|
| Backend | Laravel 13, PHP 8.4-FPM |
| Database | PostgreSQL 17 (produksi/dev), SQLite in-memory (test) |
| Frontend | Blade, Tailwind CSS 4, Alpine.js 3, Vite 8 |
| Web server | nginx 1.27 alpine |
| Kontainer | Docker Compose (`app`, `nginx`, `db`) |
| Testing | PHPUnit via `php artisan test` |

## Skema Database

| Tabel | Kolom penting | Keterangan |
|---|---|---|
| `users` | `name`, `email`, `password`, `role` (`admin` / `kasir`) | Akun pengguna aplikasi |
| `products` | `sku` (unik), `name`, `category`, `price`, `cost`, `stock`, `stock_alert`, `is_active` | Katalog produk; harga dalam rupiah |
| `transactions` | `receipt_no` (unik), `user_id`, `total`, `cash`, `change` | Header transaksi/struk |
| `transaction_items` | `transaction_id`, `product_id`, `product_name`, `price`, `cost`, `qty`, `subtotal` | Snapshot item saat transaksi (harga & modal tidak berubah walau produk diedit) |

Migrasi tambahan:
- `add_role_to_users_table` — menambah kolom `role`, pengguna pertama dianggap admin.
- `add_cost_to_transaction_items_table` — menambah snapshot modal dan mengisi data lama dari harga beli produk.

## Peran & Hak Akses

| Aksi | Admin | Kasir |
|---|---|---|
| Login / logout / register | ✅ | ✅ |
| Lihat dashboard | ✅ | ✅ |
| Transaksi di kasir | ✅ | ✅ |
| Lihat daftar produk | ✅ | ✅ |
| Tambah / edit / hapus produk | ✅ | ❌ (403) |
| Lihat riwayat transaksi | semua | miliknya sendiri |
| Lihat detail & cetak struk | semua | miliknya sendiri |
| Laporan penjualan & ekspor CSV | ✅ | ❌ (403) |

## Instalasi

### Opsi A — Docker (disarankan)

Prasyarat: Docker + Docker Compose, Node.js 22 + npm (untuk build aset Vite di host), Git.

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos

cp .env.example .env

docker compose up -d --build

# Install dependency PHP di dalam container
docker compose exec -T app composer install

# Generate key aplikasi, migrasi, dan isi data demo
docker compose exec -T app php artisan key:generate
docker compose exec -T app php artisan migrate --seed --force

# Build aset frontend di host
npm install
npm run build
```

Buka **http://localhost:8081**.

Service Docker:

| Service | Image | Port host | Keterangan |
|---|---|---|---|
| `nginx` | nginx:1.27-alpine | `8081` | Web server, root di `public/` |
| `app` | Dockerfile lokal | – | PHP-FPM 8.4, port 9000 internal |
| `db` | postgres:17-alpine | `5433` | Database `laravel`, user `laravel` |

> Port `8080` dan `5432` sengaja dihindari agar tidak bentrok dengan stack lain. Health check tersedia di `/up`.

Koneksi database dari host:

```bash
psql -h localhost -p 5433 -U laravel -d laravel   # password: secret
```

Perintah artisan lain:

```bash
docker compose exec -T app php artisan test
docker compose exec -T app php artisan route:list
docker compose exec -T app composer <command>
```

Menghentikan stack:

```bash
docker compose down          # data tetap tersimpan di volume pgdata
docker compose down -v       # hapus data database juga
```

### Opsi B — Tanpa Docker (lokal)

Prasyarat: PHP 8.4 dengan ekstensi `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `zip`, `bcmath`, `pcntl`; Composer 2; PostgreSQL 17; Node.js 22 + npm.

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos

composer install
cp .env.example .env
php artisan key:generate
```

Sesuaikan koneksi database di `.env`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret
```

Lalu:

```bash
php artisan migrate --seed
npm install
npm run build
php artisan serve --port=8081
```

Atau jalankan mode pengembangan: `composer run dev` (server + Vite).

## Akun Demo & Data Seeder

Setelah `php artisan migrate --seed` (atau `db:seed`):

| Peran | Email | Password |
|---|---|---|
| Admin | `admin@pos.test` | `password` |

- Daftar lewat `/register` untuk membuat akun **kasir** baru.
- Seeder produk: `php artisan db:seed --class=ProductSeeder`
- Seeder transaksi contoh 7 hari: `php artisan db:seed --class=DemoTransactionSeeder`
- Semua seeder sekaligus: `php artisan db:seed`

> Ganti password akun demo sebelum dipakai di lingkungan nyata.

## Daftar Rute

| Method | URI | Nama | Akses |
|---|---|---|---|
| GET | `/` | `home` | publik (redirect dashboard/login) |
| GET | `/login` | `login` | guest |
| POST | `/login` | `login.store` | guest |
| GET | `/register` | `register` | guest |
| POST | `/register` | `register.store` | guest |
| POST | `/logout` | `logout` | auth |
| GET | `/dashboard` | `dashboard` | auth |
| GET | `/kasir` | `kasir` | auth |
| POST | `/kasir` | `kasir.store` | auth |
| GET | `/products` | `products.index` | auth |
| GET | `/products/create` | `products.create` | admin |
| POST | `/products` | `products.store` | admin |
| GET | `/products/{product}/edit` | `products.edit` | admin |
| PUT/PATCH | `/products/{product}` | `products.update` | admin |
| DELETE | `/products/{product}` | `products.destroy` | admin |
| GET | `/transactions` | `transactions.index` | auth (kasir: milik sendiri) |
| GET | `/transactions/{transaction}` | `transactions.show` | auth (kasir: milik sendiri) |
| GET | `/transactions/{transaction}/receipt` | `transactions.receipt` | auth (kasir: milik sendiri) |
| GET | `/reports` | `reports.index` | admin |
| GET | `/reports/export` | `reports.export` | admin |
| GET | `/up` | – | health check |

`POST /kasir` menerima JSON:

```json
{
  "items": [
    { "product_id": 1, "qty": 2 },
    { "product_id": 3, "qty": 1 }
  ],
  "cash": 100000
}
```

Respons sukses berisi `receipt_no`, `date`, `items`, `total`, `cash`, `change`, dan `receipt_url`.

## Pengujian

```bash
php artisan test
```

Saat ini: **26 test lulus (122 assertion)**, memakai SQLite in-memory (`phpunit.xml`), mencakup:

- `tests/Feature/AuthTest.php` — proteksi guest, register/login/logout, kredensial salah.
- `tests/Feature/ProductTest.php` — akses kasir vs admin, CRUD produk, proteksi hapus produk bertransaksi.
- `tests/Feature/KasirTest.php` — halaman kasir, transaksi + potong stok, nomor struk berurutan, stok kurang, item duplikat, tunai kurang, produk nonaktif, validasi.
- `tests/Feature/TransactionHistoryTest.php` — isolasi transaksi per kasir, akses admin, filter tanggal/struk, ringkasan filter.
- `tests/Feature/ReportTest.php` — otorisasi laporan, ringkasan omzet/laba/margin, produk terlaris, per kasir, ekspor CSV, periode default & validasi tanggal.

Contoh perintah test tertentu:

```bash
php artisan test --filter=KasirTest
php artisan test --filter=test_admin_can_export_report_csv
```

## Struktur Proyek

```text
pos/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/{LoginController,RegisterController}.php
│   │   │   ├── DashboardController.php
│   │   │   ├── KasirController.php
│   │   │   ├── ProductController.php
│   │   │   ├── TransactionController.php
│   │   │   └── ReportController.php
│   │   └── Middleware/EnsureAdmin.php
│   └── Models/{User,Product,Transaction,TransactionItem}.php
├── database/
│   ├── migrations/
│   ├── factories/UserFactory.php
│   └── seeders/{DatabaseSeeder,ProductSeeder,DemoTransactionSeeder}.php
├── docs/
│   ├── architecture.svg
│   └── screenshots/
├── resources/
│   ├── css/app.css
│   ├── js/app.js
│   └── views/
│       ├── auth/
│       ├── components/{app-layout,guest-layout,flash,spinner}.blade.php
│       ├── products/
│       ├── transactions/{index,show,receipt}.blade.php
│       ├── reports/index.blade.php
│       ├── dashboard.blade.php
│       └── kasir.blade.php
├── routes/web.php
├── tests/Feature/
├── docker-compose.yml
├── Dockerfile
└── docker/nginx/default.conf
```

## Catatan Teknis

- **Keamanan stok**: `KasirController` mengunci baris produk dengan `lockForUpdate()` di dalam `DB::transaction`, menggabungkan item duplikat, lalu memvalidasi stok, status aktif, dan kecukupan tunai sebelum menyimpan.
- **Nomor struk**: urutan dihitung dari nomor terbesar hari itu dengan prefix `TRX-YYYYMMDD-`, lalu dicoba ulang hingga 5 kali bila terjadi *unique constraint violation* akibat transaksi bersamaan.
- **Snapshot harga & modal**: `transaction_items` menyimpan `product_name`, `price`, dan `cost` saat transaksi, sehingga laporan laba historis tetap akurat meskipun harga produk berubah.
- **Hapus produk aman**: produk yang sudah pernah terjual ditolak saat dihapus dan diarahkan untuk dinonaktifkan; index produk menampilkan tombol hapus nonaktif dengan penjelasan.
- **Laporan**: rentang tanggal dibatasi maksimal 1 tahun; bila tanggal terbalik otomatis ditukar; `DATE(created_at)` kompatibel dengan PostgreSQL dan SQLite.
- **Ekspor CSV**: memakai streaming download + BOM UTF-8 agar karakter Indonesia tampil benar di Excel.
- **Struk**: halaman mandiri tanpa layout aplikasi, CSS cetak 80mm, tombol cetak memakai `window.print()`.

## Batasan & Rencana Lanjutan

- Belum ada manajemen pengguna/kasir dari panel admin (pengguna baru lewat register).
- Belum ada metode pembayaran non-tunai (QRIS/kartu/transfer), diskon, dan pajak.
- Belum ada multi-toko/multi-cabang atau sinkronisasi stok antar perangkat.
- Laporan laba memakai snapshot modal; belum ada laporan arus kas, retur, atau pembatalan transaksi.
- Belum ada uji browser end-to-end otomatis (saat ini feature test HTTP + verifikasi manual).

---

Dibuat dengan ❤️ menggunakan Laravel 13, PostgreSQL 17, Tailwind CSS 4, dan Alpine.js.
