<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { useCartStore, type CheckoutTenderDraft } from '@/pos/cartStore'
import { useCatalogStore } from '@/pos/catalogStore'
import {
  centsToDecimal,
  decimalToCents,
  formatMoney,
  suggestQuickCashTenders,
} from '@/pos/money'
import type { PaymentMethod } from '@/pos/types'
import type { LocalSaleRecord } from '@/sync/db'

const emit = defineEmits<{
  close: []
  completed: [sale: LocalSaleRecord]
}>()

const cartStore = useCartStore()
const catalogStore = useCatalogStore()

const tenders = ref<CheckoutTenderDraft[]>([])
const activeMethod = ref<PaymentMethod>('cash')
const amountInput = ref('')
const referenceInput = ref('')
const errorMessage = ref<string | null>(null)
const processing = ref(false)

const currency = computed(() => catalogStore.shopSettings.currency_code)

const paidSoFarCents = computed(() =>
  tenders.value.reduce((sum, t) => sum + t.amount_cents, 0),
)

const remainingDueCents = computed(() =>
  Math.max(0, cartStore.totals.grand_total_cents - paidSoFarCents.value),
)

const totalChangeCents = computed(() =>
  tenders.value.reduce((sum, t) => {
    const tendered = t.tendered_cents ?? t.amount_cents
    return sum + Math.max(0, tendered - t.amount_cents)
  }, 0),
)

const quickCashCents = computed(() => suggestQuickCashTenders(remainingDueCents.value))

watch(
  remainingDueCents,
  (rem) => {
    amountInput.value = centsToDecimal(rem)
  },
  { immediate: true },
)

function addTenderLine(overrideTenderedCents?: number): void {
  errorMessage.value = null
  if (remainingDueCents.value <= 0) {
    return
  }

  try {
    const enteredCents =
      overrideTenderedCents !== undefined
        ? overrideTenderedCents
        : decimalToCents(amountInput.value)

    if (enteredCents <= 0) {
      errorMessage.value = 'Payment amount must be greater than zero.'
      return
    }

    if (activeMethod.value === 'cash') {
      const appliedAmount = Math.min(enteredCents, remainingDueCents.value)
      tenders.value.push({
        method: 'cash',
        amount_cents: appliedAmount,
        tendered_cents: enteredCents,
        reference: null,
      })
    } else {
      if (enteredCents > remainingDueCents.value) {
        errorMessage.value = 'Card / QR payment cannot exceed remaining balance due.'
        return
      }
      tenders.value.push({
        method: activeMethod.value,
        amount_cents: enteredCents,
        tendered_cents: enteredCents,
        reference: referenceInput.value.trim() || null,
      })
      referenceInput.value = ''
    }
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Invalid tender amount.'
  }
}

function removeTender(index: number): void {
  tenders.value.splice(index, 1)
}

async function handleQuickExactFinish(method: PaymentMethod, tenderedCents?: number): Promise<void> {
  if (remainingDueCents.value > 0) {
    activeMethod.value = method
    addTenderLine(tenderedCents ?? remainingDueCents.value)
  }
  if (remainingDueCents.value === 0) {
    await finalizeSale()
  }
}

