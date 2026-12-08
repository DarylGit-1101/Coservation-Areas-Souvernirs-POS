<script setup lang="ts">
import { computed } from 'vue'

import { useSyncStore } from '@/sync/syncStore'
import AppIcon from '@/ui/AppIcon.vue'
import { useToast } from '@/ui/useToast'

const props = withDefaults(
  defineProps<{
    interactive?: boolean
    compact?: boolean
  }>(),
  {
    interactive: false,
    compact: false,
  },
)

const syncStore = useSyncStore()
const toast = useToast()

const badgeState = computed(() => {
  if (syncStore.isSyncing) {
    return {
      label: 'Syncing...',
      dotClass: 'bg-emerald-500 animate-pulse',
      pillClass: 'border-emerald-200 bg-emerald-50 text-emerald-800',
      icon: 'sync',
    }
  }

  if (syncStore.failedCount > 0) {
    return {
      label: `${syncStore.failedCount} sync issue${syncStore.failedCount > 1 ? 's' : ''}`,
      dotClass: 'bg-rose-500',
      pillClass: 'border-rose-200 bg-rose-50 text-rose-800 hover:bg-rose-100',
      icon: 'sync_problem',
    }
  }

  if (!syncStore.isOnline) {
    return {
      label:
        syncStore.pendingCount > 0 && !props.compact
          ? `Offline • ${syncStore.pendingCount} queued`
          : 'Offline',
      dotClass: 'bg-amber-500',
      pillClass: 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100',
      icon: 'cloud_off',
    }
  }

  return {
    label:
      syncStore.pendingCount > 0 && !props.compact
        ? `Online • ${syncStore.pendingCount} queued`
        : 'Online',
    dotClass: 'bg-emerald-500',
    pillClass: 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100',
    icon: 'cloud_done',
  }
})

async function handleClick(): Promise<void> {
  if (!props.interactive) {
    return
  }
  if (!syncStore.isOnline) {
    toast.warning('Offline mode — queued items will sync automatically when online.')
    return
  }
  toast.info('Syncing with server...')
  await syncStore.syncNow()
  if (syncStore.lastError) {
    toast.error(syncStore.lastError)
  } else {
    toast.success('POS data is up to date.')
  }
}
</script>

<template>
  <component
    :is="interactive ? 'button' : 'span'"
    :type="interactive ? 'button' : undefined"
    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold transition"
    :class="badgeState.pillClass"
    :title="interactive ? (syncStore.isOnline ? 'Click to sync now' : 'Device is offline') : undefined"
    @click="handleClick"
  >
    <AppIcon
      v-if="syncStore.isSyncing || syncStore.failedCount > 0"
      :name="badgeState.icon"
      size="sm"
      :class="syncStore.isSyncing ? 'animate-spin' : ''"
    />
    <span v-else class="h-2 w-2 rounded-full" :class="badgeState.dotClass" />
    <span>{{ badgeState.label }}</span>
  </component>
</template>
