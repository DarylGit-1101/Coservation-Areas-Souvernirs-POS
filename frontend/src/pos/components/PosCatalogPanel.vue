<script setup lang="ts">
import { computed, ref } from 'vue'

import { useCatalogStore, type ProductWithVariants } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import { useSyncStore } from '@/sync/syncStore'
import AppIcon from '@/ui/AppIcon.vue'

const emit = defineEmits<{
  selectProduct: [product: ProductWithVariants]
}>()

const catalogStore = useCatalogStore()
const syncStore = useSyncStore()

const searchInputRef = ref<HTMLInputElement | null>(null)
const searchQuery = ref('')
const selectedFilter = ref<'all' | 'favorites' | number>('all')

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

const categoryMap = computed(() => {
  const map = new Map<number, { name: string; color: string | null }>()
  for (const cat of catalogStore.categories) {
    map.set(cat.id, { name: cat.name, color: cat.color })
  }
  return map
})

const filteredProducts = computed<ProductWithVariants[]>(() => {
  if (selectedFilter.value === 'favorites') {
    const query = searchQuery.value.trim().toLowerCase()
    if (!query) {
      return catalogStore.favoriteProducts
    }
    return catalogStore.favoriteProducts.filter(
      (p) =>
        p.name.toLowerCase().includes(query) ||
        p.variants.some(
          (v) =>
            v.name.toLowerCase().includes(query) ||
            v.sku.toLowerCase().includes(query) ||
            (v.barcode !== null && v.barcode.toLowerCase().includes(query)),
        ),
    )
  }

  const categoryId = typeof selectedFilter.value === 'number' ? selectedFilter.value : null
  return catalogStore.searchProducts(searchQuery.value, categoryId)
})

function getPriceLabel(product: ProductWithVariants): string {
  const prices = product.variants.map((v) => v.price_cents)
  const min = Math.min(...prices)
  const max = Math.max(...prices)
  if (min === max) {
    return formatMoney(min, currencyCode.value)
  }
  return `${formatMoney(min, currencyCode.value)} – ${formatMoney(max, currencyCode.value)}`
}

function getTotalStock(product: ProductWithVariants): number {
  return product.variants.reduce((sum, v) => sum + v.stock_on_hand, 0)
}

function getLowStockThreshold(product: ProductWithVariants): number {
  return Math.max(1, ...product.variants.map((v) => v.low_stock_threshold || 5))
}

function focusSearch(): void {
  searchInputRef.value?.focus()
  searchInputRef.value?.select()
}

defineExpose({ focusSearch })
</script>

