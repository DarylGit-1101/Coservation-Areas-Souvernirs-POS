<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { centsToDecimal, decimalToCents, formatMoney } from '@/pos/money'
import CashDenominationCounter from '@/shifts/components/CashDenominationCounter.vue'
import { useShiftStore } from '@/shifts/shiftStore'
import SyncStatusPill from '@/sync/components/SyncStatusPill.vue'
import AppIcon from '@/ui/AppIcon.vue'
import AuthCardShell from '@/ui/AuthCardShell.vue'
import BaseAlert from '@/ui/BaseAlert.vue'

const router = useRouter()
const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const shiftStore = useShiftStore()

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
  <AuthCardShell
    badge="Start of Day"
    title="Open Shift"
    :subtitle="`Signed in as ${authStore.user?.staff_id ?? ''} (${authStore.user?.name ?? ''})`"
    max-width="lg"
    :device="authStore.boundDevice"
  >
    <template #header-right>
      <SyncStatusPill compact />
    </template>

    <form class="space-y-4" @submit.prevent="handleOpenShift">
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
          class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 font-mono text-base font-bold text-slate-900 focus:border-emerald-600 focus:outline-none"
        />

        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="preset in floatPresetsCents"
              :key="preset"
              type="button"
              class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 font-mono text-xs font-medium text-slate-700 transition hover:bg-slate-100"
              @click="selectPreset(preset)"
            >
              {{ formatMoney(preset, currencyCode) }}
            </button>
          </div>

          <button
            type="button"
            class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:text-emerald-900"
            @click="showDenominationCounter = !showDenominationCounter"
          >
            <AppIcon name="calculate" size="sm" />
            <span>{{ showDenominationCounter ? 'Hide Counter' : 'Count Bills & Coins' }}</span>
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
          class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none"
        />
      </div>

      <BaseAlert v-if="errorMessage" tone="error">
        {{ errorMessage }}
      </BaseAlert>

      <button
        type="submit"
        class="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 py-3 text-sm font-bold text-white shadow-2xs transition hover:bg-emerald-800 disabled:opacity-50"
        :disabled="submitting"
      >
        <AppIcon name="lock_open" size="sm" />
        <span>{{ submitting ? 'Opening Shift...' : 'Start Day & Open Register' }}</span>
      </button>
    </form>

    <template #footer>
      <div class="flex items-center justify-between text-xs">
        <button
          v-if="authStore.canManageTerminal"
          type="button"
          class="inline-flex items-center gap-1 font-medium text-slate-600 hover:text-slate-900"
          @click="router.push({ name: 'setup' })"
        >
          <AppIcon name="tune" size="sm" />
          <span>Terminal Setup</span>
        </button>
        <span v-else class="text-slate-400">Register bound</span>

        <button
          type="button"
          class="inline-flex items-center gap-1 font-medium text-slate-600 hover:text-slate-900"
          @click="handleSignOut"
        >
          <AppIcon name="logout" size="sm" />
          <span>Sign Out</span>
        </button>
      </div>
    </template>
  </AuthCardShell>
</template>
