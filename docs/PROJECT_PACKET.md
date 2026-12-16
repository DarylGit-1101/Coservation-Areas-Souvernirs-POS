# Conservation Areas Souvenirs POS — Project Packet

A complete, self-contained architectural and implementation blueprint for recreating or bootstrapping the **Conservation Areas Souvenirs POS** system—an offline-first retail Point of Sale with a Laravel 13 API, Filament v5 back-office, Laravel Reverb realtime scanner bridge, and Vue 3 PWA frontend.

---

## 1. Overview & Non-Negotiable Rules

### What This System Is
An offline-first souvenir shop POS designed for conservation areas (unreliable internet, occasional power outages, counter registers + mobile floor phones):
- **Counter Register (`REG*`):** Fast barcode/search checkout, variants, discounts, conservation round-up donations, parked carts, split tenders, blind cash shifts, and offline outbox sync.
- **Mobile Companion (`MOB*`):** 1-tap toggle between **Scanner Mode** (phone camera beams barcodes to a paired counter register over WebSockets) and **Standalone POS Mode** (100% offline checkout).
- **Back-Office (`/admin`):** Filament v5 panel for catalog, append-only stock ledger, sales/shift auditing, devices, staff/PINs, shop settings, and immutable audit logs.

### Hard Engineering Constraints
1. **Zero-Drift Money Math (No Floats):**
   - Store, transmit, and calculate all money in **integer minor units** (cents/sen, e.g. `1350` = `RM 13.50`): `BIGINT` in PostgreSQL, `int` in PHP, safe integer `number` in JS/TS.
   - Store percentages/tax rates in **integer basis points (`bps`)** (`6% = 600`, `100% = 10000`).
   - Divide by `100` **only** at the display/receipt formatting layer.
   - Any pricing/discount/tax change MUST update both Laravel and Vue and pass `shared/pricing_cases.json`.
2. **Offline-First & Sync Integrity:**
   - **Never use `localStorage`** for POS catalog, shifts, or queues—use **IndexedDB via Dexie.js** with `navigator.storage.persist()`.
   - **Always use client-generated UUIDs** for offline-created shifts, sales, sale items, and payments.
   - **All sync endpoints are idempotent** (retrying the same payload never duplicates sales or double-deducts stock).
   - **Never mutate a synced offline receipt's total.** Persist the exact snapshot charged to the customer; if server recalculation differs, set `sync_discrepancy = true`, record `server_calculated_total_cents`, and log to `audit_logs`.
   - **Append-only inventory deltas:** Record `-qty` / `+qty` rows in `stock_movements`; never overwrite absolute stock from offline devices.
3. **Security & Auditability:**
   - Sensitive actions (manual discounts, custom items, cart clears, voids, refunds, price overrides, "No Sale" drawer opens) require RBAC / Supervisor PIN override and write to immutable `audit_logs`.
   - Never commit `.env` secrets or production dumps.
4. **UI & Stack Lock:**
   - Plain Vue 3 SPA (no Nuxt SSR).
   - Plain commercial POS UI with Tailwind CSS v4 + **Material Symbols Outlined** (cached offline via Workbox `CacheFirst`); no emojis in UI.

---

## 2. Tech Stack & Infrastructure

### Locked Versions

