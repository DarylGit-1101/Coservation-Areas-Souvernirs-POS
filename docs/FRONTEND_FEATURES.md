# Frontend Feature Checklist

Vue 3 SPA + Vite + Pinia + Vue Router + Tailwind CSS v4 + `vite-plugin-pwa` + Dexie.js. Plain commercial POS UI using **Material Symbols Outlined** (Workbox `CacheFirst`), no emojis.

## 1. Provisioning, Auth & Security
- [ ] **Admin Device Binding:** One-time terminal binding to an active device code (`REG1`, `MOB1`) stored in IndexedDB independently of cashier sessions; Admin/Supervisor required to rebind.
- [ ] **Staff Sign-In:** `Staff ID` + password against bound device; triggers initial catalog/settings/devices sync. Dev quick-fill hidden outside `import.meta.env.DEV`.
- [ ] **Cashier PIN Switch & Screen Lock:** 4–6 digit PIN keypad to switch cashier or lock/unlock screen without interrupting open shifts.
- [ ] **Supervisor PIN Override:** Gate discounts, custom items, cart clear, voids, refunds, payment fixes, and "No Sale" drawer opens; log all attempts to `audit_logs`.
- [ ] **Offline PIN Verification:** Support local PIN verification during outages.

## 2. Shell, Connectivity & Mode
- [ ] **Top Bar:** Shop name, bound device code, mode toggle, shift status, sync pill, active staff, lock, sign-out.
- [ ] **Dual-Mode Switcher:** 1-click toggle between `POS Register` (`REG*` default) and `Scanner` (`MOB*` default).
- [ ] **Sync Pill & Outbox Inspector:** Live status (`Online - Synced`, `Syncing...`, `Online (N pending)`, `Offline (N queued)`, `Sync Retry (N)`) with popover for last sync, pending/failed outbox items, **Sync Now**, and **Full Reload**.
- [ ] **Theme Toggle:** Light / high-contrast dark mode for outdoor booths and battery savings.

## 3. Catalog, Search & Scanning
- [ ] **Product Grid:** Touch cards with thumbnail fallback, SKU/variant count, formatted price, favorite indicator, and color-coded stock badge.
- [ ] **Tabs & Search:** **Favorites**, **All**, and `sort_order` category tabs; instant search by name/variant/SKU/barcode (`F2`, `Enter` adds exact match, `F4` checkout, `Esc` close modal).
- [ ] **Hardware Scanner Listener:** Global USB/Bluetooth HID keystroke-burst listener with beep/haptic feedback.
- [ ] **Variants, Out-of-Stock & Bundles:** Variant picker modal, low/out-of-stock warnings, and component-deducting bundles.

## 4. Cart, Discounts & Hold
- [ ] **Cart Panel:** Line items with `-`/`+` steppers, remove, item/cart discounts (`%` bps or fixed cents), promo codes, custom open-price items, and order notes.
- [ ] **Park / Resume & Clear:** Suspend carts to IndexedDB (`Parked (N)`) and resume in 1 click; Supervisor-gated clear cart.

## 5. Checkout & Receipts
- [ ] **Conservation Donation:** 1-click Round-Up or preset donations tracked separately from taxable merchandise.
- [ ] **Quick & Split Tender:** Suggested cash buttons, 1-click Exact Card/QR, multi-tender splits (`Cash`, `Card`, `QR / E-Wallet`) with reference capture and shop static payment QR display.
- [ ] **80mm Thermal & Paperless QR Receipt:** `@media print` thermal layout, on-screen Digital Receipt QR fallback, and **Last Receipt** quick-reprint.

## 6. History, Refunds & Voids
- [ ] **Receipt Lookup:** Searchable local/synced sales history with on-demand reprint.
- [ ] **Voids & Partial Refunds:** Mandatory reason code, restock toggle (`+qty` vs write-off), Supervisor PIN, offline Outbox support.
- [ ] **Quick-Fix Payment Method:** Supervisor-gated tender reclassification with audit log.

## 7. Shifts & EOD
- [ ] **Shift Open / Cash-In & Out / No Sale:** Opening float, mid-shift cash movements, Supervisor-gated drawer kick.
- [ ] **X-Report & Blind Close Z-Report:** Mid-shift snapshot; offline-aware unsynced-sales warning before blind cash count close; printable 80mm Z-Report with variance breakdown.

## 8. Mobile Floor Tools & Hardware
- [ ] **Camera Scanner Mode:** Pair with target register, scan via `html5-qrcode` / Barcode Detection, broadcast via Reverb.
- [ ] **Line-Busting Cart QR & Mobile Stocktake:** Transfer mobile cart to counter via QR; shelf cycle-count adjustments.
- [ ] **Printing & Customer Display:** Pluggable print bridge (browser `@media print`, QZ Tray ESC/POS + drawer kick, Bluetooth/Capacitor) and live `/customer-display` route.
