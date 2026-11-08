# Instalasi RuangKasir POS

## Kebutuhan

- Node.js 20.9+ dan npm, atau Docker Compose v2
- PostgreSQL 15+ lokal atau database PostgreSQL terkelola

## Konfigurasi

Salin `.env.example` menjadi `.env`, lalu isi nilai berikut.

| Variabel | Kegunaan |
| --- | --- |
| `DATABASE_URL` | URI koneksi PostgreSQL; gunakan pooled connection URL untuk runtime serverless |
| `DB_POOL_MAX` | Batas koneksi per instance aplikasi; default `5` |
| `SESSION_SECRET` | Kunci sesi minimal 32 karakter acak |
| `BOOTSTRAP_ADMIN_EMAIL` | Email pendaftaran pertama yang mendapat peran admin |
| `BOOTSTRAP_ADMIN_TOKEN` | Kode bootstrap yang wajib diisi saat admin mendaftar |
| `APP_URL`, `APP_PORT` | URL publik dan port host untuk Docker |
| `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` | Kredensial database untuk service PostgreSQL di Docker Compose |

Buat secret dengan `openssl rand -base64 48`. Jangan gunakan password database, session, dan token bootstrap yang sama. Di hosting seperti Vercel, tambahkan `DATABASE_URL`, `SESSION_SECRET`, `BOOTSTRAP_ADMIN_EMAIL`, dan `BOOTSTRAP_ADMIN_TOKEN` di environment variables project.

## Mode pengembangan

```bash
cp .env.example .env
npm install
npm run dev
```

Pastikan PostgreSQL aktif, database dan role sudah dibuat, lalu isi `DATABASE_URL`, misalnya `postgresql://pos_user:password@localhost:5432/pos`. Tabel dan indeks dibuat secara idempoten saat request pertama. Buka `http://localhost:3000`, lalu daftar memakai email dan token bootstrap untuk membuat admin pertama.

## Docker Compose

```bash
cp .env.example .env
# Ganti POSTGRES_PASSWORD, SESSION_SECRET, dan BOOTSTRAP_ADMIN_TOKEN
docker compose up --build -d
docker compose logs -f app
```

Compose menjalankan aplikasi dan PostgreSQL 17. Data tersimpan dalam volume `postgres_data`; `docker compose down` tidak menghapus volume tersebut. Untuk reset database lokal, hapus volume secara manual setelah memastikan data memang boleh dibuang.

## PostgreSQL terkelola

Buat database di Neon atau penyedia PostgreSQL lain. Masukkan URI dari dashboard sebagai `DATABASE_URL`, lalu set environment variables aplikasi. Untuk Vercel/serverless, gunakan pooled connection string dari penyedia. Pastikan opsi TLS yang diberikan penyedia tetap ada pada URI. Deploy ulang setelah variabel disimpan.

## Migrasi data dari MariaDB lama

Aplikasi ini terhubung ke PostgreSQL dan tidak membaca atau menyalin data MariaDB secara otomatis. Sebelum beralih, buat backup, ekspor tabel dan baris yang dibutuhkan, lalu konversi tipe kolom MariaDB ke PostgreSQL (terutama `TINYINT` ke `BOOLEAN`, `ENUM` ke `VARCHAR` dengan constraint, `AUTO_INCREMENT` ke identity, dan foreign key). Impor dan verifikasi data di PostgreSQL sebelum mengubah `DATABASE_URL` production. Jangan jalankan uji migrasi pada satu-satunya salinan data.

Tabel yang digunakan: `users`, `categories`, `products`, `warehouses`, `stocks`, `suppliers`, `customers`, `purchases`, `purchase_items`, `sales`, `sale_items`, `sale_payments`, dan `stock_movements`. Password bcrypt dapat dipakai kembali bila hash dipertahankan persis. Pastikan seluruh ID dan relasi tetap konsisten.

## Membuat akun administrator

Atur `BOOTSTRAP_ADMIN_EMAIL` dan `BOOTSTRAP_ADMIN_TOKEN` sebelum pendaftaran. Pada formulir **Daftar**, gunakan email yang sama dan masukkan kode tersebut. Pengguna tanpa token bootstrap yang cocok akan mendapat peran kasir. Administrator dapat mengatur peran dari menu **Pengguna**.
