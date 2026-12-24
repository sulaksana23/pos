# POS — Point of Sale Sederhana

Aplikasi **Point of Sale (POS)** berbasis **Laravel 13**, PHP 8.4, PostgreSQL 17, Tailwind CSS 4, dan Alpine.js. Dirancang untuk toko, kedai, dan restoran kecil–menengah: kasir cepat, pesanan dine-in/takeaway/delivery dengan pesanan terbuka per meja dan **reservasi meja**, **pesan mandiri lewat QR meja**, **layar dapur (KDS)**, stok otomatis berkurang, riwayat transaksi lengkap, struk siap cetak, **varian & tambahan menu**, **member dengan poin loyalti**, **voucher promo**, **pembelian dari supplier** beserta hutangnya, **audit log**, **backup harian otomatis**, dan laporan penjualan + laba bersih untuk pemilik.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-4169E1?logo=postgresql&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Docker](https://img.shields.io/badge/Docker_Compose-ready-2496ED?logo=docker&logoColor=white)
![Tests](https://img.shields.io/badge/tests-228_passed-16a34a)
![Trakteer](https://img.shields.io/badge/dukung-Trakteer-ff5c5c?logo=heart&logoColor=white)

![Dashboard POS](docs/screenshots/02-dashboard.png)

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Tangkapan Layar](#tangkapan-layar)
- [Arsitektur](#arsitektur)
- [Teknologi](#teknologi)
- [Skema Database](#skema-database)
- [Peran & Hak Akses](#peran--hak-akses)
- [Instalasi](#instalasi)
- [Akun Demo & Data Seeder](#akun-demo--data-seeder)
- [Daftar Rute](#daftar-rute)
- [Pengujian](#pengujian)
- [Struktur Proyek](#struktur-proyek)
- [Catatan Teknis](#catatan-teknis)
- [Batasan & Rencana Lanjutan](#batasan--rencana-lanjutan)

## Fitur Utama

### Autentikasi & Peran
- Login, register, logout dengan session Laravel dan proteksi CSRF.
- Dua peran: **Admin (pemilik)** dan **Kasir**. Admin mengelola produk, pengguna, pembatalan transaksi, dan laporan.
- **Pendaftaran publik tertutup secara default**: halaman `/register` hanya terbuka saat belum ada pengguna sama sekali, dan pengguna pertama otomatis menjadi **admin**. Setelah itu akun baru dibuat admin lewat menu **Pengguna** (pendaftaran kasir publik bisa dibuka lagi dengan `POS_ALLOW_REGISTRATION=true`).
- **Rate limiting**: login & register dibatasi 5 percobaan/menit per email+IP dan 20/menit per IP; kirim/batal pesanan QR dibatasi 10/menit per meja+IP (lewat itu dibalas HTTP 429).
- Middleware `admin` menjaga seluruh aksi manajemen di sisi server (bukan hanya menyembunyikan tombol).
- Akun nonaktif langsung ditolak saat login dan otomatis dikeluarkan dari sesi yang sedang berjalan.

### Manajemen Pengguna (Admin)
- Daftar pengguna dengan pencarian nama/email, filter peran, pagination, dan ringkasan jumlah admin/kasir/nonaktif.
- Tambah, edit, dan hapus pengguna; atur peran (Admin/Kasir), status aktif, dan reset password.
- Admin tidak bisa menurunkan peran atau menonaktifkan akunnya sendiri.
- Pengguna yang sudah punya transaksi tidak bisa dihapus — nonaktifkan saja agar tetap bisa masuk riwayat/laporan.

### Dashboard
- Kartu statistik hari ini: penjualan, jumlah transaksi, item terjual, dan produk stok menipis.
- Tren penjualan dibandingkan hari kemarin.
- Grafik penjualan 7 hari terakhir.
- Produk terlaris 7 hari dan daftar produk yang perlu restock.
- Tabel 5 transaksi terakhir dengan tautan ke detail.

### Kasir (Point of Sale)
- Katalog produk aktif dengan pencarian nama/SKU/kategori (shortcut `/`).
- Keranjang dengan tambah/kurang qty, batas stok, hitung total dan kembalian otomatis.
- Transaksi disimpan dalam satu transaksi database dengan `lockForUpdate` pada baris produk.
- Item dengan produk sama digabung otomatis sebelum cek stok agar tidak bisa oversell.
- Nomor struk berurutan per hari (`TRX-YYYYMMDD-0001`) dengan retry saat bentrok.
- **Diskon** per transaksi dalam mode nominal (Rp) atau persen (%), **diskon per item** (nominal Rp atau % pada tiap baris keranjang), serta **PPN** (%) yang bisa diubah per transaksi (default dari `POS_TAX_RATE`).
- Perhitungan server: diskon item dibatasi maksimal subtotal baris, diskon transaksi dibatasi sisa subtotal setelah diskon item, lalu `total = subtotal - (diskon item + diskon transaksi) + PPN`, dengan tarif pajak 0–100%.
- Metode pembayaran: **Tunai**, **QRIS**, **Transfer**, dan **Kartu**. Non-tunai otomatis uang pas (kembalian Rp 0).
- **Pembayaran gabungan (split payment)**: tambah beberapa baris pembayaran dalam satu transaksi (mis. Tunai + QRIS). Total pembayaran harus menutup total belanja, non-tunai tidak boleh melebihi total, dan kelebihan hanya bisa berasal dari tunai (menjadi kembalian).
- Modal sukses menampilkan ringkasan struk (subtotal, diskon, PPN, total, rincian pembayaran, kembalian), tombol **Cetak Struk**, dan **Transaksi Baru**.
- **Varian & tambahan**: produk yang punya grup varian/tambahan membuka jendela pilihan saat diklik (mis. Ukuran Regular/Large, topping berbayar). Harga baris = harga dasar + harga tambahan; produk sama dengan pilihan berbeda menjadi baris terpisah, dan tombol tambah baru aktif bila grup wajib sudah dipilih.
- **Member & poin**: kolom **Cari member** (nama/no. HP) dengan tombol tambah pelanggan baru langsung dari kasir; saldo poin tampil dan bisa **ditukar jadi potongan** (dibatasi saldo & sisa belanja).
- **Voucher promo**: masukkan kode voucher untuk potongan nominal/persen; syarat minimal belanja, periode, dan kuota dicek di server.
- Tampilan kasir responsif (desktop dan mobile).

### Manajemen Meja (Admin)
- Menu **Meja** (sidebar admin): daftar meja dine-in dengan nomor/nama meja (unik, mis. `5` atau `A1`), kapasitas kursi opsional, dan status aktif; ringkasan jumlah meja, terisi, terpesan, dan aktif.
- Status tiap meja dihitung langsung dari pesanan terbuka: **Terisi** (ada pesanan belum dibayar) atau **Kosong**.
- **Denah Meja visual** di halaman Meja: grid kartu per meja dengan legenda warna — hijau **Kosong**, kuning **Terisi** (menampilkan kode pesanan, tipe pesanan, nama pemesan, dan jumlah pesanan lain bila lebih dari satu), cyan **Reservasi** (menampilkan jam, nama tamu, jumlah orang, dan status reservasi hari ini), abu-abu **Nonaktif**. Ringkasan atas memuat jumlah meja, terisi, terpesan (kosong dengan reservasi aktif hari ini), dan meja aktif.
- Tambah, edit (nomor/kapasitas/aktif) inline di daftar, dan hapus meja. Meja yang masih punya pesanan terbuka atau **reservasi aktif** (Dipesan/Duduk) tidak bisa dihapus atau diganti nomornya; kapasitas tetap bisa diubah.
- Saat master meja sudah berisi minimal satu meja aktif, layar kasir menampilkan **pemilih meja** (grid tombol) untuk Dine-in, meja terisi ditandai kuning, dan pesanan terbuka baru wajib memakai meja aktif yang terdaftar. Bila master meja masih kosong, kolom nomor meja kembali menjadi teks bebas seperti sebelumnya.
- **Pindah meja**: di modal **Pesanan**, tombol pindah meja menampilkan pilihan meja kosong; memilihnya memindahkan pesanan terbuka (dan tiket dapurnya) ke meja tersebut. Meja tujuan yang sudah terisi ditolak.
- Bila nomor meja diganti dan meja sedang kosong, tiket dapur aktif yang masih memakai nomor lama ikut diperbarui.
- Tiap meja punya tombol **QR** untuk mencetak kode QR pesan mandiri pelanggan (lihat bagian *Pesan Mandiri via QR Meja*).

### Pesanan Restoran (Dine-in / Takeaway / Delivery)
- **Tipe pesanan** per transaksi: **Dine-in** (dengan **nomor meja** — dipilih dari daftar meja bila sudah diatur, atau teks bebas bila belum), **Takeaway**, atau **Delivery** (dengan **nama pelanggan**), plus **catatan pesanan** (mis. "tanpa sambal").
- **Catatan per item** di keranjang (mis. "tanpa es", "extra shot"); produk sama dengan catatan berbeda menjadi baris terpisah di struk, produk sama dengan catatan sama digabung otomatis.
- **Simpan Pesanan (belum bayar)**: keranjang disimpan sebagai *pesanan terbuka* (`OB-YYYYMMDD-0001`) tanpa memotong stok. Pesanan bisa dibuka lagi dari tombol **Pesanan** di panel keranjang untuk ditambah item, diedit, dihapus, atau dilunasi. Saat dilunasi, pesanan terbuka dihapus dan penjualan tercatat lengkap dengan tipe pesanan, meja, pelanggan, dan catatan.
- Tipe pesanan, meja, pelanggan, catatan pesanan, dan catatan item tampil di struk, detail transaksi, riwayat transaksi, dan ringkasan **Tipe pesanan** di laporan penjualan.
- Stok tetap dicek terhadap total qty per produk lintas baris (dua baris produk sama dengan catatan berbeda tidak bisa melebihi stok).

### Gabung & Pisah Pesanan
- **Gabung pesanan (merge bill)**: di modal **Pesanan** pada layar kasir, tombol gabung menampilkan pesanan terbuka lain; memilihnya menggabungkan seluruh item pesanan itu ke pesanan yang sedang dibuka lalu menghapus pesanan sumbernya. Item dengan produk, harga, diskon, dan catatan yang sama digabung qty dan diskonnya; yang berbeda tetap jadi baris terpisah. Label, tipe pesanan, meja, dan pelanggan mengikuti pesanan tujuan, sehingga meja pesanan sumber otomatis kosong.
- Tiket dapur pesanan sumber dihapus dan tiket dapur pesanan tujuan diperbarui dengan item gabungan lalu kembali ke **Antri** (bila item berubah).
- **Pisah pesanan (split bill)**: tombol pisah menampilkan daftar item pesanan dengan pengatur qty; sebagian qty item bisa dipindahkan ke pesanan terbuka baru (`OB-YYYYMMDD-xxxx`) dengan label, tipe, meja, dan pelanggan yang sama. Diskon nominal item dibagi proporsional menurut qty yang dipisah, dan pesanan asal wajib menyisakan minimal satu item.
- Pesanan hasil pisah tidak membuat tiket dapur baru dan melunasi pesanan hasil pisah juga tidak membuat tiket dapur duplikat — tiket dapur tetap di pesanan asal agar dapur tidak memasak ulang.
- Bila pesanan yang sedang dibuka di keranjang ikut digabung atau dipisah, keranjang otomatis dimuat ulang mengikuti isi pesanan terbaru.

### Reservasi Meja
- Menu **Reservasi** (sidebar, bisa diakses admin & kasir): daftar reservasi per tanggal (default hari ini) dengan filter status (Dipesan/Duduk/Selesai/Batal) dan ringkasan jumlah dipesan, duduk, selesai, serta total tamu.
- Form tambah reservasi: meja aktif (dari master meja), nama tamu, no. HP opsional, jumlah tamu, tanggal, jam, dan catatan. Satu meja memakai slot **90 menit**; reservasi baru ditolak bila beririsan (kurang dari 90 menit) dengan reservasi aktif lain di meja yang sama, sedangkan meja atau jam lain tetap boleh.
- Reservasi berstatus **Dipesan** bisa diubah inline (meja, nama, HP, jumlah tamu, tanggal/jam, catatan) atau dibatalkan.
- Tombol **Dudukkan** menandai tamu sudah duduk lalu membuka layar kasir dengan meja & nama pelanggan terisi otomatis (`/kasir?table=...&customer=...`). Setelah itu reservasi bisa ditandai **Selesai**.
- Meja yang punya reservasi aktif (Dipesan/Duduk) tidak bisa diganti nomornya atau dihapus sampai reservasi selesai/dibatalkan.

### Pesan Mandiri via QR Meja
- Setiap meja punya token unik (`dining_tables.public_token`, 32 karakter) dan tautan publik `/order/{token}` tanpa login.
- Di halaman **Meja** (admin) tiap baris punya tombol **QR** yang membuka halaman cetak (`/tables/{table}/qr`) berisi kode QR SVG (dibuat lokal oleh `App\Support\QrCode`, tanpa layanan eksternal), tautan pesanan, dan tombol **Cetak QR**. Alamat QR mengikuti host yang sedang dibuka, jadi buka lewat IP LAN server (mis. `http://192.168.x.x:8081`) agar bisa di-scan HP pelanggan.
- Pelanggan memindai QR lalu memilih menu (pencarian + filter kategori), mengatur qty, menulis catatan per item, nama pelanggan, dan catatan pesanan, lalu menekan **Kirim Pesanan**. Halaman juga menampilkan ringkasan pesanan yang sudah terkirim untuk meja tersebut.
- Pesanan masuk sebagai **pesanan terbuka** (`source = qr`, ditandai badge **QR** di modal Pesanan layar kasir) tanpa memotong stok, dan tiket dapurnya otomatis masuk antrian **Antri**.
- Pesanan berikutnya dari meja yang sama ditambahkan ke pesanan QR yang sama (item dengan produk + catatan sama digabung qty-nya); stok divalidasi kumulatif terhadap isi pesanan. Meja nonaktif atau token salah mengembalikan 404.
- **Pelacakan status pesanan untuk pelanggan**: kartu pesanan di halaman `/order/{token}` menampilkan status ramah pelanggan yang mengikuti tiket dapur — **Menunggu diproses** → **Sedang disiapkan** (Dapur mulai memasak) → **Siap disajikan** (Siap diantar) → **Sudah disajikan** (Selesai), lengkap dengan ikon, warna status, petunjuk, waktu tiap tahap, dan **timeline 4 langkah** (Diterima · Disiapkan · Siap · Disajikan) dengan jam kejadiannya. Saat masih antri, ditampilkan juga jumlah **pesanan lain di antrian dapur**.
- Status diperbarui **otomatis tiap 5 detik** lewat `GET /order/{token}/status` (berhenti saat tab tidak aktif), dan ada bar status ringkas sticky di bawah header. Setelah kasir melunasi pesanan, halaman menampilkan pemberitahuan **“Pesanan sudah dibayar — terima kasih!”**; bila pesanan dihapus kasir, muncul pemberitahuan pesanan tidak aktif.
- **Batalkan pesanan sendiri**: selama pesanan masih **Menunggu diproses** (tiket dapur masih Antri), pelanggan bisa menekan **Batalkan Pesanan** di kartu pesanan. Pesanan terbuka & tiket dapurnya dihapus (stok tidak berubah) dan pelanggan bisa memesan ulang. Setelah dapur mulai memasak, tombol tidak muncul dan `POST /order/{token}/cancel` menolak dengan pesan untuk menghubungi kasir; pesanan terbuka buatan kasir di meja yang sama tidak ikut terhapus.
- Kasir melunasi pesanan QR seperti pesanan terbuka biasa (bisa digabung/dipisah juga); stok berkurang saat pelunasan.

### Layar Dapur / Kitchen Display (KDS)
- Menu **Dapur** (sidebar, bisa diakses admin & kasir): papan tiga kolom **Antri → Dimasak → Siap** berisi tiket pesanan aktif dengan nomor tiket (`KT-YYYYMMDD-0001`), label pesanan (tipe · meja · pelanggan), waktu masuk, status bayar (**Lunas** / **Belum bayar**), daftar item beserta catatan item, dan catatan pesanan.
- Tiket dibuat otomatis saat **pesanan terbuka disimpan** dan saat **penjualan langsung** tercatat (termasuk takeaway/delivery). Saat pesanan terbuka dilunasi, tiket dapurnya ditautkan ke transaksi (tidak dihapus) sehingga status memasaknya tidak hilang.
- Tombol alur kerja: **Mulai masak** (Antri → Dimasak), **Siap diambil** (Dimasak → Siap), **Selesai** (Siap → Selesai), plus tombol panah untuk mundur satu langkah bila salah klik. Tiket **Selesai** hilang dari papan dan bersifat final.
- Bila isi pesanan terbuka diubah (item ditambah/dikurangi/diganti), tiket dapurnya diperbarui dan dikembalikan ke **Antri**; bila hanya catatan/meja/pelanggan berubah, status memasak tidak diulang.
- Pesanan terbuka yang dihapus (pelanggan batal) ikut menghapus tiketnya; transaksi yang di-**void** otomatis menutup tiket dapurnya.
- **Cetak tiket dapur** 80mm (tombol printer di kartu tiket) berisi nomor tiket, pesanan, daftar item dengan catatan yang di-highlight, dan catatan pesanan.
- Papan memuat ulang otomatis tiap 8 detik saat ada tiket baru/berubah (polling `GET /kitchen/feed`, berhenti saat tab tidak aktif) dan punya tombol **Muat ulang**.

### Produk
- CRUD lengkap khusus admin: nama, SKU unik, kategori (dipilih dari **master kategori**), harga jual, harga beli (modal), stok, batas stok menipis, status aktif.
- Pencarian nama/SKU, **filter kategori** (dropdown dari kategori produk yang ada, bisa digabung dengan pencarian), dan pagination server-side.
- Penanda stok menipis dan badge aktif/nonaktif.
- Produk yang sudah punya riwayat transaksi tidak bisa dihapus — nonaktifkan saja agar hilang dari kasir.

### Kategori Produk (Admin)
- Menu **Kategori**: master kategori dengan tambah, ganti nama, aktif/nonaktif, dan hapus; menampilkan jumlah produk per kategori dan jumlah produk tanpa kategori.
- Form produk memilih kategori dari dropdown (bukan teks bebas) sehingga laporan per kategori tidak pecah karena typo. Produk boleh tetap memakai kategori yang sudah dinonaktifkan.
- Ganti nama kategori ikut memperbarui kategori di semua produknya (snapshot transaksi lama tidak diubah). Kategori yang masih dipakai produk tidak bisa dihapus.
- Saat migrasi, kategori teks yang sudah dipakai produk otomatis dimasukkan ke master kategori.

### Varian & Tambahan Menu (Admin)
- Menu **Varian & Tambahan**: grup pilihan seperti **Ukuran** (pilih satu, wajib), **Level Pedas**, atau **Topping** (boleh pilih beberapa, opsional), masing-masing berisi opsi dengan **harga tambahan** per unit dan status aktif.
- Satu grup bisa dipakai banyak produk (centang produk di form grup).
- Pilihan tampil di layar kasir dan halaman pesan mandiri QR, dan ikut tersimpan di pesanan terbuka (termasuk gabung/pisah), tiket dapur, layar dapur, struk, dan detail transaksi.
- Pilihan disimpan sebagai **snapshot JSON** per baris (`modifiers`), dan harga baris sudah termasuk tambahan, sehingga retur, diskon, laporan, dan tutup kasir tetap memakai harga final. Mengubah/menghapus grup tidak mengubah transaksi lama.
- Server menolak opsi milik produk lain, opsi nonaktif, dua pilihan pada grup "pilih satu", dan grup wajib yang kosong.

### Pelanggan / Member & Poin Loyalti
- Menu **Pelanggan** (admin & kasir): daftar dengan pencarian nama/no. HP, jumlah transaksi, total belanja, dan saldo poin; kasir bisa menambah pelanggan, ubah/hapus khusus admin.
- Detail pelanggan: saldo poin, total belanja, jumlah transaksi, terakhir belanja, dan riwayat transaksi.
- **Poin** (diatur di **Pengaturan**): *belanja per 1 poin* (mis. Rp 10.000) dan *nilai tukar 1 poin* (mis. Rp 100); isi 0 untuk menonaktifkan. Poin dihitung dari belanja setelah semua diskon dan sebelum PPN.
- Void transaksi mengembalikan poin yang ditukar dan menarik poin yang didapat. Menghapus pelanggan tidak menghapus transaksinya.

### Voucher Promo (Admin)
- Menu **Voucher**: kode unik (huruf besar otomatis), nama promo, potongan **nominal** atau **persen** (dengan maksimal potongan), minimal belanja, periode berlaku, batas pemakaian, dan status aktif.
- Potongan voucher dihitung dari belanja setelah diskon item & transaksi, sebelum tukar poin dan PPN; tersimpan di transaksi (`voucher_code`, `voucher_discount`) dan tampil di struk.
- Void transaksi mengembalikan kuota voucher.

### Supplier & Pembelian (Admin)
- Menu **Supplier**: data pemasok (nama, no. HP, alamat), jumlah pembelian, dan sisa hutang per supplier.
- Menu **Pembelian**: buat pesanan pembelian (`PO-YYYYMMDD-0001`) berisi barang, qty, dan harga beli per unit, dengan tanggal dan jatuh tempo.
- **Terima barang**: stok bertambah, harga beli produk dihitung ulang sebagai **rata-rata tertimbang**, dan setiap perubahan tercatat di riwayat stok beralasan "Pembelian dari supplier". Bisa langsung diterima saat dibuat.
- **Hutang supplier**: catat pembayaran cicilan/lunas (Tunai/QRIS/Transfer/Kartu), sisa hutang, dan penanda lewat jatuh tempo. Pembayaran **tunai** ikut mengurangi kas seharusnya di Tutup Kasir.
- Pesanan yang belum diterima dan belum dibayar bisa dibatalkan.

### Audit Log (Admin)
- Menu **Audit Log** mencatat siapa, kapan, dan dari IP mana untuk aksi sensitif: void, retur, tukar barang, hapus pesanan terbuka, tutup kasir, perubahan harga & hapus produk, tambah/ubah/hapus pengguna, perubahan pengaturan, pembatalan pembelian, serta pembuatan/unduhan backup.
- Detail nilai sebelum/sesudah tersimpan per baris (password tidak pernah disimpan). Bisa difilter per aksi, pengguna, dan tanggal.

### Backup Data (Admin)
- Backup otomatis setiap hari (default pukul 23:30, `POS_BACKUP_TIME`) ke `storage/app/backups` dalam format `.json.gz`, menyimpan 14 file terbaru (`POS_BACKUP_KEEP`).
- Menu **Backup**: tombol **Backup Sekarang** dan unduh file backup.
- Backup manual: `php artisan pos:backup`; restore: `php artisan pos:restore nama-file.json.gz` (mengganti seluruh data, didahului backup pengaman otomatis).
- Backup tidak bergantung pada `pg_dump`, sehingga jalan di PostgreSQL maupun SQLite.

### Riwayat Transaksi & Struk
- Daftar transaksi dengan filter nomor struk, tanggal mulai/akhir, dan status (Lunas/Dibatalkan), plus ringkasan jumlah transaksi/item/omzet sesuai filter.
- Kasir hanya melihat transaksinya sendiri; admin melihat seluruh transaksi.
- Halaman detail transaksi: item, harga, qty, diskon item, subtotal, diskon total, PPN, rincian metode pembayaran (termasuk gabungan), kembalian; admin melihat laba per item (setelah diskon item).
- **Pembatalan transaksi (void) khusus admin**: wajib alasan, mengembalikan stok produk secara atomik, tercatat siapa dan kapan, serta menampilkan banner pembatalan. Transaksi batal tidak dihitung di omzet, dashboard, maupun laporan.
- **Retur sebagian (khusus admin)**: retur per item dengan jumlah sampai sisa yang belum diretur, wajib alasan, stok otomatis bertambah, alokasi diskon/PPN proporsional, dan riwayat retur lengkap. Bila seluruh barang diretur, total refund pas sama dengan total transaksi. Transaksi yang sudah punya retur tidak bisa di-void; transaksi batal tidak bisa diretur.
- **Tukar barang (khusus admin)**: form **Tukar Barang** di detail transaksi mencatat retur barang lama + membuat transaksi pengganti dalam satu transaksi database. Barang lama dipilih per qty (dibatasi sisa yang bisa diretur) dan barang pengganti dipilih dari produk aktif dengan harga saat ini. Transaksi pengganti ditautkan lewat `transactions.exchange_of_transaction_id`, dibayar dengan metode Tunai/QRIS/Transfer/Kartu (tunai divalidasi ≥ total pengganti), dan ditampilkan sebagai tautan "Tukar dari / Sudah ditukar ke" di detail transaksi serta struk. Bila salah satu langkah gagal, seluruh perubahan (retur, stok, transaksi baru) dibatalkan.
- Struk siap cetak ukuran 80mm (`@media print`) dengan tombol cetak browser; transaksi batal diberi tanda **DIBATALKAN**.

### Laporan Penjualan (Admin)
- Ringkasan omzet, laba kotor, margin, **beban operasional**, **laba bersih** (laba kotor − beban), jumlah transaksi, item terjual, modal terjual, dan rata-rata nilai transaksi.
- Rincian penjualan kotor, total diskon, total PPN, total retur, dan modal terjual; laba kotor dihitung dari penjualan bersih setelah diskon dan retur dikurangi modal (pajak tidak dihitung sebagai laba).
- Rincian **beban operasional per kategori** pada periode terpilih (dengan tautan ke halaman Beban).
- Grafik penjualan harian (hingga 31 hari terakhir dari periode).
- **Tipe pesanan**: ringkasan jumlah transaksi dan omzet per tipe (**Dine-in**, **Takeaway**, **Delivery**) pada periode terpilih.
- **Penjualan per kategori produk**: omzet, porsi persen, jumlah item, dan laba tiap kategori berdasarkan snapshot kategori pada item transaksi (barang tanpa kategori masuk "Tanpa kategori"); retur mengurangi omzet/item/laba kategori terkait.
- Produk terlaris (qty, omzet, dan laba sudah dikurangi retur pada periode), penjualan per kasir, rincian metode pembayaran (dihitung dari `transaction_payments`, kas tunai dikurangi kembalian, retur mengurangi metode terkait), dan rincian harian.
- Preset periode: Hari ini, 7 hari, 30 hari, Bulan ini, atau rentang tanggal bebas (maks. 1 tahun).
- Ekspor rincian item terjual ke CSV (termasuk metode pembayaran, **kategori produk**, diskon item, modal, dan laba; BOM UTF-8 agar rapi di Excel). Baris yang diretur dikurangi qty, diskon, subtotal, dan labanya; barang yang diretur penuh tidak muncul.
- **Laporan Arus Kas (menu Arus Kas)**: ringkasan kas masuk tunai (tunai diterima − kembalian), kas masuk non-tunai, refund tunai vs non-tunai, beban operasional (dengan pisahan tunai vs non-tunai), dan arus kas setelah beban; rincian per hari (31 hari terakhir bila periode lebih panjang), penerimaan per metode, dan beban per kategori untuk periode yang sama. Retur dari transaksi tunai/gabungan mengurangi kas tunai, retur non-tunai mengurangi metode asalnya; transaksi void tidak dihitung.
- Transaksi yang dibatalkan tidak masuk ke perhitungan laporan; retur mengurangi omzet, penjualan kotor, diskon, PPN, modal, item terjual, penjualan harian, dan angka dashboard.

### Pengaturan Toko (Admin)
- Halaman **Pengaturan** untuk mengubah nama toko, alamat, nomor telepon, teks footer struk, **PPN default**, serta aturan **poin pelanggan** (belanja per 1 poin & nilai tukar poin).
- Pengaturan langsung dipakai di struk cetak, halaman login, judul & nama toko di sidebar, serta nilai awal PPN di layar kasir.
- Disertai pratinjau struk mini di halaman pengaturan.

### Manajemen Stok (Admin)
- Halaman **Stok** berisi riwayat penyesuaian stok dengan pencarian produk dan ringkasan total masuk/keluar.
- Form penyesuaian: **Tambah stok** (restock), **Kurangi stok** (rusak/hilang), atau **Set stok** (stok opname), dengan alasan dan catatan.
- Stok produk diperbarui secara atomik (`lockForUpdate`), perubahan tercatat lengkap: stok sebelum, perubahan (+/-), stok sesudah, alasan, petugas, dan waktu. Perubahan stok lewat form edit produk juga dicatat otomatis di riwayat penyesuaian stok (alasan "Lainnya").
- **Impor / ekspor stok massal (CSV)**: tombol **Ekspor CSV** mengunduh semua produk (`sku, nama, stok, stok_minimum`) dan file yang sama bisa dipakai sebagai template impor. Impor mencocokkan produk berdasarkan `sku` dan menetapkan `stok` baru; semua baris divalidasi lebih dulu (SKU dikenal, stok bilangan bulat 0–1.000.000, tanpa SKU ganda/kosong, header wajib `sku` & `stok`) sehingga bila ada satu baris salah tidak ada stok yang berubah. Setiap stok yang berubah dicatat sebagai penyesuaian stok beralasan **Impor massal**, baris yang stoknya sama dilewati.
- Validasi: pengurangan tidak boleh melebihi stok, penyesuaian tanpa perubahan ditolak.
- Produk yang punya riwayat penyesuaian stok tidak dapat dihapus (nonaktifkan saja).

### Tutup Kasir / Cash Closing (Admin)
- Halaman **Tutup Kasir** untuk mencocokkan uang fisik di laci dengan penjualan tunai, retur, dan beban tunai pada tanggal terpilih.
- Ringkasan otomatis: penjualan tunai, beban tunai (beban operasional metode Tunai **dan pembayaran supplier tunai**), retur tunai (dari transaksi tunai), dan penjualan non-tunai (tidak masuk laci).
- Form tutup kasir: kas awal, kas dihitung fisik, catatan; pratinjau kas seharusnya & selisih langsung (Alpine.js).
- Server menghitung `kas seharusnya = kas awal + penjualan tunai - retur tunai - beban tunai - pembayaran supplier tunai` dan menyimpan selisih (sesuai/lebih/kurang).
- Satu tanggal hanya bisa ditutup sekali; transaksi void tidak dihitung; riwayat tutup kasir dengan pencarian tanggal lewat pemilih tanggal.
- Navigasi sidebar admin mendapat menu **Tutup Kasir**.

### Beban Operasional (Admin)
- Halaman **Beban** (sidebar admin) untuk mencatat pengeluaran operasional: tanggal, kategori (**Listrik**, **Sewa tempat**, **Gaji karyawan**, **Bahan baku**, **Transportasi**, **Perlengkapan**, **Lainnya**), deskripsi, jumlah, **metode pembayaran** (Tunai/QRIS/Transfer/Kartu), dan catatan opsional.
- Daftar beban dengan pencarian deskripsi, filter kategori, metode pembayaran, dan rentang tanggal, ringkasan jumlah catatan, total rupiah, serta pisahan tunai/non-tunai; pagination; tambah, edit, dan hapus beban.
- Total beban pada periode yang sama dipakai di **Laporan Penjualan** (mengurangi laba kotor menjadi **laba bersih**) dan di **Laporan Arus Kas** (beban per hari & per kategori, arus kas setelah beban, rincian tunai vs non-tunai).
- Beban ber-metode **Tunai** mengurangi kas laci pada **Tutup Kasir** tanggal tersebut; beban non-tunai (QRIS/Transfer/Kartu) tidak dihitung di laci.
- Navigasi sidebar admin mendapat menu **Beban**.

### Demo Data
- `ProductSeeder`: 8 produk contoh dari beberapa kategori, master kategorinya, serta contoh grup varian & tambahan (**Ukuran**, **Gula**, **Tambahan Kopi**, **Topping**).
- `DemoTransactionSeeder`: transaksi contoh 7 hari terakhir agar dashboard dan laporan langsung terisi.
- `DemoExpenseSeeder`: 5 contoh beban operasional (listrik/QRIS, bahan/transfer, transport, perlengkapan, lainnya) agar laba bersih, arus kas, dan beban tunai langsung terisi.
- `DemoTableSeeder`: 10 meja contoh (kapasitas 2–8 kursi) agar pemilih meja di kasir langsung terisi.
- `DemoOpenBillSeeder`: 2 contoh pesanan terbuka (Meja 5 & Meja 9) beserta tiket dapurnya (satu sudah berstatus **Dimasak**) agar layar kasir dan layar dapur langsung terisi.
- `DemoReservationSeeder`: 3 contoh reservasi hari ini (Siti Rahma di Meja 2 sudah **Duduk**, Budi Santoso di Meja 5 dan Andi Wijaya di Meja 7 masih **Dipesan**) agar halaman Reservasi langsung terisi.
- `DatabaseSeeder`: membuat akun admin demo lalu menjalankan seluruh seeder di atas secara berurutan.

## Tangkapan Layar

| Login | Kasir |
|---|---|
| ![Login](docs/screenshots/01-login.png) | ![Kasir](docs/screenshots/03-kasir.png) |

| Produk | Riwayat Transaksi |
|---|---|
| ![Produk](docs/screenshots/04-produk.png) | ![Riwayat transaksi](docs/screenshots/05-riwayat-transaksi.png) |

| Detail Transaksi | Struk 80mm |
|---|---|
| ![Detail transaksi](docs/screenshots/06-detail-transaksi.png) | ![Struk](docs/screenshots/07-struk.png) |

| Laporan Penjualan | Pengguna (Admin) |
|---|---|
| ![Laporan](docs/screenshots/08-laporan.png) | ![Pengguna](docs/screenshots/10-pengguna.png) |

| Penyesuaian Stok | Pengaturan Toko |
|---|---|
| ![Stok](docs/screenshots/11-stok.png) | ![Pengaturan](docs/screenshots/12-pengaturan.png) |

| Tutup Kasir | Reservasi Meja |
|---|---|
| ![Tutup Kasir](docs/screenshots/13-tutup-kasir.png) | ![Reservasi](docs/screenshots/14-reservasi.png) |

| Layar Dapur (KDS) | Master Meja |
|---|---|
| ![Dapur](docs/screenshots/15-dapur.png) | ![Meja](docs/screenshots/16-meja.png) |

| Cetak QR Meja | Pesan Mandiri Pelanggan |
|---|---|
| ![QR Meja](docs/screenshots/17-qr-meja.png) | ![Pesan mandiri](docs/screenshots/18-pesan-mandiri.png) |

| Kasir: Pilih Varian & Tambahan | Varian & Tambahan (Admin) |
|---|---|
| ![Kasir varian](docs/screenshots/19-kasir-varian.png) | ![Varian & tambahan](docs/screenshots/21-varian-tambahan.png) |

| Pelanggan / Member | Detail Pelanggan & Poin |
|---|---|
| ![Pelanggan](docs/screenshots/22-pelanggan.png) | ![Detail pelanggan](docs/screenshots/23-detail-pelanggan.png) |

| Voucher Promo | Kategori Produk |
|---|---|
| ![Voucher](docs/screenshots/24-voucher.png) | ![Kategori](docs/screenshots/20-kategori.png) |

| Supplier | Pembelian |
|---|---|
| ![Supplier](docs/screenshots/25-supplier.png) | ![Pembelian](docs/screenshots/26-pembelian.png) |

| Detail Pembelian & Hutang | Arus Kas |
|---|---|
| ![Detail pembelian](docs/screenshots/27-detail-pembelian.png) | ![Arus kas](docs/screenshots/30-arus-kas.png) |

| Audit Log | Backup Data |
|---|---|
| ![Audit log](docs/screenshots/28-audit-log.png) | ![Backup](docs/screenshots/29-backup.png) |

![Kasir mobile](docs/screenshots/09-kasir-mobile.png)

## Arsitektur

![Arsitektur POS](docs/architecture.svg)

Alur ringkas:

1. Browser memuat halaman Blade + Tailwind CSS + Alpine.js melalui nginx (`:8081`).
2. nginx meneruskan permintaan PHP ke `app` (PHP-FPM 8.4) via FastCGI.
3. Middleware auth & role memeriksa sesi dan hak akses (admin/kasir).
4. Form Request memvalidasi & merapikan input; controller tipis memanggil service (`app/Services`) yang memproses aturan bisnis dan berkomunikasi dengan PostgreSQL 17.
5. Kasir memakai transaksi database + row lock untuk menjaga stok tetap konsisten.
6. Service `scheduler` menjalankan jadwal Laravel (backup harian).

## Teknologi

| Komponen | Versi / Pilihan |
|---|---|
| Backend | Laravel 13, PHP 8.4-FPM |
| Database | PostgreSQL 17 (produksi/dev), SQLite in-memory (test) |
| Frontend | Blade, Tailwind CSS 4, Alpine.js 3, Vite 8 |
| Web server | nginx 1.27 alpine |
| Kontainer | Docker Compose (`app`, `scheduler`, `nginx`, `db`) |
| Testing | PHPUnit via `php artisan test` |

## Skema Database

| Tabel | Kolom penting | Keterangan |
|---|---|---|
| `users` | `name`, `email`, `password`, `role` (`admin` / `kasir`), `active` | Akun pengguna aplikasi; `active=false` tidak bisa login |
| `products` | `sku` (unik), `name`, `category`, `price`, `cost`, `stock`, `stock_alert`, `is_active` | Katalog produk; harga dalam rupiah |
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
| `customers` | `name`, `phone` (unik, nullable), `email`, `note`, `points` | Pelanggan/member dan saldo poin |
| `vouchers` | `code` (unik), `name`, `type` (`nominal`/`percent`), `value`, `min_spend`, `max_discount`, `starts_at`, `ends_at`, `usage_limit`, `used_count`, `is_active` | Voucher promo |
| `suppliers` | `name` (unik), `phone`, `address`, `note`, `is_active` | Pemasok barang |
| `purchases` | `code` (unik `PO-…`), `supplier_id`, `user_id`, `status` (`ordered`/`received`/`cancelled`), `ordered_at`, `due_date`, `received_at`, `received_by`, `total`, `paid_amount`, `note` | Pesanan pembelian & hutang supplier |
| `purchase_items` | `purchase_id`, `product_id`, `product_name`, `qty`, `cost`, `subtotal` | Barang dalam pembelian |
| `purchase_payments` | `purchase_id`, `user_id`, `paid_at`, `amount`, `payment_method`, `note` | Pembayaran hutang supplier |
| `activity_logs` | `user_id`, `action`, `subject_type`/`subject_id`, `description`, `properties` (JSON), `ip_address`, `created_at` | Audit log aksi sensitif |

Kolom tambahan: `transactions.customer_id`, `points_earned`, `points_redeemed`, `points_discount`, `voucher_id`, `voucher_code`, `voucher_discount` (potongan poin & voucher sudah termasuk di `transactions.discount`); kolom JSON `modifiers` pada `transaction_items`, `open_bill_items`, dan `kitchen_ticket_items`.
| `transaction_returns` | `transaction_id`, `user_id`, `reason`, `gross_amount`, `discount_share`, `tax_share`, `refund_total`, `cost_total` | Header retur sebagian per transaksi |
| `transaction_return_items` | `transaction_return_id`, `transaction_item_id`, `product_id`, `product_name`, `price`, `cost`, `qty`, `subtotal`, `discount_share` | Rincian barang yang diretur beserta porsi diskon itemnya |
| `settings` | `key` (unik), `value` | Pengaturan toko: nama, alamat, telepon, footer struk, PPN default |
| `stock_adjustments` | `product_id`, `user_id`, `qty_before`, `qty_change`, `qty_after`, `reason`, `note` | Riwayat penyesuaian stok |
| `cash_closings` | `date` (unik), `user_id`, `opening_cash`, `cash_sales`, `cash_refunds`, `cash_expenses`, `expected_cash`, `counted_cash`, `difference`, `note` | Hasil tutup kasir per tanggal (termasuk beban tunai) |
| `expenses` | `date` (index), `category`, `description`, `amount`, `payment_method`, `note`, `user_id` | Beban operasional toko (listrik, sewa, gaji, bahan, dll.) beserta metode pembayarannya |

Migrasi tambahan:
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
- `create_suppliers_table` & `create_purchases_table` — supplier, pembelian, item pembelian, dan pembayaran hutang.
- `create_vouchers_table` & `add_voucher_to_transactions_table` — voucher promo dan kolom voucher di transaksi.

## Peran & Hak Akses

| Aksi | Admin | Kasir |
|---|---|---|
| Login / logout | ✅ | ✅ |
| Lihat dashboard | ✅ | ✅ |
| Transaksi di kasir, pesanan terbuka (simpan/buka/pindah meja/hapus) | ✅ | ✅ |
| Kelola meja (tambah/edit/hapus) | ✅ | ❌ (403) |
| Reservasi meja (tambah/ubah/dudukkan/selesai/batalkan) | ✅ | ✅ |
| Layar dapur: lihat tiket, ubah status, cetak tiket dapur | ✅ | ✅ |
| Lihat daftar produk | ✅ | ✅ |
| Tambah / edit / hapus produk | ✅ | ❌ (403) |
| Kelola pengguna (tambah/edit/hapus/nonaktifkan) | ✅ | ❌ (403) |
| Lihat riwayat transaksi | semua | miliknya sendiri |
| Lihat detail & cetak struk | semua | miliknya sendiri |
| Batalkan transaksi (void) | ✅ | ❌ (403) |
| Retur sebagian barang | ✅ | ❌ (403) |
| Tukar barang (retur + transaksi pengganti) | ✅ | ❌ (403) |
| Penyesuaian stok, riwayat, impor/ekspor CSV | ✅ | ❌ (403) |
| Beban operasional (tambah/edit/hapus/filter/metode pembayaran) | ✅ | ❌ (403) |
| Pengaturan toko | ✅ | ❌ (403) |
| Tutup kasir (cash closing) | ✅ | ❌ (403) |
| Laporan penjualan, arus kas & ekspor CSV | ✅ | ❌ (403) |
| Lihat & tambah pelanggan, pakai member/poin/voucher di kasir | ✅ | ✅ |
| Ubah / hapus pelanggan | ✅ | ❌ (403) |
| Kelola kategori, varian & tambahan, voucher | ✅ | ❌ (403) |
| Supplier, pembelian, terima barang, bayar hutang | ✅ | ❌ (403) |
| Audit log & backup | ✅ | ❌ (403) |

Catatan: halaman pesan mandiri pelanggan `/order/{token}` bersifat **publik** (tanpa login, hanya dengan token QR meja aktif), form login publik untuk tamu, dan form register hanya terbuka saat belum ada pengguna (atau bila `POS_ALLOW_REGISTRATION=true`).

## Instalasi

### Opsi A — Docker (disarankan)

Prasyarat: Docker + Docker Compose, Node.js 22 + npm (untuk build aset Vite di host), Git.

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos

cp .env.example .env

docker compose up -d --build

# Install dependency PHP di dalam container
docker compose exec -T app composer install

# Generate key aplikasi, migrasi, dan isi data demo
docker compose exec -T app php artisan key:generate
docker compose exec -T app php artisan migrate --seed --force

# Build aset frontend di host
npm install
npm run build
```

Buka **http://localhost:8081**.

> Setiap kali menarik update (`git pull`), jalankan lagi `php artisan migrate` di container dan `npm run build` di host — JavaScript layar kasir & pesan QR ada di bundle Vite (`resources/js/pages`).

Service Docker:

| Service | Image | Port host | Keterangan |
|---|---|---|---|
| `nginx` | nginx:1.27-alpine | `8081` | Web server, root di `public/` |
| `app` | Dockerfile lokal | – | PHP-FPM 8.4, port 9000 internal |
| `scheduler` | Dockerfile lokal | – | `php artisan schedule:work` (backup harian otomatis) |
| `db` | postgres:17-alpine | `5433` | Database `laravel`, user `laravel` |

> Port `8080` dan `5432` sengaja dihindari agar tidak bentrok dengan stack lain. Health check tersedia di `/up`.

Koneksi database dari host:

```bash
psql -h localhost -p 5433 -U laravel -d laravel   # password: secret
```

Perintah artisan lain:

```bash
docker compose exec -T app php artisan test
docker compose exec -T app php artisan route:list
docker compose exec -T app composer <command>
```

Menghentikan stack:

```bash
docker compose down          # data tetap tersimpan di volume pgdata
docker compose down -v       # hapus data database juga
```

### Opsi B — Tanpa Docker (lokal)

Prasyarat: PHP 8.4 dengan ekstensi `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `zip`, `bcmath`, `pcntl`; Composer 2; PostgreSQL 17; Node.js 22 + npm.

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos

composer install
cp .env.example .env
php artisan key:generate
```

Sesuaikan koneksi database di `.env`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret
```

Lalu:

```bash
php artisan migrate --seed
npm install
npm run build
php artisan serve --port=8081
```

Atau jalankan mode pengembangan: `composer run dev` (server + Vite).

## Akun Demo & Data Seeder

Setelah `php artisan migrate --seed` (atau `db:seed`):

| Peran | Email | Password |
|---|---|---|
| Admin | `admin@pos.test` | `password` |

- Akun kasir baru dibuat admin lewat menu **Pengguna** (pendaftaran publik tertutup setelah ada pengguna).
- Seeder produk: `php artisan db:seed --class=ProductSeeder`
- Seeder transaksi contoh 7 hari: `php artisan db:seed --class=DemoTransactionSeeder`
- Seeder beban contoh: `php artisan db:seed --class=DemoExpenseSeeder`
- Seeder meja contoh: `php artisan db:seed --class=DemoTableSeeder`
- Seeder pesanan terbuka contoh: `php artisan db:seed --class=DemoOpenBillSeeder`
- Seeder reservasi contoh: `php artisan db:seed --class=DemoReservationSeeder`
- Semua seeder sekaligus: `php artisan db:seed`

> Ganti password akun demo sebelum dipakai di lingkungan nyata.

## Daftar Rute

| Method | URI | Nama | Akses |
|---|---|---|---|
| GET | `/` | `home` | publik (redirect dashboard/login) |
| GET | `/login` | `login` | guest |
| POST | `/login` | `login.store` | guest |
| GET | `/register` | `register` | guest |
| POST | `/register` | `register.store` | guest |
| POST | `/logout` | `logout` | auth |
| GET | `/dashboard` | `dashboard` | auth |
| GET | `/kasir` | `kasir` | auth |
| POST | `/kasir` | `kasir.store` | auth |
| POST | `/kasir/open-bills` | `kasir.open-bills.store` | auth |
| DELETE | `/kasir/open-bills/{openBill}` | `kasir.open-bills.destroy` | auth |
| POST | `/kasir/open-bills/{openBill}/move` | `kasir.open-bills.move` | auth |
| POST | `/kasir/open-bills/{openBill}/merge` | `kasir.open-bills.merge` | auth |
| POST | `/kasir/open-bills/{openBill}/split` | `kasir.open-bills.split` | auth |
| GET | `/tables` | `tables.index` | admin |
| POST | `/tables` | `tables.store` | admin |
| PUT/PATCH | `/tables/{table}` | `tables.update` | admin |
| DELETE | `/tables/{table}` | `tables.destroy` | admin |
| GET | `/tables/{table}/qr` | `tables.qr` | admin |
| GET | `/order/{token}` | `self-order.show` | publik (token QR) |
| GET | `/order/{token}/status` | `self-order.status` | publik (token QR) |
| POST | `/order/{token}` | `self-order.store` | publik (token QR) |
| POST | `/order/{token}/cancel` | `self-order.cancel` | publik (token QR) |
| GET | `/reservations` | `reservations.index` | auth |
| POST | `/reservations` | `reservations.store` | auth |
| PUT/PATCH | `/reservations/{reservation}` | `reservations.update` | auth |
| POST | `/reservations/{reservation}/seat` | `reservations.seat` | auth |
| POST | `/reservations/{reservation}/complete` | `reservations.complete` | auth |
| POST | `/reservations/{reservation}/cancel` | `reservations.cancel` | auth |
| GET | `/kitchen` | `kitchen.index` | auth |
| GET | `/kitchen/feed` | `kitchen.feed` | auth |
| POST | `/kitchen/tickets/{kitchenTicket}/status` | `kitchen.status` | auth |
| GET | `/kitchen/tickets/{kitchenTicket}/print` | `kitchen.print` | auth |
| GET | `/products` | `products.index` | auth |
| GET | `/products/create` | `products.create` | admin |
| POST | `/products` | `products.store` | admin |
| GET | `/products/{product}/edit` | `products.edit` | admin |
| PUT/PATCH | `/products/{product}` | `products.update` | admin |
| DELETE | `/products/{product}` | `products.destroy` | admin |
| GET | `/transactions` | `transactions.index` | auth (kasir: milik sendiri) |
| GET | `/transactions/{transaction}` | `transactions.show` | auth (kasir: milik sendiri) |
| GET | `/transactions/{transaction}/receipt` | `transactions.receipt` | auth (kasir: milik sendiri) |
| POST | `/transactions/{transaction}/void` | `transactions.void` | admin |
| POST | `/transactions/{transaction}/returns` | `transactions.returns.store` | admin |
| POST | `/transactions/{transaction}/exchange` | `transactions.exchange` | admin |
| GET | `/stock-adjustments` | `stock-adjustments.index` | admin |
| GET | `/stock-adjustments/create` | `stock-adjustments.create` | admin |
| POST | `/stock-adjustments` | `stock-adjustments.store` | admin |
| GET | `/stock-adjustments/export` | `stock-adjustments.export` | admin |
| POST | `/stock-adjustments/import` | `stock-adjustments.import` | admin |
| GET | `/reports` | `reports.index` | admin |
| GET | `/reports/export` | `reports.export` | admin |
| GET | `/reports/cash-flow` | `reports.cash-flow` | admin |
| GET | `/customers` | `customers.index` | auth |
| GET | `/customers/search` | `customers.search` | auth (JSON) |
| POST | `/customers` | `customers.store` | auth (form / JSON) |
| GET | `/customers/{customer}` | `customers.show` | auth |
| GET/PUT/DELETE | `/customers/{customer}[/edit]` | `customers.edit` / `update` / `destroy` | admin |
| GET | `/vouchers/check` | `vouchers.check` | auth (JSON) |
| GET/POST | `/vouchers` | `vouchers.index` / `store` | admin |
| GET/PUT/DELETE | `/vouchers/{voucher}[/edit]` | `vouchers.edit` / `update` / `destroy` | admin |
| GET/POST/PUT/DELETE | `/categories[/{category}]` | `categories.*` | admin |
| GET/POST/PUT/DELETE | `/modifier-groups[/{modifier_group}][/create\|/edit]` | `modifier-groups.*` | admin |
| GET/POST/PUT/DELETE | `/suppliers[/{supplier}]` | `suppliers.*` | admin |
| GET/POST | `/purchases[/create]` | `purchases.index` / `create` / `store` | admin |
| GET | `/purchases/{purchase}` | `purchases.show` | admin |
| POST | `/purchases/{purchase}/receive` | `purchases.receive` | admin |
| POST | `/purchases/{purchase}/cancel` | `purchases.cancel` | admin |
| POST | `/purchases/{purchase}/payments` | `purchases.payments.store` | admin |
| GET | `/activity-logs` | `activity-logs.index` | admin |
| GET/POST | `/backups` | `backups.index` / `store` | admin |
| GET | `/backups/{name}` | `backups.download` | admin |
| GET | `/expenses` | `expenses.index` | admin |
| GET | `/expenses/create` | `expenses.create` | admin |
| POST | `/expenses` | `expenses.store` | admin |
| GET | `/expenses/{expense}/edit` | `expenses.edit` | admin |
| PUT/PATCH | `/expenses/{expense}` | `expenses.update` | admin |
| DELETE | `/expenses/{expense}` | `expenses.destroy` | admin |
| GET | `/cash-closings` | `cash-closings.index` | admin |
| POST | `/cash-closings` | `cash-closings.store` | admin |
| GET | `/users` | `users.index` | admin |
| GET | `/users/create` | `users.create` | admin |
| POST | `/users` | `users.store` | admin |
| GET | `/users/{user}/edit` | `users.edit` | admin |
| PUT/PATCH | `/users/{user}` | `users.update` | admin |
| DELETE | `/users/{user}` | `users.destroy` | admin |
| GET | `/settings` | `settings.edit` | admin |
| PUT | `/settings` | `settings.update` | admin |
| GET | `/up` | – | health check |

`POST /kasir` menerima JSON (field `order_*` & `open_bill_id` opsional):

```json
{
  "items": [
    { "product_id": 1, "qty": 2, "discount": 3000, "note": "Tanpa es" },
    { "product_id": 3, "qty": 1 }
  ],
  "cash": 100000,
  "payment_method": "cash",
  "discount": 5000,
  "tax_rate": 11,
  "order_type": "dine_in",
  "table_number": "5",
  "customer_name": "Budi",
  "order_note": "Cepat ya",
  "open_bill_id": null
}
```

`POST /kasir/open-bills` menerima JSON (tanpa pembayaran; `open_bill_id` diisi untuk mengubah pesanan yang sudah ada):

```json
{
  "open_bill_id": null,
  "order_type": "dine_in",
  "table_number": "5",
  "customer_name": "Budi",
  "note": "Satu tanpa gula",
  "items": [{ "product_id": 1, "qty": 2, "discount": 0, "note": "Tanpa gula" }]
}
```

`POST /kasir/open-bills/{openBill}/merge` menggabungkan pesanan lain ke `openBill` (tujuan), dengan body `{ "source_bill_id": 12 }`. Respons: `open_bill` (tujuan setelah digabung) dan `removed_bill_id`.

`POST /kasir/open-bills/{openBill}/split` memisahkan item ke pesanan baru, dengan body:

```json
{
  "items": [{ "open_bill_item_id": 7, "qty": 1 }]
}
```

Respons: `open_bill` (pesanan asal, sisa item) dan `split_bill` (pesanan baru hasil pisah).

Mode **split payment** (tanpa `cash`/`payment_method`):

```json
{
  "items": [{ "product_id": 1, "qty": 2 }],
  "payments": [
    { "method": "cash", "amount": 20000 },
    { "method": "qris", "amount": 19960 }
  ],
  "discount": 0,
  "tax_rate": 11
}
```

- Mode lama tetap didukung: `payment_method` (`cash` default, `qris`, `transfer`, `card`) + `cash`. Untuk non-tunai, `cash` di server otomatis disamakan dengan total dan `change` menjadi 0.
- `payments` berisi satu atau lebih `{ method, amount }` (min. 1). Total pembayaran harus ≥ total belanja; total non-tunai tidak boleh > total; kelebihan menjadi `change` dan hanya boleh berasal dari tunai.
- `transactions.payment_method` bernilai `mixed` (`Gabungan`) bila ada lebih dari satu metode pembayaran.
- `discount` opsional (nominal rupiah, tidak boleh melebihi subtotal setelah diskon item); `tax_rate` opsional 0–100 (persen PPN dari subtotal setelah diskon item dan diskon transaksi).
- `items[].modifier_ids` opsional (ID opsi varian/tambahan); harga baris = harga produk + total harga opsi. `customer_id`, `redeem_points`, dan `voucher_code` opsional untuk member, tukar poin, dan voucher.
- `items[].discount` opsional (nominal rupiah per baris item, tidak boleh melebihi `price × qty` baris tersebut). Bila produk yang sama dikirim beberapa kali, qty dan diskonnya digabung. Kolom `transactions.discount` menyimpan total diskon (diskon item + diskon transaksi).

Respons sukses berisi `id`, `receipt_no`, `date`, `items` (termasuk `discount` dan `net_subtotal`), `subtotal`, `discount`, `tax_rate`, `tax`, `total`, `cash`, `change`, `payment_method`, `payment_method_label`, `payments` (daftar `method`, `method_label`, `amount`), dan `receipt_url`.

## Pengujian

```bash
php artisan test
```

Saat ini: **228 test lulus (1.658 assertion)**, memakai SQLite in-memory (`phpunit.xml`), mencakup:

- `tests/Feature/AuthTest.php` — proteksi guest, register (pengguna pertama jadi admin, tertutup setelahnya), login/logout, kredensial salah, rate limit login.
- `tests/Feature/ProductTest.php` — akses kasir vs admin, CRUD produk, filter kategori (termasuk gabung pencarian), proteksi hapus produk bertransaksi.
- `tests/Feature/KasirTest.php` — halaman kasir, transaksi + potong stok, snapshot kategori produk pada item, nomor struk berurutan, stok kurang, item duplikat, tunai kurang, produk nonaktif, metode pembayaran, split payment (validasi total/kembalian/non-tunai), diskon & PPN, validasi.
- `tests/Feature/TransactionHistoryTest.php` — isolasi transaksi per kasir, akses admin, filter tanggal/struk, ringkasan filter.
- `tests/Feature/ReportTest.php` — otorisasi laporan, ringkasan omzet/laba/margin, kotor/diskon/PPN, produk terlaris & kategori produk (memakai snapshot kategori, dikurangi retur), per kasir, rincian metode pembayaran termasuk split payment & kembalian, ekspor CSV (termasuk kategori & pengurangan barang yang diretur), periode default & validasi tanggal.
- `tests/Feature/RestaurantOrderTest.php` — tipe pesanan dine-in/takeaway/delivery, nomor meja & nama pelanggan, catatan pesanan & catatan item (tersimpan, tampil di struk/detail), validasi tipe pesanan, cek stok lintas baris produk sama, simpan/buka/lunasi pesanan terbuka (stok baru berkurang saat dibayar), update & hapus pesanan terbuka, validasi diskon, ringkasan tipe pesanan di laporan.
- `tests/Feature/DiningTableTest.php` — CRUD meja khusus admin, validasi nomor unik & kapasitas, ringkasan terisi/kosong, **denah meja** (grid kartu: status kosong/terisi/nonaktif, kode & pemesan pesanan terbuka, reservasi hari ini aktif beserta jam/nama/status, reservasi batal/besok/nonaktif tidak tampil, hitungan ringkasan terpesan & reservasi), kewajiban meja aktif saat master meja diatur (dine-in wajib meja, takeaway bebas), validasi meja pada penjualan langsung, pemilih meja di layar kasir, pindah meja (tiket dapur ikut pindah, meja terisi & meja tak dikenal ditolak), larangan hapus/ganti nomor meja yang masih terisi, dan kompatibilitas teks bebas saat master meja kosong.
- `tests/Feature/TableReservationTest.php` — akses reservasi untuk admin & kasir, tambah reservasi (meja nonaktif & field wajib ditolak), bentrok slot 90 menit per meja (tepi 90 menit boleh, meja lain boleh, reservasi batal tidak memblokir), ubah reservasi hanya saat Dipesan (abaikan diri sendiri saat cek bentrok), dudukkan tamu → status Duduk + prefill meja & nama di layar kasir (meja tak dikenal diabaikan, tidak bisa dudukkan dua kali, meja nonaktif ditolak), selesai hanya setelah duduk, batal hanya sebelum duduk, larangan ganti nomor/hapus meja dengan reservasi aktif, dan filter tanggal/status.
- `tests/Feature/SelfOrderTest.php` — halaman pesan mandiri per token meja (tanpa login, token salah/meja nonaktif 404), kirim pesanan menjadi pesanan terbuka `source=qr` + tiket dapur tanpa memotong stok, pelunasan oleh kasir menautkan tiket & mengurangi stok, pesanan kedua dari meja sama menambah ke pesanan QR yang sama, validasi stok kumulatif/produk nonaktif/item kosong, pelacakan status pelanggan (pending → cooking → ready → completed beserta timeline & waktu), jumlah antrian di depan, status setelah dilunasi (`paid=true`) atau dihapus (`paid=false`), pembatalan pesanan oleh pelanggan selama masih Antri (pesanan + tiket terhapus, bisa pesan ulang), penolakan pembatalan setelah dapur memasak, pesanan kasir di meja sama tidak ikut terhapus, dan halaman QR cetak khusus admin (tautan + SVG + tombol cetak, kasir ditolak).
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
- `tests/Feature/VoucherTest.php` — voucher nominal/persen (maks potongan, sebelum PPN), aturan min. belanja/periode/kuota/nonaktif, kombinasi dengan poin, void mengembalikan kuota, endpoint cek, kelola voucher.
- `tests/Feature/DatabaseBackupTest.php` — urutan tabel induk→anak, backup & restore bolak-balik, pembersihan backup lama, file rusak ditolak, unduh khusus admin, jadwal harian.
- `tests/Feature/ExpenseTest.php` — CRUD beban (trim input, validasi, khusus admin), filter pencarian/kategori/metode/tanggal (termasuk tanggal terbalik) & ringkasan tunai vs non-tunai, integrasi ke Laporan Penjualan (beban, laba bersih, beban per kategori), Laporan Arus Kas (beban harian, pisahan tunai/non-tunai, arus kas setelah beban), dan Tutup Kasir (hanya beban tunai yang mengurangi kas seharusnya).

Contoh perintah test tertentu:

```bash
php artisan test --filter=KasirTest
php artisan test --filter=test_admin_can_export_report_csv
```

## Struktur Proyek

```text
pos/
├── app/
│   ├── Console/Commands/{BackupDatabase,RestoreDatabase}.php
│   ├── Http/
│   │   ├── Controllers/          # controller tipis per fitur (Kasir, OpenBill, Purchase, Voucher, ...)
│   │   ├── Requests/<Domain>/    # Form Request per fitur (validasi + normalisasi input)
│   │   │   └── Concerns/MergesCartLines.php
│   │   └── Middleware/{EnsureAdmin,EnsureActive}.php
│   ├── Models/                   # Eloquent model (+ Concerns/HasModifierSnapshot)
│   ├── Services/                 # SaleService, ReturnService, KitchenTicketService, ModifierResolver,
│   │                             # OpenBillService, SelfOrderService, SalesReportService,
│   │                             # CashFlowReportService, DatabaseBackup
│   └── Support/{QrCode,Money,RetryOnDuplicate}.php
├── database/{migrations,factories,seeders}/
├── docs/{architecture.svg,screenshots/}
├── resources/
│   ├── css/app.css
│   ├── js/app.js
│   ├── js/pages/{kasir,self-order}.js   # komponen Alpine layar kasir & pesan QR
│   └── views/                    # Blade per fitur
├── config/pos.php
├── routes/{web,console}.php      # console.php berisi jadwal backup
├── tests/{Feature,Unit}/
├── docker-compose.yml
├── Dockerfile
└── docker/nginx/default.conf
```

## Catatan Teknis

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
- **Impor stok massal**: `StockAdjustmentController::import` memvalidasi seluruh baris CSV lebih dulu (header `sku` & `stok`, SKU dikenal, bilangan bulat 0–1.000.000, tanpa duplikat), lalu dalam satu transaksi database mengunci produk (`lockForUpdate`), memperbarui stok, dan mencatat `stock_adjustments` beralasan `import`. Ekspor CSV menyertakan BOM UTF-8 dan bisa dipakai ulang sebagai template.
- **Ekspor CSV laporan**: selain diskon item dan kategori produk, baris ekspor dikurangi qty/diskon/subtotal barang yang diretur (berdasarkan `transaction_return_items` pada periode yang sama); barang yang diretur penuh dilewati.
- **Laporan per kategori & produk terlaris**: `ReportController` mengelompokkan item per snapshot kategori (`product_category`, fallback kategori produk, lalu "Tanpa kategori") dan mengurangi retur pada periode berdasarkan `transaction_return_items`; produk yang seluruhnya diretur hilang dari daftar terlaris. Porsi kategori = omzet kategori / total omzet kategori.
- **Arus kas**: dihitung dari `transaction_payments` (tunai − kembalian; non-tunai), dikurangi `transaction_returns.refund_total` per metode asal (transaksi `cash`/`mixed` → tunai), dan tidak memasukkan transaksi void. Angka tunai bersih selaras dengan perhitungan tutup kasir.
- **Beban operasional**: disimpan di tabel `expenses` dengan `payment_method` (Tunai/QRIS/Transfer/Kartu, default `cash`); totalnya pada rentang tanggal laporan mengurangi laba kotor menjadi `laba bersih = laba kotor - beban` dan mengurangi arus kas menjadi `setelah beban = penerimaan - refund - beban`. Arus kas memisahkan `cash_expenses` dan `non_cash_expenses` (untuk info); hanya beban tunai yang mengurangi kas laci pada tutup kasir. Kolom `date` di-cast `date` (Eloquent menyimpan `Y-m-d 00:00:00` di SQLite), jadi seluruh query filter memakai `whereDate()` agar batas tanggal pertama/terakhir tetap ikut terhitung di SQLite maupun PostgreSQL. Beban tidak dihitung untuk tanggal di luar periode laporan.
- **Form Request & service**: validasi input ada di `app/Http/Requests/<Domain>` (normalisasi di `prepareForValidation`, pembentukan data di method seperti `productData()`), sedangkan aturan bisnis yang bergantung pada state database (stok, hutang, bentrok reservasi) ada di service/controller. Controller berukuran kecil dan hanya mengatur alur request → service → response.
- **Retry nomor dokumen**: `App\Support\RetryOnDuplicate::transaction()` mengulang pembuatan nomor struk/PO/pesanan/tiket hingga 5 kali bila bentrok unique constraint.
- **Format rupiah**: gunakan directive Blade `@rupiah($nilai)` / `@angka($nilai)` atau `App\Support\Money::rupiah()` di PHP.
- **Modifier**: `ModifierResolver` memvalidasi pilihan terhadap grup aktif produk dan menghasilkan snapshot `{id, group, name, price}`; kunci baris keranjang = produk + catatan + ID modifier terurut.
- **Poin & voucher**: dihitung di `SaleService` dengan urutan diskon item → diskon transaksi → voucher → tukar poin → PPN. Baris pelanggan & voucher dikunci (`lockForUpdate`) agar saldo poin dan kuota aman dari transaksi bersamaan.
- **HPP rata-rata**: saat barang pembelian diterima, `cost` produk = `(stok lama × cost lama + qty × harga beli) / (stok lama + qty)` (stok negatif dianggap 0).
- **Backup**: `DatabaseBackup` mengurutkan tabel induk→anak dari foreign key, menulis JSON terkompresi secara streaming, dan saat restore menghapus data anak→induk lalu menyisipkan ulang dalam satu transaksi, kemudian menyetel ulang sequence PostgreSQL.
- **Demo beban**: `DemoExpenseSeeder` menambah contoh beban beberapa hari terakhir; hanya berjalan bila tabel `expenses` masih kosong.

## Dukung Pengembangan

Jika aplikasi ini membantu usaha Anda, dukungan bisa dikirim lewat Trakteer:

[![Dukung di Trakteer](https://img.shields.io/badge/Trakteer-bali__techsolution-ff5c5c?style=for-the-badge&logo=heart&logoColor=white)](https://trakteer.id/bali_techsolution)

👉 **[https://trakteer.id/bali_techsolution](https://trakteer.id/bali_techsolution)**

Dukungan dipakai untuk biaya server, domain, dan pengembangan fitur baru. Terima kasih!

## Batasan & Rencana Lanjutan

- Belum ada multi-toko/multi-cabang atau sinkronisasi stok antar perangkat.
- Laporan laba memakai snapshot modal; belum ada pencatatan aset/liabilitas untuk neraca sehingga laporan tetap berbasis laba & arus kas.
- Belum ada uji browser end-to-end otomatis (saat ini feature test HTTP + verifikasi manual).
- Retur sebagian belum menyesuaikan poin pelanggan (yang otomatis baru void); pesanan terbuka belum menyimpan pelanggan/member.
- Tukar barang mencatat barang pengganti tanpa pilihan varian (harga dasar); HPP tidak ikut naik untuk tambahan berbayar.
- Layar dapur & status pesanan QR masih memakai polling (belum real-time), dan struk dicetak lewat dialog cetak browser (belum langsung ke printer thermal).
- File backup tersimpan di server yang sama; unduh dan simpan salinan di tempat lain secara berkala.
- Belum ada reservasi meja berulang atau editor denah tata letak bebas; denah meja saat ini berupa grid otomatis yang diurutkan menurut nomor meja.
- Halaman pesan mandiri QR belum punya pembayaran online (pelanggan tetap membayar di kasir); pelanggan baru bisa membatalkan pesanan selama tiket dapur masih Antri, belum bisa mengubah item setelah dikirim.
- Tautan QR mengikuti host yang dipakai saat membuka halaman cetak; bila server diakses lewat `localhost`, QR harus dicetak ulang lewat alamat IP LAN agar bisa dibuka HP pelanggan.
- Satu meja masih bisa punya lebih dari satu pesanan terbuka (mis. tamu tambah pesanan); pemilih meja di kasir menandai meja terisi, dan pindah meja menolak meja yang sudah terpakai.

---

Dibuat dengan ❤️ oleh **Bali Tech Solution** — [dukung di Trakteer](https://trakteer.id/bali_techsolution).

Stack: Laravel 13, PostgreSQL 17, Tailwind CSS 4, Alpine.js.
