# Instalasi & Setup — POS & Warehouse

Panduan lengkap agar developer lain bisa meng-clone dan menjalankan project ini dengan cepat.

---

## Prasyarat

| Requirement | Versi Minimal | Keterangan |
|---|---|---|
| Docker Engine | 20.10+ | https://docs.docker.com/engine/install/ |
| Docker Compose | v2 (plugin) | https://docs.docker.com/compose/install/linux/ |
| Git | 2.30+ | untuk clone |
| OS | Linux (Ubuntu 24.04) / macOS / WSL2 | Windows native tidak didukung |

> Tanpa Docker, project ini tidak bisa jalan — tidak ada konfigurasi development lokal non-Docker.

---

## Langkah 1: Clone

```bash
git clone https://github.com/sulaksana23/pos.git
cd pos
```

Repository ini menggunakan **HTTPS**. Jika diminta kredensial, gunakan **GitHub Personal Access Token (PAT)**, bukan password biasa.

**Membuat PAT (5 menit):**
1. Buka https://github.com/settings/tokens/new
2. Beri nama deskriptif (mis. `pos-workstation`)
3. centang scope `repo`
4. klik **Generate token** → salin token (format `ghp_xxxxxxxxx...`)
5. Simpan di tempat aman (password manager), jangan commit ke repo.

Clone dengan PAT:
```bash
git clone https://<TOKEN>@github.com/sulaksana23/pos.git
```
atau setelah di-clone, pakai credential store:
```bash
git config --global credential.helper store
# berikutnya git akan prompt sekali, lalu simpan ke ~/.git-credentials
git pull origin main
```

---

## Langkah 2: Deploy Otomatis (satu command)

Di server / mesin developmu:

```bash
./deploy.sh
```

Script ini:
1. Memastikan Docker + Compose plugin terpasang (install otomatis jika belum ada).
2. Menambahkan user ke group `docker` bila perlu.
3. **Wizard kredensial** — hanya jika `.env` belum ada (first deploy).
4. Menjalankan `docker compose up -d`.

Wizard menanyakan:
- Nama database (`filament_app`)
- User database (`root` atau user lain)
- Password database — jika kosong, digenerate random 32 karakter.
- Port yang mau dipakai (default: app `80`, node `5173`, mariadb `3306`).
- `COMPOSE_PROFILES` — default `mariadb,node` (sesuai stack project ini).

Profil tambahan (`redis`, `postgres`, `python`) opsional. Contoh profil lain:
```bash
./docker.sh up  # langsung jalan tanpa wizard lagi jika .env sudah ada
```

### Debug deploy.sh

```bash
bash -x ./deploy.sh 2>&1 | less
```

---

## Langkah 3: Verifikasi Berjalan

```bash
./docker.sh up            # start
./docker.sh logs -f app   # tail log
./docker.sh logs -f mariadb
```

Buka browser:

| Service | URL |
|---|---|
| Landing page | http://localhost |
| Admin panel | http://localhost/admin |
| Vite dev | http://localhost:5173 |
| MariaDB (host) | localhost:3306 |

Cek migrasi & seeder:
```bash
./docker.sh artisan migrate:status
./docker.sh artisan db:seed --force
```

Cek test:
```bash
./docker.sh artisan test
```

---

## Langkah 4: Login Pertama

Kredensial dari seeder (`DatabaseSeeder`):

| Email | Password |
|---|---|
| admin@example.com | password |
| test@example.com | password |

Login di http://localhost/admin.

> ⚠️ **Wajib ganti password** setelah login pertama di produksi.

---

## Konfigurasi Awal (opsional)

Edit `.env` (jika `.env.example` sudah ada, atau setelah deploy):

| Variabel | Default | Keterangan |
|---|---|---|
| `APP_NAME` | Laravel | Nama aplikasi, tampil di title & login |
| `APP_ENV` | local | local / production |
| `APP_DEBUG` | true | false saat produksi |
| `DB_CONNECTION` | mysql | mysql / pgsql |
| `DB_HOST` | mariadb / postgres | host service docker |
| `DB_PORT` | 3306 / 5432 | port |
| `DB_DATABASE` | filament_app | nama DB |
| `DB_USERNAME` | laravel / postgres | user DB |
| `DB_PASSWORD` | (random) | password DB |
| `COMPOSE_PROFILES` | mariadb,node | service yang aktif |

Reset password DB:
```bash
# generate random
openssl rand -base64 32
# lalu edit .env, jalankan ulang
./docker.sh restart mariadb
./docker.sh artisan migrate:fresh --seed
```

---

## Command Penting (selanjutnya)

```bash
./docker.sh shell          # masuk container app
./docker.sh artisan <cmd>  # php artisan
./docker.sh composer <cmd> # composer
./docker.sh npm <cmd>      # npm di container node
./docker.sh fresh          # composer install + migrate:fresh --seed + npm install
./docker.sh down           # stop & remove containers
./docker.sh logs [svc]     # tail logs
```

Development asset:
```bash
./docker.sh npm run dev   # hot-reload di :5173
./docker.sh npm run build # production build ke public/build/
```

---

## Troubleshooting

### "DB_PASSWORD kosong atau masih default"
```bash
# Edit .env, isi DB_PASSWORD sungguhan, lalu restart
./docker.sh restart mariadb app
```

### Container tidak healthy
```bash
./docker.sh logs mariadb | tail -50
# Biasanya password salah atau network clash. Fix di .env, lalu:
./docker.sh down
./docker.sh up
```

### Port sudah dipakai
```bash
# Cek yang pakai port
sudo lsof -i :80
sudo lsof -i :3306
# atau ubah di .env: APP_PORT=8080, MARIADB_PORT=3307
./docker.sh restart nginx mariadb
```

### View cache kotor
```bash
./docker.sh artisan view:clear
./docker.sh artisan cache:clear
./docker.sh artisan config:clear
./docker.sh artisan route:clear
```

### Permission storage
```bash
./docker.sh permissions
```

### Asset tidak berubah setelah edit
```bash
./docker.sh npm run build
```

---

## Struktur Branch

```
main   → staging / production (stable)
dev    → development (boleh unstable)
feat/* → fitur baru
hotfix/* → perbaikan kritis
```

Workflow:
1. Pull `main` lokal.
2. Buat branch baru `feat/nama-fitur` atau `fix/issue-id`.
3. Push & buat Pull Request ke `main`.
4. Review → merge → `./docker.sh restart` di server.

---

## Lisensi & Hak Cipta

Project ini dibuat untuk penggunaan internal / pembelajaran. Silakan modifikasi sesuai kebutuhan.

---

## Contact

Masalah clone / akses repo? Hubungi maintainer repo. Pastikan kamu sudah:
- Punya akun GitHub.
- PAT dengan scope `repo` (atau SSH key terdaftar).
- Ditambahkan sebagai collaborator di repository ini.