<template>
  <section class="flex min-h-0 flex-col border-r border-slate-200 bg-slate-50/80">
    <!-- Search & Category Filter Bar -->
    <div class="shrink-0 space-y-2.5 border-b border-slate-200 bg-white px-4 py-3">
      <div class="relative flex items-center">
        <AppIcon
          name="search"
          size="sm"
          class="pointer-events-none absolute left-3.5 text-slate-400"
        />
        <input
          ref="searchInputRef"
          v-model="searchQuery"
          type="search"
          placeholder="Search souvenirs by name, SKU, or barcode..."
          class="w-full rounded-xl border border-slate-300 bg-slate-50 py-2.5 pl-10 pr-10 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-600 focus:bg-white focus:outline-none"
        />
        <button
          v-if="searchQuery"
          type="button"
          class="absolute right-2.5 flex h-6 w-6 items-center justify-center rounded-md text-slate-400 hover:bg-slate-200 hover:text-slate-700"
          aria-label="Clear search"
          @click="searchQuery = ''"
        >
          <AppIcon name="close" size="sm" />
        </button>
      </div>

      <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
        <button
          type="button"
          class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
          :class="
            selectedFilter === 'all'
              ? 'bg-slate-900 text-white shadow-2xs'
              : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
          "
          @click="selectedFilter = 'all'"
        >
          All Items
        </button>

        <button
          type="button"
          class="inline-flex shrink-0 items-center gap-1 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
          :class="
            selectedFilter === 'favorites'
              ? 'bg-emerald-700 text-white shadow-2xs'
              : 'bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
          "
          @click="selectedFilter = 'favorites'"
        >
          <AppIcon name="star" size="sm" :filled="selectedFilter === 'favorites'" />
          <span>Favorites</span>
        </button>

        <button
          v-for="cat in catalogStore.categories"
          :key="cat.id"
          type="button"
          class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
          :class="
            selectedFilter === cat.id
              ? 'bg-slate-900 text-white shadow-2xs'
              : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
          "
          @click="selectedFilter = cat.id"
        >
          <span
            v-if="cat.color"
            class="h-2 w-2 rounded-full"
            :style="{ backgroundColor: cat.color }"
          />
          <span>{{ cat.name }}</span>
        </button>
      </div>
    </div>

    <!-- Product Grid -->
    <div class="min-h-0 flex-1 overflow-y-auto p-4">
      <div
        v-if="filteredProducts.length === 0"
        class="flex h-full min-h-52 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center"
      >
        <AppIcon name="inventory_2" size="lg" class="text-slate-300" />
        <p class="mt-2 text-sm font-semibold text-slate-700">No items match this view</p>
        <p class="mt-1 max-w-xs text-xs text-slate-500">
          {{
            searchQuery
              ? 'Clear the search box or switch categories to browse more souvenirs.'
              : 'No products cached locally yet.'
          }}
        </p>
        <div class="mt-3 flex gap-2">
          <button
            v-if="searchQuery || selectedFilter !== 'all'"
            type="button"
            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            @click="
              searchQuery = '';
              selectedFilter = 'all'
            "
          >
            Reset Filters
          </button>
          <button
            v-else-if="syncStore.isOnline"
            type="button"
            class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
            :disabled="syncStore.isSyncing"
            @click="syncStore.syncNow({ forceFullCatalog: true })"
          >
            {{ syncStore.isSyncing ? 'Syncing...' : 'Sync Catalog' }}
          </button>
        </div>
      </div>

      <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
        <button
          v-for="product in filteredProducts"
          :key="product.id"
          type="button"
          class="group flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-3.5 text-left shadow-2xs transition hover:border-emerald-500 hover:shadow-sm active:scale-[0.985]"
          @click="emit('selectProduct', product)"
        >
          <div>
            <div class="flex items-center justify-between gap-2">
              <span
                class="h-1.5 w-8 rounded-full"
                :style="{
                  backgroundColor:
                    (product.category_id && categoryMap.get(product.category_id)?.color) ||
                    '#047857',
                }"
              />
              <AppIcon
                v-if="product.is_favorite"
                name="star"
                size="sm"
                filled
                class="text-amber-400"
              />
            </div>

            <h3 class="mt-2.5 line-clamp-2 text-sm font-semibold leading-snug text-slate-900">
              {{ product.name }}
            </h3>
            <p class="mt-1 font-mono text-[11px] text-slate-500">
              {{
                product.variants.length > 1
                  ? `${product.variants.length} options`
                  : product.variants[0]?.sku
              }}
            </p>
          </div>

          <div class="mt-4 flex items-end justify-between gap-2 border-t border-slate-100 pt-2.5">
            <span class="font-mono text-sm font-bold text-slate-900">
              {{ getPriceLabel(product) }}
            </span>
            <span
              v-if="product.track_inventory"
              class="shrink-0 rounded-md px-1.5 py-0.5 font-mono text-[10px] font-semibold"
              :class="
                getTotalStock(product) <= 0
                  ? 'bg-rose-50 text-rose-700'
                  : getTotalStock(product) <= getLowStockThreshold(product)
                    ? 'bg-amber-50 text-amber-700'
                    : 'bg-slate-100 text-slate-600'
              "
            >
              {{ getTotalStock(product) }} left
            </span>
          </div>
        </button>
      </div>
    </div>
  </section>
</template>
