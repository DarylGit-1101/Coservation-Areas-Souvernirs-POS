<script setup lang="ts">
import { computed } from 'vue'

import AppIcon from './AppIcon.vue'

export type AlertTone = 'error' | 'warning' | 'success' | 'info'

const props = withDefaults(
  defineProps<{
    tone?: AlertTone
    title?: string
  }>(),
  {
    tone: 'info',
    title: undefined,
  },
)

const toneConfig = computed(() => {
  switch (props.tone) {
    case 'error':
      return {
        wrapper: 'border-rose-200 bg-rose-50 text-rose-800',
        iconColor: 'text-rose-600',
        icon: 'error',
        role: 'alert' as const,
      }
    case 'warning':
      return {
        wrapper: 'border-amber-200 bg-amber-50 text-amber-900',
        iconColor: 'text-amber-600',
        icon: 'warning',
        role: 'status' as const,
      }
    case 'success':
      return {
        wrapper: 'border-emerald-200 bg-emerald-50 text-emerald-900',
        iconColor: 'text-emerald-600',
        icon: 'check_circle',
        role: 'status' as const,
      }
    default:
      return {
        wrapper: 'border-slate-200 bg-slate-50 text-slate-700',
        iconColor: 'text-slate-500',
        icon: 'info',
        role: 'status' as const,
      }
  }
})
</script>

<template>
  <div
    :role="toneConfig.role"
    class="flex items-start gap-2.5 rounded-xl border px-3.5 py-2.5 text-xs leading-relaxed"
    :class="toneConfig.wrapper"
  >
    <AppIcon :name="toneConfig.icon" size="sm" class="mt-0.5" :class="toneConfig.iconColor" />
    <div class="min-w-0 flex-1">
      <p v-if="title" class="font-semibold">{{ title }}</p>
      <div :class="title ? 'mt-0.5 opacity-90' : ''">
        <slot />
      </div>
    </div>
  </div>
</template>
