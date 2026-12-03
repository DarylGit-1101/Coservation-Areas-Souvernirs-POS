import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import { posApi, useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { posDb, type OutboxRecord } from './db'
import {
  flushOutbox,
  META_LAST_BOOTSTRAP_TIME,
  syncCatalogFromServer,
} from './syncEngine'

export const useSyncStore = defineStore('sync', () => {
  const isOnline = ref<boolean>(typeof navigator !== 'undefined' ? navigator.onLine : true)
  const isSyncing = ref<boolean>(false)
  const outboxItems = ref<OutboxRecord[]>([])
  const lastSyncedAt = ref<string | null>(null)
  const lastError = ref<string | null>(null)
  let listenersAttached = false

  const pendingCount = computed(() => outboxItems.value.length)
  const failedCount = computed(
    () => outboxItems.value.filter((item) => item.status === 'failed').length,
  )
  const pendingSalesCount = computed(
    () => outboxItems.value.filter((item) => item.type === 'sale_create').length,
  )

  async function refreshOutboxState(): Promise<void> {
    const [queue, metaRow] = await Promise.all([
      posDb.outbox.orderBy('seq').toArray(),
      posDb.meta.get(META_LAST_BOOTSTRAP_TIME),
    ])

    outboxItems.value = queue
    if (typeof metaRow?.value === 'string') {
      lastSyncedAt.value = metaRow.value
    }
  }

  async function syncNow(options: { forceFullCatalog?: boolean } = {}): Promise<void> {
    const authStore = useAuthStore()
    if (!authStore.isAuthenticated || isSyncing.value || !isOnline.value) {
      await refreshOutboxState()
      return
    }

    isSyncing.value = true
    lastError.value = null

    try {
      // 1. Always replay queued offline shifts & sales first
      const outboxResult = await flushOutbox(posDb, posApi)
      if (outboxResult.lastError) {
        lastError.value = outboxResult.lastError
      }

      // 2. Refresh catalog delta (or full catalog) and reload reactive Pinia state
      const catalogResult = await syncCatalogFromServer(posDb, posApi, {
        forceFull: options.forceFullCatalog,
      })
      lastSyncedAt.value = catalogResult.serverTime

      const catalogStore = useCatalogStore()
      await catalogStore.loadFromIndexedDb()
    } catch (err) {
      lastError.value = err instanceof Error ? err.message : 'Sync failed'
    } finally {
      isSyncing.value = false
      await refreshOutboxState()
    }
  }

  function attachNetworkListeners(): void {
    if (listenersAttached || typeof window === 'undefined') {
      return
    }

    listenersAttached = true
    window.addEventListener('online', () => {
      isOnline.value = true
      void syncNow()
    })
    window.addEventListener('offline', () => {
      isOnline.value = false
    })
  }

  return {
    isOnline,
    isSyncing,
    outboxItems,
    lastSyncedAt,
    lastError,
    pendingCount,
    failedCount,
    pendingSalesCount,
    refreshOutboxState,
    syncNow,
    attachNetworkListeners,
  }
})
