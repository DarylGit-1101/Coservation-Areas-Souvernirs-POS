<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'

import { useAuthStore } from '@/pos/authStore'
import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore, type ProductWithVariants } from '@/pos/catalogStore'
import { decimalToCents, formatMoney } from '@/pos/money'
import type { DiscountType } from '@/pos/types'
import { playScanFeedback } from '@/scanner/reverbClient'
import { useShiftStore } from '@/shifts/shiftStore'
import type { LocalSaleRecord, VariantRecord } from '@/sync/db'

import CheckoutModal from './CheckoutModal.vue'
import ReceiptModal from './ReceiptModal.vue'
import SupervisorPinModal from './SupervisorPinModal.vue'
import VariantPickerModal from './VariantPickerModal.vue'

const emit = defineEmits<{
  requestOpenShift: []
}>()

const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const cartStore = useCartStore()
const shiftStore = useShiftStore()

const searchQuery = ref('')
const selectedCategory = ref<'favorites' | 'all' | number>('all')
const searchInputRef = ref<HTMLInputElement | null>(null)
const scanNotice = ref<string | null>(null)

const pickerProduct = ref<ProductWithVariants | null>(null)
const showCheckoutModal = ref(false)
const activeReceipt = ref<LocalSaleRecord | null>(null)
const showParkedDrawer = ref(false)

// Custom item & discount inline dialogs
const showCustomItemModal = ref(false)
const customItemName = ref('')
const customItemPrice = ref('')
const customItemError = ref<string | null>(null)

const showCartDiscountModal = ref(false)
const discountTypeDraft = ref<DiscountType>('percent')
const discountValueInput = ref('10')
const discountTargetLineId = ref<string | null>(null)

// Supervisor PIN gate for sensitive cashier actions
const pendingOverride = ref<{
  label: string
  code: string
  run: () => void
} | null>(null)

const currency = computed(() => catalogStore.shopSettings.currency_code)

const filteredProducts = computed<ProductWithVariants[]>(() => {
  if (selectedCategory.value === 'favorites' && !searchQuery.value.trim()) {
    const favs = catalogStore.favoriteProducts
    return favs.length > 0 ? favs : catalogStore.productsWithVariants
  }

  const catId = typeof selectedCategory.value === 'number' ? selectedCategory.value : null
  return catalogStore.searchProducts(searchQuery.value, catId)
})

function requireSupervisorOrRun(label: string, code: string, action: () => void): void {
  if (authStore.canOverridePin) {
    action()
    return
  }

  pendingOverride.value = {
    label,
    code,
    run: action,
  }
}

function handleSupervisorApproved(): void {
  const callback = pendingOverride.value?.run
  pendingOverride.value = null
  callback?.()
}

function tapProduct(product: ProductWithVariants): void {
  if (product.variants.length === 1) {
    const single = product.variants[0]!
    cartStore.addVariant(single, product, 1)
    return
  }
  pickerProduct.value = product
}

function handleVariantPicked(variant: VariantRecord): void {
  if (pickerProduct.value) {
    cartStore.addVariant(variant, pickerProduct.value, 1)
  }
  pickerProduct.value = null
}

function handleSearchEnter(): void {
  const code = searchQuery.value.trim()
  if (!code) {
    return
  }

  const exact = catalogStore.findByBarcodeOrSku(code)
  if (exact) {
    cartStore.addVariant(exact.variant, exact.product, 1)
    playScanFeedback('success')
    searchQuery.value = ''
    showTransientNotice(`Added ${exact.product.name}`)
    return
  }

  if (filteredProducts.value.length === 1) {
    const onlyProduct = filteredProducts.value[0]!
    if (onlyProduct.variants.length === 1) {
      cartStore.addVariant(onlyProduct.variants[0]!, onlyProduct, 1)
      playScanFeedback('success')
      searchQuery.value = ''
    } else {
      pickerProduct.value = onlyProduct
    }
  } else {
    playScanFeedback('error')
    showTransientNotice(`No exact barcode/SKU match for "${code}"`)
  }
}

function showTransientNotice(msg: string): void {
  scanNotice.value = msg
  window.setTimeout(() => {
    if (scanNotice.value === msg) {
      scanNotice.value = null
    }
  }, 2600)
}

function openDiscountDialog(lineId: string | null): void {
  const label = lineId ? 'Apply Manual Line Discount' : 'Apply Manual Cart Discount'
  const code = lineId ? 'manual_line_discount' : 'manual_cart_discount'

  requireSupervisorOrRun(label, code, () => {
    discountTargetLineId.value = lineId
    discountTypeDraft.value = 'percent'
    discountValueInput.value = '10'
    showCartDiscountModal.value = true
  })
}

