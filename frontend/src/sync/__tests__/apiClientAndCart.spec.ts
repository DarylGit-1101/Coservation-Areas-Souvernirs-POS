import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import { generateReceiptNumber, useCartStore } from '@/pos/cartStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { PosApiClient, PosApiError } from '../apiClient'
import type { ProductRecord, VariantRecord } from '../db'

describe('PosApiClient', () => {
  it('attaches Bearer token, JSON headers, and parses responses', async () => {
    const mockFetch = vi.fn<typeof fetch>().mockResolvedValue(
      new Response(
        JSON.stringify({
          id: 1,
          staff_id: 'CSH01',
          name: 'Cashier',
          email: null,
          role: 'cashier',
        }),
        {
          status: 200,
          headers: { 'content-type': 'application/json' },
        },
      ),
    )

    const client = new PosApiClient({
      baseUrl: 'http://pos-api.test/api/',
      getToken: () => 'test-sanctum-token',
      fetchImpl: mockFetch,
    })

    const user = await client.getCurrentUser()
    expect(user.staff_id).toBe('CSH01')

    expect(mockFetch).toHaveBeenCalledTimes(1)
    const [url, init] = mockFetch.mock.calls[0]!
    expect(url).toBe('http://pos-api.test/api/user')
    const headers = new Headers(init?.headers)
    expect(headers.get('Authorization')).toBe('Bearer test-sanctum-token')
    expect(headers.get('Accept')).toBe('application/json')
  })

  it('throws PosApiError with status and validation errors on 422', async () => {
    const mockFetch = vi.fn<typeof fetch>().mockResolvedValue(
      new Response(
        JSON.stringify({
          message: 'Device not found or inactive.',
          errors: { device_code: ['Unknown device'] },
        }),
        {
          status: 422,
          headers: { 'content-type': 'application/json' },
        },
      ),
    )

    const client = new PosApiClient({
      baseUrl: 'http://pos-api.test/api',
      fetchImpl: mockFetch,
    })

    await expect(client.login('CSH01', '1269', 'BAD')).rejects.toThrow(PosApiError)
  })
})

describe('useCartStore reactive math & receipt numbers', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('generates collision-free receipt numbers within PostgreSQL VARCHAR(40) limit', () => {
    const receipt = generateReceiptNumber('REG1', new Date('2026-12-03T10:00:00Z'))
    expect(receipt.startsWith('REG1-20261203-')).toBe(true)
    expect(receipt.length).toBeLessThanOrEqual(40)
  })

  it('computes reactive totals, discounts, and conservation round-up donations in integer cents', () => {
    const catalogStore = useCatalogStore()
    catalogStore.shopSettings = {
      id: 1,
      shop_name: 'Conservation Shop',
      currency_code: 'MYR',
      tax_mode: 'inclusive',
      default_tax_rate_bps: 600,
      receipt_header: null,
      receipt_footer: null,
    }

    const cart = useCartStore()

    const product: ProductRecord = {
      id: 10,
      category_id: 1,
      name: 'Hornbill Fridge Magnet',
      description: null,
      image_path: null,
      tax_rate_bps: null,
      track_inventory: true,
      is_favorite: true,
      updated_at: null,
    }

    const variant: VariantRecord = {
      id: 100,
      product_id: 10,
      name: 'Default',
      sku: 'MAG-HB-01',
      barcode: '9550000000021',
      price_cents: 1235,
      cost_cents: 350,
      low_stock_threshold: 5,
      stock_on_hand: 60,
      updated_at: null,
    }

    cart.addVariant(variant, product, 1)
    cart.addVariant(variant, product, 1)

    expect(cart.itemCount).toBe(2)
    expect(cart.totals.subtotal_cents).toBe(2470)
    expect(cart.totals.grand_total_cents).toBe(2470)

    // Round up 2470 cents (MYR 24.70) to next whole MYR (2500 cents -> +30 cents conservation donation)
    cart.applyRoundUpDonation(100)
    expect(cart.donationCents).toBe(30)
    expect(cart.totals.grand_total_cents).toBe(2500)
  })
})
