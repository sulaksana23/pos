# Flow Project — POS & Warehouse

Dokumen ini menjelaskan kondisi dan alur kerja project **POS & Warehouse** (Laravel 13 + Filament 5)
pada revisi **23 Oktober 2026**. Seluruh informasi di bawah diverifikasi langsung dari source code,
konfigurasi Docker, dan status database pada repo ini.

---

## 1. Ringkasan

Aplikasi manajemen toko & gudang berbasis panel admin Filament. Fokusnya tiga hal:

1. **POS / Kasir** — transaksi penjualan barcode-first dengan keranjang real-time.
2. **Warehouse** — stok multi-gudang, mutasi stok, dan pembelian dari supplier.
3. **Reporting** — KPI dashboard dan laporan harian dengan ekspor CSV.

Tidak ada API/HTTP publik selain panel admin di `/admin`. Route web yang ada hanyalah landing page
Laravel default (`/` → `welcome`).

### Stack

| Layer | Teknologi | Versi |
|---|---|---|
| Backend | PHP | 8.4.26 (container `php:8.4`) |
| Framework | Laravel | 13.38.0 |
| Admin UI | Filament | ^5.0 |
| Front-end | Livewire | 4.4.8 |
| DB | MariaDB | 11.8.2 (image `mariadb:11.8.2`) |
| Web server | Nginx | 1.27-alpine |
| Asset build | Vite | 8.x (rolldown 1.2.15) + Tailwind CSS 4 |
| Icons | blade-iconify, codeat3/blade-phosphor-icons | — |

---

## 2. Arsitektur Container

Semua service berjalan di Docker Compose (`docker-compose.yml`). Root project di-mount sebagai volume
ke `/var/www` di setiap container, jadi edit di host langsung terbaca di container.

```
                    ┌──────────────────┐
   browser ────────▶│  nginx  :80      │
                    │  (public/)       │
                    └────────�┬─────────┘
                             │ fastcgi
                    ┌────────▼─────────┐        ┌───────────────┐
                    │  app (php 8.4)   │───────▶│  mariadb 11.8 │
                    │  supervisor      │        │  (healthy)    │
                    └────────┬─────────┘        └───────────────┘
                             │
        ┌────────────────────┼────────────────────┐
        ▼                    ▼                    ▼
  ┌───────────┐      ┌────────────┐      ┌──────────────┐
  │ node      │      │ postgres   │      │ redis        │
  │ vite :5173│      │ (profil)   │      │ (profil)     │
  └───────────┘      └────────────┘      └──────────────┘
```

### Profil Compose aktif

`COMPOSE_PROFILES` di `.env` menentukan service mana yang jalan. Service yang tidak di profil
tetap ter-parse sebagai fallback, tapi tidak start.

| Service | Profil | Status di repo ini |
|---|---|---|
| `app` | (wajib) | Running |
| `nginx` | (wajib) | Running |
| `node` | `node` | Optional — untuk `npm run dev` |
| `mariadb` | `mariadb` | Running |
| `postgres` | `postgres` | Optional |
| `redis` | `redis` | Optional |
| `python` | `python` | Optional, tidak dipakai project ini |

### Catatan operasional penting

- **Resource di-limit per container** (`mem_limit`, `cpus`) karena satu server hosting banyak
  project. Override lewat `.env`: `APP_MEM_LIMIT`, `APP_CPUS`, `NGINX_MEM_LIMIT`, dll.
- **`depends_on` + `required: false`** — Compose hanya menunggu service yang profilnya aktif.
  Butuh Docker Compose v2.20+.
- **Healthcheck MariaDB** memakai `healthcheck.sh --connect --innodb_initialized`, bukan
  `mysqladmin ping`, supaya container DB baru dianggap siap setelah InnoDB benar-benar init.
- **Redis** dikonfigurasi `--maxmemory` di bawah `mem_limit` supaya Redis evict key (`allkeys-lru`)
  sebelum kernel OOM-kill prosesnya.

