<script setup lang="ts">
import { computed } from 'vue'

import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { formatBps, formatMoney } from '@/pos/money'
import type { ParkedCartLine } from '@/sync/db'
import AppIcon from '@/ui/AppIcon.vue'

const emit = defineEmits<{
  charge: []
  reprintLast: []
  openLineDiscount: [line: ParkedCartLine]
}>()

const cartStore = useCartStore()
const catalogStore = useCatalogStore()

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

function formatLineDiscountBadge(line: ParkedCartLine): string | null {
  if (!line.discount_type || line.discount_value <= 0) {
    return null
  }
  return line.discount_type === 'percent'
    ? `-${formatBps(line.discount_value)}`
    : `-${formatMoney(line.discount_value, currencyCode.value)}`
}
</script>

<template>
  <aside class="flex min-h-0 flex-col bg-white">
    <div class="flex shrink-0 items-center justify-between border-b border-slate-200 px-4 py-3">
      <div class="flex items-center gap-2">
        <AppIcon name="shopping_bag" size="sm" class="text-emerald-700" />
        <h2 class="text-sm font-bold text-slate-900">Current Sale</h2>
        <span
          class="rounded-full bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700"
        >
          {{ cartStore.itemCount }}
        </span>
      </div>

      <div class="flex items-center gap-1.5">
        <button
          v-if="cartStore.lastCompletedSale"
          type="button"
          class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-medium text-slate-600 transition hover:bg-slate-100"
          title="View or reprint last completed receipt"
          @click="emit('reprintLast')"
        >
          <AppIcon name="receipt_long" size="sm" />
          <span>Last Receipt</span>
        </button>

        <button
          v-if="!cartStore.isEmpty"
          type="button"
          class="inline-flex items-center gap-0.5 rounded-lg px-2 py-1 text-xs font-medium text-rose-600 transition hover:bg-rose-50 hover:text-rose-700"
          @click="cartStore.clearCart()"
        >
          <AppIcon name="delete_sweep" size="sm" />
          <span>Clear</span>
        </button>
      </div>
    </div>

    <div class="min-h-0 flex-1 overflow-y-auto p-3">
      <div
        v-if="cartStore.isEmpty"
        class="flex h-full min-h-40 flex-col items-center justify-center text-center"
      >
        <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
          <AppIcon name="point_of_sale" />
        </div>
        <p class="mt-2.5 text-sm font-semibold text-slate-600">Cart is empty</p>
        <p class="mt-1 max-w-[220px] text-xs text-slate-400">
          Tap a souvenir on the left or scan a barcode to start a sale.
        </p>
      </div>

      <ul v-else class="space-y-2">
        <li
          v-for="(line, idx) in cartStore.lines"
          :key="line.line_id"
          class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 transition hover:border-slate-300"
        >
          <button
            type="button"
            class="flex w-full items-start justify-between gap-2 text-left"
            title="Tap to apply or edit item discount"
            @click="emit('openLineDiscount', line)"
          >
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

            <div class="shrink-0 text-right">
              <span class="block font-mono text-sm font-bold text-slate-900">
                {{
                  formatMoney(
                    cartStore.totals.lines[idx]?.line_total_cents ??
                      line.unit_price_cents * line.quantity,
                    currencyCode,
                  )
                }}
              </span>
              <span
                v-if="(cartStore.totals.lines[idx]?.discount_cents ?? 0) > 0"
                class="block font-mono text-[10px] text-slate-400 line-through"
              >
                {{ formatMoney(line.unit_price_cents * line.quantity, currencyCode) }}
              </span>
            </div>
          </button>

          <div class="mt-2.5 flex items-center justify-between">
            <button
              type="button"
              class="flex items-center gap-1.5 text-left"
              title="Tap to apply or edit item discount"
              @click="emit('openLineDiscount', line)"
            >
              <span class="font-mono text-xs text-slate-500">
                {{ formatMoney(line.unit_price_cents, currencyCode) }} ea
              </span>
              <span
                v-if="formatLineDiscountBadge(line)"
                class="rounded-md bg-rose-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-rose-700"
              >
                {{ formatLineDiscountBadge(line) }}
              </span>
            </button>

            <div class="flex items-center gap-1.5">
              <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 transition hover:bg-slate-100 active:scale-95"
                :aria-label="line.quantity === 1 ? `Remove ${line.product_name}` : `Decrease ${line.product_name}`"
                @click="cartStore.updateQuantity(line.line_id, line.quantity - 1)"
              >
                <AppIcon :name="line.quantity === 1 ? 'delete' : 'remove'" size="sm" />
              </button>
              <span class="w-7 text-center font-mono text-xs font-bold text-slate-900">
                {{ line.quantity }}
              </span>
              <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 transition hover:bg-slate-100 active:scale-95"
                :aria-label="`Increase ${line.product_name}`"
                @click="cartStore.updateQuantity(line.line_id, line.quantity + 1)"
              >
                <AppIcon name="add" size="sm" />
              </button>
            </div>
          </div>
        </li>
      </ul>
    </div>

    <div v-if="$slots.tools" class="shrink-0 border-t border-slate-200 bg-white px-4 py-2.5">
      <slot name="tools" />
    </div>

    <div class="shrink-0 space-y-3 border-t border-slate-200 bg-slate-50 p-4">
      <dl class="space-y-1.5 text-xs">
        <div class="flex items-center justify-between text-slate-600">
          <dt>Subtotal</dt>
          <dd class="font-mono font-semibold text-slate-800">
            {{ formatMoney(cartStore.totals.subtotal_cents, currencyCode) }}
          </dd>
        </div>

        <div
          v-if="cartStore.totals.discount_total_cents > 0"
          class="flex items-center justify-between text-rose-700"
        >
          <dt>Discount</dt>
          <dd class="font-mono font-semibold">
            -{{ formatMoney(cartStore.totals.discount_total_cents, currencyCode) }}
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
          v-if="cartStore.totals.donation_cents > 0"
          class="flex items-center justify-between text-emerald-700"
        >
          <dt>Conservation Donation</dt>
          <dd class="font-mono font-semibold">
            +{{ formatMoney(cartStore.totals.donation_cents, currencyCode) }}
          </dd>
        </div>

        <div
          class="flex items-center justify-between border-t border-slate-200 pt-2 text-base font-bold text-slate-900"
        >
          <dt>Total</dt>
          <dd class="font-mono text-lg">
            {{ formatMoney(cartStore.totals.grand_total_cents, currencyCode) }}
          </dd>
        </div>
      </dl>

      <button
        type="button"
        class="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 py-3.5 text-sm font-bold text-white shadow-xs transition hover:bg-emerald-800 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-40"
        :disabled="cartStore.isEmpty"
        @click="emit('charge')"
      >
        <AppIcon name="payments" size="sm" />
        <span>Charge {{ formatMoney(cartStore.totals.grand_total_cents, currencyCode) }}</span>
      </button>
    </div>
  </aside>
</template>
