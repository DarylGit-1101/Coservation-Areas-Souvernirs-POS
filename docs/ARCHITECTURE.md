# Architecture & Stack

## Core Stack
- **Backend:** Laravel 13 (REST API + Sanctum + Reverb WebSockets + Filament v5 admin)
- **Frontend:** Vue 3 SPA (Vite + Pinia + `vite-plugin-pwa`, optional Capacitor for native mobile APIs). No Nuxt SSR.
- **Offline Storage:** IndexedDB via Dexie.js (never `localStorage`)
- **Database:** PostgreSQL 17 (`BIGINT` minor units for all money)
- **Infra:** Docker & Docker Compose

## Repo Layout
```text
├── AGENTS.md              # Agent rules & guardrails
├── docker-compose.yml     # Container orchestration
├── docker/                # Dockerfiles & service configs
├── docs/                  # Project specs & setup guides
├── shared/                # Cross-stack golden tests (pricing_cases.json)
├── backend/               # Laravel 13 API, Reverb, Filament v5
└── frontend/              # Vue 3 SPA, Pinia, Dexie.js, PWA
```

## Key Patterns

- **Offline-First Outbox:** Catalog/settings/devices cache in IndexedDB. Offline shifts and sales get client UUIDs and flush in chronological order to idempotent sync endpoints. Inventory uses append-only deltas (`-qty`/`+qty`), never overwrites. EOD warns if unsynced offline sales exist.
- **Dual-Mode Mobile App:** 1-tap switch between **Scanner Mode** (camera scans broadcast via Reverb to paired register cart with beep/haptic) and **Standalone POS Mode** (100% offline checkout + local shift tracking).
- **Printing & Fallback:** ESC/POS via QZ Tray/Tauri (desktop USB/LAN + drawer kick) or Capacitor Bluetooth (mobile), with on-screen QR digital receipts as paperless fallback.
- **RBAC:**
  - `cashier`: POS client only (blind EOD close, checkout, PIN switch).
  - `supervisor`: Cashier + PIN overrides, EOD expected/variance visibility, Filament `/admin` access to Sales, Shifts, Stock Ledger, and read-only Catalog.
  - `admin`: Full control — terminal provisioning (`/setup`, `/api/devices`), Catalog CRUD, and Filament Administration (`Devices`, `Staff & PINs`, `Shop Settings`, `Audit Logs`).