### Perintah harian

```bash
./docker.sh up            # build (jika perlu) + start
./docker.sh down          # stop & remove
./docker.sh logs app      # tail log
./docker.sh shell         # bash shell di container app
./docker.sh artisan <args>   # php artisan
./docker.sh composer <args>  # composer
./docker.sh npm <args>       # npm
./docker.sh fresh         # composer install + migrate:fresh --seed + npm install
./docker.sh permissions   # perbaiki owner storage/bootstrap cache
```

---

## 3. Konfigurasi Environment

`deploy.sh` adalah wizard idempotent untuk server: memastikan Docker Engine + Compose plugin
terpasang, lalu (hanya kalau `.env` belum ada) menanyakan interaktif kredensial/port sebelum
menulis `.env`. Setelah itu jalankan `./docker.sh up`.

Alur di server:

```bash
git pull
./deploy.sh
```

### Grouping variabel `.env`

| Group | Variabel |
|---|---|
| App | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE` |
| Session/Cache/Queue | `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `BROADCAST_CONNECTION` |
| Mail | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_*` |
| Storage | `FILESYSTEM_DISK`, `AWS_*` |
| Docker | `PHP_VERSION`, `NODE_VERSION`, `PYTHON_VERSION`, `MARIADB_VERSION`, `POSTGRES_VERSION`, `REDIS_VERSION` |
| Resource limit | `APP_MEM_LIMIT`, `APP_CPUS`, `NODE_MEM_LIMIT`, `NGINX_MEM_LIMIT`, `MARIADB_MEM_LIMIT`, `REDIS_MEM_LIMIT`, `REDIS_MAXMEMORY`, dst. |
| Port | `APP_PORT`, `NODE_PORT`, `MARIADB_PORT`, `POSTGRES_PORT`, `REDISD_PORT`, `PYTHON_PORT` |
| Identity | `SUFFIX_APP_NAME`, `UID`, `USR`, `GID`, `GRP` |
| DB | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |

Database aktif saat ini: **MySQL/MariaDB**, host `mariadb`, database `filament_app`, user `laravel`.

`docker.sh` menolak `up`/`restart` bila `DB_PASSWORD` kosong atau masih literal `secret`
saat profil DB aktif — jadi placeholder di `docker-compose.yml` tidak akan pernah sampai ke
container yang benar-benar jalan.

---

## 4. Model Data & Relasi

12 model di `app/Models/`. Schema dibuat lewat migration (semua sudah `Ran`, batch 1).

```
                    ┌──────────────┐
                    │  Category    │◀────────┐
                    └──────┬───────┘         │
                           │ 1:N             │ N:1
                    ┌──────▼───────┐  ┌──────┴──────┐
                    │   Product    │  │   Supplier  │
                    └──┬────────┬──┘  └──────▲──────┘
                       │ 1:N    │ 1:N        │
              ┌────────▼──┐  ┌──▼────────────▼────┐
              │  Stock    │  │  PurchaseItem      │
              └────┬─────┘  └─────────┬──────────┘
                   │ 1:N               │ N:1
          ┌────────▼──────┐     ┌─────▼──────┐
          │StockMovement  │     │  Purchase  │
          └───────────────┘     └────────────┘
                   ▲
              ┌────┴─────┐  ┌──────────────┐
              │ SaleItem │  │   Customer   │
              └────┬─────┘  └──────▲───────┘
                   │ N:1           │ N:1
              ┌────▼─────┐  ┌──────┴──────┐
              │   Sale   │  │  Warehouse  │
              └──────────┘  └─────────────┘
