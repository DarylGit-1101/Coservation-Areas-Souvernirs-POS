# Local Setup Guide (Windows — New PC)

This guide walks you through setting up **Conservation Areas Souvenirs POS** on a fresh Windows PC using the recommended **Laravel Herd + Docker Hybrid** workflow (native Windows speed for PHP/Node, lightweight Docker containers for PostgreSQL 17 and Redis).

---

## 1. Prerequisites

Install the following on the new PC:
1. **Git** — https://git-scm.com/download/win
2. **Docker Desktop** (with WSL 2 backend) — https://www.docker.com/products/docker-desktop/
3. **Laravel Herd for Windows** — https://herd.laravel.com/windows
   - Open Herd → **PHP** tab → ensure **PHP 8.4+** (8.3+ required by Laravel 13) is installed and active.
   - Herd also includes **Composer** and **Nginx**.
4. *(Optional)* **Node.js 22+ / 26 LTS** (or manage via Herd's Node tab) — needed once `frontend/` is added.
5. *(Optional)* **Beekeeper Studio** or **DBeaver** for inspecting PostgreSQL.

> **Important:** After installing Herd, **close and reopen** PowerShell (or restart VS Code) so Windows picks up Herd's `PATH`.

Verify PHP and required extensions in a new PowerShell window:
```powershell
php -v
php -m | Select-String -Pattern "pgsql|redis|intl|zip"
```
You should see `intl`, `pdo_pgsql`, `pgsql`, `redis`, and `zip`.

---

## 2. Clone the Repository

```powershell
git clone <your-repo-url> "C:\Project\Conservation Areas Souvenirs POS"
cd "C:\Project\Conservation Areas Souvenirs POS"
```

---

## 3. Configure Environment Files

### Root `.env` (for Docker Compose)
```powershell
Copy-Item .env.example .env
```

### Backend `backend/.env`
```powershell
Copy-Item backend\.env.example backend\.env
```

Open `backend/.env` and update these lines for Herd + Docker Hybrid:
```env
APP_URL=http://pos-api.test

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=pos_db
DB_USERNAME=pos_user
DB_PASSWORD=pos_secret

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=457520
REVERB_APP_KEY=local-pos-reverb-key
REVERB_APP_SECRET=local-pos-reverb-secret
REVERB_HOST="localhost"
REVERB_PORT=8080
REVERB_SCHEME=http
```

---

## 4. Start PostgreSQL 17 & Redis in Docker

Make sure **Docker Desktop** is running, then from the **repository root**:
```powershell
docker compose up -d postgres redis
docker compose ps
```
Wait until both `pos_postgres` (`5432`) and `pos_redis` (`6379`) show **`healthy`**.

---

## 5. Install Backend Dependencies & Link to Herd

From `backend/`:
```powershell
cd backend
composer install
php artisan key:generate
herd link pos-api
```
*(Optional: run `herd secure pos-api` if you want `https://pos-api.test` for testing PWA/HTTPS features.)*

---

## 6. Migrate, Seed & Verify Everything Works

Still inside `backend/`:
```powershell
php artisan optimize:clear
php artisan migrate --seed
php artisan test
```
All PHPUnit tests (including the shared `shared/pricing_cases.json` golden tests, database schema tests, and Filament admin tests) should pass.

---

## 7. Open the Back-Office (`/admin`)

Open **`http://pos-api.test/admin`** in your browser.

### Default Seeded Accounts (`DatabaseSeeder`)

| Role | Staff ID | Email (Optional) | Default Password | POS PIN | `/admin` Access |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Admin** | `ADM01` | `admin@conservation-pos.local` | `1269` | `1234` | Yes |
| **Supervisor** | `SUP01` | `supervisor@conservation-pos.local` | `1269` | `2345` | Yes |
| **Cashier** | `CSH01` | `cashier@conservation-pos.local` | `1269` | `0000` | No (`403`) |

### Database GUI Connection (Beekeeper Studio / DBeaver)
- **Type:** PostgreSQL
- **Host:** `127.0.0.1`
- **Port:** `5432`
- **Database:** `pos_db`
- **Username:** `pos_user`
- **Password:** `pos_secret`
- **SSL:** Disabled

---

## 8. Running Optional Background Workers (When Needed)

Under Herd, background workers are started manually in separate terminals from `backend/` when you need them:
```powershell
# Queue worker
php artisan queue:work redis

# Task scheduler
php artisan schedule:work

# Laravel Reverb WebSocket server (for Phone Scanner Mode)
php artisan reverb:start
```

---

## Alternative: Full Docker Mode (Without Herd)

If you prefer not to install Herd on another machine, you can run the entire backend inside Docker:
```powershell
docker compose up -d --build
docker compose exec -T app composer install
docker compose exec -T app php artisan key:generate
docker compose exec -T app php artisan migrate --seed
docker compose exec -T app php artisan test
```
- Back-office URL in Full Docker mode: **`http://localhost:8000/admin`**
- To include Reverb: `docker compose --profile reverb up -d`

*(Note: `docker-compose.yml` automatically overrides `DB_HOST=postgres` and `REDIS_HOST=redis` inside containers, so `backend/.env` works for both Herd and Docker.)*

---

## Troubleshooting

- **`php` is not recognized after installing Herd:**
  Close and reopen PowerShell. If it still fails, check that `C:\Users\<YourUser>\.config\herd\bin` is in your User `PATH` environment variable and that a PHP version is downloaded in Herd.
- **Docker error: `Conflict. The container name "/pos_redis" is already in use`:**
  Remove stale containers (this does **not** delete your database volumes) and restart:
  ```powershell
  docker rm -f pos_backend pos_queue pos_scheduler pos_reverb pos_nginx pos_postgres pos_redis
  docker compose up -d postgres redis
  ```
- **Redis extension missing in Herd PHP:**
  If `php -m` does not list `redis`, either enable it in Herd's PHP config or install `composer require predis/predis` and set `REDIS_CLIENT=predis` in `backend/.env`.
