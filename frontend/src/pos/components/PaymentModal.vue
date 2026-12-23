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
import AppIcon from '@/ui/AppIcon.vue'
import BaseAlert from '@/ui/BaseAlert.vue'
import BaseModal from '@/ui/BaseModal.vue'

const emit = defineEmits<{
  close: []
  completed: [sale: LocalSaleRecord]
}>()

const cartStore = useCartStore()
const catalogStore = useCatalogStore()
const initialDonationCents = cartStore.donationCents

interface AppliedTender extends CheckoutTenderDraft {
  id: string
}

const activeMethod = ref<PaymentMethod>('cash')
const amountInput = ref('')
const referenceInput = ref('')
const appliedTenders = ref<AppliedTender[]>([])
const submitting = ref(false)
const errorMessage = ref<string | null>(null)

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')
const grandTotalCents = computed(() => cartStore.totals.grand_total_cents)

const appliedTotalCents = computed(() =>
  appliedTenders.value.reduce((sum, t) => sum + t.amount_cents, 0),
)

const remainingDueCents = computed(() =>
  Math.max(0, grandTotalCents.value - appliedTotalCents.value),
)

const overAppliedCents = computed(() =>
  Math.max(0, appliedTotalCents.value - grandTotalCents.value),
)

const changeDueCents = computed(() => {
  if (appliedTotalCents.value < grandTotalCents.value || overAppliedCents.value > 0) {
    return 0
  }
  return appliedTenders.value.reduce((sum, t) => {
    if (t.method !== 'cash') return sum
    const tendered = t.tendered_cents ?? t.amount_cents
    return sum + Math.max(0, tendered - t.amount_cents)
  }, 0)
})

const quickCashOptions = computed(() => suggestQuickCashTenders(remainingDueCents.value))

const canComplete = computed(
  () =>
    !submitting.value &&
    overAppliedCents.value === 0 &&
    (grandTotalCents.value === 0 || appliedTotalCents.value === grandTotalCents.value),
)

const paymentMethods: { id: PaymentMethod; label: string; icon: string }[] = [
  { id: 'cash', label: 'Cash', icon: 'payments' },
  { id: 'card', label: 'Card', icon: 'credit_card' },
  { id: 'qr_ewallet', label: 'QR / E-Wallet', icon: 'qr_code_scanner' },
]

const methodLabels: Record<PaymentMethod, string> = {
  cash: 'Cash',
  card: 'Card',
  qr_ewallet: 'QR / E-Wallet',
}

watch(
  [remainingDueCents, activeMethod],
  ([remaining]) => {
    amountInput.value = remaining > 0 ? centsToDecimal(remaining) : ''
  },
  { immediate: true },
)

function addQuickCash(tenderedCents: number): void {
  if (remainingDueCents.value <= 0) {
    return
  }
  errorMessage.value = null
  const appliedAmount = Math.min(tenderedCents, remainingDueCents.value)
  appliedTenders.value.push({
    id: crypto.randomUUID(),
    method: 'cash',
    amount_cents: appliedAmount,
    tendered_cents: tenderedCents,
    reference: null,
  })
}

function handleAddTender(): void {
  errorMessage.value = null
  if (remainingDueCents.value <= 0) {
    return
  }

  let enteredCents: number
  try {
    enteredCents = decimalToCents(amountInput.value)
    if (enteredCents <= 0) {
      throw new Error('Enter an amount greater than zero.')
    }
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Enter a valid payment amount.'
    return
  }

  if (activeMethod.value !== 'cash' && enteredCents > remainingDueCents.value) {
    errorMessage.value = `${methodLabels[activeMethod.value]} payment cannot exceed remaining balance (${formatMoney(remainingDueCents.value, currencyCode.value)}).`
    return
  }

  const appliedAmount =
    activeMethod.value === 'cash' ? Math.min(enteredCents, remainingDueCents.value) : enteredCents

  appliedTenders.value.push({
    id: crypto.randomUUID(),
    method: activeMethod.value,
    amount_cents: appliedAmount,
    tendered_cents: activeMethod.value === 'cash' ? enteredCents : appliedAmount,
    reference:
      activeMethod.value !== 'cash' && referenceInput.value.trim()
        ? referenceInput.value.trim()
        : null,
  })

  referenceInput.value = ''
}

function removeTender(id: string): void {
  appliedTenders.value = appliedTenders.value.filter((t) => t.id !== id)
  errorMessage.value = null
}

