<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useShiftStore } from '@/shifts/shiftStore'
import { useSyncStore } from '@/sync/syncStore'

const router = useRouter()
const authStore = useAuthStore()
const syncStore = useSyncStore()
const shiftStore = useShiftStore()

const staffId = ref('')
const password = ref('')
const loading = ref(false)
const errorMessage = ref<string | null>(null)

async function handleLogin(): Promise<void> {
  if (!staffId.value.trim() || !password.value) {
    return
  }

  loading.value = true
  errorMessage.value = null

  try {
    await authStore.login(staffId.value, password.value)
    if (syncStore.isOnline) {
      await syncStore.syncNow({ forceFullCatalog: true })
    }
    await shiftStore.syncActiveShiftFromServer()
    await router.replace({ name: shiftStore.hasOpenShift ? 'pos' : 'shift-open' })
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to sign in.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 p-4">
    <div class="w-full max-w-sm rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
      <div class="border-b border-slate-100 pb-4">
        <h1 class="text-base font-bold text-slate-900">Conservation Souvenirs POS</h1>
        <p class="mt-0.5 text-xs text-slate-500">Staff Sign-In</p>

        <div
          v-if="authStore.boundDevice"
          class="mt-3 flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
        >
          <div>
            <span class="font-mono font-bold text-slate-900">{{ authStore.boundDevice.code }}</span>
            <span class="ml-1.5 text-slate-600">{{ authStore.boundDevice.name }}</span>
          </div>
          <span
            class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-emerald-700"
          >
            {{ authStore.boundDevice.type }}
          </span>
        </div>
      </div>

      <form class="mt-5 space-y-4" @submit.prevent="handleLogin">
        <div>
          <label for="staff-id" class="block text-xs font-medium text-slate-700">
            Staff ID
          </label>
          <input
            id="staff-id"
            v-model="staffId"
            type="text"
            required
            autofocus
            placeholder="e.g. CSH01"
            autocomplete="username"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 font-mono text-sm uppercase text-slate-900 focus:border-slate-900 focus:outline-none"
          />
        </div>

        <div>
          <label for="staff-password" class="block text-xs font-medium text-slate-700">
            Password
          </label>
          <input
            id="staff-password"
            v-model="password"
            type="password"
            required
            autocomplete="current-password"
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
          class="w-full rounded-md bg-slate-900 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-50"
          :disabled="loading || !staffId.trim() || !password"
        >
          {{ loading ? 'Signing in...' : 'Sign In' }}
        </button>
      </form>

      <div class="mt-5 border-t border-slate-100 pt-3 text-center">
        <button
          type="button"
          class="text-xs font-medium text-slate-500 hover:text-slate-800"
          @click="router.push({ name: 'setup' })"
        >
          Terminal Setup (Admin)
        </button>
      </div>
    </div>
  </main>
</template>
