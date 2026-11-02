# Arsitektur dan Alur POS & Warehouse

Dokumen ini menjelaskan struktur aplikasi serta alur penjualan, pembelian, dan inventori yang tersedia di repository.

## Ringkasan

POS & Warehouse adalah aplikasi web berbasis Laravel 13, Filament 5, dan Livewire 4. Panel admin berada di `/admin`; halaman kasir memiliki UI khusus untuk katalog produk, keranjang, pembayaran, dan struk.

Fitur utama:

- Kasir: pencarian nama/SKU/barcode, keranjang, diskon, pajak, pembayaran, dan struk.
- Inventori multi-gudang: saldo stok, transfer, stok opname, serta riwayat mutasi.
- Pembelian supplier dengan status draft, ordered, received, dan cancelled.
- Data master produk, kategori, pelanggan, supplier, gudang, dan pengguna.
- Dashboard, laporan harian, dan ekspor CSV.

## Lapisan Aplikasi

| Lapisan | Lokasi | Tanggung jawab |
|---|---|---|
| UI / panel | `app/Filament`, `resources/views/filament` | Halaman kasir, formulir master, tabel, filter, aksi, dan notifikasi |
| Input checkout | `app/Data` | DTO untuk membawa input checkout ke layanan |
| Service | `app/Services` | Validasi aturan bisnis dan transaksi penjualan, stok, serta pembelian |
| Repository contract | `app/Contracts` | Antarmuka akses data domain |
| Repository Eloquent | `app/Repositories` | Query stok dan transaksi melalui Eloquent |
| Model | `app/Models` | Relasi data dan representasi data |
| Observer | `app/Observers` | Efek transisi status ke saldo stok dan ledger mutasi |

Alur inti dijalankan dari halaman Filament ke service. Service memvalidasi input dan membungkus perubahan terkait uang/stok dalam transaksi database. Observer mencatat perubahan stok pada transisi status penjualan dan pembelian.

## Model Data Inti

| Data | Relasi / keterangan |
|---|---|
| `products` | SKU, barcode, harga beli/jual, kategori, status aktif, dan batas peringatan stok |
| `warehouses` | Gudang yang memiliki saldo, pembelian, dan penjualan |
| `stocks` | Saldo per pasangan produk-gudang, termasuk `quantity` dan `reserved_qty` |
| `stock_movements` | Ledger mutasi masuk/keluar, transfer, penyesuaian, referensi, catatan, dan pembuat |
| `sales` / `sale_items` | Invoice, kasir, pelanggan, gudang, pembayaran, total, serta rincian barang |
| `purchases` / `purchase_items` | PO supplier, gudang penerimaan, status, nilai, dan rincian barang |
| `customers`, `suppliers`, `categories`, `users` | Data pendukung operasional |

Saldo `stocks` menjadi sumber jumlah stok terkini. `stock_movements` menyimpan jejak audit; daftar mutasi tidak menyediakan pembuatan atau pengeditan ledger secara manual.

## Alur Penjualan

### Checkout

1. Kasir memilih gudang dan pelanggan, lalu mencari produk lewat nama, SKU, atau barcode.
2. Keranjang menerima jumlah dan diskon per item; diskon transaksi, pajak, metode, dan nominal bayar dilengkapi sebelum checkout.
3. `CheckoutSale` mengambil ulang harga aktif dari database. Nilai harga/subtotal yang dikirim browser tidak dipercaya.
4. Service memvalidasi gudang, pelanggan, item, nominal, dan pembayaran, lalu menghitung uang dalam satuan sen.
5. Dalam satu transaksi database, service membuat sale berstatus `draft`, membuat item, lalu menandai sale `paid`.
6. `SaleObserver` mengunci saldo, memastikan stok tersedia, mengurangi kuantitas, dan menulis mutasi `out`. Jika langkah stok gagal, checkout dibatalkan seluruhnya.

Metode pembayaran yang tercatat adalah cash, transfer, QRIS, debit, dan credit. Aplikasi belum terhubung ke payment gateway.

### Pembatalan / retur penuh

