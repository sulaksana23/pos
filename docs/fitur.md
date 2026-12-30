# Fitur Lengkap

Dokumen ini berisi deskripsi rinci setiap fitur aplikasi POS. Ringkasannya ada di [README](../README.id.md); tangkapan layar ada di [Galeri](galeri.md).

## Daftar Isi

- [Cabang](#cabang)
- [Navigasi Menu](#navigasi-menu)
- [Autentikasi & Peran](#autentikasi--peran)
- [Manajemen Pengguna (Admin)](#manajemen-pengguna-admin)
- [Dashboard](#dashboard)
- [Kasir (Point of Sale)](#kasir-point-of-sale)
- [Manajemen Meja (Admin)](#manajemen-meja-admin)
- [Pesanan Restoran (Dine-in / Takeaway / Delivery)](#pesanan-restoran-dine-in--takeaway--delivery)
- [Gabung & Pisah Pesanan](#gabung--pisah-pesanan)
- [Reservasi Meja](#reservasi-meja)
- [Pesan Mandiri via QR Meja](#pesan-mandiri-via-qr-meja)
- [Layar Dapur / Kitchen Display (KDS)](#layar-dapur--kitchen-display-kds)
- [Pembaruan Real-time (Laravel Reverb)](#pembaruan-real-time-laravel-reverb)
- [Printer Thermal (ESC/POS)](#printer-thermal-escpos)
- [Aplikasi Terpasang (PWA)](#aplikasi-terpasang-pwa)
- [Produk](#produk) · [Kategori](#kategori-produk-admin) · [Varian & Tambahan](#varian--tambahan-menu-admin)
- [Pelanggan / Member & Poin Loyalti](#pelanggan--member--poin-loyalti) · [Kasbon Pelanggan](#kasbon-pelanggan) · [Voucher Promo](#voucher-promo-admin) · [Promo Otomatis](#promo-otomatis-admin)
- [Supplier & Pembelian](#supplier--pembelian-admin) · [Manajemen Stok](#manajemen-stok-admin) · [Kedaluwarsa](#kedaluwarsa-admin) · [Resep & Bahan Baku](#resep--bahan-baku-admin) · [Stok Opname](#stok-opname)
- [Riwayat Transaksi & Struk](#riwayat-transaksi--struk) · [Laporan Penjualan](#laporan-penjualan-admin)
- [Shift Kasir](#shift-kasir) · [Absensi](#absensi) · [Label Gelas](#label-gelas) · [Tutup Kasir](#tutup-kasir--cash-closing-admin) · [Beban Operasional](#beban-operasional-admin)
- [Pengaturan Toko](#pengaturan-toko-admin) · [Audit Log](#audit-log-admin) · [Backup Data](#backup-data-admin)
- [Demo Data](#demo-data)
- [Peran & Hak Akses](#peran--hak-akses)
- [Batasan & Rencana Lanjutan](#batasan--rencana-lanjutan)

## Cabang
- Satu aplikasi bisa mengelola beberapa cabang. **Per cabang**: stok, penjualan, dapur, meja, reservasi, shift, tutup kasir, beban, pembelian, dan kedaluwarsa. **Dipakai bersama**: produk, harga (kecuali yang diisi khusus per cabang), kategori, varian, pelanggan, poin, kasbon, voucher, supplier, dan pengguna.
- Menu **Cabang** (superadmin): **jenis usaha** (restoran/kafe atau toko), nama, alamat, telepon, IP printer, dan zona waktu. Yang kosong mengikuti Pengaturan. Cabang pertama tidak bisa dinonaktifkan; cabang lain harus kosong dari pengguna aktif dulu.
- Kasir bekerja di cabang yang ditetapkan di menu Pengguna. Superadmin berpindah lewat pilihan di atas halaman; pilihan ini baru muncul setelah ada dua cabang aktif.
- Data cabang lain tidak bisa dibuka atau diubah sebelum berpindah ke cabang itu (404).
- **Toko (retail)** tidak memakai dine-in, meja, dapur, reservasi, open bill, maupun pesan lewat QR meja; penjualannya dicatat takeaway dan halaman-halaman itu ditolak server.
- **Kirim Stok** (admin): stok keluar dari cabang asal saat dikirim. Selama di jalan, kiriman bisa dibatalkan dan stoknya kembali.
- **Terima kiriman** (kasir dan admin cabang tujuan): hitung barang yang sampai, lalu stok dan tanggal kedaluwarsanya masuk. Kekurangan tercatat di kiriman dan riwayat stok. Dashboard memberi tahu bila ada yang menunggu.
- **Harga per cabang** (admin): diisi di halaman edit produk, kosong berarti ikut harga jual biasa. Harga grosir berlaku selama lebih murah dari harga cabangnya.
- **Laporan Penjualan** menampilkan tabel semua cabang; rinciannya untuk cabang yang sedang dibuka.
- Harga beli rata-rata dihitung dari stok semua cabang. Utang kasbon berlaku di semua cabang, dan pembayarannya masuk kas cabang yang menerima.

## Navigasi Menu

Sidebar dikelompokkan menjadi lima grup (menu di luar grup **Menu** hanya tampil untuk admin):

| Grup | Menu |
|---|---|
| **Menu** | Dashboard, Kasir, Dapur, Reservasi, Transaksi, Pelanggan, Shift Kasir, Absensi, Kasbon, Produk |
| **Keuangan** | Laporan, Arus Kas, Beban, Tutup Kasir |
| **Inventori** | Kategori, Varian & Tambahan, Stok, Stok Opname (kasir: di grup Menu), Kirim Stok, Kedaluwarsa, Pembelian, Supplier |
| **Outlet & Promo** | Meja, Promo, Voucher |
| **Sistem** | Cabang, Pengguna, Backup, Audit Log, Pengaturan |

## Autentikasi & Peran
- Login, register, logout dengan session Laravel dan proteksi CSRF.
- Tiga peran: **Superadmin (pemilik)**, **Admin**, dan **Kasir**. Admin mengelola produk, pengguna, pembatalan transaksi, dan laporan di cabangnya; superadmin juga berpindah dan mengatur cabang serta mengelola akun superadmin.
- **Pendaftaran publik tertutup secara default**: halaman `/register` hanya terbuka saat belum ada pengguna sama sekali, dan pengguna pertama otomatis menjadi **superadmin**. Setelah itu akun baru dibuat admin lewat menu **Pengguna** (pendaftaran kasir publik bisa dibuka lagi dengan `POS_ALLOW_REGISTRATION=true`).
- **Rate limiting**: login & register dibatasi 5 percobaan/menit per email+IP dan 20/menit per IP; kirim/batal pesanan QR dibatasi 10/menit per meja+IP (lewat itu dibalas HTTP 429).
- Middleware `admin` menjaga seluruh aksi manajemen di sisi server (bukan hanya menyembunyikan tombol).
- Akun nonaktif langsung ditolak saat login dan otomatis dikeluarkan dari sesi yang sedang berjalan.

## Manajemen Pengguna (Admin)
- Daftar pengguna dengan pencarian nama/email, filter peran, pagination, dan ringkasan jumlah admin/kasir/nonaktif.
- Tambah, edit, dan hapus pengguna; atur peran, status aktif, dan reset password. Akun superadmin hanya bisa dibuat dan diubah superadmin.
- **Komisi (%)** dan **target penjualan bulanan** per kasir, tampil di Laporan Penjualan.
- Admin tidak bisa menurunkan peran atau menonaktifkan akunnya sendiri.
- Pengguna yang sudah punya transaksi tidak bisa dihapus — nonaktifkan saja agar tetap bisa masuk riwayat/laporan.

## Ponsel dan Tablet
- Sidebar tersembunyi di layar di bawah 1024 px dan dibuka lewat tombol menu di kiri atas.
- Bilah bawah di ponsel: Dashboard, Kasir, Transaksi, Produk, dan Dapur.
- Daftar panjang tampil sebagai kartu di ponsel.
- Bilah keranjang di kasir menampilkan jumlah barang dan total.

## Dashboard
- Khusus admin. Kasir diarahkan ke halaman kasir.
- Kartu statistik hari ini: penjualan, jumlah transaksi, item terjual, dan produk stok menipis.
- **Langkah awal** untuk admin toko baru: data toko, produk, akun kasir, dan penjualan pertama. Hilang setelah ada penjualan.
- Tren penjualan dibandingkan hari kemarin.
- Grafik penjualan 7, 14, atau 30 hari terakhir dengan keterangan saat disorot; klik batang untuk membuka transaksi hari itu.
- Data diperbarui sendiri setiap 30 detik, dan kartu ringkasan bisa diklik.
- Produk terlaris menurut jumlah terjual atau omzet, dan daftar produk yang perlu restock.
- Tabel 5 transaksi terakhir dengan tautan ke detail.

## Kasir (Point of Sale)
- Katalog produk aktif dengan pencarian nama/SKU/kategori (shortcut `/`).
- **Pindai barcode**: alat pemindai USB/Bluetooth bekerja dari mana saja di layar kasir. Kode yang cocok langsung masuk keranjang; kode yang tidak dikenal diberi tahu.
- **Harga grosir** berlaku otomatis bila jumlah produk (semua baris digabung) mencapai batasnya.
- **Satuan pak/dus**: tombol di kartu produk atau pindai barcode satuannya; harga memakai harga satuan dan stok berkurang sesuai isinya.
- **Promo otomatis**: potongan terbesar yang berlaku dipasang sendiri per baris (lihat [Promo Otomatis](#promo-otomatis-admin)).
- **Layar pelanggan**: tombol **Buka layar pelanggan** membuka jendela kedua berisi belanja, promo, total, kode QRIS, dan kembalian. Buka di komputer dan browser yang sama.
- **QRIS otomatis**: bila `POS_MIDTRANS_SERVER_KEY` diisi, pilih QRIS lalu tekan tombol buat kode. Transaksi tersimpan sendiri setelah dibayar; satu kode hanya untuk satu transaksi dengan nominal yang sama. Tanpa kunci itu, QRIS dicatat manual.
- Keranjang dengan tambah/kurang qty, batas stok, hitung total dan kembalian otomatis.
- Transaksi disimpan dalam satu transaksi database dengan `lockForUpdate` pada baris produk.
- Item dengan produk sama digabung otomatis sebelum cek stok agar tidak bisa oversell.
- Nomor struk berurutan per hari (`TRX-YYYYMMDD-0001`; cabang lain `TRX-2-YYYYMMDD-0001`) dengan retry saat bentrok.
- **Diskon** per transaksi dalam mode nominal (Rp) atau persen (%), **diskon per item** (nominal Rp atau % pada tiap baris keranjang), serta **PPN** (%) yang bisa diubah per transaksi (default dari `POS_TAX_RATE`).
- **Batas diskon manual kasir** (persen dari subtotal, diatur di Pengaturan). Admin tidak dibatasi, dan setiap diskon manual tercatat di Audit Log.
- **Pembulatan tunai**: total yang dibayar tunai dibulatkan ke bawah sesuai Pengaturan. Pembayaran non-tunai tetap memakai total pas.
- Perhitungan server: diskon item dibatasi maksimal subtotal baris, diskon transaksi dibatasi sisa subtotal setelah diskon item, lalu `total = subtotal - (diskon item + diskon transaksi) + PPN`, dengan tarif pajak 0–100%.
- Metode pembayaran: **Tunai**, **QRIS**, **Transfer**, **Kartu**, dan **Kasbon** (wajib memilih pelanggan). Non-tunai otomatis uang pas (kembalian Rp 0).
- **Pembayaran gabungan (split payment)**: tambah beberapa baris pembayaran dalam satu transaksi (mis. Tunai + QRIS). Total pembayaran harus menutup total belanja, non-tunai tidak boleh melebihi total, dan kelebihan hanya bisa berasal dari tunai (menjadi kembalian).
- Modal sukses menampilkan ringkasan struk (subtotal, diskon, PPN, total, rincian pembayaran, kembalian), tombol **Kirim struk lewat WhatsApp**, **Cetak Struk**, dan **Transaksi Baru**.
- **Varian & tambahan**: produk yang punya grup varian/tambahan membuka jendela pilihan saat diklik (mis. Ukuran Regular/Large, topping berbayar). Harga baris = harga dasar + harga tambahan; produk sama dengan pilihan berbeda menjadi baris terpisah, dan tombol tambah baru aktif bila grup wajib sudah dipilih.
- **Member & poin**: kolom **Cari member** (nama/no. HP) dengan tombol tambah pelanggan baru langsung dari kasir; saldo poin tampil dan bisa **ditukar jadi potongan** (dibatasi saldo & sisa belanja).
- **Penjualan offline**: bila server tidak menjawab, penjualan disimpan di perangkat dengan nomor sementara `OFF-…` dan struknya bisa dicetak. Penjualan terkirim sendiri setelah tersambung, memakai jam jualnya (paling lama 7 hari ke belakang), dan tidak tercatat dua kali. Bila stok, harga, atau diskonnya tidak cocok, penjualan tetap disimpan dan ditandai di Audit Log untuk diperiksa admin. Bila ditolak karena sebab lain, penjualan tetap ada di daftar tunggu beserta alasannya dengan tombol **Perbaiki** dan **Hapus**. Hanya tunai, transfer, kartu, dan QRIS statis; kasbon, voucher, poin, pesanan terbuka, dan QRIS Midtrans butuh server.
- **Voucher promo**: masukkan kode voucher untuk potongan nominal/persen; syarat minimal belanja, periode, dan kuota dicek di server.
- Tampilan kasir responsif (desktop dan mobile).

## Manajemen Meja (Admin)
- Menu **Meja** (sidebar admin): daftar meja dine-in dengan nomor/nama meja (unik, mis. `5` atau `A1`), kapasitas kursi opsional, dan status aktif; ringkasan jumlah meja, terisi, terpesan, dan aktif.
- Status tiap meja dihitung langsung dari pesanan terbuka: **Terisi** (ada pesanan belum dibayar) atau **Kosong**.
- **Denah Meja visual** di halaman Meja: grid kartu per meja dengan legenda warna — hijau **Kosong**, kuning **Terisi** (menampilkan kode pesanan, tipe pesanan, nama pemesan, dan jumlah pesanan lain bila lebih dari satu), cyan **Reservasi** (menampilkan jam, nama tamu, jumlah orang, dan status reservasi hari ini), abu-abu **Nonaktif**. Ringkasan atas memuat jumlah meja, terisi, terpesan (kosong dengan reservasi aktif hari ini), dan meja aktif.
- Tambah, edit (nomor/kapasitas/aktif) inline di daftar, dan hapus meja. Meja yang masih punya pesanan terbuka atau **reservasi aktif** (Dipesan/Duduk) tidak bisa dihapus atau diganti nomornya; kapasitas tetap bisa diubah.
- Saat master meja sudah berisi minimal satu meja aktif, layar kasir menampilkan **pemilih meja** (grid tombol) untuk Dine-in, meja terisi ditandai kuning, dan pesanan terbuka baru wajib memakai meja aktif yang terdaftar. Bila master meja masih kosong, kolom nomor meja kembali menjadi teks bebas seperti sebelumnya.
- **Pindah meja**: di modal **Pesanan**, tombol pindah meja menampilkan pilihan meja kosong; memilihnya memindahkan pesanan terbuka (dan tiket dapurnya) ke meja tersebut. Meja tujuan yang sudah terisi ditolak.
- Bila nomor meja diganti dan meja sedang kosong, tiket dapur aktif yang masih memakai nomor lama ikut diperbarui.
- Tiap meja punya tombol **QR** untuk mencetak kode QR pesan mandiri pelanggan (lihat bagian *Pesan Mandiri via QR Meja*).

## Pesanan Restoran (Dine-in / Takeaway / Delivery)
- **Tipe pesanan** per transaksi: **Dine-in** (dengan **nomor meja** — dipilih dari daftar meja bila sudah diatur, atau teks bebas bila belum), **Takeaway**, atau **Delivery** (dengan **nama pelanggan**), plus **catatan pesanan** (mis. "tanpa sambal").
- **Catatan per item** di keranjang (mis. "tanpa es", "extra shot"); produk sama dengan catatan berbeda menjadi baris terpisah di struk, produk sama dengan catatan sama digabung otomatis.
- **Simpan Pesanan (belum bayar)**: keranjang disimpan sebagai *pesanan terbuka* (`OB-YYYYMMDD-0001`) tanpa memotong stok. Pesanan bisa dibuka lagi dari tombol **Pesanan** di panel keranjang untuk ditambah item, diedit, dihapus, atau dilunasi. Saat dilunasi, pesanan terbuka dihapus dan penjualan tercatat lengkap dengan tipe pesanan, meja, pelanggan, dan catatan.
- Tipe pesanan, meja, pelanggan, catatan pesanan, dan catatan item tampil di struk, detail transaksi, riwayat transaksi, dan ringkasan **Tipe pesanan** di laporan penjualan.
- Stok tetap dicek terhadap total qty per produk lintas baris (dua baris produk sama dengan catatan berbeda tidak bisa melebihi stok).

## Gabung & Pisah Pesanan
- **Gabung pesanan (merge bill)**: di modal **Pesanan** pada layar kasir, tombol gabung menampilkan pesanan terbuka lain; memilihnya menggabungkan seluruh item pesanan itu ke pesanan yang sedang dibuka lalu menghapus pesanan sumbernya. Item dengan produk, harga, diskon, dan catatan yang sama digabung qty dan diskonnya; yang berbeda tetap jadi baris terpisah. Label, tipe pesanan, meja, dan pelanggan mengikuti pesanan tujuan, sehingga meja pesanan sumber otomatis kosong.
- Tiket dapur pesanan sumber dihapus dan tiket dapur pesanan tujuan diperbarui dengan item gabungan lalu kembali ke **Antri** (bila item berubah).
- **Pisah pesanan (split bill)**: tombol pisah menampilkan daftar item pesanan dengan pengatur qty; sebagian qty item bisa dipindahkan ke pesanan terbuka baru (`OB-YYYYMMDD-xxxx`) dengan label, tipe, meja, dan pelanggan yang sama. Diskon nominal item dibagi proporsional menurut qty yang dipisah, dan pesanan asal wajib menyisakan minimal satu item.
- Pesanan hasil pisah tidak membuat tiket dapur baru dan melunasi pesanan hasil pisah juga tidak membuat tiket dapur duplikat — tiket dapur tetap di pesanan asal agar dapur tidak memasak ulang.
- Bila pesanan yang sedang dibuka di keranjang ikut digabung atau dipisah, keranjang otomatis dimuat ulang mengikuti isi pesanan terbaru.

## Reservasi Meja
- Menu **Reservasi** (sidebar, bisa diakses admin & kasir): daftar reservasi per tanggal (default hari ini) dengan filter status (Dipesan/Duduk/Selesai/Batal) dan ringkasan jumlah dipesan, duduk, selesai, serta total tamu.
- Form tambah reservasi: meja aktif (dari master meja), nama tamu, no. HP opsional, jumlah tamu, tanggal, jam, dan catatan. Satu meja memakai slot **90 menit**; reservasi baru ditolak bila beririsan (kurang dari 90 menit) dengan reservasi aktif lain di meja yang sama, sedangkan meja atau jam lain tetap boleh.
- Reservasi berstatus **Dipesan** bisa diubah inline (meja, nama, HP, jumlah tamu, tanggal/jam, catatan) atau dibatalkan.
- Tombol **Dudukkan** menandai tamu sudah duduk lalu membuka layar kasir dengan meja & nama pelanggan terisi otomatis (`/kasir?table=...&customer=...`). Setelah itu reservasi bisa ditandai **Selesai**.
- Meja yang punya reservasi aktif (Dipesan/Duduk) tidak bisa diganti nomornya atau dihapus sampai reservasi selesai/dibatalkan.

## Pesan Mandiri via QR Meja
- Setiap meja punya token unik (`dining_tables.public_token`, 32 karakter) dan tautan publik `/order/{token}` tanpa login.
- Di halaman **Meja** (admin) tiap baris punya tombol **QR** yang membuka halaman cetak (`/tables/{table}/qr`) berisi kode QR SVG (dibuat lokal oleh `App\Support\QrCode`, tanpa layanan eksternal), tautan pesanan, dan tombol **Cetak QR**. Alamat QR mengikuti host yang sedang dibuka, jadi buka lewat IP LAN server (mis. `http://192.168.x.x:8081`) agar bisa di-scan HP pelanggan.
- Pelanggan memindai QR lalu memilih menu (pencarian + filter kategori), mengatur qty, menulis catatan per item, nama pelanggan, dan catatan pesanan, lalu menekan **Kirim Pesanan**. Halaman juga menampilkan ringkasan pesanan yang sudah terkirim untuk meja tersebut.
- Pesanan masuk sebagai **pesanan terbuka** (`source = qr`, ditandai badge **QR** di modal Pesanan layar kasir) tanpa memotong stok, dan tiket dapurnya otomatis masuk antrian **Antri**.
- Pesanan berikutnya dari meja yang sama ditambahkan ke pesanan QR yang sama (item dengan produk + catatan sama digabung qty-nya); stok divalidasi kumulatif terhadap isi pesanan. Meja nonaktif atau token salah mengembalikan 404.
- **Pelacakan status pesanan untuk pelanggan**: kartu pesanan di halaman `/order/{token}` menampilkan status ramah pelanggan yang mengikuti tiket dapur — **Menunggu diproses** → **Sedang disiapkan** (Dapur mulai memasak) → **Siap disajikan** (Siap diantar) → **Sudah disajikan** (Selesai), lengkap dengan ikon, warna status, petunjuk, waktu tiap tahap, dan **timeline 4 langkah** (Diterima · Disiapkan · Siap · Disajikan) dengan jam kejadiannya. Saat masih antri, ditampilkan juga jumlah **pesanan lain di antrian dapur**.
- Status diperbarui **real-time** lewat WebSocket (Laravel Reverb, kanal publik `self-order.{token}`) bila dikonfigurasi; polling `GET /order/{token}/status` tetap berjalan sebagai cadangan **tiap 5 detik** (tiap 30 detik saat WebSocket tersambung, berhenti saat tab tidak aktif) , dan ada bar status ringkas sticky di bawah header. Setelah kasir melunasi pesanan, halaman menampilkan pemberitahuan **“Pesanan sudah dibayar — terima kasih!”**; bila pesanan dihapus kasir, muncul pemberitahuan pesanan tidak aktif.
- **Batalkan pesanan sendiri**: selama pesanan masih **Menunggu diproses** (tiket dapur masih Antri), pelanggan bisa menekan **Batalkan Pesanan** di kartu pesanan. Pesanan terbuka & tiket dapurnya dihapus (stok tidak berubah) dan pelanggan bisa memesan ulang. Setelah dapur mulai memasak, tombol tidak muncul dan `POST /order/{token}/cancel` menolak dengan pesan untuk menghubungi kasir; pesanan terbuka buatan kasir di meja yang sama tidak ikut terhapus.
- Kasir melunasi pesanan QR seperti pesanan terbuka biasa (bisa digabung/dipisah juga); stok berkurang saat pelunasan.
- **Bayar dari meja**: bila `POS_MIDTRANS_SERVER_KEY` diisi, pelanggan bisa menekan **Bayar dengan QRIS**. Nominalnya sudah termasuk PPN default dan promo. Setelah dibayar, pesanan menjadi transaksi atas nama pengguna **Pesanan QR** (akun nonaktif). Kode lama dimatikan bila pesanan ditambah, diubah, atau dibayar di kasir.
- Bila uang sudah masuk tetapi totalnya berubah atau stoknya habis, pesanan ditandai **Dibayar** di daftar Pesanan. Kasir membukanya dan pembayaran itu langsung dihitung; sisanya ditagih. Menghapus pesanan seperti ini mencatat uang yang harus dikembalikan di audit log.

## Layar Dapur / Kitchen Display (KDS)
- Menu **Dapur** (sidebar, bisa diakses admin & kasir): papan tiga kolom **Antri → Dimasak → Siap** berisi tiket pesanan aktif dengan nomor tiket (`KT-YYYYMMDD-0001`), label pesanan (tipe · meja · pelanggan), waktu masuk, status bayar (**Lunas** / **Belum bayar**), daftar item beserta catatan item, dan catatan pesanan.
- Tiket dibuat otomatis saat **pesanan terbuka disimpan** dan saat **penjualan langsung** tercatat (termasuk takeaway/delivery). Saat pesanan terbuka dilunasi, tiket dapurnya ditautkan ke transaksi (tidak dihapus) sehingga status memasaknya tidak hilang.
- Tombol alur kerja: **Mulai masak** (Antri → Dimasak), **Siap diambil** (Dimasak → Siap), **Selesai** (Siap → Selesai), plus tombol panah untuk mundur satu langkah bila salah klik. Tiket **Selesai** hilang dari papan dan bersifat final.
- Bila isi pesanan terbuka diubah (item ditambah/dikurangi/diganti), tiket dapurnya diperbarui dan dikembalikan ke **Antri**; bila hanya catatan/meja/pelanggan berubah, status memasak tidak diulang.
- Pesanan terbuka yang dihapus (pelanggan batal) ikut menghapus tiketnya; transaksi yang di-**void** otomatis menutup tiket dapurnya.
- **Cetak tiket dapur** 80mm lewat browser (tombol printer di kartu tiket) berisi nomor tiket, pesanan, daftar item dengan catatan yang di-highlight, dan catatan pesanan.
- **Cetak ke printer thermal** (bila diaktifkan di Pengaturan): tombol cetak thermal di kartu tiket (`POST /kitchen/tickets/{kitchenTicket}/print-thermal`), dan opsi **cetak otomatis tiket dapur** saat tiket baru dibuat. Lihat [Printer Thermal](#printer-thermal-escpos).
- Papan diperbarui **real-time** lewat WebSocket (Laravel Reverb, kanal privat `kitchen`, event `.kitchen.changed`) bila dikonfigurasi. Polling `GET /kitchen/feed` tetap berjalan sebagai cadangan: tiap 8 detik (tiap 30 detik saat WebSocket tersambung, berhenti saat tab tidak aktif). Ada tombol **Muat ulang**.
## Pembaruan Real-time (Laravel Reverb)

- **Layar dapur** dan **status pesanan QR** pelanggan diperbarui seketika lewat WebSocket memakai [Laravel Reverb](https://reverb.laravel.com) dan Laravel Echo.
- Event yang disiarkan:
  - `KitchenTicketsChanged` → kanal **privat** `kitchen` (event `.kitchen.changed`); hanya pengguna aktif yang sudah login yang diizinkan (`routes/channels.php`).
  - `SelfOrderStatusChanged` → kanal **publik** `self-order.{token}` per meja (event `.status.changed`), tanpa otorisasi karena token QR sudah rahasia per meja.
- Event dikirim setelah transaksi database commit, dan kegagalan server broadcast **tidak menggagalkan** request (penjualan/pesanan tetap tersimpan).
- **Fallback polling**: bila `VITE_REVERB_APP_KEY` kosong atau WebSocket tidak tersambung, halaman tetap memakai polling (dapur 8 detik, status QR 5 detik). Saat tersambung, polling tetap jalan tiap 30 detik sebagai jaring pengaman.
- Di Docker, Reverb berjalan sebagai service `reverb` (port host `8082`). Panduan konfigurasi: [instalasi.md → Real-time](instalasi.md#real-time-dengan-laravel-reverb).

## Printer Thermal (ESC/POS)

- Cetak **struk** dan **tiket dapur** langsung ke printer thermal jaringan (protokol ESC/POS, umumnya port **9100**) tanpa dialog cetak browser.
- Diatur di **Pengaturan → Printer Thermal**: aktif/nonaktif, alamat IP/host printer, port (default `9100`), lebar kertas **58 mm** (32 karakter) atau **80 mm** (48 karakter), dan **cetak otomatis tiket dapur**.
- Tombol cetak thermal hanya tampil bila printer diaktifkan: di detail transaksi (struk) dan di kartu tiket layar dapur.
- **Cetak otomatis tiket dapur**: setiap tiket dapur baru langsung dicetak (lewat `KitchenTicketObserver`). Kegagalan printer **tidak menggagalkan** penjualan atau pesanan.
- Bila printer mati/tidak terjangkau atau belum diaktifkan, pengguna mendapat pesan error yang jelas (HTTP 422 untuk request JSON).
- Cetak lewat browser (struk/tiket 80 mm) tetap tersedia sebagai alternatif. Panduan: [instalasi.md → Printer thermal](instalasi.md#printer-thermal).

## Aplikasi Terpasang (PWA)

- Aplikasi bisa **dipasang** ke layar utama HP/tablet atau desktop (Chrome/Edge: menu *Install app* / *Tambahkan ke layar utama*) lewat `public/manifest.webmanifest` beserta ikon di `public/icons/`.
- Service worker (`public/sw.js`) menyimpan aset build dan ikon agar aplikasi cepat dibuka, serta menampilkan **halaman offline** (`public/offline.html`) saat jaringan terputus.
- Halaman kasir yang pernah dibuka tetap bisa dibuka tanpa jaringan (lihat *Penjualan offline* di bagian Kasir). Service worker hanya berjalan di **HTTPS** atau `localhost`; lewat alamat IP biasa, penjualan offline tetap jalan selama halaman kasir tidak ditutup. Salinan kasir dihapus saat halaman login dibuka.


## Produk
- CRUD lengkap khusus admin: nama, SKU unik, kategori (dipilih dari **master kategori**), harga jual, harga beli (modal), stok, batas stok menipis, status aktif.
- **Foto** JPG, PNG, atau WebP (maks. 1 MB), diperkecil di browser menjadi paling lebar 480 piksel. Foto disimpan di database, jadi ikut ter-backup, dan tampil di daftar produk, kasir, serta halaman QR meja.
- **Barcode** (unik, opsional) dan **harga grosir** (jumlah minimal + harga per barang, harus lebih murah dari harga jual).
- **Impor / Ekspor** (`/products/import`): unduh semua produk sebagai CSV, ubah atau tambah barisnya di Excel, lalu unggah lagi. SKU yang sudah ada diperbarui, yang baru ditambahkan, dan kategori baru dibuat otomatis. Satu baris yang salah membatalkan semuanya, dengan nomor baris yang perlu diperbaiki.
- **Label Barcode** (`/products/labels`): cetak label Code 128 sebanyak yang diperlukan atau sesuai stok; produk tanpa barcode memakai SKU.
- **Satuan besar** (pak, dus) di halaman edit: nama, isi, harga, dan barcode. Satuan yang masih ada di pesanan belum dibayar tidak bisa dihapus.
- Pencarian nama/SKU/barcode, **filter kategori** (dropdown dari kategori produk yang ada, bisa digabung dengan pencarian), dan pagination server-side.
- Penanda stok menipis dan badge aktif/nonaktif.
- Produk yang sudah punya riwayat transaksi tidak bisa dihapus — nonaktifkan saja agar hilang dari kasir.

## Kategori Produk (Admin)
- Menu **Kategori**: master kategori dengan tambah, ganti nama, aktif/nonaktif, dan hapus; menampilkan jumlah produk per kategori dan jumlah produk tanpa kategori.
- Form produk memilih kategori dari dropdown (bukan teks bebas) sehingga laporan per kategori tidak pecah karena typo. Produk boleh tetap memakai kategori yang sudah dinonaktifkan.
- Ganti nama kategori ikut memperbarui kategori di semua produknya (snapshot transaksi lama tidak diubah). Kategori yang masih dipakai produk tidak bisa dihapus.
- Saat migrasi, kategori teks yang sudah dipakai produk otomatis dimasukkan ke master kategori.

## Varian & Tambahan Menu (Admin)
- Menu **Varian & Tambahan**: grup pilihan seperti **Ukuran** (pilih satu, wajib), **Level Pedas**, atau **Topping** (boleh pilih beberapa, opsional), masing-masing berisi opsi dengan **harga tambahan** per unit dan status aktif.
- Satu grup bisa dipakai banyak produk (centang produk di form grup).
- Pilihan tampil di layar kasir dan halaman pesan mandiri QR, dan ikut tersimpan di pesanan terbuka (termasuk gabung/pisah), tiket dapur, layar dapur, struk, dan detail transaksi.
- Pilihan disimpan sebagai **snapshot JSON** per baris (`modifiers`), dan harga baris sudah termasuk tambahan, sehingga retur, diskon, laporan, dan tutup kasir tetap memakai harga final. Mengubah/menghapus grup tidak mengubah transaksi lama.
- Server menolak opsi milik produk lain, opsi nonaktif, dua pilihan pada grup "pilih satu", dan grup wajib yang kosong.

## Pelanggan / Member & Poin Loyalti
- Menu **Pelanggan** (admin & kasir): daftar dengan pencarian nama/no. HP, jumlah transaksi, total belanja, dan saldo poin; kasir bisa menambah pelanggan, ubah/hapus khusus admin.
- Detail pelanggan: saldo poin, total belanja, jumlah transaksi, terakhir belanja, dan riwayat transaksi.
- **Poin** (diatur di **Pengaturan**): *belanja per 1 poin* (mis. Rp 10.000) dan *nilai tukar 1 poin* (mis. Rp 100); isi 0 untuk menonaktifkan. Poin dihitung dari belanja setelah semua diskon dan sebelum PPN.
- Void transaksi mengembalikan poin yang ditukar dan menarik poin yang didapat. Menghapus pelanggan tidak menghapus transaksinya.
- Retur sebagian menarik poin yang didapat dan mengembalikan poin yang ditukar sesuai porsi barangnya. Saldo berhenti di 0 bila poinnya sudah terpakai.
- Member yang dipilih ikut tersimpan di pesanan terbuka, juga saat digabung atau dipisah.

## Kasbon Pelanggan
- Penjualan dengan metode **Kasbon** (boleh digabung dengan metode lain) menambah utang pelanggan.
- Menu **Kasbon** (admin & kasir): daftar pelanggan yang masih berutang, total utang, dan pembayaran terakhir. Pembayaran dicatat di halaman pelanggan, boleh dicicil, dan tidak bisa melebihi sisa utang.
- **Pengingat WhatsApp** dengan pesan yang sudah terisi untuk pelanggan yang punya no. HP.
- Kasbon baru **tidak** dihitung sebagai kas masuk. Arus kas dan tutup kasir menghitungnya saat dibayar.
- **Batas kasbon** per pelanggan diatur admin di data pelanggan; kosong berarti tanpa batas. Penjualan yang melewatinya ditolak.
- Retur memotong kasbon lebih dulu; sisanya dihitung sebagai uang tunai yang dikembalikan.
- Void menghapus kasbonnya. Bila kasbon itu sudah dibayar, void ditolak dan barang harus diretur.
- Pelanggan yang masih punya kasbon tidak bisa dihapus.

## Voucher Promo (Admin)
- Menu **Voucher**: kode unik (huruf besar otomatis), nama promo, potongan **nominal** atau **persen** (dengan maksimal potongan), minimal belanja, periode berlaku, batas pemakaian, dan status aktif.
- Potongan voucher dihitung dari belanja setelah diskon item & transaksi, sebelum tukar poin dan PPN; tersimpan di transaksi (`voucher_code`, `voucher_discount`) dan tampil di struk.
- Void transaksi mengembalikan kuota voucher.

## Promo Otomatis (Admin)
- Menu **Promo**: **beli X gratis Y** atau **diskon persen**, untuk satu produk, satu kategori, atau semua produk.
- Bisa dibatasi tanggal dan jam (happy hour, termasuk yang melewati tengah malam) menurut jam toko cabang.
- Tiap baris belanja memakai satu promo, yaitu yang potongannya terbesar. Nama promo tercatat di transaksi dan tercetak di struk.
- Berlaku di kasir. Halaman pesan lewat QR meja menampilkan harga biasa; promonya dihitung saat dibayar.

## Supplier & Pembelian (Admin)
- Menu **Supplier**: data pemasok (nama, no. HP, alamat), **lama tempo** (hari), jumlah pembelian, dan sisa hutang per supplier di cabang yang sedang dibuka.
- Menu **Pembelian**: buat pesanan pembelian (`PO-YYYYMMDD-0001`) berisi barang, qty per biji atau per pak/dus, harga beli, tanggal pesan, jatuh tempo (terisi dari lama tempo supplier), dan **batas terima**.
- **Isi dari stok menipis** mengisi barang yang perlu dibeli, dengan jumlah dari kecepatan penjualannya.
- PO bisa diubah selama barangnya belum datang. Setelah diterima sebagian, hanya jatuh tempo, batas terima, dan catatannya.
- **Cetak** PO, bukti terima barang, dan retur, atau kirim PO ke supplier lewat WhatsApp.
- **Terima barang (GRN)** bisa bertahap; tiap kedatangan bernomor `GRN-…`. Barang yang datang lewat batas terima ditolak, dan sisa yang tidak jadi datang bisa ditutup. Stok bertambah, harga beli produk dihitung ulang sebagai **rata-rata tertimbang**, dan setiap perubahan tercatat di riwayat stok beralasan "Pembelian dari supplier". Bisa langsung diterima saat dibuat.
- **Hutang supplier**: catat pembayaran cicilan/lunas (Tunai/QRIS/Transfer/Kartu), sisa hutang, dan penanda lewat jatuh tempo. Pembayaran **tunai** ikut mengurangi kas seharusnya di Tutup Kasir.
- **Retur ke supplier (RTV)** bernomor `RTV-…` dengan alasan; stok berkurang dan hutangnya dipotong.
- **Uang kembali**: kelebihan bayar setelah retur, tutup sisa, atau pembatalan bisa dicatat; uang tunainya masuk lagi ke hitungan laci.
- Pesanan yang barangnya belum datang bisa dibatalkan, juga bila sudah dibayar sebagian (DP).

## Audit Log (Admin)
- Menu **Audit Log** mencatat siapa, kapan, dan dari IP mana untuk aksi sensitif: void, retur, tukar barang, hapus pesanan terbuka, tutup kasir, perubahan harga & hapus produk, tambah/ubah/hapus pengguna, perubahan pengaturan, pembatalan pembelian, serta pembuatan/unduhan backup.
- Detail nilai sebelum/sesudah tersimpan per baris (password tidak pernah disimpan). Bisa difilter per aksi, pengguna, dan tanggal.

## Backup Data (Admin)
- Backup otomatis setiap hari (default pukul 23:30 jam toko, `POS_BACKUP_TIME`) ke `storage/app/backups` dalam format `.json.gz`, menyimpan 14 file terbaru (`POS_BACKUP_KEEP`).
- Isi `POS_BACKUP_COPY_PATH` untuk menyalin setiap backup ke folder kedua, misalnya di disk lain. Salinan lama tidak dihapus otomatis.
- Semua tabel dibaca dari satu waktu yang sama, jadi backup saat toko ramai tetap cocok satu sama lain.
- Menu **Backup**: tombol **Backup Sekarang** dan unduh file backup.
- Backup manual: `php artisan pos:backup`; restore: `php artisan pos:restore nama-file.json.gz` (mengganti seluruh data, didahului backup pengaman otomatis).
- Backup tidak bergantung pada `pg_dump`, sehingga jalan di PostgreSQL maupun SQLite.

## Riwayat Transaksi & Struk
- Daftar transaksi dengan filter nomor struk, tanggal mulai/akhir, dan status (Lunas/Dibatalkan), plus ringkasan jumlah transaksi/item/omzet sesuai filter.
- Kasir hanya melihat transaksinya sendiri; admin melihat seluruh transaksi.
- Halaman detail transaksi: item, harga, qty, diskon item, subtotal, diskon total, PPN, rincian metode pembayaran (termasuk gabungan), kembalian; admin melihat laba per item (setelah diskon item).
- **Pembatalan transaksi (void) khusus admin**: wajib alasan, mengembalikan stok produk secara atomik, tercatat siapa dan kapan, serta menampilkan banner pembatalan. Transaksi batal tidak dihitung di omzet, dashboard, maupun laporan.
- **Retur sebagian (khusus admin)**: retur per item dengan jumlah sampai sisa yang belum diretur, wajib alasan, stok otomatis bertambah, alokasi diskon/PPN proporsional, dan riwayat retur lengkap. Bila seluruh barang diretur, total refund pas sama dengan total transaksi. Transaksi yang sudah punya retur tidak bisa di-void; transaksi batal tidak bisa diretur.
- **Tukar barang (khusus admin)**: form **Tukar Barang** di detail transaksi mencatat retur barang lama + membuat transaksi pengganti dalam satu transaksi database. Barang lama dipilih per qty (dibatasi sisa yang bisa diretur) dan barang pengganti dipilih dari produk aktif dengan harga saat ini. Transaksi pengganti ditautkan lewat `transactions.exchange_of_transaction_id`, dibayar dengan metode Tunai/QRIS/Transfer/Kartu (tunai divalidasi ≥ total pengganti), dan ditampilkan sebagai tautan "Tukar dari / Sudah ditukar ke" di detail transaksi serta struk. Bila salah satu langkah gagal, seluruh perubahan (retur, stok, transaksi baru) dibatalkan.
- Struk siap cetak ukuran 80mm (`@media print`) dengan tombol cetak browser; transaksi batal diberi tanda **DIBATALKAN**.
- **Cetak struk ke printer thermal** (ESC/POS lewat jaringan) dari detail transaksi bila printer thermal diaktifkan (`POST /transactions/{transaction}/print-thermal`); kasir hanya bisa mencetak transaksinya sendiri.

## Laporan Penjualan (Admin)
- **Komisi dan target** per kasir: komisi dihitung dari penjualannya di periode terpilih, target bulanan disesuaikan dengan jumlah hari periodenya.
- **Laporan harian** dikirim per cabang lewat email dan/atau Telegram setiap malam bila `POS_REPORT_EMAILS` atau `POS_TELEGRAM_*` diisi.
- Ringkasan omzet, laba kotor, margin, **beban operasional**, **laba bersih** (laba kotor − beban), jumlah transaksi, item terjual, modal terjual, dan rata-rata nilai transaksi.
- Rincian penjualan kotor, total diskon, total PPN, total retur, dan modal terjual; laba kotor dihitung dari penjualan bersih setelah diskon dan retur dikurangi modal (pajak tidak dihitung sebagai laba).
- Rincian **beban operasional per kategori** pada periode terpilih (dengan tautan ke halaman Beban).
- Grafik penjualan harian (hingga 31 hari terakhir dari periode).
- **Tipe pesanan**: ringkasan jumlah transaksi dan omzet per tipe (**Dine-in**, **Takeaway**, **Delivery**) pada periode terpilih.
- **Penjualan per kategori produk**: omzet, porsi persen, jumlah item, dan laba tiap kategori berdasarkan snapshot kategori pada item transaksi (barang tanpa kategori masuk "Tanpa kategori"); retur mengurangi omzet/item/laba kategori terkait.
- Produk terlaris (qty, omzet, dan laba sudah dikurangi retur pada periode), penjualan per kasir, rincian metode pembayaran (dihitung dari `transaction_payments`, kas tunai dikurangi kembalian, retur mengurangi metode terkait), dan rincian harian.
- Preset periode: Hari ini, 7 hari, 30 hari, Bulan ini, atau rentang tanggal bebas (maks. 1 tahun).
- Ekspor rincian item terjual ke CSV (termasuk metode pembayaran, **kategori produk**, diskon item, modal, dan laba; BOM UTF-8 agar rapi di Excel). Baris yang diretur dikurangi qty, diskon, subtotal, dan labanya; barang yang diretur penuh tidak muncul.
- **Laporan Arus Kas (menu Arus Kas)**: ringkasan kas masuk tunai (tunai diterima − kembalian), kas masuk non-tunai, refund tunai vs non-tunai, beban operasional (dengan pisahan tunai vs non-tunai), pembayaran ke supplier, dan arus kas setelah semuanya; rincian per hari (31 hari terakhir bila periode lebih panjang), penerimaan per metode, dan beban per kategori untuk periode yang sama. Retur dari transaksi tunai/gabungan mengurangi kas tunai, retur non-tunai mengurangi metode asalnya; transaksi void tidak dihitung.
- **Neraca (menu Neraca)**: aset, kewajiban, dan modal cabang yang dibuka per saat ini, dihitung dari semua transaksi. Hutang supplier hanya untuk barang yang sudah diterima. Saldo awal kas & bank, aset tetap, utang lain, dan setoran PPN diisi manual (angka negatif mengurangi). **Modal & penyesuaian** adalah selisihnya, bukan catatan tersendiri.
- Transaksi yang dibatalkan tidak masuk ke perhitungan laporan; retur mengurangi omzet, penjualan kotor, diskon, PPN, modal, item terjual, penjualan harian, dan angka dashboard.

## Pengaturan Toko (Admin)
- Halaman **Pengaturan** untuk mengubah nama toko, alamat, nomor telepon, teks footer struk, **PPN default**, aturan **poin pelanggan** (belanja per 1 poin & nilai tukar poin), serta bagian **Printer Thermal** (aktif/nonaktif, alamat IP/host, port — default 9100, lebar kertas 58/80 mm, dan cetak otomatis tiket dapur).
- **Zona waktu** WIB, WITA, atau WIT menentukan jam di struk, nomor struk, serta pergantian hari di dashboard, laporan, dan tutup kasir. Database tetap menyimpan UTC.
- Pengaturan langsung dipakai di struk cetak, halaman login, judul & nama toko di sidebar, serta nilai awal PPN di layar kasir.
- Disertai pratinjau struk mini di halaman pengaturan.

## Manajemen Stok (Admin)
- Halaman **Stok** berisi riwayat penyesuaian stok dengan pencarian produk dan ringkasan total masuk/keluar.
- Form penyesuaian: **Tambah stok** (restock), **Kurangi stok** (rusak/hilang), atau **Set stok** (stok opname), dengan alasan dan catatan.
- Stok produk diperbarui secara atomik (`lockForUpdate`), perubahan tercatat lengkap: stok sebelum, perubahan (+/-), stok sesudah, alasan, petugas, dan waktu. Perubahan stok lewat form edit produk juga dicatat otomatis di riwayat penyesuaian stok (alasan "Lainnya").
- **Impor / ekspor stok massal (CSV)**: tombol **Ekspor CSV** mengunduh semua produk (`sku, nama, stok, stok_minimum`) dan file yang sama bisa dipakai sebagai template impor. Impor mencocokkan produk berdasarkan `sku` dan menetapkan `stok` baru; semua baris divalidasi lebih dulu (SKU dikenal, stok bilangan bulat 0–1.000.000, tanpa SKU ganda/kosong, header wajib `sku` & `stok`) sehingga bila ada satu baris salah tidak ada stok yang berubah. Setiap stok yang berubah dicatat sebagai penyesuaian stok beralasan **Impor massal**, baris yang stoknya sama dilewati.
- Validasi: pengurangan tidak boleh melebihi stok, penyesuaian tanpa perubahan ditolak.
- Produk yang punya riwayat penyesuaian stok tidak dapat dihapus (nonaktifkan saja).

## Resep & Bahan Baku (Admin)
- Tandai produk sebagai **Bahan baku** dan beri satuan stok (gram, ml, pcs). Bahan baku tidak dijual di kasir.
- Isi resep di halaman edit produk: bahan dan jumlahnya untuk satu porsi. Stok yang tampil di kasir adalah porsi yang masih bisa dibuat, dan modal dihitung dari harga bahan.
- Penjualan memotong stok bahan; void dan retur mengembalikannya. Penjualan yang bahannya kurang ditolak, kecuali penjualan offline yang tetap disimpan dan ditandai di Audit Log.

## Stok Opname
- Kasir atau admin memulai hitungan di menu **Stok Opname**, memindai atau mencari barang, lalu mengisi jumlah di rak tanpa melihat angka sistem.
- Setelah dikirim, admin melihat selisih dan nilainya, lalu menyetujui atau membatalkan. Selisih ditambahkan ke stok saat disetujui, jadi penjualan selama penghitungan tetap terhitung.
- Satu cabang menjalankan satu hitungan pada satu waktu. Menu yang memakai resep tidak dihitung; bahannya yang dihitung.

## Kedaluwarsa (Admin)
- Tanggal kedaluwarsa diisi per barang saat membuat pembelian, bisa dikoreksi saat barang diterima, atau diberikan untuk stok yang sudah ada di menu **Kedaluwarsa**.
- Daftar menampilkan barang yang sudah lewat dan yang akan lewat dalam 30 hari beserta sisa dan nilai modalnya. Dashboard admin menampilkan peringatan, dan layar Kasir menandai produk yang punya stok lewat tanggal.
- **Sisa per tanggal adalah perkiraan**: penjualan tidak mencatat tanggal mana yang terjual, jadi tanggal terlama dianggap terjual lebih dulu.
- **Buang** mengurangi stok dan tercatat di riwayat stok beralasan "Kedaluwarsa". **Hapus catatan** hanya menghapus tanggalnya; stok tetap.
- Penjualan barang yang lewat tanggal tidak diblokir, hanya ditandai.

## Shift Kasir
- Setiap kasir membuka shift dengan uang awal, lalu menutupnya dengan uang yang dihitung di laci. Satu cabang hanya punya satu shift berjalan, dan shift itu ditutup pemiliknya atau admin sebelum kasir lain membuka shift.
- Selama shift berjalan, kasir hanya melihat uang awal; rincian dan selisihnya muncul setelah ditutup.
- Shift dari hari sebelumnya harus ditutup sebelum bisa mengasir lagi. Admin yang punya shift berjalan menutupnya dulu sebelum membuka dashboard atau halaman pengelolaan.
- `kas seharusnya = uang awal + penjualan tunai + kasbon dibayar tunai + uang masuk - retur tunai - beban dan supplier tunai - uang keluar`, dihitung hanya dari catatan kasir itu selama shift.
- **Uang masuk/keluar laci** untuk hal lain, mis. setor ke pemilik, atau retur dan beban yang diinput admin tetapi uangnya diambil dari laci kasir. Catatan ini hanya memengaruhi shift, tidak masuk Tutup Kasir harian atau Arus Kas.
- Kasir hanya melihat shift miliknya. Admin melihat semuanya dan bisa menutup shift yang lupa ditutup. Shift yang sudah ditutup tidak bisa diubah.
- Opsi **Kasir wajib buka shift** di Pengaturan (bawaan: mati) menolak penjualan bila shift belum dibuka.

## Absensi
- Petugas absen masuk dan pulang di menu **Absensi**. Membuka shift juga mencatat absen masuk.
- Kasir melihat catatannya sendiri. Admin melihat semua orang di cabangnya beserta total jam untuk tanggal yang dipilih, dan bisa mencatat absen pulang untuk yang lupa.

## Label Gelas
- Satu label untuk tiap barang, dicetak dari struk setelah bayar, detail transaksi, atau tiket dapur. Isinya nama barang, varian, catatan, dan urutan seperti 2/3.
- Ukuran 58×40, 50×30, atau 40×30 mm, dicetak lewat browser.

## Tutup Kasir / Cash Closing (Admin)
- Halaman **Tutup Kasir** untuk mencocokkan uang fisik di laci dengan penjualan tunai, retur, dan beban tunai pada tanggal terpilih.
- Ringkasan otomatis: penjualan tunai, beban tunai (beban operasional metode Tunai **dan pembayaran supplier tunai**), retur tunai (dari transaksi tunai), dan penjualan non-tunai (tidak masuk laci).
- Form tutup kasir: kas awal, kas dihitung fisik, catatan; pratinjau kas seharusnya & selisih langsung (Alpine.js).
- Server menghitung `kas seharusnya = kas awal + penjualan tunai + kasbon dibayar tunai - retur tunai - beban tunai - pembayaran supplier tunai` dan menyimpan selisih (sesuai/lebih/kurang).
- Satu tanggal hanya bisa ditutup sekali; transaksi void tidak dihitung; riwayat tutup kasir dengan pencarian tanggal lewat pemilih tanggal.
- Navigasi sidebar admin mendapat menu **Tutup Kasir**.

## Beban Operasional (Admin)
- Halaman **Beban** (sidebar admin) untuk mencatat pengeluaran operasional: tanggal, kategori (**Listrik**, **Sewa tempat**, **Gaji karyawan**, **Bahan baku**, **Transportasi**, **Perlengkapan**, **Lainnya**), deskripsi, jumlah, **metode pembayaran** (Tunai/QRIS/Transfer/Kartu), dan catatan opsional.
- Daftar beban dengan pencarian deskripsi, filter kategori, metode pembayaran, dan rentang tanggal, ringkasan jumlah catatan, total rupiah, serta pisahan tunai/non-tunai; pagination; tambah, edit, dan hapus beban.
- Total beban pada periode yang sama dipakai di **Laporan Penjualan** (mengurangi laba kotor menjadi **laba bersih**) dan di **Laporan Arus Kas** (beban per hari & per kategori, arus kas setelah beban, rincian tunai vs non-tunai).
- Beban ber-metode **Tunai** mengurangi kas laci pada **Tutup Kasir** tanggal tersebut; beban non-tunai (QRIS/Transfer/Kartu) tidak dihitung di laci.
- Navigasi sidebar admin mendapat menu **Beban**.

## Demo Data
- `ProductSeeder`: 8 produk contoh dari beberapa kategori, master kategorinya, serta contoh grup varian & tambahan (**Ukuran**, **Gula**, **Tambahan Kopi**, **Topping**).
- `DemoTransactionSeeder`: transaksi contoh 7 hari terakhir agar dashboard dan laporan langsung terisi.
- `DemoExpenseSeeder`: 5 contoh beban operasional (listrik/QRIS, bahan/transfer, transport, perlengkapan, lainnya) agar laba bersih, arus kas, dan beban tunai langsung terisi.
- `DemoTableSeeder`: 10 meja contoh (kapasitas 2–8 kursi) agar pemilih meja di kasir langsung terisi.
- `DemoOpenBillSeeder`: 2 contoh pesanan terbuka (Meja 5 & Meja 9) beserta tiket dapurnya (satu sudah berstatus **Dimasak**) agar layar kasir dan layar dapur langsung terisi.
- `DemoReservationSeeder`: 3 contoh reservasi hari ini (Siti Rahma di Meja 2 sudah **Duduk**, Budi Santoso di Meja 5 dan Andi Wijaya di Meja 7 masih **Dipesan**) agar halaman Reservasi langsung terisi.
- `DemoStoreSeeder`: cabang toko (retail), 4 supplier dengan lama tempo berbeda, 2 promo, dan satuan Pak untuk satu produk.
- `DatabaseSeeder`: membuat akun superadmin demo lalu menjalankan seluruh seeder di atas secara berurutan.

## Peran & Hak Akses

| Aksi | Admin | Kasir |
|---|---|---|
| Login / logout | ✅ | ✅ |
| Lihat dashboard | ✅ | ❌ (diarahkan ke kasir) |
| Transaksi di kasir, pesanan terbuka (simpan/buka/pindah meja/hapus) | ✅ | ✅ |
| Kelola meja (tambah/edit/hapus) | ✅ | ❌ (403) |
| Reservasi meja (tambah/ubah/dudukkan/selesai/batalkan) | ✅ | ✅ |
| Layar dapur: lihat tiket, ubah status, cetak tiket dapur (browser / thermal) | ✅ | ✅ |
| Cetak struk ke printer thermal | ✅ | miliknya sendiri |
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
| Bekerja di cabang | cabangnya sendiri (superadmin: semua, bisa berpindah) | cabangnya sendiri |
| Kelola cabang dan akun superadmin | hanya superadmin | ❌ (403) |
| Kirim stok, harga per cabang | ✅ | ❌ (403) |
| Terima kiriman stok | ✅ | ✅ (cabangnya sendiri) |
| Shift kasir: buka, catat uang laci, tutup | semua | miliknya sendiri |
| Absensi | semua | miliknya sendiri |
| Stok opname | hitung, setujui, batalkan | hitung & kirim |
| Resep & batas kasbon pelanggan | ✅ | ❌ (403) |
| Tanggal kedaluwarsa & buang barang | ✅ | ❌ (403) |
| Tutup kasir (cash closing) | ✅ | ❌ (403) |
| Laporan penjualan, arus kas, neraca & ekspor CSV | ✅ | ❌ (403) |
| Lihat daftar kasbon & catat pembayarannya | ✅ | ✅ |
| Cetak label barcode | ✅ | ❌ (403) |
| Lihat & tambah pelanggan, pakai member/poin/voucher di kasir | ✅ | ✅ |
| Ubah / hapus pelanggan | ✅ | ❌ (403) |
| Kelola kategori, varian & tambahan, satuan, promo, voucher | ✅ | ❌ (403) |
| Supplier, pembelian, terima barang, retur, bayar hutang | ✅ | ❌ (403) |
| Audit log & backup | ✅ | ❌ (403) |

Catatan: halaman pesan mandiri pelanggan `/order/{token}` bersifat **publik** (tanpa login, hanya dengan token QR meja aktif), form login publik untuk tamu, dan form register hanya terbuka saat belum ada pengguna (atau bila `POS_ALLOW_REGISTRATION=true`).

## Batasan & Rencana Lanjutan

- Barang yang kurang saat kiriman diterima tidak dicatat sebagai beban. Rincian laporan dan arus kas dibuka per cabang.
- Laporan laba memakai snapshot modal. Neraca hanya untuk keadaan sekarang, belum bisa untuk tanggal lampau, dan penyusutan aset diisi manual.
- Belum ada uji browser end-to-end otomatis (saat ini feature test HTTP + verifikasi manual).
- HPP tidak ikut naik untuk tambahan berbayar.
- Real-time membutuhkan service Reverb yang terjangkau browser; tanpa itu layar dapur & status QR kembali ke polling. Cetak thermal baru mendukung printer jaringan ESC/POS (TCP, umumnya port 9100) — printer USB/Bluetooth tetap lewat dialog cetak browser.
- Penjualan offline memakai harga dan promo saat halaman terakhir dimuat, dan antreannya tersimpan di browser perangkat itu; jangan hapus data browser sebelum terkirim. Tiket dapur tidak dibuat untuk penjualan yang terkirim lebih dari 15 menit kemudian.
- File backup tersimpan di server yang sama; isi `POS_BACKUP_COPY_PATH` atau unduh salinannya secara berkala.
- Belum ada reservasi meja berulang atau editor denah tata letak bebas; denah meja saat ini berupa grid otomatis yang diurutkan menurut nomor meja.
- Pelanggan baru bisa membatalkan pesanan QR selama tiket dapur masih Antri, dan belum bisa mengubah item setelah dikirim. Pembayaran dari meja yang ditolak karena pesanannya sudah ditutup dikembalikan manual (tercatat di audit log).
- Tautan QR mengikuti host yang dipakai saat membuka halaman cetak; bila server diakses lewat `localhost`, QR harus dicetak ulang lewat alamat IP LAN agar bisa dibuka HP pelanggan.
- Satu meja masih bisa punya lebih dari satu pesanan terbuka (mis. tamu tambah pesanan); pemilih meja di kasir menandai meja terisi, dan pindah meja menolak meja yang sudah terpakai.
