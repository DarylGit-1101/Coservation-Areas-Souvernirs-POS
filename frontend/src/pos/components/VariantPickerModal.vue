<script setup lang="ts">
import type { ProductWithVariants } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import type { VariantRecord } from '@/sync/db'

defineProps<{
  product: ProductWithVariants
  currency: string
}>()

const emit = defineEmits<{
  close: []
  select: [variant: VariantRecord]
}>()
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
      <div class="flex items-center justify-between">
        <div>
          <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">
            Select Variant
          </p>
          <h2 class="text-lg font-bold text-slate-900">{{ product.name }}</h2>
        </div>
        <button
          type="button"
          class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
          @click="emit('close')"
        >
          ✕
        </button>
      </div>

      <div class="mt-4 space-y-2.5 max-h-80 overflow-y-auto">
        <button
          v-for="variant in product.variants"
          :key="variant.id"
          type="button"
          class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-4 py-3.5 text-left transition active:scale-[0.99] hover:border-emerald-500 hover:bg-emerald-50/50"
          @click="emit('select', variant)"
        >
          <div>
            <p class="font-bold text-slate-900">{{ variant.name }}</p>
            <p class="font-mono text-xs text-slate-500">{{ variant.sku }}</p>
          </div>
          <div class="text-right">
            <p class="font-extrabold text-emerald-700">
              {{ formatMoney(variant.price_cents, currency) }}
            </p>
            <p
              v-if="product.track_inventory"
              class="text-xs font-medium"
              :class="
                variant.stock_on_hand <= 0
                  ? 'text-rose-600'
                  : variant.stock_on_hand <= variant.low_stock_threshold
                    ? 'text-amber-600'
                    : 'text-slate-500'
              "
            >
              Stock: {{ variant.stock_on_hand }}
            </p>
          </div>
        </button>
      </div>
    </div>
  </div>
</template>