| Layer | Technology | Version | Purpose |
| :--- | :--- | :--- | :--- |
| **Runtime** | PHP | `8.4` (`>= 8.3`) | Backend runtime (`php:8.4-fpm-alpine` in Docker) |
| **Backend** | Laravel | `13.44.x` (`^13.17`) | REST API, queue, scheduler |
| **Auth** | Laravel Sanctum | `4.5.x` (`^4.0`) | Bearer token API auth & Reverb private channel auth |
| **Realtime** | Pusher Channels *(or Laravel Reverb)* | Free tier / `1.14.x` | WebSockets for phone-to-register barcode scanning |
| **Admin** | Filament | `5.12.x` (`^5.0`) | Back-office panel at `/admin` (Livewire v4) |
| **Database** | Neon PostgreSQL | `17` | Cloud PostgreSQL (`TIMESTAMPTZ`, `BIGINT`, `UUID`) + built-in web table viewer |
| **File Storage** | Cloudflare R2 | S3-compatible | Product thumbnails & receipt logos (`league/flysystem-aws-s3-v3`, 10 GB free, \$0 egress) |
| **Cache/Queue** | Database driver *(or Redis)* | Built-in | Uses Laravel's `cache` / `jobs` tables (zero Redis/Docker needed); Redis optional |
| **Frontend** | Vue + Vite | Vue `3.5.x` / Vite `8.4.x` | SPA (Node `22+` / `26 LTS`) |
| **State & Routing** | Pinia + Vue Router | Pinia `4.1.x` | Reactive POS, shift, catalog, auth, and sync stores |
| **Styling** | Tailwind CSS | `4.3.x` (`@tailwindcss/vite`) | Zero-config utility styling |
| **Offline / PWA** | Dexie.js + `vite-plugin-pwa` | Dexie `4.4.x` / PWA `2.0.x` | IndexedDB storage + Workbox v7 offline precaching |
| **Realtime Client** | Laravel Echo + Pusher JS | `2.6.x` / `8.6.x` | Subscribes to `pos.register.{deviceId}` |
| **QR / Barcode** | `html5-qrcode` + `qrcode` | `2.3.x` / `1.5.x` | Mobile camera scanning & paperless receipt QR |
| **Mobile (Optional)** | Capacitor | `v8.x` | Native Bluetooth printing / camera / storage persistence |

### Recommended Zero-Docker Cloud Deployment (\$0/mo Starter Stack)
- **Vue 3 Frontend (`frontend/`):** **Vercel** (or **Cloudflare Workers / Pages**) — auto-deploys on `git push` (`npm run build` → `dist/`).
- **Laravel Backend + Filament `/admin` (`backend/`):** **Render** (Free Web Service via `docker/php/Dockerfile`) — auto-deploys on `git push` *(upgrade to Render Starter / Railway / Laravel Cloud ~\$5–7/mo for zero 15-min idle sleep)*.
- **Database:** **Neon** (PostgreSQL 17, 500 MB free, built-in web table browser, auto-wakes in ~0.5s).
- **File Storage:** **Cloudflare R2** (10 GB free, \$0 egress; set `FILESYSTEM_DISK=s3` + public bucket URL for `products.image_path`).
- **Realtime Scanner:** **Pusher Channels** free tier (200k msgs/day; set `BROADCAST_CONNECTION=pusher` — works with existing `laravel-echo` + `pusher-js` with zero code changes).

*(Optional local Docker Compose setup is still available in `docker-compose.yml` with `postgres:17-alpine`, `redis:alpine`, `app`, `nginx`, `queue`, `scheduler`, and `reverb`.)*

---

## 3. Repository & Folder Structure

```text
├── AGENTS.md                        # Mandatory AI/dev rules & guardrails
├── docker-compose.yml               # PostgreSQL, Redis, PHP-FPM, Nginx, Queue, Scheduler, Reverb
├── docker/
│   ├── nginx/default.conf           # Nginx -> PHP-FPM site config
│   └── php/                         # Dockerfile, php.ini, opcache.ini, www.conf
├── docs/                            # Specs, API ref, setup guide, this packet
├── shared/
│   └── pricing_cases.json           # Cross-stack golden test suite (Laravel + Vue parity)
├── backend/                         # Laravel 13 API + Reverb + Filament v5
│   ├── app/
│   │   ├── Enums/                   # 8 backed string enums
│   │   ├── Events/                  # BarcodeScanned (ShouldBroadcastNow)
│   │   ├── Filament/                # Custom Login + 9 Resources (Forms/Tables/Pages)
│   │   ├── Http/Controllers/Api/    # Auth, Device, Bootstrap, ShiftSync, SaleSync, Scanner
│   │   ├── Models/                  # 12 Eloquent models
│   │   ├── Providers/Filament/      # AdminPanelProvider
│   │   ├── Services/                # PricingCalculator
│   │   └── Support/                 # Money (float-free integer formatting/parsing)
│   ├── database/migrations/         # Core + 14 POS schema & hardening migrations
│   ├── database/seeders/            # DatabaseSeeder (shop settings, staff, devices, sample catalog)
│   ├── routes/                      # api.php, channels.php, web.php, console.php
│   └── tests/                       # Feature (API, Schema, Filament) + Unit (Money, Pricing)
└── frontend/                        # Vue 3 + TypeScript + Vite + Pinia + Dexie PWA
    └── src/
        ├── assets/main.css          # Tailwind v4 theme tokens & print styles
        ├── pos/                     # authStore, cartStore, catalogStore, money, pricingCalculator, types + components/
        ├── router/index.ts          # Routes + hydration/auth/shift guards
        ├── scanner/                 # reverbClient.ts, useHardwareScanner.ts
        ├── shifts/                  # shiftStore.ts + CashDenominationCounter.vue
        ├── sync/                    # db.ts (Dexie), apiClient.ts, syncEngine.ts, syncStore.ts, SyncStatusPill.vue
        ├── ui/                      # AppIcon, AppToastHost, AuthCardShell, BaseAlert, BaseModal, useToast
        └── views/                   # TerminalSetupView, LoginView, ShiftOpenView, PosRegisterView, ShiftCloseView
```

