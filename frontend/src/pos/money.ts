/**
 * Pure integer minor-unit (cents/sen) formatting and parsing helpers.
 * Zero floating-point arithmetic is used anywhere in this module.
 */

export function assertSafeInteger(value: number, label = 'Monetary value'): void {
  if (!Number.isSafeInteger(value)) {
    throw new RangeError(`${label} must be a safe integer in minor units (got ${String(value)}).`)
  }
}

function addThousandsSeparators(digits: string): string {
  return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
}

/**
 * Format integer minor units (e.g. 1350 -> "MYR 13.50") without floating-point division.
 */
export function formatMoney(cents: number | null | undefined, currency = 'MYR'): string {
  if (cents === null || cents === undefined) {
    return '—'
  }

  assertSafeInteger(cents, 'cents')

  const sign = cents < 0 ? '-' : ''
  const abs = BigInt(Math.abs(cents))
  const major = addThousandsSeparators((abs / 100n).toString())
  const minor = (abs % 100n).toString().padStart(2, '0')

  return `${sign}${currency} ${major}.${minor}`
}

/**
 * Convert integer cents to a plain decimal string (e.g. 4500 -> "45.00") for inputs/receipts.
 */
export function centsToDecimal(cents: number | null | undefined): string {
  if (cents === null || cents === undefined) {
    return '0.00'
  }

  assertSafeInteger(cents, 'cents')

  const sign = cents < 0 ? '-' : ''
  const abs = BigInt(Math.abs(cents))
  const major = (abs / 100n).toString()
  const minor = (abs % 100n).toString().padStart(2, '0')

  return `${sign}${major}.${minor}`
}

/**
 * Parse a decimal currency string (e.g. "45.50") or whole integer major units into integer cents
 * without using parseFloat or floating-point multiplication.
 */
export function decimalToCents(value: string | number | null | undefined): number {
  if (value === null || value === undefined || value === '') {
    return 0
  }

  if (typeof value === 'number') {
    if (!Number.isSafeInteger(value)) {
      throw new RangeError(`Numeric input to decimalToCents must be an integer (got ${String(value)}).`)
    }
    const result = value * 100
    assertSafeInteger(result, 'cents')
    return result
  }

  const normalized = value.trim().replace(/,/g, '')
  const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(normalized)

  if (!match) {
    throw new Error(`Invalid monetary amount: ${value}`)
  }

  const sign = match[1] === '-' ? -1 : 1
  const major = Number(match[2] ?? '0')
  const minorStr = (match[3] ?? '').padEnd(2, '0')
  const minor = Number(minorStr)

  const total = sign * (major * 100 + minor)
  assertSafeInteger(total, 'cents')

  return total === 0 ? 0 : total
}

/**
 * Format basis points (e.g. 600 -> "6.00%") without floating-point math.
 */
export function formatBps(bps: number | null | undefined): string {
  if (bps === null || bps === undefined) {
    return 'Default'
  }

  assertSafeInteger(bps, 'bps')

  const sign = bps < 0 ? '-' : ''
  const abs = BigInt(Math.abs(bps))
  const whole = (abs / 100n).toString()
  const frac = (abs % 100n).toString().padStart(2, '0')

  return `${sign}${whole}.${frac}%`
}

/**
 * Suggest smart quick-cash tender amounts in integer cents for a given total (e.g. 1350 -> [1350, 1500, 2000, 5000, 10000]).
 */
export function suggestQuickCashTenders(grandTotalCents: number): number[] {
  assertSafeInteger(grandTotalCents, 'grandTotalCents')
  if (grandTotalCents <= 0) {
    return [0]
  }

  const candidates = new Set<number>([grandTotalCents])
  const denominations = [100, 500, 1000, 2000, 5000, 10000]

  for (const denom of denominations) {
    const roundedUp = Math.trunc((grandTotalCents + denom - 1) / denom) * denom
    if (roundedUp >= grandTotalCents) {
      candidates.add(roundedUp)
    }
  }

  return [...candidates].sort((a, b) => a - b).slice(0, 5)
}
