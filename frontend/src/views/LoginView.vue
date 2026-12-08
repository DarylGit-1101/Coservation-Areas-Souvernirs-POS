<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useShiftStore } from '@/shifts/shiftStore'
import { useSyncStore } from '@/sync/syncStore'
import AppIcon from '@/ui/AppIcon.vue'
import AuthCardShell from '@/ui/AuthCardShell.vue'
import BaseAlert from '@/ui/BaseAlert.vue'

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
  <AuthCardShell
    title="Conservation Souvenirs POS"
    subtitle="Staff Sign-In"
    max-width="sm"
    :device="authStore.boundDevice"
  >
    <form class="space-y-4" @submit.prevent="handleLogin">
      <div>
        <label for="staff-id" class="block text-xs font-medium text-slate-700">Staff ID</label>
        <input
          id="staff-id"
          v-model="staffId"
          type="text"
          required
          autofocus
          placeholder="e.g. CSH01"
          autocomplete="username"
          class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 font-mono text-sm uppercase text-slate-900 transition focus:border-emerald-600 focus:outline-none"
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
          class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-emerald-600 focus:outline-none"
        />
      </div>

      <BaseAlert v-if="errorMessage" tone="error">
        {{ errorMessage }}
      </BaseAlert>

      <button
        type="submit"
        class="w-full rounded-xl bg-emerald-700 py-2.5 text-sm font-semibold text-white shadow-2xs transition hover:bg-emerald-800 disabled:opacity-50"
        :disabled="loading || !staffId.trim() || !password"
      >
        {{ loading ? 'Signing in...' : 'Sign In' }}
      </button>
    </form>

    <template #footer>
      <div class="text-center">
        <button
          type="button"
          class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800"
          @click="router.push({ name: 'setup' })"
        >
          <AppIcon name="tune" size="sm" />
          <span>Terminal Setup (Admin)</span>
        </button>
      </div>
    </template>
  </AuthCardShell>
</template>