`CancelSale` mengunci baris transaksi dan hanya menerima sale berstatus `paid`. Perubahan status menjadi `cancelled` memicu observer untuk mengembalikan semua kuantitas item ke stok dan mencatat mutasi `in`. Fitur ini merupakan retur penuh; pengembalian dana diproses terpisah dan tidak dicatat di aplikasi.

### Struk

Daftar transaksi menyediakan tautan ke halaman struk untuk sale lunas. Kasir dapat membuka struk setelah checkout dan mencetaknya lewat dialog browser. Integrasi langsung dengan printer thermal atau ekspor PDF belum tersedia.

## Alur Pembelian

1. PO dibuat dengan status `draft`; item, qty, dan harga beli diisi.
2. PO dapat diedit ketika masih draft.
3. Aksi **Tandai dipesan** mengubah status menjadi `ordered` dan mengunci perubahan item.
4. Setelah barang fisik diterima, aksi **Terima barang** mengubah status ke `received`.
5. Transisi ke `received` dilakukan melalui `UpdatePurchaseStatus` dalam transaksi database. `PurchaseObserver` menambahkan kuantitas tiap item ke stok dan menulis mutasi `in`.
6. PO berstatus draft atau ordered dapat dibatalkan tanpa mengubah stok. PO yang sudah diterima tidak bisa dibatalkan melalui alur ini.

Status dipindahkan melalui aksi layanan, bukan melalui select bebas di formulir, agar efek stok hanya terjadi di transisi yang benar.

## Alur Inventori

### Transfer antar-gudang

`TransferStock` memvalidasi produk dan dua gudang aktif, mengunci saldo sumber dan tujuan dengan urutan ID konsisten, memastikan stok sumber tersedia setelah dikurangi reservasi, lalu mengurangi sumber dan menambah tujuan secara atomik. Satu baris mutasi `transfer` menyimpan gudang asal/tujuan, jumlah, referensi, catatan, dan pengguna.

### Stok opname

`AdjustStock` menerima jumlah fisik hasil hitung dan alasan wajib. Jumlah fisik tidak boleh negatif atau di bawah kuantitas yang sudah dicadangkan. Service menghitung selisih dari saldo sistem, memperbarui stok, dan menulis mutasi `adjustment` bertanda positif atau negatif. Penyesuaian tanpa selisih ditolak.

### Stok tersedia

Nilai tersedia dihitung dari `quantity - reserved_qty`. Belum ada modul order yang membuat atau melepas reservasi; kolom reservasi tersedia untuk pengembangan alur order.

## Panel dan Laporan

Panel menyediakan menu POS dan Warehouse, filter daftar transaksi, badge status, ringkasan dashboard, grafik penjualan, produk terlaris, peringatan stok rendah, laporan harian, dan ekspor CSV. Halaman kasir menggunakan layout responsif dan shortcut:

- `F2`: kosongkan keranjang.
- `F9`: proses pembayaran.

## Batasan Fitur Saat Ini

- Retur hanya mendukung pembatalan penuh; retur sebagian belum tersedia.
- Pengembalian dana, rekonsiliasi pembayaran, dan payment gateway belum terintegrasi.
- Reservasi belum dikelola oleh alur order.
- Cetak struk menggunakan browser; printer thermal dan PDF belum terintegrasi.
- Akun demo/seeder hanya untuk development. Ganti kredensial default dan tinjau konfigurasi sebelum production.

## Struktur Direktori

```text
app/
├── Contracts/      # Kontrak repository
├── Data/           # DTO checkout
├── Filament/       # UI panel, halaman, resource, widget
├── Models/         # Model dan relasi
├── Observers/      # Efek perubahan status
├── Repositories/   # Akses data Eloquent
├── Services/       # Aturan domain dan transaksi
└── Providers/      # Binding dan registrasi observer
database/
├── migrations/     # Skema
└── seeders/        # Data contoh
resources/
├── css/            # Tema dan layout
└── views/          # Halaman Blade
```

## Perintah Pengembangan

Gunakan helper Docker yang tersedia di root project:

```bash
./docker.sh up
./docker.sh artisan migrate
./docker.sh artisan db:seed
./docker.sh npm run build
./docker.sh artisan test
```

Jangan menjalankan perintah `fresh` pada database berisi data yang perlu dipertahankan.
