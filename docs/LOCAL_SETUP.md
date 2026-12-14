# Local Setup Guide (Windows)

Recommended workflow: **Laravel Herd + Docker Hybrid** (native PHP/Node speed + Docker for PostgreSQL 17 and Redis).

## 1. Prerequisites

- **Git**, **Docker Desktop** (WSL 2), **Laravel Herd for Windows** (PHP 8.4+; 8.3+ required by Laravel 13), **Node.js 22+ / 26 LTS**.
- Reopen PowerShell after installing Herd and verify: `php -v` and `php -m | Select-String "pgsql|redis|intl|zip"`.

## 2. Environment Files

```powershell
Copy-Item .env.example .env
Copy-Item backend\.env.example backend\.env
```

Set these values in `backend/.env`:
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

## 3. Start Database & Backend

```powershell
# Repo root: start PostgreSQL 17 & Redis
docker compose up -d postgres redis

# Backend: install, link to Herd, migrate, seed, test
cd backend
composer install
php artisan key:generate
herd link pos-api
php artisan migrate --seed
php artisan test
```

- Admin panel: `http://pos-api.test/admin`
- Optional workers (run from `backend/` as needed): `php artisan queue:work redis`, `php artisan schedule:work`, `php artisan reverb:start`.

## 4. Frontend

```powershell
cd frontend
npm install
npm run dev
```

## 5. Seeded Accounts & DB GUI

*(Default password: `1269`. `/admin` accepts Staff ID or Email.)*

| Role | Staff ID | Email (Optional) | POS PIN | `/admin` |
| :--- | :--- | :--- | :--- | :--- |
| Admin | `ADM01` | `admin@conservation-pos.local` | `1234` | Yes |
| Supervisor | `SUP01` | `supervisor@conservation-pos.local` | `2345` | Yes |
| Cashier | `CSH01` | `cashier@conservation-pos.local` | `0000` | No (`403`) |

**PostgreSQL GUI (Beekeeper / DBeaver):** `127.0.0.1:5432`, DB `pos_db`, user `pos_user`, password `pos_secret`, SSL disabled.

## Full Docker Alternative (Without Herd)

```powershell
docker compose up -d --build
docker compose exec -T app composer install
docker compose exec -T app php artisan key:generate
docker compose exec -T app php artisan migrate --seed
docker compose exec -T app php artisan test
```
- Admin URL: `http://localhost:8000/admin`. Include Reverb with `docker compose --profile reverb up -d`.

## Troubleshooting

- **`php` not found:** Reopen PowerShell; verify `C:\Users\<User>\.config\herd\bin` is in `PATH`.
- **Container name conflict:** `docker rm -f pos_backend pos_queue pos_scheduler pos_reverb pos_nginx pos_postgres pos_redis` (keeps volumes), then `docker compose up -d postgres redis`.
- **Missing `redis` PHP extension:** Enable in Herd PHP config or install `predis/predis` and set `REDIS_CLIENT=predis`.
