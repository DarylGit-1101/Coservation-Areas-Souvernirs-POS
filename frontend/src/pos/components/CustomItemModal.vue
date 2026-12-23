<script setup lang="ts">
import { computed, ref } from 'vue'

import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { decimalToCents, formatMoney } from '@/pos/money'
import AppIcon from '@/ui/AppIcon.vue'
import BaseAlert from '@/ui/BaseAlert.vue'
import BaseModal from '@/ui/BaseModal.vue'

const emit = defineEmits<{
  close: []
  added: [name: string]
}>()

const cartStore = useCartStore()
const catalogStore = useCatalogStore()

const itemName = ref('')
const priceInput = ref('')
const quantity = ref(1)
const errorMessage = ref<string | null>(null)

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

const parsedPriceCents = computed<number | null>(() => {
  if (!priceInput.value.trim()) {
    return null
  }
  try {
    const cents = decimalToCents(priceInput.value)
    return cents >= 0 ? cents : null
  } catch {
    return null
  }
})

const lineTotalCents = computed(() =>
  parsedPriceCents.value !== null ? parsedPriceCents.value * quantity.value : 0,
)

function handleSubmit(): void {
  errorMessage.value = null
  const cleanName = itemName.value.trim()
  if (!cleanName) {
    errorMessage.value = 'Enter an item name or description.'
    return
  }
  if (parsedPriceCents.value === null) {
    errorMessage.value = 'Enter a valid unit price (e.g. 15.00).'
    return
  }

  try {
    cartStore.addCustomItem(cleanName, parsedPriceCents.value, quantity.value, null)
    emit('added', cleanName)
    emit('close')
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to add custom item.'
  }
}
</script>

<template>
  <BaseModal
    title="Add Custom Item"
    subtitle="Open-price item for tours, donations, or unlisted souvenirs."
    max-width="sm"
    @close="emit('close')"
  >
    <form id="custom-item-form" class="space-y-4 p-5" @submit.prevent="handleSubmit">
      <div>
        <label for="custom-item-name" class="mb-1.5 block text-xs font-semibold text-slate-700">
          Item Description
        </label>
        <input
          id="custom-item-name"
          v-model="itemName"
          type="text"
          maxlength="150"
          placeholder="e.g. Guided Nature Walk Ticket"
          class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
        />
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label for="custom-item-price" class="mb-1.5 block text-xs font-semibold text-slate-700">
            Unit Price ({{ currencyCode }})
          </label>
          <input
            id="custom-item-price"
            v-model="priceInput"
            type="text"
            inputmode="decimal"
            placeholder="0.00"
            class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 font-mono text-base font-bold text-slate-900 outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
          />
        </div>

        <div>
          <span class="mb-1.5 block text-xs font-semibold text-slate-700">Quantity</span>
          <div class="flex h-[46px] items-center justify-between rounded-xl border border-slate-300 bg-white px-2">
            <button
              type="button"
              class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 disabled:opacity-40"
              :disabled="quantity <= 1"
              aria-label="Decrease quantity"
              @click="quantity = Math.max(1, quantity - 1)"
            >
              <AppIcon name="remove" size="sm" />
            </button>
            <span class="font-mono text-sm font-bold text-slate-900">{{ quantity }}</span>
            <button
              type="button"
              class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100"
              aria-label="Increase quantity"
              @click="quantity += 1"
            >
              <AppIcon name="add" size="sm" />
            </button>
          </div>
        </div>
      </div>

      <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs">
        <span class="font-medium text-slate-600">Line Subtotal</span>
        <span class="font-mono text-sm font-bold text-slate-900">
          {{ formatMoney(lineTotalCents, currencyCode) }}
        </span>
      </div>

      <BaseAlert v-if="errorMessage" tone="error">{{ errorMessage }}</BaseAlert>
    </form>

    <template #footer>
      <div class="flex items-center justify-end gap-2">
        <button
          type="button"
          class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
          @click="emit('close')"
        >
          Cancel
        </button>
        <button
          type="submit"
          form="custom-item-form"
          class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-800"
        >
          <AppIcon name="add_shopping_cart" size="sm" />
          <span>Add to Cart</span>
        </button>
      </div>
    </template>
  </BaseModal>
</template>
