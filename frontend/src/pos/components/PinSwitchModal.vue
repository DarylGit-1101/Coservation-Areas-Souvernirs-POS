<script setup lang="ts">
import { ref } from 'vue'

import { useAuthStore } from '@/pos/authStore'
import { useSyncStore } from '@/sync/syncStore'

const emit = defineEmits<{
  close: []
  switched: []
}>()

const authStore = useAuthStore()
const syncStore = useSyncStore()

const pin = ref('')
const loading = ref(false)
const errorMessage = ref<string | null>(null)

const keypadDigits = ['1', '2', '3', '4', '5', '6', '7', '8', '9', 'C', '0', '⌫']

function tapKey(key: string): void {
  errorMessage.value = null
  if (key === 'C') {
    pin.value = ''
    return
  }
  if (key === '⌫') {
    pin.value = pin.value.slice(0, -1)
    return
  }
  if (pin.value.length < 6) {
    pin.value += key
  }
}

async function submitSwitch(): Promise<void> {
  if (pin.value.length < 4) {
    errorMessage.value = 'Enter a 4–6 digit staff PIN.'
    return
  }
  if (!syncStore.isOnline) {
    errorMessage.value = 'Staff PIN switch requires server connection.'
    return
  }

  loading.value = true
  errorMessage.value = null
  try {
    await authStore.pinSwitch(pin.value)
    pin.value = ''
    emit('switched')
    emit('close')
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'PIN switch failed.'
    pin.value = ''
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-sm rounded-2xl bg-white p-6 shadow-2xl">
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-lg font-bold text-slate-900">Switch Cashier via PIN</h2>
          <p class="text-xs text-slate-500">
            Active: {{ authStore.user?.name }} ({{ authStore.device?.code }})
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

      <div class="mt-4">
        <input
          v-model="pin"
          type="password"
          inputmode="numeric"
          maxlength="6"
          placeholder="••••"
          class="w-full rounded-xl border border-slate-300 bg-slate-50 px-4 py-3 text-center text-2xl tracking-[0.5em] font-bold text-slate-900 focus:border-emerald-600 focus:outline-none"
          @keyup.enter="submitSwitch"
        />
      </div>

      <p
        v-if="errorMessage"
        class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-center text-xs font-medium text-rose-700"
      >
        {{ errorMessage }}
      </p>

      <div class="mt-4 grid grid-cols-3 gap-2">
        <button
          v-for="key in keypadDigits"
          :key="key"
          type="button"
          class="rounded-xl border border-slate-200 bg-slate-50 py-3.5 text-lg font-bold text-slate-800 transition active:scale-95 hover:bg-slate-100"
          @click="tapKey(key)"
        >
          {{ key }}
        </button>
      </div>

      <button
        type="button"
        class="mt-4 w-full rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white transition hover:bg-emerald-700 disabled:opacity-50"
        :disabled="loading || pin.length < 4"
        @click="submitSwitch"
      >
        {{ loading ? 'Verifying…' : 'Switch Active Cashier' }}
      </button>
    </div>
  </div>
</template>
