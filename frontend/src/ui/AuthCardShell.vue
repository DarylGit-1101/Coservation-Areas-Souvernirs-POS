<script setup lang="ts">
import { computed } from 'vue'

import type { DeviceRecord } from '@/sync/db'
import AppIcon from './AppIcon.vue'

const props = withDefaults(
  defineProps<{
    title: string
    subtitle?: string
    badge?: string
    maxWidth?: 'sm' | 'md' | 'lg'
    device?: DeviceRecord | null
  }>(),
  {
    subtitle: undefined,
    badge: undefined,
    maxWidth: 'md',
    device: null,
  },
)

const widthClass = computed(() => {
  switch (props.maxWidth) {
    case 'sm':
      return 'max-w-sm'
    case 'lg':
      return 'max-w-lg'
    default:
      return 'max-w-md'
  }
})
</script>

<template>
  <main class="flex min-h-screen items-center justify-center bg-slate-100 p-4">
    <div
      class="w-full rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
      :class="widthClass"
    >
      <header class="border-b border-slate-100 pb-4">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <span
              v-if="badge"
              class="mb-1.5 inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700"
            >
              {{ badge }}
            </span>

            <div class="flex items-center gap-2.5">
              <div
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white"
              >
                <AppIcon name="forest" size="sm" />
              </div>
              <div class="min-w-0">
                <h1 class="truncate text-base font-bold text-slate-900">{{ title }}</h1>
                <p v-if="subtitle" class="truncate text-xs text-slate-500">{{ subtitle }}</p>
              </div>
            </div>
          </div>

          <div v-if="$slots['header-right']" class="shrink-0">
            <slot name="header-right" />
          </div>
        </div>

        <div
          v-if="device"
          class="mt-3.5 flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
        >
          <div class="flex min-w-0 items-center gap-2">
            <AppIcon
              :name="device.type === 'mobile' ? 'smartphone' : 'point_of_sale'"
              size="sm"
              class="text-slate-500"
            />
            <span class="font-mono font-bold text-slate-900">{{ device.code }}</span>
            <span class="truncate text-slate-600">{{ device.name }}</span>
          </div>
          <span
            class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-emerald-800"
          >
            {{ device.type }}
          </span>
        </div>
      </header>

      <div class="mt-5">
        <slot />
      </div>

      <footer v-if="$slots.footer" class="mt-5 border-t border-slate-100 pt-3.5">
        <slot name="footer" />
      </footer>
    </div>
  </main>
</template>
