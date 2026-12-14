<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore, type ProductWithVariants } from '@/pos/catalogStore'
import DiscountModal, { type DiscountTarget } from '@/pos/components/DiscountModal.vue'
import PaymentModal from '@/pos/components/PaymentModal.vue'
import PinSwitchModal from '@/pos/components/PinSwitchModal.vue'
import PosCartPanel from '@/pos/components/PosCartPanel.vue'
import PosCatalogPanel from '@/pos/components/PosCatalogPanel.vue'
import PosTopBar from '@/pos/components/PosTopBar.vue'
import ReceiptModal from '@/pos/components/ReceiptModal.vue'
import VariantPickerModal from '@/pos/components/VariantPickerModal.vue'
import { formatBps, formatMoney } from '@/pos/money'
import type { LocalSaleRecord, ParkedCartLine, VariantRecord } from '@/sync/db'
import AppIcon from '@/ui/AppIcon.vue'
import { useToast } from '@/ui/useToast'

const router = useRouter()
const authStore = useAuthStore()
const cartStore = useCartStore()
const catalogStore = useCatalogStore()
const toast = useToast()

const showPinSwitch = ref(false)
const showPaymentModal = ref(false)
const activeReceiptSale = ref<LocalSaleRecord | null>(null)
const variantPickerProduct = ref<ProductWithVariants | null>(null)
const discountTarget = ref<DiscountTarget | null>(null)

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

const activeCartDiscountLabel = computed(() => {
  if (!cartStore.cartDiscountType || cartStore.cartDiscountValue <= 0) {
    return null
  }
  return cartStore.cartDiscountType === 'percent'
    ? `-${formatBps(cartStore.cartDiscountValue)}`
    : `-${formatMoney(cartStore.cartDiscountValue, currencyCode.value)}`
})

function handleSelectProduct(product: ProductWithVariants): void {
  if (product.variants.length === 1) {
    const onlyVariant = product.variants[0]
    if (onlyVariant) {
      cartStore.addVariant(onlyVariant, product, 1)
    }
    return
  }
  variantPickerProduct.value = product
}

function handleSelectVariant(variant: VariantRecord): void {
  if (!variantPickerProduct.value) {
    return
  }
  cartStore.addVariant(variant, variantPickerProduct.value, 1)
  variantPickerProduct.value = null
}

function handleCharge(): void {
  if (!cartStore.isEmpty) {
    showPaymentModal.value = true
  }
}

function handleSaleCompleted(sale: LocalSaleRecord): void {
  showPaymentModal.value = false
  activeReceiptSale.value = sale
}

function handleReprintLastReceipt(): void {
  if (cartStore.lastCompletedSale) {
    activeReceiptSale.value = cartStore.lastCompletedSale
  }
}

function handleOpenLineDiscount(line: ParkedCartLine): void {
  discountTarget.value = { scope: 'line', line }
}

function handleDiscountApplied(message: string): void {
  toast.success(message)
}

function handleSwitchedCashier(staffName: string): void {
  toast.success(`Switched cashier to ${staffName}`)
}

async function handleSignOut(): Promise<void> {
  await authStore.logout()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <div class="flex h-screen flex-col overflow-hidden bg-slate-100 text-slate-900">
    <PosTopBar
      @open-pin-switch="showPinSwitch = true"
      @open-end-day="router.push({ name: 'shift-close' })"
      @open-setup="router.push({ name: 'setup' })"
      @sign-out="handleSignOut"
    />

    <div class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-[1fr_372px]">
      <PosCatalogPanel @select-product="handleSelectProduct" />
      <PosCartPanel
        @charge="handleCharge"
        @reprint-last="handleReprintLastReceipt"
        @open-line-discount="handleOpenLineDiscount"
      >
        <template v-if="!cartStore.isEmpty" #tools>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition"
              :class="
                activeCartDiscountLabel
                  ? 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100'
                  : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
              "
              @click="discountTarget = { scope: 'cart' }"
            >
              <AppIcon name="percent" size="sm" />
              <span>
                {{
                  activeCartDiscountLabel
                    ? `Cart Discount ${activeCartDiscountLabel}`
                    : 'Add Discount'
                }}
              </span>
            </button>

            <button
              v-if="activeCartDiscountLabel"
              type="button"
              class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-rose-200 text-rose-600 transition hover:bg-rose-50"
              aria-label="Remove cart discount"
              title="Remove cart discount"
              @click="cartStore.setCartDiscount(null, 0)"
            >
              <AppIcon name="close" size="sm" />
            </button>
          </div>
        </template>
      </PosCartPanel>
    </div>

    <DiscountModal
      v-if="discountTarget"
      :target="discountTarget"
      @close="discountTarget = null"
      @applied="handleDiscountApplied"
    />

    <VariantPickerModal
      v-if="variantPickerProduct"
      :product="variantPickerProduct"
      @close="variantPickerProduct = null"
      @select="handleSelectVariant"
    />

    <PaymentModal
      v-if="showPaymentModal"
      @close="showPaymentModal = false"
      @completed="handleSaleCompleted"
    />

    <ReceiptModal
      v-if="activeReceiptSale"
      :sale="activeReceiptSale"
      @close="activeReceiptSale = null"
    />

    <PinSwitchModal
      v-if="showPinSwitch"
      @close="showPinSwitch = false"
      @switched="handleSwitchedCashier"
    />
  </div>
</template>
