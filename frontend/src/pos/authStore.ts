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
export const META_BOUND_DEVICE = 'bound_device'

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
  const boundDevice = ref<DeviceRecord | null>(null)
  const device = ref<DeviceRecord | null>(null)
  const mode = ref<'pos' | 'scanner'>('pos')
  const hydrated = ref(false)

  const isAuthenticated = computed(() => Boolean(token.value && user.value))
  const isTerminalConfigured = computed(() => Boolean(boundDevice.value))
  const isAdmin = computed(() => user.value?.role === 'admin')
  const canOverridePin = computed(
    () => user.value?.role === 'admin' || user.value?.role === 'supervisor',
  )
  const canViewExpectedCash = canOverridePin
  const canManageTerminal = isAdmin

  async function persistBoundDevice(): Promise<void> {
    if (!boundDevice.value) {
      await posDb.meta.delete(META_BOUND_DEVICE)
      return
    }

    await posDb.meta.put({
      key: META_BOUND_DEVICE,
      value: { ...boundDevice.value },
      updated_at: new Date().toISOString(),
    })
  }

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
    const [boundRecord, sessionRecord] = await Promise.all([
      posDb.meta.get(META_BOUND_DEVICE),
      posDb.meta.get(META_AUTH_SESSION),
    ])

    const savedBound = boundRecord?.value as DeviceRecord | undefined
    boundDevice.value = savedBound?.id && savedBound?.code ? savedBound : null

    const session = sessionRecord?.value as PersistedAuthSession | undefined

    if (session?.token && session.user?.staff_id) {
      token.value = session.token
      user.value = session.user
      device.value = session.device ?? boundDevice.value ?? null
      mode.value = session.mode ?? (device.value?.type === 'mobile' ? 'scanner' : 'pos')
      setActiveBearerToken(session.token)
    } else {
      token.value = null
      user.value = null
      device.value = boundDevice.value
      mode.value = boundDevice.value?.type === 'mobile' ? 'scanner' : 'pos'
      setActiveBearerToken(null)
    }

    hydrated.value = true
  }

  async function bindDevice(nextDevice: DeviceRecord): Promise<void> {
    const cleanDevice: DeviceRecord = {
      id: nextDevice.id,
      code: nextDevice.code,
      name: nextDevice.name,
      type: nextDevice.type,
      paired_device_id: nextDevice.paired_device_id ?? null,
      last_seen_at: nextDevice.last_seen_at ?? null,
      last_synced_at: nextDevice.last_synced_at ?? null,
    }

    boundDevice.value = cleanDevice
    device.value = cleanDevice
    mode.value = cleanDevice.type === 'mobile' ? 'scanner' : 'pos'
    await persistBoundDevice()
    if (isAuthenticated.value) {
      await persistSession()
    }
  }

  async function unbindDevice(): Promise<void> {
    boundDevice.value = null
    device.value = null
    mode.value = 'pos'
    await persistBoundDevice()
    if (isAuthenticated.value) {
      await persistSession()
    }
  }

  async function login(staffId: string, password: string, deviceCode?: string): Promise<void> {
    const normalizedDeviceCode =
      deviceCode?.trim().toUpperCase() || boundDevice.value?.code || undefined
    const res = await posApi.login(
      staffId.trim().toUpperCase(),
      password,
      normalizedDeviceCode,
    )
    token.value = res.token
    user.value = res.user
    device.value = res.device ?? boundDevice.value
    if (res.device && boundDevice.value?.code === res.device.code) {
      boundDevice.value = res.device
      await persistBoundDevice()
    }
    mode.value = device.value?.type === 'mobile' ? 'scanner' : 'pos'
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
    device.value = boundDevice.value
    mode.value = boundDevice.value?.type === 'mobile' ? 'scanner' : 'pos'
    setActiveBearerToken(null)
    await posDb.meta.delete(META_AUTH_SESSION)
  }

  return {
    token,
    user,
    boundDevice,
    device,
    mode,
    hydrated,
    isAuthenticated,
    isTerminalConfigured,
    isAdmin,
    canOverridePin,
    canViewExpectedCash,
    canManageTerminal,
    hydrate,
    bindDevice,
    unbindDevice,
    login,
    pinSwitch,
    verifySupervisorPin,
    setMode,
    logout,
  }
})
