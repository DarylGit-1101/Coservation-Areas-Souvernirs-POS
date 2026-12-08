<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { useAuthStore } from '@/pos/authStore'
import AppIcon from '@/ui/AppIcon.vue'
import BaseAlert from '@/ui/BaseAlert.vue'
import BaseModal from '@/ui/BaseModal.vue'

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
  <BaseModal
    title="Switch Cashier"
    subtitle="Enter 4–6 digit staff PIN. Current cart stays open."
    max-width="xs"
    @close="emit('close')"
  >
    <div class="p-5">
      <!-- PIN Dots -->
      <div class="flex items-center justify-center gap-2.5 py-1">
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

      <BaseAlert v-if="errorMessage" tone="error" class="mt-3">
        {{ errorMessage }}
      </BaseAlert>

      <!-- Touch Keypad -->
      <div class="mt-4 grid grid-cols-3 gap-2">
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
          class="flex h-12 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 active:scale-95"
          aria-label="Backspace"
          :disabled="submitting"
          @click="backspace"
        >
          <AppIcon name="backspace" size="sm" />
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
  </BaseModal>
</template>
