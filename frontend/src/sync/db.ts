import Dexie, { type DexieOptions, type EntityTable, type Table } from 'dexie'

import type {
  DeviceType,
  DiscountType,
  PaymentMethod,
  SaleStatus,
  ShiftStatus,
  TaxMode,
  UserRole,
} from '@/pos/types'

export interface AuthUserSnapshot {
  id: number
  staff_id: string
  name: string
  email: string | null
  role: UserRole
}

export interface DeviceRecord {
  id: string
  code: string
  name: string
  type: DeviceType
  paired_device_id: string | null
  last_seen_at: string | null
  last_synced_at: string | null
}

export interface PersistedAuthSession {
  token: string
  user: AuthUserSnapshot
  device: DeviceRecord | null
  mode: 'pos' | 'scanner'
}

export interface MetaRecord {
  key: string
  value: unknown
  updated_at: string
}

export interface ShopSettingsRecord {
  id: number
  shop_name: string
  currency_code: string
  tax_mode: TaxMode
  default_tax_rate_bps: number
  receipt_header: string | null
  receipt_footer: string | null
}

export interface CategoryRecord {
  id: number
  name: string
  slug: string
  color: string | null
  sort_order: number
  updated_at: string | null
}

export interface ProductRecord {
  id: number
  category_id: number | null
  name: string
  description: string | null
  image_path: string | null
  tax_rate_bps: number | null
  track_inventory: boolean
  is_favorite: boolean
  updated_at: string | null
}

export interface VariantRecord {
  id: number
  product_id: number
  name: string
  sku: string
  barcode: string | null
  price_cents: number
  cost_cents: number
  low_stock_threshold: number
  stock_on_hand: number
  updated_at: string | null
}

export interface LocalShiftRecord {
  id: string
  device_id: string
  opened_by_user_id: number
  closed_by_user_id: number | null
  status: ShiftStatus
  opening_float_cents: number
  expected_cash_cents: number | null
  counted_cash_cents: number | null
  variance_cents: number | null
  opened_at: string
  closed_at: string | null
  notes: string | null
  synced: boolean
}

export interface LocalSaleItemRecord {
  id: string
  product_variant_id: number | null
  is_custom_item: boolean
  product_name_snapshot: string
  variant_name_snapshot: string | null
  sku_snapshot: string | null
  quantity: number
  unit_price_cents: number
  unit_cost_cents: number
  discount_type: DiscountType | null
  discount_value: number
  discount_cents: number
  tax_rate_bps: number
  tax_cents: number
  line_total_cents: number
}

export interface LocalPaymentRecord {
  id: string
  method: PaymentMethod
  amount_cents: number
  tendered_cents: number | null
  reference: string | null
  paid_at: string
}

export interface LocalSaleRecord {
  id: string
  receipt_number: string
  device_id: string
  shift_id: string
  cashier_id: number
  status: SaleStatus
  currency_code: string
  tax_mode: TaxMode
  subtotal_cents: number
  discount_total_cents: number
  cart_discount_type: DiscountType | null
  cart_discount_value: number
  tax_total_cents: number
  donation_cents: number
  grand_total_cents: number
  paid_total_cents: number
  change_cents: number
  sold_at: string
  notes: string | null
  items: LocalSaleItemRecord[]
  payments: LocalPaymentRecord[]
  synced: boolean
  sync_discrepancy: boolean
}

export type OutboxEventType = 'shift_open' | 'sale_create' | 'shift_close'
export type OutboxStatus = 'pending' | 'syncing' | 'failed'

export interface ShiftSyncPayload {
  id: string
  device_id: string
  opened_by_user_id?: number
  closed_by_user_id?: number | null
  status: ShiftStatus
  opening_float_cents: number
  counted_cash_cents?: number | null
  opened_at: string
  closed_at?: string | null
  notes?: string | null
}

export interface SaleSyncPayload {
  id: string
  receipt_number: string
  device_id: string
  shift_id: string
  cashier_id: number
  status: SaleStatus
  currency_code: string
  tax_mode: TaxMode
  subtotal_cents: number
  discount_total_cents: number
  cart_discount_type: DiscountType | null
  cart_discount_value: number
  tax_total_cents: number
  donation_cents: number
  grand_total_cents: number
  paid_total_cents: number
  change_cents: number
  sold_at: string
  notes: string | null
  items: LocalSaleItemRecord[]
  payments: LocalPaymentRecord[]
}

export interface OutboxRecord {
  seq: number
  id: string
  type: OutboxEventType
  entity_id: string
  payload: ShiftSyncPayload | SaleSyncPayload
  status: OutboxStatus
  attempts: number
  last_error: string | null
  created_at: string
}

export interface ParkedCartLine {
  line_id: string
  variant_id: number | null
  is_custom_item: boolean
  product_name: string
  variant_name: string | null
  sku: string | null
  unit_price_cents: number
  unit_cost_cents: number
  tax_rate_bps: number | null
  track_inventory: boolean
  quantity: number
  discount_type: DiscountType | null
  discount_value: number
}

export interface ParkedCartRecord {
  id: string
  label: string
  lines: ParkedCartLine[]
  cart_discount_type: DiscountType | null
  cart_discount_value: number
  donation_cents: number
  notes: string
  created_at: string
}

export class PosDatabase extends Dexie {
  meta!: Table<MetaRecord, string>
  shop_settings!: Table<ShopSettingsRecord, number>
  categories!: Table<CategoryRecord, number>
  products!: Table<ProductRecord, number>
  variants!: Table<VariantRecord, number>
  devices!: Table<DeviceRecord, string>
  shifts!: Table<LocalShiftRecord, string>
  sales!: Table<LocalSaleRecord, string>
  parked_carts!: Table<ParkedCartRecord, string>
  outbox!: EntityTable<OutboxRecord, 'seq'>

  constructor(databaseName = 'conservation_souvenirs_pos', options?: DexieOptions) {
    super(databaseName, options)

    this.version(1).stores({
      meta: 'key',
      shop_settings: 'id',
      categories: 'id, slug, sort_order',
      products: 'id, category_id, is_favorite',
      variants: 'id, product_id, sku, barcode',
      devices: 'id, code, paired_device_id',
      shifts: 'id, device_id, status, opened_at',
      sales: 'id, receipt_number, device_id, shift_id, sold_at',
      parked_carts: 'id, created_at',
      outbox: '++seq, &id, type, entity_id, status, created_at',
    })
  }
}

export function createPosDatabase(name?: string, options?: DexieOptions): PosDatabase {
  return new PosDatabase(name, options)
}

export const posDb = createPosDatabase()

/**
 * Request persistent IndexedDB storage from the browser so offline POS data
 * is protected from automatic storage pressure eviction.
 */
export async function requestPersistentStorage(): Promise<boolean> {
  if (typeof navigator !== 'undefined' && navigator.storage?.persist) {
    try {
      return await navigator.storage.persist()
    } catch {
      return false
    }
  }
  return false
}
