# Panduan Instalasi & Operasional

## Daftar Isi

- [Prasyarat](#prasyarat)
- [Opsi A — Docker (disarankan)](#opsi-a--docker-disarankan)
- [Opsi B — Tanpa Docker (lokal)](#opsi-b--tanpa-docker-lokal)
- [Akun Demo & Data Seeder](#akun-demo--data-seeder)
- [Konfigurasi `.env`](#konfigurasi-env)
- [Real-time dengan Laravel Reverb](#real-time-dengan-laravel-reverb)
- [Printer Thermal](#printer-thermal)
- [Memasang sebagai Aplikasi (PWA)](#memasang-sebagai-aplikasi-pwa)
- [Scheduler & Backup](#scheduler--backup)
- [Memperbarui Aplikasi](#memperbarui-aplikasi)
- [Pemecahan Masalah](#pemecahan-masalah)

## Prasyarat

| Opsi | Kebutuhan |
|---|---|
| Docker | Docker + Docker Compose, Node.js 22 + npm (build aset Vite di host), Git |
| Tanpa Docker | PHP 8.4 dengan ekstensi `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `zip`, `bcmath`, `pcntl`; Composer 2; PostgreSQL 17; Node.js 22 + npm |

## Opsi A — Docker (disarankan)

```bash
git clone -b php-laravel https://github.com/sulaksana23/pos.git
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

Service Docker:

| Service | Image | Port host | Keterangan |
|---|---|---|---|
| `nginx` | nginx:1.27-alpine | `8081` | Web server, root di `public/` |
| `app` | Dockerfile lokal | – | PHP-FPM 8.4, port 9000 internal |
| `scheduler` | Dockerfile lokal | – | `php artisan schedule:work` (backup harian otomatis) |
| `reverb` | Dockerfile lokal | `8082` → 8080 | `php artisan reverb:start` (WebSocket real-time) |
| `db` | postgres:17-alpine | `5433` | Database `laravel`, user `laravel` |

> Port `8080` dan `5432` sengaja dihindari di host agar tidak bentrok dengan stack lain. Health check tersedia di `/up`.

Koneksi database dari host:

```bash
psql -h localhost -p 5433 -U laravel -d laravel   # password: secret
```

Perintah artisan lain:

```bash
docker compose exec -T app php artisan test --compact
docker compose exec -T app php artisan route:list --except-vendor
docker compose exec -T app composer <command>
```

Menghentikan stack:

```bash
docker compose down          # data tetap tersimpan di volume pgdata
docker compose down -v       # hapus data database juga
```

## Opsi B — Tanpa Docker (lokal)

```bash
git clone -b php-laravel https://github.com/sulaksana23/pos.git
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

Tanpa Docker, jalankan proses pendukung di terminal terpisah bila dibutuhkan:

```bash
php artisan schedule:work        # backup harian otomatis
php artisan reverb:start         # WebSocket real-time (opsional)
```

Untuk Reverb lokal, ubah `REVERB_HOST=127.0.0.1` dan `VITE_REVERB_PORT=8080` (port default `reverb:start`), lalu `npm run build` ulang. Bila tidak ingin memakai Reverb, lihat [cara mematikannya](#mematikan-real-time).

## Akun Demo & Data Seeder

Setelah `php artisan migrate --seed` (atau `db:seed`):

| Peran | Email | Password |
|---|---|---|
| Admin | `admin@pos.test` | `password` |

- **Mulai dengan toko kosong**: jalankan `php artisan migrate` tanpa `--seed`, lalu daftar di `/register`; akun pertama menjadi admin. Bila data contoh sudah terlanjur masuk, `php artisan migrate:fresh` mengosongkannya, dan perintah ini menghapus **semua** data.
- Akun kasir baru dibuat admin lewat menu **Pengguna** (pendaftaran publik tertutup setelah ada pengguna).
- Seeder produk: `php artisan db:seed --class=ProductSeeder`
- Seeder transaksi contoh 7 hari: `php artisan db:seed --class=DemoTransactionSeeder`
- Seeder beban contoh: `php artisan db:seed --class=DemoExpenseSeeder`
- Seeder meja contoh: `php artisan db:seed --class=DemoTableSeeder`
- Seeder pesanan terbuka contoh: `php artisan db:seed --class=DemoOpenBillSeeder`
- Seeder reservasi contoh: `php artisan db:seed --class=DemoReservationSeeder`
- Semua seeder sekaligus: `php artisan db:seed`

Isi tiap seeder dijelaskan di [fitur.md → Demo Data](fitur.md#demo-data).

> **Ganti password akun demo sebelum dipakai di lingkungan nyata.**

## Konfigurasi `.env`

| Variabel | Default | Keterangan |
|---|---|---|
| `POS_TAX_RATE` | `0` | PPN default (%) bila belum diatur di Pengaturan |
| `POS_ALLOW_REGISTRATION` | `false` | `true` membuka pendaftaran kasir publik di `/register` |
| `POS_TIMEZONE` | `Asia/Makassar` | Zona waktu toko sebelum dipilih di Pengaturan |
| `POS_BACKUP_TIME` | `23:30` | Jam backup harian otomatis (jam toko) |
| `POS_BACKUP_KEEP` | `14` | Jumlah file backup terbaru yang disimpan |
| `POS_BACKUP_COPY_PATH` | – | Folder kedua untuk salinan setiap backup, misalnya disk lain. Salinan lama tidak dihapus otomatis |
| `POS_REPORT_TIME` | `21:00` | Jam kirim laporan harian (jam toko cabang) |
| `POS_REPORT_EMAILS` | – | Penerima laporan harian, dipisah koma. Butuh `MAIL_*` |
| `POS_TELEGRAM_BOT_TOKEN` / `POS_TELEGRAM_CHAT_ID` | – | Kirim laporan harian ke Telegram |
| `POS_MIDTRANS_SERVER_KEY` | – | Server key Midtrans; kosong berarti QRIS dicatat manual |
| `POS_MIDTRANS_PRODUCTION` | `false` | `true` untuk pembayaran sungguhan, `false` untuk sandbox |
| `BROADCAST_CONNECTION` | `reverb` | Driver broadcast (`log`/`null` untuk mematikan siaran) |
| `REVERB_APP_ID` / `REVERB_APP_KEY` / `REVERB_APP_SECRET` | `pos-local…` | Kredensial aplikasi Reverb — **ganti di produksi** |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | `reverb` / `8080` / `http` | Alamat Reverb dilihat dari server Laravel (nama service Docker) |
| `REVERB_SERVER_HOST` / `REVERB_SERVER_PORT` | `0.0.0.0` / `8080` | Alamat yang didengarkan proses `reverb:start` |
| `VITE_REVERB_APP_KEY` | `${REVERB_APP_KEY}` | Kunci untuk browser; **kosongkan untuk mematikan Echo** (tetap polling) |
| `VITE_REVERB_HOST` / `VITE_REVERB_PORT` / `VITE_REVERB_SCHEME` | `localhost` / `8082` / `http` | Alamat WebSocket dilihat dari **browser** |

Pengaturan toko lainnya (nama, alamat, footer struk, poin, printer thermal) diatur dari menu **Pengaturan** di aplikasi, bukan `.env`.

## Real-time dengan Laravel Reverb

Layar dapur dan status pesanan QR pelanggan diperbarui seketika lewat WebSocket. Dengan `.env.example` bawaan dan Docker, semuanya sudah tersambung: service `reverb` mendengarkan di port host **8082**.

Hal penting:

1. **Variabel `VITE_*` dibaca saat build.** Setiap kali mengubah `VITE_REVERB_*`, jalankan ulang `npm run build`.
2. **Akses dari perangkat lain di LAN** (tablet dapur, HP pelanggan): `VITE_REVERB_HOST=localhost` hanya berfungsi di komputer server. Isi dengan IP LAN server, mis. `VITE_REVERB_HOST=192.168.1.10`, lalu `npm run build`. (Bila `VITE_REVERB_HOST` kosong, Echo memakai hostname halaman yang sedang dibuka.) Pastikan port `8082` tidak diblokir firewall.
3. **HTTPS**: bila aplikasi dibuka lewat HTTPS, WebSocket juga harus `wss` — set `VITE_REVERB_SCHEME=https` dan pasang reverse proxy TLS di depan Reverb.
4. Kanal privat `kitchen` diotorisasi lewat `/broadcasting/auth` (hanya pengguna aktif yang login); kanal `self-order.{token}` publik.

### Mematikan real-time

Kosongkan `VITE_REVERB_APP_KEY=` lalu `npm run build`. Halaman otomatis kembali ke polling (dapur tiap 8 detik, status QR tiap 5 detik). Untuk berhenti menyiarkan event dari server, set juga `BROADCAST_CONNECTION=log` (atau `null`) dan service `reverb` boleh dihentikan. Bila server Reverb mati, transaksi tetap berjalan normal.

## Printer Thermal

Struk dan tiket dapur bisa dikirim langsung ke printer thermal **jaringan** (LAN/Wi-Fi) yang mendukung ESC/POS lewat port raw TCP (umumnya **9100**).

1. Hubungkan printer ke jaringan yang sama dengan server, lalu catat alamat IP-nya (biasanya tercetak di *self-test page* printer). Sebaiknya beri IP statis/reservasi DHCP.
2. Buka **Pengaturan → Printer Thermal** (admin):
   - **Aktifkan printer thermal**.
   - **Alamat IP/host**, mis. `192.168.1.50`.
   - **Port**: `9100` (default).
   - **Lebar kertas**: `58 mm` (32 karakter/baris) atau `80 mm` (48 karakter/baris).
   - **Cetak otomatis tiket dapur** (opsional): setiap tiket dapur baru langsung dicetak.
3. Simpan, lalu uji dengan tombol cetak thermal di detail transaksi atau di kartu tiket layar dapur.

Catatan:

- Koneksi dibuka **dari server** (container `app`) ke printer, bukan dari browser. Pastikan server/Docker host bisa menjangkau IP printer (`nc -vz 192.168.1.50 9100`).
- Printer USB/Bluetooth tidak didukung langsung; gunakan printer jaringan atau cetak lewat dialog browser (struk/tiket 80 mm tetap tersedia).
- Kegagalan cetak otomatis tidak menggagalkan penjualan; cetak ulang manual dari layar dapur.

## Memasang sebagai Aplikasi (PWA)

- Buka aplikasi di Chrome/Edge (desktop atau Android) lalu pilih **Install app** / **Tambahkan ke layar utama**; di iOS Safari gunakan **Share → Add to Home Screen**.
- Instalasi PWA umumnya mensyaratkan **HTTPS** (kecuali `localhost`). Untuk perangkat di LAN, pasang HTTPS bila ingin fitur install.
- Kasir tetap bisa berjualan saat koneksi putus dan mengirim penjualannya kemudian. Untuk membuka ulang halaman kasir tanpa jaringan dibutuhkan HTTPS (atau `localhost`).

## Scheduler & Backup

- Backup otomatis berjalan setiap hari pukul `POS_BACKUP_TIME` (default 23:30, jam toko) ke `storage/app/backups` (`.json.gz`), menyimpan `POS_BACKUP_KEEP` file terbaru (default 14). Jadwal ada di `routes/console.php`.
- Di Docker, service `scheduler` menjalankan `php artisan schedule:work`. Tanpa Docker, jalankan `php artisan schedule:work` atau pasang cron: `* * * * * cd /path/pos && php artisan schedule:run >> /dev/null 2>&1`.
- Laporan harian memakai scheduler yang sama. Coba kirim sekarang: `php artisan pos:daily-report`.
- QRIS otomatis: isi alamat notifikasi di dasbor Midtrans dengan `https://alamat-toko/api/midtrans/notification`. Tanpa alamat publik pun jalan, karena kasir menanyakan statusnya tiap 3 detik.
- Backup manual: `php artisan pos:backup` (atau tombol **Backup Sekarang** di menu Backup).
- Restore: `php artisan pos:restore nama-file.json.gz` — mengganti **seluruh** data, didahului backup pengaman otomatis.
- File backup tersimpan di server yang sama; unduh dan simpan salinan di tempat lain secara berkala.

## Memperbarui Aplikasi

```bash
git pull
docker compose exec -T app composer install
docker compose exec -T app php artisan migrate --force
npm install
npm run build
docker compose restart reverb scheduler
```

Tanpa Docker, jalankan `composer install`, `php artisan migrate`, dan `npm run build` langsung. JavaScript layar kasir & pesan QR ada di bundle Vite (`resources/js/pages`), jadi `npm run build` wajib setiap update. Service worker otomatis memakai aset build baru; bila tampilan belum berubah, muat ulang halaman (Ctrl+Shift+R).

## Pemecahan Masalah

| Gejala | Penyebab & solusi |
|---|---|
| `Unable to locate file in Vite manifest` | Aset belum di-build: jalankan `npm run build` (atau `npm run dev` saat pengembangan). |
| Port 8081/8082/5433 sudah dipakai | Ubah pemetaan port di `docker-compose.yml`, lalu sesuaikan `VITE_REVERB_PORT` dan build ulang. |
| Layar dapur tidak real-time (tapi tetap ter-update tiap 8 detik) | Cek `docker compose logs reverb`; pastikan `VITE_REVERB_HOST`/`PORT` bisa dijangkau browser dan sudah `npm run build` ulang. Di HTTPS gunakan `wss`. |
| HP pelanggan tidak bisa membuka QR meja | Halaman cetak QR dibuka lewat `localhost`. Buka ulang lewat IP LAN server (mis. `http://192.168.x.x:8081`) lalu cetak ulang QR. |
| "Printer … tidak dapat dihubungi" | Printer mati, beda jaringan, atau IP/port salah. Uji dari server: `nc -vz <ip> 9100`. |
| Tombol cetak thermal tidak muncul | Printer thermal belum diaktifkan di **Pengaturan**. |
| Tidak bisa daftar akun baru | Pendaftaran publik tertutup setelah ada pengguna. Buat akun lewat menu **Pengguna** atau set `POS_ALLOW_REGISTRATION=true`. |
| Backup harian tidak jalan | Pastikan service `scheduler` berjalan (`docker compose ps`) atau cron `schedule:run` terpasang. |
| Permission error di `storage/` | Pastikan folder `storage` dan `bootstrap/cache` bisa ditulis oleh user container (UID 1000). |
