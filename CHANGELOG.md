# Changelog

Nomor versi mengikuti [Semantic Versioning](https://semver.org/).

## Belum dirilis

## 0.18.0 - 2027-01-02

### Baru

- **API untuk aplikasi kasir di ponsel**: masuk dengan token, ambil katalog, kirim penjualan, serta buka dan tutup shift. Penjualan yang terkirim dua kali tetap tersimpan sekali.
- Mengganti password atau menonaktifkan akun langsung mengeluarkan akun itu dari semua ponsel.
- Percobaan masuk dari ponsel dibatasi, dan dihitung bersama percobaan di halaman masuk.

### Diubah

- Tampilan baru yang lebih ringkas dan responsif: dashboard, kasir, dan sidebar dengan pencarian menu. Semua menu selalu terlihat.

### Saat memperbarui

- Jalankan migrasi.

## 0.17.1 - 2026-12-30

### Diperbaiki

- Admin bisa mencatat absen pulang orang lain dari halaman Absensi. Sebelumnya tombolnya tidak ada.
- Kolom uang menampilkan titik ribuan saat diketik. Sebelumnya `15.000` di sebagian kolom terbaca sebagai Rp 15.
- Nilai minus ditulis `- Rp 5.000` di semua halaman, dan grafik memakai satuan `rb`.
- Kolom jumlah barang, seperti stok, opname, dan pembelian, juga menampilkan titik ribuan. Sebelumnya stok `1.000` bisa terbaca 1.
- Angka stok ditulis dengan titik ribuan di semua halaman.

## 0.17.0 - 2026-12-30

### Baru

- **Tampilan ponsel terasa seperti aplikasi**: keranjang, pilihan varian, struk, dan pesanan terbuka muncul dari bawah dan bisa ditarik turun untuk ditutup.
- **Paling laku** di kasir ponsel dan tablet: delapan produk terlaris 30 hari terakhir di cabang itu, digeser ke samping.
- Geser barang di keranjang ke kiri untuk menghapusnya, dengan tombol **Urungkan**.
- Tarik halaman ke bawah untuk memuat ulang datanya.
- Tombol melayang untuk aksi utama tiap halaman, dan kerangka halaman saat memuat.
- Salinan backup otomatis ke folder lain lewat `POS_BACKUP_COPY_PATH`.

### Diubah

- Jalan pintas di ponsel menjadi bilah melayang; hanya halaman yang dibuka yang menampilkan namanya.
- Kotak cari dan kategori di kasir tetap di atas saat daftar produk digulir.
- Diskon manual kasir pada penjualan offline yang melewati batas ditandai di Audit Log. Sebelumnya batasnya tidak diperiksa.
- Layar kasir, tukar barang, dan QR meja memuat varian semua produk sekaligus, jadi lebih ringan untuk toko dengan banyak produk.
- laravel-rust naik ke 0.7.

### Diperbaiki

- Backup yang dibuat saat ada penjualan bisa berisi data yang tidak cocok satu sama lain. Sekarang semua tabel dibaca dari satu waktu yang sama.
- Menekan tombol dua kali bersamaan tidak lagi bisa membuat dua stok opname atau dua absensi yang berjalan.

### Saat memperbarui

- Jalankan migrasi. Stok opname atau absensi ganda yang masih berjalan ditutup, dan yang pertama dibuat dipertahankan.

## 0.16.0 - 2026-12-28

### Baru

- **Penjualan offline**: saat server tidak terjangkau, kasir tetap bisa berjualan dan mencetak struk sementara. Penjualannya terkirim sendiri setelah tersambung dan tidak tercatat dua kali.
- **Bayar QRIS dari halaman QR meja** lewat Midtrans, tanpa ke kasir.
- **Neraca** per cabang di menu Keuangan: aset, kewajiban, dan modal, dengan isian manual untuk saldo awal, aset tetap, utang lain, dan setoran PPN.
- **Foto produk**, diunggah dari halaman produk dan tampil di kasir serta halaman QR meja.
- **Tukar barang** bisa memilih varian dan tambahan barang pengganti.
- Pesanan terbuka menyimpan **member**-nya.

### Diubah

- Retur sebagian menarik poin yang didapat dan mengembalikan poin yang ditukar, sesuai porsi barangnya. Retur lama tidak dihitung ulang.
- Penjualan yang jawabannya hilang di jaringan aman dicoba lagi: transaksinya tetap satu.
- Kasir menolak penjualan bila pengguna atau cabang yang dibuka sudah berganti di tab lain.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `cargo run -- migrate` dan `npm run build`. Muat ulang halaman kasir di setiap perangkat.

## 0.15.1 - 2026-12-28

### Diperbaiki

- Akun pertama yang mendaftar di toko baru kini menjadi superadmin, jadi bisa mengatur cabang.
- Promo untuk satu produk atau satu kategori tidak bisa disimpan sebelum produk atau kategorinya dipilih. Sebelumnya promo itu berlaku untuk semua produk.

## 0.15.0 - 2026-12-28

### Baru

- PO bisa diubah selama barangnya belum datang. Setelah diterima sebagian, jatuh tempo, batas terima, dan catatannya masih bisa diubah, jadi batas terima bisa diperpanjang.
- Pembelian per pak atau dus dengan harga per satuan itu; stok tetap masuk per biji. Penerimaan dan retur bisa diisi per dus atau per biji.
- Cetak PO, bukti terima barang (GRN), dan retur (RTV), serta kirim PO ke supplier lewat WhatsApp.

### Diperbaiki

- Hutang dan jumlah pembelian di halaman Supplier hanya menghitung cabang yang sedang dibuka.
- Usulan belanja menghitung isi pak dan dus yang terjual, bukan satu biji per dus.

## 0.14.0 - 2026-12-28

### Baru

- Pesanan berisi pak atau dus bisa disimpan sebagai open bill, lalu digabung, dipisah, dan dibayar dengan harga dan isi yang benar. Satuan yang masih ada di pesanan belum dibayar tidak bisa dihapus.
- Uang kembali dari supplier: kelebihan bayar setelah retur, tutup sisa PO, atau pembatalan bisa dicatat, dan uang tunainya masuk lagi ke hitungan laci.
- PO yang sudah dibayar sebagian (DP) bisa dibatalkan selama barangnya belum datang; uang yang sudah dibayar menjadi kelebihan bayar.
- Arus kas menampilkan pembayaran ke supplier.

### Diubah

- Arus kas bersih kini dikurangi pembayaran ke supplier, jadi angkanya bisa lebih kecil dari sebelumnya untuk periode yang sama.

### Diperbaiki

- Pak atau dus dari produk dengan varian wajib tidak lagi ditolak saat dibayar.
- Tiket dapur ikut berubah saat barang satuan diganti menjadi pak.
- Jumlah di form penerimaan mengikuti sisa barang setelah penerimaan sebagian.
- PO yang diterima sebagian ikut dihitung sebagai menunggu barang di halaman Pembelian.

## 0.13.0 - 2026-12-28

### Baru

- Batas terima PO (not after date). Barang yang datang setelah tanggal itu ditolak, dan PO-nya ditandai lewat batas.
- Penerimaan barang (GRN) bisa bertahap. Setiap kedatangan punya nomor `GRN-…`, jumlah per barang, tanggal kedaluwarsa, dan catatan. PO berstatus "Diterima sebagian" sampai semua datang, atau sisanya ditutup sehingga tagihan mengikuti barang yang diterima.
- Retur ke supplier (RTV) dengan nomor `RTV-…` dan alasan (rusak, kedaluwarsa, salah kirim, kelebihan kirim). Stok berkurang, hutang ke supplier dipotong, dan kelebihan bayar ditampilkan untuk ditagih balik.

### Diubah

- `POST /purchases/{id}/receive` diganti `POST /purchases/{id}/receipts`; retur memakai `POST /purchases/{id}/returns`.

## 0.12.0 - 2026-12-28

### Baru

- Jatuh tempo per supplier: isi lama tempo (hari) di data supplier, dan tanggal jatuh tempo pembelian terisi sendiri dari tanggal pesan. Tanggal itu tetap bisa diubah per pembelian.
- Data contoh berisi empat supplier dengan tempo berbeda.

## 0.11.0 - 2026-12-28

### Baru

- Dashboard lebih interaktif: grafik penjualan 7, 14, atau 30 hari dengan keterangan saat disorot; klik batang untuk membuka transaksi hari itu.
- Dashboard memperbarui datanya sendiri setiap 30 detik, dengan tombol muat ulang.
- Kartu ringkasan bisa diklik, angkanya dihitung naik, dan produk terlaris bisa diurutkan menurut jumlah terjual atau omzet.

## 0.10.0 - 2026-12-27

### Baru

- Peran superadmin. Hanya superadmin yang bisa berpindah cabang, menambah dan mengatur cabang, serta membuat atau mengubah akun superadmin. Admin pertama otomatis menjadi superadmin.
- Jenis usaha kini per cabang: satu cabang bisa restoran/kafe, cabang lain toko. Kasir, menu, dan halaman mengikuti cabang yang sedang dibuka.

### Diubah

- Admin dan kasir tidak lagi bisa membuka cabang lain.
- Pilihan jenis usaha pindah dari Pengaturan ke halaman Cabang.

## 0.9.0 - 2026-12-27

### Baru

- Jenis usaha di pengaturan: restoran/kafe atau toko. Toko tidak memakai dine-in, meja, dapur, reservasi, pesanan belum bayar, maupun pesan lewat QR meja; penjualannya dicatat takeaway.
- Animasi halus saat pindah halaman, membuka dialog, dan memuat grafik dashboard.
- Tombol tampilkan password di halaman masuk.

## 0.8.1 - 2026-12-27

### Diubah

- Di ponsel dan tablet, sidebar tersembunyi dan dibuka lewat tombol menu di kiri atas. Bilah bawah di ponsel cukup berisi lima jalan pintas.
- Daftar panjang seperti transaksi, produk, dan pelanggan tampil sebagai kartu di ponsel, jadi tidak perlu digeser ke samping.
- Tombol keranjang di kasir menjadi bilah yang menampilkan jumlah barang dan total.
- Tombol dan kolom isian lebih besar di layar sentuh. iPhone tidak lagi memperbesar halaman saat kolom ditekan.

## 0.8.0 - 2026-12-27

### Baru

- Promo otomatis: beli X gratis Y atau diskon persen, untuk satu produk, kategori, atau semua produk, dengan batas tanggal dan jam (happy hour). Potongan terbesar dipasang sendiri di keranjang dan tercetak di struk.
- Satuan pak dan dus dengan harga dan barcode sendiri. Stok tetap per biji; retur dan void ikut mengembalikan sesuai isi.
- QRIS dengan kode otomatis lewat Midtrans. Transaksi selesai sendiri setelah pelanggan membayar; satu kode hanya untuk satu transaksi dengan nominal yang sama.
- Layar pelanggan di jendela kedua, berisi isi belanja, promo, total, dan kembalian.
- Laporan harian lewat email dan/atau Telegram setiap malam, per cabang.
- Usulan belanja: isi pembelian baru dari produk yang stoknya menipis, dengan jumlah dari kecepatan penjualan.
- Komisi dan target penjualan bulanan per kasir di laporan penjualan.
- Tanda `-` di impor CSV mengosongkan kategori, barcode, dan harga grosir.
- Alamat QR dan halaman admin meja memakai UUID, bukan nomor urut.

### Diperbaiki

- Pesanan lewat QR meja dengan produk yang sama di beberapa baris kini dihitung bersama terhadap stok, dan jumlahnya tidak lagi tertimpa.
- Open bill di kasir menolak produk yang sudah tidak dijual atau melebihi stok saat disimpan, bukan baru saat dibayar.

## 0.7.0 - 2026-12-26

### Baru

- Impor produk dari Excel lewat file CSV. Produk baru ditambahkan dan yang sudah ada diperbarui berdasarkan SKU. Kategori yang belum ada dibuat otomatis.
- Semua baris diperiksa dulu. Bila ada yang salah, tidak ada yang disimpan dan nomor barisnya ditampilkan.
- Ekspor semua produk ke file yang sama, untuk diubah lalu diimpor lagi.
- Langkah awal di Dashboard untuk toko baru: data toko, produk, akun kasir, dan penjualan pertama. Hilang setelah ada penjualan.

### Diperbaiki

- Impor stok kini membaca CSV dari Excel berbahasa Indonesia, yang memakai titik koma.

### Perlu diketahui

- Stok produk yang sudah ada tidak berubah lewat impor produk; pakai Penyesuaian Stok agar alasannya tercatat.

## 0.6.0 - 2026-12-26

### Baru

- Kiriman stok harus diterima dulu. Stok keluar dari cabang asal saat dikirim, dan baru masuk setelah cabang tujuan menghitung barangnya. Kekurangannya tercatat di kiriman dan di riwayat stok.
- Kasir bisa menerima kiriman untuk cabangnya, dengan pemberitahuan di Dashboard. Mengirim dan membatalkan tetap khusus admin.
- Kiriman yang belum diterima bisa dibatalkan; stok dan tanggal kedaluwarsanya kembali.
- Harga per cabang untuk kasir, pesanan tersimpan, dan pesanan lewat QR meja, diisi di halaman edit produk. Yang kosong mengikuti harga jual biasa.

### Perlu diketahui

- Barang di jalan tidak masuk stok cabang mana pun, tetapi tetap dihitung dalam harga beli rata-rata.
- Harga grosir berlaku di cabang selama lebih murah dari harga cabang itu.
- Bila ada yang kurang, tanggal kedaluwarsa terlama dianggap sampai lebih dulu.
- Cabang yang masih punya kiriman belum diterima tidak bisa dinonaktifkan.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `laravel migrate` dan `npm run build`. Kiriman lama dianggap sudah diterima. Setelah itu buat backup baru.

## 0.5.0 - 2026-12-26

### Baru

- Beberapa cabang dalam satu aplikasi. Stok, penjualan, dapur, meja, reservasi, shift, tutup kasir, beban, pembelian, dan kedaluwarsa dihitung per cabang. Produk, harga, pelanggan, kasbon, voucher, dan supplier dipakai bersama.
- Setiap cabang bisa punya alamat, telepon, printer, dan zona waktu sendiri. Yang kosong mengikuti Pengaturan.
- Kasir bekerja di cabangnya sendiri. Admin berpindah cabang lewat pilihan di atas halaman.
- Kirim Stok antarcabang, lengkap dengan tanggal kedaluwarsanya.
- Laporan Penjualan menampilkan omzet dan beban semua cabang.

### Diperbaiki

- Meja kini bisa diubah tanpa mengganti nomornya.

### Perlu diketahui

- Data yang sudah ada masuk ke cabang pertama, bernama "Pusat". Namanya bisa diganti di menu Cabang.
- Toko dengan satu cabang tidak perlu mengubah apa pun; pilihan cabang baru muncul setelah cabang kedua ditambahkan.
- Harga beli rata-rata dihitung dari stok semua cabang, karena harga dipakai bersama.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `laravel migrate`. Setelah itu buat backup baru, karena backup lama belum memuat data cabang.

## 0.4.0 - 2026-12-26

### Baru

- Shift per kasir: uang awal, uang masuk dan keluar laci, lalu selisih saat shift ditutup. Di Pengaturan, kasir bisa diwajibkan membuka shift sebelum mencatat penjualan.
- Tanggal kedaluwarsa per barang masuk, diisi saat membuat atau menerima pembelian, atau untuk stok yang sudah ada.
- Halaman Kedaluwarsa untuk melihat dan membuang barang yang lewat tanggal, dengan peringatan di Dashboard dan tanda di layar Kasir.

### Perlu diketahui

- Sisa stok per tanggal adalah perkiraan: barang dengan tanggal terlama dianggap terjual lebih dulu.
- Uang masuk dan keluar laci hanya memengaruhi shift, tidak masuk Tutup Kasir harian atau Arus Kas.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `laravel migrate`.

## 0.3.0 - 2026-12-26

### Baru

- Barcode produk: pindai langsung di layar Kasir, dan cetak label dari halaman Produk.
- Kasbon pelanggan: metode bayar Kasbon, cicilan, daftar utang, dan pengingat WhatsApp.
- Harga grosir per produk, berlaku otomatis mulai jumlah tertentu.
- Struk bisa dikirim lewat WhatsApp dari layar Kasir dan detail transaksi.

### Diperbaiki

- Tutup kasir kini menghitung retur tunai dari penjualan hari sebelumnya dan pembayaran tunai ke supplier.
- Laporan metode bayar kini mengurangi tunai dengan retur tunai.
- Di HP, nomor pelanggan di halaman Kasbon tidak lagi menempel ke jumlah utangnya.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `laravel migrate`.

## 0.2.0 - 2026-12-26

### Baru

- Zona waktu toko (WIB, WITA, WIT) di menu Pengaturan. Berlaku untuk struk, nomor struk, dashboard, laporan, tutup kasir, dapur, voucher, reservasi, pembelian, log, dan backup.
- Menu untuk Penyesuaian Stok, Pengguna, Catatan Aktivitas, Backup, dan Pengaturan.
- Nomor versi tampil di menu samping dan halaman Pengaturan.

### Diperbaiki

- Penjualan dini hari tidak lagi masuk ke laporan hari sebelumnya.
- Menu bawah di HP bisa digeser, sehingga semua menu terjangkau.

### Saat memperbarui

- Zona waktu bawaan adalah WITA. Pilih WIB atau WIT di Pengaturan bila perlu, atau isi `POS_TIMEZONE` di `.env`.
- `POS_BACKUP_TIME` sekarang memakai jam toko, sebelumnya UTC.
- Data lama tidak berubah. Penjualan lama ditampilkan dengan jam toko, jadi angka harian di laporan lama bisa bergeser. Nomor struk dan tutup kasir yang sudah tersimpan tetap sama.

## 0.1.0

- Versi pertama: kasir, dapur, meja, pesan mandiri lewat QR, stok, pembelian, laporan, dan tutup kasir.
