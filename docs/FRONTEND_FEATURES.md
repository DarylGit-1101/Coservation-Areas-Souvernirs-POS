# Frontend Feature Specification (Master Rebuild Checklist)

This document lists every feature that belongs on the Vue 3 POS frontend (both features present in the initial prototype and features required for a complete production rebuild).

---

## Non-Negotiable Frontend Rules

- **Stack:** Vue 3 SPA + Vite + Pinia + Vue Router + Tailwind CSS v4 + `vite-plugin-pwa` + Dexie.js (IndexedDB). No Nuxt SSR.
- **UI & Icons:** Plain, utilitarian commercial POS interface. No emojis or decorative Unicode symbols. Use **Material Symbols Outlined** (`fonts.google.com/icons`) cached offline via Workbox `CacheFirst`.
- **Money & Math:** Store, calculate, and transmit all monetary values in integer minor units (cents/sen) only. Format by dividing by `100` strictly at the display/receipt layer. Pricing calculations must pass `shared/pricing_cases.json`.
- **Offline Storage & Sync:** Store catalog, active/parked carts, shifts, and queued transactions in IndexedDB (`Dexie.js`), never `localStorage`. All offline-created shifts, sales, refunds, cash movements, and payments must use client-generated UUIDs and push through an ordered, idempotent Outbox queue.

---

## 1. Device Provisioning, Authentication & Staff Security

- [ ] **One-Time Admin Device Binding (Provisioning):**
  - First-time setup on a new browser, tablet, or phone requires an Admin or Supervisor to bind the terminal to an active registered device code (e.g. `REG1`, `MOB1`).
  - Persist the device binding in IndexedDB separately from cashier sessions so signing out a cashier never clears or unlocks the device code.
  - Require Admin/Supervisor authorization to change or unbind a registered device.
- [ ] **Staff Sign-In:**
  - Sign in with `Staff ID` and password against the bound device.
  - Automatically run an initial catalog, shop settings, and device list sync upon sign-in.
  - Hide any local development quick-fill test accounts outside `import.meta.env.DEV`.
- [ ] **Fast Cashier PIN Switch:**
  - Switch the active cashier on a shared counter register using a 4-to-6-digit numeric PIN keypad without signing out the register or interrupting open shifts.
- [ ] **Register Screen Lock:**
  - 1-tap lock button (plus optional idle timeout) that locks the register behind the active cashier's PIN (or another staff PIN) during breaks.
- [ ] **Supervisor / Admin PIN Override Gate:**
  - Prompt for a Supervisor or Admin PIN before executing restricted cashier actions (manual discounts, custom open-price items, clearing non-empty carts, voids, refunds, payment method fixes, and "No Sale" drawer opens).
  - Record every approved and rejected override in the immutable audit log.
- [ ] **Offline PIN Verification Support:**
  - Support local offline PIN verification (using securely synced/hashed staff PIN verifiers or offline grace rules) so cashier switching and supervisor overrides continue working during internet outages.

---

## 2. Workspace Shell, Connectivity & Mode Switching

- [ ] **Top Status & Navigation Header:**
  - Display shop name, locked device code, active mode toggle, shift status indicator, sync status pill, active staff ID/name/role, screen lock, and sign-out action.
- [ ] **Dual-Mode Switcher (`POS Register` vs `Scanner`):**
  - Switch in 1 click between full **POS Register** mode (counter or standalone mobile outage checkout) and **Phone Barcode Scanner** mode.
  - Default mobile-type devices (`MOB*`) to `Scanner` mode and register-type devices (`REG*`) to `POS Register` mode on sign-in, while allowing manual toggle at any time.
- [ ] **Sync Status Pill & Outbox Inspector:**
  - Always-visible status indicator (`Online - Synced`, `Syncing...`, `Online (N pending)`, `Offline (N queued)`, `Sync Retry (N)`).
  - Popover showing last catalog sync timestamp, queued outbox event count, unsynced sales count, individual pending/failed outbox items with error details, **Sync Now**, and **Full Reload** actions.
- [ ] **High-Contrast / Battery-Saver Theme Toggle:**
  - Light and dark/high-contrast theme switch for outdoor conservation booths and mobile battery preservation during power outages.

---

## 3. Product Catalog, Search & Barcode Scanning

- [ ] **Touch-Friendly Product Grid:**
  - Responsive product cards showing product name, thumbnail image (`image_path` with clean fallback), SKU or variant count, formatted price, favorite indicator, and color-coded stock badge (`N left`, low-stock warning, out-of-stock state).
