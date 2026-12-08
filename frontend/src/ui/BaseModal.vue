<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue'

import AppIcon from './AppIcon.vue'

export type ModalMaxWidth = 'xs' | 'sm' | 'md' | 'lg' | '2xl'

const props = withDefaults(
  defineProps<{
    title: string
    subtitle?: string
    maxWidth?: ModalMaxWidth
    closeOnBackdrop?: boolean
    closeOnEsc?: boolean
    hideCloseButton?: boolean
  }>(),
  {
    subtitle: undefined,
    maxWidth: 'md',
    closeOnBackdrop: true,
    closeOnEsc: true,
    hideCloseButton: false,
  },
)

const emit = defineEmits<{
  close: []
}>()

const titleId = `modal-title-${Math.random().toString(36).slice(2, 9)}`

const maxWidthClass = computed(() => {
  switch (props.maxWidth) {
    case 'xs':
      return 'max-w-xs'
    case 'sm':
      return 'max-w-sm'
    case 'lg':
      return 'max-w-lg'
    case '2xl':
      return 'max-w-2xl'
    default:
      return 'max-w-md'
  }
})

function handleBackdropClick(): void {
  if (props.closeOnBackdrop) {
    emit('close')
  }
}

function handleKeydown(event: KeyboardEvent): void {
  if (props.closeOnEsc && event.key === 'Escape') {
    event.preventDefault()
    emit('close')
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <div
    class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[2px]"
    role="dialog"
    aria-modal="true"
    :aria-labelledby="titleId"
    @click.self="handleBackdropClick"
  >
    <div
      class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
      :class="maxWidthClass"
    >
      <header class="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <div class="min-w-0">
          <h2 :id="titleId" class="text-base font-bold text-slate-900">{{ title }}</h2>
          <p v-if="subtitle" class="mt-0.5 text-xs text-slate-500">{{ subtitle }}</p>
        </div>

        <div class="flex shrink-0 items-center gap-2">
          <slot name="header-extra" />
          <button
            v-if="!hideCloseButton"
            type="button"
            class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
            aria-label="Close dialog"
            @click="emit('close')"
          >
            <AppIcon name="close" size="sm" />
          </button>
        </div>
      </header>

      <div class="min-h-0 flex-1 overflow-y-auto">
        <slot />
      </div>

      <footer v-if="$slots.footer" class="shrink-0 border-t border-slate-200 bg-white px-5 py-3.5">
        <slot name="footer" />
      </footer>
    </div>
  </div>
</template>
