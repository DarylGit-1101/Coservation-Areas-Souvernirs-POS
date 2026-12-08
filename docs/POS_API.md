# Phase 1 POS API Reference & Walkthrough

This document explains all Phase 1 REST API and WebSocket endpoints in plain language—what each endpoint does, why it exists, what it expects/returns, and which files implement it.

- **Base URL (Herd):** `http://pos-api.test/api`
- **Base URL (Full Docker):** `http://localhost:8000/api`
- **Required Header:** `Accept: application/json`
- **Auth Header (all protected routes):** `Authorization: Bearer <token>`

---

## 1. Auth & PIN Endpoints

**Files:**
- `backend/app/Http/Controllers/Api/AuthController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/AuthApiTest.php`

### `POST /api/auth/login` *(Public)*
Logs a staff member into the POS using their **Staff ID** and password (default `1269` for newly created staff) and returns a Sanctum Bearer token. `device_code` is optional and may be omitted when signing in before device binding.

- **Request:**
  ```json
  {
    "staff_id": "CSH01",
    "password": "1269"
  }
  ```
  *(Optional `"device_code": "REG1"` binds the login token to that active registered device.)*
- **Response (`200`):** `{ "token": "...", "user": {...}, "device": {...}|null }`
- **Errors:** `401` invalid Staff ID/password or inactive user; `422` unknown or inactive `device_code` (when provided).

### `GET /api/user` *(Protected)*
Returns the currently logged-in user profile for the active Bearer token.

### `POST /api/auth/logout` *(Protected)*
Revokes the current Bearer token so it can no longer be used.

### `POST /api/auth/pin-switch` *(Protected)*
Lets a different staff member quickly take over a shared register using their 4–6 digit PIN instead of typing email + password.

- **Request:**
  ```json
  {
    "pin": "2345",
    "device_code": "REG1"
  }
  ```
- **What happens:** Revokes the previous cashier's token, issues a new token for the incoming user, updates `device.last_seen_at`, and records a `pin_switch` entry in `audit_logs`.
- **Response (`200`):** `{ "token": "...", "user": {...}, "device": {...} }`

### `POST /api/auth/verify-pin` *(Protected)*
Checks a **Supervisor or Admin** PIN for sensitive actions (voids, refunds, manual discounts, price overrides, "No Sale" drawer opens) **without** logging out the active cashier.

- **Request:**
  ```json
  {
    "pin": "2345",
    "action": "void_sale",
    "device_code": "REG1"
  }
  ```
- **What happens:**
  - Wrong PIN → `401` + writes `pin_override_failed` to `audit_logs`.
  - Cashier PIN (not Supervisor/Admin) → `403` + writes `pin_override_failed` to `audit_logs`.
  - Supervisor/Admin PIN → `200` + writes `pin_override_verified` to `audit_logs` and returns:
    ```json
    {
      "approved": true,
      "approver": { "id": 2, "name": "Shift Supervisor", "role": "supervisor" }
    }
    ```

---

## 2. POS Catalog Bootstrap (Download the Shop)

**Files:**
- `backend/app/Http/Controllers/Api/PosBootstrapController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/PosBootstrapApiTest.php`

### `GET /api/pos/bootstrap` *(Protected)*
Downloads everything a POS device (desktop counter, tablet, or phone) needs into its local browser database (IndexedDB) so checkout is instant and keeps working even if Wi-Fi or power goes out.

- **What it returns (`200`):**
  - `server_time` — current server UTC timestamp.
  - `shop_settings` — shop name, currency (`MYR`), tax mode (`inclusive`), default tax rate (basis points), receipt header/footer.
  - `categories` — active categories sorted by `sort_order` with POS button hex colors.
  - `products` — active products with their active `variants` (`sku`, `barcode`, `price_cents`, `cost_cents`, `low_stock_threshold`, and computed `stock_on_hand` summed from `stock_movements`).
  - `devices` — active registers and mobile scanners (including `paired_device_id`).
  - `deleted` — lists of soft-deleted or newly deactivated (`is_active = false`) `category_ids`, `product_ids`, and `variant_ids`.

- **Optional incremental refresh (`?updated_since=<ISO8601>`):**
  - Pass the previous `server_time` to download **only** items that changed, had new stock movements, or were soft-deleted/deactivated since the last sync, instead of downloading the entire catalog again.

---

## 3. Idempotent Offline Sync (Shifts & Sales)

**Files:**
- `backend/app/Http/Controllers/Api/ShiftSyncController.php`
- `backend/app/Http/Controllers/Api/SaleSyncController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/SyncApiTest.php`

