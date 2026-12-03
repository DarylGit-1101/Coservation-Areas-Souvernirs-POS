import type { PosApiClient } from './apiClient'
import type {
  OutboxRecord,
  PosDatabase,
  ProductRecord,
  SaleSyncPayload,
  ShiftSyncPayload,
  VariantRecord,
} from './db'

export const META_LAST_BOOTSTRAP_TIME = 'last_bootstrap_server_time'

export interface FlushOutboxSummary {
  processed: number
  failed: number
  lastError: string | null
  serverTime: string | null
}

/**
 * Synchronize the POS catalog, settings, and devices from Laravel into IndexedDB (Dexie).
 * Supports both initial full download and incremental `?updated_since=` delta syncs.
 */
export async function syncCatalogFromServer(
  db: PosDatabase,
  api: PosApiClient,
  options: { forceFull?: boolean } = {},
): Promise<{ serverTime: string; updatedProducts: number }> {
  const lastMeta = options.forceFull ? undefined : await db.meta.get(META_LAST_BOOTSTRAP_TIME)
  const updatedSince = typeof lastMeta?.value === 'string' ? lastMeta.value : null

  const payload = await api.bootstrap(updatedSince)

  // Compute pending local stock deductions from unsynced completed sales so server stock doesn't mask offline sales
  const allLocalSales = await db.sales.toArray()
  const unsyncedDeltas = new Map<number, number>()
  for (const sale of allLocalSales) {
    if (!sale.synced && sale.status === 'completed') {
      for (const item of sale.items) {
        if (item.product_variant_id !== null) {
          const prev = unsyncedDeltas.get(item.product_variant_id) ?? 0
          unsyncedDeltas.set(item.product_variant_id, prev - item.quantity)
        }
      }
    }
  }

  const productRows: ProductRecord[] = []
  const variantRows: VariantRecord[] = []

  for (const p of payload.products) {
    const { variants, ...productFields } = p
    productRows.push(productFields)

    for (const v of variants) {
      const pendingDelta = unsyncedDeltas.get(v.id) ?? 0
      variantRows.push({
        ...v,
        stock_on_hand: v.stock_on_hand + pendingDelta,
      })
    }
  }

  await db.transaction(
    'rw',
    [db.shop_settings, db.categories, db.products, db.variants, db.devices, db.meta],
    async () => {
      if (!updatedSince) {
        await db.categories.clear()
        await db.products.clear()
        await db.variants.clear()
      } else if (productRows.length > 0) {
        // Remove stale variants belonging to updated products before upserting fresh active variants
        const updatedProductIds = productRows.map((p) => p.id)
        await db.variants.where('product_id').anyOf(updatedProductIds).delete()
      }

      if (payload.shop_settings) {
        await db.shop_settings.put({
          id: 1,
          ...payload.shop_settings,
        })
      }

      if (payload.categories.length > 0) {
        await db.categories.bulkPut(payload.categories)
      }

      if (productRows.length > 0) {
        await db.products.bulkPut(productRows)
      }

      if (variantRows.length > 0) {
        await db.variants.bulkPut(variantRows)
      }

      // Devices list in bootstrap always represents all active devices
      await db.devices.clear()
      if (payload.devices.length > 0) {
        await db.devices.bulkPut(payload.devices)
      }

      if (payload.deleted.category_ids.length > 0) {
        await db.categories.bulkDelete(payload.deleted.category_ids)
      }

      if (payload.deleted.product_ids.length > 0) {
        await db.products.bulkDelete(payload.deleted.product_ids)
        await db.variants.where('product_id').anyOf(payload.deleted.product_ids).delete()
      }

      if (payload.deleted.variant_ids.length > 0) {
        await db.variants.bulkDelete(payload.deleted.variant_ids)
      }

      await db.meta.put({
        key: META_LAST_BOOTSTRAP_TIME,
        value: payload.server_time,
        updated_at: new Date().toISOString(),
      })
    },
  )

  return {
    serverTime: payload.server_time,
    updatedProducts: productRows.length,
  }
}

const MAX_SALES_BATCH_SIZE = 50

/**
 * Flush queued offline operations from `db.outbox` in strict chronological (`seq`) order:
 * `shift_open` -> consecutive `sale_create` batches -> `shift_close`.
 * Halts immediately on the first error so causal foreign-key and EOD cash order is preserved.
 */
