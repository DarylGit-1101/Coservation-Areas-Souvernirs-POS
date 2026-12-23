<script setup lang="ts">
import { computed, ref } from 'vue'

import { useCartStore } from '@/pos/cartStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { formatMoney } from '@/pos/money'
import type { ParkedCartRecord } from '@/sync/db'
import AppIcon from '@/ui/AppIcon.vue'
import BaseAlert from '@/ui/BaseAlert.vue'
import BaseModal from '@/ui/BaseModal.vue'

const emit = defineEmits<{
  close: []
  parked: [label: string]
  resumed: [label: string]
}>()

const cartStore = useCartStore()
const catalogStore = useCatalogStore()

const parkLabel = ref('')
const errorMessage = ref<string | null>(null)
const busy = ref(false)

const currencyCode = computed(() => catalogStore.shopSettings.currency_code || 'MYR')

function parkedItemCount(cart: ParkedCartRecord): number {
  return cart.lines.reduce((sum, l) => sum + l.quantity, 0)
}

function parkedSubtotalCents(cart: ParkedCartRecord): number {
  return cart.lines.reduce((sum, l) => sum + l.unit_price_cents * l.quantity, 0)
}

function formatTime(iso: string): string {
  try {
    return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
  } catch {
    return iso
  }
}

async function handleParkCurrent(): Promise<void> {
  if (cartStore.isEmpty || busy.value) return
  busy.value = true
  errorMessage.value = null
  try {
    const record = await cartStore.parkCurrentCart(parkLabel.value)
    parkLabel.value = ''
    emit('parked', record.label)
    emit('close')
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to park cart.'
  } finally {
    busy.value = false
  }
}

async function handleResume(cart: ParkedCartRecord): Promise<void> {
  if (busy.value) return
  busy.value = true
  errorMessage.value = null
  try {
    if (!cartStore.isEmpty) {
      await cartStore.parkCurrentCart('Auto-held Cart')
    }
    await cartStore.resumeParkedCart(cart.id)
    emit('resumed', cart.label)
    emit('close')
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to resume parked cart.'
  } finally {
    busy.value = false
  }
}

async function handleDelete(cartId: string): Promise<void> {
  if (busy.value) return
  busy.value = true
  errorMessage.value = null
  try {
    await cartStore.deleteParkedCart(cartId)
  } catch (err) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to delete parked cart.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <BaseModal
    title="Parked Carts"
    subtitle="Hold a customer's basket and resume it anytime."
    max-width="md"
    @close="emit('close')"
  >
    <div class="space-y-4 p-5">
      <form
        v-if="!cartStore.isEmpty"
        class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3.5"
        @submit.prevent="handleParkCurrent"
      >
        <p class="text-xs font-semibold text-emerald-900">
          Park Current Cart ({{ cartStore.itemCount }} items •
          <span class="font-mono">{{ formatMoney(cartStore.totals.grand_total_cents, currencyCode) }}</span>)
        </p>
        <div class="mt-2 flex gap-2">
          <input
            v-model="parkLabel"
            type="text"
            maxlength="60"
            placeholder="Optional note (e.g. Blue hat customer)"
            class="min-w-0 flex-1 rounded-lg border border-emerald-200 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-emerald-600"
          />
          <button
            type="submit"
            :disabled="busy"
            class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-800 disabled:opacity-50"
          >
            <AppIcon name="pause_circle" size="sm" />
            <span>Park</span>
          </button>
        </div>
      </form>

      <BaseAlert v-if="errorMessage" tone="error">{{ errorMessage }}</BaseAlert>

      <div
        v-if="cartStore.parkedCarts.length === 0"
        class="rounded-xl border border-dashed border-slate-200 bg-slate-50 py-8 text-center"
      >
        <AppIcon name="shopping_basket" class="text-slate-400" />
        <p class="mt-2 text-xs font-semibold text-slate-600">No parked carts</p>
        <p class="mt-0.5 text-[11px] text-slate-400">
          Park an active cart above when a customer steps away.
        </p>
      </div>

      <ul v-else class="max-h-72 space-y-2 overflow-y-auto">
        <li
          v-for="cart in cartStore.parkedCarts"
          :key="cart.id"
          class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3"
        >
          <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-slate-900">{{ cart.label }}</p>
            <p class="mt-0.5 text-[11px] text-slate-500">
              {{ parkedItemCount(cart) }} item(s) •
              <span class="font-mono font-semibold text-slate-700">
                {{ formatMoney(parkedSubtotalCents(cart), currencyCode) }}
              </span>
              • {{ formatTime(cart.created_at) }}
            </p>
          </div>

          <div class="flex shrink-0 items-center gap-1.5">
            <button
              type="button"
              :disabled="busy"
              class="inline-flex items-center gap-1 rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-800 disabled:opacity-50"
              @click="handleResume(cart)"
            >
              <AppIcon name="play_arrow" size="sm" />
              <span>Resume</span>
            </button>
            <button
              type="button"
              :disabled="busy"
              class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-50"
              aria-label="Delete parked cart"
              @click="handleDelete(cart.id)"
            >
              <AppIcon name="delete" size="sm" />
            </button>
          </div>
        </li>
      </ul>
    </div>

    <template #footer>
      <div class="flex justify-end">
        <button
          type="button"
          class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
          @click="emit('close')"
        >
          Close
        </button>
      </div>
    </template>
  </BaseModal>
</template>
