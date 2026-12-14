# POS API Reference

- **Base URL:** `http://pos-api.test/api` (Herd) or `http://localhost:8000/api` (Docker)
- **Headers:** `Accept: application/json`, plus `Authorization: Bearer <token>` on protected routes.

## 1. Auth & PIN (`AuthController.php`)

- **`POST /api/auth/login`** *(Public)* — Login with `staff_id`, `password` (default `1269`), optional `device_code`. Returns `{ token, user, device }`. Errors: `401` invalid/inactive user, `422` unknown/inactive device.
- **`GET /api/user`** — Current authenticated user profile.
- **`POST /api/auth/logout`** — Revokes current Bearer token.
- **`POST /api/auth/pin-switch`** — `{ pin, device_code }`. Revokes previous cashier token, issues new token, updates `device.last_seen_at`, logs `pin_switch`. Returns `{ token, user, device }`.
- **`POST /api/auth/verify-pin`** — `{ pin, action, device_code }`. Verifies Supervisor/Admin PIN without switching active cashier. Writes `pin_override_verified` (`200`, `{ approved, approver }`) or `pin_override_failed` (`401` wrong PIN / `403` cashier PIN) to `audit_logs`.

## 2. Devices (`DeviceController.php`)

- **`GET /api/devices`** *(Admin)* — Lists registered devices with active shift status.
- **`POST /api/devices`** *(Admin)* — Registers a new counter register or mobile device (`code`, `name`, `type`).
- **`GET /api/devices/{device}/status`** — Returns device details and current open shift.

## 3. Catalog Bootstrap (`PosBootstrapController.php`)

- **`GET /api/pos/bootstrap`** — Downloads `server_time`, `shop_settings`, active `categories`, active `products` (with active `variants` and computed `stock_on_hand`), active `devices`, and `deleted` IDs (soft-deleted or deactivated).
- **Incremental sync:** Pass `?updated_since=<ISO8601>` (previous `server_time`) to fetch only changed items, variants with new stock movements, and newly deleted/deactivated IDs.

## 4. Idempotent Offline Sync (`ShiftSyncController.php`, `SaleSyncController.php`)

All offline entities use client-generated UUIDs. Retrying the same payload is idempotent.

- **`POST /api/sync/shifts`** — Batch `{ shifts: [...] }`.
  - New shift -> `created`.
  - Open -> Closed -> computes `expected_cash_cents` (`opening_float_cents` + completed cash sales) and `variance_cents` (`counted - expected`), returns `updated`.
  - Retry (Open -> Open or already Closed) -> `duplicate` (closed counts are never overwritten).
- **`POST /api/sync/sales`** — Batch `{ sales: [...] }` (max 100), transactional per sale:
  - Existing `sale.id` -> `duplicate` (no duplicate items, payments, or stock deductions).
  - Persists exact offline receipt snapshot without mutating `grand_total_cents`.
  - Verifies totals via `PricingCalculator`; mismatches set `sync_discrepancy = true`, store `server_calculated_total_cents`, and log `sync_discrepancy` in `audit_logs`.
  - Inserts negative `stock_movements` (`-qty`, `reason = 'sale'`) for tracked variants on completed sales.
  - `grand_total_cents = 0` allows `payments: []`; positive totals require at least one payment.

## 5. Phone Scanner (`ScannerController.php`, `BarcodeScanned.php`)

- **`POST /api/scanner/scan`** — `{ barcode, scanner_device_id, quantity?, target_device_id? }`.
  - Validates active scanner and target register (`422` if unpaired/inactive), looks up active `ProductVariant` by `barcode` or `sku`, and broadcasts `barcode.scanned` (`ShouldBroadcastNow`) on private channel `pos.register.{targetDeviceId}`.
- **Channel auth (`routes/channels.php`):** Allows any active authenticated user for an active target device.