---

## 4. Database Schema, Enums & Constraints

### Domain Enums (`backend/app/Enums/` & `frontend/src/pos/types.ts`)

| Enum | Cases |
| :--- | :--- |
| `UserRole` | `cashier`, `supervisor`, `admin` |
| `DeviceType` | `register`, `mobile` |
| `ShiftStatus` | `open`, `closed` |
| `SaleStatus` | `completed`, `voided`, `partially_refunded`, `refunded` |
| `PaymentMethod` | `cash`, `card`, `qr_ewallet` |
| `DiscountType` | `fixed`, `percent` |
| `TaxMode` | `inclusive`, `exclusive`, `none` |
| `StockMovementReason` | `sale`, `void`, `refund_restock`, `restock`, `adjustment`, `stocktake`, `damaged`, `lost` |

### Tables (PostgreSQL 17)

| Table | PK | Key Columns & Notes |
| :--- | :--- | :--- |
| `users` | `BIGSERIAL` | `staff_id` (unique), `name`, `email` (nullable, unique), `password`, `role` (`UserRole`), `pin_hash`, `is_active`. |
| `shop_settings` | `BIGSERIAL` | Single-row config: `shop_name`, `currency_code` (`MYR`), `tax_mode` (`inclusive`), `default_tax_rate_bps` (`0`), `receipt_header`, `receipt_footer`. |
| `categories` | `BIGSERIAL` | `name`, `slug`, `color` (hex), `sort_order`, `is_active`, `deleted_at`. |
| `products` | `BIGSERIAL` | `category_id` (FK), `name`, `description`, `image_path`, `tax_rate_bps` (nullable override), `track_inventory`, `is_favorite`, `is_active`, `deleted_at`. |
| `product_variants` | `BIGSERIAL` | `product_id` (FK), `name` (simple items use `"Default"`), `sku`, `barcode`, `price_cents` (`BIGINT`), `cost_cents` (`BIGINT`), `low_stock_threshold`, `is_active`, `deleted_at`. |
| `stock_movements` | `UUID` | **Append-only** (no `updated_at`): `product_variant_id`, `quantity_delta` (non-zero `INT`), `reason`, `reference_type`, `reference_id`, `actor_user_id`, `notes`, `occurred_at`. Stock on hand = `SUM(quantity_delta)`. |
| `devices` | `UUID` | `code` (unique, e.g. `REG1`, `MOB1`), `name`, `type` (`DeviceType`), `paired_device_id` (self-FK), `is_active`, `last_seen_at`, `last_synced_at`. |
| `shifts` | `UUID` | `device_id`, `opened_by_user_id`, `closed_by_user_id`, `status`, `opening_float_cents`, `expected_cash_cents`, `counted_cash_cents`, `variance_cents`, `opened_at`, `closed_at`, `notes`. |
| `sales` | `UUID` | Immutable receipt snapshot: `receipt_number` (unique), `device_id`, `shift_id`, `cashier_id`, `status`, `currency_code`, `tax_mode`, `subtotal_cents`, `discount_total_cents`, `cart_discount_type`, `cart_discount_value`, `tax_total_cents`, `donation_cents`, `grand_total_cents`, `paid_total_cents`, `change_cents`, `sync_discrepancy` (`BOOL`), `server_calculated_total_cents`, `sold_at`, `synced_at`, `notes`. |
| `sale_items` | `UUID` | Immutable line snapshot: `sale_id`, `product_variant_id` (nullable for custom items), `is_custom_item`, `product_name_snapshot`, `variant_name_snapshot`, `sku_snapshot`, `quantity`, `unit_price_cents`, `unit_cost_cents`, `discount_type`, `discount_value`, `discount_cents`, `tax_rate_bps`, `tax_cents`, `line_total_cents`. |
| `payments` | `UUID` | Split/mixed tenders: `sale_id`, `method` (`PaymentMethod`), `amount_cents`, `tendered_cents`, `reference`, `paid_at`. |
| `audit_logs` | `UUID` | **Append-only** (no `updated_at`): `event_type`, `actor_user_id`, `approver_user_id`, `device_id`, `subject_type`, `subject_id`, `payload` (`JSONB`), `occurred_at`. |

