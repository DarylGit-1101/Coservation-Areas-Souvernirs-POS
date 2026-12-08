<script setup lang="ts">
import AppIcon from './AppIcon.vue'
import { useToast, type ToastTone } from './useToast'

const { toasts, dismiss } = useToast()

const toneStyles: Record<ToastTone, { bg: string; icon: string }> = {
  info: { bg: 'border-slate-700 bg-slate-900 text-white', icon: 'info' },
  success: { bg: 'border-emerald-700 bg-emerald-800 text-white', icon: 'check_circle' },
  warning: { bg: 'border-amber-600 bg-amber-700 text-white', icon: 'warning' },
  error: { bg: 'border-rose-700 bg-rose-800 text-white', icon: 'error' },
}
</script>

<template>
  <div
    v-if="toasts.length > 0"
    class="pointer-events-none fixed bottom-4 left-1/2 z-60 flex -translate-x-1/2 flex-col items-center gap-2 px-4"
    aria-live="polite"
  >
    <div
      v-for="item in toasts"
      :key="item.id"
      role="status"
      class="pointer-events-auto flex items-center gap-2 rounded-full border px-4 py-2 text-xs font-medium shadow-lg"
      :class="toneStyles[item.tone].bg"
    >
      <AppIcon :name="toneStyles[item.tone].icon" size="sm" />
      <span>{{ item.message }}</span>
      <button
        type="button"
        class="ml-1 rounded-full p-0.5 opacity-75 hover:opacity-100"
        aria-label="Dismiss notification"
        @click="dismiss(item.id)"
      >
        <AppIcon name="close" size="sm" />
      </button>
    </div>
  </div>
</template>
