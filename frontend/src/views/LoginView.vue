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

const staffId = ref('CSH01')
const password = ref('1269')
const deviceCode = ref('REG1')
const loading = ref(false)
const errorMessage = ref<string | null>(null)

function fillDemoAccount(id: string, code = 'REG1'): void {
  staffId.value = id
  password.value = '1269'
  deviceCode.value = code
  errorMessage.value = null
}

async function handleLogin(): Promise<void> {
  loading.value = true
  errorMessage.value = null
  try {
    await authStore.login(staffId.value, password.value, deviceCode.value)
    await syncStore.syncNow({ forceFullCatalog: true })
    await shiftStore.loadActiveShift()
    await router.replace({ name: 'pos' })
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to sign in.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div
    class="flex min-h-screen items-center justify-center bg-gradient-to-br from-emerald-950 via-emerald-900 to-slate-900 p-4"
  >
    <div class="w-full max-w-md rounded-3xl bg-white p-8 shadow-2xl">
      <div class="flex items-center gap-3">
        <div
          class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-600 text-xl font-black text-white"
        >
          🌿
        </div>
        <div>
          <h1 class="text-xl font-extrabold text-slate-900">Conservation Souvenirs POS</h1>
          <p class="text-xs text-slate-500">Offline-First Register &amp; Mobile Scanner</p>
        </div>
      </div>

      <form class="mt-6 space-y-4" @submit.prevent="handleLogin">
        <div>
          <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">
            Staff ID
          </label>
          <input
            v-model="staffId"
            type="text"
            required
            placeholder="e.g. CSH01"
            autocomplete="username"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 font-mono text-sm uppercase text-slate-900 focus:border-emerald-600 focus:outline-none"
          />
        </div>

        <div>
          <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">
            Password
          </label>
          <input
            v-model="password"
            type="password"
            required
            autocomplete="current-password"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none"
          />
        </div>

        <div>
          <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">
            Registered Device Code
          </label>
          <input
            v-model="deviceCode"
            type="text"
            required
            placeholder="REG1"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 font-mono text-sm uppercase text-slate-900 focus:border-emerald-600 focus:outline-none"
          />
        </div>

        <div
          v-if="errorMessage"
          class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"
        >
          {{ errorMessage }}
        </div>

        <button
          type="submit"
          class="w-full rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-600/20 transition hover:bg-emerald-700 disabled:opacity-50"
          :disabled="loading"
        >
          {{ loading ? 'Signing in & Syncing Shop…' : 'Sign In to Device' }}
        </button>
      </form>

      <div class="mt-6 border-t border-slate-100 pt-4">
        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
          Quick Local Seed Presets (Default Pw: 1269)
        </p>
        <div class="mt-2 flex flex-wrap gap-2">
          <button
            type="button"
            class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-200"
            @click="fillDemoAccount('CSH01', 'REG1')"
          >
            CSH01 • Cashier (PIN 0000)
          </button>
          <button
            type="button"
            class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-200"
            @click="fillDemoAccount('SUP01', 'REG1')"
          >
            SUP01 • Supervisor (PIN 2345)
          </button>
          <button
            type="button"
            class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-200"
            @click="fillDemoAccount('ADM01', 'REG1')"
          >
            ADM01 • Admin (PIN 1234)
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
