import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import { PosApiClient, type VerifyPinResponse } from '@/sync/apiClient'
import {
  posDb,
  type AuthUserSnapshot,
  type DeviceRecord,
  type PersistedAuthSession,
} from '@/sync/db'

export const META_AUTH_SESSION = 'auth_session'

let currentBearerToken: string | null = null

export function getActiveBearerToken(): string | null {
  return currentBearerToken
}

export function setActiveBearerToken(token: string | null): void {
  currentBearerToken = token
}

export const posApi = new PosApiClient({
  getToken: () => currentBearerToken,
})

export const useAuthStore = defineStore('auth', () => {
  const token = ref<string | null>(null)
  const user = ref<AuthUserSnapshot | null>(null)
  const device = ref<DeviceRecord | null>(null)
  const mode = ref<'pos' | 'scanner'>('pos')
  const hydrated = ref(false)

  const isAuthenticated = computed(() => Boolean(token.value && user.value))
  const canOverridePin = computed(
    () => user.value?.role === 'admin' || user.value?.role === 'supervisor',
  )

  async function persistSession(): Promise<void> {
    if (!token.value || !user.value) {
      await posDb.meta.delete(META_AUTH_SESSION)
      return
    }

    const session: PersistedAuthSession = {
      token: token.value,
      user: { ...user.value },
      device: device.value ? { ...device.value } : null,
      mode: mode.value,
    }

    await posDb.meta.put({
      key: META_AUTH_SESSION,
      value: session,
      updated_at: new Date().toISOString(),
    })
  }

  async function hydrate(): Promise<void> {
    const record = await posDb.meta.get(META_AUTH_SESSION)
    const session = record?.value as PersistedAuthSession | undefined

    if (session?.token && session.user?.staff_id) {
      token.value = session.token
      user.value = session.user
      device.value = session.device ?? null
      mode.value = session.mode ?? (session.device?.type === 'mobile' ? 'scanner' : 'pos')
      setActiveBearerToken(session.token)
    } else {
      token.value = null
      user.value = null
      device.value = null
      setActiveBearerToken(null)
    }

    hydrated.value = true
  }

  async function login(staffId: string, password: string, deviceCode?: string): Promise<void> {
    const normalizedDeviceCode = deviceCode?.trim().toUpperCase() || undefined
    const res = await posApi.login(
      staffId.trim().toUpperCase(),
      password,
      normalizedDeviceCode,
    )
    token.value = res.token
    user.value = res.user
    device.value = res.device
    mode.value = res.device?.type === 'mobile' ? 'scanner' : 'pos'
    setActiveBearerToken(res.token)
    await persistSession()
  }

  async function pinSwitch(pin: string): Promise<void> {
    if (!device.value) {
      throw new Error('No active device registered for PIN switch.')
    }

    const res = await posApi.pinSwitch(pin, device.value.code)
    token.value = res.token
    user.value = res.user
    device.value = res.device
    setActiveBearerToken(res.token)
    await persistSession()
  }

  async function verifySupervisorPin(pin: string, action: string): Promise<VerifyPinResponse> {
    return posApi.verifyPin(pin, action, device.value?.code)
  }

  async function setMode(nextMode: 'pos' | 'scanner'): Promise<void> {
    mode.value = nextMode
    if (isAuthenticated.value) {
      await persistSession()
    }
  }

  async function logout(): Promise<void> {
    if (token.value) {
      try {
        await posApi.logout()
      } catch {
        // Allow local sign-out even if the network or token is unavailable
      }
    }

    token.value = null
    user.value = null
    device.value = null
    mode.value = 'pos'
    setActiveBearerToken(null)
    await posDb.meta.delete(META_AUTH_SESSION)
  }

  return {
    token,
    user,
    device,
    mode,
    hydrated,
    isAuthenticated,
    canOverridePin,
    hydrate,
    login,
    pinSwitch,
    verifySupervisorPin,
    setMode,
    logout,
  }
})
