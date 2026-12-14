// Integer minor-unit (cents/sen) helpers — no floating-point arithmetic.

export function assertSafeInteger(value: number, label = 'Monetary value'): void {
  if (!Number.isSafeInteger(value)) {
    throw new RangeError(`${label} must be a safe integer in minor units (got ${String(value)}).`)
  }
}

function addThousandsSeparators(digits: string): string {
  return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
}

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