### Database Hardening & Immutability (`2026_12_10_000001`)
- **Immutability:** `stock_movements` and `audit_logs` block `UPDATE` and `DELETE` at **both** the Eloquent model level and PostgreSQL trigger level.
- **Partial Unique Indexes:**
  - `categories(slug) WHERE deleted_at IS NULL`
  - `product_variants(sku) WHERE deleted_at IS NULL`
  - `product_variants(barcode) WHERE deleted_at IS NULL`
  - `shifts(device_id) WHERE status = 'open'` (guarantees at most 1 open shift per device).
- **CHECK Constraints:** Non-negative money/rates/counts, positive quantities/payments, `quantity_delta <> 0`, and `paired_device_id <> id`.
- **Foreign Keys:** `restrictOnDelete` on financial and inventory relations; `TIMESTAMPTZ` everywhere.

---

## 5. Money Math & Pricing Engine Spec

Both `backend/app/Services/PricingCalculator.php` and `frontend/src/pos/pricingCalculator.ts` implement the **exact same algorithm**:

### Integer Half-Up Division
Never rely on `Math.round()` vs PHP `round()` tie-breaking. Use exact integer arithmetic:
```php
// PHP
public static function roundHalfUpDiv(int $numerator, int $denominator): int {
    return intdiv(2 * $numerator + $denominator, 2 * $denominator);
}
```
```ts
// TypeScript (safe integers)
export function roundHalfUpDiv(numerator: number, denominator: number): number {
  return Math.floor((2 * numerator + denominator) / (2 * denominator))
}
```

### Exact Calculation Order
1. **Line subtotal:** `unit_price_cents * quantity`
2. **Line discount:**
   - `fixed`: `min(discount_value, line_subtotal)`
   - `percent` (in `bps`, `10000` = 100%): `roundHalfUpDiv(line_subtotal * discount_value, 10000)`
   - `net_before_cart = line_subtotal - line_discount`
3. **Cart discount:** Computed on `sum(net_before_cart)` using the same `fixed`/`percent` rule, then **allocated proportionally** across positive-net lines with any rounding remainder applied to the last eligible line.
4. **Line tax (`taxable_cents = line_subtotal - total_line_discount`):**
   - `tax_mode = 'none'` or `tax_rate_bps = 0`: `tax_cents = 0`
   - `tax_mode = 'inclusive'`: `roundHalfUpDiv(taxable_cents * tax_rate_bps, 10000 + tax_rate_bps)` (already inside `line_total_cents = taxable_cents`)
   - `tax_mode = 'exclusive'`: `roundHalfUpDiv(taxable_cents * tax_rate_bps, 10000)` (`line_total_cents = taxable_cents + tax_cents`)
5. **Grand total:** `sum(line_total_cents) + donation_cents`
6. **Payments & Change:** `paid_total_cents = sum(payment.amount_cents)`; cash change computed from `tendered_cents - amount_cents` on cash tenders.

### Golden Parity Suite (`shared/pricing_cases.json`)
Covers tax-inclusive (`0%`, `6%`), tax-exclusive, repeating decimals (`3 × 333` with `15%` discount + `6%` tax), `.5`-cent tie-breaking, proportional cart discount remainder allocation, 100% discounts, donations, and split tenders. Verified by both `PricingCalculatorTest` (PHPUnit) and `pricingAndMoney.spec.ts` (Vitest).

