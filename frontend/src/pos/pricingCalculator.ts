import { assertSafeInteger } from './money'
import type {
  CalculatedLine,
  DiscountType,
  PricingInput,
  PricingResult,
  TaxMode,
} from './types'

export const BPS_DENOMINATOR = 10000

interface WorkingLine {
  subtotal_cents: number
  item_discount_cents: number
  net_before_cart_cents: number
  tax_rate_bps: number
}

/**
 * Exact integer Half-Up division for non-negative numerators and positive denominators.
 * Matches App\Services\PricingCalculator::roundHalfUpDiv() identically using BigInt to prevent overflow.
 */
export function roundHalfUpDiv(numerator: number, denominator: number): number {
  assertSafeInteger(numerator, 'numerator')
  assertSafeInteger(denominator, 'denominator')

  if (denominator <= 0) {
    throw new RangeError('Denominator must be greater than zero.')
  }

  if (numerator < 0) {
    throw new RangeError('Numerator must be non-negative.')
  }

  const numBig = BigInt(numerator)
  const denBig = BigInt(denominator)
  const quotient = (2n * numBig + denBig) / (2n * denBig)
  const result = Number(quotient)
  assertSafeInteger(result, 'quotient')

  return result
}

function mulRoundHalfUpDiv(factorA: number, factorB: number, denominator: number): number {
  assertSafeInteger(factorA, 'factorA')
  assertSafeInteger(factorB, 'factorB')
  assertSafeInteger(denominator, 'denominator')

  if (denominator <= 0) {
    throw new RangeError('Denominator must be greater than zero.')
  }

  if (factorA < 0 || factorB < 0) {
    throw new RangeError('Factors must be non-negative.')
  }

  const numerator = BigInt(factorA) * BigInt(factorB)
  const denBig = BigInt(denominator)
  const quotient = (2n * numerator + denBig) / (2n * denBig)
  const result = Number(quotient)
  assertSafeInteger(result, 'quotient')

  return result
}

function assertValidTaxMode(mode: string): TaxMode {
  if (mode === 'inclusive' || mode === 'exclusive') {
    return mode
  }
  throw new Error(`Invalid tax mode: ${mode}`)
}

function assertValidDiscountType(type: string): DiscountType {
  if (type === 'fixed' || type === 'percent') {
    return type
  }
  throw new Error(`Invalid discount type: ${type}`)
}

function computeDiscount(
  baseCents: number,
  type: DiscountType | string | null | undefined,
  value: number,
): number {
  if (type === null || type === undefined || baseCents <= 0 || value <= 0) {
    return 0
  }

  const discountType = assertValidDiscountType(type)
  const discount =
    discountType === 'fixed'
      ? value
      : mulRoundHalfUpDiv(baseCents, value, BPS_DENOMINATOR)

  return Math.min(discount, baseCents)
}

function allocateCartDiscount(
  workingLines: WorkingLine[],
  totalNetBeforeCart: number,
  cartDiscountCents: number,
): number[] {
  const allocations = Array.from({ length: workingLines.length }, () => 0)

  if (cartDiscountCents <= 0 || totalNetBeforeCart <= 0) {
    return allocations
  }

  let lastEligibleIndex: number | null = null
  for (let i = 0; i < workingLines.length; i++) {
    const line = workingLines[i]
    if (line && line.net_before_cart_cents > 0) {
      lastEligibleIndex = i
    }
  }

  if (lastEligibleIndex === null) {
    return allocations
  }

  let remaining = cartDiscountCents

  for (let i = 0; i < workingLines.length; i++) {
    const line = workingLines[i]
    if (!line || line.net_before_cart_cents <= 0) {
      continue
    }

    const lineNet = line.net_before_cart_cents
    if (i === lastEligibleIndex) {
      const share = Math.min(remaining, lineNet)
      allocations[i] = share
      remaining -= share
    } else {
      const rawShare = mulRoundHalfUpDiv(cartDiscountCents, lineNet, totalNetBeforeCart)
      const share = Math.min(rawShare, lineNet, remaining)
      allocations[i] = share
      remaining -= share
    }
  }

  return allocations
}

/**
 * Deterministic integer-cent cart & receipt pricing calculator.
 * Must stay 100% in sync with backend App\Services\PricingCalculator and shared/pricing_cases.json.
 */
