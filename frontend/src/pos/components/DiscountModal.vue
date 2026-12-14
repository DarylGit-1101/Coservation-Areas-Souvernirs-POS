<script setup lang="ts">
import { computed, ref } from 'vue'

import { useAuthStore } from '@/pos/authStore'
import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { centsToDecimal, decimalToCents, formatBps, formatMoney } from '@/pos/money'
import { BPS_DENOMINATOR, roundHalfUpDiv } from '@/pos/pricingCalculator'
import type { DiscountType } from '@/pos/types'
import type { ParkedCartLine } from '@/sync/db'
import AppIcon from '@/ui/AppIcon.vue'
import BaseAlert from '@/ui/BaseAlert.vue'
import BaseModal from '@/ui/BaseModal.vue'

export type DiscountTarget =
  | { scope: 'cart' }
  | { scope: 'line'; line: ParkedCartLine }

const PERCENT_PRESETS_BPS = [500, 1000, 1500, 2000]

const props = defineProps<{
  target: DiscountTarget
}>()

const emit = defineEmits<{
  close: []
  applied: [message: string]
}>()

const authStore = useAuthStore()
const cartStore = useCartStore()
const catalogStore = useCatalogStore()

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

const currentType = computed<DiscountType | null>(() =>
  props.target.scope === 'cart' ? cartStore.cartDiscountType : props.target.line.discount_type,
)
const currentValue = computed<number>(() =>
  props.target.scope === 'cart' ? cartStore.cartDiscountValue : props.target.line.discount_value,
)
const hasExistingDiscount = computed(() => currentType.value !== null && currentValue.value > 0)

function bpsToPercentInput(bps: number): string {
  if (bps <= 0) return ''
  const whole = Math.trunc(bps / 100)
  const frac = bps % 100
  return frac === 0 ? String(whole) : `${whole}.${String(frac).padStart(2, '0').replace(/0$/, '')}`
}

function parsePercentToBps(raw: string): number | null {
  const trimmed = raw.trim()
  if (!trimmed) return 0
  const match = /^(\d{1,3})(?:\.(\d{1,2}))?$/.exec(trimmed)
  if (!match) return null
  const bps = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'))
  return bps <= BPS_DENOMINATOR ? bps : null
}

function computeDiscount(base: number, type: DiscountType, value: number): number {
  if (value <= 0 || base <= 0) return 0
  return type === 'fixed'
    ? Math.min(value, base)
    : Math.min(roundHalfUpDiv(base * value, BPS_DENOMINATOR), base)
}

const discountType = ref<DiscountType>(currentType.value ?? 'percent')
const rawInput = ref<string>(
  currentValue.value > 0
    ? discountType.value === 'percent'
      ? bpsToPercentInput(currentValue.value)
      : centsToDecimal(currentValue.value)
    : '',
)
const errorMessage = ref<string | null>(null)
const awaitingPin = ref(false)
const pinInput = ref('')
const verifyingPin = ref(false)

const modalTitle = computed(() =>
  props.target.scope === 'cart' ? 'Cart Discount' : 'Item Discount',
)

const modalSubtitle = computed(() => {
  if (props.target.scope === 'cart') {
    return 'Applied proportionally across all items in the current sale.'
  }
  const { line } = props.target
  return line.variant_name && line.variant_name !== 'Default'
    ? `${line.product_name} (${line.variant_name})`
    : line.product_name
})

const baseCents = computed(() => {
  if (props.target.scope === 'line') {
    return props.target.line.unit_price_cents * props.target.line.quantity
  }
  return cartStore.lines.reduce((sum, line) => {
    const sub = line.unit_price_cents * line.quantity
    const itemDisc = line.discount_type ? computeDiscount(sub, line.discount_type, line.discount_value) : 0
    return sum + (sub - itemDisc)
  }, 0)
})

const parsedValue = computed<number | null>(() => {
  if (discountType.value === 'percent') return parsePercentToBps(rawInput.value)
  if (!rawInput.value.trim()) return 0
  try {
    const cents = decimalToCents(rawInput.value)
    return cents >= 0 ? cents : null
  } catch {
    return null
  }
})

