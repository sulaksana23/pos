# RuangKasir POS

Point of Sale full-stack berbasis **Next.js App Router, TypeScript, Tailwind CSS 4, dan PostgreSQL**. UI ringkas untuk kasir dan admin; fitur bisnis dijalankan lewat route handler, service, repository, dan transaksi database.

![Peta fitur RuangKasir POS](docs/pos-feature-map.svg)

## Fitur

| Area | Fitur |
| --- | --- |
| Akun | Daftar, login/logout, sesi HTTP-only, password bcrypt, peran admin/kasir |
| Kasir | Cari atau scan SKU/barcode, keranjang, pelanggan, diskon, pajak otomatis, tunai/transfer/QRIS/piutang, struk |
| Penjualan | Riwayat transaksi, pembayaran piutang sebagian/penuh, pembatalan dengan pengembalian stok |
| Produk | SKU, barcode, kategori, harga modal/jual, satuan, batas stok, status aktif |
| Data utama | Kategori, pelanggan retail/grosir/member, pemasok, multi-gudang, pengguna |
| Persediaan | Saldo per gudang, stok opname, transfer gudang, histori mutasi |
| Pembelian | Draft multi-item, status pesanan, penerimaan barang, penambahan stok atomik |
| Laporan | Omzet, piutang, transaksi, tren harian, produk terlaris, ekspor CSV |
| Pengaturan | Identitas toko pada struk, alamat, telepon, catatan struk, dan tarif pajak |
| Keamanan | API privat memerlukan sesi; menu pengguna hanya admin; kueri berparameter |

## Teknologi dan struktur

- **UI:** Next.js App Router, React, TypeScript, Tailwind CSS 4, Lucide.
- **Backend:** Next.js route handlers, aturan bisnis di `src/services`, kueri dan persistensi di `src/repositories`.
- **Database:** PostgreSQL dengan `pg`; skema dibuat idempoten ketika request pertama. Transaksi checkout, pelunasan, pembatalan, penerimaan pembelian, opname, dan transfer memakai transaksi PostgreSQL.
- **Hosting:** Gunakan URL PostgreSQL dari Neon atau penyedia PostgreSQL lain sebagai `DATABASE_URL`.

```text
src/
├── app/                 # halaman Next.js dan API route handlers
├── components/          # UI autentikasi, kasir, navigasi, tabel, laporan
├── lib/                 # koneksi PostgreSQL, skema, sesi, respons API
├── repositories/        # query database
└── services/            # validasi dan aturan bisnis
```

## Jalankan lokal

Persyaratan: Node.js 20.9+, npm, dan PostgreSQL 15+.

```bash
cp .env.example .env
# Atur DATABASE_URL, SESSION_SECRET, dan token admin di .env
npm install
npm run dev
```

Buka [http://localhost:3000](http://localhost:3000). Untuk menjadi admin pertama, daftar memakai `BOOTSTRAP_ADMIN_EMAIL` dan `BOOTSTRAP_ADMIN_TOKEN` yang sudah diatur di `.env`. Pengguna lain mendapat peran kasir.

`DATABASE_URL` harus berupa URI PostgreSQL, contoh `postgresql://pos_user:password@localhost:5432/pos`. Pada Neon, salin connection string dari dashboard dan gunakan URI pooled untuk aplikasi serverless. Simpan secret hanya di `.env` lokal atau environment variables hosting.

## Jalankan dengan Docker

```bash
cp .env.example .env
# Ganti POSTGRES_PASSWORD, SESSION_SECRET, dan BOOTSTRAP_ADMIN_TOKEN
docker compose up --build -d
```

Compose menjalankan Next.js dan PostgreSQL 17. Database internal tersedia untuk aplikasi sebagai service `postgres`; volume `postgres_data` menjaga data tetap ada setelah container restart. Untuk menghentikan aplikasi tanpa menghapus data, jalankan `docker compose down`.

## Menu aplikasi

`Ringkasan` · `Kasir` · `Penjualan` · `Pembelian` · `Inventori` · `Produk` · `Kategori` · `Pelanggan` · `Pemasok` · `Gudang` · `Laporan` · `Pengaturan toko (admin)` · `Pengguna (admin)`.

## API utama

| Endpoint | Aksi |
| --- | --- |
| `/api/auth/register`, `/api/auth/login`, `/api/auth/logout` | Autentikasi |
| `/api/products`, `/api/categories`, `/api/customers`, `/api/suppliers`, `/api/warehouses`, `/api/users` | Baca, tambah, ubah data |
| `/api/pos`, `/api/sales` | Data kasir dan checkout transaksi |
| `/api/sales/:id` | Struk, pelunasan piutang, pembatalan |
| `/api/purchases`, `/api/purchases/:id` | Buat pembelian dan ubah status |
| `/api/stock`, `/api/stock-movements` | Saldo, opname, transfer, mutasi |
| `/api/settings` | Baca pengaturan toko; admin dapat mengubah pajak dan identitas struk |
| `/api/dashboard`, `/api/reports`, `/api/health` | Ringkasan, laporan, dan pemeriksaan layanan |

## Catatan operasional

- Database PostgreSQL yang baru dibuat tidak otomatis berisi data dari MariaDB lama. Ekspor dan migrasikan data terlebih dahulu sebelum mengarahkan aplikasi ke toko aktif; hash bcrypt pengguna dapat dipertahankan bila kolom dan format hash cocok.
- Tetapkan `SESSION_SECRET` minimal 32 karakter dan token bootstrap yang acak. Jangan commit file `.env` atau menaruh secret di source code.
- Pembayaran kredit boleh dicicil. Stok berkurang saat checkout dan dikembalikan saat transaksi aktif dibatalkan.
- Pembelian menambah stok hanya saat status berubah menjadi **Diterima**. Pembelian diterima tidak bisa dibatalkan.
- Sistem mempertahankan master data yang digunakan dalam histori; nonaktifkan data alih-alih menghapusnya.
- Pajak checkout nonaktif secara default. Admin bisa mengatur tarifnya dari **Pengaturan toko**; nilai pajak dihitung server berdasarkan subtotal setelah diskon.

Lihat [alur transaksi](PROJECT_FLOW.md), [arsitektur](ARCHITECTURE.md), dan [panduan instalasi](INSTALLATION.md).
