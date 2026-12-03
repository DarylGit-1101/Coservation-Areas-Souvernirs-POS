import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import {
  posDb,
  type CategoryRecord,
  type DeviceRecord,
  type ProductRecord,
  type ShopSettingsRecord,
  type VariantRecord,
} from '@/sync/db'

export interface ProductWithVariants extends ProductRecord {
  variants: VariantRecord[]
}

const DEFAULT_SHOP_SETTINGS: ShopSettingsRecord = {
  id: 1,
  shop_name: 'Conservation Areas Souvenir Shop',
  currency_code: 'MYR',
  tax_mode: 'inclusive',
  default_tax_rate_bps: 0,
  receipt_header: null,
  receipt_footer: null,
}

export const useCatalogStore = defineStore('catalog', () => {
  const shopSettings = ref<ShopSettingsRecord>({ ...DEFAULT_SHOP_SETTINGS })
  const categories = ref<CategoryRecord[]>([])
  const products = ref<ProductRecord[]>([])
  const variants = ref<VariantRecord[]>([])
  const devices = ref<DeviceRecord[]>([])
  const loaded = ref(false)

  const variantsByProductId = computed(() => {
    const map = new Map<number, VariantRecord[]>()
    for (const v of variants.value) {
      const list = map.get(v.product_id) ?? []
      list.push(v)
      map.set(v.product_id, list)
    }
    return map
  })

  const productById = computed(() => {
    const map = new Map<number, ProductRecord>()
    for (const p of products.value) {
      map.set(p.id, p)
    }
    return map
  })

  const productsWithVariants = computed<ProductWithVariants[]>(() =>
    products.value
      .map((p) => ({
        ...p,
        variants: variantsByProductId.value.get(p.id) ?? [],
      }))
      .filter((p) => p.variants.length > 0),
  )

  const favoriteProducts = computed<ProductWithVariants[]>(() =>
    productsWithVariants.value.filter((p) => p.is_favorite),
  )

  async function loadFromIndexedDb(): Promise<void> {
    const [settingsRow, catRows, prodRows, varRows, devRows] = await Promise.all([
      posDb.shop_settings.get(1),
      posDb.categories.orderBy('sort_order').toArray(),
      posDb.products.toArray(),
      posDb.variants.toArray(),
      posDb.devices.orderBy('code').toArray(),
    ])

    shopSettings.value = settingsRow ?? { ...DEFAULT_SHOP_SETTINGS }
    categories.value = catRows
    products.value = prodRows.sort((a, b) => a.name.localeCompare(b.name))
    variants.value = varRows.sort((a, b) => a.id - b.id)
    devices.value = devRows
    loaded.value = true
  }

  function findByBarcodeOrSku(
    code: string,
  ): { variant: VariantRecord; product: ProductRecord } | null {
    const normalized = code.trim()
    if (!normalized) {
      return null
    }

    const lower = normalized.toLowerCase()
    const matchedVariant = variants.value.find(
      (v) =>
        (v.barcode !== null && v.barcode.toLowerCase() === lower) ||
        v.sku.toLowerCase() === lower,
    )

    if (!matchedVariant) {
      return null
    }

    const product = productById.value.get(matchedVariant.product_id)
    if (!product) {
      return null
    }

    return { variant: matchedVariant, product }
  }

  function searchProducts(query: string, categoryId?: number | null): ProductWithVariants[] {
    const trimmed = query.trim().toLowerCase()

    return productsWithVariants.value.filter((p) => {
      if (categoryId !== undefined && categoryId !== null && p.category_id !== categoryId) {
        return false
      }

      if (!trimmed) {
        return true
      }

      if (p.name.toLowerCase().includes(trimmed)) {
        return true
      }

      return p.variants.some(
        (v) =>
          v.sku.toLowerCase().includes(trimmed) ||
          v.name.toLowerCase().includes(trimmed) ||
          (v.barcode !== null && v.barcode.toLowerCase().includes(trimmed)),
      )
    })
  }

  return {
    shopSettings,
    categories,
    products,
    variants,
    devices,
    loaded,
    productById,
    productsWithVariants,
    favoriteProducts,
    loadFromIndexedDb,
    findByBarcodeOrSku,
    searchProducts,
  }
})
