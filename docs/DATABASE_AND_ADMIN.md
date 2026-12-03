# Database Schema & Filament v5 Admin Panel

This document describes the Phase 1 MVP PostgreSQL database schema and the Filament v5 back-office admin panel for **Conservation Areas Souvenirs POS**.

---

## 1. Database Design Principles

- **Single Shop, Tax-Inclusive:** Configured via `shop_settings` (`currency_code = 'MYR'`, `tax_mode = 'inclusive'`, `default_tax_rate_bps = 0`).
- **Zero-Drift Money:** All monetary columns use PostgreSQL `BIGINT` in minor units (`*_cents`). Percentages/tax rates use `INTEGER` in basis points (`*_bps`, where `6% = 600`, `100% = 10000`). No floating-point columns or math anywhere.
- **UUID Primary Keys for Offline Tables:** `devices`, `shifts`, `sales`, `sale_items`, `payments`, `stock_movements`, and `audit_logs` use `UUID` primary keys so offline POS devices can create linked records and sync idempotently without ID collisions or remapping.
- **Append-Only Inventory & Audit Logs:** Stock is tracked exclusively via signed deltas (`stock_movements.quantity_delta`), never absolute stock overwrites. `audit_logs` has no `updated_at` and cannot be edited or deleted.
- **PostgreSQL 17 Integrity:**
  - Timezone-aware timestamps (`TIMESTAMPTZ`) across all tables.
  - Partial unique indexes (`WHERE deleted_at IS NULL`) on `categories.slug`, `product_variants.sku`, and `product_variants.barcode` so soft-deleted SKUs/barcodes can be reused.
  - Partial unique index on `shifts(device_id) WHERE status = 'open'` so a device cannot have two open shifts simultaneously.
  - Database-level `CHECK` constraints on non-negative prices/costs/totals, positive sale quantities/payments, and non-zero stock deltas.
  - `restrictOnDelete` on financial and inventory foreign keys to protect historical records.

---

## 2. Entity Relationship Diagram

```mermaid
erDiagram
    shop_settings {
        bigserial id PK
        varchar shop_name
        char currency_code
        varchar tax_mode
        int default_tax_rate_bps
    }

    users {
        bigserial id PK
        varchar staff_id UK
        varchar name
        varchar email UK
        varchar role
        varchar pin_hash
        boolean is_active
    }

    categories {
        bigserial id PK
        varchar name
        varchar slug UK
        varchar color
        int sort_order
        boolean is_active
    }

    products {
        bigserial id PK
        bigint category_id FK
        varchar name
        int tax_rate_bps
        boolean track_inventory
        boolean is_favorite
        boolean is_active
    }

    product_variants {
        bigserial id PK
        bigint product_id FK
        varchar name
        varchar sku UK
        varchar barcode UK
        bigint price_cents
        bigint cost_cents
        int low_stock_threshold
        boolean is_active
    }

    stock_movements {
        uuid id PK
        bigint product_variant_id FK
        int quantity_delta
        varchar reason
        varchar reference_type
        uuid reference_id
        bigint user_id FK
        timestamptz occurred_at
    }

    devices {
        uuid id PK
        varchar code UK
        varchar name
        varchar type
        uuid paired_device_id FK
        timestamptz last_seen_at
        timestamptz last_synced_at
        boolean is_active
    }

    shifts {
        uuid id PK
        uuid device_id FK
        bigint opened_by_user_id FK
        bigint closed_by_user_id FK
        varchar status
        bigint opening_float_cents
        bigint expected_cash_cents
        bigint counted_cash_cents
        bigint variance_cents
        timestamptz opened_at
        timestamptz closed_at
    }

    sales {
        uuid id PK
        varchar receipt_number UK
        uuid device_id FK
        uuid shift_id FK
        bigint cashier_id FK
        varchar status
        char currency_code
        varchar tax_mode
        bigint subtotal_cents
        bigint discount_total_cents
        bigint tax_total_cents
        bigint donation_cents
        bigint grand_total_cents
        bigint paid_total_cents
        bigint change_cents
        boolean sync_discrepancy
        timestamptz sold_at
        timestamptz synced_at
    }

    sale_items {
        uuid id PK
        uuid sale_id FK
        bigint product_variant_id FK
        boolean is_custom_item
        varchar product_name_snapshot
        int quantity
        bigint unit_price_cents
        bigint unit_cost_cents
        bigint discount_cents
        bigint tax_cents
        bigint line_total_cents
    }

    payments {
        uuid id PK
        uuid sale_id FK
        varchar method
        bigint amount_cents
        bigint tendered_cents
        varchar reference
        timestamptz paid_at
    }

    audit_logs {
        uuid id PK
        varchar event_type
        bigint actor_user_id FK
        bigint approver_user_id FK
        uuid device_id FK
        varchar auditable_type
        varchar auditable_id
        jsonb payload
        timestamptz occurred_at
    }

    categories ||--o{ products : "groups"
    products ||--|{ product_variants : "has SKUs"
    product_variants ||--o{ stock_movements : "deltas"
    product_variants ||--o{ sale_items : "sold as"

    devices ||--o| devices : "pairs with"
    devices ||--o{ shifts : "runs"
    devices ||--o{ sales : "creates"
    devices ||--o{ audit_logs : "originates"

    users ||--o{ shifts : "opens / closes"
    users ||--o{ sales : "cashier / voids"
    users ||--o{ stock_movements : "records"
    users ||--o{ audit_logs : "actor / approver"

    shifts ||--o{ sales : "contains"
    sales ||--|{ sale_items : "line items"
    sales ||--|{ payments : "tenders"
```

