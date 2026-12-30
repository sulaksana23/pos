# POS — Point of Sale Sederhana

[English](README.md) | Bahasa Indonesia

> Ini versi **Laravel (PHP)** di cabang `php-laravel`. Versi Rust ada di [pos-rust](https://github.com/sulaksana23/pos-rust).

Aplikasi **Point of Sale (POS)** open-source berbasis **Laravel 13** untuk toko, kedai, dan restoran kecil–menengah. Satu aplikasi untuk kasir cepat, pesanan dine-in/takeaway/delivery per meja, **pesan mandiri lewat QR meja**, **layar dapur real-time**, **cetak langsung ke printer thermal**, stok & pembelian dari supplier, member & voucher, hingga laporan laba bersih dan arus kas untuk pemilik — berjalan di jaringan toko Anda sendiri lewat Docker.

[![CI](https://github.com/sulaksana23/pos/actions/workflows/ci.yml/badge.svg?branch=php-laravel)](https://github.com/sulaksana23/pos/actions/workflows/ci.yml?query=branch%3Aphp-laravel)
![Tests](https://img.shields.io/badge/tests-376_passed-16a34a)
[![Versi](https://img.shields.io/badge/versi-0.17.0-0891b2)](CHANGELOG.md)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-4169E1?logo=postgresql&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Docker](https://img.shields.io/badge/Docker_Compose-ready-2496ED?logo=docker&logoColor=white)
![Trakteer](https://img.shields.io/badge/dukung-Trakteer-ff5c5c?logo=heart&logoColor=white)

![Dashboard POS](docs/screenshots/02-dashboard.png)

## Daftar Isi

- [Kenapa POS ini](#kenapa-pos-ini)
- [Fitur](#fitur)
- [Tangkapan Layar](#tangkapan-layar)
- [Alur Aplikasi](#alur-aplikasi)
- [Mulai Cepat (Docker)](#mulai-cepat-docker)
- [Kebutuhan Sistem](#kebutuhan-sistem)
- [Konfigurasi](#konfigurasi)
- [Peran & Hak Akses](#peran--hak-akses)
- [Dokumentasi](#dokumentasi)
- [Pengujian & Kualitas](#pengujian--kualitas)
- [Batasan & Rencana Lanjutan](#batasan--rencana-lanjutan)
- [Dukung Pengembangan](#dukung-pengembangan)

## Kenapa POS ini

- **Lengkap untuk resto & toko** — kasir, meja, reservasi, QR self-order, layar dapur, stok, pembelian, member, voucher, dan laporan dalam satu aplikasi.
- **Real-time** — tiket dapur dan status pesanan pelanggan langsung ter-update lewat WebSocket (Laravel Reverb), dengan polling otomatis sebagai cadangan.
- **Cetak langsung** — struk dan tiket dapur ke printer thermal jaringan (ESC/POS, 58/80 mm), termasuk cetak otomatis tiket dapur.
- **Angka yang bisa dipercaya** — stok dikunci per transaksi (tanpa oversell), snapshot harga/modal/kategori, retur & void atomik, laba bersih dan arus kas yang konsisten dengan tutup kasir.
- **Aman untuk dipakai sehari-hari** — peran admin/kasir dijaga di server, rate limiting, audit log aksi sensitif, dan backup harian otomatis.
- **Tanpa langganan & self-hosted** — data tetap di server Anda; satu `docker compose up` sudah cukup.
- **Bisa dipasang seperti aplikasi** — PWA untuk tablet kasir/dapur dan HP.
- **Teruji** — 376 test otomatis, Larastan level 5, dan CI GitHub Actions di setiap perubahan.

## Fitur

Rincian lengkap setiap fitur ada di **[docs/fitur.md](docs/fitur.md)**.

### Penjualan & Kasir
- Kasir cepat dengan pencarian (shortcut `/`), diskon per item & per transaksi, PPN, dan kembalian otomatis.
- **Foto produk** di kasir dan halaman QR meja, diperkecil otomatis sebelum diunggah.
- **Penjualan offline**: kasir tetap bisa berjualan saat server tidak terjangkau, lalu mengirimnya sendiri tanpa tercatat dua kali.
- **Barcode**: pindai langsung ke keranjang; **harga grosir** berlaku otomatis mulai jumlah tertentu.
- **Satuan pak/dus**, **QRIS otomatis** lewat Midtrans, dan **layar pelanggan** di jendela kedua.
- Pembayaran Tunai/QRIS/Transfer/Kartu/**Kasbon**, termasuk **split payment**; struk 80 mm, printer thermal, atau **WhatsApp**.
- Riwayat transaksi, **void**, **retur sebagian**, dan **tukar barang** (khusus admin).
- **Batas diskon kasir**, **pembulatan tunai**, dan **batas kasbon** per pelanggan.
- **Label gelas** per barang dari transaksi atau tiket dapur.

### Restoran & Dapur
- Pesanan dine-in/takeaway/delivery, catatan per item, **pesanan terbuka** per meja, pindah/gabung/pisah pesanan.
- Master & **denah meja**, **reservasi** dengan slot 90 menit, dan **pesan mandiri lewat QR meja** dengan pelacakan status.
- **Bayar sendiri dari meja** dengan QRIS di halaman QR (perlu kunci Midtrans).
- **Layar dapur (KDS)** Antri → Dimasak → Siap, real-time, dengan cetak tiket dapur.

### Pelanggan & Promo
- **Kasbon**: utang per pelanggan, cicilan, dan pengingat lewat WhatsApp.
- **Member** dengan poin loyalti (dapat & tukar poin di kasir), ikut tersimpan di pesanan terbuka dan disesuaikan saat retur.
- **Promo otomatis**: beli X gratis Y atau diskon persen, dengan batas tanggal dan jam.
- **Voucher** nominal/persen dengan minimal belanja, periode, dan kuota.

### Inventori & Pembelian
- **Beberapa cabang** (restoran atau toko) dengan stok, kas, meja, dan jam toko masing-masing. Harga bisa berbeda per cabang, dan kiriman stok baru masuk setelah dihitung cabang tujuan.
- **Kedaluwarsa** per barang masuk, dengan peringatan dan pembuangan stok.
- Produk, **kategori**, serta **varian & tambahan** berbayar (ukuran, level, topping).
- **Impor/ekspor produk** dari Excel lewat CSV, dan **langkah awal** di Dashboard untuk toko baru.
- **Cetak label barcode** dari halaman Produk.
- **Resep dan bahan baku**: penjualan memotong stok bahan, dan modal mengikuti harga bahannya.
- **Stok opname** tanpa melihat angka sistem, disetujui admin.
- Penyesuaian stok dan **impor/ekspor CSV** massal.
- **Supplier & pembelian (PO)**: usulan belanja, terima bertahap, retur, cetak, kirim lewat WhatsApp, HPP rata-rata tertimbang, dan hutang supplier dengan jatuh tempo.

### Keuangan & Laporan
- **Shift per kasir** dengan uang awal, uang laci, dan selisihnya; satu shift berjalan per cabang.
- **Absensi** masuk dan pulang dengan rekap jam per orang.
- **Laporan harian** lewat email/Telegram, serta **komisi dan target** per kasir.
- Dashboard 7–30 hari yang memperbarui sendiri, **laporan penjualan** (laba kotor & bersih, per kategori, per kasir, tipe pesanan) dan ekspor CSV.
- **Neraca**, **arus kas**, **beban operasional**, dan **tutup kasir** (pencocokan uang laci).

### Sistem & Keamanan
- Peran Superadmin/Admin/Kasir, pengelolaan pengguna, pendaftaran publik tertutup, dan rate limiting.
- **Audit log**, **backup harian otomatis** + restore, pengaturan toko & printer, dan **PWA** (bisa dipasang, layar offline).

## Tangkapan Layar

| Kasir | Kasir: Varian & Tambahan |
|---|---|
| ![Kasir](docs/screenshots/03-kasir.png) | ![Kasir varian](docs/screenshots/19-kasir-varian.png) |

| Kasbon Pelanggan | Label Barcode |
|---|---|
| ![Kasbon](docs/screenshots/31-kasbon.png) | ![Label barcode](docs/screenshots/32-label-barcode.png) |

| Semua Cabang | Kirim Stok |
|---|---|
| ![Semua cabang](docs/screenshots/35-cabang.png) | ![Kirim stok](docs/screenshots/36-kirim-stok.png) |

| Shift Kasir | Kedaluwarsa |
|---|---|
| ![Shift kasir](docs/screenshots/33-shift-kasir.png) | ![Kedaluwarsa](docs/screenshots/34-kedaluwarsa.png) |

| Layar Dapur (KDS) | Denah Meja |
|---|---|
| ![Dapur](docs/screenshots/15-dapur.png) | ![Meja](docs/screenshots/16-meja.png) |

| Pesan Mandiri via QR | Reservasi Meja |
|---|---|
| ![Pesan mandiri](docs/screenshots/18-pesan-mandiri.png) | ![Reservasi](docs/screenshots/14-reservasi.png) |

| Detail Transaksi | Struk 80mm |
|---|---|
| ![Detail transaksi](docs/screenshots/06-detail-transaksi.png) | ![Struk](docs/screenshots/07-struk.png) |

| Laporan Penjualan | Arus Kas |
|---|---|
| ![Laporan](docs/screenshots/08-laporan.png) | ![Arus kas](docs/screenshots/30-arus-kas.png) |

| Resep | Stok Opname |
|---|---|
| ![Resep](docs/screenshots/42-resep.png) | ![Stok opname](docs/screenshots/43-stok-opname.png) |

| Absensi | Label Gelas |
|---|---|
| ![Absensi](docs/screenshots/44-absensi.png) | ![Label gelas](docs/screenshots/45-label-gelas.png) |

![Kasir, keranjang, menu, dan transaksi di ponsel](docs/screenshots/39-ponsel.png)

| Pelanggan & Poin | Voucher Promo |
|---|---|
| ![Detail pelanggan](docs/screenshots/23-detail-pelanggan.png) | ![Voucher](docs/screenshots/24-voucher.png) |

| Pembelian & Hutang Supplier | Pengaturan Toko & Printer |
|---|---|
| ![Detail pembelian](docs/screenshots/27-detail-pembelian.png) | ![Pengaturan](docs/screenshots/12-pengaturan.png) |

| Promo Otomatis | Pembelian Baru |
|---|---|
| ![Promo](docs/screenshots/40-promo.png) | ![Pembelian baru](docs/screenshots/41-pembelian-baru.png) |

| Penyesuaian Stok | Audit Log |
|---|---|
| ![Stok](docs/screenshots/11-stok.png) | ![Audit log](docs/screenshots/28-audit-log.png) |

Lihat **[galeri lengkap](docs/galeri.md)**.

| Langkah Awal | Impor Produk |
|---|---|
| ![Langkah awal](docs/screenshots/37-langkah-awal.png) | ![Impor produk](docs/screenshots/38-impor-produk.png) |

## Alur Aplikasi

Pesan mandiri dari meja sampai dibayar:

![Alur pesan mandiri](docs/diagram/id/pesan-mandiri.png)

<details>
<summary>Penjualan di kasir</summary>

![Penjualan di kasir](docs/diagram/id/penjualan.png)

</details>

<details>
<summary>Status tiket dapur</summary>

![Status tiket dapur](docs/diagram/id/tiket-dapur.png)

</details>

<details>
<summary>Retur, tukar, dan void</summary>

![Retur, tukar, dan void](docs/diagram/id/retur-void.png)

</details>

<details>
<summary>Pembelian dan tutup kasir</summary>

![Pembelian dan tutup kasir](docs/diagram/id/pembelian-tutup-kasir.png)

</details>

<details>
<summary>Arsitektur</summary>

![Arsitektur](docs/diagram/id/arsitektur.png)

</details>

Semua diagram bisa diedit di [draw.io](https://app.diagrams.net) lewat [pos.drawio](docs/diagram/pos.drawio).

## Mulai Cepat (Docker)

```bash
git clone -b php-laravel https://github.com/sulaksana23/pos.git && cd pos
cp .env.example .env
docker compose up -d --build
docker compose exec -T app composer install
docker compose exec -T app php artisan key:generate
docker compose exec -T app php artisan migrate --seed --force
npm install && npm run build
```

Buka **http://localhost:8081** dan masuk dengan akun demo **`admin@pos.test`** / **`password`**.

> ⚠️ Ganti password akun demo (menu **Pengguna**) dan kredensial `REVERB_APP_*` sebelum dipakai di lingkungan nyata.

Service yang berjalan: `app` (PHP-FPM), `scheduler` (backup harian), `reverb` (WebSocket, port `8082`), `nginx` (port `8081`), dan `db` (PostgreSQL, port `5433`). Instalasi tanpa Docker, setup Reverb untuk perangkat LAN, printer thermal, PWA, update, dan troubleshooting ada di **[docs/instalasi.md](docs/instalasi.md)**.

## Kebutuhan Sistem

- **Dengan Docker**: Docker + Docker Compose, Node.js 22 + npm, Git.
- **Tanpa Docker**: PHP 8.4 (`pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `zip`, `bcmath`, `pcntl`), Composer 2, PostgreSQL 17, Node.js 22.
- **Opsional**: printer thermal jaringan ESC/POS (port 9100); browser modern (Chrome/Edge/Safari) untuk kasir, dapur, dan PWA.

## Konfigurasi

Variabel `.env` yang penting (daftar lengkap di [docs/instalasi.md](docs/instalasi.md#konfigurasi-env)):

| Variabel | Default | Fungsi |
|---|---|---|
| `POS_TAX_RATE` | `0` | PPN default (%) |
| `POS_ALLOW_REGISTRATION` | `false` | Buka pendaftaran kasir publik |
| `POS_TIMEZONE` | `Asia/Makassar` | Zona waktu toko sebelum dipilih di Pengaturan |
| `POS_BACKUP_TIME` | `23:30` | Jam backup harian (jam toko) |
| `POS_BACKUP_KEEP` | `14` | Jumlah backup yang disimpan |
| `POS_REPORT_TIME`, `POS_REPORT_EMAILS`, `POS_TELEGRAM_*` | `21:00` / kosong | Laporan harian lewat email atau Telegram |
| `POS_MIDTRANS_SERVER_KEY` / `POS_MIDTRANS_PRODUCTION` | kosong / `false` | QRIS otomatis lewat Midtrans |
| `BROADCAST_CONNECTION` | `reverb` | Driver broadcast real-time |
| `REVERB_APP_ID` / `_KEY` / `_SECRET` | `pos-local…` | Kredensial Reverb (ganti di produksi) |
| `REVERB_HOST` / `REVERB_PORT` | `reverb` / `8080` | Alamat Reverb dari sisi server |
| `VITE_REVERB_APP_KEY` | `${REVERB_APP_KEY}` | Kosongkan untuk mematikan real-time (tetap polling) |
| `VITE_REVERB_HOST` / `VITE_REVERB_PORT` | `localhost` / `8082` | Alamat WebSocket dari browser — isi IP LAN untuk perangkat lain, lalu `npm run build` |

Identitas toko, footer struk, poin member, dan **printer thermal** diatur dari menu **Pengaturan** di aplikasi.

## Peran & Hak Akses

| Area | Admin | Kasir |
|---|---|---|
| Dashboard | ✅ | ❌ (diarahkan ke kasir) |
| Kasir, pesanan terbuka, reservasi, layar dapur | ✅ | ✅ |
| Cabang | cabangnya sendiri; superadmin semua | cabangnya sendiri |
| Kelola cabang & akun superadmin | hanya superadmin | ❌ |
| Kirim stok, harga per cabang | ✅ | ❌ |
| Terima kiriman stok | ✅ | ✅ |
| Shift kasir | semua | miliknya sendiri, tanpa angka sistem selama berjalan |
| Absensi | semua | miliknya sendiri |
| Stok opname | hitung & setujui | hitung saja |
| Kedaluwarsa | ✅ | ❌ |
| Lihat produk; lihat & tambah pelanggan; pakai poin/voucher; terima bayar kasbon | ✅ | ✅ |
| Riwayat transaksi & struk | semua | miliknya sendiri |
| Void, retur, tukar barang | ✅ | ❌ |
| Produk, resep, kategori, varian, stok, supplier, pembelian | ✅ | ❌ |
| Meja, promo, voucher, ubah/hapus pelanggan | ✅ | ❌ |
| Laporan, neraca, arus kas, beban, tutup kasir | ✅ | ❌ |
| Pengguna, pengaturan, audit log, backup | ✅ | ❌ |

Halaman pesan mandiri `/order/{token}` bersifat publik (hanya dengan token QR meja aktif). Matriks lengkap per aksi ada di [docs/fitur.md](docs/fitur.md#peran--hak-akses).

## Dokumentasi

| Dokumen | Isi |
|---|---|
| [docs/fitur.md](docs/fitur.md) | Deskripsi rinci semua fitur & hak akses |
| [docs/instalasi.md](docs/instalasi.md) | Instalasi Docker/lokal, `.env`, Reverb, printer thermal, PWA, backup, update, troubleshooting |
| [docs/arsitektur.md](docs/arsitektur.md) | Arsitektur, teknologi, struktur proyek, skema database, catatan teknis |
| [docs/api.md](docs/api.md) | Daftar rute & contoh payload JSON |
| [docs/pengujian.md](docs/pengujian.md) | Test suite, kualitas kode, dan CI |
| [docs/galeri.md](docs/galeri.md) | Semua tangkapan layar |

## Pengujian & Kualitas

```bash
php artisan test --compact                          # 376 test, SQLite in-memory
vendor/bin/pint                                     # format kode
vendor/bin/phpstan analyse --memory-limit=1G        # Larastan level 5
```

Setiap push ke `main` atau `php-laravel` dan pull request dijalankan oleh [GitHub Actions](.github/workflows/ci.yml): Pint, Larastan, `composer audit`, build aset, dan seluruh test. Detail per file test ada di [docs/pengujian.md](docs/pengujian.md). Kontribusi dipersilakan — pastikan CI hijau sebelum membuka pull request.

## Batasan & Rencana Lanjutan

- Satu instalasi memakai satu zona waktu (WIB, WITA, atau WIT), dipilih di menu Pengaturan. Database menyimpan UTC.
- WhatsApp terbuka dengan pesan yang sudah terisi; petugas menekan kirim sendiri.
- Penjualan offline hanya untuk tunai, transfer, kartu, dan QRIS statis. Kasbon, voucher, poin, pesanan terbuka, dan QRIS Midtrans butuh server. Membuka ulang kasir saat offline butuh HTTPS (atau `localhost`); tanpa itu, biarkan halamannya terbuka.
- Neraca menampilkan keadaan hari ini. Saldo awal, peralatan, dan pinjaman diisi manual, dan modal dihitung dari selisihnya.
- Printer thermal hanya jenis jaringan (ESC/POS TCP); printer USB/Bluetooth lewat dialog cetak browser.
- Belum ada uji browser end-to-end otomatis, reservasi berulang, atau editor denah meja bebas.
- Backup tersimpan di server yang sama, kecuali `POS_BACKUP_COPY_PATH` diisi folder di disk lain.

Daftar lengkap ada di [docs/fitur.md](docs/fitur.md#batasan--rencana-lanjutan).

## Dukung Pengembangan

Jika aplikasi ini membantu usaha Anda, dukungan bisa dikirim lewat Trakteer:

[![Dukung di Trakteer](https://img.shields.io/badge/Trakteer-bali__techsolution-ff5c5c?style=for-the-badge&logo=heart&logoColor=white)](https://trakteer.id/bali_techsolution)

👉 **[https://trakteer.id/bali_techsolution](https://trakteer.id/bali_techsolution)**

Dukungan dipakai untuk biaya server, domain, dan pengembangan fitur baru. Terima kasih!

---

Dibuat dengan ❤️ oleh **Bali Tech Solution** — [dukung di Trakteer](https://trakteer.id/bali_techsolution).

Stack: Laravel 13, PostgreSQL 17, Tailwind CSS 4, Alpine.js.
