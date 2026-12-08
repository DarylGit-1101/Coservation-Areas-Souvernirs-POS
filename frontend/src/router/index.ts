import { defineComponent, h } from 'vue'
import { createRouter, createWebHistory, useRouter } from 'vue-router'

import { useAuthStore } from '@/pos/authStore'
import { useCatalogStore } from '@/pos/catalogStore'
import { useShiftStore } from '@/shifts/shiftStore'
import { useSyncStore } from '@/sync/syncStore'
import LoginView from '@/views/LoginView.vue'

const PosPlaceholderView = defineComponent({
  name: 'PosPlaceholderView',
  setup() {
    const authStore = useAuthStore()
    const router = useRouter()

    async function handleLogout(): Promise<void> {
      await authStore.logout()
      await router.replace({ name: 'login' })
    }

    return () =>
      h('main', { class: 'min-h-screen bg-slate-50 p-6' }, [
        h(
          'div',
          {
            class:
              'mx-auto flex max-w-3xl items-center justify-between rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm',
          },
          [
            h('span', { class: 'text-slate-700' }, [
              'Signed in as ',
              h('strong', { class: 'font-mono text-slate-900' }, authStore.user?.staff_id ?? ''),
              ` (${authStore.user?.name ?? ''})`,
            ]),
            h(
              'button',
              {
                type: 'button',
                class:
                  'rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100',
                onClick: handleLogout,
              },
              'Sign Out',
            ),
          ],
        ),
      ])
  },
})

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
      component: PosPlaceholderView,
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
    await Promise.all([catalogStore.loadFromIndexedDb(), syncStore.refreshOutboxState()])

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
