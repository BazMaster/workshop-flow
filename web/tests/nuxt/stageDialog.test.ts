import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import StageDialog from '~/components/StageDialog.vue'
import type { Order } from '~/types/api'
import type { StageProposal } from '~/utils/timeline'
import { conflict, exampleOrder, lateOrder } from '../fixtures'
import { fakeApi, givenState } from './fakeApi'

let mounted: VueWrapper | undefined
afterEach(() => {
  mounted?.unmount()
  vi.unstubAllGlobals()
})

async function open(stageId: number, proposal: StageProposal | null = null, order: Order = exampleOrder()) {
  givenState([order])
  const wrapper = await mountSuspended(StageDialog, { props: { order, stageId, proposal } })
  mounted = wrapper
  const button = (text: string) => wrapper.findAll('button').find(item => item.text() === text)
  return { wrapper, button }
}

describe('the buttons follow the rights sent by the server', () => {
  it('shows only what is allowed', async () => {
    const { button } = await open(12)
    expect(button('Finish')).toBeDefined()
    expect(button('Report a delay')).toBeDefined()
    expect(button('Move one step back')).toBeDefined()
    expect(button('Start')).toBeUndefined()
    expect(button('Cannot start yet')).toBeUndefined()
  })

  it('shows no action when nothing is allowed', async () => {
    const { wrapper, button } = await open(11)
    for (const text of ['Start', 'Finish', 'Report a delay', 'Cannot start yet', 'Move one step back']) {
      expect(button(text)).toBeUndefined()
    }
    expect(wrapper.text()).toContain('nothing you can change')
  })

  it('does not open a form that the person may not use', async () => {
    const { wrapper } = await open(11, { form: 'delay', days: 2 })
    expect(wrapper.find('form').exists()).toBe(false)
  })
})

describe('reporting a delay', () => {
  it('explains the sum, asks for a reason, then saves and closes', async () => {
    const api = fakeApi({ writes: [{ data: { data: lateOrder() } }] })
    const { wrapper, button } = await open(12)
    await button('Report a delay')?.trigger('click')
    await wrapper.find('input[type=number]').setValue(2)
    expect(wrapper.text()).toContain('Planned 2 days + 2 = 4 working days')
    expect(wrapper.find('textarea').attributes()).toHaveProperty('required')

    await wrapper.find('textarea').setValue('The blade broke')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.writes()).toEqual([
      { method: 'PUT', path: '/api/stages/12/delay', body: { version: 4, days: 2, reason: 'The blade broke' } },
    ])
    expect(useOrders().orders.value[1]?.version).toBe(5)
    expect(useNotice().notice.value?.text).toContain('Forecast: 10 Mar → 12 Mar')
    expect(wrapper.emitted('close')).toHaveLength(1)
  })

  it('needs no reason to remove a delay', async () => {
    const api = fakeApi({ writes: [{ data: { data: exampleOrder({ version: 6 }) } }] })
    const { wrapper } = await open(12, { form: 'delay', days: 0 }, lateOrder())
    expect(wrapper.find('textarea').exists()).toBe(false)
    await wrapper.find('form').trigger('submit')
    expect(api.writes()[0]?.body).toMatchObject({ days: 0 })
  })

  it('shows a rule of the server and keeps the text', async () => {
    fakeApi({ writes: [{ status: 422, data: { message: 'Drawing is not done yet.', errors: {} } }] })
    const { wrapper } = await open(12, { form: 'delay', days: 3 })
    await wrapper.find('textarea').setValue('No power')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[role=alert]').text()).toContain('Drawing is not done yet.')
    expect(wrapper.find('textarea').element.value).toBe('No power')
  })

  it('keeps the text when the server cannot be reached', async () => {
    fakeApi({ writes: ['offline'] })
    const { wrapper } = await open(12, { form: 'delay', days: 3 })
    await wrapper.find('textarea').setValue('No power')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[role=alert]').text()).toContain('cannot be reached')
    expect(wrapper.find('textarea').element.value).toBe('No power')
    expect(wrapper.emitted('close')).toBeUndefined()
  })
})

it('after a conflict it says who changed what and waits for a new decision', async () => {
  const api = fakeApi({ writes: [{ status: 409, data: conflict() }, { data: { data: lateOrder({ version: 6 }) } }] })
  const { wrapper } = await open(12, { form: 'delay', days: 1 })
  await wrapper.find('textarea').setValue('Waiting for a tool')
  await wrapper.find('form').trigger('submit')
  await flushPromises()

  expect(wrapper.text()).toContain('Tom Reed reported a delay for Cutting')
  expect(wrapper.find('textarea').element.value).toBe('Waiting for a tool')
  expect(api.writes()).toHaveLength(1)

  await wrapper.find('form').trigger('submit')
  await flushPromises()
  expect(api.writes()[1]?.body).toMatchObject({ version: 5, days: 1 })
})

it('sends the version the person saw, even if a live update came later', async () => {
  const api = fakeApi({ writes: [{ status: 409, data: conflict() }] })
  const { wrapper, button } = await open(12)
  await wrapper.setProps({ order: lateOrder() })
  await button('Finish')?.trigger('click')
  await flushPromises()
  expect(api.writes()[0]?.body).toEqual({ version: 4 })
})
