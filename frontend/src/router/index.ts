import { createRouter, createWebHistory } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { useShiftStore } from '@/shifts/shiftStore'
import { useSyncStore } from '@/sync/syncStore'
import LoginView from '@/views/LoginView.vue'
import PosWorkspaceView from '@/views/PosWorkspaceView.vue'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: LoginView,
    },
    {
      path: '/',
      name: 'pos',
      component: PosWorkspaceView,
      meta: { requiresAuth: true },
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
    await Promise.all([
      catalogStore.loadFromIndexedDb(),
      syncStore.refreshOutboxState(),
    ])

    if (authStore.isAuthenticated) {
      await shiftStore.loadActiveShift()
      if (syncStore.isOnline) {
        void syncStore.syncNow()
      }
    }
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return { name: 'login' }
  }

  if (to.name === 'login' && authStore.isAuthenticated) {
    return { name: 'pos' }
  }

  return true
})

export default router