function applyDiscountDraft(): void {
  try {
    const raw = discountValueInput.value.trim()
    const parsed = decimalToCents(raw)
    const val = discountTypeDraft.value === 'percent' ? Math.min(parsed, 10000) : parsed

    if (!Number.isSafeInteger(val) || val < 0) {
      return
    }

    if (discountTargetLineId.value) {
      cartStore.setLineDiscount(
        discountTargetLineId.value,
        val === 0 ? null : discountTypeDraft.value,
        val,
      )
    } else {
      cartStore.setCartDiscount(val === 0 ? null : discountTypeDraft.value, val)
    }
    showCartDiscountModal.value = false
  } catch {
    // Ignore invalid input until fixed
  }
}

function requestCustomItem(): void {
  requireSupervisorOrRun('Add Open-Price Custom Item', 'custom_price_item', () => {
    customItemName.value = ''
    customItemPrice.value = ''
    customItemError.value = null
    showCustomItemModal.value = true
  })
}

function submitCustomItem(): void {
  customItemError.value = null
  try {
    const cents = decimalToCents(customItemPrice.value)
    cartStore.addCustomItem(customItemName.value, cents, 1)
    showCustomItemModal.value = false
  } catch (err) {
    customItemError.value = err instanceof Error ? err.message : 'Invalid custom item.'
  }
}

function requestClearCart(): void {
  if (cartStore.isEmpty) {
    return
  }
  requireSupervisorOrRun('Clear Active Cart', 'void_active_cart', () => {
    cartStore.clearCart()
  })
}

function openCheckout(): void {
  if (cartStore.isEmpty) {
    return
  }
  if (!shiftStore.hasOpenShift) {
    emit('requestOpenShift')
    return
  }
  showCheckoutModal.value = true
}

function handleSaleCompleted(sale: LocalSaleRecord): void {
  showCheckoutModal.value = false
  activeReceipt.value = sale
}

function handleKeyboardShortcuts(e: KeyboardEvent): void {
  if (e.key === 'F2') {
    e.preventDefault()
    searchInputRef.value?.focus()
  } else if (e.key === 'F4') {
    e.preventDefault()
    openCheckout()
  } else if (e.key === 'Escape' && showCheckoutModal.value) {
    showCheckoutModal.value = false
  }
}

onMounted(async () => {
  window.addEventListener('keydown', handleKeyboardShortcuts)
  await cartStore.loadParkedCarts()
  if (catalogStore.favoriteProducts.length > 0) {
    selectedCategory.value = 'favorites'
  }
})

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeyboardShortcuts)
})
</script>