export async function flushOutbox(db: PosDatabase, api: PosApiClient): Promise<FlushOutboxSummary> {
  const queue = await db.outbox.orderBy('seq').toArray()
  if (queue.length === 0) {
    return { processed: 0, failed: 0, lastError: null, serverTime: null }
  }

  let processed = 0
  let latestServerTime: string | null = null
  let index = 0

  while (index < queue.length) {
    const entry = queue[index]!

    if (entry.type === 'sale_create') {
      // Group consecutive sale_create items up to MAX_SALES_BATCH_SIZE
      const batch: OutboxRecord[] = []
      while (
        index < queue.length &&
        queue[index]!.type === 'sale_create' &&
        batch.length < MAX_SALES_BATCH_SIZE
      ) {
        batch.push(queue[index]!)
        index++
      }

      try {
        await markBatchStatus(db, batch, 'syncing')
        const salePayloads = batch.map((b) => b.payload as SaleSyncPayload)
        const res = await api.syncSales(salePayloads)
        latestServerTime = res.server_time

        const resultBySaleId = new Map(res.results.map((r) => [r.id, r]))

        await db.transaction('rw', [db.sales, db.outbox], async () => {
          for (const item of batch) {
            const syncRes = resultBySaleId.get(item.entity_id)
            const localSale = await db.sales.get(item.entity_id)
            if (localSale) {
              await db.sales.put({
                ...localSale,
                synced: true,
                sync_discrepancy: syncRes?.sync_discrepancy ?? localSale.sync_discrepancy,
              })
            }
            await db.outbox.delete(item.seq)
          }
        })

        processed += batch.length
      } catch (err) {
        const message = err instanceof Error ? err.message : 'Failed to sync offline sales'
        await markBatchFailed(db, batch, message)
        return {
          processed,
          failed: batch.length,
          lastError: message,
          serverTime: latestServerTime,
        }
      }
    } else {
      // Single shift_open or shift_close transition at exact chronological boundary
      index++
      try {
        await markBatchStatus(db, [entry], 'syncing')
        const shiftPayload = entry.payload as ShiftSyncPayload
        const res = await api.syncShifts([shiftPayload])
        latestServerTime = res.server_time
        const serverShift = res.results[0]?.shift

        await db.transaction('rw', [db.shifts, db.outbox], async () => {
          const localShift = await db.shifts.get(entry.entity_id)
          if (localShift) {
            // Only mark local shift as fully synced if its current local status matches what we just synced
            // (e.g. if shift was opened and closed offline, shift_open shouldn't mark the closed shift synced prematurely)
            const fullySynced = localShift.status === shiftPayload.status
            await db.shifts.put({
              ...localShift,
              expected_cash_cents: serverShift?.expected_cash_cents ?? localShift.expected_cash_cents,
              counted_cash_cents: serverShift?.counted_cash_cents ?? localShift.counted_cash_cents,
              variance_cents: serverShift?.variance_cents ?? localShift.variance_cents,
              synced: fullySynced,
            })
          }
          await db.outbox.delete(entry.seq)
        })

        processed += 1
      } catch (err) {
        const message = err instanceof Error ? err.message : 'Failed to sync shift event'
        await markBatchFailed(db, [entry], message)
        return {
          processed,
          failed: 1,
          lastError: message,
          serverTime: latestServerTime,
        }
      }
    }
  }

  return {
    processed,
    failed: 0,
    lastError: null,
    serverTime: latestServerTime,
  }
}

async function markBatchStatus(
  db: PosDatabase,
  entries: OutboxRecord[],
  status: 'syncing' | 'pending',
): Promise<void> {
  await db.transaction('rw', db.outbox, async () => {
    for (const item of entries) {
      await db.outbox.update(item.seq, { status })
    }
  })
}

async function markBatchFailed(
  db: PosDatabase,
  entries: OutboxRecord[],
  errorMessage: string,
): Promise<void> {
  await db.transaction('rw', db.outbox, async () => {
    for (const item of entries) {
      await db.outbox.update(item.seq, {
        status: 'failed',
        attempts: item.attempts + 1,
        last_error: errorMessage,
      })
    }
  })
}
