# Arsitektur & Catatan Teknis

Dokumen ini untuk developer: gambaran arsitektur, teknologi, struktur proyek, skema database, dan keputusan teknis penting.

## Daftar Isi

- [Gambaran Arsitektur](#gambaran-arsitektur)
- [Teknologi](#teknologi)
- [Struktur Proyek](#struktur-proyek)
- [Skema Database](#skema-database)
- [Daftar Migrasi](#daftar-migrasi)
- [Catatan Teknis](#catatan-teknis)

## Gambaran Arsitektur

![Arsitektur POS](architecture.svg)

Alur ringkas:

1. Browser memuat halaman Blade + Tailwind CSS + Alpine.js melalui nginx (`:8081`).
2. nginx meneruskan permintaan PHP ke `app` (PHP-FPM 8.4) via FastCGI.
3. Middleware auth & role memeriksa sesi dan hak akses (admin/kasir).
4. Form Request memvalidasi & merapikan input; controller tipis memanggil service (`app/Services`) yang memproses aturan bisnis dan berkomunikasi dengan PostgreSQL 17.
5. Kasir memakai transaksi database + row lock untuk menjaga stok tetap konsisten.
6. Perubahan tiket dapur disiarkan lewat event broadcast ke service `reverb` (Laravel Reverb, WebSocket `:8082`); browser (layar dapur & halaman pesan QR) mendengarkan lewat Laravel Echo, dengan polling sebagai cadangan.
7. Cetak thermal: `ThermalPrinter` membuka koneksi TCP langsung dari server ke printer ESC/POS di jaringan lokal (port 9100).
8. Service `scheduler` menjalankan jadwal Laravel (backup harian).

> Diagram `architecture.svg` menggambarkan alur inti (nginx → app → db, scheduler); service `reverb` dan printer thermal adalah tambahan di atasnya.

## Teknologi

| Komponen | Versi / Pilihan |
|---|---|
| Backend | Laravel 13, PHP 8.4-FPM |
| Database | PostgreSQL 17 (produksi/dev), SQLite in-memory (test) |
| Frontend | Blade, Tailwind CSS 4, Alpine.js 3, Vite 8 |
| Real-time | Laravel Reverb 1.x (WebSocket), Laravel Echo 2 + pusher-js |
| Cetak thermal | `mike42/escpos-php` 5 (ESC/POS lewat jaringan) |
| PWA | Web App Manifest + service worker buatan sendiri (`public/sw.js`) |
| Web server | nginx 1.27 alpine |
| Kontainer | Docker Compose (`app`, `scheduler`, `reverb`, `nginx`, `db`) |
| Testing & kualitas | PHPUnit via `php artisan test`, Laravel Pint, Larastan (PHPStan level 5), GitHub Actions |

## Struktur Proyek

```text
pos/
├── .github/workflows/ci.yml      # CI: Pint, Larastan, composer audit, build aset, test
├── app/
│   ├── Console/Commands/{BackupDatabase,RestoreDatabase}.php
│   ├── Events/                   # KitchenTicketsChanged, SelfOrderStatusChanged (broadcast Reverb)
│   ├── Exceptions/ThermalPrinterException.php
│   ├── Http/
│   │   ├── Controllers/          # controller tipis per fitur (Kasir, OpenBill, Purchase, Voucher, ...)
│   │   ├── Requests/<Domain>/    # Form Request per fitur (validasi + normalisasi input)
│   │   │   └── Concerns/MergesCartLines.php
│   │   └── Middleware/{EnsureAdmin,EnsureActive}.php
│   ├── Models/                   # Eloquent model (+ Concerns/HasModifierSnapshot)
│   ├── Observers/KitchenTicketObserver.php   # cetak otomatis tiket dapur ke printer thermal
│   ├── Services/                 # SaleService, ReturnService, DebtService, DrawerService, ExpiryService, StockService, TransferService, KitchenTicketService, ModifierResolver,
│   │                             # OpenBillService, SelfOrderService, SalesReportService,
│   │                             # CashFlowReportService, DatabaseBackup, ThermalPrinter
│   └── Support/{QrCode,Money,RetryOnDuplicate}.php
├── config/pos.php
├── database/{migrations,factories,seeders}/
├── docker/nginx/default.conf
├── docs/                         # dokumentasi, architecture.svg, screenshots/
├── public/
│   ├── manifest.webmanifest      # manifest PWA
│   ├── sw.js                     # service worker
│   ├── offline.html              # halaman saat offline
│   └── icons/                    # ikon PWA (192, 512, maskable, svg)
├── resources/
│   ├── css/app.css
│   ├── js/app.js
│   ├── js/echo.js                # inisialisasi Laravel Echo (hanya bila VITE_REVERB_APP_KEY diisi)
│   ├── js/pages/{kasir,self-order}.js   # komponen Alpine layar kasir & pesan QR
│   └── views/                    # Blade per fitur
├── routes/{web,console,channels}.php   # console.php: jadwal backup; channels.php: otorisasi kanal
├── tests/{Feature,Unit}/
├── phpstan.neon                  # konfigurasi Larastan level 5
├── docker-compose.yml
└── Dockerfile
```

## Skema Database

| Tabel | Kolom penting | Keterangan |
|---|---|---|
| `users` | `name`, `email`, `password`, `role` (`superadmin` / `admin` / `kasir`), `active`, `commission_bps`, `monthly_target` | Akun pengguna aplikasi; `active=false` tidak bisa login |
| `products` | `sku` (unik), `name`, `category`, `price`, `cost`, `stock`, `stock_alert`, `is_active` | Katalog produk; harga dalam rupiah |
| `promotions` | `name`, `kind` (`free_items`/`percent`), `product_id`, `category`, `buy_qty`, `free_qty`, `percent`, `starts_on`, `ends_on`, `start_time`, `end_time`, `is_active` | Promo otomatis |
| `product_units` | `product_id`, `name`, `qty`, `price`, `barcode` | Pak atau dus; `qty` isi per satuan |
| `qris_charges` | `order_id`, `branch_id`, `user_id`, `amount`, `status`, `qr_string`, `transaction_id` | Kode QRIS Midtrans |
| `transactions` | `receipt_no` (unik), `user_id`, `subtotal`, `discount`, `tax_rate`, `tax`, `total`, `cash`, `change`, `payment_method` (`cash`/`qris`/`transfer`/`card`/`mixed`), `order_type` (`dine_in`/`takeaway`/`delivery`), `table_number`, `customer_name`, `order_note`, `exchange_of_transaction_id` (nullable), `status` (`completed`/`voided`), `voided_at`, `void_reason`, `voided_by` | Header transaksi/struk; `discount` = total diskon (diskon item + diskon transaksi); `exchange_of_transaction_id` menautkan transaksi pengganti ke transaksi asal pada tukar barang; kolom `order_*` untuk pesanan restoran |
| `transaction_payments` | `transaction_id`, `method`, `amount` | Rincian pembayaran per metode (satu atau beberapa baris untuk split payment) |
| `transaction_items` | `transaction_id`, `product_id`, `product_name`, `product_category`, `price`, `cost`, `qty`, `subtotal`, `discount`, `note` | Snapshot item saat transaksi (nama, kategori, harga & modal tidak berubah walau produk diedit); `subtotal` bruto, `discount` diskon nominal baris, `note` catatan dapur/pelanggan |
| `open_bills` | `code` (unik, `OB-YYYYMMDD-0001`), `order_type`, `table_number`, `customer_name`, `note`, `source` (`kasir`/`qr`), `skip_kitchen_ticket` (default `false`, `true` untuk hasil pisah pesanan), `user_id` (nullable untuk pesanan QR) | Pesanan berjalan yang belum dibayar |
| `open_bill_items` | `open_bill_id`, `product_id`, `product_name`, `product_category`, `price`, `qty`, `discount`, `note` | Item pesanan terbuka (harga & kategori snapshot saat disimpan) |
| `kitchen_tickets` | `ticket_no` (unik, `KT-YYYYMMDD-0001`), `open_bill_id`, `transaction_id`, `order_type`, `table_number`, `customer_name`, `note`, `status` (`pending`/`cooking`/`ready`/`completed`), `user_id`, `started_at`, `ready_at`, `completed_at` | Tiket dapur dari pesanan terbuka atau penjualan langsung |
| `kitchen_ticket_items` | `kitchen_ticket_id`, `product_id`, `product_name`, `product_category`, `qty`, `note` | Item tiket dapur beserta catatan dapur |
| `dining_tables` | `number` (unik, mis. `5`/`A1`), `public_token` (unik, token QR), `capacity` (nullable), `is_active` | Master meja dine-in; `open_bills.table_number` dan `transactions.table_number` merujuk ke `number` |
| `table_reservations` | `dining_table_id` (nullable), `table_number` (snapshot), `customer_name`, `customer_phone`, `party_size`, `reserved_at`, `note`, `status` (`booked`/`seated`/`done`/`cancelled`), `seated_at`, `user_id` | Reservasi meja dine-in per slot 90 menit; `table_number` mengikuti nomor meja saat reservasi dibuat |
| `categories` | `name` (unik), `is_active` | Master kategori produk; `products.category` merujuk ke `name` |
| `modifier_groups` | `name`, `is_multiple`, `is_required`, `is_active` | Grup varian/tambahan (mis. Ukuran, Topping) |
| `modifiers` | `modifier_group_id`, `name`, `price`, `is_active`, `sort_order` | Opsi dalam grup beserta harga tambahan per unit |
| `modifier_group_product` | `product_id`, `modifier_group_id` | Pivot grup ↔ produk |
| `customers` | `name`, `phone` (unik, nullable), `email`, `note`, `points`, `debt` | Pelanggan/member, saldo poin, dan sisa kasbon |
| `debt_payments` | `customer_id` (nullable), `user_id`, `method`, `amount`, `debt_after`, `note` | Pembayaran kasbon |
| `vouchers` | `code` (unik), `name`, `type` (`nominal`/`percent`), `value`, `min_spend`, `max_discount`, `starts_at`, `ends_at`, `usage_limit`, `used_count`, `is_active` | Voucher promo |
| `suppliers` | `name` (unik), `phone`, `address`, `note`, `payment_terms` (hari), `is_active` | Pemasok barang |
| `purchases` | `code` (unik `PO-…`), `supplier_id`, `user_id`, `status` (`ordered`/`partially_received`/`received`/`cancelled`), `ordered_at`, `due_date`, `not_after`, `received_at`, `received_by`, `total`, `paid_amount`, `note` | Pesanan pembelian & hutang supplier |
| `purchase_items` | `purchase_id`, `product_id`, `product_name`, `qty`, `cost`, `subtotal`, `received_qty`, `returned_qty`, `unit_id`, `unit_name`, `unit_qty`, `expires_at` (nullable) | Barang dalam pembelian; semua jumlah per biji |
| `purchase_receipts`, `purchase_receipt_items` | `code` (`GRN-…`), `purchase_id`, `note`; `purchase_item_id`, `qty`, `expires_at` | Penerimaan barang |
| `purchase_returns`, `purchase_return_items` | `code` (`RTV-…`), `purchase_id`, `reason`, `total`; `purchase_item_id`, `qty`, `cost` | Retur ke supplier |
| `branches` | `name` (unik), `business_type` (`restaurant`/`retail`), `address`, `phone`, `timezone`, `printer_host`, `is_active` | Cabang; kolom kosong mengikuti `settings` |
| `branch_stocks` | `branch_id`, `product_id` (unik bersama), `qty` | Stok di luar cabang pertama |
| `stock_transfers`, `stock_transfer_items` | `from_branch_id`, `to_branch_id`, `user_id`, `status` (`sent`, `received`, `cancelled`), `received_by`, `received_at`, `note`; `product_id`, `product_name`, `qty`, `qty_received` | Kiriman stok antarcabang |
| `stock_transfer_batches` | `stock_transfer_item_id`, `purchase_id`, `expires_at`, `qty` | Tanggal kedaluwarsa barang di jalan |
| `branch_prices` | `branch_id`, `product_id` (unik bersama), `price` | Harga jual khusus satu cabang |
| `product_batches` | `product_id`, `purchase_id` (nullable), `expires_at`, `qty` | Stok per tanggal kedaluwarsa |
| `purchase_payments` | `purchase_id`, `user_id`, `paid_at`, `amount`, `payment_method`, `note` | Pembayaran hutang supplier; nilai negatif berarti uang kembali |
| `activity_logs` | `user_id`, `action`, `subject_type`/`subject_id`, `description`, `properties` (JSON), `ip_address`, `created_at` | Audit log aksi sensitif |
| `transaction_returns` | `transaction_id`, `user_id`, `reason`, `gross_amount`, `discount_share`, `tax_share`, `refund_total`, `cost_total` | Header retur sebagian per transaksi |
| `transaction_return_items` | `transaction_return_id`, `transaction_item_id`, `product_id`, `product_name`, `price`, `cost`, `qty`, `subtotal`, `discount_share` | Rincian barang yang diretur beserta porsi diskon itemnya |
| `settings` | `key` (unik), `value` | Pengaturan toko: nama, alamat, telepon, footer struk, PPN default, aturan poin, printer thermal (`printer_enabled`, `printer_host`, `printer_port`, `printer_paper_width`, `printer_auto_kitchen`) |
| `stock_adjustments` | `product_id`, `user_id`, `qty_before`, `qty_change`, `qty_after`, `reason`, `note` | Riwayat penyesuaian stok |
| `cash_closings` | `date` (unik), `user_id`, `opening_cash`, `cash_sales`, `cash_refunds`, `cash_expenses`, `expected_cash`, `counted_cash`, `difference`, `note` | Hasil tutup kasir per tanggal (termasuk beban tunai) |
| `cashier_shifts` | `user_id`, `opened_at`, `closed_at`, `closed_by`, `opening_cash`, ringkasan kas, `expected_cash`, `counted_cash`, `difference`, `note` | Shift per kasir; ringkasan diisi saat ditutup |
| `cashier_shift_movements` | `cashier_shift_id`, `user_id`, `direction` (`in`/`out`), `amount`, `note` | Uang masuk/keluar laci di luar penjualan |
| `recipe_items` | `product_id`, `ingredient_id` (unik bersama), `qty` | Bahan untuk satu porsi; bahannya produk dengan `is_ingredient` |
| `stock_counts`, `stock_count_items` | `branch_id`, `user_id`, `status`, `note`, `decided_by`, `decided_at`; `product_id`, `expected`, `counted` | Stok opname; satu yang belum selesai per cabang |
| `attendances` | `branch_id`, `user_id`, `clock_in_at`, `clock_out_at` | Absensi; satu yang berjalan per orang |
| `expenses` | `date` (index), `category`, `description`, `amount`, `payment_method`, `note`, `user_id` | Beban operasional toko (listrik, sewa, gaji, bahan, dll.) beserta metode pembayarannya |
| `balance_entries` | `branch_id`, `user_id`, `kind` (`cash`/`asset`/`liability`/`tax_paid`), `name`, `amount`, `date` | Isian manual neraca |
| `product_photos` | `product_id` (unik), `mime`, `data` | Foto produk (base64); `products.image` berisi alamatnya |

Kolom tambahan: `transactions.customer_id`, `points_earned`, `points_redeemed`, `points_discount`, `voucher_id`, `voucher_code`, `voucher_discount`, serta `promotion` dan `unit_qty` pada `transaction_items` (potongan poin & voucher sudah termasuk di `transactions.discount`); kolom JSON `modifiers` pada `transaction_items`, `open_bill_items`, dan `kitchen_ticket_items`.

Kolom lain: `transactions.client_id`, `transaction_returns.points_deducted` dan `points_restored`, `open_bills.customer_id`, serta `qris_charges.open_bill_id`.

## Daftar Migrasi

Selain migrasi pembuatan tabel dasar (`users`, `products`, `transactions`, `transaction_items`), migrasi tambahan:

- `add_role_to_users_table` — menambah kolom `role`, pengguna pertama dianggap admin.
- `add_cost_to_transaction_items_table` — menambah snapshot modal dan mengisi data lama dari harga beli produk.
- `add_users_active_and_transaction_extras` — menambah `users.active`, metode pembayaran, status transaksi, dan kolom pembatalan (`voided_at`, `void_reason`, `voided_by`).
- `add_discount_and_tax_to_transactions_table` — menambah `subtotal`, `discount`, `tax_rate`, `tax`; transaksi lama diisi `subtotal = total`.
- `create_transaction_returns_tables` — membuat tabel `transaction_returns` dan `transaction_return_items`.
- `create_settings_table` — membuat tabel `settings`.
- `create_stock_adjustments_table` — membuat tabel `stock_adjustments`.
- `create_cash_closings_table` — membuat tabel `cash_closings`.
- `create_transaction_payments_table` — membuat tabel `transaction_payments` dan mengisi data lama dari kolom `payment_method`/`cash`.
- `add_discount_to_transaction_items_table` — menambah `transaction_items.discount` dan `transaction_return_items.discount_share` untuk diskon per item.
- `add_exchange_of_to_transactions_table` — menambah `transactions.exchange_of_transaction_id` (self-reference nullable) untuk tautan tukar barang.
- `create_expenses_table` — membuat tabel `expenses` untuk beban operasional.
- `add_payment_method_to_expenses_table` — menambah `expenses.payment_method` (default `cash`).
- `add_cash_expenses_to_cash_closings_table` — menambah `cash_closings.cash_expenses` untuk beban tunai saat tutup kasir.
- `add_product_category_to_transaction_items_table` — menambah snapshot `transaction_items.product_category` dan mengisi data lama dari kategori produk saat ini.
- `add_restaurant_fields_to_transactions_table` — menambah `transactions.order_type` (default `dine_in`), `table_number`, `customer_name`, `order_note`.
- `add_note_to_transaction_items_table` — menambah `transaction_items.note` untuk catatan per item.
- `create_open_bills_tables` — membuat tabel `open_bills` dan `open_bill_items` untuk pesanan terbuka.
- `create_kitchen_tickets_tables` — membuat tabel `kitchen_tickets` dan `kitchen_ticket_items` untuk layar dapur.
- `create_dining_tables_table` — membuat tabel `dining_tables` untuk master meja.
- `add_skip_kitchen_ticket_to_open_bills_table` — menambah `open_bills.skip_kitchen_ticket` agar pesanan hasil pisah tidak membuat tiket dapur baru/duplikat.
- `add_qr_self_order_fields` — menambah `dining_tables.public_token` (unik, diisi token acak untuk meja lama), `open_bills.source` (default `kasir`), serta membuat `open_bills.user_id` dan `kitchen_tickets.user_id` nullable agar pesanan QR tanpa petugas bisa tercatat.
- `create_table_reservations_table` — membuat tabel `table_reservations` untuk reservasi meja (slot 90 menit, status booked/seated/done/cancelled).
- `create_categories_table` — master kategori, sekaligus mengisi dari kategori produk yang sudah ada.
- `create_activity_logs_table` — tabel audit log.
- `create_modifier_groups_table` — tabel `modifier_groups`, `modifiers`, dan pivot `modifier_group_product`.
- `add_modifiers_to_item_tables` — kolom JSON `modifiers` di `transaction_items`, `open_bill_items`, `kitchen_ticket_items`.
- `create_customers_table` & `add_customer_and_points_to_transactions_table` — pelanggan dan kolom poin di transaksi.
- `add_barcode_and_wholesale_to_products_table` — kolom `barcode`, `wholesale_min_qty`, dan `wholesale_price`.
- `create_debt_payments_table` — kasbon: `customers.debt`, `transaction_returns.debt_reduction`, `cash_closings.cash_debt_payments`, dan tabel `debt_payments`.
- `create_cashier_shifts_table` — tabel `cashier_shifts` dan `cashier_shift_movements`.
- `create_product_batches_table` — `purchase_items.expires_at` dan tabel `product_batches`.
- `create_branches_tables` — cabang, `branch_id` di tabel milik cabang (data lama menjadi cabang pertama), stok per cabang, dan kiriman stok.
- `add_transfer_receiving_and_branch_prices` — status dan jumlah diterima di kiriman stok (kiriman lama dianggap diterima), tanggal barang di jalan, dan harga per cabang.
- `add_sale_adjustment_and_credit_limit` — pembulatan di transaksi dan batas kasbon pelanggan.
- `create_recipe_items_table`, `create_stock_counts_table`, `create_attendances_table` — resep, stok opname, dan absensi.
- `create_suppliers_table` & `create_purchases_table` — supplier, pembelian, item pembelian, dan pembayaran hutang.
- `add_uuid_to_dining_tables` — UUID meja untuk halaman QR.
- `add_commission_and_target_to_users` — komisi dan target kasir.
- `create_promotions_table`, `create_product_units_table`, `create_qris_charges_table` — promo, satuan, dan kode QRIS.
- `add_business_type_to_branches` — jenis usaha per cabang; admin pertama menjadi superadmin.
- `add_payment_terms_to_suppliers` — lama tempo supplier.
- `add_receiving_and_vendor_returns` — batas terima, penerimaan, dan retur ke supplier.
- `add_unit_to_open_bill_items` & `add_unit_to_purchase_items` — satuan di open bill dan pembelian.
- `create_vouchers_table` & `add_voucher_to_transactions_table` — voucher promo dan kolom voucher di transaksi.
- `add_return_points_and_open_bill_customer`, `create_product_photos_table`, `add_open_bill_to_qris_charges`, `create_balance_entries_table`, `add_client_id_to_transactions` — poin saat retur, member di pesanan terbuka, foto produk, QRIS dari meja, neraca, dan penjualan offline.

## Catatan Teknis

### Real-time, cetak thermal & PWA

- **Broadcast Reverb**: `KitchenTicketsChanged` disiarkan ke kanal privat `kitchen` (event `.kitchen.changed`) dan, bila tiket milik meja dengan token QR, ikut memicu `SelfOrderStatusChanged` ke kanal publik `self-order.{token}` (event `.status.changed`). Kedua event memakai `ShouldBroadcastNow` + `ShouldDispatchAfterCommit` (dikirim setelah commit, tanpa antrean) dan `ShouldRescue` sehingga server Reverb yang mati tidak menggagalkan request. Otorisasi kanal `kitchen` ada di `routes/channels.php` (hanya pengguna aktif) lewat `/broadcasting/auth`.
- **Echo opsional**: `resources/js/echo.js` hanya membuat `window.Echo` bila `VITE_REVERB_APP_KEY` terisi; tanpa itu `window.Echo = null` dan halaman tetap polling. `window.echoConnected()` dipakai untuk memperlambat polling (30 detik) saat WebSocket tersambung.
- **ThermalPrinter**: `App\Services\ThermalPrinter` (`printReceipt`, `printKitchenTicket`) membaca pengaturan dari `Setting` (`printer_enabled`, `printer_host`, `printer_port` default 9100, `printer_paper_width` 58/80 → 32/48 karakter per baris), membuka `NetworkPrintConnector`, menulis isi, memotong kertas, lalu menutup koneksi. Semua kegagalan dibungkus `ThermalPrinterException` (dibalas 422 / pesan error). Konektor bisa diganti lewat konstruktor (closure) untuk pengujian.
- **Cetak otomatis tiket dapur**: `KitchenTicketObserver::created()` menjadwalkan pencetakan dengan `dispatch(...)->afterResponse()` (agar item tiket sudah tersimpan dan respons kasir tidak tertunda); error printer hanya dicatat, tidak menggagalkan penjualan.
- **Service worker**: precache `offline.html` + ikon; **cache-first** untuk `/build/assets/*` (nama ber-hash) dan `/icons/*`; **network-first** untuk navigasi halaman dengan fallback `offline.html`. Hanya `/kasir` yang disimpan (oleh `resources/js/offline-sales.js`) dan dihapus di halaman login. Cache lama dibersihkan saat versi `sw.js` berubah.
- **Penjualan offline**: `kasir.js` memberi tiap penjualan `client_id`. Bila server tidak menjawab, penjualan masuk antrean `localStorage` per pengguna dan cabang, lalu dikirim ulang ke `POST /kasir`. Kolom unik `transactions.client_id` membuat kiriman ulang mengembalikan transaksi yang sama; `sold_at` menjadi `created_at` dan menentukan promo; `expected_total` menolak penjualan yang totalnya sudah berbeda.
- **QRIS dari meja**: `SelfOrderPaymentService` menghitung nominal dengan mencoba penjualannya lalu membatalkannya, dan mengubah pesanan menjadi transaksi begitu kodenya lunas (lewat polling halaman atau notifikasi Midtrans).

### Transaksi, stok & laporan

- **Keamanan stok**: `KasirController` mengunci baris produk dengan `lockForUpdate()` di dalam `DB::transaction`, menggabungkan item duplikat, lalu memvalidasi stok, status aktif, dan kecukupan tunai sebelum menyimpan.
- **Nomor struk**: urutan dihitung dari nomor terbesar hari itu dengan prefix `TRX-YYYYMMDD-`, lalu dicoba ulang hingga 5 kali bila terjadi *unique constraint violation* akibat transaksi bersamaan.
- **Snapshot harga, modal & kategori**: `transaction_items` menyimpan `product_name`, `product_category`, `price`, `cost`, dan `note` saat transaksi, sehingga laporan laba dan laporan per kategori historis tetap akurat meskipun harga/kategori produk berubah. Item lama yang belum punya snapshot memakai kategori produk saat ini lewat fallback `COALESCE`.
- **Pesanan restoran**: `SaleService::create()` menerima daftar baris (`product_id`, `qty`, `discount`, `note`) dan array `order` (`order_type`, `table_number`, `customer_name`, `order_note`). Validasi stok menjumlahkan qty per produk lintas baris sebelum `lockForUpdate`, sehingga produk yang sama dengan catatan berbeda tidak bisa oversell. Baris dengan produk & catatan sama digabung di `KasirController` (diskon dijumlahkan).
- **Pesanan terbuka (open bill)**: disimpan di `open_bills` + `open_bill_items` tanpa menyentuh stok atau laporan; stok baru berkurang saat pesanan dilunasi lewat `POST /kasir` dengan `open_bill_id`. `OpenBillController` mengganti seluruh item saat update, memvalidasi diskon baris, dan memakai kode harian `OB-YYYYMMDD-0001` dengan retry bila bentrok.
- **Reservasi meja**: `TableReservation::hasConflict()` menolak reservasi baru bila ada reservasi aktif (`booked`/`seated`) di meja yang sama dengan `reserved_at` berjarak kurang dari 90 menit (`SLOT_MINUTES`); batas tepat 90 menit dianggap tidak bentrok. Tombol **Dudukkan** mengubah status menjadi `seated` lalu redirect ke `/kasir?table=...&customer=...`; `KasirController` hanya memakai prefill meja bila nomornya ada di master meja aktif. `TableController` menolak ganti nomor/hapus meja yang masih punya reservasi aktif agar snapshot `table_number` tidak basi.
- **Pembatalan pesanan QR oleh pelanggan**: `POST /order/{token}/cancel` hanya menghapus pesanan QR terbaru di meja itu bila tiket dapurnya masih `pending` (tidak ada tiket juga boleh). Tiket yang sudah `cooking`/`ready`/`completed` menolak dengan 422; pesanan terbuka `source=kasir` di meja yang sama tidak disentuh karena query dibatasi `source = qr`.
- **Tiket dapur (KDS)**: `KitchenTicketService` membuat tiket dari pesanan terbuka (`syncForOpenBill`) atau penjualan (`createForTransaction`), dan menautkan tiket pesanan terbuka ke transaksi pelunasan (`linkOpenBillTicket`) sebelum pesanan terbuka dihapus — FK `open_bill_id` bersifat `nullOnDelete` agar tiket tidak ikut terhapus. Sinkronisasi item membandingkan sidik jari `product_id|qty|note`: bila sama, status memasak dipertahankan; bila berbeda, item diganti dan status kembali ke `pending`. Transisi status dibatasi peta `KitchenTicket::TRANSITIONS` (maju satu langkah, boleh mundur satu langkah, `completed` final) dan setiap perubahan mencatat `started_at`/`ready_at`/`completed_at`. Polling memakai sidik jari isi papan (`signature`) sehingga perubahan dalam detik yang sama tetap terdeteksi.
- **Hapus produk aman**: produk yang sudah pernah terjual ditolak saat dihapus dan diarahkan untuk dinonaktifkan; index produk menampilkan tombol hapus nonaktif dengan penjelasan.
- **Laporan**: rentang tanggal dibatasi maksimal 1 tahun; bila tanggal terbalik otomatis ditukar; `DATE(created_at)` kompatibel dengan PostgreSQL dan SQLite.
- **Ekspor CSV**: memakai streaming download + BOM UTF-8 agar karakter Indonesia tampil benar di Excel.
- **Struk**: halaman mandiri tanpa layout aplikasi, CSS cetak 80mm, tombol cetak memakai `window.print()`.
- **Pembatalan atomik**: void mengunci baris transaksi dengan `lockForUpdate()`, menolak pembatalan kedua, mengembalikan stok tiap item, lalu mencatat `voided_at`, `void_reason`, dan `voided_by` dalam satu transaksi database.
- **Akun nonaktif**: `EnsureActive` middleware web memeriksa status pengguna di setiap request; pengguna nonaktif langsung di-logout, dan `Auth::attempt` juga mensyaratkan `active=true`.
- **Pembayaran non-tunai**: hanya `cash` yang memerlukan validasi tunai ≥ total; metode lain disimpan dengan `cash = total` dan `change = 0`.
- **Retur sebagian**: qty retur divalidasi terhadap sisa yang belum diretur, stok produk ditambah dalam transaksi database yang sama, dan diskon/PPN dialokasikan proporsional terhadap nilai barang yang diretur. Diskon item dialokasikan proporsional terhadap qty item yang diretur (porsinya disimpan di `transaction_return_items.discount_share`), sedangkan diskon transaksi dialokasikan proporsional terhadap nilai barang. Retur terakhir yang menghabiskan sisa barang memakai sisa pembagian tepat agar total refund tidak meleset karena pembulatan.
- **Retur vs void**: void ditolak bila transaksi sudah punya retur, dan retur ditolak bila transaksi sudah di-void, sehingga stok tidak pernah dikembalikan dua kali.
- **Penyesuaian stok atomik**: produk dikunci dengan `lockForUpdate()`, stok dihitung ulang di server dari mode (tambah/kurangi/set), lalu `qty_before`, `qty_change`, dan `qty_after` dicatat dalam satu transaksi database.
- **Pengaturan toko** disimpan key-value di tabel `settings` dan dibaca sebagai default di struk, halaman login, sidebar, serta PPN awal kasir.
- **Tutup kasir** hanya menghitung transaksi tunai selesai pada tanggal tersebut dikurangi retur dari transaksi tunai dan beban operasional ber-metode `cash`; transaksi non-tunai, beban non-tunai, dan void tidak memengaruhi uang laci. Tanggal unik di database mencegah closing ganda, termasuk saat dua admin menyimpan bersamaan.
- **Split payment**: setiap pembayaran disimpan di `transaction_payments`; `transaction_payments.amount` adalah jumlah yang diserahkan pelanggan per metode. Penjualan tunai bersih di laporan/closing = total tunai - `transactions.change` (kembalian hanya keluar dari tunai). `payment_method` transaksi bernilai `mixed` bila lebih dari satu metode.
- **Diskon & pajak**: dihitung di server dari `subtotal` item, bukan hanya dari tampilan kasir. `transaction_items.discount` menyimpan diskon nominal per baris; `transactions.discount` menyimpan total diskon (item + transaksi). Pajak dihitung dari subtotal setelah semua diskon: `tax = round((subtotal - discount) * tax_rate / 100)` dan `total = subtotal - discount + tax`. Pajak default dapat diatur lewat `POS_TAX_RATE` di `.env`.
- **Layanan transaksi**: pembuatan penjualan (`SaleService`) dan pencatatan retur (`ReturnService`) dipisah ke `app/Services` agar dipakai bersama oleh kasir, retur, dan tukar barang. `SaleService` mengunci baris produk, menghitung diskon/PPN/pembayaran, dan mencoba ulang nomor struk hingga 5 kali saat bentrok; `ReturnService` mengalokasikan diskon item/transaksi/PPN proporsional dan mengembalikan stok.
- **Tukar barang atomik**: `ExchangeController` mengunci transaksi asal, mencatat retur lewat `ReturnService`, lalu membuat transaksi pengganti lewat `SaleService` di dalam satu `DB::transaction`; transaksi pengganti menyimpan `exchange_of_transaction_id`. Error validasi stok/tunai dari layanan dikonversi menjadi pesan validasi form, dan semua perubahan di-rollback bila salah satu langkah gagal.
- **Impor produk**: `ProductImportService` memeriksa semua baris lebih dulu, lalu menulis semuanya dalam satu transaksi database. Produk dicocokkan lewat SKU, sel kosong mempertahankan isi lama, dan stok produk lama tidak disentuh. `Support\Csv` membaca pemisah koma maupun titik koma.
- **Impor stok massal**: `StockAdjustmentController::import` memvalidasi seluruh baris CSV lebih dulu (header `sku` & `stok`, SKU dikenal, bilangan bulat 0–1.000.000, tanpa duplikat), lalu dalam satu transaksi database mengunci produk (`lockForUpdate`), memperbarui stok, dan mencatat `stock_adjustments` beralasan `import`. Ekspor CSV menyertakan BOM UTF-8 dan bisa dipakai ulang sebagai template.
- **Ekspor CSV laporan**: selain diskon item dan kategori produk, baris ekspor dikurangi qty/diskon/subtotal barang yang diretur (berdasarkan `transaction_return_items` pada periode yang sama); barang yang diretur penuh dilewati.
- **Laporan per kategori & produk terlaris**: `ReportController` mengelompokkan item per snapshot kategori (`product_category`, fallback kategori produk, lalu "Tanpa kategori") dan mengurangi retur pada periode berdasarkan `transaction_return_items`; produk yang seluruhnya diretur hilang dari daftar terlaris. Porsi kategori = omzet kategori / total omzet kategori.
- **Arus kas**: dihitung dari `transaction_payments` (tunai − kembalian; non-tunai), dikurangi `transaction_returns.refund_total` per metode asal (transaksi `cash`/`mixed` → tunai), dan tidak memasukkan transaksi void. Angka tunai bersih selaras dengan perhitungan tutup kasir.
- **Beban operasional**: disimpan di tabel `expenses` dengan `payment_method` (Tunai/QRIS/Transfer/Kartu, default `cash`); totalnya pada rentang tanggal laporan mengurangi laba kotor menjadi `laba bersih = laba kotor - beban` dan mengurangi arus kas menjadi `setelah beban = penerimaan - refund - beban`. Arus kas memisahkan `cash_expenses` dan `non_cash_expenses` (untuk info); hanya beban tunai yang mengurangi kas laci pada tutup kasir. Kolom `date` di-cast `date` (Eloquent menyimpan `Y-m-d 00:00:00` di SQLite), jadi seluruh query filter memakai `whereDate()` agar batas tanggal pertama/terakhir tetap ikut terhitung di SQLite maupun PostgreSQL. Beban tidak dihitung untuk tanggal di luar periode laporan.
- **Form Request & service**: validasi input ada di `app/Http/Requests/<Domain>` (normalisasi di `prepareForValidation`, pembentukan data di method seperti `productData()`), sedangkan aturan bisnis yang bergantung pada state database (stok, hutang, bentrok reservasi) ada di service/controller. Controller berukuran kecil dan hanya mengatur alur request → service → response.
- **Retry nomor dokumen**: `App\Support\RetryOnDuplicate::transaction()` mengulang pembuatan nomor struk/PO/pesanan/tiket hingga 5 kali bila bentrok unique constraint.
- **Format rupiah**: gunakan directive Blade `@rupiah($nilai)` / `@angka($nilai)` atau `App\Support\Money::rupiah()` di PHP.
- **Modifier**: `ModifierResolver` memvalidasi pilihan terhadap grup aktif produk dan menghasilkan snapshot `{id, group, name, price}`; kunci baris keranjang = produk + catatan + ID modifier terurut.
- **Kasbon**: `DebtService` satu-satunya yang mengurangi `customers.debt` (bayar, retur, void) dengan baris pelanggan terkunci; penambahannya terjadi di `SaleService`.
- **Cabang**: middleware `UseBranch` menentukan cabang sebelum model di route dicari, lalu trait `BelongsToBranch` membatasi semua query model milik cabang. Query yang dimulai dari tabel lain dan melakukan join harus menyaring `branch_id` sendiri. Nomor struk/PO/tiket tetap unik di semua cabang (`withoutGlobalScope(BranchScope::class)`).
- **Stok per cabang**: `products.stock` adalah total. `branch_stocks` menyimpan bagian cabang lain, dan cabang pertama memegang sisanya. Ubah stok hanya lewat `StockService`, dengan baris produk terkunci. Barang di jalan tidak termasuk total; `StockService::onTheWay()` menghitungnya untuk harga beli rata-rata.
- **Harga per cabang**: `products.price` adalah harga bersama. `StockService::localize()` menggantinya dengan harga cabang, jadi panggil itu sebelum menghitung atau menampilkan harga jual.
- **Uang laci**: `DrawerService::takings()` dipakai bersama oleh tutup kasir harian (semua kasir, satu tanggal) dan shift (satu kasir, dari buka sampai tutup).
- **Kedaluwarsa**: `ExpiryService::remaining()` membagikan stok sekarang ke `product_batches` mulai dari tanggal terjauh. `settle()` dipanggil sebelum stok bertambah agar stok baru tidak dianggap stok lama.
- **Poin & voucher**: dihitung di `SaleService` dengan urutan diskon item → diskon transaksi → voucher → tukar poin → PPN. Baris pelanggan & voucher dikunci (`lockForUpdate`) agar saldo poin dan kuota aman dari transaksi bersamaan.
- **HPP rata-rata**: saat barang pembelian diterima, `cost` produk = `(stok lama × cost lama + qty × harga beli) / (stok lama + qty)` (stok negatif dianggap 0).
- **Backup**: `DatabaseBackup` mengurutkan tabel induk→anak dari foreign key, menulis JSON terkompresi secara streaming, dan saat restore menghapus data anak→induk lalu menyisipkan ulang dalam satu transaksi, kemudian menyetel ulang sequence PostgreSQL.
- **Pembelian**: `PurchasingService` memegang terima, retur, tutup sisa, dan uang kembali dengan baris pembelian terkunci. Jumlah selalu disimpan per biji; pak/dus hanya cara menampilkan dan mengisi.
- **Promo**: `Promotion::best()` di server menentukan potongan. `promotionFor()` di `kasir.js` menghitung hal yang sama untuk tampilan, jadi ubah keduanya bersamaan.
- **QRIS otomatis**: `QrisService` membuat kode dan memeriksa statusnya ke Midtrans. `SaleService` mengunci kode itu saat transaksi disimpan supaya tidak dipakai dua kali.
- **Demo beban**: `DemoExpenseSeeder` menambah contoh beban beberapa hari terakhir; hanya berjalan bila tabel `expenses` masih kosong.
