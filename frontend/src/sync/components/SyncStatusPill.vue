<script setup lang="ts">
import { computed, ref } from 'vue'

import { useSyncStore } from '@/sync/syncStore'

const syncStore = useSyncStore()
const showPopover = ref(false)

const statusBadge = computed(() => {
  if (syncStore.isSyncing) {
    return {
      label: 'Syncing…',
      dotClass: 'bg-amber-400 animate-pulse',
      pillClass: 'bg-amber-950/50 text-amber-100 border-amber-500/40',
    }
  }

  if (!syncStore.isOnline) {
    const suffix =
      syncStore.pendingCount > 0 ? ` • ${String(syncStore.pendingCount)} queued` : ''
    return {
      label: `Offline${suffix}`,
      dotClass: 'bg-amber-400',
      pillClass: 'bg-amber-950/60 text-amber-100 border-amber-500/50',
    }
  }

  if (syncStore.failedCount > 0) {
    return {
      label: `Sync Retry (${String(syncStore.failedCount)})`,
      dotClass: 'bg-rose-400',
      pillClass: 'bg-rose-950/60 text-rose-100 border-rose-500/50',
    }
  }

  if (syncStore.pendingCount > 0) {
    return {
      label: `Online • ${String(syncStore.pendingCount)} pending`,
      dotClass: 'bg-sky-400',
      pillClass: 'bg-sky-950/50 text-sky-100 border-sky-400/40',
    }
  }

  return {
    label: 'Online • Synced',
    dotClass: 'bg-emerald-400',
    pillClass: 'bg-emerald-950/50 text-emerald-100 border-emerald-400/40',
  }
})

const formattedLastSync = computed(() => {
  if (!syncStore.lastSyncedAt) {
    return 'Never'
  }
  const d = new Date(syncStore.lastSyncedAt)
  return Number.isNaN(d.getTime()) ? syncStore.lastSyncedAt : d.toLocaleTimeString()
})
</script>

<template>
  <div class="relative">
    <button
      type="button"
      class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-semibold transition hover:brightness-110"
      :class="statusBadge.pillClass"
      @click="showPopover = !showPopover"
    >
      <span class="h-2 w-2 rounded-full" :class="statusBadge.dotClass" />
      <span>{{ statusBadge.label }}</span>
    </button>

    <div
      v-if="showPopover"
      class="absolute right-0 z-50 mt-2 w-80 rounded-xl border border-slate-200 bg-white p-4 text-slate-800 shadow-xl"
    >
      <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
        <div>
          <p class="text-sm font-bold text-slate-900">Offline Sync Outbox</p>
          <p class="text-xs text-slate-500">Last catalog sync: {{ formattedLastSync }}</p>
        </div>
        <button
          type="button"
          class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
          @click="showPopover = false"
        >
          ✕
        </button>
      </div>

      <div class="mt-3 space-y-2 text-xs">
        <div class="flex justify-between rounded-lg bg-slate-50 px-3 py-2">
          <span class="text-slate-600">Queued Outbox Events</span>
          <span class="font-bold text-slate-900">{{ syncStore.pendingCount }}</span>
        </div>
        <div class="flex justify-between rounded-lg bg-slate-50 px-3 py-2">
          <span class="text-slate-600">Unsynced Sales</span>
          <span class="font-bold text-slate-900">{{ syncStore.pendingSalesCount }}</span>
        </div>
        <div
          v-if="syncStore.lastError"
          class="rounded-lg border border-rose-200 bg-rose-50 p-2.5 text-rose-700"
        >
          {{ syncStore.lastError }}
        </div>

        <div
          v-if="syncStore.outboxItems.length > 0"
          class="max-h-36 space-y-1 overflow-y-auto rounded-lg border border-slate-100 p-2"
        >
          <div
            v-for="item in syncStore.outboxItems"
            :key="item.id"
            class="flex items-center justify-between text-[11px]"
          >
            <span class="font-mono text-slate-700">{{ item.type }}</span>
            <span
              class="rounded px-1.5 py-0.5 font-medium"
              :class="
                item.status === 'failed'
                  ? 'bg-rose-100 text-rose-700'
                  : 'bg-amber-100 text-amber-800'
              "
            >
              {{ item.status }}
            </span>
          </div>
        </div>
      </div>

      <div class="mt-3 grid grid-cols-2 gap-2">
        <button
          type="button"
          class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
          :disabled="!syncStore.isOnline || syncStore.isSyncing"
          @click="syncStore.syncNow()"
        >
          {{ syncStore.isSyncing ? 'Syncing…' : 'Sync Now' }}
        </button>
        <button
          type="button"
          class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
          :disabled="!syncStore.isOnline || syncStore.isSyncing"
          @click="syncStore.syncNow({ forceFullCatalog: true })"
        >
          Full Reload
        </button>
      </div>
    </div>
  </div>
</template>