export function calculatePricing(input: PricingInput): PricingResult {
  const taxMode = assertValidTaxMode(input.tax_mode)
  const defaultTaxRateBps = input.default_tax_rate_bps ?? 0
  assertSafeInteger(defaultTaxRateBps, 'default_tax_rate_bps')
  if (defaultTaxRateBps < 0) {
    throw new RangeError('Default tax rate bps must be non-negative.')
  }

  const donationCents = input.donation_cents ?? 0
  assertSafeInteger(donationCents, 'donation_cents')
  if (donationCents < 0) {
    throw new RangeError('Donation cents must be non-negative.')
  }

  const workingLines: WorkingLine[] = []
  let subtotalCents = 0
  let totalNetBeforeCart = 0

  for (const item of input.items) {
    const unitPrice = item.unit_price_cents
    const quantity = item.quantity
    assertSafeInteger(unitPrice, 'unit_price_cents')
    assertSafeInteger(quantity, 'quantity')

    if (unitPrice < 0 || quantity <= 0) {
      throw new RangeError('Line unit price must be non-negative and quantity must be positive.')
    }

    const lineSubtotal = unitPrice * quantity
    assertSafeInteger(lineSubtotal, 'lineSubtotal')

    const discountVal = item.discount_value ?? 0
    assertSafeInteger(discountVal, 'discount_value')

    const lineDiscount = computeDiscount(lineSubtotal, item.discount_type ?? null, discountVal)
    const netBeforeCart = lineSubtotal - lineDiscount

    const taxRateBps =
      item.tax_rate_bps !== undefined && item.tax_rate_bps !== null
        ? item.tax_rate_bps
        : defaultTaxRateBps

    assertSafeInteger(taxRateBps, 'tax_rate_bps')
    if (taxRateBps < 0) {
      throw new RangeError('Tax rate bps must be non-negative.')
    }

    workingLines.push({
      subtotal_cents: lineSubtotal,
      item_discount_cents: lineDiscount,
      net_before_cart_cents: netBeforeCart,
      tax_rate_bps: taxRateBps,
    })

    subtotalCents += lineSubtotal
    totalNetBeforeCart += netBeforeCart
  }

  const cartDiscountVal = input.cart_discount_value ?? 0
  assertSafeInteger(cartDiscountVal, 'cart_discount_value')

  const cartDiscountCents = computeDiscount(
    totalNetBeforeCart,
    input.cart_discount_type ?? null,
    cartDiscountVal,
  )

  const cartAllocations = allocateCartDiscount(workingLines, totalNetBeforeCart, cartDiscountCents)

  const lines: CalculatedLine[] = []
  let discountTotalCents = 0
  let taxTotalCents = 0
  let linesGrandTotalCents = 0

  for (let i = 0; i < workingLines.length; i++) {
    const line = workingLines[i]!
    const cartShare = cartAllocations[i] ?? 0
    const totalLineDiscount = line.item_discount_cents + cartShare
    const taxableCents = line.subtotal_cents - totalLineDiscount
    const taxRateBps = line.tax_rate_bps

    let taxCents = 0
    if (taxRateBps > 0 && taxableCents > 0) {
      if (taxMode === 'inclusive') {
        taxCents = mulRoundHalfUpDiv(taxableCents, taxRateBps, BPS_DENOMINATOR + taxRateBps)
      } else {
        taxCents = mulRoundHalfUpDiv(taxableCents, taxRateBps, BPS_DENOMINATOR)
      }
    }

    const lineTotalCents = taxMode === 'inclusive' ? taxableCents : taxableCents + taxCents

    lines.push({
      subtotal_cents: line.subtotal_cents,
      discount_cents: totalLineDiscount,
      tax_cents: taxCents,
      line_total_cents: lineTotalCents,
    })

    discountTotalCents += totalLineDiscount
    taxTotalCents += taxCents
    linesGrandTotalCents += lineTotalCents
  }

  const grandTotalCents = linesGrandTotalCents + donationCents

  let paidTotalCents = 0
  let changeCents = 0

  for (const payment of input.payments ?? []) {
    const amount = payment.amount_cents
    assertSafeInteger(amount, 'payment.amount_cents')
    if (amount < 0) {
      throw new RangeError('Payment amount must be non-negative.')
    }

    const tendered =
      payment.tendered_cents !== undefined && payment.tendered_cents !== null
        ? payment.tendered_cents
        : amount

    assertSafeInteger(tendered, 'payment.tendered_cents')
    if (tendered < 0) {
      throw new RangeError('Payment tendered amount must be non-negative.')
    }

    paidTotalCents += amount
    if (tendered > amount) {
      changeCents += tendered - amount
    }
  }

  return {
    subtotal_cents: subtotalCents,
    discount_total_cents: discountTotalCents,
    tax_total_cents: taxTotalCents,
    donation_cents: donationCents,
    grand_total_cents: grandTotalCents,
    paid_total_cents: paidTotalCents,
    change_cents: changeCents,
    lines,
  }
}
