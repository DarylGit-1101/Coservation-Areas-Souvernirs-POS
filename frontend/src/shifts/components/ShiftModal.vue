<script setup lang="ts">
import { computed, ref } from 'vue'

import { useCatalogStore } from '@/pos/catalogStore'
import { decimalToCents, formatMoney } from '@/pos/money'
import { useShiftStore } from '@/shifts/shiftStore'
import type { LocalShiftRecord } from '@/sync/db'
import { useSyncStore } from '@/sync/syncStore'

const emit = defineEmits<{
  close: []
}>()

const shiftStore = useShiftStore()
const catalogStore = useCatalogStore()
const syncStore = useSyncStore()

const amountInput = ref('100.00')
const notesInput = ref('')
const errorMessage = ref<string | null>(null)
const submitting = ref(false)
const closedReport = ref<LocalShiftRecord | null>(null)

const currency = computed(() => catalogStore.shopSettings.currency_code)

async function handleOpenShift(): Promise<void> {
  errorMessage.value = null
  submitting.value = true
  try {
    const floatCents = decimalToCents(amountInput.value)
    await shiftStore.openShift(floatCents, notesInput.value.trim() || null)
    emit('close')
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to open shift.'
  } finally {
    submitting.value = false
  }
}

async function handleBlindClose(): Promise<void> {
  errorMessage.value = null
  submitting.value = true
  try {
    const countedCents = decimalToCents(amountInput.value)
    const closed = await shiftStore.closeActiveShift(countedCents, notesInput.value.trim() || null)
    closedReport.value = closed
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to close shift.'
  } finally {
    submitting.value = false
  }
}

function setPresetFloat(decimalStr: string): void {
  amountInput.value = decimalStr
}
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
      <!-- Post-Close Z-Summary View -->
      <template v-if="closedReport">
        <div class="text-center">
          <div
            class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-xl text-emerald-700"
          >
            ✓
          </div>
          <h2 class="mt-3 text-lg font-bold text-slate-900">Shift Closed (Z-Summary)</h2>
          <p class="text-xs text-slate-500">Blind count recorded and queued for sync</p>
        </div>

        <div class="mt-5 space-y-2 rounded-xl bg-slate-50 p-4 text-sm">
          <div class="flex justify-between">
            <span class="text-slate-600">Opening Float</span>
            <span class="font-semibold">{{
              formatMoney(closedReport.opening_float_cents, currency)
            }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-600">Expected Drawer Cash</span>
            <span class="font-semibold">{{
              formatMoney(closedReport.expected_cash_cents, currency)
            }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-600">Counted Drawer Cash</span>
            <span class="font-semibold">{{
              formatMoney(closedReport.counted_cash_cents, currency)
            }}</span>
          </div>
          <div class="flex justify-between border-t border-slate-200 pt-2 font-bold">
            <span>Variance (Over / Short)</span>
            <span
              :class="
                (closedReport.variance_cents ?? 0) === 0
                  ? 'text-emerald-700'
                  : (closedReport.variance_cents ?? 0) > 0
                    ? 'text-sky-700'
                    : 'text-rose-700'
              "
            >
              {{ formatMoney(closedReport.variance_cents, currency) }}
            </span>
          </div>
        </div>

        <button
          type="button"
          class="mt-5 w-full rounded-xl bg-slate-900 py-3 text-sm font-bold text-white hover:bg-slate-800"
          @click="emit('close')"
        >
          Done
        </button>
      </template>

      <!-- Open Shift Form -->
      <template v-else-if="!shiftStore.hasOpenShift">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-lg font-bold text-slate-900">Open Register Shift</h2>
            <p class="text-xs text-slate-500">Enter starting cash float in drawer</p>
          </div>
          <button
            type="button"
            class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
            @click="emit('close')"
          >
            ✕
          </button>
        </div>

        <div class="mt-4">
          <label class="block text-xs font-semibold text-slate-700">
            Starting Float ({{ currency }})
          </label>
          <input
            v-model="amountInput"
            type="text"
            inputmode="decimal"
            class="mt-1 w-full rounded-xl border border-slate-300 px-4 py-3 text-xl font-bold text-slate-900 focus:border-emerald-600 focus:outline-none"
          />
          <div class="mt-2 flex gap-2">
            <button
              v-for="preset in ['0.00', '100.00', '200.00', '300.00']"
              :key="preset"
              type="button"
              class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100"
              @click="setPresetFloat(preset)"
            >
              {{ currency }} {{ preset }}
            </button>
          </div>
        </div>

        <div class="mt-4">
          <label class="block text-xs font-semibold text-slate-700">Notes (Optional)</label>
          <input
            v-model="notesInput"
            type="text"
            placeholder="Morning counter shift"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none"
          />
        </div>

        <p v-if="errorMessage" class="mt-3 rounded-lg bg-rose-50 p-2.5 text-xs text-rose-700">
          {{ errorMessage }}
        </p>

        <button
          type="button"
          class="mt-5 w-full rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white transition hover:bg-emerald-700 disabled:opacity-50"
          :disabled="submitting"
          @click="handleOpenShift"
        >
          {{ submitting ? 'Opening…' : 'Open Shift' }}
        </button>
      </template>

      <!-- Blind Close Active Shift Form -->
      <template v-else>
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-lg font-bold text-slate-900">Blind Close Shift (EOD)</h2>
            <p class="text-xs text-slate-500">
              Opened {{ new Date(shiftStore.activeShift!.opened_at).toLocaleTimeString() }} • Float
              {{ formatMoney(shiftStore.activeShift!.opening_float_cents, currency) }}
            </p>
          </div>
          <button
            type="button"
            class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
            @click="emit('close')"
          >
            ✕
          </button>
        </div>

        <div
          v-if="syncStore.pendingSalesCount > 0"
          class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900"
        >
          <strong>Offline Warning:</strong> {{ syncStore.pendingSalesCount }} offline sale(s) are
          queued on this device. They will sync automatically before your shift close event when
          online.
        </div>

        <div class="mt-4">
          <label class="block text-xs font-semibold text-slate-700">
            Counted Drawer Cash ({{ currency }}) — Blind Count
          </label>
          <p class="text-[11px] text-slate-500">
            Count physical notes &amp; coins in the drawer. Expected cash is revealed after closing.
          </p>
          <input
            v-model="amountInput"
            type="text"
            inputmode="decimal"
            placeholder="0.00"
            class="mt-1.5 w-full rounded-xl border border-slate-300 px-4 py-3 text-xl font-bold text-slate-900 focus:border-emerald-600 focus:outline-none"
          />
        </div>

        <div class="mt-4">
          <label class="block text-xs font-semibold text-slate-700">Closing Notes (Optional)</label>
          <input
            v-model="notesInput"
            type="text"
            placeholder="Safe drop / variance explanation"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none"
          />
        </div>

        <p v-if="errorMessage" class="mt-3 rounded-lg bg-rose-50 p-2.5 text-xs text-rose-700">
          {{ errorMessage }}
        </p>

        <button
          type="button"
          class="mt-5 w-full rounded-xl bg-rose-600 py-3 text-sm font-bold text-white transition hover:bg-rose-700 disabled:opacity-50"
          :disabled="submitting"
          @click="handleBlindClose"
        >
          {{ submitting ? 'Closing Shift…' : 'Submit Blind Count & Close Shift' }}
        </button>
      </template>
    </div>
  </div>
</template>