---

## 6. Backend API & Realtime Contract

- **Base URL:** `http://pos-api.test/api` (Herd) or `http://localhost:8000/api` (Docker)
- **Auth:** `Authorization: Bearer <sanctum-token>` on all routes except `POST /api/auth/login`.

### REST Endpoints (`backend/routes/api.php`)

| Method & Route | Auth / Role | Purpose & Key Contract |
| :--- | :--- | :--- |
| `POST /api/auth/login` | Public | `{ staff_id, password, device_code? }` → `{ token, user, device }`. Rejects inactive user (`401`) or unknown/inactive device (`422`). |
| `GET /api/user` | Sanctum | Returns authenticated user profile. |
| `POST /api/auth/logout` | Sanctum | Revokes current Sanctum token. |
| `POST /api/auth/pin-switch` | Sanctum | `{ pin, device_code }` → revokes old token, issues new token for PIN owner, updates `device.last_seen_at`, logs `pin_switch`. |
| `POST /api/auth/verify-pin` | Sanctum | `{ pin, action, device_code }` → verifies active **Supervisor/Admin** PIN without switching cashier. Logs `pin_override_verified` (`200`) or `pin_override_failed` (`401`/`403`). |
| `GET /api/devices` | Admin | Lists all devices with active shift status. |
| `POST /api/devices` | Admin | Registers a new device (`code`, `name`, `type`). |
| `GET /api/devices/{device}/active-shift` | Sanctum | Returns device details and its current open shift (if any). |
| `GET /api/pos/bootstrap` | Sanctum | Full or incremental (`?updated_since=<ISO8601>`) catalog sync: `server_time`, `shop_settings`, active `categories`, `products` + `variants` (with computed `stock_on_hand`), active `devices`, and `deleted` IDs. |
| `POST /api/sync/shifts` | Sanctum | Idempotent batch `{ shifts: [...] }`. New → `created`; Open→Closed computes `expected_cash_cents` (`opening_float + cash sales`) & `variance_cents` → `updated`; duplicate/already-closed → `duplicate` (never overwrites closed counts). |
| `POST /api/sync/sales` | Sanctum | Idempotent batch `{ sales: [...] }` (max 100), transactional per sale. Existing UUID → `duplicate`. Never mutates `grand_total_cents`; flags `sync_discrepancy` + `audit_logs` on mismatch. Inserts `-qty` `stock_movements` (`reason = 'sale'`) for tracked variants. `grand_total_cents = 0` allows `payments: []`. |
| `POST /api/scanner/scan` | Sanctum | `{ barcode, scanner_device_id, quantity?, target_device_id? }`. Validates active scanner & target register, looks up `ProductVariant` by `barcode`/`sku`, broadcasts `barcode.scanned`. |

### Realtime Channel (`backend/routes/channels.php` & `BarcodeScanned.php`)
- **Channel:** Private `pos.register.{deviceId}` (authorized for any active authenticated user on an active target device).
- **Event:** `barcode.scanned` (`ShouldBroadcastNow` — bypasses queue for instant scan-to-cart latency).

---

## 7. Filament v5 Back-Office (`/admin`)

- **Access Control:** `User::canAccessPanel()` allows active `admin` and `supervisor` (`cashier` receives `403`).
- **Custom Login (`app/Filament/Auth/Login.php`):** Accepts either **Staff ID** (`ADM01`) or **Email**.
- **Money Helper (`app/Support/Money.php`):** Formats/parses cents via integer division/modulo and regex—zero floats in forms/tables.

| Navigation Group | Resources | Capabilities & Role Scope |
| :--- | :--- | :--- |
| **Catalog** | `CategoryResource`, `ProductResource` | CRUD + soft-delete, inline variant repeater (SKU, barcode, price/cost cents, low-stock threshold), favorites, live stock badge. *(Admin CRUD; Supervisor read-only)* |
| **Inventory** | `StockMovementResource` | Append-only ledger for restocks, adjustments, stocktakes, damaged, lost. *(Admin & Supervisor)* |
| **Sales & Shifts** | `SaleResource`, `ShiftResource` | Read-only receipts, `sync_discrepancy` badges, shift expected vs. counted cash variance. *(Admin & Supervisor)* |
| **Administration** | `DeviceResource`, `UserResource`, `ShopSettingResource`, `AuditLogResource` | Terminal registration & scanner pairing, staff accounts/roles/PINs, shop config, immutable read-only audit log. *(Admin only)* |

