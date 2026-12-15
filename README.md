# laravel-app

Laravel + Docker (nginx + PHP-FPM 8.4 + PostgreSQL 17). Tidak butuh PHP/composer
di host — semua jalan di container.

## Services

| Service | Image               | Host port | Keterangan                    |
|---------|---------------------|-----------|-------------------------------|
| nginx   | nginx:1.27-alpine   | 8081      | Web server, root di `public/` |
| app     | php:8.4-fpm-alpine  | -         | PHP-FPM, port 9000 internal   |
| db      | postgres:17-alpine  | 5433      | DB `laravel`, user `laravel`  |

> Port 8080 dan 5432 sengaja dihindari karena sudah dipakai stack lain di box ini.

## Menjalankan

```bash
docker compose up -d --build        # start semua service
docker compose exec -T app php artisan migrate --force   # migrasi ke Postgres
```

Buka http://localhost:8081 — halaman welcome Laravel harus tampil.
Health check `/up` juga tersedia: http://localhost:8081/up.

## Perintah artisan/composer di dalam container

```bash
docker compose exec -T app php artisan <command>
docker compose exec -T app composer <command>   # HOME=/tmp sudah diset
docker compose exec -T app php artisan test
```

## Koneksi database dari host

Postgres terekspos di `localhost:5433` (bukan 5432):

```
psql -h localhost -p 5433 -U laravel -d laravel   # password: secret
```

Konfigurasi aplikasi sudah diset di `.env`:

```
DB_CONNECTION=pgsql
DB_HOST=db          # service name di dalam jaringan compose
DB_PORT=5432
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret
```

## Struktur Docker

- `Dockerfile` — image PHP-FPM 8.4 alpine + ekstensi (pdo_pgsql, intl, zip, bcmath, ...)
- `docker-compose.yml` — definisi 3 service + volume `pgdata`
- `docker/nginx/default.conf` — vhost nginx (fastcgi_pass app:9000)
