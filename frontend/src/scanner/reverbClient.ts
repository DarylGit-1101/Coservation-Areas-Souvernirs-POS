import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

import { getActiveBearerToken } from '@/pos/authStore'

export interface BarcodeScannedBroadcast {
  target_device_id: string
  scanner_device_id: string
  scanner_device_code: string
  barcode: string
  quantity: number
  scanned_at: string
  variant: {
    id: number
    product_id: number
    product_name: string | null
    variant_name: string
    sku: string
    barcode: string | null
    price_cents: number
  } | null
}

let echoInstance: Echo<'reverb'> | null = null
let subscribedDeviceId: string | null = null

function resolveApiBaseUrl(): string {
  const raw =
    (import.meta.env.VITE_API_URL as string | undefined) ?? 'http://localhost:8000/api'
  return raw.replace(/\/+$/, '')
}

export function createReverbEcho(): Echo<'reverb'> | null {
  const appKey = (import.meta.env.VITE_REVERB_APP_KEY as string | undefined) ?? ''
  if (!appKey) {
    return null
  }

  const wsHost = (import.meta.env.VITE_REVERB_HOST as string | undefined) ?? 'localhost'
  const portRaw = Number(import.meta.env.VITE_REVERB_PORT ?? 8080)
  const port = Number.isFinite(portRaw) && portRaw > 0 ? portRaw : 8080
  const scheme = (import.meta.env.VITE_REVERB_SCHEME as string | undefined) ?? 'http'
  const forceTLS = scheme === 'https'
  const authEndpoint = `${resolveApiBaseUrl()}/broadcasting/auth`

  return new Echo({
    broadcaster: 'reverb',
    Pusher,
    key: appKey,
    wsHost,
    wsPort: port,
    wssPort: port,
    forceTLS,
    enabledTransports: ['ws', 'wss'],
    authEndpoint,
    channelAuthorization: {
      endpoint: authEndpoint,
      transport: 'ajax',
      customHandler: ({ socketId, channelName }, callback) => {
        const token = getActiveBearerToken()
        fetch(authEndpoint, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
          },
          body: JSON.stringify({
            socket_id: socketId,
            channel_name: channelName,
          }),
        })
          .then(async (res) => {
            if (!res.ok) {
              throw new Error(`Channel auth failed (${String(res.status)})`)
            }
            const data = (await res.json()) as { auth: string; channel_data?: string }
            callback(null, data)
          })
          .catch((err: unknown) => {
            const errorObj = err instanceof Error ? err : new Error('Channel authorization error')
            callback(errorObj, null)
          })
      },
    },
  })
}

export function subscribeToRegisterScans(
  deviceId: string,
  onScan: (event: BarcodeScannedBroadcast) => void,
): () => void {
  disconnectReverbEcho()

  const echo = createReverbEcho()
  if (!echo) {
    return () => {}
  }

  echoInstance = echo
  subscribedDeviceId = deviceId

  const channelName = `pos.register.${deviceId}`
  echo.private(channelName).listen('.barcode.scanned', (payload: BarcodeScannedBroadcast) => {
    onScan(payload)
  })

  return () => {
    disconnectReverbEcho()
  }
}

export function disconnectReverbEcho(): void {
  if (echoInstance) {
    if (subscribedDeviceId) {
      echoInstance.leave(`pos.register.${subscribedDeviceId}`)
      subscribedDeviceId = null
    }
    echoInstance.disconnect()
    echoInstance = null
  }
}

/**
 * Play crisp audio beep + haptic vibration feedback on scan success or error.
 */
export function playScanFeedback(kind: 'success' | 'error' = 'success'): void {
  if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
    navigator.vibrate(kind === 'success' ? 60 : [80, 50, 80])
  }

  if (typeof window === 'undefined') {
    return
  }

  const AudioCtx =
    window.AudioContext ??
    (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext
  if (!AudioCtx) {
    return
  }

  try {
    const ctx = new AudioCtx()
    const osc = ctx.createOscillator()
    const gain = ctx.createGain()

    osc.type = kind === 'success' ? 'sine' : 'sawtooth'
    osc.frequency.value = kind === 'success' ? 1046 : 240
    gain.gain.value = 0.12

    osc.connect(gain)
    gain.connect(ctx.destination)

    osc.start()
    osc.stop(ctx.currentTime + (kind === 'success' ? 0.08 : 0.18))
    osc.onended = () => {
      void ctx.close()
    }
  } catch {
    // Ignore audio context errors when browser autoplay blocks un-interacted audio
  }
}
