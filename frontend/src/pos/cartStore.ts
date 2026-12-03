import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { assertSafeInteger } from '@/pos/money'
import { calculatePricing } from '@/pos/pricingCalculator'
import type { DiscountType, PaymentMethod, PricingPaymentInput } from '@/pos/types'
import { useShiftStore } from '@/shifts/shiftStore'
import {
  posDb,
  type LocalPaymentRecord,
  type LocalSaleItemRecord,
  type LocalSaleRecord,
  type ParkedCartLine,
  type ParkedCartRecord,
  type ProductRecord,
  type SaleSyncPayload,
  type VariantRecord,
} from '@/sync/db'
import { useSyncStore } from '@/sync/syncStore'

export interface CheckoutTenderDraft {
  method: PaymentMethod
  amount_cents: number
  tendered_cents?: number | null
  reference?: string | null
}

/**
 * Build a collision-free offline receipt number <= 40 chars prefixed with device code.
 * Example: "REG1-20261203-A9F4C2"
 */
export function generateReceiptNumber(deviceCode: string, date = new Date()): string {
  const cleanCode = deviceCode.trim().toUpperCase().slice(0, 12) || 'POS'
  const yyyy = String(date.getFullYear())
  const mm = String(date.getMonth() + 1).padStart(2, '0')
  const dd = String(date.getDate()).padStart(2, '0')
  const rand = crypto.randomUUID().replace(/-/g, '').slice(0, 8).toUpperCase()

  return `${cleanCode}-${yyyy}${mm}${dd}-${rand}`.slice(0, 40)
}