async function finalizeSale(): Promise<void> {
  if (remainingDueCents.value > 0) {
    errorMessage.value = 'Remaining balance must be paid before completing sale.'
    return
  }

  processing.value = true
  errorMessage.value = null
  try {
    const completed = await cartStore.completeCheckout(tenders.value)
    emit('completed', completed)
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Failed to complete sale.'
  } finally {
    processing.value = false
  }
}
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-xl rounded-3xl bg-white p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
      <div class="flex items-center justify-between border-b border-slate-100 pb-4">
        <div>
          <h2 class="text-xl font-extrabold text-slate-900">Checkout &amp; Payment</h2>
          <p class="text-xs text-slate-500">Split or single tender • Works 100% offline</p>
        </div>
        <button
          type="button"
          class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
          @click="emit('close')"
        >
          ✕
        </button>
      </div>

      <!-- Conservation Donation / Round-up Prompt -->
      <div class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <p class="text-xs font-bold text-emerald-900">🌿 Wildlife Conservation Donation</p>
            <p class="text-[11px] text-emerald-700">
              Current donation: {{ formatMoney(cartStore.donationCents, currency) }}
            </p>
          </div>
          <div class="flex flex-wrap gap-1.5">
            <button
              type="button"
              class="rounded-lg bg-white px-2.5 py-1 text-xs font-bold text-emerald-800 shadow-xs ring-1 ring-emerald-300 hover:bg-emerald-100"
              :disabled="tenders.length > 0"
              @click="cartStore.applyRoundUpDonation(100)"
            >
              Round Up
            </button>
            <button
              v-for="donCents in [100, 500, 0]"
              :key="donCents"
              type="button"
              class="rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100 disabled:opacity-40"
              :disabled="tenders.length > 0"
              @click="cartStore.setDonation(donCents)"
            >
              {{ donCents === 0 ? 'None' : `+${formatMoney(donCents, currency)}` }}
            </button>
          </div>
        </div>
      </div>

      <!-- Summary Banner -->
      <div class="mt-4 grid grid-cols-3 gap-3 rounded-2xl bg-slate-900 p-4 text-white">
        <div>
          <p class="text-[11px] uppercase tracking-wider text-slate-400">Grand Total</p>
          <p class="text-lg font-extrabold">
            {{ formatMoney(cartStore.totals.grand_total_cents, currency) }}
          </p>
        </div>
        <div>
          <p class="text-[11px] uppercase tracking-wider text-slate-400">Remaining Due</p>
          <p
            class="text-lg font-extrabold"
            :class="remainingDueCents > 0 ? 'text-amber-300' : 'text-emerald-400'"
          >
            {{ formatMoney(remainingDueCents, currency) }}
          </p>
        </div>
        <div>
          <p class="text-[11px] uppercase tracking-wider text-slate-400">Change Due</p>
          <p class="text-lg font-extrabold text-sky-300">
            {{ formatMoney(totalChangeCents, currency) }}
          </p>
        </div>
      </div>

      <!-- Smart 1-Tap Quick Cash Buttons -->
      <div v-if="remainingDueCents > 0" class="mt-4">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
          1-Tap Quick Checkout
        </p>
        <div class="mt-2 flex flex-wrap gap-2">
          <button
            v-for="tenderCents in quickCashCents"
            :key="tenderCents"
            type="button"
            class="rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-extrabold text-emerald-900 transition hover:bg-emerald-100"
            @click="handleQuickExactFinish('cash', tenderCents)"
          >
            Cash {{ formatMoney(tenderCents, currency) }}
          </button>
          <button
            type="button"
            class="rounded-xl border border-indigo-300 bg-indigo-50 px-3.5 py-2 text-xs font-extrabold text-indigo-900 transition hover:bg-indigo-100"
            @click="handleQuickExactFinish('qr_ewallet')"
          >
            Exact QR / E-Wallet
          </button>
          <button
            type="button"
            class="rounded-xl border border-sky-300 bg-sky-50 px-3.5 py-2 text-xs font-extrabold text-sky-900 transition hover:bg-sky-100"
            @click="handleQuickExactFinish('card')"
          >
            Exact Card
          </button>
        </div>
      </div>

      <!-- Custom / Split Tender Builder -->
      <div v-if="remainingDueCents > 0" class="mt-5 rounded-2xl border border-slate-200 p-4">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">
          Split / Custom Tender
        </p>
        <div class="mt-2 grid grid-cols-3 gap-2">
          <button
            v-for="m in [
              { id: 'cash' as const, label: '💵 Cash' },
              { id: 'card' as const, label: '💳 Card' },
              { id: 'qr_ewallet' as const, label: '📱 QR / E-Wallet' },
            ]"
            :key="m.id"
            type="button"
            class="rounded-xl border py-2.5 text-xs font-bold transition"
            :class="
              activeMethod === m.id
                ? 'border-emerald-600 bg-emerald-600 text-white'
                : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'
            "
            @click="activeMethod = m.id"
          >
            {{ m.label }}
          </button>
        </div>

        <div class="mt-3 flex gap-2">
          <input
            v-model="amountInput"
            type="text"
            inputmode="decimal"
            placeholder="0.00"
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-base font-bold text-slate-900 focus:border-emerald-600 focus:outline-none"
          />
          <input
            v-if="activeMethod !== 'cash'"
            v-model="referenceInput"
            type="text"
            maxlength="100"
            placeholder="Approval / Ref #"
            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none"
          />
          <button
            type="button"
            class="shrink-0 rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800"
            @click="addTenderLine()"
          >
            Add Tender
          </button>
        </div>
      </div>

      <!-- Applied Tenders List -->
      <div v-if="tenders.length > 0" class="mt-4 space-y-2">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Applied Payments</p>
        <div
          v-for="(t, idx) in tenders"
          :key="idx"
          class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2 text-sm"
        >
          <div>
            <span class="font-bold uppercase text-slate-800">{{ t.method }}</span>
            <span v-if="t.reference" class="ml-2 font-mono text-xs text-slate-500">
              ({{ t.reference }})
            </span>
            <span
              v-if="t.tendered_cents && t.tendered_cents > t.amount_cents"
              class="ml-2 text-xs text-slate-500"
            >
              Tendered {{ formatMoney(t.tendered_cents, currency) }}
            </span>
          </div>
          <div class="flex items-center gap-3">
            <span class="font-bold text-slate-900">{{
              formatMoney(t.amount_cents, currency)
            }}</span>
            <button
              type="button"
              class="text-xs font-bold text-rose-600 hover:underline"
              @click="removeTender(idx)"
            >
              Remove
            </button>
          </div>
        </div>
      </div>

      <p
        v-if="errorMessage"
        class="mt-3 rounded-xl bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"
      >
        {{ errorMessage }}
      </p>

      <button
        type="button"
        class="mt-5 w-full rounded-2xl bg-emerald-600 py-3.5 text-base font-extrabold text-white shadow-lg shadow-emerald-600/25 transition hover:bg-emerald-700 disabled:opacity-40"
        :disabled="remainingDueCents > 0 || processing"
        @click="finalizeSale"
      >
        {{
          processing
            ? 'Recording Sale…'
            : cartStore.totals.grand_total_cents === 0
              ? 'Complete Complimentary Sale'
              : 'Complete Sale & Issue Receipt'
        }}
      </button>
    </div>
  </div>
</template>
