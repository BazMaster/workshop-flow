import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import PlanForm from '~/components/PlanForm.vue'
import type { Order, Plan } from '~/types/api'
import { conflict, exampleOrder, historyEntry, lateOrder } from '../fixtures'
import { fakeApi, givenState } from './fakeApi'

let mounted: VueWrapper | undefined
afterEach(() => {
  mounted?.unmount()
  vi.unstubAllGlobals()
})

async function openForm(order: Order | null = exampleOrder()) {
  givenState(order ? [order] : [])
  const wrapper = await mountSuspended(PlanForm, { props: { order } })
  mounted = wrapper
  const title = () => wrapper.find<HTMLInputElement>('#plan-title')
  const button = (text: string) => wrapper.findAll('button').find(item => item.text().startsWith(text))
  const submit = async () => {
    await wrapper.find('form').trigger('submit')
    await flushPromises()
  }
  return { wrapper, title, button, submit }
}

/** What another manager saved in the meantime. */
const latest = lateOrder({ title: 'Oak counter, two signs' })

it('keeps the text after a conflict and saves it only after a decision', async () => {
  const api = fakeApi({ writes: [
    { status: 409, data: conflict(latest) },
    { data: { data: lateOrder({ version: 6, title: 'My better title' }) } },
  ] })
  const { wrapper, title, button, submit } = await openForm()
  await title().setValue('My better title')
  await submit()

  expect(wrapper.text()).toContain('Tom Reed reported a delay for Cutting')
  expect(title().element.value).toBe('My better title')
  expect(button('Save the plan')?.attributes()).toHaveProperty('disabled')

  await button('Keep my text')?.trigger('click')
  const row = wrapper.find('tbody tr').text()
  expect(row).toContain('My better title')
  expect(row).toContain('Oak counter, two signs')

  await submit()
  expect(api.writes().map(call => [call.body?.version, call.body?.title])).toEqual([
    [4, 'My better title'],
    [5, 'My better title'],
  ])
  expect(wrapper.emitted('saved')).toHaveLength(1)
})

it('can load the latest instead', async () => {
  const api = fakeApi({ writes: [{ status: 409, data: conflict(latest) }, { data: { data: latest } }] })
  const { title, button, submit } = await openForm()
  await title().setValue('My better title')
  await submit()
  await button('Load the latest')?.trigger('click')
  expect(title().element.value).toBe('Oak counter, two signs')
  await submit()
  expect(api.writes()[1]?.body).toMatchObject({ version: 5, title: 'Oak counter, two signs' })
})

it('a live update does not touch the open form or its version', async () => {
  const api = fakeApi({
    writes: [{ status: 409, data: conflict(latest) }],
    reads: { '/api/orders/1/history': { data: [historyEntry(), historyEntry({ id: 1, orderVersion: 4, action: 'order.restored' })] } },
  })
  const { wrapper, title, button, submit } = await openForm()
  await title().setValue('My better title')
  await wrapper.setProps({ order: latest })
  expect(title().element.value).toBe('My better title')
  expect(wrapper.text()).toContain('Someone has just changed this order')

  await submit()
  expect(api.writes()[0]?.body).toMatchObject({ version: 4 })
  await button('Load the latest')?.trigger('click')

  // The notice alone offers the same choice, with only the changes since the form was opened.
  await wrapper.setProps({ order: { ...latest, version: 6 } })
  await button('Show what changed')?.trigger('click')
  await flushPromises()
  expect(wrapper.text()).not.toContain('restored the order')
})

it('locks finished work and keeps the duration of started work open', async () => {
  const { wrapper } = await openForm()
  const [drawing, cutting, , painting] = wrapper.findAll('fieldset')
  const disabled = (row: typeof drawing) => row?.findAll('input.input, select').map(input => 'disabled' in input.attributes())
  expect(disabled(drawing)).toEqual([true, true, true, true])
  expect(disabled(cutting)).toEqual([true, true, false, true])
  expect(disabled(painting)).toEqual([false, false, false, false])
})

it('shows a server error in the row of its stage and keeps the input', async () => {
  fakeApi({ writes: [{ status: 422, data: {
    message: 'Wrong',
    errors: { 'stages.3.name': ['The name is too long.'], 'stages': ['Painting and Assembly depend on each other.'] },
  } }] })
  const { wrapper, title, submit } = await openForm()
  await title().setValue('My better title')
  await submit()
  expect(wrapper.findAll('fieldset')[3]?.text()).toContain('The name is too long.')
  expect(wrapper.find('.message.error').text()).toContain('depend on each other')
  expect(title().element.value).toBe('My better title')
})

it('creates an order with a chain of new stages', async () => {
  const api = fakeApi({ writes: [{ status: 201, data: { data: exampleOrder() } }] })
  const { wrapper, title, button, submit } = await openForm(null)
  await title().setValue('Coat rack')
  await wrapper.find('#plan-customer').setValue('Hotel Marlow')
  await wrapper.find('#plan-due').setValue('2026-04-01')
  await button('Add a stage')?.trigger('click')
  await submit()
  const sent = api.writes()[0]
  expect([sent?.method, sent?.path]).toEqual(['POST', '/api/orders'])
  expect((sent?.body as unknown as Plan).stages.map(stage => [stage.key, stage.dependsOn])).toEqual([
    ['new-1', []],
    ['new-2', ['new-1']],
  ])
})
