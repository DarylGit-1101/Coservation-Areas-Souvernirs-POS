import { readonly, ref } from 'vue'

export type ToastTone = 'info' | 'success' | 'warning' | 'error'

export interface ToastItem {
  id: number
  message: string
  tone: ToastTone
}

const toasts = ref<ToastItem[]>([])
const timers = new Map<number, ReturnType<typeof setTimeout>>()
let nextId = 1

function dismiss(id: number): void {
  const timer = timers.get(id)
  if (timer) {
    clearTimeout(timer)
    timers.delete(id)
  }
  toasts.value = toasts.value.filter((t) => t.id !== id)
}

function show(message: string, tone: ToastTone = 'info', durationMs = 2800): number {
  const id = nextId++
  toasts.value = [...toasts.value.slice(-2), { id, message, tone }]

  if (durationMs > 0) {
    const timer = setTimeout(() => {
      dismiss(id)
    }, durationMs)
    timers.set(id, timer)
  }

  return id
}

function clearAll(): void {
  for (const timer of timers.values()) {
    clearTimeout(timer)
  }
  timers.clear()
  toasts.value = []
}

export function useToast() {
  return {
    toasts: readonly(toasts),
    show,
    info: (message: string, durationMs?: number) => show(message, 'info', durationMs),
    success: (message: string, durationMs?: number) => show(message, 'success', durationMs),
    warning: (message: string, durationMs?: number) => show(message, 'warning', durationMs),
    error: (message: string, durationMs?: number) => show(message, 'error', durationMs),
    dismiss,
    clearAll,
  }
}
