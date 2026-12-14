# Money Math & Offline Sync Spec

Rules to keep Vue (JS) and Laravel (PHP) totals identical down to the cent and offline receipts trustworthy.

## 1. Integer Minor Units
- Store, transmit, and calculate all money as integer minor units (cents/sen, e.g. `1350` = `13.50`): `BIGINT` in PostgreSQL, `int` in PHP, safe integer `number` / `BigInt` in JS. Never use floats.
- Divide by `100` strictly at the display/receipt layer; never feed formatted strings back into math.

## 2. Calculation Order & Rounding
Both Vue and Laravel execute the exact same sequence using an identical integer `roundHalfUpDiv(numerator, denominator)` helper (do not rely on JS `Math.round` vs PHP `round` tie-breaking):
1. **Line subtotal:** `unit_price_cents * quantity`
2. **Line discount:** Fixed cents (clamped at `0`) or percent in basis points (`bps`, `100% = 10000`) via half-up integer division.
3. **Cart discount:** Allocated proportionally across positive-net lines after line discounts; remainder on the last eligible line.
4. **Tax:** Shop is `tax_mode = 'inclusive'` (prices include tax), computed with the same half-up integer helper.
5. **Grand total:** Net lines + tax (if exclusive) + optional donation/round-up.

## 3. Shared Golden Test Suite
- `shared/pricing_cases.json` covers repeating decimals, split tenders, partial refunds, 100% discounts, and `.5`-cent rounding ties.
- Both PHPUnit (`PricingCalculatorTest`) and Vitest (`pricingAndMoney.spec.ts`) assert exact matches against it.

## 4. Offline Sync & Receipt Immutability
1. **Client UUIDs:** Offline shifts, sales, items, and payments use client-generated UUIDs.
2. **Idempotent endpoints:** Retrying the same payload never duplicates records or double-deducts stock.
3. **Immutable receipts:** Store the exact offline snapshot charged to the customer. If server recalculation differs, flag `sync_discrepancy = true` and log to `audit_logs` without altering receipt totals.
4. **Append-only stock deltas:** Record `-qty` / `+qty` movements, never absolute stock overwrites.
