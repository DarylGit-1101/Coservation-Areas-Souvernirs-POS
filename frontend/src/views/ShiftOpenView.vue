<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { centsToDecimal, decimalToCents, formatMoney } from '@/pos/money'
import CashDenominationCounter from '@/shifts/components/CashDenominationCounter.vue'
import { useShiftStore } from '@/shifts/shiftStore'
import { useSyncStore } from '@/sync/syncStore'

const router = useRouter()
const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const shiftStore = useShiftStore()
const syncStore = useSyncStore()

const floatInput = ref('200.00')
const notes = ref('')
const showDenominationCounter = ref(false)
const submitting = ref(false)
const errorMessage = ref<string | null>(null)

const floatPresetsCents = [0, 10000, 20000, 30000, 50000]

const currencyCode = computed(() => catalogStore.shopSettings?.currency_code ?? 'MYR')

function selectPreset(cents: number): void {
  floatInput.value = centsToDecimal(cents)
  errorMessage.value = null
}

function handleCounterTotal(cents: number): void {
  floatInput.value = centsToDecimal(cents)
  errorMessage.value = null
}

async function handleOpenShift(): Promise<void> {
  errorMessage.value = null

  let openingFloatCents: number
  try {
    openingFloatCents = decimalToCents(floatInput.value)
    if (openingFloatCents < 0) {
      throw new Error('Opening cash float cannot be negative.')
    }
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Enter a valid cash amount.'
    return
  }

  submitting.value = true
  try {
    await shiftStore.openShift(openingFloatCents, notes.value.trim() || null)
    await router.replace({ name: 'pos' })
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to open shift.'
  } finally {
    submitting.value = false
  }
}

async function handleSignOut(): Promise<void> {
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
          <h1 class="mt-1 text-lg font-bold text-slate-900">Start of Day — Open Shift</h1>
          <p class="mt-0.5 text-xs text-slate-500">
            Signed in as
            <strong class="font-mono text-slate-800">{{ authStore.user?.staff_id }}</strong>
            ({{ authStore.user?.name }})
          </p>
        </div>

        <span
          class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
          :class="
            syncStore.isOnline
              ? 'bg-emerald-50 text-emerald-700'
              : 'bg-amber-50 text-amber-700'
          "
        >
          {{ syncStore.isOnline ? 'Online' : 'Offline' }}
        </span>
      </div>

      <!-- Open Shift Form -->
      <form class="mt-5 space-y-4" @submit.prevent="handleOpenShift">
        <div>
          <label for="opening-float" class="block text-xs font-medium text-slate-700">
            Starting Cash Float ({{ currencyCode }})
          </label>
          <input
            id="opening-float"
            v-model="floatInput"
            type="text"
            inputmode="decimal"
            required
            placeholder="0.00"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2.5 font-mono text-base font-semibold text-slate-900 focus:border-slate-900 focus:outline-none"
          />

          <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="preset in floatPresetsCents"
                :key="preset"
                type="button"
                class="rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100"
                @click="selectPreset(preset)"
              >
                {{ formatMoney(preset, currencyCode) }}
              </button>
            </div>

            <button
              type="button"
              class="text-xs font-semibold text-emerald-700 hover:text-emerald-900"
              @click="showDenominationCounter = !showDenominationCounter"
            >
              {{ showDenominationCounter ? 'Hide Counter' : 'Count Bills & Coins' }}
            </button>
          </div>
        </div>

        <CashDenominationCounter
          v-if="showDenominationCounter"
          :currency-code="currencyCode"
          @update:total-cents="handleCounterTotal"
        />

        <div>
          <label for="shift-notes" class="block text-xs font-medium text-slate-700">
            Opening Notes (Optional)
          </label>
          <textarea
            id="shift-notes"
            v-model="notes"
            rows="2"
            maxlength="500"
            placeholder="e.g. Morning shift drawer verified"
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
          class="w-full rounded-md bg-emerald-700 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 disabled:opacity-50"
          :disabled="submitting"
        >
          {{ submitting ? 'Opening Shift...' : 'Start Day & Open Register' }}
        </button>

        <div class="flex items-center justify-between border-t border-slate-100 pt-3 text-xs">
          <button
            v-if="authStore.canManageTerminal"
            type="button"
            class="font-medium text-slate-600 hover:text-slate-900"
            @click="router.push({ name: 'setup' })"
          >
            Terminal Setup
          </button>
          <span v-else class="text-slate-400">Register bound</span>

          <button
            type="button"
            class="font-medium text-slate-600 hover:text-slate-900"
            @click="handleSignOut"
          >
            Sign Out
          </button>
        </div>
      </form>
    </div>
  </main>
</template>
