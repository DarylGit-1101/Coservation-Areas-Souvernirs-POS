<script setup lang="ts">
import { computed } from 'vue'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import type { PaymentMethod } from '@/pos/types'
import type { LocalSaleRecord } from '@/sync/db'
import AppIcon from '@/ui/AppIcon.vue'
import BaseModal from '@/ui/BaseModal.vue'

const props = defineProps<{
  sale: LocalSaleRecord
}>()

const emit = defineEmits<{
  close: []
}>()

const authStore = useAuthStore()
const catalogStore = useCatalogStore()

const methodLabels: Record<PaymentMethod, string> = {
  cash: 'Cash',
  card: 'Card',
  qr_ewallet: 'QR / E-Wallet',
}

const formattedDate = computed(() => {
  try {
    return new Date(props.sale.sold_at).toLocaleString()
  } catch {
    return props.sale.sold_at
  }
})

function handlePrint(): void {
  window.print()
}
</script>

<template>
  <BaseModal
    title="Sale Completed"
    :subtitle="`Receipt ${sale.receipt_number}`"
    max-width="md"
    @close="emit('close')"
  >
    <!-- Change Due / Total Paid Callout -->
    <div class="border-b border-emerald-200 bg-emerald-50 px-5 py-4 text-center">
      <div v-if="sale.change_cents > 0">
        <p class="text-xs font-semibold text-emerald-800">Change Due to Customer</p>
        <p class="mt-0.5 font-mono text-3xl font-extrabold text-emerald-900">
          {{ formatMoney(sale.change_cents, sale.currency_code) }}
        </p>
      </div>
      <div v-else>
        <p class="text-xs font-semibold text-emerald-800">Total Paid</p>
        <p class="mt-0.5 font-mono text-2xl font-extrabold text-emerald-900">
          {{ formatMoney(sale.grand_total_cents, sale.currency_code) }}
        </p>
      </div>
    </div>

    <!-- Printable 80mm Thermal Receipt Preview (matches #printable-receipt in main.css) -->
    <div class="bg-slate-50 p-4">
      <div
        id="printable-receipt"
        class="mx-auto rounded-xl border border-dashed border-slate-300 bg-white p-4 font-mono text-xs text-slate-800"
      >
        <div class="border-b border-dashed border-slate-200 pb-3 text-center">
          <h3 class="font-sans text-sm font-bold text-slate-900">
            {{ catalogStore.shopSettings.shop_name }}
          </h3>
          <p
            v-if="catalogStore.shopSettings.receipt_header"
            class="mt-1 font-sans text-[11px] text-slate-500"
          >
            {{ catalogStore.shopSettings.receipt_header }}
          </p>
          <p class="mt-2 text-[11px] text-slate-500">Receipt: {{ sale.receipt_number }}</p>
          <p class="text-[11px] text-slate-500">{{ formattedDate }}</p>
          <p class="text-[11px] text-slate-500">
            Register: {{ authStore.boundDevice?.code ?? 'POS' }} • Staff:
            {{ authStore.user?.staff_id ?? '' }}
          </p>
        </div>

        <ul class="divide-y divide-dashed divide-slate-200 py-2">
          <li v-for="item in sale.items" :key="item.id" class="py-1.5">
            <div class="flex items-start justify-between gap-2">
              <span class="font-sans font-semibold text-slate-900">
                {{ item.quantity }}× {{ item.product_name_snapshot }}
              </span>
              <span class="shrink-0 font-semibold text-slate-900">
                {{ formatMoney(item.line_total_cents, sale.currency_code) }}
              </span>
            </div>
            <div class="flex justify-between text-[11px] text-slate-500">
              <span>
                {{
                  item.variant_name_snapshot && item.variant_name_snapshot !== 'Default'
                    ? item.variant_name_snapshot
                    : formatMoney(item.unit_price_cents, sale.currency_code) + ' ea'
                }}
              </span>
              <span v-if="item.discount_cents > 0">
                -{{ formatMoney(item.discount_cents, sale.currency_code) }}
              </span>
            </div>
          </li>
        </ul>

        <dl class="space-y-1 border-t border-dashed border-slate-200 pt-2.5 text-[11px]">
          <div class="flex justify-between">
            <dt class="text-slate-500">Subtotal</dt>
            <dd>{{ formatMoney(sale.subtotal_cents, sale.currency_code) }}</dd>
          </div>
          <div v-if="sale.discount_total_cents > 0" class="flex justify-between">
            <dt class="text-slate-500">Discount</dt>
            <dd>-{{ formatMoney(sale.discount_total_cents, sale.currency_code) }}</dd>
          </div>
          <div v-if="sale.tax_total_cents > 0" class="flex justify-between">
            <dt class="text-slate-500">Tax</dt>
            <dd>{{ formatMoney(sale.tax_total_cents, sale.currency_code) }}</dd>
          </div>
          <div v-if="sale.donation_cents > 0" class="flex justify-between text-emerald-700">
            <dt>Conservation Donation</dt>
            <dd>{{ formatMoney(sale.donation_cents, sale.currency_code) }}</dd>
          </div>
          <div
            class="flex justify-between border-t border-slate-200 pt-1.5 text-sm font-bold text-slate-900"
          >
            <dt>TOTAL</dt>
            <dd>{{ formatMoney(sale.grand_total_cents, sale.currency_code) }}</dd>
          </div>
        </dl>

        <dl
          v-if="sale.payments.length > 0"
          class="mt-2.5 space-y-1 border-t border-dashed border-slate-200 pt-2.5 text-[11px]"
        >
          <div
            v-for="payment in sale.payments"
            :key="payment.id"
            class="flex justify-between text-slate-600"
          >
            <dt>
              {{ methodLabels[payment.method] }}
              <span v-if="payment.reference">({{ payment.reference }})</span>
            </dt>
            <dd>
              {{ formatMoney(payment.tendered_cents ?? payment.amount_cents, sale.currency_code) }}
            </dd>
          </div>
          <div v-if="sale.change_cents > 0" class="flex justify-between font-semibold text-slate-900">
            <dt>Change</dt>
            <dd>{{ formatMoney(sale.change_cents, sale.currency_code) }}</dd>
          </div>
        </dl>

        <p
          v-if="catalogStore.shopSettings.receipt_footer"
          class="mt-3 border-t border-dashed border-slate-200 pt-2.5 text-center font-sans text-[11px] text-slate-500"
        >
          {{ catalogStore.shopSettings.receipt_footer }}
        </p>
      </div>
    </div>

    <template #footer>
      <div class="grid grid-cols-2 gap-2.5">
        <button
          type="button"
          class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white py-3 text-sm font-bold text-slate-800 transition hover:bg-slate-50"
          @click="handlePrint"
        >
          <AppIcon name="print" size="sm" />
          <span>Print Receipt</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-700 py-3 text-sm font-bold text-white transition hover:bg-emerald-800"
          @click="emit('close')"
        >
          <AppIcon name="add_shopping_cart" size="sm" />
          <span>New Sale</span>
        </button>
      </div>
    </template>
  </BaseModal>
</template>
