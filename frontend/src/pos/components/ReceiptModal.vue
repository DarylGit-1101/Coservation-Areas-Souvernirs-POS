<script setup lang="ts">
import { onMounted, ref } from 'vue'
import QRCode from 'qrcode'

import { useCatalogStore } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import type { LocalSaleRecord } from '@/sync/db'

const props = defineProps<{
  sale: LocalSaleRecord
}>()

const emit = defineEmits<{
  close: []
}>()

const catalogStore = useCatalogStore()
const qrDataUrl = ref<string | null>(null)

onMounted(async () => {
  try {
    const compactSummary = JSON.stringify({
      shop: catalogStore.shopSettings.shop_name,
      receipt: props.sale.receipt_number,
      date: props.sale.sold_at,
      total: formatMoney(props.sale.grand_total_cents, props.sale.currency_code),
      items: props.sale.items.map((i) => `${String(i.quantity)}x ${i.product_name_snapshot}`),
    })
    qrDataUrl.value = await QRCode.toDataURL(compactSummary, {
      width: 180,
      margin: 1,
    })
  } catch {
    qrDataUrl.value = null
  }
})

function triggerPrint(): void {
  window.print()
}
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
      <!-- Printable Receipt Container -->
      <div
        id="printable-receipt"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50/60 p-5 font-mono text-xs text-slate-900"
      >
        <div class="text-center">
          <p class="text-sm font-extrabold uppercase">
            {{ catalogStore.shopSettings.shop_name }}
          </p>
          <p v-if="catalogStore.shopSettings.receipt_header" class="mt-1 text-[11px] text-slate-600">
            {{ catalogStore.shopSettings.receipt_header }}
          </p>
          <p class="mt-2 text-[11px] text-slate-500">
            Receipt: {{ sale.receipt_number }}
          </p>
          <p class="text-[11px] text-slate-500">
            {{ new Date(sale.sold_at).toLocaleString() }}
          </p>
        </div>

        <div class="my-3 border-t border-dashed border-slate-300" />

        <div class="space-y-1.5">
          <div v-for="item in sale.items" :key="item.id">
            <div class="flex justify-between font-semibold">
              <span>
                {{ item.quantity }}x {{ item.product_name_snapshot }}
                <template v-if="item.variant_name_snapshot && item.variant_name_snapshot !== 'Default'">
                  ({{ item.variant_name_snapshot }})
                </template>
              </span>
              <span>{{ formatMoney(item.line_total_cents, sale.currency_code) }}</span>
            </div>
            <div
              v-if="item.discount_cents > 0"
              class="flex justify-between text-[11px] text-emerald-700"
            >
              <span>  Discount</span>
              <span>-{{ formatMoney(item.discount_cents, sale.currency_code) }}</span>
            </div>
          </div>
        </div>

        <div class="my-3 border-t border-dashed border-slate-300" />

        <div class="space-y-1">
          <div class="flex justify-between">
            <span>Subtotal</span>
            <span>{{ formatMoney(sale.subtotal_cents, sale.currency_code) }}</span>
          </div>
          <div v-if="sale.discount_total_cents > 0" class="flex justify-between">
            <span>Total Discounts</span>
            <span>-{{ formatMoney(sale.discount_total_cents, sale.currency_code) }}</span>
          </div>
          <div class="flex justify-between">
            <span>Tax ({{ sale.tax_mode }})</span>
            <span>{{ formatMoney(sale.tax_total_cents, sale.currency_code) }}</span>
          </div>
          <div v-if="sale.donation_cents > 0" class="flex justify-between">
            <span>Conservation Donation</span>
            <span>{{ formatMoney(sale.donation_cents, sale.currency_code) }}</span>
          </div>
          <div class="flex justify-between pt-1 text-sm font-extrabold">
            <span>GRAND TOTAL</span>
            <span>{{ formatMoney(sale.grand_total_cents, sale.currency_code) }}</span>
          </div>
        </div>

        <div class="my-3 border-t border-dashed border-slate-300" />

        <div class="space-y-1">
          <div v-for="p in sale.payments" :key="p.id" class="flex justify-between">
            <span class="uppercase">{{ p.method }}</span>
            <span>{{ formatMoney(p.tendered_cents ?? p.amount_cents, sale.currency_code) }}</span>
          </div>
          <div class="flex justify-between font-bold">
            <span>Change</span>
            <span>{{ formatMoney(sale.change_cents, sale.currency_code) }}</span>
          </div>
        </div>

        <!-- Paperless Digital Receipt QR Fallback -->
        <div v-if="qrDataUrl" class="mt-4 flex flex-col items-center">
          <img :src="qrDataUrl" alt="Digital Receipt QR" class="h-32 w-32 rounded-lg bg-white p-1" />
          <span class="mt-1 text-[10px] text-slate-500">Scan for paperless receipt copy</span>
        </div>

        <p
          v-if="catalogStore.shopSettings.receipt_footer"
          class="mt-3 text-center text-[11px] text-slate-600"
        >
          {{ catalogStore.shopSettings.receipt_footer }}
        </p>
      </div>

      <div class="mt-5 grid grid-cols-2 gap-3">
        <button
          type="button"
          class="rounded-xl border border-slate-300 bg-white py-3 text-sm font-bold text-slate-800 hover:bg-slate-50"
          @click="triggerPrint"
        >
          🖨️ Print Receipt
        </button>
        <button
          type="button"
          class="rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white hover:bg-emerald-700"
          @click="emit('close')"
        >
          Next Customer
        </button>
      </div>
    </div>
  </div>
</template>
