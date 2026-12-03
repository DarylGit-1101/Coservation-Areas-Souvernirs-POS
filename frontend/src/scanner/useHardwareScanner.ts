import { onMounted, onUnmounted } from 'vue'

/**
 * Global zero-click USB / Bluetooth HID barcode scanner listener.
 * Captures rapid keystrokes ending in Enter whenever focus is not in a text input.
 */
export function useHardwareScanner(
  onBarcode: (barcode: string) => void,
  isEnabled: () => boolean = () => true,
): void {
  let buffer = ''
  let lastKeyTime = 0
  const MAX_INTERVAL_MS = 60

  function isEditableTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
      return false
    }
    const tag = target.tagName
    return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target.isContentEditable
  }

  function handleKeydown(event: KeyboardEvent): void {
    if (!isEnabled() || isEditableTarget(event.target)) {
      return
    }

    if (event.ctrlKey || event.altKey || event.metaKey) {
      return
    }

    const now = performance.now()
    if (now - lastKeyTime > MAX_INTERVAL_MS) {
      buffer = ''
    }
    lastKeyTime = now

    if (event.key === 'Enter') {
      if (buffer.length >= 3) {
        event.preventDefault()
        const scanned = buffer
        buffer = ''
        onBarcode(scanned)
      } else {
        buffer = ''
      }
      return
    }

    if (event.key.length === 1) {
      buffer += event.key
    }
  }

  onMounted(() => {
    window.addEventListener('keydown', handleKeydown)
  })

  onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown)
  })
}
