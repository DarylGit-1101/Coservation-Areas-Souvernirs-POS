<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { useAuthStore } from '@/pos/authStore'

const emit = defineEmits<{
  close: []
  switched: [staffName: string]
}>()

const authStore = useAuthStore()

const pin = ref('')
const submitting = ref(false)
const errorMessage = ref<string | null>(null)

const MAX_PIN_LENGTH = 6
const MIN_PIN_LENGTH = 4

function appendDigit(digit: string): void {
  if (submitting.value || pin.value.length >= MAX_PIN_LENGTH) {
    return
  }
  errorMessage.value = null
  pin.value += digit
}

function backspace(): void {
  if (submitting.value || pin.value.length === 0) {
    return
  }
  errorMessage.value = null
  pin.value = pin.value.slice(0, -1)
}

function clearPin(): void {
  if (submitting.value) {
    return
  }
  errorMessage.value = null
  pin.value = ''
}

async function submitPin(): Promise<void> {
  if (submitting.value || pin.value.length < MIN_PIN_LENGTH) {
    return
  }

  submitting.value = true
  errorMessage.value = null

  try {
    await authStore.pinSwitch(pin.value)
    emit('switched', authStore.user?.name ?? 'Staff')
    emit('close')
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Invalid PIN.'
    pin.value = ''
  } finally {
    submitting.value = false
  }
}

function handleKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    event.preventDefault()
    emit('close')
    return
  }
  if (event.key === 'Backspace') {
    event.preventDefault()
    backspace()
    return
  }
  if (event.key === 'Enter') {
    event.preventDefault()
    void submitPin()
    return
  }
  if (/^[0-9]$/.test(event.key)) {
    event.preventDefault()
    appendDigit(event.key)
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <div
    class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
    role="dialog"
    aria-modal="true"
    aria-labelledby="pin-switch-title"
    @click.self="emit('close')"
  >
    <div class="w-full max-w-xs rounded-2xl border border-slate-200 bg-white p-5 shadow-xl">
      <div class="flex items-start justify-between">
        <div>
          <h2 id="pin-switch-title" class="text-base font-bold text-slate-900">Switch Cashier</h2>
          <p class="mt-0.5 text-xs text-slate-500">
            Enter 4–6 digit staff PIN. Current cart stays open.
          </p>
        </div>
        <button
          type="button"
          class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
          aria-label="Close"
          @click="emit('close')"
        >
          ✕
        </button>
      </div>

      <!-- PIN Dots -->
      <div class="mt-5 flex items-center justify-center gap-2.5">
        <span
          v-for="index in MAX_PIN_LENGTH"
          :key="index"
          class="h-3.5 w-3.5 rounded-full border transition"
          :class="
            index <= pin.length
              ? 'border-emerald-700 bg-emerald-700'
              : 'border-slate-300 bg-slate-100'
          "
        />
      </div>

      <p
        v-if="errorMessage"
        role="alert"
        class="mt-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-1.5 text-center text-xs text-rose-700"
      >
        {{ errorMessage }}
      </p>

      <!-- Touch Keypad -->
      <div class="mt-5 grid grid-cols-3 gap-2">
        <button
          v-for="digit in ['1', '2', '3', '4', '5', '6', '7', '8', '9']"
          :key="digit"
          type="button"
          class="h-12 rounded-xl border border-slate-200 bg-slate-50 font-mono text-lg font-semibold text-slate-900 transition hover:bg-slate-100 active:scale-95"
          :disabled="submitting"
          @click="appendDigit(digit)"
        >
          {{ digit }}
        </button>

        <button
          type="button"
          class="h-12 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:bg-slate-50 active:scale-95"
          :disabled="submitting"
          @click="clearPin"
        >
          Clear
        </button>
        <button
          type="button"
          class="h-12 rounded-xl border border-slate-200 bg-slate-50 font-mono text-lg font-semibold text-slate-900 transition hover:bg-slate-100 active:scale-95"
          :disabled="submitting"
          @click="appendDigit('0')"
        >
          0
        </button>
        <button
          type="button"
          class="h-12 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-600 transition hover:bg-slate-50 active:scale-95"
          :disabled="submitting"
          @click="backspace"
        >
          ⌫
        </button>
      </div>

      <button
        type="button"
        class="mt-4 w-full rounded-xl bg-emerald-700 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800 disabled:opacity-50"
        :disabled="submitting || pin.length < MIN_PIN_LENGTH"
        @click="submitPin"
      >
        {{ submitting ? 'Switching...' : 'Switch Cashier' }}
      </button>
    </div>
  </div>
</template>
