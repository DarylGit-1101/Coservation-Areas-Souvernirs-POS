<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { Html5Qrcode } from 'html5-qrcode'

import { posApi, useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import { playScanFeedback } from '@/scanner/reverbClient'
import type { ScannerScanResponse } from '@/sync/apiClient'
import { useSyncStore } from '@/sync/syncStore'

const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const syncStore = useSyncStore()

const targetDeviceId = ref<string>('')
const quantity = ref(1)
const manualBarcode = ref('')
const cameraActive = ref(false)
const sending = ref(false)
const errorMessage = ref<string | null>(null)
const recentScans = ref<ScannerScanResponse[]>([])

const CAMERA_ELEMENT_ID = 'pos-phone-qr-reader'
let qrInstance: Html5Qrcode | null = null
let lastDecodedText = ''
let lastDecodedTime = 0

const registerDevices = computed(() =>
  catalogStore.devices.filter((d) => d.id !== authStore.device?.id),
)

const currency = computed(() => catalogStore.shopSettings.currency_code)

onMounted(() => {
  if (authStore.device?.paired_device_id) {
    targetDeviceId.value = authStore.device.paired_device_id
  } else {
    const firstReg = registerDevices.value.find((d) => d.type === 'register')
    if (firstReg) {
      targetDeviceId.value = firstReg.id
    }
  }
})

onUnmounted(() => {
  void stopCamera()
})

async function startCamera(): Promise<void> {
  errorMessage.value = null
  if (cameraActive.value) {
    return
  }

  try {
    qrInstance = new Html5Qrcode(CAMERA_ELEMENT_ID)
    await qrInstance.start(
      { facingMode: 'environment' },
      {
        fps: 10,
        qrbox: { width: 250, height: 160 },
      },
      (decodedText) => {
        const now = Date.now()
        if (decodedText === lastDecodedText && now - lastDecodedTime < 1400) {
          return
        }
        lastDecodedText = decodedText
        lastDecodedTime = now
        void transmitBarcode(decodedText)
      },
      () => {
        // Ignore frame-level not-found callbacks
      },
    )
    cameraActive.value = true
  } catch (err) {
    cameraActive.value = false
    errorMessage.value =
      err instanceof Error
        ? err.message
        : 'Camera access denied or unavailable (HTTPS or localhost required).'
  }
}

async function stopCamera(): Promise<void> {
  if (!qrInstance) {
    cameraActive.value = false
    return
  }

  try {
    if (cameraActive.value) {
      await qrInstance.stop()
    }
    qrInstance.clear()
  } catch {
    // Ignore stop errors during teardown
  } finally {
    qrInstance = null
    cameraActive.value = false
  }
}

async function transmitBarcode(rawBarcode: string): Promise<void> {
  const code = rawBarcode.trim()
  if (!code || sending.value) {
    return
  }

  if (!authStore.device) {
    errorMessage.value = 'No active scanner device session.'
    return
  }

  if (!syncStore.isOnline) {
    errorMessage.value =
      'Offline: Switch to Standalone POS Mode above to ring up sales directly on this phone.'
    playScanFeedback('error')
    return
  }

  sending.value = true
  errorMessage.value = null

  try {
    const res = await posApi.scanBarcode({
      barcode: code,
      scanner_device_id: authStore.device.id,
      target_device_id: targetDeviceId.value || undefined,
      quantity: quantity.value,
    })

    playScanFeedback(res.matched ? 'success' : 'error')
    recentScans.value.unshift(res)
    if (recentScans.value.length > 15) {
      recentScans.value.pop()
    }
    manualBarcode.value = ''
    quantity.value = 1
  } catch (err) {
    playScanFeedback('error')
    errorMessage.value = err instanceof Error ? err.message : 'Failed to broadcast scan.'
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-lg space-y-4 p-4">
    <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
      <div class="flex items-center justify-between">
        <div>
          <span
            class="inline-block rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800"
          >
            Reverb Live Beam
          </span>
          <h2 class="mt-1 text-lg font-extrabold text-slate-900">Phone Barcode Scanner Mode</h2>
        </div>
        <button
          type="button"
          class="rounded-xl px-4 py-2 text-xs font-bold text-white transition"
          :class="cameraActive ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700'"
          @click="cameraActive ? stopCamera() : startCamera()"
        >
          {{ cameraActive ? 'Stop Camera' : '📷 Start Camera' }}
        </button>
      </div>

      <!-- Target Register Pairing Selector -->
      <div class="mt-4 grid grid-cols-3 gap-2">
        <div class="col-span-2">
          <label class="block text-[11px] font-bold uppercase text-slate-500">
            Target Counter Register
          </label>
          <select
            v-model="targetDeviceId"
            class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-900"
          >
            <option value="">Use Default Paired Register</option>
            <option v-for="dev in registerDevices" :key="dev.id" :value="dev.id">
              {{ dev.name }} ({{ dev.code }})
            </option>
          </select>
        </div>

        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500">Qty</label>
          <div class="mt-1 flex items-center rounded-xl border border-slate-300 bg-slate-50">
            <button
              type="button"
              class="px-2.5 py-1.5 text-sm font-bold"
              @click="quantity = Math.max(1, quantity - 1)"
            >
              −
            </button>
            <span class="flex-1 text-center text-xs font-extrabold">{{ quantity }}</span>
            <button
              type="button"
              class="px-2.5 py-1.5 text-sm font-bold"
              @click="quantity = Math.min(99, quantity + 1)"
            >
              +
            </button>
          </div>
        </div>
      </div>

      <!-- Camera Viewport -->
      <div
        :id="CAMERA_ELEMENT_ID"
        class="mt-4 overflow-hidden rounded-2xl border border-dashed border-slate-300 bg-slate-950 text-center text-xs text-slate-400"
        :class="cameraActive ? 'min-h-[240px]' : 'py-10'"
      >
        <span v-if="!cameraActive">Tap "Start Camera" to scan souvenir barcodes</span>
      </div>

      <!-- Manual SKU / Barcode Fallback -->
      <form class="mt-4 flex gap-2" @submit.prevent="transmitBarcode(manualBarcode)">
        <input
          v-model="manualBarcode"
          type="text"
          placeholder="Or type barcode / SKU manually…"
          class="flex-1 rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-medium focus:border-emerald-600 focus:outline-none"
        />
        <button
          type="submit"
          class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800 disabled:opacity-50"
          :disabled="sending || !manualBarcode.trim()"
        >
          Beam
        </button>
      </form>

      <p
        v-if="errorMessage"
        class="mt-3 rounded-xl bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"
      >
        {{ errorMessage }}
      </p>
    </div>

    <!-- Recent Beamed Scans Feed -->
    <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
      <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">
        Recent Beamed Scans
      </h3>
      <p v-if="recentScans.length === 0" class="mt-2 text-xs text-slate-400">
        No scans beamed in this session yet.
      </p>
      <div v-else class="mt-3 space-y-2">
        <div
          v-for="(scan, idx) in recentScans"
          :key="idx"
          class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5 text-xs"
        >
          <div>
            <p class="font-bold text-slate-900">
              {{ scan.quantity }}x
              {{ scan.variant?.product_name ?? `Unmatched (${scan.barcode})` }}
            </p>
            <p class="font-mono text-[11px] text-slate-500">{{ scan.barcode }}</p>
          </div>
          <span
            class="rounded-lg px-2 py-1 font-bold"
            :class="
              scan.matched ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
            "
          >
            {{
              scan.variant
                ? formatMoney(scan.variant.price_cents, currency)
                : 'Not in catalog'
            }}
          </span>
        </div>
      </div>
    </div>
  </div>
</template>
