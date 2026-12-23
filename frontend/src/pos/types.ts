export type TaxMode = 'inclusive' | 'exclusive' | 'none'

export type DiscountType = 'fixed' | 'percent'

export type PaymentMethod = 'cash' | 'card' | 'qr_ewallet'

export type SaleStatus = 'completed' | 'voided' | 'refunded'

export type ShiftStatus = 'open' | 'closed'

export type DeviceType = 'register' | 'mobile'

export type UserRole = 'cashier' | 'supervisor' | 'admin'

export interface PricingLineInput {
  unit_price_cents: number
  quantity: number
  discount_type?: DiscountType | null
  discount_value?: number
  tax_rate_bps?: number | null
}

export interface PricingPaymentInput {
  method: PaymentMethod | string
  amount_cents: number
  tendered_cents?: number | null
}

export interface PricingInput {
  tax_mode: TaxMode
  default_tax_rate_bps: number
  items: PricingLineInput[]
  cart_discount_type?: DiscountType | null
  cart_discount_value?: number
  donation_cents?: number
  payments?: PricingPaymentInput[]
}

export interface CalculatedLine {
  subtotal_cents: number
  discount_cents: number
  tax_cents: number
  line_total_cents: number
}

export interface PricingResult {
  subtotal_cents: number
  discount_total_cents: number
  tax_total_cents: number
  donation_cents: number
  grand_total_cents: number
  paid_total_cents: number
  change_cents: number
  lines: CalculatedLine[]
}