```

### Ringkasan tabel

| Tabel | Kolom penting | Relasi |
|---|---|---|
| `users` | name, email, password | — |
| `warehouses` | code, name, address, phone, is_active | punya stocks, purchases, sales |
| `categories` | name, slug, description | punya products |
| `products` | sku, barcode, name, category_id, cost_price, sell_price, stock_alert, is_active, image | kategori, stocks, sale/purchase items, movements |
| `suppliers` | code, name, phone, email, address | punya purchases |
| `customers` | code, name, phone, type (retail/member/wholesale) | punya sales |
| `stocks` | warehouse_id, product_id, quantity, reserved_qty | unik per (warehouse, product) |
| `stock_movements` | product_id, warehouse_id, from/to_warehouse_id, type, qty, reference, notes, created_by | jejak audit setiap perubahan stok |
| `purchases` | invoice_no (unique), supplier_id, warehouse_id, total, status (draft/ordered/received/cancelled), purchased_at | punya items |
| `purchase_items` | purchase_id, product_id, qty, price, subtotal | — |
| `sales` | invoice_no (unique), barcode, warehouse_id, customer_id, subtotal, total, discount, tax, paid_amount, change_amount, payment_method, status (draft/paid/cancelled), sold_at | punya items |
| `sale_items` | sale_id, product_id, qty, price, discount, subtotal | — |

Migration tambahan di luar tabel utama:
- `2026_09_25_092318_add_pos_fields_to_sales_table` — field POS (`barcode`, `subtotal`, `discount`, `tax`, `paid_amount`, `change_amount`, `payment_method`).
- `2026_09_25_092319_add_discount_to_sale_items_table` — diskon per item.

Enum `sales.status` = `draft | paid | cancelled`; `purchases.status` = `draft | ordered | received | cancelled`.
Semua nominal uang di-cast ke `decimal:2`.

---

## 5. Otomatisasi Stok (Inti Flow)

Perubahan stok **tidak** ditulis manual. Semuanya melalui 4 Observer yang didaftarkan di
`AppServiceProvider::boot()`:

```php
Sale::observe(SaleObserver::class);
SaleItem::observe(SaleItemObserver::class);
Purchase::observe(PurchaseObserver::class);
PurchaseItem::observe(PurchaseItemObserver::class);
```

### 5.1 Penjualan (Sale)

```
POS bayar → Sale::create(status='paid')
              │
              ├─ SaleObserver::created        → deductStock()  (stok keluar + StockMovement 'out')
              │
              └─ tiap SaleItem::create
                     └─ SaleItemObserver::created → deductStock()  (stok keluar + StockMovement 'out')
```

⚠️ **Perhatikan**: `SaleObserver::created` dan `SaleItemObserver::created` **sama-sama** mengurangi
stok. Karena pada alur POS `Sale` dibuat lebih dulu (dengan `status='paid'`) lalu item-item
ditambahkan, stok berpotensi **berkurang dua kali**. Perilaku ini memang berjalan di repo ini
dan harus diverifikasi sebelum dipakai produksi. Lihat §11 Temuan.

Status lain:
- `Sale` di-update dari `paid` → `paid` (tidak ada efek, dicek `wasChanged`).
- `Sale` di-update ke `cancelled` dari `paid` → `restoreStock()` (stok kembali + StockMovement `in` dengan referensi `... CANCEL`).
- `SaleItem` dihapus saat sale berstatus `paid` → stok dikembalikan.

### 5.2 Pembelian (Purchase)

```
Purchase::update(status='received')
              │
              └─ PurchaseObserver::updated → addStock()  (stok masuk + StockMovement 'in')
                   └─ tiap PurchaseItem dibuat saat status='received'
                          └─ PurchaseItemObserver::created → stok masuk + StockMovement 'in'