const previewDiscountCents = computed(() =>
  parsedValue.value !== null
    ? computeDiscount(baseCents.value, discountType.value, parsedValue.value)
    : 0,
)
const previewAfterCents = computed(() => Math.max(0, baseCents.value - previewDiscountCents.value))

function switchType(nextType: DiscountType): void {
  if (discountType.value === nextType) return
  discountType.value = nextType
  rawInput.value = ''
  errorMessage.value = null
}

function selectPresetBps(bps: number): void {
  discountType.value = 'percent'
  rawInput.value = bpsToPercentInput(bps)
  errorMessage.value = null
}

function commitDiscount(type: DiscountType | null, value: number): void {
  const isCart = props.target.scope === 'cart'
  if (isCart) {
    cartStore.setCartDiscount(type, value)
  } else {
    cartStore.setLineDiscount(props.target.line.line_id, type, value)
  }

  if (!type || value <= 0) {
    emit('applied', isCart ? 'Cart discount removed' : `Removed discount on ${props.target.line.product_name}`)
  } else {
    const label = type === 'percent' ? formatBps(value) : formatMoney(value, currencyCode.value)
    emit(
      'applied',
      isCart
        ? `Cart discount applied (-${label})`
        : `Discount applied to ${props.target.line.product_name} (-${label})`,
    )
  }
  emit('close')
}

function handleApply(): void {
  errorMessage.value = null
  const val = parsedValue.value

  if (val === null) {
    errorMessage.value =
      discountType.value === 'percent'
        ? 'Enter a valid percentage between 0 and 100.'
        : `Enter a valid ${currencyCode.value} amount.`
    return
  }

  if (val === 0) {
    commitDiscount(null, 0)
    return
  }

  if (authStore.canOverridePin) {
    commitDiscount(discountType.value, val)
    return
  }

  pinInput.value = ''
  awaitingPin.value = true
}

async function handleVerifyPin(): Promise<void> {
  if (pinInput.value.length < 4 || pinInput.value.length > 6) {
    errorMessage.value = 'Enter a 4 to 6 digit Supervisor or Admin PIN.'
    return
  }

  const val = parsedValue.value
  if (val === null || val <= 0) {
    awaitingPin.value = false
    return
  }

  verifyingPin.value = true
  errorMessage.value = null

  try {
    const action = props.target.scope === 'cart' ? 'cart_discount' : 'line_discount'
    const res = await authStore.verifySupervisorPin(pinInput.value, action)
    if (!res.approved) {
      errorMessage.value = 'PIN override was not approved.'
      return
    }
    commitDiscount(discountType.value, val)
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to verify Supervisor PIN.'
  } finally {
    verifyingPin.value = false
  }
}
</script>

