import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

import {
  centsToDecimal,
  decimalToCents,
  formatBps,
  formatMoney,
  suggestQuickCashTenders,
} from '../money'
import { calculatePricing, roundHalfUpDiv } from '../pricingCalculator'
import type { PricingInput, PricingResult } from '../types'

interface GoldenCase {
  name: string
  input: PricingInput
  expected: PricingResult
}

interface GoldenSuite {
  version: number
  cases: GoldenCase[]
}

const goldenPath = resolve(__dirname, '../../../../shared/pricing_cases.json')
const goldenSuite = JSON.parse(readFileSync(goldenPath, 'utf-8')) as GoldenSuite

describe('Shared Golden Pricing Suite (shared/pricing_cases.json)', () => {
  it.each(goldenSuite.cases)('matches golden case: $name', ({ input, expected }) => {
    expect(calculatePricing(input)).toEqual(expected)
  })
})

describe('roundHalfUpDiv', () => {
  it('handles exact tie and boundary cases deterministically', () => {
    expect(roundHalfUpDiv(0, 10000)).toBe(0)
    expect(roundHalfUpDiv(4999, 10000)).toBe(0)
    expect(roundHalfUpDiv(5000, 10000)).toBe(1)
    expect(roundHalfUpDiv(1, 2)).toBe(1)
    expect(roundHalfUpDiv(1, 3)).toBe(0)
    expect(roundHalfUpDiv(2, 3)).toBe(1)
  })

  it('rejects non-positive denominators, negative numerators, and floats', () => {
    expect(() => roundHalfUpDiv(100, 0)).toThrow('Denominator must be greater than zero.')
    expect(() => roundHalfUpDiv(-1, 100)).toThrow('Numerator must be non-negative.')
    expect(() => roundHalfUpDiv(12.5, 100)).toThrow('safe integer')
  })
})

describe('Money formatting and parsing (zero-float)', () => {
  it('formats integer cents into currency strings', () => {
    expect(formatMoney(null)).toBe('—')
    expect(formatMoney(0)).toBe('MYR 0.00')
    expect(formatMoney(5)).toBe('MYR 0.05')
    expect(formatMoney(1350)).toBe('MYR 13.50')
    expect(formatMoney(1234567)).toBe('MYR 12,345.67')
    expect(formatMoney(-250)).toBe('-MYR 2.50')
  })

  it('converts between integer cents and decimal strings without float drift', () => {
    expect(centsToDecimal(4500)).toBe('45.00')
    expect(centsToDecimal(-45)).toBe('-0.45')
    expect(decimalToCents('13.50')).toBe(1350)
    expect(decimalToCents('1,234.05')).toBe(123405)
    expect(decimalToCents('19.9')).toBe(1990)
    expect(decimalToCents(45)).toBe(4500)
    expect(decimalToCents('')).toBe(0)
    expect(() => decimalToCents(13.5)).toThrow('must be an integer')
    expect(() => decimalToCents('13.555')).toThrow('Invalid monetary amount')
  })

  it('formats basis points and suggests quick cash tenders', () => {
    expect(formatBps(null)).toBe('Default')
    expect(formatBps(600)).toBe('6.00%')
    expect(suggestQuickCashTenders(1350)).toEqual([1350, 1400, 1500, 2000, 5000])
  })
})
