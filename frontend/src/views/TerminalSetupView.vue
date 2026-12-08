<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { posApi, useAuthStore } from '@/pos/authStore'
import type { DeviceType } from '@/pos/types'
import { useShiftStore } from '@/shifts/shiftStore'
import type { DeviceWithShiftRecord } from '@/sync/apiClient'
import { useSyncStore } from '@/sync/syncStore'

const router = useRouter()
const authStore = useAuthStore()
const shiftStore = useShiftStore()
const syncStore = useSyncStore()

// Admin sign-in state (shown when not yet signed in as Admin/Supervisor)
const staffId = ref('')
const password = ref('')
const signingIn = ref(false)
const authError = ref<string | null>(null)

// Setup state (shown once Admin/Supervisor is authenticated)
const activeTab = ref<'existing' | 'new'>('existing')
const devices = ref<DeviceWithShiftRecord[]>([])
const loadingDevices = ref(false)
const bindingDeviceId = ref<string | null>(null)
const setupError = ref<string | null>(null)

// Create new device form
const newCode = ref('')
const newName = ref('')
const newType = ref<DeviceType>('register')
const creatingDevice = ref(false)

const isManagerSignedIn = computed(() => authStore.isAuthenticated && authStore.canManageTerminal)

async function loadDevices(): Promise<void> {
  if (!isManagerSignedIn.value) {
    return
  }

  loadingDevices.value = true
  setupError.value = null
  try {
    const res = await posApi.listDevices()
    devices.value = res.devices
    if (res.devices.length === 0) {
      activeTab.value = 'new'
    }
  } catch (err) {
    setupError.value = err instanceof Error ? err.message : 'Unable to load devices from server.'
  } finally {
    loadingDevices.value = false
  }
}

async function handleManagerLogin(): Promise<void> {
  if (!staffId.value.trim() || !password.value) {
    return
  }

  signingIn.value = true
  authError.value = null

  try {
    await authStore.login(staffId.value, password.value)
    if (!authStore.canManageTerminal) {
      await authStore.logout()
      authError.value = 'Supervisor or Admin account required to set up this terminal.'
      return
    }
    staffId.value = ''
    password.value = ''
    await loadDevices()
  } catch (err) {
    authError.value = err instanceof Error ? err.message : 'Unable to sign in.'
  } finally {
    signingIn.value = false
  }
}

async function completeBind(device: DeviceWithShiftRecord): Promise<void> {
  bindingDeviceId.value = device.id
  setupError.value = null

  try {
    await authStore.bindDevice(device)
    if (syncStore.isOnline) {
      await syncStore.syncNow({ forceFullCatalog: true })
    }
    await shiftStore.syncActiveShiftFromServer(device.id)
    await router.replace({ name: shiftStore.hasOpenShift ? 'pos' : 'shift-open' })
  } catch (err) {
    setupError.value = err instanceof Error ? err.message : 'Failed to bind terminal.'
  } finally {
    bindingDeviceId.value = null
  }
}

async function handleCreateDevice(): Promise<void> {
  if (!newCode.value.trim() || !newName.value.trim()) {
    return
  }

  creatingDevice.value = true
  setupError.value = null

  try {
    const res = await posApi.createDevice({
      code: newCode.value.trim().toUpperCase(),
      name: newName.value.trim(),
      type: newType.value,
    })
    await completeBind(res.device)
  } catch (err) {
    setupError.value = err instanceof Error ? err.message : 'Unable to register device.'
  } finally {
    creatingDevice.value = false
  }
}

async function handleUnbind(): Promise<void> {
  await authStore.unbindDevice()
  await shiftStore.loadActiveShift(null)
}

async function handleSignOut(): Promise<void> {
  await authStore.logout()
  if (authStore.isTerminalConfigured) {
    await router.replace({ name: 'login' })
  }
}

