import { describe, expect, it } from 'vitest'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { mount } from '@vue/test-utils'

import LoginView from '../views/LoginView.vue'

describe('LoginView', () => {
  it('renders POS login form and seeded quick-fill presets', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/login', name: 'login', component: LoginView },
        { path: '/', name: 'pos', component: { template: '<div>POS</div>' } },
      ],
    })
    await router.push('/login')
    await router.isReady()

    const wrapper = mount(LoginView, {
      global: {
        plugins: [createPinia(), router],
      },
    })

    expect(wrapper.text()).toContain('Conservation Souvenirs POS')
    expect(wrapper.text()).toContain('Staff ID')
    expect(wrapper.text()).toContain('Sign In to Device')
    expect(wrapper.text()).toContain('CSH01 • Cashier (PIN 0000)')
  })
})