function toggleRoundUpDonation(): void {
  if (cartStore.donationCents > 0) {
    cartStore.setDonation(0)
  } else {
    cartStore.applyRoundUpDonation(100)
    if (cartStore.donationCents === 0) {
      cartStore.setDonation(100)
    }
  }
}

function setPresetDonation(cents: number): void {
  cartStore.setDonation(cartStore.donationCents === cents ? 0 : cents)
}

function handleCancel(): void {
  cartStore.setDonation(initialDonationCents)
  emit('close')
}

async function handleCompleteSale(): Promise<void> {
  if (!canComplete.value) {
    return
  }

  submitting.value = true
  errorMessage.value = null

  try {
    const tendersPayload: CheckoutTenderDraft[] = appliedTenders.value.map((t) => ({
      method: t.method,
      amount_cents: t.amount_cents,
      tendered_cents: t.tendered_cents,
      reference: t.reference,
    }))
    const sale = await cartStore.completeCheckout(tendersPayload)
    emit('completed', sale)
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to complete sale.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <BaseModal
    title="Checkout & Payment"
    :subtitle="`${cartStore.itemCount} item(s) • Cash, Card, QR & Split Tender`"
    max-width="2xl"
    @close="handleCancel"
  >
    <div class="grid grid-cols-1 md:grid-cols-[248px_1fr]">
      <div
        class="space-y-4 border-b border-slate-200 bg-slate-50 p-4 md:border-b-0 md:border-r"
      >
        <div class="rounded-xl border border-slate-200 bg-white p-3.5 text-center shadow-2xs">
          <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
            {{ remainingDueCents > 0 ? 'Remaining Due' : 'Change Due' }}
          </p>
          <p
            class="mt-1 font-mono text-2xl font-extrabold"
            :class="remainingDueCents > 0 ? 'text-slate-900' : 'text-emerald-700'"
          >
            {{
              formatMoney(
                remainingDueCents > 0 ? remainingDueCents : changeDueCents,
                currencyCode,
              )
            }}
          </p>
          <p class="mt-1 text-[11px] text-slate-500">
            Total:
            <span class="font-mono font-semibold text-slate-700">
              {{ formatMoney(grandTotalCents, currencyCode) }}
            </span>
          </p>
        </div>

        <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3">
          <div class="flex items-center justify-between">
            <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-900">
              <AppIcon name="volunteer_activism" size="sm" class="text-emerald-700" />
              <span>Donation</span>
            </span>
            <span
              v-if="cartStore.donationCents > 0"
              class="font-mono text-xs font-bold text-emerald-700"
            >
              +{{ formatMoney(cartStore.donationCents, currencyCode) }}
            </span>
          </div>
          <div class="mt-2 flex flex-wrap gap-1.5">
            <button
              type="button"
              class="rounded-lg border px-2 py-1 text-[11px] font-semibold transition"
              :class="
                cartStore.donationCents > 0
                  ? 'border-emerald-700 bg-emerald-700 text-white'
                  : 'border-emerald-300 bg-white text-emerald-800 hover:bg-emerald-100'
              "
              @click="toggleRoundUpDonation"
            >
              {{ cartStore.donationCents > 0 ? 'Clear' : 'Round Up' }}
            </button>
            <button
              v-for="preset in [100, 200, 500]"
              :key="preset"
              type="button"
              class="rounded-lg border px-2 py-1 font-mono text-[11px] font-semibold transition"
              :class="
                cartStore.donationCents === preset
                  ? 'border-emerald-700 bg-emerald-700 text-white'
                  : 'border-emerald-200 bg-white text-emerald-800 hover:bg-emerald-100'
              "
              @click="setPresetDonation(preset)"
            >
              +{{ formatMoney(preset, currencyCode) }}
            </button>
          </div>
        </div>

        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
            Applied Payments
          </p>
          <p v-if="appliedTenders.length === 0" class="mt-1.5 text-xs text-slate-400">
            No payment added yet.
          </p>
          <ul v-else class="mt-2 space-y-1.5">
            <li
              v-for="tender in appliedTenders"
              :key="tender.id"
              class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs"
            >
              <div class="min-w-0">
                <span class="font-semibold text-slate-800">
                  {{ methodLabels[tender.method] }}
                </span>
                <span
                  v-if="
                    tender.method === 'cash' &&
                    tender.tendered_cents &&
                    tender.tendered_cents > tender.amount_cents
                  "
                  class="block font-mono text-[10px] text-slate-500"
                >
                  Tendered {{ formatMoney(tender.tendered_cents, currencyCode) }}
                </span>
                <span
                  v-else-if="tender.reference"
                  class="block truncate text-[10px] text-slate-500"
                >
                  Ref: {{ tender.reference }}
                </span>
              </div>
              <div class="flex items-center gap-1.5">
                <span class="font-mono font-bold text-slate-900">
                  {{ formatMoney(tender.amount_cents, currencyCode) }}
                </span>
                <button
                  type="button"
                  class="flex h-6 w-6 items-center justify-center rounded-md text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                  aria-label="Remove payment"
                  @click="removeTender(tender.id)"
                >
                  <AppIcon name="close" size="sm" />
                </button>
              </div>
            </li>
          </ul>
        </div>
      </div>

      <div class="space-y-4 p-5">
        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="method in paymentMethods"
            :key="method.id"
            type="button"
            class="inline-flex items-center justify-center gap-1.5 rounded-xl border py-2.5 text-xs font-bold transition"
            :class="
              activeMethod === method.id
                ? 'border-slate-900 bg-slate-900 text-white shadow-xs'
                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
            "
            @click="activeMethod = method.id"
          >
            <AppIcon :name="method.icon" size="sm" />
            <span>{{ method.label }}</span>
          </button>
        </div>

        <BaseAlert
          v-if="remainingDueCents === 0 && grandTotalCents > 0"
          tone="success"
          title="Payment Covered"
        >
          <template v-if="changeDueCents > 0">
            Return
            <strong class="font-mono">{{ formatMoney(changeDueCents, currencyCode) }}</strong>
            change to the customer.
          </template>
          <template v-else>Exact amount received. Complete the sale below.</template>
        </BaseAlert>

        <div v-else-if="remainingDueCents > 0" class="space-y-4">
          <div v-if="activeMethod === 'cash'">
            <p class="mb-2 text-xs font-medium text-slate-600">Quick Cash (1-Tap)</p>
            <div class="grid grid-cols-3 gap-2">
              <button
                v-for="(option, index) in quickCashOptions"
                :key="option"
                type="button"
                class="rounded-xl border border-emerald-200 bg-emerald-50/70 px-2.5 py-2.5 font-mono text-xs font-bold text-emerald-900 transition hover:bg-emerald-100 active:scale-95"
                @click="addQuickCash(option)"
              >
                {{ index === 0 ? 'Exact' : formatMoney(option, currencyCode) }}
              </button>
            </div>
          </div>

          <form class="space-y-3" @submit.prevent="handleAddTender">
            <div>
              <label for="tender-amount" class="block text-xs font-medium text-slate-700">
                {{
                  activeMethod === 'cash'
                    ? `Custom Cash Tendered (${currencyCode})`
                    : `${methodLabels[activeMethod]} Amount (${currencyCode})`
                }}
              </label>
              <div class="mt-1 flex gap-2">
                <input
                  id="tender-amount"
                  v-model="amountInput"
                  type="text"
                  inputmode="decimal"
                  placeholder="0.00"
                  class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 font-mono text-base font-bold text-slate-900 focus:border-emerald-600 focus:outline-none"
                />
                <button
                  type="submit"
                  class="shrink-0 rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-slate-800"
                >
                  Add
                </button>
              </div>
            </div>

            <div v-if="activeMethod !== 'cash'">
              <label for="tender-ref" class="block text-xs font-medium text-slate-700">
                Approval / Reference Code (Optional)
              </label>
              <input
                id="tender-ref"
                v-model="referenceInput"
                type="text"
                maxlength="100"
                placeholder="e.g. DuitNow / Terminal Auth #"
                class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none"
              />
            </div>
          </form>
        </div>

        <BaseAlert v-if="overAppliedCents > 0" tone="error">
          Applied payments exceed the updated total by
          {{ formatMoney(overAppliedCents, currencyCode) }}. Remove a payment or adjust donation.
        </BaseAlert>
        <BaseAlert v-else-if="errorMessage" tone="error">
          {{ errorMessage }}
        </BaseAlert>
      </div>
    </div>

    <template #footer>
      <div class="flex items-center gap-2.5">
        <button
          type="button"
          class="rounded-xl border border-slate-300 px-4 py-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
          @click="handleCancel"
        >
          Cancel
        </button>
        <button
          type="button"
          class="flex flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-700 py-3 text-sm font-bold text-white shadow-xs transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-40"
          :disabled="!canComplete"
          @click="handleCompleteSale"
        >
          <AppIcon name="check_circle" size="sm" />
          <span>
            {{
              submitting
                ? 'Completing Sale...'
                : `Complete Sale • ${formatMoney(grandTotalCents, currencyCode)}`
            }}
          </span>
        </button>
      </div>
    </template>
  </BaseModal>
</template>