---

## 8. Frontend Architecture (Vue 3 SPA + Offline-First)

### Routes & Navigation Guards (`frontend/src/router/index.ts`)
On first navigation, the router hydrates `authStore`, attaches network listeners on `syncStore`, loads catalog + outbox from IndexedDB, and syncs active shift/outbox if online.

| Path | Name | Guard Requirements | Purpose |
| :--- | :--- | :--- | :--- |
| `/setup` | `setup` | Redirected here if no device bound | Admin one-time terminal provisioning (`REG1` / `MOB1`) |
| `/login` | `login` | Public (redirects if authenticated) | Staff ID + password login against bound device |
| `/shift/open` | `shift-open` | `requiresAuth` | Open shift with opening cash float |
| `/` | `pos` | `requiresAuth`, `requiresOpenShift` | Main POS Register & Scanner dual-mode workspace |
| `/shift/close` | `shift-close` | `requiresAuth`, `requiresOpenShift` | Blind EOD cash denomination count + unsynced warning |

### IndexedDB Schema (`frontend/src/sync/db.ts` — Dexie.js)
Database name: `conservation_souvenirs_pos`

```ts
this.version(1).stores({
  meta: 'key',                                                  // auth session, bound device, last_sync_at
  shop_settings: 'id',                                          // shop name, currency, tax_mode, receipt text
  categories: 'id, slug, sort_order',                           // cached POS categories
  products: 'id, category_id, is_favorite',                     // cached products
  variants: 'id, product_id, sku, barcode',                     // cached variants + local stock_on_hand
  devices: 'id, code, paired_device_id',                        // active registers & mobile scanners
  shifts: 'id, device_id, status, opened_at',                   // local/synced shifts (UUID PK)
  sales: 'id, receipt_number, device_id, shift_id, sold_at',    // local/synced sales with items & payments
  parked_carts: 'id, created_at',                               // suspended/held carts
  outbox: '++seq, &id, type, entity_id, status, created_at',    // FIFO sync queue: shift_open | sale_create | shift_close
})
```

### Pinia Stores & Core Modules
- **`pos/authStore.ts`:** Bound terminal device (persisted independently of cashier logout), active Sanctum session, PIN switch, Supervisor PIN verification, POS vs. Scanner mode toggle.
- **`pos/catalogStore.ts`:** Reads/writes IndexedDB catalog, instant search by name/SKU/barcode, category/favorites filtering, local stock decrement on offline sale.
- **`pos/cartStore.ts`:** Cart lines, item & cart discounts, custom open-price items, conservation donation, live `PricingCalculator` totals, park/resume carts in `parked_carts`.
- **`shifts/shiftStore.ts`:** Active shift lifecycle (open offline/online, blind close with denomination breakdown, checks for unsynced sales before EOD close).
- **`sync/syncStore.ts` & `sync/syncEngine.ts`:** Online/offline listeners, FIFO outbox flusher (`shift_open` → `sale_create` → `shift_close`) to `/api/sync/shifts` & `/api/sync/sales`, incremental `/api/pos/bootstrap?updated_since=...` pull, retry with error tracking.
- **`scanner/useHardwareScanner.ts` & `scanner/reverbClient.ts`:** Global USB/Bluetooth HID keystroke-burst listener (`F2` search, `F4` pay, `Esc` close) + Laravel Echo subscription to `pos.register.{deviceId}`.

### Key UI Components (`frontend/src/`)
- **POS Workspace (`pos/components/`):** `PosTopBar`, `PosCatalogPanel`, `PosCartPanel`, `VariantPickerModal`, `DiscountModal`, `PaymentModal` (quick cash + split tender), `ReceiptModal` (80mm print + QR), `PinSwitchModal`.
- **Shifts (`shifts/components/`):** `CashDenominationCounter`.
- **Sync (`sync/components/`):** `SyncStatusPill` (live status badge + outbox inspector + manual Sync Now).
- **Shared Primitives (`ui/`):** `AppIcon` (Material Symbols), `AppToastHost` + `useToast`, `AuthCardShell`, `BaseAlert`, `BaseModal`.

