import { describe, expect, it } from 'vitest'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { mount } from '@vue/test-utils'

import LoginView from '../views/LoginView.vue'

describe('LoginView', () => {
  it('renders only Staff ID and Password inputs', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/login', name: 'login', component: LoginView },
        { path: '/', name: 'pos', component: { render: () => null } },
      ],
    })
    await router.push('/login')
    await router.isReady()

    const wrapper = mount(LoginView, {
      global: {
        plugins: [createPinia(), router],
      },
    })

    const inputs = wrapper.findAll('input')
    expect(inputs).toHaveLength(2)
    expect(wrapper.find('#staff-id').exists()).toBe(true)
    expect(wrapper.find('#staff-password').exists()).toBe(true)
    expect(wrapper.text()).toContain('Staff ID')
    expect(wrapper.text()).toContain('Password')
    expect(wrapper.text()).toContain('Sign In')
    expect(wrapper.text()).not.toContain('Device Code')
  })
})