onMounted(() => {
  if (isManagerSignedIn.value) {
    void loadDevices()
  }
})
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 p-4">
    <div class="w-full max-w-lg rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
      <div class="flex items-start justify-between border-b border-slate-100 pb-4">
        <div>
          <span
            class="inline-block rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700"
          >
            Terminal Setup
          </span>
          <h1 class="mt-1.5 text-lg font-bold text-slate-900">Conservation Souvenirs POS</h1>
          <p class="mt-0.5 text-xs text-slate-500">
            Configure this machine once. Cashiers will only see checkout once a shift is open.
          </p>
        </div>

        <button
          v-if="authStore.isTerminalConfigured"
          type="button"
          class="rounded-md border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"
          @click="router.push({ name: authStore.isAuthenticated ? 'pos' : 'login' })"
        >
          Back
        </button>
      </div>

      <!-- Step 1: Manager Authentication -->
      <section v-if="!isManagerSignedIn" class="mt-5">
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
          <strong class="font-semibold">Admin or Supervisor required.</strong>
          Sign in with a manager Staff ID to bind this machine to a register.
        </div>

        <form class="mt-4 space-y-4" @submit.prevent="handleManagerLogin">
          <div>
            <label for="setup-staff-id" class="block text-xs font-medium text-slate-700">
              Admin / Supervisor Staff ID
            </label>
            <input
              id="setup-staff-id"
              v-model="staffId"
              type="text"
              required
              autofocus
              placeholder="e.g. ADM01"
              autocomplete="username"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 font-mono text-sm uppercase text-slate-900 focus:border-slate-900 focus:outline-none"
            />
          </div>

          <div>
            <label for="setup-password" class="block text-xs font-medium text-slate-700">
              Password
            </label>
            <input
              id="setup-password"
              v-model="password"
              type="password"
              required
              autocomplete="current-password"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
            />
          </div>

          <p
            v-if="authError"
            role="alert"
            class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700"
          >
            {{ authError }}
          </p>

          <button
            type="submit"
            class="w-full rounded-md bg-slate-900 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-50"
            :disabled="signingIn || !staffId.trim() || !password"
          >
            {{ signingIn ? 'Verifying...' : 'Continue to Terminal Setup' }}
          </button>
        </form>
      </section>

      <!-- Step 2: Select or Create Register -->
      <section v-else class="mt-5 space-y-4">
        <div
          class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs"
        >
          <span class="text-slate-600">
            Signed in as
            <strong class="font-mono text-slate-900">{{ authStore.user?.staff_id }}</strong>
            ({{ authStore.user?.role }})
          </span>
          <button
            type="button"
            class="font-medium text-slate-700 underline hover:text-slate-900"
            @click="handleSignOut"
          >
            Sign Out
          </button>
        </div>

        <div
          v-if="authStore.boundDevice"
          class="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs"
        >
          <div>
            <p class="font-semibold text-emerald-900">
              Currently bound to {{ authStore.boundDevice.code }} — {{ authStore.boundDevice.name }}
            </p>
            <p class="text-emerald-700">Type: {{ authStore.boundDevice.type }}</p>
          </div>
          <button
            type="button"
            class="rounded-md border border-emerald-300 bg-white px-2.5 py-1 text-xs font-medium text-emerald-800 hover:bg-emerald-100"
            @click="handleUnbind"
          >
            Unbind
          </button>
        </div>

        <!-- Tabs -->
        <div class="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1 text-xs font-semibold">
          <button
            type="button"
            class="rounded-md py-2 transition"
            :class="
              activeTab === 'existing'
                ? 'bg-white text-slate-900 shadow-xs'
                : 'text-slate-600 hover:text-slate-900'
            "
            @click="activeTab = 'existing'"
          >
            Select Existing Register
          </button>
          <button
            type="button"
            class="rounded-md py-2 transition"
            :class="
              activeTab === 'new'
                ? 'bg-white text-slate-900 shadow-xs'
                : 'text-slate-600 hover:text-slate-900'
            "
            @click="activeTab = 'new'"
          >
            Register New Machine
          </button>
        </div>

        <p
          v-if="setupError"
          role="alert"
          class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700"
        >
          {{ setupError }}
        </p>

        <!-- Existing Devices List -->
        <div v-if="activeTab === 'existing'" class="space-y-2.5">
          <div class="flex items-center justify-between">
            <p class="text-xs font-medium text-slate-600">Active registers &amp; mobile devices</p>
            <button
              type="button"
              class="text-xs font-medium text-slate-700 hover:text-slate-900"
              :disabled="loadingDevices"
              @click="loadDevices"
            >
              {{ loadingDevices ? 'Refreshing...' : 'Refresh' }}
            </button>
          </div>

          <div
            v-if="loadingDevices && devices.length === 0"
            class="rounded-lg border border-dashed border-slate-200 py-8 text-center text-xs text-slate-500"
          >
            Loading devices...
          </div>

          <div
            v-else-if="devices.length === 0"
            class="rounded-lg border border-dashed border-slate-200 py-8 text-center text-xs text-slate-500"
          >
            No active devices found. Switch to "Register New Machine" to create one.
          </div>

          <ul v-else class="space-y-2">
            <li
              v-for="item in devices"
              :key="item.id"
              class="flex items-center justify-between rounded-lg border border-slate-200 p-3 transition hover:border-slate-300"
            >
              <div>
                <div class="flex items-center gap-2">
                  <span class="font-mono text-sm font-bold text-slate-900">{{ item.code }}</span>
                  <span
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-slate-600"
                  >
                    {{ item.type }}
                  </span>
                  <span
                    v-if="item.active_shift"
                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700"
                  >
                    Shift Open
                  </span>
                </div>
                <p class="mt-0.5 text-xs text-slate-600">{{ item.name }}</p>
              </div>

              <button
                type="button"
                class="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800 disabled:opacity-50"
                :disabled="bindingDeviceId !== null"
                @click="completeBind(item)"
              >
                {{ bindingDeviceId === item.id ? 'Binding...' : 'Use This Machine' }}
              </button>
            </li>
          </ul>
        </div>

        <!-- Register New Device Form -->
        <form v-else class="space-y-4" @submit.prevent="handleCreateDevice">
          <div>
            <label for="device-code" class="block text-xs font-medium text-slate-700">
              Register / Device Code
            </label>
            <input
              id="device-code"
              v-model="newCode"
              type="text"
              required
              maxlength="16"
              placeholder="e.g. REG2 or MOB1"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 font-mono text-sm uppercase text-slate-900 focus:border-slate-900 focus:outline-none"
            />
            <p class="mt-1 text-[11px] text-slate-500">
              Letters, numbers, hyphens, or underscores only (max 16 chars).
            </p>
          </div>

          <div>
            <label for="device-name" class="block text-xs font-medium text-slate-700">
              Machine Display Name
            </label>
            <input
              id="device-name"
              v-model="newName"
              type="text"
              required
              maxlength="100"
              placeholder="e.g. Main Counter #2"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
            />
          </div>

          <div>
            <span class="block text-xs font-medium text-slate-700">Device Type</span>
            <div class="mt-1.5 grid grid-cols-2 gap-2">
              <button
                type="button"
                class="rounded-lg border p-3 text-left transition"
                :class="
                  newType === 'register'
                    ? 'border-slate-900 bg-slate-50'
                    : 'border-slate-200 hover:border-slate-300'
                "
                @click="newType = 'register'"
              >
                <p class="text-xs font-semibold text-slate-900">Counter Register</p>
                <p class="mt-0.5 text-[11px] text-slate-500">Desktop / tablet checkout counter</p>
              </button>
              <button
                type="button"
                class="rounded-lg border p-3 text-left transition"
                :class="
                  newType === 'mobile'
                    ? 'border-slate-900 bg-slate-50'
                    : 'border-slate-200 hover:border-slate-300'
                "
                @click="newType = 'mobile'"
              >
                <p class="text-xs font-semibold text-slate-900">Mobile Device</p>
                <p class="mt-0.5 text-[11px] text-slate-500">Phone scanner &amp; roving POS</p>
              </button>
            </div>
          </div>

          <button
            type="submit"
            class="w-full rounded-md bg-slate-900 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-50"
            :disabled="creatingDevice || !newCode.trim() || !newName.trim()"
          >
            {{ creatingDevice ? 'Registering & Binding...' : 'Register & Bind This Machine' }}
          </button>
        </form>
      </section>
    </div>
  </main>
</template>
