import { createRouter, createWebHistory } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { useShiftStore } from '@/shifts/shiftStore'
import { useSyncStore } from '@/sync/syncStore'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    requiresManager?: boolean
    requiresOpenShift?: boolean
  }
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/setup',
      name: 'setup',
      component: () => import('@/views/TerminalSetupView.vue'),
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
    },
    {
      path: '/shift/open',
      name: 'shift-open',
      component: () => import('@/views/ShiftOpenView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/shift/close',
      name: 'shift-close',
      component: () => import('@/views/ShiftCloseView.vue'),
      meta: { requiresAuth: true, requiresOpenShift: true },
    },
    {
      path: '/',
      name: 'pos',
      component: () => import('@/views/PosRegisterView.vue'),
      meta: { requiresAuth: true, requiresOpenShift: true },
    },
  ],
})

let storesInitialized = false

router.beforeEach(async (to) => {
  const authStore = useAuthStore()
  const catalogStore = useCatalogStore()
  const shiftStore = useShiftStore()
  const syncStore = useSyncStore()

  if (!authStore.hydrated) {
    await authStore.hydrate()
  }

  if (!storesInitialized) {
    storesInitialized = true
    syncStore.attachNetworkListeners()
    await Promise.all([catalogStore.loadFromIndexedDb(), syncStore.refreshOutboxState()])

    if (authStore.isAuthenticated) {
      await shiftStore.syncActiveShiftFromServer()
      if (syncStore.isOnline) {
        void syncStore.syncNow()
      }
    } else if (authStore.boundDevice) {
      await shiftStore.loadActiveShift(authStore.boundDevice.id)
    }
  }

  // 1. Fresh/unconfigured browser must complete Admin Terminal Setup first
  if (!authStore.isTerminalConfigured && to.name !== 'setup') {
    return { name: 'setup' }
  }

  // 2. Auth gate for protected routes
  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return { name: 'login' }
  }

  // 3. Signed-in users visiting /login go straight to POS or Open Shift
  if (to.name === 'login' && authStore.isAuthenticated) {
    return { name: shiftStore.hasOpenShift ? 'pos' : 'shift-open' }
  }

  // 4. Manager-only routes
  if (to.meta.requiresManager && !authStore.canManageTerminal) {
    return { name: shiftStore.hasOpenShift ? 'pos' : 'shift-open' }
  }

  // 5. Open-shift gate for POS and Shift Close
  if (to.meta.requiresOpenShift && !shiftStore.hasOpenShift) {
    return { name: 'shift-open' }
  }

  // 6. If shift is already open, /shift/open redirects to POS
  if (to.name === 'shift-open' && shiftStore.hasOpenShift) {
    return { name: 'pos' }
  }

  return true
})

export default router
