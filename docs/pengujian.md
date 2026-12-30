# Pengujian & Kualitas Kode

## Daftar Isi

- [Menjalankan Test](#menjalankan-test)
- [Kualitas Kode](#kualitas-kode)
- [Continuous Integration (CI)](#continuous-integration-ci)
- [Cakupan Test per File](#cakupan-test-per-file)

## Menjalankan Test

```bash
php artisan test --compact
```

Saat ini: **376 test lulus (2.755 assertion)**, memakai SQLite in-memory (`phpunit.xml`) sehingga tidak butuh PostgreSQL.

Menjalankan sebagian test:

```bash
php artisan test --filter=KasirTest
php artisan test --filter=test_admin_can_export_report_csv
php artisan test tests/Feature/ThermalPrinterTest.php
```

Di Docker:

```bash
docker compose exec -T app php artisan test --compact
```

## Kualitas Kode

| Alat | Perintah | Keterangan |
|---|---|---|
| Laravel Pint | `vendor/bin/pint` (cek saja: `vendor/bin/pint --test`) | Format kode PHP |
| Larastan | `vendor/bin/phpstan analyse --memory-limit=1G` | Analisis statis level 5 (`phpstan.neon`, memeriksa `app`, `routes`, `database`) |
| Composer audit | `composer audit` | Cek celah keamanan dependency |

## Continuous Integration (CI)

Workflow GitHub Actions [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) berjalan pada setiap push ke `main` atau `php-laravel` dan setiap pull request (run lama pada branch yang sama dibatalkan otomatis). Ada dua job:

1. **Lint & analisis statis** (PHP 8.4): `composer install` → Pint (`--test`) → Larastan → `composer audit`.
2. **Test (PHP 8.4)**: `composer install` → `npm ci` + `npm run build` (Node 22) → salin `.env.example` + `key:generate` → `php artisan test --compact`.

Pastikan perubahan lolos Pint, Larastan, dan seluruh test sebelum membuka pull request.

## Cakupan Test per File

- `tests/Feature/AuthTest.php` — proteksi guest, register (pengguna pertama jadi superadmin, tertutup setelahnya), login/logout, kredensial salah, rate limit login.
- `tests/Feature/ProductTest.php` — akses kasir vs admin, CRUD produk, filter kategori (termasuk gabung pencarian), proteksi hapus produk bertransaksi.
- `tests/Feature/KasirTest.php` — halaman kasir, transaksi + potong stok, snapshot kategori produk pada item, nomor struk berurutan, stok kurang, item duplikat, tunai kurang, produk nonaktif, metode pembayaran, split payment (validasi total/kembalian/non-tunai), diskon & PPN, validasi.
- `tests/Feature/TransactionHistoryTest.php` — isolasi transaksi per kasir, akses admin, filter tanggal/struk, ringkasan filter.
- `tests/Feature/ReportTest.php` — otorisasi laporan, ringkasan omzet/laba/margin, kotor/diskon/PPN, produk terlaris & kategori produk (memakai snapshot kategori, dikurangi retur), per kasir, rincian metode pembayaran termasuk split payment & kembalian, ekspor CSV (termasuk kategori & pengurangan barang yang diretur), periode default & validasi tanggal.
- `tests/Feature/RestaurantOrderTest.php` — tipe pesanan dine-in/takeaway/delivery, nomor meja & nama pelanggan, catatan pesanan & catatan item (tersimpan, tampil di struk/detail), validasi tipe pesanan, cek stok lintas baris produk sama, simpan/buka/lunasi pesanan terbuka (stok baru berkurang saat dibayar), update & hapus pesanan terbuka, validasi diskon, ringkasan tipe pesanan di laporan.
- `tests/Feature/DiningTableTest.php` — CRUD meja khusus admin, validasi nomor unik & kapasitas, ringkasan terisi/kosong, **denah meja** (grid kartu: status kosong/terisi/nonaktif, kode & pemesan pesanan terbuka, reservasi hari ini aktif beserta jam/nama/status, reservasi batal/besok/nonaktif tidak tampil, hitungan ringkasan terpesan & reservasi), kewajiban meja aktif saat master meja diatur (dine-in wajib meja, takeaway bebas), validasi meja pada penjualan langsung, pemilih meja di layar kasir, pindah meja (tiket dapur ikut pindah, meja terisi & meja tak dikenal ditolak), larangan hapus/ganti nomor meja yang masih terisi, dan kompatibilitas teks bebas saat master meja kosong.
- `tests/Feature/TableReservationTest.php` — akses reservasi untuk admin & kasir, tambah reservasi (meja nonaktif & field wajib ditolak), bentrok slot 90 menit per meja (tepi 90 menit boleh, meja lain boleh, reservasi batal tidak memblokir), ubah reservasi hanya saat Dipesan (abaikan diri sendiri saat cek bentrok), dudukkan tamu → status Duduk + prefill meja & nama di layar kasir (meja tak dikenal diabaikan, tidak bisa dudukkan dua kali, meja nonaktif ditolak), selesai hanya setelah duduk, batal hanya sebelum duduk, larangan ganti nomor/hapus meja dengan reservasi aktif, dan filter tanggal/status.
- `tests/Feature/SelfOrderTest.php` — halaman pesan mandiri per token meja (tanpa login, token salah/meja nonaktif 404), kirim pesanan menjadi pesanan terbuka `source=qr` + tiket dapur tanpa memotong stok, pelunasan oleh kasir menautkan tiket & mengurangi stok, pesanan kedua dari meja sama menambah ke pesanan QR yang sama, validasi stok kumulatif/produk nonaktif/item kosong, pelacakan status pelanggan (pending → cooking → ready → completed beserta timeline & waktu), jumlah antrian di depan, status setelah dilunasi (`paid=true`) atau dihapus (`paid=false`), pembatalan pesanan oleh pelanggan selama masih Antri (pesanan + tiket terhapus, bisa pesan ulang), penolakan pembatalan setelah dapur memasak, pesanan kasir di meja sama tidak ikut terhapus, dan halaman QR cetak khusus admin (tautan + SVG + tombol cetak, kasir ditolak).
- `tests/Unit/MoneyTest.php` — format rupiah, termasuk nilai minus.
- `tests/Unit/QrCodeTest.php` — encoder QR lokal: matriks persegi dengan finder pattern di tiga sudut, ukuran versi naik sesuai panjang teks, hasil deterministik, keluaran SVG berisi path & dimensi, dan penolakan teks melebihi kapasitas.
- `tests/Feature/OpenBillMergeSplitTest.php` — gabung pesanan (item sama digabung qty & diskonnya, item beda tetap terpisah, label tujuan dipertahankan, meja sumber kosong, tiket dapur sumber dihapus & tiket tujuan kembali Antri, tolak gabung diri sendiri/sumber tak dikenal), pisah pesanan (pindah sebagian/penuh item, diskon proporsional, tiket dapur tidak berubah & tidak dobel, tolak qty berlebih/item pesanan lain/pisah semua item), dan pelunasan pesanan hasil pisah tanpa tiket dapur duplikat.
- `tests/Feature/KitchenTicketTest.php` — tiket dibuat saat pesanan terbuka disimpan & saat penjualan langsung, pembaruan tiket saat pesanan diubah (status tetap bila item sama, kembali ke Antri bila item berubah), tautan tiket ke transaksi saat pelunasan, alur status Antri → Dimasak → Siap → Selesai, penolakan transisi tidak sah (JSON & form), mundur satu langkah, feed polling berubah, cetak tiket dapur (item & catatan), hapus pesanan terbuka menghapus tiket, void menutup tiket.
- `tests/Feature/UserManagementTest.php` — admin membuat/mengubah/menghapus pengguna, blokir login & sesi pengguna nonaktif, larangan kasir, larangan ubah/hapus akun sendiri, proteksi hapus pengguna bertransaksi, pencarian & filter.
- `tests/Feature/VoidTransactionTest.php` — pembatalan transaksi mengembalikan stok, tidak dobel saat diulang, wajib alasan, khusus admin, pengeluaran dari laporan/dashboard, filter status, tanda DIBATALKAN di struk.
- `tests/Feature/ReturnTransactionTest.php` — retur sebagian menambah stok, batas qty, wajib alasan & item, alokasi diskon/PPN proporsional dengan refund penuh yang pas, khusus admin, larangan retur/void bersilangan, pengurangan laporan & dashboard, struk menampilkan retur.
- `tests/Feature/SettingTest.php` — admin mengubah pengaturan toko, validasi input, penerapan ke struk/login/PPN default kasir, larangan kasir.
- `tests/Feature/StockAdjustmentTest.php` — tambah/kurangi/set stok, riwayat & ringkasan, validasi stok minus & no-op, khusus admin, produk berriwayat stok tidak bisa dihapus, pencarian riwayat, perubahan stok lewat form produk tercatat sebagai penyesuaian.
- `tests/Feature/CashClosingTest.php` — perhitungan kas tunai (non-tunai & void dikecualikan, retur tunai dikurangi, porsi tunai split payment dihitung & kembalian dikurangkan), selisih lebih/kurang, larangan tutup dua kali, validasi tanggal & nominal, khusus admin, ringkasan tanggal terpilih & riwayat.
- `tests/Feature/ItemDiscountTest.php` — diskon per item (nominal), gabungan diskon item + transaksi, validasi batas diskon, penggabungan baris duplikat, alokasi diskon item saat retur sebagian & refund penuh yang pas, laporan/CSV, tampilan struk & detail transaksi.
- `tests/Feature/ExchangeTransactionTest.php` — tukar barang (retur + transaksi pengganti tertaut), stok lama kembali & stok pengganti berkurang, pembayaran non-tunai, validasi item/pengganti/tunai kurang/qty melebihi sisa, khusus admin, transaksi void & produk nonaktif/stok kurang ditolak, tampilan tautan di detail & struk.
- `tests/Feature/BulkStockTest.php` — ekspor CSV stok, impor massal (stok berubah + riwayat "Impor massal", baris tetap dilewati), stok bisa jadi 0, penolakan SKU tak dikenal/negatif/duplikat/header salah/file kosong tanpa mengubah stok, khusus admin.
- `tests/Feature/CashFlowReportTest.php` — otorisasi laporan arus kas, ringkasan tunai/non-tunai/refund/bersih dengan transaksi void dikecualikan, rincian harian & per metode, default periode bulan berjalan & validasi tanggal.
- `tests/Feature/CategoryTest.php` — master kategori (unik, ganti nama memperbarui produk, larangan hapus kategori terpakai), validasi kategori aktif di form produk.
- `tests/Feature/ActivityLogTest.php` — audit log void, perubahan harga, perubahan peran pengguna (tanpa nilai password), pengaturan, filter & akses admin.
- `tests/Feature/ModifierTest.php` — harga + snapshot modifier di penjualan & tiket dapur, baris terpisah per pilihan, grup wajib & pilih-satu, opsi asing/nonaktif ditolak, pesanan terbuka & QR, kelola grup.
- `tests/Feature/CustomerTest.php` — tambah cepat & cari pelanggan, poin didapat (setelah diskon, sebelum PPN), tukar poin, batas saldo, void mengembalikan poin, akses admin.
- `tests/Feature/PurchaseTest.php` — PO tidak mengubah stok sebelum diterima, terima barang (stok + HPP rata-rata + riwayat stok), terima langsung, pembayaran hutang & batasnya, pembayaran tunai di tutup kasir, pembatalan, proteksi supplier.
- `tests/Feature/PurchasingFlowTest.php` — terima bertahap, batas terima, retur, uang kembali, tutup sisa, ubah PO, pak/dus, cetak, WhatsApp, dan usulan belanja.
- `tests/Feature/ProductUnitTest.php` — pak/dus di kasir, open bill, retur, void, dan barcode.
- `tests/Feature/PromotionTest.php` — beli X gratis Y, diskon persen, potongan terbesar, dan jam yang melewati tengah malam.
- `tests/Feature/QrisChargeTest.php` — kode QRIS, notifikasi, dan satu kode untuk satu transaksi (Midtrans dipalsukan).
- `tests/Feature/SelfOrderPaymentTest.php` — bayar QRIS dari halaman meja, notifikasi, total yang berubah, dan bentrok dengan pembayaran di kasir.
- `tests/Feature/OfflineSaleTest.php` — kiriman ulang tidak dobel, waktu jual, promo pada waktu jual, dan penolakan bila total berbeda.
- `tests/Feature/BalanceSheetTest.php` — tiap jenis transaksi di neraca, isian manual, dan akses.
- `tests/Feature/LoyaltyReturnTest.php` — poin saat retur, member di pesanan terbuka, dan varian saat tukar barang.
- `tests/Feature/ProductPhotoTest.php` — unggah, ganti, hapus, dan tampilkan foto produk.
- `tests/Feature/DailyReportTest.php` — isi dan pengiriman laporan harian (email dan Telegram dipalsukan).
- `tests/Feature/BusinessTypeTest.php` — cabang toko menolak meja, dapur, reservasi, dan open bill.
- `tests/Feature/DemoDataTest.php` — semua halaman utama terbuka dengan data contoh, dan seeder aman dijalankan dua kali.
- `tests/Feature/VoucherTest.php` — voucher nominal/persen (maks potongan, sebelum PPN), aturan min. belanja/periode/kuota/nonaktif, kombinasi dengan poin, void mengembalikan kuota, endpoint cek, kelola voucher.
- `tests/Feature/DatabaseBackupTest.php` — urutan tabel induk→anak, backup & restore bolak-balik, pembersihan backup lama, file rusak ditolak, unduh khusus admin, jadwal harian.
- `tests/Feature/ExpenseTest.php` — CRUD beban (trim input, validasi, khusus admin), filter pencarian/kategori/metode/tanggal (termasuk tanggal terbalik) & ringkasan tunai vs non-tunai, integrasi ke Laporan Penjualan (beban, laba bersih, beban per kategori), Laporan Arus Kas (beban harian, pisahan tunai/non-tunai, arus kas setelah beban), dan Tutup Kasir (hanya beban tunai yang mengurangi kas seharusnya).
- `tests/Feature/RealtimeBroadcastTest.php` — penjualan kasir menyiarkan event tiket dapur di kanal privat `kitchen`, perubahan status menyiarkan ke kanal dapur dan kanal `self-order.{token}` meja terkait, pesanan QR memakai kanal publik dari token meja, request tetap sukses saat server broadcast tidak terjangkau, dan otorisasi kanal `kitchen` (tamu ditolak, pengguna aktif diterima).
- `tests/Feature/ThermalPrinterTest.php` — cetak struk (nama toko, item, total) dan tiket dapur (nomor tiket, item, varian) lewat konektor palsu, printer nonaktif/tidak terjangkau → 422 atau redirect dengan error, kasir tidak bisa mencetak transaksi kasir lain, cetak otomatis tiket dapur setelah penjualan (kegagalan printer tidak menggagalkan penjualan, tidak cetak bila nonaktif), tombol cetak hanya tampil bila printer aktif, dan penyimpanan pengaturan printer.
- `tests/Feature/PwaTest.php` — tag head PWA di layout tamu & aplikasi, manifest valid beserta ikonnya, service worker dan halaman offline tersedia.
- `tests/Feature/ExampleTest.php` & `tests/Unit/ExampleTest.php` — test bawaan Laravel (smoke test).
- `tests/Feature/SaleControlsTest.php` — batas diskon kasir (termasuk offline), pembulatan tunai, batas kasbon, dan nomor struk per cabang.
- `tests/Feature/RecipeTest.php` — bahan terpotong dan kembali saat void, modal dari resep, penjualan offline, dan stok bahan menipis.
- `tests/Feature/StockCountTest.php` — hitung tanpa angka sistem, persetujuan, pembatalan, dan satu hitungan per cabang.
- `tests/Feature/AttendanceTest.php` — absen masuk sekali, pulang, dan absen dari buka shift.
- `tests/Feature/OrderLabelTest.php` — label bernomor untuk tiap barang.
- `tests/Feature/CashierShiftTest.php` — isi laci per kasir dan rentang shift, kasbon/retur/beban tunai, akses shift milik kasir lain, opsi wajib buka shift.
- `tests/Feature/ProductBatchTest.php` — sisa per tanggal, peringatan dashboard & kasir, buang barang, tanggal dari pembelian, dan pemberian tanggal untuk stok yang ada.
- `tests/Feature/ProductImportTest.php` — impor dan ekspor produk, penolakan baris yang salah tanpa mengubah apa pun, CSV dari Excel berbahasa Indonesia, dan langkah awal di Dashboard.
- `tests/Feature/BranchTest.php` — stok, kas, laporan, meja, dan jam per cabang, pindah cabang, kirim, terima, dan batal kirim stok beserta tanggalnya, harga per cabang, dan akses data cabang lain.
