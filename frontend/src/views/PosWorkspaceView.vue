<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore } from '@/pos/catalogStore'
import PinSwitchModal from '@/pos/components/PinSwitchModal.vue'
import PosRegisterPanel from '@/pos/components/PosRegisterPanel.vue'
import PhoneScannerPanel from '@/scanner/components/PhoneScannerPanel.vue'
import {
  disconnectReverbEcho,
  playScanFeedback,
  subscribeToRegisterScans,
  type BarcodeScannedBroadcast,
} from '@/scanner/reverbClient'
import { useHardwareScanner } from '@/scanner/useHardwareScanner'
import ShiftModal from '@/shifts/components/ShiftModal.vue'
import { useShiftStore } from '@/shifts/shiftStore'
import SyncStatusPill from '@/sync/components/SyncStatusPill.vue'
import { useSyncStore } from '@/sync/syncStore'

const router = useRouter()
const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const cartStore = useCartStore()
const shiftStore = useShiftStore()
const syncStore = useSyncStore()

const showPinSwitchModal = ref(false)
const showShiftModal = ref(false)
const remoteScanBanner = ref<string | null>(null)

function handleIncomingBarcode(code: string, quantity = 1, sourceLabel = 'Scanner'): void {
  const found = catalogStore.findByBarcodeOrSku(code)
  if (found) {
    cartStore.addVariant(found.variant, found.product, quantity)
    playScanFeedback('success')
    showBanner(`${sourceLabel}: +${String(quantity)} ${found.product.name}`)
  } else {
    playScanFeedback('error')
    showBanner(`${sourceLabel}: Unrecognized barcode "${code}"`)
  }
}

function handleReverbBroadcast(payload: BarcodeScannedBroadcast): void {
  handleIncomingBarcode(
    payload.barcode,
    payload.quantity,
    `Phone ${payload.scanner_device_code}`,
  )
}

function showBanner(text: string): void {
  remoteScanBanner.value = text
  window.setTimeout(() => {
    if (remoteScanBanner.value === text) {
      remoteScanBanner.value = null
    }
  }, 3000)
}

// Global USB/Bluetooth HID scanner active whenever in POS mode and no modal is open
useHardwareScanner(
  (barcode) => handleIncomingBarcode(barcode, 1, 'HID Scanner'),
  () => authStore.mode === 'pos' && !showPinSwitchModal.value && !showShiftModal.value,
)

function syncReverbSubscription(): void {
  if (authStore.isAuthenticated && authStore.device && authStore.mode === 'pos' && syncStore.isOnline) {
    subscribeToRegisterScans(authStore.device.id, handleReverbBroadcast)
  } else {
    disconnectReverbEcho()
  }
}

watch(
  () => [authStore.device?.id, authStore.token, authStore.mode, syncStore.isOnline],
  () => {
    syncReverbSubscription()
  },
)

onMounted(() => {
  syncReverbSubscription()
})

onUnmounted(() => {
  disconnectReverbEcho()
})

async function handleSignOut(): Promise<void> {
  disconnectReverbEcho()
  await authStore.logout()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <div class="min-h-screen bg-slate-100">
    <!-- Top POS Shell Header -->
    <header
      class="flex min-h-[3.75rem] flex-wrap items-center justify-between gap-2 bg-emerald-950 px-4 py-2 text-white shadow-md"
    >
      <div class="flex items-center gap-3">
        <span class="text-lg">🌿</span>
        <div>
          <p class="text-sm font-extrabold leading-tight">
            {{ catalogStore.shopSettings.shop_name }}
          </p>
          <p class="text-[11px] text-emerald-300">
            Device: <span class="font-mono font-bold">{{ authStore.device?.code }}</span>
          </p>
        </div>

        <!-- 1-Tap Mode Switcher (POS Register <-> Phone Scanner) -->
        <div class="ml-2 inline-flex rounded-xl bg-emerald-900/80 p-0.5 ring-1 ring-emerald-700/60">
          <button
            type="button"
            class="rounded-lg px-2.5 py-1 text-xs font-bold transition"
            :class="
              authStore.mode === 'pos'
                ? 'bg-white text-emerald-950 shadow-xs'
                : 'text-emerald-200 hover:text-white'
            "
            @click="authStore.setMode('pos')"
          >
            🖥️ POS Register
          </button>
          <button
            type="button"
            class="rounded-lg px-2.5 py-1 text-xs font-bold transition"
            :class="
              authStore.mode === 'scanner'
                ? 'bg-white text-emerald-950 shadow-xs'
                : 'text-emerald-200 hover:text-white'
            "
            @click="authStore.setMode('scanner')"
          >
            📱 Scanner
          </button>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <!-- Shift Status Button -->
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition"
          :class="
            shiftStore.hasOpenShift
              ? 'border-emerald-400/40 bg-emerald-900/60 text-emerald-100 hover:bg-emerald-800'
              : 'border-amber-400/50 bg-amber-900/60 text-amber-100 hover:bg-amber-800'
          "
          @click="showShiftModal = true"
        >
          <span>{{ shiftStore.hasOpenShift ? '🟢 Shift Open' : '⚪ Open Shift' }}</span>
        </button>

        <!-- Always-Visible Sync Status Pill -->
        <SyncStatusPill />

        <!-- Cashier Quick PIN Switch -->
        <button
          type="button"
          class="rounded-full border border-emerald-700 bg-emerald-900/70 px-3 py-1.5 text-xs font-semibold text-emerald-100 hover:bg-emerald-800"
          @click="showPinSwitchModal = true"
        >
          👤 {{ authStore.user?.staff_id }} • {{ authStore.user?.name }} ({{ authStore.user?.role }})
        </button>

        <button
          type="button"
          class="rounded-full px-2.5 py-1.5 text-xs font-semibold text-emerald-300 hover:bg-emerald-900 hover:text-white"
          @click="handleSignOut"
        >
          Sign Out
        </button>
      </div>
    </header>

    <!-- Live Beamed Scan Toast -->
    <div
      v-if="remoteScanBanner"
      class="bg-emerald-700 px-4 py-1.5 text-center text-xs font-bold text-white"
    >
      📡 {{ remoteScanBanner }}
    </div>

    <!-- Active Workspace Mode -->
    <PosRegisterPanel
      v-if="authStore.mode === 'pos'"
      @request-open-shift="showShiftModal = true"
    />
    <PhoneScannerPanel v-else />

    <!-- Modals -->
    <PinSwitchModal
      v-if="showPinSwitchModal"
      @close="showPinSwitchModal = false"
      @switched="syncReverbSubscription"
    />

    <ShiftModal v-if="showShiftModal" @close="showShiftModal = false" />
  </div>
</template>
