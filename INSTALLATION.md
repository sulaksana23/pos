# Instalasi RuangKasir POS

## Kebutuhan

- Node.js 20.9+
- MariaDB 10.6+ atau MySQL 8+
- Node/npm atau Docker Compose v2

## Variabel lingkungan

Salin `.env.example` menjadi `.env`, lalu atur:

| Variabel | Kegunaan |
| --- | --- |
| `DB_HOST`, `DB_PORT` | Host dan port MariaDB |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database aplikasi |
| `SESSION_SECRET` | Kunci tanda tangan sesi, minimal 32 karakter acak |
| `BOOTSTRAP_ADMIN_EMAIL` | Email yang diberi hak admin saat registrasi |
| `BOOTSTRAP_ADMIN_TOKEN` | Kode rahasia yang harus dimasukkan saat registrasi admin |
| `APP_URL`, `PORT` | URL publik dan port aplikasi |

Buat secret lokal dengan `openssl rand -base64 48`. Gunakan nilai berbeda untuk database root, akun DB, session, dan kode admin.

## Mode pengembangan

```bash
cp .env.example .env
npm install
npm run dev
```

Pastikan MariaDB sudah aktif dan database `DB_DATABASE` tersedia. Aplikasi membuat tabel POS yang belum ada saat request pertama dan melakukan perubahan skema tambahan secara idempoten.

## Docker Compose

```bash
cp .env.example .env
docker compose up --build -d
docker compose logs -f app
```

Compose menjalankan Next.js dan MariaDB. Data disimpan pada volume `mariadb_data`; restart container tidak menghapus data.

## Menggunakan data POS Laravel yang sudah ada

1. Buat backup database sebelum perubahan aplikasi.
2. Arahkan koneksi MariaDB Next.js ke database yang sama. Jangan membuat database baru jika ingin memakai data lama.
3. Pertahankan nilai host, nama database, user, dan password yang sama dengan deployment lama.
4. Saat request pertama, aplikasi menambah `users.role`, memperluas status sales agar mendukung piutang, dan membuat tabel `sale_payments`.
5. Password bcrypt yang telah tersimpan tetap dapat dipakai untuk login. Atur akun administrator dengan membuat akun baru memakai email bootstrap, atau ubah peran akun melalui database sekali sebelum admin pertama tersedia.

Perubahan tersebut bersifat tambahan dan tidak menjatuhkan tabel atau menghapus baris transaksi. Tetap lakukan backup sebelum mengarahkan aplikasi ke database operasional.

## Membuat akun administrator

Sebelum mendaftar, tetapkan `BOOTSTRAP_ADMIN_EMAIL` dan `BOOTSTRAP_ADMIN_TOKEN`. Pada formulir Daftar, gunakan email yang sama dan isi kode bootstrap. Pengguna lain yang mendaftar tanpa kode valid akan mendapat peran kasir. Administrator dapat mengubah peran dari menu **Pengguna**.
