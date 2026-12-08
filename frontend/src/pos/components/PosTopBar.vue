<script setup lang="ts">
import { computed } from 'vue'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import { useShiftStore } from '@/shifts/shiftStore'
import SyncStatusPill from '@/sync/components/SyncStatusPill.vue'
import AppIcon from '@/ui/AppIcon.vue'

const emit = defineEmits<{
  openPinSwitch: []
  openEndDay: []
  openSetup: []
  signOut: []
}>()

const authStore = useAuthStore()
const catalogStore = useCatalogStore()
const shiftStore = useShiftStore()

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

const staffInitials = computed(() => {
  const name = authStore.user?.name?.trim() ?? ''
  if (!name) {
    return authStore.user?.staff_id?.slice(0, 2) ?? 'ST'
  }
  const parts = name.split(/\s+/).filter(Boolean)
  if (parts.length === 1) {
    return (parts[0] ?? 'ST').slice(0, 2).toUpperCase()
  }
  return `${parts[0]?.[0] ?? ''}${parts[parts.length - 1]?.[0] ?? ''}`.toUpperCase()
})
const roleBadge = computed(() => {
  switch (authStore.user?.role) {
    case 'admin':
      return { label: 'Admin', class: 'bg-rose-100 text-rose-800' }
    case 'supervisor':
      return { label: 'Supervisor', class: 'bg-amber-100 text-amber-800' }
    default:
      return { label: 'Cashier', class: 'bg-sky-100 text-sky-800' }
  }
})
</script>

<template>
  <header
    class="flex h-15 shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4"
  >
    <!-- Brand & Bound Terminal -->
    <div class="flex min-w-0 items-center gap-3">
      <div
        class="flex h-9 min-w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-700 px-2 font-mono text-xs font-bold text-white shadow-2xs"
      >
        {{ authStore.boundDevice?.code ?? 'POS' }}
      </div>
      <div class="min-w-0">
        <h1 class="truncate text-sm font-bold text-slate-900">
          {{ catalogStore.shopSettings.shop_name }}
        </h1>
        <p class="truncate text-[11px] text-slate-500">
          {{ authStore.boundDevice?.name ?? 'Register' }} • Float
          <span class="font-mono font-medium text-slate-700">
            {{ formatMoney(shiftStore.activeShift?.opening_float_cents ?? 0, currencyCode) }}
          </span>
        </p>
      </div>
    </div>

    <!-- Actions -->
    <div class="flex items-center gap-2">
      <SyncStatusPill interactive class="hidden sm:inline-flex" />

      <!-- Quick Cashier PIN Switcher -->
      <button
        type="button"
        class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 py-1 pl-1.5 pr-2.5 text-left transition hover:border-emerald-300 hover:bg-emerald-50/50"
        title="Quick switch cashier via PIN"
        @click="emit('openPinSwitch')"
      >
        <span
          class="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-900 text-[11px] font-bold text-white"
        >
          {{ staffInitials }}
        </span>
        <span class="hidden leading-tight md:block">
          <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-900">
            <span>{{ authStore.user?.name }}</span>
            <span
              class="rounded px-1.5 py-0.2 text-[9px] font-bold uppercase tracking-wide"
              :class="roleBadge.class"
            >
              {{ roleBadge.label }}
            </span>
          </span>
          <span class="flex items-center gap-1 text-[10px] font-medium text-emerald-700">
            <span class="font-mono">{{ authStore.user?.staff_id }}</span>
            <span>• Switch PIN</span>
          </span>
        </span>
        <AppIcon name="swap_horiz" size="sm" class="text-slate-400 md:ml-0.5" />
      </button>

      <button
        type="button"
        class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
        @click="emit('openEndDay')"
      >
        <AppIcon name="lock_clock" size="sm" />
        <span class="hidden sm:inline">End Day</span>
      </button>

      <button
        v-if="authStore.canManageTerminal"
        type="button"
        class="hidden items-center gap-1 rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-100 lg:inline-flex"
        title="Terminal Setup"
        @click="emit('openSetup')"
      >
        <AppIcon name="tune" size="sm" />
        <span>Setup</span>
      </button>

      <button
        type="button"
        class="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 transition hover:bg-slate-100"
        title="Sign Out"
        @click="emit('signOut')"
      >
        <AppIcon name="logout" size="sm" />
        <span class="hidden xl:inline">Sign Out</span>
      </button>
    </div>
  </header>
</template>
