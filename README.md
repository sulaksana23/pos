# POS & Warehouse — Sistem Manajemen Toko & Gudang

Aplikasi kasir + manajemen stok berbasis web dengan admin panel. Dibangun di atas stack:

- **PHP 8.4** + **Laravel 13**
- **Filament 5** (admin panel)
- **MariaDB 11.8**
- **Nginx** + **Vite 8** (Tailwind CSS 4)

## Clone & Run

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos
./deploy.sh
```

Lihat [INSTALLATION.md](./INSTALLATION.md) untuk panduan lengkap.

---

## 🚀 Quick Start

### Prasyarat

- Docker Engine + Docker Compose plugin v2.20+
- Git

### Langkah-langkah

```bash
# 1. Clone & masuk ke project
git clone https://github.com/sulaksana23/pos.git
cd pos

# 2. Deploy (otomatis install Docker jika belum ada, wizard kredensial)
./deploy.sh

# 3. Selesai — buka http://localhost di browser
```

Deploy script ini idempotent: dijalankan ulang setelah `git pull` cukup, wizard kredensial dilewati.

### Tanpa deploy.sh (setup manual)

```bash
# Salin .env.example → .env lalu edit kredensial
cp .env.example .env

# Build & start containers
./docker.sh up

# Seed database (hanya pertama kali)
./docker.sh artisan db:seed --force

# Build asset (staging/produksi)
./docker.sh npm run build
```

Akses:

| Service | URL |
|---|---|
| Aplikasi web | http://localhost |
| Admin panel | http://localhost/admin |
| Vite dev server | http://localhost:5173 (jika profil `node` aktif) |

### Kredensial awal

```
Email:    admin@example.com
Password: password

Email:    test@example.com
Password: password
```

## 📁 Struktur Project

```
filament-app/
├── app/
│   ├── Filament/            # Panel admin (Resources, Pages, Widgets)
│   │   ├── Resources/       # 10 halaman CRUD (Sale, Purchase, Product, dll)
│   │   ├── Pages/           # Kasir POS + Laporan Harian
│   │   └── Widgets/         # Dashboard (KPI, chart, tabel)
│   ├── Models/              # 11 model + relasi
│   └── Observers/           # Otomatisasi stok (Sale/Purchase observers)
├── database/
│   ├── migrations/          # 16 migration (semua sudah Ran)
│   └── seeders/             # Data awal (gudang, kategori, supplier, customer, produk)
├── docker/                  # Dockerfile per service (app, nginx, node, python)
├── docker-compose.yml       # Orkestrasi layanan
├── docker.sh                # Helper CLI (up, down, shell, artisan, npm, fresh)
├── deploy.sh                # Wizard deploy untuk server baru
└── PROJECT_FLOW.md          # Dokumentasi flow lengkap
```

## 🔑 Fitur Utama

### Kasir (POS)
- Pencarian produk via barcode/sku (scan otomatis masuk keranjang)
- Keranjang real-time, validasi stok per gudang
- Pendukung multi-pembayaran: Cash, Transfer, QRIS, Credit
- Reset keranjang otomatis setelah bayar

### Warehouse
- Multi-gudang dengan tracking stok terpisah
- Mutasi stok tercatat otomatis (in/out/transfer/adjustment)
- Pembelian dari supplier: Draft → Ordered → Received → Cancelled
- Peringatan stok menipis (`stock_alert`)

### Laporan
- Dashboard KPI (revenue, margin, rata-rata transaksi, low stock)
- Grafik penjualan harian (Chart.js)
- Laporan harian per tanggal dengan export CSV
- Export CSV transaksi & laporan

### Admin Panel
- CRUD lengkap untuk semua master data
- Manajemen user
- Desain responsif, dark mode, sidebar collapsible
- Shortcut pencarian global `Ctrl+K`

## 🐳 Docker Profiles

Service yang aktif ditentukan oleh `COMPOSE_PROFILES` di `.env`:

| Profil | Service |
|---|---|
| `mariadb` | Database MariaDB |
| `postgres` | Database PostgreSQL (opsional) |
| `redis` | Cache/session Redis |
| `node` | Vite dev server |
| `python` | Python engine (opsional, tidak dipakai) |

Profil wajib (`app`, `nginx`) selalu aktif. Contoh `.env`:

```
COMPOSE_PROFILES=mariadb,node
```

## 🛠️ Perintah yang Sering Dipakai

```bash
./docker.sh up               # Start containers
./docker.sh down             # Stop & remove
./docker.sh restart          # Restart semua
./docker.sh build            # Rebuild images
./docker.sh logs [service]   # Tail log
./docker.sh shell            # Akses bash di container app
./docker.sh artisan <cmd>    # php artisan <cmd>
./docker.sh composer <cmd>   # composer <cmd>
./docker.sh npm <cmd>        # npm <cmd> (di container node)
./docker.sh fresh            # composer install + migrate:fresh --seed + npm install
./docker.sh permissions      # Fix ownership storage/bootstrap cache
```

## ⚠️ Temuan Penting

Beberapa hal yang perlu diperhatikan sebelum production:

1. **Stok bisa berkurang dua kali** pada transaksi POS — `SaleObserver::created` dan `SaleItemObserver::created` sama-sama mengurangi stok.
2. **Race condition** — tidak ada row-level lock saat operasi stok.
3. **Test coverage minimal** — baru ada 3 test smoke, belum ada test untuk flow stok.
4. **Reserved stock belum dipakai** — kolom `stocks.reserved_qty` tersedia tapi tidak diisi.
5. **Transfer antar gudang** belum ada implementasinya di model/observer.

Lihat `PROJECT_FLOW.md` untuk penjelasan lengkap.

## 📄 Lisensi

Project ini adalah aplikasi internal.

---

## Clone & Run

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos
./deploy.sh
```

Lihat [INSTALLATION.md](./INSTALLATION.md) untuk panduan lengkap.
