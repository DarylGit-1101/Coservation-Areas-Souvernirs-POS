<script setup lang="ts">
import { computed } from 'vue'

import { useCatalogStore, type ProductWithVariants } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import type { VariantRecord } from '@/sync/db'
import BaseModal from '@/ui/BaseModal.vue'

defineProps<{
  product: ProductWithVariants
}>()

const emit = defineEmits<{
  close: []
  select: [variant: VariantRecord]
}>()

const catalogStore = useCatalogStore()
const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')
</script>

<template>
  <BaseModal
    :title="product.name"
    subtitle="Select an option to add to the current sale"
    max-width="sm"
    @close="emit('close')"
  >
    <div class="space-y-2 p-4">
      <button
        v-for="variant in product.variants"
        :key="variant.id"
        type="button"
        class="flex w-full items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-left transition hover:border-emerald-500 hover:bg-emerald-50/40 active:scale-[0.99]"
        @click="emit('select', variant)"
      >
        <div class="min-w-0">
          <p class="truncate text-sm font-semibold text-slate-900">{{ variant.name }}</p>
          <p class="mt-0.5 font-mono text-[11px] text-slate-500">
            {{ variant.sku }}
            <template v-if="product.track_inventory">
              • {{ variant.stock_on_hand }} in stock
            </template>
          </p>
        </div>
        <span class="shrink-0 font-mono text-sm font-bold text-slate-900">
          {{ formatMoney(variant.price_cents, currencyCode) }}
        </span>
      </button>
    </div>
  </BaseModal>
</template>
