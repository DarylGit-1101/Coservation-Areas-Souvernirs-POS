<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore, type ProductWithVariants } from '@/pos/catalogStore'
import PinSwitchModal from '@/pos/components/PinSwitchModal.vue'
import { formatMoney } from '@/pos/money'
import { useShiftStore } from '@/shifts/shiftStore'
import type { VariantRecord } from '@/sync/db'
import { useSyncStore } from '@/sync/syncStore'

const router = useRouter()
const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const cartStore = useCartStore()
const shiftStore = useShiftStore()
const syncStore = useSyncStore()

const searchQuery = ref('')
const selectedFilter = ref<'all' | 'favorites' | number>('all')
const showPinSwitch = ref(false)
const variantPickerProduct = ref<ProductWithVariants | null>(null)
const toastMessage = ref<string | null>(null)
let toastTimer: ReturnType<typeof setTimeout> | null = null

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

const staffInitials = computed(() => {
  const name = authStore.user?.name?.trim() ?? ''
  if (!name) {
    return authStore.user?.staff_id?.slice(0, 2) ?? 'ST'
  }
  const parts = name.split(/\s+/).filter(Boolean)
  if (parts.length === 1) {
    return (parts[0] ?? 'ST').slice(0, 2).toUpperCase()
  }
  return `${parts[0]?.[0] ?? ''}${parts[parts.length - 1]?.[0] ?? ''}`.toUpperCase()
})

const categoryMap = computed(() => {
  const map = new Map<number, { name: string; color: string | null }>()
  for (const cat of catalogStore.categories) {
    map.set(cat.id, { name: cat.name, color: cat.color })
  }
  return map
})

const filteredProducts = computed<ProductWithVariants[]>(() => {
  if (selectedFilter.value === 'favorites') {
    const query = searchQuery.value.trim().toLowerCase()
    if (!query) {
      return catalogStore.favoriteProducts
    }
    return catalogStore.favoriteProducts.filter(
      (p) =>
        p.name.toLowerCase().includes(query) ||
        p.variants.some(
          (v) =>
            v.name.toLowerCase().includes(query) ||
            v.sku.toLowerCase().includes(query) ||
            (v.barcode !== null && v.barcode.toLowerCase().includes(query)),
        ),
    )
  }

  const categoryId = typeof selectedFilter.value === 'number' ? selectedFilter.value : null
  return catalogStore.searchProducts(searchQuery.value, categoryId)
})

function showToast(message: string): void {
  toastMessage.value = message
  if (toastTimer) {
    clearTimeout(toastTimer)
  }
  toastTimer = setTimeout(() => {
    toastMessage.value = null
  }, 2600)
}

function getPriceLabel(product: ProductWithVariants): string {
  const prices = product.variants.map((v) => v.price_cents)
  const min = Math.min(...prices)
  const max = Math.max(...prices)
  if (min === max) {
    return formatMoney(min, currencyCode.value)
  }
  return `${formatMoney(min, currencyCode.value)} – ${formatMoney(max, currencyCode.value)}`
}

function getTotalStock(product: ProductWithVariants): number {
  return product.variants.reduce((sum, v) => sum + v.stock_on_hand, 0)
}

function handleProductClick(product: ProductWithVariants): void {
  if (product.variants.length === 1) {
    const onlyVariant = product.variants[0]
    if (onlyVariant) {
      cartStore.addVariant(onlyVariant, product, 1)
    }
    return
  }
  variantPickerProduct.value = product
}

function selectVariant(variant: VariantRecord): void {
  if (!variantPickerProduct.value) {
    return
  }
  cartStore.addVariant(variant, variantPickerProduct.value, 1)
  variantPickerProduct.value = null
}

function handleSyncClick(): void {
  if (!syncStore.isOnline) {
    showToast('Device is offline. Sales will sync automatically when connected.')
    return
  }
  void syncStore.syncNow()
  showToast('Syncing with server...')
}

function handleSwitchedCashier(staffName: string): void {
  showToast(`Switched cashier to ${staffName}`)
}

function handleChargeClick(): void {
  showToast('Payment modal is next up to build.')
}

