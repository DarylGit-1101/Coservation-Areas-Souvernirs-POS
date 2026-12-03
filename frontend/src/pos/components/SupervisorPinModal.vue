<script setup lang="ts">
import { ref } from 'vue'

import { useAuthStore } from '@/pos/authStore'
import { useSyncStore } from '@/sync/syncStore'

const props = defineProps<{
  actionLabel: string
  actionCode: string
}>()

const emit = defineEmits<{
  close: []
  approved: [approver: { id: number; name: string; role: string }]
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

async function submitVerify(): Promise<void> {
  if (pin.value.length < 4) {
    errorMessage.value = 'Enter a 4–6 digit Supervisor or Admin PIN.'
    return
  }
  if (!syncStore.isOnline) {
    errorMessage.value = 'Supervisor PIN override requires server connection for audit logging.'
    return
  }

  loading.value = true
  errorMessage.value = null
  try {
    const res = await authStore.verifySupervisorPin(pin.value, props.actionCode)
    pin.value = ''
    emit('approved', res.approver)
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Supervisor override rejected.'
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
          <span
            class="inline-block rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800"
          >
            Supervisor Override Required
          </span>
          <h2 class="mt-1 text-lg font-bold text-slate-900">{{ actionLabel }}</h2>
        </div>
        <button
          type="button"
          class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
          @click="emit('close')"
        >
          ✕
        </button>
      </div>

      <p class="mt-2 text-xs text-slate-500">
        Enter a Supervisor or Admin PIN. This approval is recorded in the immutable audit log.
      </p>

      <div class="mt-4">
        <input
          v-model="pin"
          type="password"
          inputmode="numeric"
          maxlength="6"
          placeholder="••••"
          class="w-full rounded-xl border border-slate-300 bg-slate-50 px-4 py-3 text-center text-2xl tracking-[0.5em] font-bold text-slate-900 focus:border-amber-500 focus:outline-none"
          @keyup.enter="submitVerify"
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
          class="rounded-xl border border-slate-200 bg-slate-50 py-3 text-lg font-bold text-slate-800 transition active:scale-95 hover:bg-slate-100"
          @click="tapKey(key)"
        >
          {{ key }}
        </button>
      </div>

      <button
        type="button"
        class="mt-4 w-full rounded-xl bg-amber-600 py-3 text-sm font-bold text-white transition hover:bg-amber-700 disabled:opacity-50"
        :disabled="loading || pin.length < 4"
        @click="submitVerify"
      >
        {{ loading ? 'Authorizing…' : 'Approve Action' }}
      </button>
    </div>
  </div>
</template>
