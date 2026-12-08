<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { centsToDecimal, decimalToCents, formatMoney } from '@/pos/money'
import CashDenominationCounter from '@/shifts/components/CashDenominationCounter.vue'
import { useShiftStore } from '@/shifts/shiftStore'
import type { LocalShiftRecord } from '@/sync/db'
import { useSyncStore } from '@/sync/syncStore'

const router = useRouter()
const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const shiftStore = useShiftStore()
const syncStore = useSyncStore()

const countedInput = ref('')
const notes = ref('')
const showDenominationCounter = ref(true)
const submitting = ref(false)
const syncingBeforeClose = ref(false)
const errorMessage = ref<string | null>(null)
const closedSummary = ref<LocalShiftRecord | null>(null)

function handleCounterTotal(cents: number): void {
  countedInput.value = centsToDecimal(cents)
  errorMessage.value = null
}

const currencyCode = computed(() => catalogStore.shopSettings?.currency_code ?? 'MYR')

const varianceClass = computed(() => {
  const variance = closedSummary.value?.variance_cents ?? 0
  if (variance === 0) {
    return 'text-emerald-700'
  }
  return variance > 0 ? 'text-amber-700' : 'text-rose-700'
})

const varianceLabel = computed(() => {
  const variance = closedSummary.value?.variance_cents ?? 0
  if (variance === 0) {
    return 'Exact Match'
  }
  return variance > 0 ? 'Over' : 'Short'
})

async function handleSyncBeforeClose(): Promise<void> {
  syncingBeforeClose.value = true
  try {
    await syncStore.syncNow()
  } finally {
    syncingBeforeClose.value = false
  }
}

async function handleCloseShift(): Promise<void> {
  errorMessage.value = null

  let countedCashCents: number
  try {
    if (!countedInput.value.trim()) {
      throw new Error('Enter the physical cash counted in the drawer.')
    }
    countedCashCents = decimalToCents(countedInput.value)
    if (countedCashCents < 0) {
      throw new Error('Counted cash cannot be negative.')
    }
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Enter a valid cash amount.'
    return
  }

  submitting.value = true
  try {
    closedSummary.value = await shiftStore.closeActiveShift(
      countedCashCents,
      notes.value.trim() || null,
    )
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to close shift.'
  } finally {
    submitting.value = false
  }
}

