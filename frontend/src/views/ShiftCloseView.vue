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
import AppIcon from '@/ui/AppIcon.vue'
import AuthCardShell from '@/ui/AuthCardShell.vue'
import BaseAlert from '@/ui/BaseAlert.vue'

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

function handleCounterTotal(cents: number): void {
  countedInput.value = centsToDecimal(cents)
  errorMessage.value = null
}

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
  <AuthCardShell
    badge="End of Day"
    :title="closedSummary ? 'Shift Summary' : 'Blind Cash Count'"
    :subtitle="`Signed in as ${authStore.user?.staff_id ?? ''} (${authStore.user?.name ?? ''})`"
    max-width="lg"
    :device="authStore.boundDevice"
  >
    <template v-if="!closedSummary" #header-right>
      <button
        type="button"
        class="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 transition hover:bg-slate-50"
        @click="router.push({ name: 'pos' })"
      >
        <AppIcon name="arrow_back" size="sm" />
        <span>Back to POS</span>
      </button>
    </template>

    <!-- Post-Close Summary -->
    <section v-if="closedSummary" class="space-y-4">
      <BaseAlert tone="success">
        {{
          authStore.canViewExpectedCash
            ? 'Shift closed successfully and queued for sync.'
            : 'End of day submitted. Your blind cash count has been recorded for Supervisor review.'
        }}
      </BaseAlert>

      <dl
        v-if="authStore.canViewExpectedCash"
        class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm"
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

      <dl v-else class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm">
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
          class="flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-slate-900 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
          @click="handleLockAndSignOut"
        >
          <AppIcon name="lock" size="sm" />
          <span>Sign Out &amp; Lock Register</span>
        </button>
        <button
          type="button"
          class="rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          @click="router.replace({ name: 'shift-open' })"
        >
          New Shift
        </button>
      </div>
    </section>

    <!-- Blind Cash Count Form -->
    <form v-else class="space-y-4" @submit.prevent="handleCloseShift">
      <BaseAlert
        v-if="!syncStore.isOnline || syncStore.pendingCount > 0"
        tone="warning"
        :title="
          !syncStore.isOnline
            ? 'Offline Mode — EOD will sync once internet returns'
            : `${syncStore.pendingCount} unsynced item(s) still in local queue`
        "
      >
        <p>Sync pending sales before closing so server totals stay up to date.</p>
        <button
          v-if="syncStore.isOnline && syncStore.pendingCount > 0"
          type="button"
          class="mt-2 rounded-lg border border-amber-300 bg-white px-2.5 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50"
          :disabled="syncingBeforeClose"
          @click="handleSyncBeforeClose"
        >
          {{ syncingBeforeClose ? 'Syncing...' : 'Sync Now' }}
        </button>
      </BaseAlert>

      <BaseAlert tone="info">
        {{
          authStore.canViewExpectedCash
            ? 'Count the physical cash in the drawer first. Expected cash and variance will be revealed after submission.'
            : 'Count the physical cash in the drawer and enter the total below to complete End of Day.'
        }}
      </BaseAlert>

      <div>
        <div class="flex items-center justify-between">
          <label for="counted-cash" class="block text-xs font-medium text-slate-700">
            Counted Cash in Drawer ({{ currencyCode }})
          </label>
          <button
            type="button"
            class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:text-emerald-900"
            @click="showDenominationCounter = !showDenominationCounter"
          >
            <AppIcon name="calculate" size="sm" />
            <span>{{ showDenominationCounter ? 'Hide Counter' : 'Count Bills & Coins' }}</span>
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
          class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 font-mono text-base font-bold text-slate-900 focus:border-emerald-600 focus:outline-none"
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
          class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none"
        />
      </div>

      <BaseAlert v-if="errorMessage" tone="error">
        {{ errorMessage }}
      </BaseAlert>

      <button
        type="submit"
        class="flex w-full items-center justify-center gap-2 rounded-xl bg-rose-700 py-3 text-sm font-bold text-white shadow-2xs transition hover:bg-rose-800 disabled:opacity-50"
        :disabled="submitting || !countedInput.trim()"
      >
        <AppIcon name="lock_clock" size="sm" />
        <span>
          {{
            submitting
              ? 'Closing Shift...'
              : authStore.canViewExpectedCash
                ? 'Close Shift & Reveal Variance'
                : 'Submit Blind Count & End Day'
          }}
        </span>
      </button>
    </form>
  </AuthCardShell>
</template>