<template>
  <div class="grid h-[calc(100vh-3.75rem)] grid-cols-1 lg:grid-cols-12">
    <!-- Left Column: Search, Categories & Souvenir Touch Grid -->
    <section class="flex flex-col overflow-hidden p-4 lg:col-span-7 xl:col-span-8">
      <!-- Search & Quick Actions Bar -->
      <div class="flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[220px]">
          <input
            ref="searchInputRef"
            v-model="searchQuery"
            type="search"
            placeholder="Scan barcode or search name / SKU (F2)…"
            class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-900 shadow-xs focus:border-emerald-600 focus:outline-none"
            @keyup.enter="handleSearchEnter"
          />
        </div>
        <button
          type="button"
          class="rounded-2xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 shadow-xs hover:bg-slate-50"
          @click="requestCustomItem"
        >
          + Open Item
        </button>
        <button
          type="button"
          class="rounded-2xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 shadow-xs hover:bg-slate-50"
          @click="showParkedDrawer = !showParkedDrawer"
        >
          ⏸️ Parked ({{ cartStore.parkedCarts.length }})
        </button>
      </div>

      <div
        v-if="scanNotice"
        class="mt-2 rounded-xl bg-emerald-900 px-3.5 py-1.5 text-xs font-semibold text-emerald-50"
      >
        {{ scanNotice }}
      </div>

      <!-- Parked Carts Bar -->
      <div
        v-if="showParkedDrawer"
        class="mt-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm"
      >
        <div class="flex items-center justify-between">
          <p class="text-xs font-bold text-slate-700">Suspended / Parked Sales</p>
          <button
            v-if="!cartStore.isEmpty"
            type="button"
            class="rounded-lg bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-900 hover:bg-amber-200"
            @click="cartStore.parkCurrentCart()"
          >
            Park Current Cart
          </button>
        </div>
        <p v-if="cartStore.parkedCarts.length === 0" class="mt-2 text-xs text-slate-400">
          No parked carts.
        </p>
        <div v-else class="mt-2 flex flex-wrap gap-2">
          <button
            v-for="pc in cartStore.parkedCarts"
            :key="pc.id"
            type="button"
            class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-800 hover:border-emerald-500"
            @click="cartStore.resumeParkedCart(pc.id)"
          >
            ▶ {{ pc.label }}
          </button>
        </div>
      </div>

      <!-- Category Touch Tabs -->
      <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
        <button
          type="button"
          class="shrink-0 rounded-xl px-3.5 py-2 text-xs font-bold transition"
          :class="
            selectedCategory === 'favorites'
              ? 'bg-amber-500 text-white shadow-sm'
              : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100'
          "
          @click="selectedCategory = 'favorites'"
        >
          ★ Favorites
        </button>
        <button
          type="button"
          class="shrink-0 rounded-xl px-3.5 py-2 text-xs font-bold transition"
          :class="
            selectedCategory === 'all'
              ? 'bg-slate-900 text-white shadow-sm'
              : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100'
          "
          @click="selectedCategory = 'all'"
        >
          All Souvenirs
        </button>
        <button
          v-for="cat in catalogStore.categories"
          :key="cat.id"
          type="button"
          class="shrink-0 rounded-xl px-3.5 py-2 text-xs font-bold transition"
          :style="
            selectedCategory === cat.id && cat.color
              ? { backgroundColor: cat.color, color: '#ffffff' }
              : undefined
          "
          :class="
            selectedCategory === cat.id
              ? cat.color
                ? 'shadow-sm'
                : 'bg-emerald-600 text-white shadow-sm'
              : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100'
          "
          @click="selectedCategory = cat.id"
        >
          {{ cat.name }}
        </button>
      </div>

      <!-- Product Grid -->
      <div class="mt-3 flex-1 overflow-y-auto pr-1">
        <div
          v-if="filteredProducts.length === 0"
          class="flex h-48 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center"
        >
          <p class="text-sm font-semibold text-slate-600">No matching souvenirs found</p>
          <p class="mt-1 text-xs text-slate-400">
            Try clearing your search or tap Sync Now to pull the latest catalog.
          </p>
        </div>

        <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
          <button
            v-for="product in filteredProducts"
            :key="product.id"
            type="button"
            class="group flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-3.5 text-left shadow-xs transition active:scale-[0.98] hover:border-emerald-500 hover:shadow-md"
            @click="tapProduct(product)"
          >
            <div>
              <div class="flex items-start justify-between gap-1">
                <span class="line-clamp-2 text-sm font-bold text-slate-900 group-hover:text-emerald-800">
                  {{ product.name }}
                </span>
                <span v-if="product.is_favorite" class="text-xs text-amber-500">★</span>
              </div>
              <p class="mt-1 font-mono text-[11px] text-slate-400">
                {{
                  product.variants.length === 1
                    ? product.variants[0]!.sku
                    : `${product.variants.length} variants`
                }}
              </p>
            </div>

            <div class="mt-4 flex items-end justify-between border-t border-slate-100 pt-2.5">
              <span class="text-sm font-extrabold text-emerald-700">
                {{ formatMoney(product.variants[0]!.price_cents, currency) }}
              </span>
              <span
                v-if="product.track_inventory && product.variants.length === 1"
                class="rounded-md px-1.5 py-0.5 text-[10px] font-bold"
                :class="
                  product.variants[0]!.stock_on_hand <= 0
                    ? 'bg-rose-100 text-rose-700'
                    : product.variants[0]!.stock_on_hand <=
                        product.variants[0]!.low_stock_threshold
                      ? 'bg-amber-100 text-amber-800'
                      : 'bg-slate-100 text-slate-600'
                "
              >
                {{ product.variants[0]!.stock_on_hand }} left
              </span>
            </div>
          </button>
        </div>
      </div>
    </section>

    <!-- Right Column: Active Cart & Checkout -->
    <aside
      class="flex flex-col border-t border-slate-200 bg-white lg:col-span-5 lg:border-t-0 lg:border-l xl:col-span-4"
    >
      <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
        <div>
          <h2 class="text-sm font-extrabold text-slate-900">
            Active Cart ({{ cartStore.itemCount }})
          </h2>
          <p class="text-[11px] text-slate-500">
            {{
              shiftStore.hasOpenShift
                ? 'Shift Open • Ready'
                : '⚠️ Shift Closed — Open shift to charge'
            }}
          </p>
        </div>
        <div class="flex items-center gap-1.5">
          <button
            v-if="cartStore.lastCompletedSale"
            type="button"
            class="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
            @click="activeReceipt = cartStore.lastCompletedSale"
          >
            🖨️ Last Receipt
          </button>
          <button
            v-if="!cartStore.isEmpty"
            type="button"
            class="rounded-lg bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700 hover:bg-rose-100"
            @click="requestClearCart"
          >
            Clear
          </button>
        </div>
      </div>

      <!-- Cart Line Items -->
      <div class="flex-1 space-y-2 overflow-y-auto p-4">
        <div
          v-if="cartStore.isEmpty"
          class="flex h-40 flex-col items-center justify-center text-center text-slate-400"
        >
          <p class="text-sm font-semibold">Cart is empty</p>
          <p class="text-xs">Tap an item or scan a barcode to begin</p>
        </div>

        <div
          v-for="(line, index) in cartStore.lines"
          :key="line.line_id"
          class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3"
        >
          <div class="flex items-start justify-between gap-2">
            <div>
              <p class="text-sm font-bold text-slate-900">{{ line.product_name }}</p>
              <p
                v-if="line.variant_name && line.variant_name !== 'Default'"
                class="text-xs text-slate-500"
              >
                {{ line.variant_name }}
              </p>
              <p class="text-xs text-slate-500">
                {{ formatMoney(line.unit_price_cents, currency) }} each
              </p>
            </div>
            <p class="text-sm font-extrabold text-slate-900">
              {{ formatMoney(cartStore.totals.lines[index]?.line_total_cents ?? 0, currency) }}
            </p>
          </div>

          <div class="mt-2.5 flex items-center justify-between">
            <div class="inline-flex items-center rounded-xl border border-slate-300 bg-white">
              <button
                type="button"
                class="px-3 py-1 text-sm font-bold text-slate-700 hover:bg-slate-100"
                @click="cartStore.updateQuantity(line.line_id, line.quantity - 1)"
              >
                −
              </button>
              <span class="min-w-[2rem] text-center text-xs font-extrabold">
                {{ line.quantity }}
              </span>
              <button
                type="button"
                class="px-3 py-1 text-sm font-bold text-slate-700 hover:bg-slate-100"
                @click="cartStore.updateQuantity(line.line_id, line.quantity + 1)"
              >
                +
              </button>
            </div>

            <div class="flex items-center gap-2">
              <button
                type="button"
                class="rounded-lg bg-white px-2 py-1 text-[11px] font-semibold text-emerald-700 ring-1 ring-slate-200 hover:bg-emerald-50"
                @click="openDiscountDialog(line.line_id)"
              >
                {{
                  (cartStore.totals.lines[index]?.discount_cents ?? 0) > 0
                    ? `-${formatMoney(cartStore.totals.lines[index]!.discount_cents, currency)}`
                    : '% Discount'
                }}
              </button>
              <button
                type="button"
                class="rounded-lg px-2 py-1 text-xs font-bold text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                @click="cartStore.removeLine(line.line_id)"
              >
                ✕
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Totals & Checkout Footer -->
      <div class="border-t border-slate-200 bg-slate-50 p-4">
        <div class="space-y-1 text-xs">
          <div class="flex justify-between text-slate-600">
            <span>Subtotal</span>
            <span>{{ formatMoney(cartStore.totals.subtotal_cents, currency) }}</span>
          </div>
          <div class="flex justify-between text-slate-600">
            <button
              type="button"
              class="font-semibold text-emerald-700 hover:underline"
              @click="openDiscountDialog(null)"
            >
              Discounts {{ cartStore.cartDiscountType ? '(Edit)' : '(+ Cart Discount)' }}
            </button>
            <span class="font-semibold text-emerald-700">
              -{{ formatMoney(cartStore.totals.discount_total_cents, currency) }}
            </span>
          </div>
          <div class="flex justify-between text-slate-600">
            <span>Tax ({{ catalogStore.shopSettings.tax_mode }})</span>
            <span>{{ formatMoney(cartStore.totals.tax_total_cents, currency) }}</span>
          </div>
          <div
            v-if="cartStore.totals.donation_cents > 0"
            class="flex justify-between text-emerald-800"
          >
            <span>Conservation Donation</span>
            <span>+{{ formatMoney(cartStore.totals.donation_cents, currency) }}</span>
          </div>
        </div>

        <button
          type="button"
          class="mt-3 flex w-full items-center justify-between rounded-2xl bg-emerald-600 px-5 py-4 text-white shadow-lg shadow-emerald-600/20 transition hover:bg-emerald-700 disabled:opacity-40"
          :disabled="cartStore.isEmpty"
          @click="openCheckout"
        >
          <span class="text-sm font-bold">
            {{ shiftStore.hasOpenShift ? 'Charge (F4)' : 'Open Shift & Charge' }}
          </span>
          <span class="text-lg font-extrabold">
            {{ formatMoney(cartStore.totals.grand_total_cents, currency) }}
          </span>
        </button>
      </div>
    </aside>

    <!-- Modals -->
    <VariantPickerModal
      v-if="pickerProduct"
      :product="pickerProduct"
      :currency="currency"
      @close="pickerProduct = null"
      @select="handleVariantPicked"
    />

    <CheckoutModal
      v-if="showCheckoutModal"
      @close="showCheckoutModal = false"
      @completed="handleSaleCompleted"
    />

    <ReceiptModal
      v-if="activeReceipt"
      :sale="activeReceipt"
      @close="activeReceipt = null"
    />

    <SupervisorPinModal
      v-if="pendingOverride"
      :action-label="pendingOverride.label"
      :action-code="pendingOverride.code"
      @close="pendingOverride = null"
      @approved="handleSupervisorApproved"
    />

    <!-- Custom Open-Price Item Modal -->
    <div
      v-if="showCustomItemModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
    >
      <div class="w-full max-w-sm rounded-2xl bg-white p-6 shadow-2xl">
        <h3 class="text-base font-bold text-slate-900">Add Custom / Open-Price Souvenir</h3>
        <div class="mt-3 space-y-3">
          <input
            v-model="customItemName"
            type="text"
            maxlength="150"
            placeholder="Item description (e.g. Handmade Basket)"
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
          />
          <input
            v-model="customItemPrice"
            type="text"
            inputmode="decimal"
            :placeholder="`Unit price (${currency})`"
            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold"
          />
          <p v-if="customItemError" class="text-xs text-rose-600">{{ customItemError }}</p>
        </div>
        <div class="mt-4 flex gap-2">
          <button
            type="button"
            class="flex-1 rounded-xl border border-slate-200 py-2 text-xs font-bold"
            @click="showCustomItemModal = false"
          >
            Cancel
          </button>
          <button
            type="button"
            class="flex-1 rounded-xl bg-emerald-600 py-2 text-xs font-bold text-white"
            @click="submitCustomItem"
          >
            Add to Cart
          </button>
        </div>
      </div>
    </div>

    <!-- Manual Discount Modal -->
    <div
      v-if="showCartDiscountModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
    >
      <div class="w-full max-w-sm rounded-2xl bg-white p-6 shadow-2xl">
        <h3 class="text-base font-bold text-slate-900">
          {{ discountTargetLineId ? 'Line Item Discount' : 'Cart-Wide Discount' }}
        </h3>
        <div class="mt-3 grid grid-cols-2 gap-2">
          <button
            type="button"
            class="rounded-xl border py-2 text-xs font-bold"
            :class="
              discountTypeDraft === 'percent'
                ? 'border-emerald-600 bg-emerald-600 text-white'
                : 'border-slate-200 bg-slate-50'
            "
            @click="discountTypeDraft = 'percent'"
          >
            Percentage (%)
          </button>
          <button
            type="button"
            class="rounded-xl border py-2 text-xs font-bold"
            :class="
              discountTypeDraft === 'fixed'
                ? 'border-emerald-600 bg-emerald-600 text-white'
                : 'border-slate-200 bg-slate-50'
            "
            @click="discountTypeDraft = 'fixed'"
          >
            Fixed ({{ currency }})
          </button>
        </div>
        <input
          v-model="discountValueInput"
          type="text"
          inputmode="decimal"
          :placeholder="discountTypeDraft === 'percent' ? 'e.g. 15' : 'e.g. 5.00'"
          class="mt-3 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base font-bold"
        />
        <p class="mt-1 text-[11px] text-slate-400">Enter 0 to remove discount.</p>
        <div class="mt-4 flex gap-2">
          <button
            type="button"
            class="flex-1 rounded-xl border border-slate-200 py-2.5 text-xs font-bold"
            @click="showCartDiscountModal = false"
          >
            Cancel
          </button>
          <button
            type="button"
            class="flex-1 rounded-xl bg-emerald-600 py-2.5 text-xs font-bold text-white"
            @click="applyDiscountDraft"
          >
            Apply
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