async function handleLockAndSignOut(): Promise<void> {
  await authStore.logout()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 p-4">
    <div class="w-full max-w-lg rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
      <!-- Header -->
      <div class="flex items-start justify-between border-b border-slate-100 pb-4">
        <div>
          <div class="flex items-center gap-2">
            <span class="font-mono text-xs font-bold text-slate-900">
              {{ authStore.boundDevice?.code ?? 'UNBOUND' }}
            </span>
            <span class="text-xs text-slate-500">{{ authStore.boundDevice?.name }}</span>
          </div>
          <h1 class="mt-1 text-lg font-bold text-slate-900">
            {{ closedSummary ? 'End of Day — Shift Summary' : 'End of Day — Blind Cash Count' }}
          </h1>
        </div>

        <button
          v-if="!closedSummary"
          type="button"
          class="rounded-md border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"
          @click="router.push({ name: 'pos' })"
        >
          Back to POS
        </button>
      </div>

      <!-- Post-Close Summary -->
      <section v-if="closedSummary" class="mt-5 space-y-4">
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-800">
          {{
            authStore.canManageTerminal
              ? 'Shift closed successfully and queued for sync.'
              : 'End of day submitted. Your blind cash count has been recorded for Supervisor review.'
          }}
        </div>

        <dl
          v-if="authStore.canManageTerminal"
          class="divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm"
        >
          <div class="flex items-center justify-between px-4 py-2.5">
            <dt class="text-slate-600">Opening Float</dt>
            <dd class="font-mono font-semibold text-slate-900">
              {{ formatMoney(closedSummary.opening_float_cents, currencyCode) }}
            </dd>
          </div>
          <div class="flex items-center justify-between px-4 py-2.5">
            <dt class="text-slate-600">Expected Cash</dt>
            <dd class="font-mono font-semibold text-slate-900">
              {{ formatMoney(closedSummary.expected_cash_cents, currencyCode) }}
            </dd>
          </div>
          <div class="flex items-center justify-between px-4 py-2.5">
            <dt class="text-slate-600">Counted Cash</dt>
            <dd class="font-mono font-semibold text-slate-900">
              {{ formatMoney(closedSummary.counted_cash_cents, currencyCode) }}
            </dd>
          </div>
          <div class="flex items-center justify-between bg-slate-50 px-4 py-3">
            <dt class="font-semibold text-slate-800">Variance ({{ varianceLabel }})</dt>
            <dd class="font-mono text-base font-bold" :class="varianceClass">
              {{ formatMoney(closedSummary.variance_cents, currencyCode) }}
            </dd>
          </div>
        </dl>

        <dl v-else class="divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
          <div class="flex items-center justify-between px-4 py-2.5">
            <dt class="text-slate-600">Opening Float</dt>
            <dd class="font-mono font-semibold text-slate-900">
              {{ formatMoney(closedSummary.opening_float_cents, currencyCode) }}
            </dd>
          </div>
          <div class="flex items-center justify-between bg-slate-50 px-4 py-3">
            <dt class="font-semibold text-slate-800">Submitted Cash Count</dt>
            <dd class="font-mono text-base font-bold text-slate-900">
              {{ formatMoney(closedSummary.counted_cash_cents, currencyCode) }}
            </dd>
          </div>
        </dl>

        <div class="flex gap-2">
          <button
            type="button"
            class="flex-1 rounded-md bg-slate-900 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
            @click="handleLockAndSignOut"
          >
            Sign Out &amp; Lock Register
          </button>
          <button
            type="button"
            class="rounded-md border border-slate-300 px-3.5 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            @click="router.replace({ name: 'shift-open' })"
          >
            New Shift
          </button>
        </div>
      </section>

      <!-- Blind Cash Count Form -->
      <form v-else class="mt-5 space-y-4" @submit.prevent="handleCloseShift">
        <!-- Offline / Unsynced EOD Warning -->
        <div
          v-if="!syncStore.isOnline || syncStore.pendingCount > 0"
          class="rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900"
        >
          <p class="font-semibold">
            {{
              !syncStore.isOnline
                ? 'Offline Mode — EOD will sync once internet returns.'
                : `${syncStore.pendingCount} unsynced item(s) still in local queue.`
            }}
          </p>
          <p class="mt-1 text-amber-800">
            Sync pending sales before closing so server totals stay up to date.
          </p>
          <button
            v-if="syncStore.isOnline && syncStore.pendingCount > 0"
            type="button"
            class="mt-2 rounded-md border border-amber-300 bg-white px-2.5 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50"
            :disabled="syncingBeforeClose"
            @click="handleSyncBeforeClose"
          >
            {{ syncingBeforeClose ? 'Syncing...' : 'Sync Now' }}
          </button>
        </div>

        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
          {{
            authStore.canManageTerminal
              ? 'Count the physical cash in the drawer first. Expected cash and variance will be revealed after submission.'
              : 'Count the physical cash in the drawer and enter the total below to complete End of Day.'
          }}
        </div>

        <div>
          <div class="flex items-center justify-between">
            <label for="counted-cash" class="block text-xs font-medium text-slate-700">
              Counted Cash in Drawer ({{ currencyCode }})
            </label>
            <button
              type="button"
              class="text-xs font-semibold text-emerald-700 hover:text-emerald-900"
              @click="showDenominationCounter = !showDenominationCounter"
            >
              {{ showDenominationCounter ? 'Hide Counter' : 'Count Bills & Coins' }}
            </button>
          </div>
          <input
            id="counted-cash"
            v-model="countedInput"
            type="text"
            inputmode="decimal"
            required
            autofocus
            placeholder="0.00"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2.5 font-mono text-base font-semibold text-slate-900 focus:border-slate-900 focus:outline-none"
          />
        </div>

        <CashDenominationCounter
          v-if="showDenominationCounter"
          :currency-code="currencyCode"
          @update:total-cents="handleCounterTotal"
        />

        <div>
          <label for="close-notes" class="block text-xs font-medium text-slate-700">
            Closing Notes (Optional)
          </label>
          <textarea
            id="close-notes"
            v-model="notes"
            rows="2"
            maxlength="500"
            placeholder="e.g. Safe drop or variance explanation"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
          />
        </div>

        <p
          v-if="errorMessage"
          role="alert"
          class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700"
        >
          {{ errorMessage }}
        </p>

        <button
          type="submit"
          class="w-full rounded-md bg-rose-700 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800 disabled:opacity-50"
          :disabled="submitting || !countedInput.trim()"
        >
          {{
            submitting
              ? 'Closing Shift...'
              : authStore.canManageTerminal
                ? 'Close Shift & Reveal Variance'
                : 'Submit Blind Count & End Day'
          }}
        </button>
      </form>
    </div>
  </main>
</template>