Both endpoints follow the **Offline Outbox** rules in `docs/MONEY_AND_SYNC_SPEC.md`:
- Every offline shift, sale, line item, and payment has a **client-generated UUID**.
- Sending the same payload twice (e.g., if Wi-Fi drops mid-request and the device retries) is **100% safe (idempotent)**—it will never create duplicate shifts, duplicate sales, or double-deduct stock.

### `POST /api/sync/shifts` *(Protected)*
Uploads shifts that were opened or closed on a device (online or offline).

- **Request:** `{ "shifts": [ { "id": "<uuid>", "device_id": "<uuid>", "status": "open|closed", "opening_float_cents": 10000, "counted_cash_cents": 12500, "opened_at": "...", "closed_at": "..." } ] }`
- **What happens:**
  - **New shift:** Creates it (`status: "created"`).
  - **Open → Closed:** Automatically calculates `expected_cash_cents` (`opening_float_cents` + all completed cash sales in that shift) and `variance_cents` (`counted_cash_cents - expected_cash_cents`), then closes the shift (`status: "updated"`).
  - **Duplicate retry (Open → Open or already Closed):** No-op (`status: "duplicate"`). Closed shift financial counts are never overwritten.
  - Updates `devices.last_seen_at` and `devices.last_synced_at`.

### `POST /api/sync/sales` *(Protected)*
Uploads completed offline/online sales receipts in a batch.

- **Request:** `{ "sales": [ { "id": "<uuid>", "receipt_number": "REG1-...", "device_id": "<uuid>", "shift_id": "<uuid>", "currency_code": "MYR", "tax_mode": "inclusive", "subtotal_cents": ..., "discount_total_cents": ..., "tax_total_cents": ..., "donation_cents": ..., "grand_total_cents": ..., "paid_total_cents": ..., "change_cents": ..., "sold_at": "...", "items": [...], "payments": [...] } ] }`
- **What happens (inside a DB transaction per sale):**
  1. **Duplicate check:** If `sale.id` already exists, returns `status: "duplicate"` without creating extra items, payments, or stock movements.
  2. **Receipt immutability:** Saves the **exact** totals charged to the customer on the device—never alters an offline receipt's `grand_total_cents`.
  3. **Server-side verification:** Runs `App\Services\PricingCalculator` on the items/discounts/tax/donation. If the server total differs from what the device charged, sets `sync_discrepancy = true`, records `server_calculated_total_cents`, and writes a `sync_discrepancy` entry to `audit_logs` for manager review.
  4. **Append-only inventory deltas:** For every tracked product variant on a completed sale, inserts a negative `stock_movements` row (`quantity_delta = -qty`, `reason = 'sale'`).
  5. **Zero-total sales:** When `grand_total_cents` is `0` (e.g., 100%-discounted complimentary sale), `payments` may be an empty array `[]`; when `grand_total_cents > 0`, at least one positive payment is required.
  6. Updates `devices.last_seen_at` and `devices.last_synced_at`.

---

## 4. Phone Scanner Mode (Laravel Reverb WebSockets)

**Files:**
- `backend/app/Events/BarcodeScanned.php`
- `backend/app/Http/Controllers/Api/ScannerController.php`
- `backend/routes/channels.php`
- `backend/routes/api.php`
- `backend/tests/Feature/ScannerApiTest.php`

### How it works
A phone in **Scanner Mode** is paired to a counter register (`devices.paired_device_id`). When the phone scans a barcode, it calls `POST /api/scanner/scan`, and Laravel Reverb instantly pushes the scan over WebSockets to that counter register's screen so the item pops into the cart.

### `POST /api/scanner/scan` *(Protected)*
- **Request:**
  ```json
  {
    "barcode": "9550000000021",
    "scanner_device_id": "<phone-device-uuid>",
    "quantity": 1
  }
  ```
  *(Optional `target_device_id` overrides the scanner's default `paired_device_id`.)*
- **What happens:**
  1. Verifies both the scanner device and target register device are active (`422` if unpaired or inactive).
  2. Looks up the active `ProductVariant` by `barcode` or `sku` (if found, includes SKU/name/price in the broadcast payload).
  3. Immediately broadcasts `BarcodeScanned` (`ShouldBroadcastNow`) as event `barcode.scanned` on private channel `pos.register.{targetDeviceId}`.
- **Channel Authorization (`routes/channels.php`):**
  - `pos.register.{deviceId}` allows any active authenticated user when the target device exists and is active.

---

## 5. Running the Automated Tests

From `backend/`:
```powershell
php artisan test
```

All 4 new feature test suites (`AuthApiTest`, `PosBootstrapApiTest`, `SyncApiTest`, `ScannerApiTest`) run alongside your existing `MoneyTest`, `PricingCalculatorTest`, `DatabaseSchemaTest`, and `FilamentAdminTest`.