export const useCartStore = defineStore('cart', () => {
  const lines = ref<ParkedCartLine[]>([])
  const cartDiscountType = ref<DiscountType | null>(null)
  const cartDiscountValue = ref<number>(0)
  const donationCents = ref<number>(0)
  const notes = ref<string>('')
  const draftPayments = ref<PricingPaymentInput[]>([])
  const lastCompletedSale = ref<LocalSaleRecord | null>(null)
  const parkedCarts = ref<ParkedCartRecord[]>([])

  const catalogStore = useCatalogStore()

  const totals = computed(() =>
    calculatePricing({
      tax_mode: catalogStore.shopSettings.tax_mode,
      default_tax_rate_bps: catalogStore.shopSettings.default_tax_rate_bps,
      items: lines.value.map((line) => ({
        unit_price_cents: line.unit_price_cents,
        quantity: line.quantity,
        discount_type: line.discount_type,
        discount_value: line.discount_value,
        tax_rate_bps: line.tax_rate_bps,
      })),
      cart_discount_type: cartDiscountType.value,
      cart_discount_value: cartDiscountValue.value,
      donation_cents: donationCents.value,
      payments: draftPayments.value,
    }),
  )

  const itemCount = computed(() => lines.value.reduce((sum, l) => sum + l.quantity, 0))
  const isEmpty = computed(() => lines.value.length === 0)
  const remainingDueCents = computed(() =>
    Math.max(0, totals.value.grand_total_cents - totals.value.paid_total_cents),
  )

  function addVariant(variant: VariantRecord, product: ProductRecord, quantity = 1): void {
    assertSafeInteger(quantity, 'quantity')
    if (quantity <= 0) {
      throw new RangeError('Quantity must be positive.')
    }

    const existing = lines.value.find(
      (l) => !l.is_custom_item && l.variant_id === variant.id && l.discount_type === null,
    )

    if (existing) {
      existing.quantity += quantity
      return
    }

    lines.value.push({
      line_id: crypto.randomUUID(),
      variant_id: variant.id,
      is_custom_item: false,
      product_name: product.name.slice(0, 150),
      variant_name: variant.name ? variant.name.slice(0, 100) : null,
      sku: variant.sku ? variant.sku.slice(0, 64) : null,
      unit_price_cents: variant.price_cents,
      unit_cost_cents: variant.cost_cents,
      tax_rate_bps: product.tax_rate_bps,
      track_inventory: product.track_inventory,
      quantity,
      discount_type: null,
      discount_value: 0,
    })
  }

  function addCustomItem(
    name: string,
    unitPriceCents: number,
    quantity = 1,
    taxRateBps: number | null = null,
  ): void {
    assertSafeInteger(unitPriceCents, 'unitPriceCents')
    assertSafeInteger(quantity, 'quantity')
    if (unitPriceCents < 0 || quantity <= 0) {
      throw new RangeError('Custom item price must be non-negative and quantity positive.')
    }

    const cleanName = name.trim().slice(0, 150)
    if (!cleanName) {
      throw new Error('Custom item name is required.')
    }

    lines.value.push({
      line_id: crypto.randomUUID(),
      variant_id: null,
      is_custom_item: true,
      product_name: cleanName,
      variant_name: null,
      sku: null,
      unit_price_cents: unitPriceCents,
      unit_cost_cents: 0,
      tax_rate_bps: taxRateBps,
      track_inventory: false,
      quantity,
      discount_type: null,
      discount_value: 0,
    })
  }

  function updateQuantity(lineId: string, nextQuantity: number): void {
    assertSafeInteger(nextQuantity, 'nextQuantity')
    if (nextQuantity <= 0) {
      removeLine(lineId)
      return
    }

    const line = lines.value.find((l) => l.line_id === lineId)
    if (line) {
      line.quantity = nextQuantity
    }
  }

  function removeLine(lineId: string): void {
    lines.value = lines.value.filter((l) => l.line_id !== lineId)
  }

  function setLineDiscount(lineId: string, type: DiscountType | null, value = 0): void {
    assertSafeInteger(value, 'discount_value')
    if (value < 0) {
      throw new RangeError('Discount value cannot be negative.')
    }

    const line = lines.value.find((l) => l.line_id === lineId)
    if (line) {
      line.discount_type = type
      line.discount_value = type ? value : 0
    }
  }

  function setCartDiscount(type: DiscountType | null, value = 0): void {
    assertSafeInteger(value, 'cart_discount_value')
    if (value < 0) {
      throw new RangeError('Cart discount value cannot be negative.')
    }
    cartDiscountType.value = type
    cartDiscountValue.value = type ? value : 0
  }

  function setDonation(cents: number): void {
    assertSafeInteger(cents, 'donation_cents')
    if (cents < 0) {
      throw new RangeError('Donation cannot be negative.')
    }
    donationCents.value = cents
  }

  function applyRoundUpDonation(stepCents = 100): void {
    assertSafeInteger(stepCents, 'stepCents')
    if (stepCents <= 0) {
      return
    }

    const baseTotal = totals.value.grand_total_cents - donationCents.value
    const remainder = baseTotal % stepCents
    donationCents.value = remainder === 0 ? 0 : stepCents - remainder
  }

  function clearCart(): void {
    lines.value = []
    cartDiscountType.value = null
    cartDiscountValue.value = 0
    donationCents.value = 0
    notes.value = ''
    draftPayments.value = []
  }

  async function loadParkedCarts(): Promise<void> {
    parkedCarts.value = await posDb.parked_carts.orderBy('created_at').reverse().toArray()
  }

  async function parkCurrentCart(label?: string): Promise<ParkedCartRecord> {
    if (lines.value.length === 0) {
      throw new Error('Cannot park an empty cart.')
    }

    const record: ParkedCartRecord = {
      id: crypto.randomUUID(),
      label: label?.trim() || `Parked Cart (${String(itemCount.value)} items)`,
      lines: lines.value.map((l) => ({ ...l })),
      cart_discount_type: cartDiscountType.value,
      cart_discount_value: cartDiscountValue.value,
      donation_cents: donationCents.value,
      notes: notes.value,
      created_at: new Date().toISOString(),
    }

    await posDb.parked_carts.put(record)
    clearCart()
    await loadParkedCarts()
    return record
  }

  async function resumeParkedCart(parkedId: string): Promise<void> {
    const parked = await posDb.parked_carts.get(parkedId)
    if (!parked) {
      throw new Error('Parked cart not found.')
    }

    lines.value = parked.lines.map((l) => ({ ...l }))
    cartDiscountType.value = parked.cart_discount_type
    cartDiscountValue.value = parked.cart_discount_value
    donationCents.value = parked.donation_cents
    notes.value = parked.notes

    await posDb.parked_carts.delete(parkedId)
    await loadParkedCarts()
  }

  /**
   * Complete checkout offline/online: computes final deterministic totals, writes immutable receipt
   * snapshot, deducts local IndexedDB stock deltas, and enqueues `sale_create` in `posDb.outbox`.
   */
  async function completeCheckout(tenders: CheckoutTenderDraft[]): Promise<LocalSaleRecord> {
    if (lines.value.length === 0) {
      throw new Error('Cannot checkout an empty cart.')
    }

    const authStore = useAuthStore()
    const shiftStore = useShiftStore()

    if (!authStore.user || !authStore.device) {
      throw new Error('Must be signed into an active POS device to complete checkout.')
    }

    if (!shiftStore.activeShift || shiftStore.activeShift.status !== 'open') {
      throw new Error('An open shift is required before completing a sale.')
    }

    const finalCalc = calculatePricing({
      tax_mode: catalogStore.shopSettings.tax_mode,
      default_tax_rate_bps: catalogStore.shopSettings.default_tax_rate_bps,
      items: lines.value.map((line) => ({
        unit_price_cents: line.unit_price_cents,
        quantity: line.quantity,
        discount_type: line.discount_type,
        discount_value: line.discount_value,
        tax_rate_bps: line.tax_rate_bps,
      })),
      cart_discount_type: cartDiscountType.value,
      cart_discount_value: cartDiscountValue.value,
      donation_cents: donationCents.value,
      payments: tenders.map((t) => ({
        method: t.method,
        amount_cents: t.amount_cents,
        tendered_cents: t.tendered_cents ?? t.amount_cents,
      })),
    })

    if (finalCalc.paid_total_cents < finalCalc.grand_total_cents) {
      throw new Error('Paid total is less than the grand total due.')
    }

    if (finalCalc.grand_total_cents > 0 && tenders.length === 0) {
      throw new Error('At least one payment tender is required.')
    }

    for (const tender of tenders) {
      if (tender.amount_cents <= 0) {
        throw new RangeError('Each payment tender amount must be positive.')
      }
    }

    const now = new Date()
    const soldAt = now.toISOString()
    const saleId = crypto.randomUUID()
    const receiptNumber = generateReceiptNumber(authStore.device.code, now)
    const defaultTaxBps = catalogStore.shopSettings.default_tax_rate_bps

    const saleItems: LocalSaleItemRecord[] = lines.value.map((line, index) => {
      const calcLine = finalCalc.lines[index]!
      const resolvedTaxBps =
        line.tax_rate_bps !== null && line.tax_rate_bps !== undefined
          ? line.tax_rate_bps
          : defaultTaxBps

      return {
        id: crypto.randomUUID(),
        product_variant_id: line.variant_id,
        is_custom_item: line.is_custom_item,
        product_name_snapshot: line.product_name.slice(0, 150),
        variant_name_snapshot: line.variant_name ? line.variant_name.slice(0, 100) : null,
        sku_snapshot: line.sku ? line.sku.slice(0, 64) : null,
        quantity: line.quantity,
        unit_price_cents: line.unit_price_cents,
        unit_cost_cents: line.unit_cost_cents,
        discount_type: line.discount_type,
        discount_value: line.discount_value,
        discount_cents: calcLine.discount_cents,
        tax_rate_bps: resolvedTaxBps,
        tax_cents: calcLine.tax_cents,
        line_total_cents: calcLine.line_total_cents,
      }
    })

    const paymentRecords: LocalPaymentRecord[] = tenders.map((t) => ({
      id: crypto.randomUUID(),
      method: t.method,
      amount_cents: t.amount_cents,
      tendered_cents: t.tendered_cents ?? t.amount_cents,
      reference: t.reference ? t.reference.trim().slice(0, 100) : null,
      paid_at: soldAt,
    }))

    const syncPayload: SaleSyncPayload = {
      id: saleId,
      receipt_number: receiptNumber,
      device_id: authStore.device.id,
      shift_id: shiftStore.activeShift.id,
      cashier_id: authStore.user.id,
      status: 'completed',
      currency_code: catalogStore.shopSettings.currency_code,
      tax_mode: catalogStore.shopSettings.tax_mode,
      subtotal_cents: finalCalc.subtotal_cents,
      discount_total_cents: finalCalc.discount_total_cents,
      cart_discount_type: cartDiscountType.value,
      cart_discount_value: cartDiscountValue.value,
      tax_total_cents: finalCalc.tax_total_cents,
      donation_cents: finalCalc.donation_cents,
      grand_total_cents: finalCalc.grand_total_cents,
      paid_total_cents: finalCalc.paid_total_cents,
      change_cents: finalCalc.change_cents,
      sold_at: soldAt,
      notes: notes.value.trim() ? notes.value.trim().slice(0, 2000) : null,
      items: saleItems,
      payments: paymentRecords,
    }

    const localSale: LocalSaleRecord = {
      ...syncPayload,
      synced: false,
      sync_discrepancy: false,
    }

    await posDb.transaction('rw', [posDb.sales, posDb.variants, posDb.outbox], async () => {
      await posDb.sales.put(localSale)

      // Deduct local stock via delta for tracked variants
      for (const line of lines.value) {
        if (!line.is_custom_item && line.variant_id !== null && line.track_inventory) {
          const existingVariant = await posDb.variants.get(line.variant_id)
          if (existingVariant) {
            await posDb.variants.update(line.variant_id, {
              stock_on_hand: existingVariant.stock_on_hand - line.quantity,
            })
          }
        }
      }

      await posDb.outbox.add({
        id: crypto.randomUUID(),
        type: 'sale_create',
        entity_id: localSale.id,
        payload: syncPayload,
        status: 'pending',
        attempts: 0,
        last_error: null,
        created_at: soldAt,
      })
    })

    lastCompletedSale.value = localSale
    clearCart()
    await catalogStore.loadFromIndexedDb()

    const syncStore = useSyncStore()
    await syncStore.refreshOutboxState()
    if (syncStore.isOnline) {
      void syncStore.syncNow()
    }

    return localSale
  }

  return {
    lines,
    cartDiscountType,
    cartDiscountValue,
    donationCents,
    notes,
    draftPayments,
    lastCompletedSale,
    parkedCarts,
    totals,
    itemCount,
    isEmpty,
    remainingDueCents,
    addVariant,
    addCustomItem,
    updateQuantity,
    removeLine,
    setLineDiscount,
    setCartDiscount,
    setDonation,
    applyRoundUpDonation,
    clearCart,
    loadParkedCarts,
    parkCurrentCart,
    resumeParkedCart,
    completeCheckout,
  }
})
