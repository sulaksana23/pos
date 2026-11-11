# Alur dan arsitektur POS

## Alur aplikasi

| Modul | Alur |
| --- | --- |
| Akun | Daftar/login → password bcrypt → cookie sesi HTTP-only 12 jam → akses halaman dan API |
| POS | Pilih gudang → cari/scan SKU/barcode → validasi harga dan stok dari DB → simpan transaksi dan item → kurangi stok → catat mutasi dan pembayaran |
| Piutang | Checkout metode kredit → catat pembayaran awal → status `due` → pelunasan sebagian/penuh → status `paid` saat lunas |
| Pembatalan | Kunci transaksi → cek status aktif → kembalikan kuantitas → simpan mutasi masuk → tandai batal |
| Pembelian | Buat draft → tandai dipesan → terima barang → tambah stok dan catat mutasi masuk |
| Stok opname | Kunci saldo gudang → pastikan jumlah fisik tidak di bawah reservasi → set saldo → catat selisih |
| Transfer | Kunci saldo asal dan tujuan → cek ketersediaan → kurangi asal/tambah tujuan → catat referensi transfer |
| Pengaturan toko | Admin mengatur identitas struk dan pajak → server membaca tarif saat checkout → nilai pajak tersimpan pada transaksi |

## Batas tanggung jawab

```text
App Router pages and forms
        ↓
Route handlers (authentication, HTTP, response)
        ↓
Services (validation, totals, transitions, stock rules)
        ↓
Repositories (allowlisted SQL and entity persistence)
        ↓
PostgreSQL (transactions, foreign keys, unique keys)
```

- `src/app/**/page.tsx` mengatur tampilan halaman dan navigasi.
- `src/app/api/**/route.ts` menerima request, memeriksa sesi, lalu mengirim response.
- `src/services` memuat validasi dan aturan entity yang bisa dipakai ulang.
- `src/repositories` membatasi tabel/kolom yang bisa diakses dan mengikat nilai SQL sebagai parameter.
- `src/lib/db.ts` mengelola pool PostgreSQL, inisialisasi skema, dan transaksi database.

## Transaksi dan integritas stok

- Checkout, pembatalan, penerimaan pembelian, opname, transfer, dan pelunasan memakai transaksi PostgreSQL ketika mengubah beberapa baris.
- Harga jual checkout dibaca dari tabel produk, bukan dipercaya dari browser.
- Tarif pajak checkout dibaca dari pengaturan server; browser tidak mengirim total pajak sebagai sumber kebenaran.
- Jumlah tersedia dihitung dari `quantity - reserved_qty`.
- Semua pergerakan bisnis disimpan pada `stock_movements`; pembayaran dicatat terpisah di `sale_payments`.
- Kunci unik stok per kombinasi gudang/produk mencegah saldo ganda.

## Status

| Data | Status |
| --- | --- |
| Penjualan | `draft`, `paid`, `due`, `cancelled` |
| Pembelian | `draft` → `ordered` → `received`, atau dibatalkan sebelum diterima |
| Mutasi stok | `in`, `out`, `transfer`, `adjustment` |

## UI

UI memakai ruang kerja responsif dengan sidebar ringkas, pencarian data, tabel yang dapat digulir, halaman kasir dua panel, indikator stok/status, dan struk yang siap cetak. Lihat gambar ringkasan fitur di [README.md](README.md#fitur).
