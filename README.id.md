# POS Laravel Rust

[English](README.md) | Bahasa Indonesia

[![CI](https://github.com/sulaksana23/pos/actions/workflows/ci.yml/badge.svg)](https://github.com/sulaksana23/pos/actions/workflows/ci.yml)
[![Versi](https://img.shields.io/badge/versi-0.17.1-0891b2)](CHANGELOG.md)

Aplikasi kasir untuk kafe dan restoran: kasir, pesan mandiri lewat QR meja, layar dapur, stok, pembelian, dan laporan. Dibuat dengan Laravel for Rust, React, dan PostgreSQL.

Versi PHP ada di [cabang `php-laravel` pada repositori pos](https://github.com/sulaksana23/pos/tree/php-laravel).

![Satu penjualan dari awal sampai akhir: pilih menu, pilih varian, bayar, cetak struk, lalu pesanan masuk dapur](docs/images/demo.gif)

[Fitur](#fitur) | [Alur](#alur) | [Mulai cepat](#mulai-cepat) | [Teknologi](#teknologi) | [Batas saat ini](#batas-saat-ini)

*Semua nama, transaksi, dan angka di tangkapan layar adalah data contoh. Menu dikelompokkan menjadi Penjualan, Pelanggan & Promo, Produk & Stok, Keuangan, dan Sistem.*

## Fitur

### Restoran atau toko

Tiap cabang bisa berupa restoran atau toko, diatur superadmin di **Cabang → Jenis usaha**. Jadi satu aplikasi bisa menjalankan kafe dan toko retail sekaligus. **Restoran / Kafe** memakai dine-in, meja, layar dapur, reservasi, pesanan belum bayar, dan pesan lewat QR meja. **Toko (retail)** cukup kasir biasa: semua penjualan dicatat takeaway, tidak ada tiket dapur, dan menu serta halaman tadi disembunyikan. Cabang baru dimulai sebagai restoran.

**Superadmin** adalah pemilik toko: ia berpindah cabang lewat pilihan di bilah atas (setiap cabang bertanda *Resto* atau *Toko*) dan langsung mendapat kasir yang sesuai. Admin dan kasir tetap di cabangnya sendiri. Saat pembaruan, admin pertama otomatis menjadi superadmin.

### Kasir

Dine-in, takeaway, dan delivery, dengan varian, catatan, diskon, voucher, poin member, dan PPN. Pembayaran bisa tunai, QRIS, transfer, kartu, atau gabungan. Pesanan yang belum dibayar bisa disimpan bersama member-nya, dipindah meja, digabung, atau dipisah.

Jendela kedua dari tombol **Buka layar pelanggan** menghadap pelanggan: isinya setiap barang, promonya, total, dan kembalian. Datanya dikirim langsung dari tab kasir di browser yang sama.

![Layar pelanggan](docs/images/layar-pelanggan.png)

![Struk setelah pembayaran](docs/images/struk.png)

### Pengaman kasir

Diatur di Pengaturan dan di tiap pelanggan:

- **Batas diskon.** Diskon manual kasir dibatasi persen dari subtotal (bawaan 100%). Admin tidak dibatasi, dan setiap diskon manual tercatat di log aktivitas.
- **Pembulatan tunai.** Total tunai dibulatkan ke bawah ke Rp100, Rp500, atau Rp1.000, atau tidak sama sekali. Pembulatannya tercetak di struk; QRIS, transfer, dan kartu membayar total pas.
- **Batas kasbon.** Penjualan yang membuat utang pelanggan melewati batasnya ditolak.
- **Nomor struk** mengikuti hari penjualan, mis. `TRX-20261224-0001`. Cabang lain memuat nomor cabangnya, mis. `TRX-2-20261224-0001`.

### Penjualan offline

Saat server tidak terjangkau, kasir tetap bisa berjualan dan mencetak struk sementara. Penjualannya menunggu di perangkat itu, terkirim sendiri setelah tersambung, dan tidak pernah tercatat dua kali. Penjualan yang ditolak server tetap di daftar untuk diperbaiki atau dihapus. Total di struk pelanggan dan tanggal jualnya dipertahankan, juga bila stoknya sudah habis atau diskon kasirnya melewati batas; keduanya dicatat untuk diperiksa admin.

### Ponsel dan tablet

Sidebar tersembunyi sampai tombol menu ditekan, jadi seluruh layar dipakai untuk berjualan. Di ponsel ada lima jalan pintas di bawah, dan daftar panjang tampil sebagai kartu.

Keranjang dan pilihan varian muncul dari bawah dan ditarik turun untuk ditutup. Geser barang di keranjang ke kiri untuk menghapusnya, dan tarik halaman ke bawah untuk memuat ulang.

![Kasir, pilihan varian, geser untuk menghapus, dan kerangka halaman di ponsel](docs/images/ponsel.png)

### Mulai dari toko kosong

Dashboard menampilkan langkah awal sampai penjualan pertama tercatat. Produk bisa dimasukkan sekaligus dari Excel lewat CSV, dan file yang sama bisa diekspor lagi untuk mengubah harga banyak barang.

![Langkah awal di Dashboard](docs/images/langkah-awal.png)

![Impor produk dari CSV](docs/images/impor-produk.png)

### Foto produk

Unggah foto dari halaman produk. Fotonya diperkecil dulu di perangkat, lalu tampil di kasir dan menu QR meja.

### Resep dan bahan baku

Tandai produk sebagai **Bahan baku** dan beri satuan, mis. gram atau ml: barangnya dibeli dan distok seperti biasa, tetapi tidak tampil di kasir maupun menu meja. Lalu isi resep menu di halaman edit produknya, misalnya Kopi Susu dengan 18 g kopi dan 150 ml susu.

- Penjualan memotong stok bahan; void dan retur mengembalikannya.
- Modal dihitung dari resep, jadi laba di laporan mengikuti harga bahan.
- Kasir dan menu meja menampilkan porsi yang masih bisa dibuat, dan penjualan yang melebihinya ditolak. Penjualan offline tetap diterima dan dicatat untuk diperiksa.
- Peringatan stok menipis dan usulan belanja memakai bahannya.

Void dan retur memakai resep yang berlaku saat itu, jadi ubah resepnya, jangan dihapus, selama penjualannya masih mungkin kembali.

![Resep dengan modal per porsi](docs/images/resep.png)

### Stok opname

Siapa pun di cabang bisa memulai hitungan di **Stok Opname**, lalu memindai atau mencari barang dan mengisi jumlah di rak tanpa melihat angka sistem. Setelah dikirim, admin memeriksa selisih dan nilainya, lalu menyetujui atau membatalkan.

Selisihnya ditambahkan ke stok saat disetujui, jadi penjualan selama penghitungan tetap terhitung. Satu cabang menjalankan satu hitungan pada satu waktu. Menu yang memakai resep tidak dihitung; bahannya yang dihitung.

![Stok opname menunggu persetujuan](docs/images/stok-opname.png)

### Barcode dan harga grosir

Pindai barang dengan alat pemindai USB atau Bluetooth untuk memasukkannya ke keranjang. Label barcode dicetak dari halaman Produk. Harga grosir berlaku sendiri begitu jumlahnya tercapai.

![Lembar label barcode](docs/images/label.png)

### Promo otomatis

Beli X gratis Y, atau diskon persen, untuk satu produk, satu kategori, atau semua produk. Promo bisa dibatasi tanggal, jam (happy hour, termasuk yang lewat tengah malam), atau keduanya. Kasir tidak memasukkan kode: setiap baris mendapat promo dengan potongan terbesar, tampil di keranjang dan tercetak di struk.

![Promo otomatis](docs/images/promo.png)

### Satuan pak dan dus

Jual produk per biji sekaligus per pak atau dus, masing-masing dengan harga dan barcode sendiri (misalnya mi instan sedus isi 40). Stok tetap dihitung per biji, jadi menjual satu dus mengurangi 40, dan retur atau void mengembalikan 40. Pesanan berisi pak juga bisa disimpan dulu dan dibayar belakangan.

### QRIS dengan kode otomatis

Isi `POS_MIDTRANS_SERVER_KEY`, maka penjualan QRIS menampilkan kode untuk total yang pas dari [Midtrans](https://midtrans.com). Layar kasir memantau pembayarannya dan menyelesaikan transaksi begitu lunas. Satu kode hanya untuk satu transaksi, dengan nominal sesuai saat dibuat. Tanpa kunci, QRIS tetap dicatat kasir seperti biasa.

### Kasbon

Catat sebagian atau seluruh belanja sebagai kasbon pelanggan, terima cicilannya, lalu kirim pengingat atau struk lewat WhatsApp. Hanya uang yang sudah dibayar yang masuk arus kas dan tutup kasir.

![Pelanggan yang masih punya kasbon](docs/images/kasbon.png)

### Pesan mandiri lewat QR

Pelanggan memindai QR di meja, memilih menu dan varian, lalu memantau status pesanannya. Pembayarannya di kasir, atau langsung dari halaman itu dengan QRIS bila Midtrans sudah diatur; pesanannya lalu menjadi transaksi sendiri.

![Menu, pilihan varian, dan status pesanan di ponsel](docs/images/pesan-mandiri.png)

![Kartu QR meja siap cetak](docs/images/qr.png)

### Cabang

Kelola beberapa toko dari satu aplikasi. Stok, kas, meja, dan jam toko terpisah per cabang, sedangkan produk dan pelanggan dipakai bersama. Harga produk bisa berbeda per cabang. Kiriman stok baru masuk setelah cabang tujuan menghitung barangnya, dan kekurangannya tercatat.

![Laporan semua cabang](docs/images/cabang.png)

![Kirim stok antarcabang](docs/images/kirim-stok.png)

### Shift kasir

Setiap kasir membuka shift dengan uang awal dan menutupnya dengan uang yang dihitung. Selisihnya terlihat per orang.

- **Hitung tanpa contekan.** Selama shift berjalan, kasir hanya melihat uang awal. Rincian dan selisihnya muncul setelah ditutup; admin melihatnya setiap saat.
- **Satu shift per cabang.** Kasir berikutnya baru bisa membuka shift setelah shift sebelumnya ditutup oleh pemiliknya atau admin.
- **Shift kemarin didahulukan.** Shift dari hari sebelumnya harus ditutup sebelum bisa mengasir lagi. Penjualan offline yang terlambat terkirim tetap diterima.
- **Admin yang mengasir** menutup shiftnya dulu sebelum membuka dashboard atau halaman pengelolaan.

![Shift kasir yang sedang berjalan](docs/images/shift.png)

### Absensi

Petugas absen masuk dan pulang di **Absensi**; membuka shift juga mencatat absen masuk. Setiap orang melihat catatannya sendiri, sedangkan admin melihat semua orang di cabangnya beserta total jam untuk tanggal yang dipilih. Admin bisa mencatat absen pulang untuk yang lupa.

![Absensi dengan jam per orang](docs/images/absensi.png)

### Kedaluwarsa

Catat tanggal saat barang datang, lihat yang sudah atau hampir lewat, dan keluarkan dari stok. Sisa per tanggal adalah perkiraan dengan anggapan barang terlama terjual lebih dulu.

![Barang yang sudah dan hampir kedaluwarsa](docs/images/kedaluwarsa.png)

### Label gelas

Cetak stiker untuk tiap gelas atau kemasan dari struk setelah bayar (**Cetak label gelas**), detail transaksi (**Label**), atau tiket di layar dapur. Isinya nama barang, varian, catatan, meja atau nama pelanggan, nomor, jam, dan urutan seperti 2/3. Ukurannya 58 × 40, 50 × 30, atau 40 × 30 mm, dicetak lewat browser.

![Label gelas siap cetak](docs/images/label-gelas.png)

### Dapur

Tiket bergerak dari antri, dimasak, siap, sampai selesai, dan muncul sendiri saat ada pesanan baru.

![Papan tiket dapur](docs/images/dapur.png)

### Meja dan reservasi

Lihat meja yang terisi atau dipesan, dan catat reservasi.

![Daftar meja dengan pesanan dan reservasi](docs/images/meja.png)

### Dashboard dan laporan

Penjualan, laba, produk terlaris, arus kas, dan ekspor CSV. Setiap kasir bisa diberi persentase komisi dan target penjualan bulanan (di data pengguna); laporan menampilkan komisi dan pencapaian target untuk tanggal yang dipilih.

Setiap malam, `pos:daily-report` mengirim penjualan, laba, beban, stok menipis, dan barang hampir kedaluwarsa tiap cabang lewat email, Telegram, atau keduanya. Backup juga berjalan sendiri setiap malam, dan bisa disalin ke folder kedua (`POS_BACKUP_COPY_PATH`).

![Dashboard](docs/images/dashboard.png)

![Laporan penjualan](docs/images/laporan.png)

### Neraca

Menu **Neraca** menampilkan aset, kewajiban, dan modal tiap cabang dari kas, stok, kasbon, dan hutang supplier. Saldo awal, peralatan, pinjaman, dan setoran pajak diisi manual.

### Retur, tukar, dan void

Stok, voucher, dan poin disesuaikan otomatis, juga saat hanya sebagian barang yang kembali. Tukar barang bisa memilih varian barang penggantinya.

![Detail transaksi dengan retur, tukar, dan void](docs/images/detail.png)

### Pembelian dan tutup kasir

PO punya **batas terima** (not after): barang yang datang lewat tanggal itu ditolak. Kedatangan barang dicatat sebagai penerimaan (`GRN-…`) dan boleh bertahap; PO yang kurang kirim bisa ditutup sehingga tagihan mengikuti barang yang datang. Barang bisa dikembalikan ke supplier (`RTV-…`): stok berkurang dan hutang terpotong. Bila terlanjur lebih bayar, termasuk DP dari PO yang dibatalkan, uang yang dikembalikan supplier dicatat di PO itu dan masuk ke arus kas. Setiap supplier punya tempo sendiri yang mengisi tanggal jatuh tempo.

Barang bisa dibeli per dus dan masuk stok per biji. PO bisa diubah sampai barangnya datang, dicetak bersama bukti terima dan returnya, atau dikirim ke supplier lewat WhatsApp.

Catat pembelian ke supplier dan hutangnya, lalu cocokkan uang di laci setiap hari. Tombol **Isi dari stok menipis** mengisi pembelian baru dengan semua produk yang stoknya di batas minimum atau kurang, cukup untuk dua minggu penjualan bulan lalu atau dua kali batas minimum, mana yang lebih banyak.

![Pembelian diisi dari stok menipis](docs/images/usulan-belanja.png)

![Tutup kasir harian](docs/images/tutup-kasir.png)

<details>
<summary>Layar lainnya</summary>

![Reservasi](docs/images/reservasi.png)

![Produk](docs/images/produk.png)

![Varian dan tambahan](docs/images/varian.png)

![Voucher](docs/images/voucher.png)

![Arus kas](docs/images/arus-kas.png)

![Pembelian](docs/images/pembelian.png)

![Halaman masuk](docs/images/login.png)

![Pelanggan dan poin](docs/images/pelanggan.png)

![Kategori](docs/images/kategori.png)

![Penyesuaian stok](docs/images/stok.png)

![Supplier](docs/images/supplier.png)

![Beban operasional](docs/images/beban.png)

![Pengguna](docs/images/pengguna.png)

![Pengaturan toko dan printer](docs/images/pengaturan.png)

![Log aktivitas](docs/images/log-aktivitas.png)

![Backup](docs/images/backup.png)

</details>

Tersedia juga: penyesuaian stok dengan impor dan ekspor CSV, printer termal ESC/POS, log aktivitas, backup terjadwal, pengguna dengan peran admin dan kasir, serta pemasangan ke layar utama (PWA).

### Hak akses

| Bagian | Superadmin | Admin | Kasir |
| --- | --- | --- | --- |
| Dashboard | Ya | Ya | Tidak, diarahkan ke kasir |
| Kasir, pesanan terbuka, reservasi, dapur | Ya | Ya | Ya |
| Pelanggan dan pembayaran kasbon | Ya | Ya | Ya |
| Cabang | Semua, bisa berpindah | Cabangnya sendiri | Cabangnya sendiri |
| Cabang baru dan jenis usaha tiap cabang | Ya | Tidak | Tidak |
| Kirim stok, harga per cabang | Ya | Ya | Tidak |
| Terima kiriman stok | Ya | Ya | Ya |
| Shift kasir | Semua | Semua | Miliknya sendiri, tanpa angka sistem selama berjalan |
| Absensi | Semua, dengan jam per orang | Semua, dengan jam per orang | Miliknya sendiri |
| Harga modal (HPP) | Ya | Ya | Tidak, tidak dikirim ke perangkat kasir |
| Riwayat transaksi | Semua | Semua | Miliknya sendiri |
| Void, retur, dan tukar barang | Ya | Ya | Tidak |
| Stok opname | Hitung dan setujui | Hitung dan setujui | Hitung saja, tanpa angka sistem |
| Produk, resep, stok, kedaluwarsa, supplier, dan pembelian | Ya | Ya | Tidak |
| Laporan, neraca, beban, dan tutup kasir | Ya | Ya | Tidak |
| Pengguna, pengaturan, log, dan backup | Ya | Ya | Tidak |
| Membuat atau mengubah superadmin | Ya | Tidak | Tidak |

## Alur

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

Semua diagram bisa diedit di [draw.io](https://app.diagrams.net) lewat [pos-rust.drawio](docs/diagram/pos-rust.drawio).

## Mulai cepat

Perlu Rust 1.99 atau lebih baru, Node.js 22.18 atau lebih baru, dan PostgreSQL.

```sh
git clone https://github.com/sulaksana23/pos.git
cd pos
npm install
cp .env.example .env            # sesuaikan DATABASE_URL
cargo run -- key:generate
cargo run -- migrate
cargo run -- db:seed            # data contoh, hanya untuk komputer sendiri
npm run dev                     # http://localhost:8000
```

Masuk dengan `admin@pos.test` dan kata sandi `password`.

> **Jangan jalankan `db:seed` di server sungguhan.** Perintah itu membuat akun admin dengan kata sandi yang tertulis di sini. Tanpa data contoh, akun pertama yang mendaftar di `/register` menjadi admin, lalu pendaftaran tertutup. Untuk mengosongkan data contoh di komputer sendiri, jalankan `cargo run -- migrate:fresh`; perintah ini menghapus semua data.

| Perintah | Fungsi |
| --- | --- |
| `cargo run -- reverb:start` | Menjalankan kabar langsung untuk layar dapur |
| `cargo run -- schedule:work` | Menjalankan backup dan laporan harian sesuai jadwal |
| `cargo run -- pos:daily-report` | Mengirim laporan hari ini sekarang (`--date 2026-12-24` untuk hari lain) |
| `cargo test` | Menjalankan 351 tes; perlu PostgreSQL |
| `cargo clippy --all-targets` | Memeriksa kode Rust |
| `npm run check` | Memeriksa format dan tipe tampilan |
| `npm run build` | Membangun tampilan untuk produksi |
| `cargo run -- pos:backup` | Membuat backup |
| `cargo run -- pos:restore <file>` | Memulihkan backup; mengganti semua data saat ini |

### Pengaturan di `.env`

| Variabel | Fungsi | Bawaan |
| --- | --- | --- |
| `SERVER_PORT` | Port aplikasi | `8000` |
| `POS_TIMEZONE` | Zona waktu toko sebelum dipilih di Pengaturan | `Asia/Makassar` |
| `POS_BACKUP_TIME`, `POS_BACKUP_KEEP` | Jam backup malam, dan jumlah backup yang disimpan | `23:30`, `14` |
| `POS_BACKUP_COPY_PATH` | Folder kedua untuk salinan setiap backup, mis. disk lain atau cloud drive yang ter-mount | kosong |
| `POS_REPORT_TIME` | Jam laporan harian dikirim, waktu toko | `21:00` |
| `POS_REPORT_EMAILS` | Alamat email penerima laporan harian, dipisah koma (memakai pengaturan `MAIL_*`) | kosong |
| `POS_TELEGRAM_BOT_TOKEN`, `POS_TELEGRAM_CHAT_ID` | Bot dan chat Telegram penerima laporan harian | kosong |
| `POS_MIDTRANS_SERVER_KEY` | Server key Midtrans untuk QRIS dengan kode otomatis | kosong |
| `POS_MIDTRANS_PRODUCTION` | Memakai Midtrans produksi, bukan sandbox | `false` |

Untuk QRIS, isi URL notifikasi pembayaran di Midtrans dengan `https://domain-anda/api/midtrans/notification`. Layar kasir juga memeriksa statusnya sendiri, jadi pembayaran tetap terbaca walau URL itu belum diisi.

## Teknologi

| Bagian | Dipakai |
| --- | --- |
| Server | Rust, Laravel for Rust 0.7 |
| Tampilan | React, Inertia, TypeScript, Tailwind CSS |
| Basis data | PostgreSQL |
| Kabar langsung | Reverb (WebSocket) |

| Folder | Isi |
| --- | --- |
| `src/actions/` | Aturan bisnis: penjualan, pesanan, dapur, retur, laporan |
| `src/http/handlers/` | Penanganan halaman dan formulir |
| `src/models/` | Model basis data |
| `resources/js/pages/` | Halaman React |
| `database/` | Migrasi dan data contoh |
| `tests/` | Tes tiap fitur |

## API ponsel

[POS Cashier](https://github.com/sulaksana23/pos-cashier), aplikasi kasir Android, memakai alamat berikut. Masuk dengan email dan password kasir lewat `POST /api/tokens`, lalu kirim tokennya sebagai `Authorization: Bearer ...`. Token berlaku 90 hari, dan berhenti berlaku saat akunnya dinonaktifkan atau passwordnya diganti.

| Alamat | Fungsi |
| --- | --- |
| `POST /api/tokens`, `DELETE /api/tokens/current` | Masuk dan keluar |
| `GET /api/catalog` | Produk, harga, varian, stok, promo, dan pengaturan toko |
| `POST /api/sales` | Mencatat penjualan; yang terkirim dua kali tetap tersimpan sekali |
| `GET /api/shifts/current`, `POST /api/shifts`, `POST /api/shifts/{id}/close` | Melihat, membuka, dan menutup shift kasir |

## Batas saat ini

- **Zona waktu.** Pilihannya WIB, WITA, dan WIT. Setiap cabang bisa memakai zonanya sendiri; bila kosong, mengikuti menu Pengaturan. Bawaannya WITA dan bisa diganti lewat `POS_TIMEZONE`.
- **WhatsApp** terbuka dengan pesan yang sudah terisi; petugas menekan kirim sendiri.
- **Transfer dan kartu** dicatat manual oleh kasir. QRIS diperiksa otomatis hanya bila Midtrans sudah diatur.
- **Penjualan offline** hanya untuk tunai, transfer, kartu, dan QRIS statis. Kasbon, voucher, poin, pesanan terbuka, dan QRIS Midtrans butuh server. Membuka ulang kasir saat offline butuh HTTPS (atau `localhost`); tanpa itu, biarkan halamannya terbuka.
- **Neraca** menampilkan keadaan hari ini, dan modal dihitung dari selisihnya.
- **Layar pelanggan** berjalan di komputer dan browser yang sama dengan layar kasir.

## Lisensi

[MIT](LICENSE.md)