```

- `received` → bukan `received` (mis. dibatalkan) → `deductStock()` (stok keluar, tanpa StockMovement).
- Movement dicatat dengan `reference` = nomor invoice purchase.

### 5.3 Stok Ter-reserve

`stocks.reserved_qty` menyimpan stok yang sudah dialokasikan. Aksesori `Stock::available`
menghitung `quantity - reserved_qty`. Saat ini `reserved_qty` **tidak pernah diisi** oleh flow
yang ada — kolomnya tersedia untuk integrasi order/PO berikutnya.

---

## 6. Navigasi Panel Admin

Panel: `id('admin')`, path `/admin`, brand **"POS & Warehouse"**, primary color Amber,
dark mode aktif, SPA (Livewire) dengan pengecualian URL `/admin/pos`.

### Kelompok navigasi

| Kelompok | Item |
|---|---|
| **POS** | Kasir POS (`/admin/pos`), Transaksi POS, Laporan Harian, Produk |
| **Warehouse** | Gudang, Stok, Mutasi Stok, Pembelian |
| **Master Data** (default collapsed) | Kategori, Supplier, Customer |
| **Settings** (default collapsed) | User |

Customisations di `AdminPanelProvider`:
- Font Inter, `maxContentWidth(Full)`, sidebar collapsible (14rem → 4rem).
- Shortcut global search: `Cmd+K` (macOS) / `Ctrl+K` (lainnya).
- CSS kustomFilament dimuat lewat `renderHook(HEAD_END)` → `@vite('resources/css/filament/admin/theme.css')`.
- `AUTH_LOGIN_FORM_AFTER` → footer "POS & Warehouse v1.0".
- Hook JS `__salesChartFit` yang menyesuaikan dense Chart.js (sumbu y1 disembunyikan di < 480px, tick x dibatasi).

---

## 7. Halaman & Resource Detail

### 7.1 Kasir POS (`app/Filament/Pages/Pos.php`, view `filament/pages/pos.blade.php`)

Halaman Filament custom (bukan Resource). Alur:

1. **Mount** — gudang default = gudang `is_active` pertama; customer default = `CUST-WALKIN`.
2. **Pencarian produk** (`updatedSearch`) — minimal 2 karakter:
   - Exact match `barcode` atau `sku` → langsung masuk keranjang, field dibersihkan (mode scan barcode).
   - Selain itu → fuzzy search `name`/`sku`, max 8 hasil.
3. **Tambah ke keranjang** (`addToCart`) — cek stok gudang aktif; kalau `stock <= qty di cart`, tampilkan
   notifikasi "Stok tidak cukup" dan batalkan. Diskon per item default 0.
4. **Ubah qty** (`updateQty`) — qty < 1 menghapus item; qty > stok ditolak.
5. **Diskon per item** (`updateDiscount`) — clamp `>= 0`, subtotal dihitung ulang.
6. **Total** — `subtotal = Σ subtotal item`; `total = max(0, subtotal - diskon_header + pajak)`;
   `change = max(0, paid_amount - total)`.
7. **Bayar** (`pay`) — validasi: keranjang tidak kosong, gudang dipilih, `paid_amount >= total`.
   Nomor invoice = `POS-{Ymd}-{6 karakter acak}`. Membuat `Sale` (status `paid`) lalu `SaleItem`[]
   satu per satu, lalu me-reset keranjang (gudang/customer dipertahankan) dan dispatch event
   Livewire `pos-paid`.

> Route `/admin/pos` dikecualikan dari SPA (`spaUrlExceptions`) karena keranjang Livewire di halaman
> ini butuh navigasi penuh yang andal.

### 7.2 Transaksi POS (`SaleResource`)

- Table: invoice (copyable), gudang, customer, total, diskon, metode bayar (badge), status (badge),
  tanggal. Sort default `sold_at desc`.
- Filter: status, metode pembayaran, "Hari ini".
- Aksi baris: View, Edit, **Retur** (`status` → `cancelled`, hanya untuk sale `paid`), Cetak (stub notifikasi).
- Aksi toolbar: Delete bulk, **Export CSV** → ditulis ke `storage/app/sales_export_{timestamp}.csv`.
- Aksi header: **"Hari Ini"** → notifikasi ringkasan `{n} trx, Rp {total}`.
- Navigation badge: jumlah transaksi `paid` hari ini (hijau).
- Form: section Transaksi (invoice, gudang, customer, barcode, tanggal, status) + section Pembayaran
  (subtotal read-only, diskon, pajak, total, metode, bayar, kembali read-only) + repeater item.
  Subtotal item dihitung otomatis saat simpan via `mutateRelationshipDataBeforeCreateUsing`.

### 7.3 Laporan Harian (`app/Filament/Pages/LaporanHarian.php`, view `filament/pages/laporan-harian.blade.php`)

- Filter tanggal (DatePicker, default hari ini).
- Menghitung dari sale `paid` pada tanggal tersebut: total transaksi, pendapatan, total diskon,
  total pajak, total item terjual, rekap per metode pembayaran, jumlah PO `draft`, dan jumlah
  produk di bawah `stock_alert`.
- Tombol **Export CSV** → `laporan-harian-{YYYY-MM-DD}.csv`.

### 7.4 Resource lain

| Resource | Group | Catatan |
|---|---|---|
| `ProductResource` | POS | SKU/barcode, harga beli/jual, `stock_alert` |
| `WarehouseResource` | Warehouse | Kode, nama, alamat, telepon, `is_active` |
| `StockResource` | Warehouse | Stok per gudang, `quantity` & `reserved_qty` |
| `StockMovementResource` | Warehouse | Jejak audit; tipe `in/out/transfer/adjustment`; filter tipe & gudang |
| `PurchaseResource` | Warehouse | PO ke supplier; status `draft/ordered/received/cancelled` |
| `CategoryResource` | Master Data | Nama + slug |
| `SupplierResource` | Master Data | Kode, kontak |
| `CustomerResource` | Master Data | Kode, tipe `retail/member/wholesale` |
| `UserResource` | Settings | Manajemen user admin |

### 7.5 Widget Dashboard (`app/Filament/Widgets/`)

| Widget | Isi |
|---|---|
| `DashboardHero` | Hero banner (view `filament/widgets/dashboard-hero.blade.php`) |
| `KpiOverview` | 4 stat: revenue hari ini + tren %, profit & margin bulan berjalan, avg ticket, jumlah produk aktif, low stock, PO draft. Query harian 7 hari digabung dalam satu `selectRaw` + `groupBy(DATE(sold_at))` |
| `SalesChart` | Chart.js penjualan (bar + line), view `filament/widgets/sales-chart.blade.php` |
| `StockChart` | Chart.js komposisi stok |
| `LowStockTable` | Produk di bawah `stock_alert` |
| `RecentSalesTable` | 5 transaksi terakhir |
| `RecentPurchasesTable` | Pembelian terakhir |
| `TopProductsTable` | Produk terlaris |

### 7.6 Login (`app/Filament/Pages/Auth/Login.php`)

Login Filament dengan heading custom (ikon amber + teks "Masuk") dan subheading
"Sistem Manajemen Toko & Gudang".

---

## 8. Front-end

Vite build dengan 3 entry point (`vite.config.js`):

| Entry | Kegunaan |
|---|---|
| `resources/css/app.css` | CSS aplikasi |
| `resources/js/app.js` | JS aplikasi |
| `resources/css/filament/admin/theme.css` | Tema kustom Filament, dimuat via `renderHook` |

Tailwind CSS 4 via plugin `@tailwindcss/vite`. Build produksi menghasilkan bundel di
`public/build/` (manifest.json + assets ter-hash). Cache Vite development mengabaikan
`storage/framework/views`.

---

## 9. Data Awal (Seeder)

`DatabaseSeeder` idempotent (`firstOrCreate` semua entitas):

- **User** — `test@example.com` / `password` (admin `admin@example.com` dibuat terpisah).
- **Gudang** — `WH-001` Gudang Pusat (Jakarta), `WH-002` Gudang Cabang Surabaya.
- **Kategori** — Makanan, Minuman, Elektronik, ATK.
- **Supplier** — `SUP-001` PT Sumber Makmur, `SUP-002` CV Berkah Jaya.
- **Customer** — `CUST-001` Toko Sejahtera (wholesale), `CUST-WALKIN` Walk-in Customer (retail),
  `CUST-002` Budi Santoso (member).
- **Produk** — 5 SKU (SKU-001..005) dengan barcode `899000000001`..`899000000005`; stok acak
  50–150 pcs di **setiap** gudang.

---

## 10. Alur Utama End-to-End

### A. Alur Penjualan (POS)

```
Kasir scan barcode / cari produk
   → addToCart()  [cek stok gudang]
   → ubah qty / diskon
   → set gudang, customer, metode bayar, nominal bayar
   → pay()
       ├─ validasi (keranjang, gudang, pembayaran cukup)
       ├─ Sale::create(status='paid', invoice_no=POS-YYYYMMDD-XXXXXX)
       │     └─ SaleObserver::created → deductStock() → stocks.quantity-- , stock_movements('out')
       └─ tiap SaleItem::create
             └─ SaleItemObserver::created → deductStock() → stocks.quantity-- , stock_movements('out')
   → notifikasi sukses + reset keranjang + event 'pos-paid'