- [ ] **Category & Favorites Filtering:**
  - Dedicated **Favorites** tab for fast-moving souvenirs (magnets, postcards, water, stickers), **All Souvenirs** tab, and color-coded category tabs sorted by `sort_order`.
- [ ] **Instant Search & Keyboard Shortcuts:**
  - Search bar (`F2` to focus) filtering instantaneously across product name, variant name, SKU, and barcode.
  - Pressing `Enter` on an exact barcode/SKU match (or single filtered single-variant match) adds directly to cart and clears the search input.
  - Global keyboard shortcuts: `F2` (focus search), `F4` (open checkout), `Esc` (close active modal).
- [ ] **Zero-Click Hardware Barcode Scanner Listener:**
  - Global USB/Bluetooth HID keystroke-burst listener that captures scanned barcodes anywhere on the POS Register screen without requiring focus in the search input, while ignoring normal typing inside form inputs/modals.
  - Audio beep and mobile haptic vibration feedback on matched vs unrecognized scans.
- [ ] **Variant Picker Modal:**
  - Selecting a multi-variant souvenir (e.g. sizes/colors) opens a touch modal listing each variant's name, SKU, price, and current stock on hand.
- [ ] **Out-of-Stock Handling & Bundles/Kits:**
  - Warn (or block based on shop setting) when adding an inventory-tracked variant with `stock_on_hand <= 0`.
  - Support bundle/gift-pack products that display available bundle quantity and deduct underlying component variant stock on sale.

---

## 4. Active Cart, Discounts & Parked Sales

- [ ] **Active Cart Panel:**
  - Live item count, shift readiness indicator, line items with unit price and computed line total, `-` / `+` quantity steppers, and single-tap line removal.
- [ ] **Item-Level & Cart-Level Discounts:**
  - Percentage (`%` in basis points) or fixed-amount (integer cents) discounts at both individual line-item level and cart-wide level (gated by Supervisor PIN for cashiers).
- [ ] **Promo / Voucher Codes:**
  - Apply predefined promotional or voucher rules cached from the catalog sync.
- [ ] **Custom / Open-Price Items:**
  - Supervisor-gated dialog to add an ad-hoc or un-cataloged souvenir description and unit price directly to the cart.
- [ ] **Order / Receipt Notes:**
  - Optional note field attached to the sale (e.g. tour group reference, visitor remark) stored with the sale and optionally printed on the receipt.
- [ ] **Park / Hold & Resume Carts:**
  - Suspend the active cart into IndexedDB (`Parked (N)`) with an optional label/timestamp, clear the screen to serve the next visitor, and resume any parked cart in 1 click.
- [ ] **Clear Active Cart:**
  - Supervisor PIN-gated action to void/clear all items from an active in-progress cart.

---

## 5. Checkout, Tenders & Receipts

- [ ] **Conservation Round-Up & Donation Prompt:**
  - Optional 1-click **Round Up** to the nearest whole currency unit (e.g. `MYR 24.70` -> `MYR 25.00` adds `MYR 0.30` donation), preset donation amounts (`+1.00`, `+5.00`), or `None`, tracked separately from taxable merchandise revenue.
- [ ] **1-Click Quick Checkout:**
  - Smart suggested cash denomination buttons based on remaining balance due, plus 1-click **Exact QR / E-Wallet** and **Exact Card** completion.
- [ ] **Split / Mixed Tender Builder:**
  - Combine multiple payments across `Cash`, `Card`, and `QR / E-Wallet` on a single sale.
  - Capture approval/reference numbers on Card and QR/E-Wallet tenders.
  - Prevent non-cash tenders from exceeding the remaining balance; automatically compute `remaining_due_cents` and cash `change_cents`.
- [ ] **Shop Static Payment QR Display:**
  - Display the shop's configured static payment QR (e.g. DuitNow / e-wallet QR) inside the checkout modal and on the customer display when `QR / E-Wallet` is selected.
- [ ] **80mm Thermal Receipt & Paperless QR Fallback:**
  - Post-sale receipt modal formatted for 80mm thermal paper (`@media print` hides all app chrome), showing shop header/footer, receipt number, timestamp, itemized lines, discounts, tax mode, conservation donation, payment breakdown, and change due.
  - Embedded **Digital Receipt QR code** on screen so visitors can save a paperless receipt copy during printer paper jams or power outages.
  - **Last Receipt** quick-reprint button directly on the register header.