---

## 3. Domain Tables Summary

| Table | PK Type | Purpose |
| :--- | :--- | :--- |
| `users` | `BIGSERIAL` | Staff accounts with `role` (`cashier`, `supervisor`, `admin`), hashed 4–6 digit `pin_hash`, and `is_active`. |
| `shop_settings` | `BIGSERIAL` | Single-row shop config (name, currency, tax mode, default tax bps, receipt header/footer). |
| `categories` | `BIGSERIAL` | Touch-grid categories with hex `color`, `sort_order`, and soft deletes. |
| `products` | `BIGSERIAL` | Parent souvenir items (`category_id`, optional `tax_rate_bps` override, `track_inventory`, `is_favorite`). |
| `product_variants` | `BIGSERIAL` | Every sellable SKU (`sku`, `barcode`, `price_cents`, `cost_cents`, `low_stock_threshold`). Simple items use a single `"Default"` variant. |
| `stock_movements` | `UUID` | Append-only inventory ledger (`quantity_delta` signed, `reason`, `reference_type`/`reference_id`, `occurred_at`). Stock on hand = `SUM(quantity_delta)`. |
| `devices` | `UUID` | Registered counter registers and mobile phones (`code` prefix for collision-free offline receipt numbers, `paired_device_id`, `last_synced_at`). |
| `shifts` | `UUID` | Device shifts with `opening_float_cents`, blind `counted_cash_cents`, `expected_cash_cents`, and `variance_cents`. |
| `sales` | `UUID` | Immutable synced receipt snapshots (`receipt_number`, totals in cents, `sync_discrepancy` flag, `sold_at`, `synced_at`). |
| `sale_items` | `UUID` | Immutable line-item snapshots (product/variant/SKU text snapshots, quantity, unit price/cost, discounts, tax, line total). |
| `payments` | `UUID` | Split & mixed tender records (`cash`, `card`, `qr_ewallet`, `amount_cents`, `tendered_cents`, `reference`). |
| `audit_logs` | `UUID` | Append-only audit trail (`event_type`, `actor_user_id`, `approver_user_id`, `device_id`, `payload` JSONB, `occurred_at`). |

---

## 4. Filament v5 Admin Panel (`/admin`)

- **URL:** `http://localhost:8000/admin`
- **Theme:** Emerald conservation palette (`AdminPanelProvider.php`)
- **Access Control:** Enforced via `User::canAccessPanel()` — only active `admin` and `supervisor` accounts can sign in; `cashier` accounts receive `403 Forbidden`.
- **Integer-Safe Money Formatting:** All prices, costs, totals, and cash variances are formatted/parsed via `App\Support\Money` using pure integer division/modulo and regex string parsing (zero floats).

### Navigation Groups & Resources

| Group | Resource | Capabilities |
| :--- | :--- | :--- |
| **Catalog** | `Categories` | Create/edit/soft-delete categories, POS grid color picker, auto-slug, sort order. |
| **Catalog** | `Products` | Create/edit/soft-delete products with inline SKU/variant repeater, selling price & COGS inputs, favorites toggle, and live stock-on-hand badge. |
| **Inventory** | `Stock Ledger` (`StockMovements`) | **Append-only:** Record restocks, manual adjustments, stocktakes, damaged, or lost stock. Editing and deleting are disabled. |
| **Sales & Shifts** | `Sales` | **Read-only:** Inspect completed/voided receipts, totals, donations, and `sync_discrepancy` flags. |
| **Sales & Shifts** | `Shifts` | **Read-only:** Review open/closed shifts, opening floats, expected vs. counted cash, and color-coded variance. |
| **Administration** | `Devices` | Manage counter registers and mobile scanners, device codes, and Scanner Mode pairing. |
| **Administration** | `Staff & PINs` (`Users`) | Manage staff accounts, roles, active status, and hashed 4–6 digit POS PINs. |
| **Administration** | `Shop Settings` | Edit shop name, currency code, tax mode, default tax rate (bps), and receipt header/footer. |
| **Administration** | `Audit Logs` | **Read-only:** Inspect immutable security, override, and sync discrepancy events. |

---

## 5. Local Dev Credentials & Commands

### Seeded Accounts (`DatabaseSeeder`)
*(New staff accounts default to password `1269`; email is optional for cashiers, and `/admin` accepts either Staff ID or Email.)*

| Role | Staff ID | Email (Optional) | Default Password | POS PIN | `/admin` Access |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Admin | `ADM01` | `admin@conservation-pos.local` | `1269` | `1234` | Yes |
| Supervisor | `SUP01` | `supervisor@conservation-pos.local` | `1269` | `2345` | Yes |
| Cashier | `CSH01` | `cashier@conservation-pos.local` | `1269` | `0000` | No (`403`) |

### Useful Commands
```bash
# Run migrations and seed sample data
docker compose exec -T app php artisan migrate --seed

# Run PHPUnit test suite (Money, Schema, and Filament Admin tests)
docker compose exec -T app php artisan test

# Inspect PostgreSQL tables & row counts
docker compose exec -T app php artisan db:show --counts
```

### Database GUI Connection (Beekeeper Studio / DBeaver)
- **Type:** PostgreSQL
- **Host:** `localhost`
- **Port:** `5432`
- **Database:** `pos_db` *(or `DB_DATABASE` in `.env`)*
- **Username:** `pos_user` *(or `DB_USERNAME` in `.env`)*
- **Password:** `DB_PASSWORD` from `.env` *(default: `pos_secret`)*
- **SSL:** Disabled
