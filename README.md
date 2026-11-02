# RuangKasir POS

Sistem Point of Sale berbasis **Next.js App Router, TypeScript, Tailwind CSS 4, dan MariaDB**. UI dibuat ringkas untuk layar kasir maupun laptop, dengan autentikasi email/password dan peran administrator/kasir.

![Peta fitur RuangKasir POS](docs/pos-feature-map.svg)

## Fitur

| Area | Fitur |
| --- | --- |
| Akun | Daftar, login, logout, sesi cookie HTTP-only, password bcrypt, peran admin dan kasir |
| Kasir | Cari/scan barcode, keranjang, pelanggan, diskon, tunai/transfer/QRIS/piutang, struk cetak |
| Penjualan | Daftar transaksi, pelunasan piutang, pembatalan dengan pengembalian stok, riwayat pembayaran |
| Produk | SKU, barcode, kategori, harga modal/jual, satuan, peringatan stok, status aktif |
| Data utama | Kategori, pelanggan retail/grosir/member, pemasok, dan multi-gudang |
| Persediaan | Saldo per gudang, stok opname, transfer antargudang, buku mutasi |
| Pembelian | Draft multi-item, status dipesan, penerimaan barang, penambahan saldo dan mutasi stok |
| Laporan | Omzet, piutang, transaksi, pembatalan, tren harian, produk terlaris, ekspor CSV |
| Keamanan | Akses API wajib login, halaman pengguna hanya untuk admin, kueri terparameterisasi |

## Teknologi dan struktur

- **UI:** Next.js App Router, React, TypeScript, Tailwind CSS 4, Lucide.
- **Backend:** route handlers Next.js; validasi dan aturan bisnis pada `src/services`; akses SQL pada `src/repositories`.
- **Database:** MariaDB lewat `mysql2`. Skema POS lama dipertahankan; inisialisasi menambah kolom `users.role`, status piutang, dan tabel pembayaran secara idempoten.
- **Akun lama:** password bcrypt dari aplikasi Laravel dapat dipakai kembali selama database yang sama digunakan.

```text
src/
├── app/                 # halaman Next.js dan route handlers API
├── components/          # form autentikasi, shell, kasir, tabel, laporan
├── lib/                 # koneksi database, skema, sesi, respons API
├── repositories/        # kueri dan penyimpanan data
└── services/            # validasi dan aturan bisnis
```

## Jalankan lokal

Persyaratan: Node.js 20.9 atau lebih baru, npm, dan MariaDB.

```bash
cp .env.example .env
# Isi kredensial MariaDB, SESSION_SECRET, dan bootstrap admin di .env
npm install
npm run dev
```

Buka [http://localhost:3000](http://localhost:3000), kemudian daftar dengan email yang sama dengan `BOOTSTRAP_ADMIN_EMAIL` dan kode `BOOTSTRAP_ADMIN_TOKEN` untuk membuat administrator pertama. Pendaftaran lain menjadi kasir. Admin dapat mengatur peran lewat menu **Pengguna**.

Database harus bisa diakses melalui `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`. Skema dibuat saat request server pertama. Untuk DB POS lama, arahkan variabel tersebut ke database yang sama agar produk, stok, pelanggan, pemasok, pembelian, penjualan, dan akun lama tetap tersedia.

## Jalankan dengan Docker

```bash
cp .env.example .env
# Atur DB_PASSWORD, DB_ROOT_PASSWORD, SESSION_SECRET, dan kode admin unik
docker compose up --build -d
```

Aplikasi tersedia di `http://localhost:${APP_PORT:-3000}`. Volume MariaDB bernama `mariadb_data` menyimpan data antar-restart. Untuk memakai database lama, atur `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` ke database tersebut dan pertahankan volume/host database lama sebelum menjalankan aplikasi.

## Menu aplikasi

`Ringkasan` · `Kasir` · `Penjualan` · `Pembelian` · `Inventori` · `Produk` · `Kategori` · `Pelanggan` · `Pemasok` · `Gudang` · `Laporan` · `Pengguna (admin)`.

## API utama

| Endpoint | Aksi |
| --- | --- |
| `/api/auth/register`, `/api/auth/login`, `/api/auth/logout` | Autentikasi |
| `/api/products`, `/api/categories`, `/api/customers`, `/api/suppliers`, `/api/warehouses`, `/api/users` | Daftar, tambah, ubah data |
| `/api/pos`, `/api/sales` | Data kasir dan checkout transaksi |
| `/api/sales/:id` | Struk, pelunasan piutang, pembatalan transaksi |
| `/api/purchases`, `/api/purchases/:id` | Buat pembelian dan transisi status |
| `/api/stock`, `/api/stock-movements` | Saldo, opname, transfer, mutasi |
| `/api/dashboard`, `/api/reports`, `/api/health` | Ringkasan, laporan, dan pemeriksaan layanan |

## Catatan operasional

- Tetapkan `SESSION_SECRET` minimal 32 karakter dan `BOOTSTRAP_ADMIN_TOKEN` yang acak; jangan commit file `.env`.
- Pembayaran kredit boleh dibayar sebagian. Stok berkurang saat transaksi selesai; pembatalan transaksi aktif mengembalikan kuantitas.
- Pembelian hanya menambah saldo ketika status berubah menjadi **Diterima**. Pembelian yang sudah diterima tidak dapat dibatalkan.
- Sistem tidak menghapus master data dari UI; gunakan status nonaktif agar histori transaksi tetap dapat ditelusuri.
- Pajak checkout saat ini bernilai 0 secara default. Tambahkan aturan pajak toko sebelum mengaktifkannya untuk produksi.

Detail alur transaksi ada di [PROJECT_FLOW.md](PROJECT_FLOW.md), dan panduan konfigurasi ada di [INSTALLATION.md](INSTALLATION.md).
