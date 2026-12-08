import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import { posApi, useAuthStore } from '@/pos/authStore'
import { assertSafeInteger } from '@/pos/money'
import { posDb, type LocalShiftRecord, type ShiftSyncPayload } from '@/sync/db'
import { useSyncStore } from '@/sync/syncStore'

export const useShiftStore = defineStore('shifts', () => {
  const activeShift = ref<LocalShiftRecord | null>(null)
  const loaded = ref(false)

  const hasOpenShift = computed(() => activeShift.value?.status === 'open')

  async function loadActiveShift(deviceId?: string | null): Promise<void> {
    const authStore = useAuthStore()
    const targetDeviceId = deviceId ?? authStore.device?.id ?? authStore.boundDevice?.id
    if (!targetDeviceId) {
      activeShift.value = null
      loaded.value = true
      return
    }

    const shifts = await posDb.shifts.where('device_id').equals(targetDeviceId).toArray()
    const open = shifts.find((s) => s.status === 'open') ?? null
    activeShift.value = open
    loaded.value = true
  }

  async function syncActiveShiftFromServer(deviceId?: string | null): Promise<LocalShiftRecord | null> {
    const authStore = useAuthStore()
    const targetDeviceId = deviceId ?? authStore.device?.id ?? authStore.boundDevice?.id
    if (!targetDeviceId || !authStore.isAuthenticated) {
      await loadActiveShift(targetDeviceId)
      return activeShift.value
    }

    await loadActiveShift(targetDeviceId)

    try {
      const response = await posApi.getDeviceActiveShift(targetDeviceId)
      const serverShift = response.active_shift

      if (serverShift && serverShift.status === 'open') {
        const localRecord: LocalShiftRecord = {
          id: serverShift.id,
          device_id: serverShift.device_id,
          opened_by_user_id: serverShift.opened_by_user_id,
          closed_by_user_id: serverShift.closed_by_user_id,
          status: serverShift.status,
          opening_float_cents: serverShift.opening_float_cents,
          expected_cash_cents: serverShift.expected_cash_cents,
          counted_cash_cents: serverShift.counted_cash_cents,
          variance_cents: serverShift.variance_cents,
          opened_at: serverShift.opened_at ?? new Date().toISOString(),
          closed_at: serverShift.closed_at,
          notes: serverShift.notes,
          synced: true,
        }

        await posDb.shifts.put(localRecord)
        activeShift.value = localRecord
        loaded.value = true
        return localRecord
      }

      // If server reports no open shift, clear any already-synced local open shift
      if (activeShift.value?.synced) {
        await posDb.shifts.update(activeShift.value.id, { status: 'closed' })
        activeShift.value = null
      }
    } catch {
      // Offline or unreachable: keep local IndexedDB shift state
    }

    loaded.value = true
    return activeShift.value
  }

  async function openShift(openingFloatCents: number, notes: string | null = null): Promise<LocalShiftRecord> {
    assertSafeInteger(openingFloatCents, 'openingFloatCents')
    if (openingFloatCents < 0) {
      throw new RangeError('Opening float cannot be negative.')
    }

    const authStore = useAuthStore()
    const targetDevice = authStore.device ?? authStore.boundDevice
    if (!authStore.user || !targetDevice) {
      throw new Error('Must be signed into an active POS device to open a shift.')
    }

    if (activeShift.value?.status === 'open') {
      throw new Error('This device already has an open shift.')
    }

    const nowIso = new Date().toISOString()
    const shiftId = crypto.randomUUID()

    const shiftRecord: LocalShiftRecord = {
      id: shiftId,
      device_id: targetDevice.id,
      opened_by_user_id: authStore.user.id,
      closed_by_user_id: null,
      status: 'open',
      opening_float_cents: openingFloatCents,
      expected_cash_cents: null,
      counted_cash_cents: null,
      variance_cents: null,
      opened_at: nowIso,
      closed_at: null,
      notes,
      synced: false,
    }

    const syncPayload: ShiftSyncPayload = {
      id: shiftRecord.id,
      device_id: shiftRecord.device_id,
      opened_by_user_id: shiftRecord.opened_by_user_id,
      status: 'open',
      opening_float_cents: openingFloatCents,
      opened_at: nowIso,
      notes,
    }

    await posDb.transaction('rw', [posDb.shifts, posDb.outbox], async () => {
      await posDb.shifts.put(shiftRecord)
      await posDb.outbox.add({
        id: crypto.randomUUID(),
        type: 'shift_open',
        entity_id: shiftRecord.id,
        payload: syncPayload,
        status: 'pending',
        attempts: 0,
        last_error: null,
        created_at: nowIso,
      })
    })

    activeShift.value = shiftRecord

    const syncStore = useSyncStore()
    await syncStore.refreshOutboxState()
    if (syncStore.isOnline) {
      void syncStore.syncNow()
    }

    return shiftRecord
  }

  async function calculateExpectedCashCents(shiftId?: string): Promise<number> {
    const targetId = shiftId ?? activeShift.value?.id
    if (!targetId) {
      return 0
    }

    const shift = await posDb.shifts.get(targetId)
    if (!shift) {
      return 0
    }

    const shiftSales = await posDb.sales.where('shift_id').equals(targetId).toArray()
    let cashSalesCents = 0

    for (const sale of shiftSales) {
      if (sale.status !== 'completed') {
        continue
      }
      for (const payment of sale.payments) {
        if (payment.method === 'cash') {
          cashSalesCents += payment.amount_cents
        }
      }
    }

    return shift.opening_float_cents + cashSalesCents
  }

  /**
   * Blind cash count EOD close: cashier submits `countedCashCents` without seeing expected cash first;
   * variance is computed deterministically (`counted - expected`) and queued after any offline sales.
   */
  async function closeActiveShift(
    countedCashCents: number,
    notes: string | null = null,
  ): Promise<LocalShiftRecord> {
    assertSafeInteger(countedCashCents, 'countedCashCents')
    if (countedCashCents < 0) {
      throw new RangeError('Counted cash cannot be negative.')
    }

    const authStore = useAuthStore()
    if (!authStore.user || !activeShift.value || activeShift.value.status !== 'open') {
      throw new Error('No open shift to close.')
    }

    const current = activeShift.value
    const expectedCashCents = await calculateExpectedCashCents(current.id)
    const varianceCents = countedCashCents - expectedCashCents
    const closedAt = new Date().toISOString()

    const closedRecord: LocalShiftRecord = {
      ...current,
      closed_by_user_id: authStore.user.id,
      status: 'closed',
      expected_cash_cents: expectedCashCents,
      counted_cash_cents: countedCashCents,
      variance_cents: varianceCents,
      closed_at: closedAt,
      notes: notes ?? current.notes,
      synced: false,
    }

    const syncPayload: ShiftSyncPayload = {
      id: closedRecord.id,
      device_id: closedRecord.device_id,
      opened_by_user_id: closedRecord.opened_by_user_id,
      closed_by_user_id: closedRecord.closed_by_user_id,
      status: 'closed',
      opening_float_cents: closedRecord.opening_float_cents,
      counted_cash_cents: countedCashCents,
      opened_at: closedRecord.opened_at,
      closed_at: closedAt,
      notes: closedRecord.notes,
    }

    await posDb.transaction('rw', [posDb.shifts, posDb.outbox], async () => {
      await posDb.shifts.put(closedRecord)
      await posDb.outbox.add({
        id: crypto.randomUUID(),
        type: 'shift_close',
        entity_id: closedRecord.id,
        payload: syncPayload,
        status: 'pending',
        attempts: 0,
        last_error: null,
        created_at: closedAt,
      })
    })

    activeShift.value = null

    const syncStore = useSyncStore()
    await syncStore.refreshOutboxState()
    if (syncStore.isOnline) {
      void syncStore.syncNow()
    }

    return closedRecord
  }

  return {
    activeShift,
    loaded,
    hasOpenShift,
    loadActiveShift,
    syncActiveShiftFromServer,
    openShift,
    calculateExpectedCashCents,
    closeActiveShift,
  }
})
