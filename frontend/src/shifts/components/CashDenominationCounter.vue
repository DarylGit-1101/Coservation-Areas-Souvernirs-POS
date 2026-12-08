<script setup lang="ts">
import { computed, reactive } from 'vue'

import { formatMoney } from '@/pos/money'

interface DenominationDef {
  key: string
  label: string
  cents: number
  kind: 'note' | 'coin'
}

const MYR_DENOMINATIONS: DenominationDef[] = [
  { key: 'rm100', label: 'RM 100', cents: 10000, kind: 'note' },
  { key: 'rm50', label: 'RM 50', cents: 5000, kind: 'note' },
  { key: 'rm20', label: 'RM 20', cents: 2000, kind: 'note' },
  { key: 'rm10', label: 'RM 10', cents: 1000, kind: 'note' },
  { key: 'rm5', label: 'RM 5', cents: 500, kind: 'note' },
  { key: 'rm1', label: 'RM 1', cents: 100, kind: 'note' },
  { key: 's50', label: '50 sen', cents: 50, kind: 'coin' },
  { key: 's20', label: '20 sen', cents: 20, kind: 'coin' },
  { key: 's10', label: '10 sen', cents: 10, kind: 'coin' },
  { key: 's5', label: '5 sen', cents: 5, kind: 'coin' },
]

const props = withDefaults(
  defineProps<{
    currencyCode?: string
  }>(),
  {
    currencyCode: 'MYR',
  },
)

const emit = defineEmits<{
  'update:totalCents': [cents: number]
}>()

const counts = reactive<Record<string, number>>(
  Object.fromEntries(MYR_DENOMINATIONS.map((d) => [d.key, 0])),
)

const notes = MYR_DENOMINATIONS.filter((d) => d.kind === 'note')
const coins = MYR_DENOMINATIONS.filter((d) => d.kind === 'coin')

const totalCents = computed(() =>
  MYR_DENOMINATIONS.reduce((sum, d) => sum + (counts[d.key] ?? 0) * d.cents, 0),
)

const totalPieces = computed(() =>
  MYR_DENOMINATIONS.reduce((sum, d) => sum + (counts[d.key] ?? 0), 0),
)

function setCount(key: string, nextValue: number): void {
  const safe = Number.isFinite(nextValue) ? Math.max(0, Math.trunc(nextValue)) : 0
  counts[key] = safe
  emit('update:totalCents', totalCents.value)
}

function stepCount(key: string, delta: number): void {
  setCount(key, (counts[key] ?? 0) + delta)
}

function handleInput(key: string, event: Event): void {
  const raw = (event.target as HTMLInputElement).value.replace(/[^0-9]/g, '')
  const parsed = raw === '' ? 0 : Number.parseInt(raw, 10)
  setCount(key, parsed)
}

function clearAll(): void {
  for (const d of MYR_DENOMINATIONS) {
    counts[d.key] = 0
  }
  emit('update:totalCents', 0)
}
</script>

<template>
  <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-3.5">
    <div class="flex items-center justify-between">
      <p class="text-xs font-semibold text-slate-700">Cash Denomination Counter</p>
      <button
        v-if="totalPieces > 0"
        type="button"
        class="text-[11px] font-medium text-rose-600 hover:text-rose-800"
        @click="clearAll"
      >
        Reset
      </button>
    </div>

    <!-- Notes -->
    <div class="mt-2.5">
      <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wide text-slate-400">Notes</p>
      <div class="grid grid-cols-2 gap-1.5">
        <div
          v-for="denom in notes"
          :key="denom.key"
          class="flex items-center justify-between gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5"
        >
          <div class="min-w-0">
            <span class="block font-mono text-xs font-bold text-slate-900">{{ denom.label }}</span>
            <span class="block font-mono text-[10px] text-slate-500">
              {{ formatMoney((counts[denom.key] ?? 0) * denom.cents, props.currencyCode) }}
            </span>
          </div>

          <div class="flex items-center gap-1">
            <button
              type="button"
              class="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 hover:bg-slate-100"
              :aria-label="`Decrease ${denom.label}`"
              @click="stepCount(denom.key, -1)"
            >
              −
            </button>
            <input
              :value="counts[denom.key] ?? 0"
              type="text"
              inputmode="numeric"
              class="h-6 w-10 rounded-md border border-slate-200 bg-white text-center font-mono text-xs font-semibold text-slate-900 focus:border-emerald-600 focus:outline-none"
              :aria-label="`${denom.label} count`"
              @input="handleInput(denom.key, $event)"
            />
            <button
              type="button"
              class="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 hover:bg-slate-100"
              :aria-label="`Increase ${denom.label}`"
              @click="stepCount(denom.key, 1)"
            >
              +
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Coins -->
    <div class="mt-3">
      <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wide text-slate-400">Coins</p>
      <div class="grid grid-cols-2 gap-1.5">
        <div
          v-for="denom in coins"
          :key="denom.key"
          class="flex items-center justify-between gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5"
        >
          <div class="min-w-0">
            <span class="block font-mono text-xs font-bold text-slate-900">{{ denom.label }}</span>
            <span class="block font-mono text-[10px] text-slate-500">
              {{ formatMoney((counts[denom.key] ?? 0) * denom.cents, props.currencyCode) }}
            </span>
          </div>

          <div class="flex items-center gap-1">
            <button
              type="button"
              class="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 hover:bg-slate-100"
              :aria-label="`Decrease ${denom.label}`"
              @click="stepCount(denom.key, -1)"
            >
              −
            </button>
            <input
              :value="counts[denom.key] ?? 0"
              type="text"
              inputmode="numeric"
              class="h-6 w-10 rounded-md border border-slate-200 bg-white text-center font-mono text-xs font-semibold text-slate-900 focus:border-emerald-600 focus:outline-none"
              :aria-label="`${denom.label} count`"
              @input="handleInput(denom.key, $event)"
            />
            <button
              type="button"
              class="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 hover:bg-slate-100"
              :aria-label="`Increase ${denom.label}`"
              @click="stepCount(denom.key, 1)"
            >
              +
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Total -->
    <div
      class="mt-3 flex items-center justify-between border-t border-slate-200 pt-2.5 text-xs font-semibold"
    >
      <span class="text-slate-600">Counter Total ({{ totalPieces }} pcs)</span>
      <span class="font-mono text-sm font-bold text-emerald-700">
        {{ formatMoney(totalCents, props.currencyCode) }}
      </span>
    </div>
  </div>
</template>
