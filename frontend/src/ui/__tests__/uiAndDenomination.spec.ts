import { beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'

import CashDenominationCounter from '@/shifts/components/CashDenominationCounter.vue'
import BaseModal from '@/ui/BaseModal.vue'
import { useToast } from '@/ui/useToast'

describe('UI primitives & CashDenominationCounter', () => {
  beforeEach(() => {
    useToast().clearAll()
  })

  it('computes exact integer sen totals across MYR notes and coins and resets cleanly', async () => {
    const wrapper = mount(CashDenominationCounter, {
      props: { currencyCode: 'MYR' },
    })

    // Increase RM 100 twice (20000) and 50 sen three times (150) => 20150 sen
    await wrapper.get('button[aria-label="Increase RM 100"]').trigger('click')
    await wrapper.get('button[aria-label="Increase RM 100"]').trigger('click')
    await wrapper.get('button[aria-label="Increase 50 sen"]').trigger('click')
    await wrapper.get('button[aria-label="Increase 50 sen"]').trigger('click')
    await wrapper.get('button[aria-label="Increase 50 sen"]').trigger('click')

    const emitted = wrapper.emitted('update:totalCents') ?? []
    expect(emitted[emitted.length - 1]).toEqual([20150])
    expect(wrapper.text()).toContain('MYR 201.50')
    expect(wrapper.text()).toContain('5 pcs')

    // Reset clears back to 0 sen
    const resetButton = wrapper.findAll('button').find((b) => b.text() === 'Reset')
    expect(resetButton).toBeDefined()
    await resetButton!.trigger('click')

    const afterReset = wrapper.emitted('update:totalCents') ?? []
    expect(afterReset[afterReset.length - 1]).toEqual([0])
  })

  it('emits close on Escape key and close button in BaseModal', async () => {
    const wrapper = mount(BaseModal, {
      props: {
        title: 'Test Dialog',
        subtitle: 'Modal subtitle',
      },
      slots: {
        default: '<p>Modal body</p>',
      },
    })

    expect(wrapper.text()).toContain('Test Dialog')
    expect(wrapper.text()).toContain('Modal body')

    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(wrapper.emitted('close')).toHaveLength(1)

    await wrapper.get('button[aria-label="Close dialog"]').trigger('click')
    expect(wrapper.emitted('close')).toHaveLength(2)

    wrapper.unmount()
  })

  it('manages toast notifications queue and dismissal without leaks', () => {
    const toast = useToast()

    const id1 = toast.success('Saved offline', 0)
    toast.warning('2 queued', 0)

    expect(toast.toasts.value).toHaveLength(2)
    expect(toast.toasts.value[0]?.tone).toBe('success')

    toast.dismiss(id1)
    expect(toast.toasts.value).toHaveLength(1)
    expect(toast.toasts.value[0]?.message).toBe('2 queued')

    toast.clearAll()
    expect(toast.toasts.value).toHaveLength(0)
  })
})
