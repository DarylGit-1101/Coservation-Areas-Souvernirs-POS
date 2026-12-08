<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCartStore } from '@/pos/cartStore'
import type { ProductWithVariants } from '@/pos/catalogStore'
import PaymentModal from '@/pos/components/PaymentModal.vue'
import PinSwitchModal from '@/pos/components/PinSwitchModal.vue'
import PosCartPanel from '@/pos/components/PosCartPanel.vue'
import PosCatalogPanel from '@/pos/components/PosCatalogPanel.vue'
import PosTopBar from '@/pos/components/PosTopBar.vue'
import ReceiptModal from '@/pos/components/ReceiptModal.vue'
import VariantPickerModal from '@/pos/components/VariantPickerModal.vue'
import type { LocalSaleRecord, VariantRecord } from '@/sync/db'
import { useToast } from '@/ui/useToast'

const router = useRouter()
const authStore = useAuthStore()
const cartStore = useCartStore()
const toast = useToast()

const showPinSwitch = ref(false)
const showPaymentModal = ref(false)
const activeReceiptSale = ref<LocalSaleRecord | null>(null)
const variantPickerProduct = ref<ProductWithVariants | null>(null)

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
      <PosCartPanel @charge="handleCharge" @reprint-last="handleReprintLastReceipt" />
    </div>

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