---

## 6. Past Sales History, Refunds, Voids & Payment Fixes

- [ ] **Shift / Daily Receipt History Lookup:**
  - Searchable list of completed sales on the device (and synced shop sales when online), searchable by receipt number, time, payment method, or scanning the receipt barcode/QR.
  - Reprint any historical receipt on demand.
- [ ] **Returns, Partial Refunds & Post-Sale Voids:**
  - Select an entire completed sale to void or choose specific line quantities for a partial refund.
  - Require a mandatory **reason code** (damaged, wrong size/item, customer return, cashier error), an explicit **restock inventory toggle** (`+qty` delta vs damaged write-off), and **Supervisor PIN** approval.
  - Queue offline refunds/voids in the Outbox with client-generated UUIDs if performed while offline.
- [ ] **Quick-Fix Payment Method:**
  - Supervisor-gated action on a completed receipt to reclassify a mis-tapped payment method (e.g. changing `Cash` to `QR / E-Wallet`) with an audit log entry so end-of-day expected drawer cash stays accurate without voiding and re-ringing the sale.

---

## 7. Cash Management, Shifts & End-of-Day (X / Z Reports)

- [ ] **Open Register Shift:**
  - Require an open shift on the device before completing a checkout; capture starting drawer float (with quick preset float buttons) and optional opening notes.
- [ ] **Cash-In / Cash-Out (Safe Drops & Petty Cash):**
  - Record mid-shift cash movements into or out of the physical drawer (safe drops, change replenishment, petty-cash expenses) with mandatory reason/note and Supervisor PIN gate where configured, adjusting expected drawer cash.
- [ ] **"No Sale" Open Cash Drawer:**
  - Supervisor PIN-gated action to kick open the physical cash drawer without a sale, writing an entry to the audit log.
- [ ] **X-Report (Mid-Shift Snapshot):**
  - View and print a mid-shift summary (gross sales, discounts, tax, conservation donations, refunds, cash-in/out, and payment breakdown by Cash / Card / QR) without closing the shift.
- [ ] **Blind Close Shift & Printable Z-Report (EOD):**
  - Offline-aware warning banner if unsynced offline sales exist on the device (ensuring sales sync chronologically before the shift close event).
  - **Blind cash count:** Cashier enters physical counted cash before expected cash is revealed.
  - Post-close **Z-Report** displaying Opening Float, Cash Sales, Cash Refunds, Cash-In/Out, Expected Drawer Cash, Counted Cash, Over/Short Variance, non-cash tender totals, and an 80mm **Print Z-Report** action.

---

## 8. Mobile Floor Tools (Scanner, Line-Busting & Stocktake)

- [ ] **Live Camera Barcode Scanner Mode:**
  - Pair with a target counter register (`REG1`, etc.), set scan quantity, scan barcodes via the phone's rear camera (`html5-qrcode` / native Barcode Detection), or type a manual SKU/barcode.
  - Broadcast scans via Laravel Reverb WebSockets so items inject live into the target counter register's active cart, with a local feed of recent scans and match/price status.
- [ ] **Line-Busting / Queue-Busting Cart QR:**
  - Build a waiting visitor's cart on a staff phone during peak queues and generate an on-screen **Transfer Cart QR** (or short transfer code) that the main counter register scans to load the entire cart in one step.
- [ ] **Mobile Stocktake / Cycle Count Mode:**
  - Dedicated inventory count screen on mobile devices: scan a shelf item's barcode, view SKU details, enter counted physical quantity (or damaged/adjustment delta with reason), and sync stock count adjustments to the backend.

---

## 9. Hardware Integration & Customer-Facing Display

- [ ] **Silent Thermal Printing & Cash Drawer Kick:**
  - Pluggable print service supporting browser `@media print` fallback, **QZ Tray** (or local print bridge) for silent desktop USB/LAN ESC/POS receipt printing + RJ11 cash-drawer kick, and **Web Bluetooth / Capacitor** for portable mobile Bluetooth thermal printers.
- [ ] **Customer-Facing Display (`/customer-display`):**
  - Dedicated read-only secondary screen/tablet route synchronized in real time (`BroadcastChannel` on the same PC or WebSocket for a paired tablet) showing live cart line items, discounts, conservation round-up prompt, grand total, payment QR code, and thank-you state.