```

### B. Alur Pembelian

```
PurchaseResource → buat PO (status='draft')
   → isi item (produk, qty, harga)
   → ubah status jadi 'ordered'
   → ubah status jadi 'received'
       └─ PurchaseObserver::updated → addStock()
            └─ stocks.quantity++ , stock_movements('in', ref=invoice_no)
```

### C. Alur Retur

```
SaleResource → tombol Retur (hanya sale berstatus 'paid')
   → Sale::update(status='cancelled')
       └─ SaleObserver::updated → restoreStock()
            └─ stocks.quantity++ , stock_movements('in', ref="{invoice} CANCEL")
```

### D. Alur Laporan

```
Laporan Harian → pilih tanggal → getData() agregat sale paid
   → Export CSV → storage/app/laporan-harian-{date}.csv
```

---

## 11. Temuan & Hal yang Perlu Diketahui

Beberapa hal di repo ini perlu diketahui sebelum sistem dipakai produksi:

1. **Stok berkurang dua kali saat POS bayar.** `SaleObserver::created` dan `SaleItemObserver::created`
   sama-sama memanggil deduct stock. Karena `Sale` dibuat dengan `status='paid'` sebelum item
   disimpan, item Observer masih melihat `status='paid'` dan juga mengurangi stok.
   **Rekomendasi:** salah satu dari dua Observer (atau salah satu dari `created`/`updated`) saja
   yang boleh mengurangi stok.
2. **Pembelian dengan `status='received'` bisa menambah stok dua kali.** `PurchaseObserver::updated`
   (saat transisi ke `received`) dan `PurchaseItemObserver::created` (jika item dibuat setelah
   status sudah `received`) sama-sama menambah stok.
3. **Race condition stok.** `increment`/`decrement` di observer dibaca-tulis tanpa row lock.
   Transaksi POS bersamaan pada produk yang sama berpotensi hilang update. Solusi: pembungkus
   `DB::transaction()` + `lockForUpdate()`.
4. **Tiada validasi `subtotal`/`total` di sisi server untuk sale yang dibuat lewat Resource.**
   Field `total` bisa diisi manual berbeda dari penjumlahan item. Hanya flow POS yang menghitung
   otomatis.
5. **`created_by` memakai fallback `1`** saat tidak ada user terautentikasi (`Auth::id() ?? 1`),
   yang bisa menunjuk user yang tidak ada.
6. **`reserved_qty` belum dipakai.** Kolom tersedia tetapi tidak pernah diisi flow mana pun.
7. **StockMovement `from_warehouse_id` / `to_warehouse_id` belum dipakai** — tipe `transfer` di
   UI ada, tapi tidak ada logic transfer antar-gudang yang wajib meng-update stok.
8. **Backup `.bak-2026-10-22`** ada di root (`composer.lock`, `package-lock.json`, `composer.json`,
   `package.json`) — hasil dari proses upgrade dependency 22 Oktober 2026. Aman dihapus setelah
   yakin tidak dibutuhkan.

---

## 12. Panduan Pengembangan

```bash
# Dependency
docker exec -u it6 filament-app-app composer update
npm update

