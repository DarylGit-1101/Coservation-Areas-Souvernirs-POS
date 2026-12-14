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

  if (!authStore.isTerminalConfigured && to.name !== 'setup') {
    return { name: 'setup' }
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return { name: 'login' }
  }

  if (to.name === 'login' && authStore.isAuthenticated) {
    return { name: shiftStore.hasOpenShift ? 'pos' : 'shift-open' }
  }

  if (to.meta.requiresManager && !authStore.canManageTerminal) {
    return { name: shiftStore.hasOpenShift ? 'pos' : 'shift-open' }
  }

  if (to.meta.requiresOpenShift && !shiftStore.hasOpenShift) {
    return { name: 'shift-open' }
  }

  if (to.name === 'shift-open' && shiftStore.hasOpenShift) {
    return { name: 'pos' }
  }

  return true
})

export default router