async function handleSignOut(): Promise<void> {
  await authStore.logout()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <div class="flex h-screen flex-col overflow-hidden bg-slate-100 text-slate-900">
    <!-- Top Register Bar -->
    <header
      class="flex h-15 shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4"
    >
      <!-- Left: Brand & Bound Terminal -->
      <div class="flex min-w-0 items-center gap-3">
        <div
          class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-700 font-mono text-xs font-bold text-white"
        >
          {{ authStore.boundDevice?.code?.slice(0, 4) ?? 'POS' }}
        </div>
        <div class="min-w-0">
          <h1 class="truncate text-sm font-bold text-slate-900">
            {{ catalogStore.shopSettings.shop_name }}
          </h1>
          <p class="truncate text-[11px] text-slate-500">
            {{ authStore.boundDevice?.name ?? 'Register' }} • Float
            {{ formatMoney(shiftStore.activeShift?.opening_float_cents ?? 0, currencyCode) }}
          </p>
        </div>
      </div>

      <!-- Right: Sync, Cashier Switcher, Shift & Admin Actions -->
      <div class="flex items-center gap-2">
        <!-- Sync Status Pill -->
        <button
          type="button"
          class="hidden items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition sm:inline-flex"
          :class="
            syncStore.isOnline
              ? 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
              : 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100'
          "
          :title="syncStore.isOnline ? 'Click to sync now' : 'Offline mode'"
          @click="handleSyncClick"
        >
          <span
            class="h-2 w-2 rounded-full"
            :class="syncStore.isOnline ? 'bg-emerald-500' : 'bg-amber-500'"
          />
          <span>
            {{
              syncStore.isSyncing
                ? 'Syncing...'
                : syncStore.isOnline
                  ? syncStore.pendingCount > 0
                    ? `Online • ${syncStore.pendingCount} queued`
                    : 'Online'
                  : `Offline • ${syncStore.pendingCount} queued`
            }}
          </span>
        </button>

        <!-- Quick Cashier PIN Switcher -->
        <button
          type="button"
          class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 py-1 pl-1.5 pr-3 text-left transition hover:border-emerald-300 hover:bg-emerald-50/50"
          title="Quick switch cashier via PIN"
          @click="showPinSwitch = true"
        >
          <span
            class="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-900 text-[11px] font-bold text-white"
          >
            {{ staffInitials }}
          </span>
          <span class="hidden leading-tight md:block">
            <span class="block text-xs font-semibold text-slate-900">
              {{ authStore.user?.name }}
            </span>
            <span class="block text-[10px] font-medium text-emerald-700">
              {{ authStore.user?.staff_id }} • Switch PIN
            </span>
          </span>
        </button>

        <button
          type="button"
          class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
          @click="router.push({ name: 'shift-close' })"
        >
          End Day
        </button>

        <button
          v-if="authStore.canManageTerminal"
          type="button"
          class="hidden rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-100 lg:inline-flex"
          @click="router.push({ name: 'setup' })"
        >
          Setup
        </button>

        <button
          type="button"
          class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 transition hover:bg-slate-100"
          @click="handleSignOut"
        >
          Sign Out
        </button>
      </div>
    </header>

    <!-- Main Split-Pane Workspace -->
    <div class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-[1fr_370px]">
      <!-- Left: Catalog Pane -->
      <section class="flex min-h-0 flex-col border-r border-slate-200 bg-slate-50/70">
        <!-- Search & Category Filter Bar -->
        <div class="shrink-0 space-y-3 border-b border-slate-200 bg-white px-4 py-3">
          <div class="relative">
            <input
              v-model="searchQuery"
              type="search"
              placeholder="Search souvenirs by name, SKU, or barcode..."
              class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2.5 pl-4 pr-10 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none"
            />
            <button
              v-if="searchQuery"
              type="button"
              class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-md px-1.5 py-0.5 text-xs text-slate-500 hover:bg-slate-200"
              @click="searchQuery = ''"
            >
              ✕
            </button>
          </div>

          <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
            <button
              type="button"
              class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
              :class="
                selectedFilter === 'all'
                  ? 'bg-slate-900 text-white'
                  : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
              "
              @click="selectedFilter = 'all'"
            >
              All Items
            </button>

            <button
              type="button"
              class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
              :class="
                selectedFilter === 'favorites'
                  ? 'bg-emerald-700 text-white'
                  : 'bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
              "
              @click="selectedFilter = 'favorites'"
            >
              ★ Favorites
            </button>

            <button
              v-for="cat in catalogStore.categories"
              :key="cat.id"
              type="button"
              class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
              :class="
                selectedFilter === cat.id
                  ? 'bg-slate-900 text-white'
                  : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
              "
              @click="selectedFilter = cat.id"
            >
              <span
                v-if="cat.color"
                class="h-2 w-2 rounded-full"
                :style="{ backgroundColor: cat.color }"
              />
              {{ cat.name }}
            </button>
          </div>
        </div>

        <!-- Product Grid -->
        <div class="min-h-0 flex-1 overflow-y-auto p-4">
          <div
            v-if="filteredProducts.length === 0"
            class="flex h-full min-h-48 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center"
          >
            <p class="text-sm font-semibold text-slate-700">No products found</p>
            <p class="mt-1 text-xs text-slate-500">
              Try a different search term or sync the catalog from the server.
            </p>
          </div>

          <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
            <button
              v-for="product in filteredProducts"
              :key="product.id"
              type="button"
              class="group flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-3.5 text-left shadow-2xs transition hover:border-emerald-400 hover:shadow-xs active:scale-[0.98]"
              @click="handleProductClick(product)"
            >
              <div>
                <div class="flex items-center justify-between gap-2">
                  <span
                    class="h-1.5 w-8 rounded-full"
                    :style="{
                      backgroundColor:
                        (product.category_id && categoryMap.get(product.category_id)?.color) ||
                        '#047857',
                    }"
                  />
                  <span
                    v-if="product.is_favorite"
                    class="text-xs text-amber-500"
                    title="Favorite"
                  >
                    ★
                  </span>
                </div>

                <h3 class="mt-2.5 line-clamp-2 text-sm font-semibold leading-snug text-slate-900">
                  {{ product.name }}
                </h3>
                <p class="mt-0.5 text-[11px] text-slate-500">
                  {{
                    product.variants.length > 1
                      ? `${product.variants.length} options`
                      : product.variants[0]?.sku
                  }}
                </p>
              </div>

              <div class="mt-4 flex items-end justify-between gap-2 border-t border-slate-100 pt-2.5">
                <span class="font-mono text-sm font-bold text-slate-900">
                  {{ getPriceLabel(product) }}
                </span>
                <span
                  v-if="product.track_inventory"
                  class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold"
                  :class="
                    getTotalStock(product) <= 0
                      ? 'bg-rose-50 text-rose-700'
                      : getTotalStock(product) <= 5
                        ? 'bg-amber-50 text-amber-700'
                        : 'bg-slate-100 text-slate-600'
                  "
                >
                  {{ getTotalStock(product) }} left
                </span>
              </div>
            </button>
          </div>
        </div>
      </section>

      <!-- Right: Order / Cart Sidebar -->
      <aside class="flex min-h-0 flex-col bg-white">
        <div class="flex shrink-0 items-center justify-between border-b border-slate-200 px-4 py-3">
          <div class="flex items-center gap-2">
            <h2 class="text-sm font-bold text-slate-900">Current Sale</h2>
            <span
              class="rounded-full bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700"
            >
              {{ cartStore.itemCount }}
            </span>
          </div>

          <button
            v-if="!cartStore.isEmpty"
            type="button"
            class="text-xs font-medium text-rose-600 hover:text-rose-800"
            @click="cartStore.clearCart()"
          >
            Clear
          </button>
        </div>

        <!-- Cart Items -->
        <div class="min-h-0 flex-1 overflow-y-auto p-3">
          <div
            v-if="cartStore.isEmpty"
            class="flex h-full min-h-40 flex-col items-center justify-center text-center"
          >
            <p class="text-sm font-semibold text-slate-500">Cart is empty</p>
            <p class="mt-1 max-w-[220px] text-xs text-slate-400">
              Tap an item on the left to start ringing up a customer sale.
            </p>
          </div>

          <ul v-else class="space-y-2">
            <li
              v-for="(line, idx) in cartStore.lines"
              :key="line.line_id"
              class="rounded-xl border border-slate-200 bg-slate-50/70 p-3"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="truncate text-sm font-semibold text-slate-900">
                    {{ line.product_name }}
                  </p>
                  <p
                    v-if="line.variant_name && line.variant_name !== 'Default'"
                    class="text-[11px] text-slate-500"
                  >
                    {{ line.variant_name }}
                  </p>
                </div>
                <span class="shrink-0 font-mono text-sm font-bold text-slate-900">
                  {{
                    formatMoney(
                      cartStore.totals.lines[idx]?.line_total_cents ??
                        line.unit_price_cents * line.quantity,
                      currencyCode,
                    )
                  }}
                </span>
              </div>

              <div class="mt-2.5 flex items-center justify-between">
                <span class="font-mono text-xs text-slate-500">
                  {{ formatMoney(line.unit_price_cents, currencyCode) }} each
                </span>

                <div class="flex items-center gap-1.5">
                  <button
                    type="button"
                    class="flex h-7 w-7 items-center justify-center rounded-lg border border-slate-300 bg-white text-sm font-bold text-slate-700 hover:bg-slate-100"
                    @click="cartStore.updateQuantity(line.line_id, line.quantity - 1)"
                  >
                    −
                  </button>
                  <span class="w-7 text-center font-mono text-xs font-bold text-slate-900">
                    {{ line.quantity }}
                  </span>
                  <button
                    type="button"
                    class="flex h-7 w-7 items-center justify-center rounded-lg border border-slate-300 bg-white text-sm font-bold text-slate-700 hover:bg-slate-100"
                    @click="cartStore.updateQuantity(line.line_id, line.quantity + 1)"
                  >
                    +
                  </button>
                </div>
              </div>
            </li>
          </ul>
        </div>

        <!-- Totals & Primary Charge Button -->
        <div class="shrink-0 space-y-3 border-t border-slate-200 bg-slate-50 p-4">
          <dl class="space-y-1.5 text-xs">
            <div class="flex items-center justify-between text-slate-600">
              <dt>Subtotal</dt>
              <dd class="font-mono font-semibold text-slate-800">
                {{ formatMoney(cartStore.totals.subtotal_cents, currencyCode) }}
              </dd>
            </div>
            <div
              v-if="cartStore.totals.tax_total_cents > 0"
              class="flex items-center justify-between text-slate-600"
            >
              <dt>Tax</dt>
              <dd class="font-mono font-semibold text-slate-800">
                {{ formatMoney(cartStore.totals.tax_total_cents, currencyCode) }}
              </dd>
            </div>
            <div
              class="flex items-center justify-between border-t border-slate-200 pt-2 text-base font-bold text-slate-900"
            >
              <dt>Total</dt>
              <dd class="font-mono">
                {{ formatMoney(cartStore.totals.grand_total_cents, currencyCode) }}
              </dd>
            </div>
          </dl>

          <button
            type="button"
            class="w-full rounded-xl bg-emerald-700 py-3.5 text-sm font-bold text-white shadow-xs transition hover:bg-emerald-800 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-40"
            :disabled="cartStore.isEmpty"
            @click="handleChargeClick"
          >
            Charge {{ formatMoney(cartStore.totals.grand_total_cents, currencyCode) }}
          </button>
        </div>
      </aside>
    </div>

    <!-- Lightweight Variant Picker Modal -->
    <div
      v-if="variantPickerProduct"
      class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
      role="dialog"
      aria-modal="true"
      @click.self="variantPickerProduct = null"
    >
      <div class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-xl">
        <div class="flex items-start justify-between">
          <div>
            <h2 class="text-base font-bold text-slate-900">{{ variantPickerProduct.name }}</h2>
            <p class="mt-0.5 text-xs text-slate-500">Select an option to add to cart</p>
          </div>
          <button
            type="button"
            class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
            @click="variantPickerProduct = null"
          >
            ✕
          </button>
        </div>

        <div class="mt-4 space-y-2">
          <button
            v-for="variant in variantPickerProduct.variants"
            :key="variant.id"
            type="button"
            class="flex w-full items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-left transition hover:border-emerald-400 hover:bg-emerald-50/40"
            @click="selectVariant(variant)"
          >
            <div>
              <p class="text-sm font-semibold text-slate-900">{{ variant.name }}</p>
              <p class="font-mono text-[11px] text-slate-500">
                {{ variant.sku }} • {{ variant.stock_on_hand }} in stock
              </p>
            </div>
            <span class="font-mono text-sm font-bold text-slate-900">
              {{ formatMoney(variant.price_cents, currencyCode) }}
            </span>
          </button>
        </div>
      </div>
    </div>

    <!-- Quick Cashier PIN Switch Modal -->
    <PinSwitchModal
      v-if="showPinSwitch"
      @close="showPinSwitch = false"
      @switched="handleSwitchedCashier"
    />

    <!-- Subtle Bottom Toast -->
    <div
      v-if="toastMessage"
      role="status"
      class="fixed bottom-4 left-1/2 z-50 -translate-x-1/2 rounded-full bg-slate-900 px-4 py-2 text-xs font-medium text-white shadow-lg"
    >
      {{ toastMessage }}
    </div>
  </div>
</template>
