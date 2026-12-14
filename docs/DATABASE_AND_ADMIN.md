# Database Schema & Filament Admin Panel

PostgreSQL 17 schema and Filament v5 back-office (`/admin`).

## Design Rules

- **Single shop, tax-inclusive:** `shop_settings` (`MYR`, `tax_mode = 'inclusive'`, `default_tax_rate_bps = 0`).
- **Zero-drift money:** `BIGINT` minor units (`*_cents`); `INTEGER` basis points (`*_bps`, `6% = 600`, `100% = 10000`). No floats.
- **UUID PKs for offline tables:** `devices`, `shifts`, `sales`, `sale_items`, `payments`, `stock_movements`, `audit_logs`.
- **Append-only immutability:** `stock_movements` and `audit_logs` have no `updated_at` and block `UPDATE`/`DELETE` via Eloquent guards and DB triggers.
- **PostgreSQL integrity:**
  - `TIMESTAMPTZ` everywhere; indexes on FKs, `deleted_at`, and `stock_movements.created_at`.
  - Partial unique indexes (`WHERE deleted_at IS NULL`) on `categories.slug`, `product_variants.sku`, `product_variants.barcode`.
  - Partial unique index on `shifts(device_id) WHERE status = 'open'`.
  - `CHECK` constraints on non-negative money/rates/counts, positive quantities/payments, non-zero stock deltas, and `paired_device_id <> id`.
  - `restrictOnDelete` on financial and inventory FKs.

## Tables

| Table | PK | Purpose |
| :--- | :--- | :--- |
| `users` | `BIGSERIAL` | Staff (`staff_id`, optional `email`, `role`: `cashier`/`supervisor`/`admin`, `pin_hash`, `is_active`). |
| `shop_settings` | `BIGSERIAL` | Single-row config (name, currency, tax mode, default tax bps, receipt header/footer). |
| `categories` | `BIGSERIAL` | POS grid categories (`slug`, hex `color`, `sort_order`, soft deletes). |
| `products` | `BIGSERIAL` | Parent items (`category_id`, optional `tax_rate_bps`, `track_inventory`, `is_favorite`, soft deletes). |
| `product_variants` | `BIGSERIAL` | Sellable SKUs (`sku`, `barcode`, `price_cents`, `cost_cents`, `low_stock_threshold`, soft deletes). Simple items use one `"Default"` variant. |
| `stock_movements` | `UUID` | Append-only stock ledger (`quantity_delta`, `reason`, `reference_type`/`reference_id`, `occurred_at`). Stock on hand = `SUM(quantity_delta)`. |
| `devices` | `UUID` | Registers & mobile scanners (`code`, `type`, `paired_device_id`, `last_seen_at`, `last_synced_at`). |
| `shifts` | `UUID` | Device shifts (`opening_float_cents`, blind `counted_cash_cents`, `expected_cash_cents`, `variance_cents`). |
| `sales` | `UUID` | Immutable receipt snapshots (`receipt_number`, totals in cents, `sync_discrepancy`, `sold_at`, `synced_at`). |
| `sale_items` | `UUID` | Immutable line snapshots (name/variant/SKU text, qty, unit price/cost, discounts, tax, line total). |
| `payments` | `UUID` | Split/mixed tenders (`cash`, `card`, `qr_ewallet`, `amount_cents`, `tendered_cents`, `reference`). |
| `audit_logs` | `UUID` | Append-only audit trail (`event_type`, `actor_user_id`, `approver_user_id`, `device_id`, `payload` JSONB). |

## Relationships

```text
categories -> products -> product_variants -> stock_movements / sale_items
devices -> devices (paired) | shifts | sales | audit_logs
shifts -> sales -> sale_items / payments
users -> shifts | sales | stock_movements | audit_logs
```

## Filament v5 Admin (`/admin`)

- **Access:** Active `admin` and `supervisor` via `User::canAccessPanel()` (`cashier` gets `403`).
- **Money formatting:** `App\Support\Money` (integer division/modulo + regex parsing, zero floats).

| Group | Resource | Capabilities |
| :--- | :--- | :--- |
| **Catalog** | `Categories`, `Products` | CRUD + soft-delete, inline variant repeater, price/COGS, favorites, live stock badge. |
| **Inventory** | `Stock Ledger` | Append-only restocks/adjustments/stocktakes/damaged/lost. |
| **Sales & Shifts** | `Sales`, `Shifts` | Read-only receipts, `sync_discrepancy` flags, shift cash variance. |
| **Administration** | `Devices`, `Staff & PINs`, `Shop Settings`, `Audit Logs` | Terminal & pairing config, staff/PIN management, shop config, read-only audit log. |

*(For seeded credentials and local DB commands, see `docs/LOCAL_SETUP.md`.)*
