# Riset: POS kita dibanding POS profesional

Tanggal: 29 Desember 2026. Pembanding: Olsera, Moka, Majoo (Indonesia) dan Toast (restoran, AS).

Sumber fitur pesaing adalah halaman resmi dan artikel ulasan; sebagian adalah materi promosi atau ulasan dari kompetitor, dan fitur pesaing sering bergantung paket. Anggap tabel ini sebagai peta kasar, bukan audit.

## Yang sudah kita punya (setara atau lebih)

| Fitur | POS kita | Olsera | Moka | Majoo | Toast |
|---|---|---|---|---|---|
| Kasir tunai/QRIS/transfer/kartu, bayar campur | ✅ | ✅ | ✅ | ✅ | ✅ |
| QRIS dinamis (nominal otomatis) | ✅ Midtrans | ✅ | ✅ | ✅ | – |
| Jual offline, sinkron otomatis tanpa dobel | ✅ | ? | ? | ? | ✅ |
| Multi cabang, harga per cabang, kirim stok | ✅ | ✅ (franchise, paket PRO) | ✅ | ✅ | ✅ |
| Meja, QR order dari meja, reservasi | ✅ | ✅ (AntarinMakan, PRO) | – | ✅ | ✅ |
| Layar dapur, open bill, pindah/gabung/pisah bill | ✅ | ✅ | – | ✅ | ✅ |
| Varian & tambahan (add-on) | ✅ | ✅ | ✅ | ✅ | ✅ (bertingkat) |
| Promo otomatis, voucher, poin member | ✅ | ✅ | ✅ (paket tertentu) | ✅ | ✅ |
| Kasbon dengan limit per pelanggan | ✅ | – | – | – | – |
| Shift, tutup buta, wajib closing tiap ganti shift | ✅ | ✅ | ✅ | ✅ | ✅ |
| Batas diskon kasir + catatan aktivitas | ✅ | ✅ (hak akses) | ✅ | ✅ | ✅ |
| Satuan jual (pcs/pak/dus), harga grosir, barcode & label | ✅ | ✅ | ✅ | ✅ | – |
| Pembelian, supplier, kedaluwarsa | ✅ | ✅ | ✅ | ✅ | ✅ |
| Laporan, arus kas, neraca, komisi & target kasir | ✅ | ✅ | ✅ | ✅ | ✅ |
| Layar pelanggan | ✅ | ? | ? | ✅ (dual screen) | ✅ |
| Backup terjadwal, laporan harian ke email/Telegram | ✅ | ? | ? | ? | – |
| Self-host, tanpa biaya langganan | ✅ | – | – | – | – |

## Yang belum kita punya

Diurutkan dari yang paling berguna untuk toko/kafe kecil-menengah dan paling mungkin dikerjakan tanpa kontrak pihak ketiga.

| # | Fitur | Ada di | Kenapa penting | Butuh pihak ketiga? |
|---|---|---|---|---|
| 1 | **Resep & bahan baku**: jual 1 kopi susu mengurangi stok kopi, susu, gula, cup; HPP dari resep | Olsera, Majoo | Inti untuk kafe/resto: stok bahan & HPP akurat | Tidak |
| 2 | **Stok opname terjadwal**: hitung fisik per lokasi, selisih otomatis, persetujuan admin | Majoo, Olsera | Mencegah kebocoran stok | Tidak |
| 3 | **Struk digital lewat WhatsApp/email** untuk setiap penjualan | Moka | Hemat kertas, pelanggan simpan bukti | Tidak (WA buka pesan, seperti kasbon) |
| 4 | **Absensi karyawan** (masuk/pulang dari HP, terhubung shift) | Olsera, Majoo, Toast | Sering diminta pemilik toko | Tidak |
| 5 | **Cetak label pesanan** (stiker gelas: nama, varian, catatan) | Olsera (beverages) | Wajib untuk kedai minuman | Tidak (printer label) |
| 6 | **Nomor seri / IMEI** per unit barang | Olsera (elektronik) | Toko HP/elektronik, garansi | Tidak |
| 7 | **Toko online sendiri** (katalog + pesan antar/ambil) | Olsera, Majoo | Jual di luar jam toko | Tidak (pakai QR order yang ada) |
| 8 | **Ekspor akuntansi** (jurnal, format Mekari Jurnal/Accurate) | Olsera, Moka | Akuntan tidak input ulang | Format resmi perlu dicek |
| 9 | **Integrasi GrabFood/GoFood/ShopeeFood & marketplace** | Majoo, Olsera, Toast | Pesanan online masuk kasir | Ya, kemitraan API |
| 10 | **Payroll/gaji** dari absensi & komisi | Majoo, Toast | Sekali jalan | Tidak, tapi aturan pajak |
| 11 | **Kios pesan mandiri** di toko | Toast | Antrean ramai | Tidak (turunan QR order) |

## Usulan urutan kerja

1. Resep & bahan baku (paling berdampak untuk kafe/resto).
2. Stok opname.
3. Struk digital WhatsApp.
4. Absensi karyawan terhubung shift.
5. Label pesanan minuman.

Nomor 9 (GoFood/GrabFood/marketplace) baru bisa setelah toko mendaftar sebagai mitra dan mendapat akses API resmi.

## Sumber

- Olsera: https://olsera.com/en/olsera-pro, https://www.olsera.com/en/pos/toko-kelontong, https://olsera.com/en/pos/toko-elektronik, https://olsera.com/en/pos/beverages, https://apps.apple.com/id/app/olsera-office/id1478712450, https://www.jurnal.id/id/blog/integrasi-jurnal-dengan-aplikasi-kasir-olsera-pos/
- Moka: https://apps.apple.com/id/app/moka-pos/id955811575, https://www.hashmicro.com/id/blog/review-aplikasi-moka-pos/, https://www.jurnal.id/id/blog/aplikasi-sistem-kasir-moka-pos-kini-sudah-terintegrasi-dengan-jurnal
- Majoo: https://majoo.id/harga, https://majoo.id/demo-majoo, https://majoo.id/bisnis/aplikasi-kasir-dan-point-of-sale-restoran-cafe-coffee-shop, https://www.hashmicro.com/id/blog/aplikasi-majoo/
- Toast: https://pos.toasttab.com/ca/restaurant-pos, https://pos.toasttab.com/toast-platform, https://pos.toasttab.com/restaurant-software
