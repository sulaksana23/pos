# Changelog

Nomor versi mengikuti [Semantic Versioning](https://semver.org/) dan disamakan dengan versi Rust.

## 0.17.1 - 2026-12-30

### Diperbaiki

- Kolom uang menampilkan titik ribuan saat diketik. Sebelumnya `15.000` di sebagian kolom ditolak atau terbaca sebagai Rp 15.
- Nilai minus ditulis `- Rp 5.000` di semua halaman, dan grafik memakai satuan `rb`.
- Kolom jumlah barang, seperti stok, opname, dan pembelian, juga menampilkan titik ribuan. Sebelumnya stok `1.000` bisa terbaca 1.
- Angka stok ditulis dengan titik ribuan di semua halaman.

## 0.17.0 - 2026-12-30

Menyusul versi Rust: resep, stok opname, absensi, label, dan pengaman kasir.

### Baru

- **Resep dan bahan baku**: penjualan memotong stok bahan, modal mengikuti harga bahannya, dan kasir menampilkan porsi yang masih bisa dibuat.
- **Stok opname**: petugas menghitung tanpa melihat angka sistem, admin memeriksa selisih lalu menyetujui. Penjualan selama penghitungan tetap terhitung.
- **Absensi** masuk dan pulang dengan rekap jam per orang. Membuka shift juga mencatat absen masuk.
- **Label gelas** per barang dari transaksi dan tiket dapur, ukuran 58×40, 50×30, atau 40×30 mm.
- Batas **diskon manual kasir**, **pembulatan total tunai**, dan **batas kasbon** per pelanggan.
- Salinan backup otomatis ke folder lain lewat `POS_BACKUP_COPY_PATH`.

### Diubah

- Satu cabang hanya punya satu shift berjalan. Shift dari hari sebelumnya harus ditutup sebelum mengasir lagi, dan admin menutup shiftnya sebelum membuka dashboard atau menu pengelolaan.
- Kasir menutup shift tanpa melihat angka sistem, dan tidak lagi membuka dashboard.
- Penjualan offline yang stok, harga, atau diskonnya tidak cocok tetap tersimpan dan ditandai di Audit Log, bukan ditolak.
- Nomor struk cabang selain yang pertama memuat nomor cabangnya, mis. `TRX-2-20261224-0001`.

### Diperbaiki

- Backup yang dibuat saat ada penjualan bisa berisi data yang tidak cocok satu sama lain. Sekarang semua tabel dibaca dari satu waktu yang sama.

### Keamanan

- Paket PHP diperbarui; empat celah yang dilaporkan `composer audit` tertutup.

### Saat memperbarui

- Buat backup dulu, tutup semua shift, lalu jalankan `php artisan migrate` dan `npm run build`. Muat ulang halaman kasir di setiap perangkat.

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

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`. Muat ulang halaman kasir di setiap perangkat.

## 0.15.0 - 2026-12-28

Menyusul versi Rust: isinya sama dengan rilis Rust 0.8.0 sampai 0.15.0.

### Baru

- **Pembelian**: lama tempo per supplier, usulan belanja dari stok menipis, beli per pak atau dus, batas terima, penerimaan bertahap (GRN), retur ke supplier (RTV), uang kembali dari supplier, ubah PO, cetak PO/GRN/RTV, dan kirim PO lewat WhatsApp.
- **Promo otomatis**: beli X gratis Y atau diskon persen untuk satu produk, kategori, atau semua produk, dengan batas tanggal dan jam. Potongan terbesar dipasang sendiri dan tercetak di struk.
- **Satuan pak dan dus** dengan harga dan barcode sendiri. Stok tetap per biji, juga di open bill, retur, dan void.
- **QRIS otomatis** lewat Midtrans: transaksi tersimpan sendiri setelah pelanggan membayar.
- **Layar pelanggan** di jendela kedua, berisi belanja, promo, total, kode QRIS, dan kembalian.
- **Laporan harian** lewat email dan/atau Telegram, per cabang.
- **Peran superadmin**. Hanya superadmin yang bisa berpindah cabang, mengatur cabang, dan mengelola akun superadmin.
- **Jenis usaha per cabang**: restoran/kafe atau toko. Toko tidak memakai meja, dapur, reservasi, open bill, dan pesan lewat QR meja.
- **Komisi dan target penjualan bulanan** per kasir di laporan penjualan.
- **Dashboard** 7, 14, atau 30 hari yang memperbarui datanya sendiri; kartu dan batang grafik bisa diklik.
- Tombol tampilkan password, dan tanda `-` di impor CSV untuk mengosongkan kategori, barcode, dan harga grosir.
- Data contoh: cabang toko, empat supplier, dua promo, dan satu satuan pak.

### Diubah

- Admin dan kasir hanya bekerja di cabangnya sendiri.
- Arus kas dikurangi pembayaran ke supplier, jadi angkanya bisa lebih kecil dari sebelumnya untuk periode yang sama.
- Halaman QR meja memakai UUID, bukan nomor urut.
- `POST /purchases/{id}/receive` diganti `POST /purchases/{id}/receipts`.

### Diperbaiki

- Pesanan lewat QR meja dengan produk yang sama di beberapa baris kini dihitung bersama terhadap stok.
- Open bill menolak produk yang tidak dijual atau melebihi stok saat disimpan, bukan baru saat dibayar.
- Hutang dan jumlah pembelian di halaman Supplier hanya menghitung cabang yang sedang dibuka.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`. Admin pertama (akun admin dengan ID terkecil) menjadi superadmin. Setelah itu buat backup baru; backup lama tetap bisa dipulihkan.

## 0.7.1 - 2026-12-27

### Diubah

- Di ponsel dan tablet, sidebar tersembunyi dan dibuka lewat tombol menu di kiri atas. Bilah bawah di ponsel cukup berisi lima jalan pintas.
- Daftar panjang seperti transaksi, produk, dan pelanggan tampil sebagai kartu di ponsel, jadi tidak perlu digeser ke samping.
- Tombol keranjang di kasir menjadi bilah yang menampilkan jumlah barang dan total.
- Tombol dan kolom isian lebih besar di layar sentuh. iPhone tidak lagi memperbesar halaman saat kolom ditekan.

### Diperbaiki

- Panel keranjang di ponsel tidak lagi tertutup kepala halaman dan bilah bawah.
- Pustaka tanggal Carbon diperbarui ke 3.17.0 untuk menutup dua celah keamanan.

## 0.7.0 - 2026-12-26

### Baru

- Impor produk dari Excel lewat file CSV. Produk baru ditambahkan dan yang sudah ada diperbarui berdasarkan SKU. Kategori yang belum ada dibuat otomatis.
- Semua baris diperiksa dulu. Bila ada yang salah, tidak ada yang disimpan dan nomor barisnya ditampilkan.
- Ekspor semua produk ke file yang sama, untuk diubah lalu diimpor lagi.
- Langkah awal di Dashboard untuk toko baru: data toko, produk, akun kasir, dan penjualan pertama. Hilang setelah ada penjualan.

### Diperbaiki

- Impor stok kini membaca CSV dari Excel berbahasa Indonesia, yang memakai titik koma.

### Perlu diketahui

- Stok produk yang sudah ada tidak berubah lewat impor produk; pakai menu Stok agar alasannya tercatat.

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

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`. Kiriman lama dianggap sudah diterima. Setelah itu buat backup baru.

## 0.5.0 - 2026-12-26

### Baru

- Beberapa cabang dalam satu aplikasi. Stok, penjualan, dapur, meja, reservasi, shift, tutup kasir, beban, pembelian, dan kedaluwarsa dihitung per cabang. Produk, harga, pelanggan, kasbon, voucher, dan supplier dipakai bersama.
- Setiap cabang bisa punya alamat, telepon, printer, dan zona waktu sendiri. Yang kosong mengikuti Pengaturan.
- Kasir bekerja di cabangnya sendiri. Admin berpindah cabang lewat pilihan di atas halaman.
- Kirim Stok antarcabang, lengkap dengan tanggal kedaluwarsanya.
- Laporan Penjualan menampilkan omzet dan beban semua cabang.

### Perlu diketahui

- Data yang sudah ada masuk ke cabang pertama, bernama "Pusat". Namanya bisa diganti di menu Cabang.
- Toko dengan satu cabang tidak perlu mengubah apa pun; pilihan cabang baru muncul setelah cabang kedua ditambahkan.
- Harga beli rata-rata dihitung dari stok semua cabang, karena harga dipakai bersama.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`. Setelah itu buat backup baru, karena backup lama belum memuat data cabang.

## 0.4.0 - 2026-12-26

### Baru

- Shift per kasir: uang awal, uang masuk dan keluar laci, lalu selisih saat shift ditutup. Di Pengaturan, kasir bisa diwajibkan membuka shift sebelum mencatat penjualan.
- Tanggal kedaluwarsa per barang masuk, diisi saat membuat atau menerima pembelian, atau untuk stok yang sudah ada.
- Halaman Kedaluwarsa untuk melihat dan membuang barang yang lewat tanggal, dengan peringatan di Dashboard dan tanda di layar Kasir.

### Perlu diketahui

- Sisa stok per tanggal adalah perkiraan: barang dengan tanggal terlama dianggap terjual lebih dulu.
- Uang masuk dan keluar laci hanya memengaruhi shift, tidak masuk Tutup Kasir harian atau Arus Kas.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`.

## 0.3.0 - 2026-12-26

### Baru

- Barcode produk: pindai langsung di layar Kasir, dan cetak label dari halaman Produk.
- Kasbon pelanggan: metode bayar Kasbon, cicilan, daftar utang, dan pengingat WhatsApp.
- Harga grosir per produk, berlaku otomatis mulai jumlah tertentu.
- Struk bisa dikirim lewat WhatsApp dari layar Kasir dan detail transaksi.
- Zona waktu toko (WIB, WITA, WIT) di menu Pengaturan; database tetap menyimpan UTC.
- Nomor versi tampil di menu samping.

### Diperbaiki

- Menu bawah di HP sekarang memuat semua menu dan bisa digeser.

### Saat memperbarui

- Buat backup dulu, lalu jalankan `php artisan migrate` dan `npm run build`.
- Zona waktu bawaan adalah WITA, dan `POS_BACKUP_TIME` memakai jam toko.