---

## 9. Feature Status (Built vs. Planned)

### Implemented
- **Backend & Admin:** Full PostgreSQL 17 schema + hardening/immutability triggers, Sanctum auth + PIN switch/override, device management, incremental catalog bootstrap, idempotent shift & sale sync with discrepancy detection, Reverb `BarcodeScanned` broadcast, Filament v5 admin panel (9 resources + Staff ID login).
- **Frontend POS:** Terminal setup, Staff login, Shift open & blind EOD close (with denomination counter & unsynced warning), POS register grid/favorites/categories/search, variant picker, item/cart discounts, open-price items, conservation donations, parked carts, split/mixed tenders + quick-cash buttons, receipt modal, PIN switch, hardware scanner listener, Reverb client, IndexedDB Dexie cache + FIFO outbox + SyncStatusPill.
- **Cross-Stack Parity:** Shared `shared/pricing_cases.json` verified in both PHPUnit and Vitest.

### Planned / Remaining Roadmap
- Returns, partial refunds, exchanges, voids (with mandatory reason codes & restock toggle), and quick-fix payment method.
- Cash-in / Cash-out petty cash logs, X-Report & printable 80mm Z-Report.
- Promo codes & product bundles/kits (component SKU deduction).
- Offline PIN verification cache during internet outages.
- Mobile camera scanner UI (`html5-qrcode`), line-busting cart QR transfer, and mobile stocktake.
- Thermal ESC/POS print bridge (QZ Tray / Capacitor Bluetooth), cash drawer kick, customer-facing display (`/customer-display`), high-contrast/dark mode, and scheduled DB backups.

---

## 10. Quickstart, Seeded Accounts & Verification

### Recommended Local Setup (Zero Docker: Laravel Herd + Neon Cloud DB)
Configure `backend/.env` with your **Neon** PostgreSQL, **Cloudflare R2**, and **Pusher** credentials, and use the `database` driver so no local Docker/Redis is needed:
```env
DB_CONNECTION=pgsql
DB_HOST=<your-neon-host>
DB_PORT=5432
DB_DATABASE=<your-neon-db>
DB_USERNAME=<your-neon-user>
DB_PASSWORD=<your-neon-password>
DB_SSLMODE=require

CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=s3
BROADCAST_CONNECTION=pusher
```

Then run from any machine after `git pull`:
```powershell
# 1. Backend (Laravel 13 + Filament v5 via Herd)
cd backend
composer install
php artisan key:generate
herd link pos-api
php artisan migrate --seed

# 2. Frontend (Vue 3 SPA)
cd ..\frontend
npm install
npm run dev
```
*(Optional Docker alternative: `docker compose up -d postgres redis` for local DB/Redis, or `docker compose --profile reverb up -d --build` for full containerized stack.)*

### Seeded Accounts (Default Password: `1269`)

| Role | Staff ID | Email | POS PIN | `/admin` Access |
| :--- | :--- | :--- | :--- | :--- |
| Admin | `ADM01` | `admin@conservation-pos.local` | `1234` | Yes |
| Supervisor | `SUP01` | `supervisor@conservation-pos.local` | `2345` | Yes |
| Cashier | `CSH01` | `cashier@conservation-pos.local` | `0000` | No (`403`) |

### Verification & Test Commands
- **Backend (PHPUnit):** `cd backend && php artisan test`
  - Unit: `MoneyTest`, `PricingCalculatorTest` (asserts against `shared/pricing_cases.json`)
  - Feature: `AuthApiTest`, `DeviceApiTest`, `PosBootstrapApiTest`, `SyncApiTest`, `ScannerApiTest`, `DatabaseSchemaTest`, `FilamentAdminTest`
- **Frontend (Vitest + Typecheck + Build):**
  - `cd frontend && npm run test:unit` (`pricingAndMoney.spec.ts`, `apiClientAndCart.spec.ts`, `uiAndDenomination.spec.ts`, `App.spec.ts`)
  - `cd frontend && npm run type-check && npm run build`