<template>
  <BaseModal :title="modalTitle" :subtitle="modalSubtitle" max-width="sm" @close="emit('close')">
    <div v-if="!awaitingPin" class="space-y-4 p-5">
      <div class="grid grid-cols-2 gap-1.5 rounded-xl bg-slate-100 p-1">
        <button
          type="button"
          class="rounded-lg py-2 text-xs font-bold transition"
          :class="discountType === 'percent' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
          @click="switchType('percent')"
        >
          Percentage (%)
        </button>
        <button
          type="button"
          class="rounded-lg py-2 text-xs font-bold transition"
          :class="discountType === 'fixed' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
          @click="switchType('fixed')"
        >
          Fixed ({{ currencyCode }})
        </button>
      </div>

      <div v-if="discountType === 'percent'" class="grid grid-cols-4 gap-2">
        <button
          v-for="preset in PERCENT_PRESETS_BPS"
          :key="preset"
          type="button"
          class="rounded-xl border py-2 font-mono text-xs font-bold transition active:scale-95"
          :class="parsedValue === preset ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
          @click="selectPresetBps(preset)"
        >
          {{ preset / 100 }}%
        </button>
      </div>

      <div>
        <label class="mb-1.5 block text-xs font-semibold text-slate-700">
          {{ discountType === 'percent' ? 'Discount Percentage' : `Discount Amount (${currencyCode})` }}
        </label>
        <div class="relative">
          <input
            v-model="rawInput"
            type="text"
            inputmode="decimal"
            :placeholder="discountType === 'percent' ? 'e.g. 10' : 'e.g. 5.00'"
            class="w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-3.5 pr-12 font-mono text-base font-bold text-slate-900 outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
            @keydown.enter.prevent="handleApply"
          />
          <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 font-mono text-xs font-bold text-slate-400">
            {{ discountType === 'percent' ? '%' : currencyCode }}
          </span>
        </div>
      </div>

      <dl class="space-y-1.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
        <div class="flex items-center justify-between text-slate-600">
          <dt>Base Amount</dt>
          <dd class="font-mono font-semibold text-slate-800">{{ formatMoney(baseCents, currencyCode) }}</dd>
        </div>
        <div class="flex items-center justify-between text-rose-700">
          <dt>Discount</dt>
          <dd class="font-mono font-bold">-{{ formatMoney(previewDiscountCents, currencyCode) }}</dd>
        </div>
        <div class="flex items-center justify-between border-t border-slate-200 pt-1.5 text-sm font-bold text-slate-900">
          <dt>After Discount</dt>
          <dd class="font-mono">{{ formatMoney(previewAfterCents, currencyCode) }}</dd>
        </div>
      </dl>

      <BaseAlert v-if="errorMessage" variant="error">{{ errorMessage }}</BaseAlert>
    </div>

    <div v-else class="space-y-4 p-5">
      <div class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
        <AppIcon name="admin_panel_settings" size="sm" class="mt-0.5 shrink-0 text-amber-700" />
        <p>
          Supervisor or Admin PIN is required to apply a
          <strong class="font-mono">-{{ formatMoney(previewDiscountCents, currencyCode) }}</strong>
          discount.
        </p>
      </div>

      <div>
        <label class="mb-1.5 block text-xs font-semibold text-slate-700">Supervisor / Admin PIN</label>
        <input
          v-model="pinInput"
          type="password"
          inputmode="numeric"
          maxlength="6"
          placeholder="4–6 digit PIN"
          autocomplete="off"
          class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-center font-mono text-lg font-bold tracking-[0.35em] text-slate-900 outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
          @keydown.enter.prevent="handleVerifyPin"
        />
      </div>

      <BaseAlert v-if="errorMessage" variant="error">{{ errorMessage }}</BaseAlert>
    </div>

    <template #footer>
      <div v-if="!awaitingPin" class="flex items-center justify-between gap-2">
        <button
          v-if="hasExistingDiscount"
          type="button"
          class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-50"
          @click="commitDiscount(null, 0)"
        >
          Remove
        </button>
        <div v-else />

        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-100"
            @click="emit('close')"
          >
            Cancel
          </button>
          <button
            type="button"
            class="rounded-xl bg-emerald-700 px-4 py-2 text-xs font-bold text-white transition hover:bg-emerald-800 disabled:opacity-40"
            :disabled="parsedValue === null"
            @click="handleApply"
          >
            {{ authStore.canOverridePin ? 'Apply Discount' : 'Approve with PIN' }}
          </button>
        </div>
      </div>

      <div v-else class="flex items-center justify-between gap-2">
        <button
          type="button"
          class="rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-100"
          :disabled="verifyingPin"
          @click="awaitingPin = false; errorMessage = null"
        >
          Back
        </button>
        <button
          type="button"
          class="rounded-xl bg-emerald-700 px-4 py-2 text-xs font-bold text-white transition hover:bg-emerald-800 disabled:opacity-40"
          :disabled="verifyingPin || pinInput.length < 4"
          @click="handleVerifyPin"
        >
          {{ verifyingPin ? 'Verifying...' : 'Verify & Apply' }}
        </button>
      </div>
    </template>
  </BaseModal>
</template>