# Asset
npm run build          # produksi
npm run dev            # dev server (butuh container node aktif)

# Laravel
docker exec -u it6 filament-app-app php artisan migrate
docker exec -u it6 filament-app-app php artisan db:seed
docker exec -u it6 filament-app-app php artisan filament:upgrade
docker exec -u it6 filament-app-app php artisan about

# Test
docker exec -u it6 filament-app-app php artisan test
```

### Composer scripts (`composer.json`)

| Script | Isi |
|---|---|
| `setup` | `composer install` → copy `.env` → `key:generate` → `migrate --force` → `npm install` → `npm run build` |
| `dev` | `concurrently`: `artisan serve`, `queue:listen`, `pail`, `npm run dev` |
| `test` | `config:clear` + `artisan test` |
| `post-autoload-dump` | `package:discover` + `filament:upgrade` |

### Test yang ada

| Test | Cakupan |
|---|---|
| `Tests\Unit\ExampleTest` | smoke test basic |
| `Tests\Feature\ExampleTest` | respons HTTP sukses |
| `Tests\Feature\FilamentSmokeTest` | halaman admin render untuk user terautentikasi, halaman login guest render dengan branding, user terautentikasi di-redirect dari login |

> Cakupan test masih minimal — **belum ada test untuk flow stok** (observer, POS pay, retur).
> Ini titik prioritas berikutnya given temuan di §11.

---

## 13. Status Upgrade Dependency (22 Oktober 2026)

Backup: `composer.lock.bak-2026-10-22`, `package-lock.json.bak-2026-10-22`,
`composer.json.bak-2026-10-22`, `package.json.bak-2026-10-22`.

### Composer — 5 paket transitive

| Paket | Dari | Ke |
|---|---|---|
| livewire/livewire | 4.4.7 | 4.4.8 |
| nette/schema | 1.3.7 | 1.4.0 |
| nette/php-generator | 4.2.2 | 4.2.3 |
| sebastian/git-state | 1.0.0 | 1.1.0 |
| iconify/json | 2.2.545 | 2.2.546 |

Semua dependency langsung sudah versi terbaru (Laravel 13.38.0, Filament 5.x).

### npm — 5 paket

`rolldown` 1.2.14 → 1.2.15, `enhanced-resolve` 5.25.1 → 5.26.0, `@oxc-project/types` 0.154.0 → 0.155.0,
plus binary binding `@rolldown/binding-*` 1.2.14 → 1.2.15. Platform binary `esbuild` 0.28.2 dihapus
karena Vite 8 memakai rolldown.

### Tertahan constraint

`chillerlan/php-qrcode` (5.0.5 → 6.0.1) dan `openspout/openspout` (4.32.0 → 5.12.2) punya versi
mayor baru, tapi terikat constraint Filament sehingga tidak bisa naik tanpa upgrade mayor Filament.

### Hasil verifikasi

| Cek | Hasil |
|---|---|
| `composer validate` | valid |
| `composer audit` | 0 advisory |
| `npm audit` | 0 vulnerability |
| `composer update` | sukses, 5 updates |
| `package:discover` + `filament:upgrade` | sukses |
| `npm run build` | sukses (60 modules) |
| `php artisan test` | 5 passed, 30 assertions |
| HTTP check via nginx | 200 |
