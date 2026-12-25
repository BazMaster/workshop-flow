import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import AppHeader from '~/components/AppHeader.vue'
import JobCard from '~/components/JobCard.vue'
import LateBadge from '~/components/LateBadge.vue'
import StageMaterials from '~/components/materials/StageMaterials.vue'
import Deliveries from '~/pages/deliveries.vue'
import type { Order, Stage } from '~/types/api'
import { conflict, exampleOrder, material, orderWith, session } from '../fixtures'
import { fakeApi, givenState } from './fakeApi'

let mounted: VueWrapper | undefined
afterEach(() => {
  mounted?.unmount()
  vi.unstubAllGlobals()
})

function tools(wrapper: VueWrapper) {
  mounted = wrapper
  const button = (text: string) => wrapper.findAll('button').find(item => item.text().startsWith(text))
  const press = async (text: string) => {
    await button(text)?.trigger('click')
    await flushPromises()
  }
  return { wrapper, button, press }
}

async function openStage(order: Order, id = 14) {
  givenState([order])
  const stage = order.stages.find(item => item.id === id) as Stage
  return tools(await mountSuspended(StageMaterials, { props: { order, stage } }))
}

const DATE_PREVIEW = { data: { data: [{ orderId: 1, number: 'WF-1001', dueDate: '2026-03-11', finishBefore: '2026-03-10', finishAfter: '2026-03-12', lateDays: 1, confirmed: true }] } }

describe('the list of a stage', () => {
  it('is not there for a person who can only read, when it is empty', async () => {
    const { wrapper } = await openStage(orderWith(14, [], {}, { change: false }))
    expect(wrapper.text()).toBe('')
    expect((await openStage(exampleOrder())).wrapper.text()).toBe('')
  })

  it('Enter takes a line, a pasted list becomes lines, and all are saved together', async () => {
    const api = fakeApi({ writes: [{ status: 201, data: { data: orderWith(14, [material()], { version: 5 }) } }], reads: { '/api/material-names': { data: ['Hinges'] } } })
    const { wrapper, press, button } = await openStage(orderWith(14, []))
    await press('Materials')
    expect(wrapper.find('datalist option').attributes('value')).toBe('Hinges')

    const line = wrapper.find('input[placeholder="Hinges 24 pcs"]')
    await line.setValue('Hinges 24 pcs')
    await line.trigger('keydown', { key: 'Enter' })
    expect((line.element as HTMLInputElement).value).toBe('')
    await line.trigger('paste', { clipboardData: { getData: () => 'Oil 2,5 l\n\nPaint RAL 9005' } })
    expect(api.writes()).toEqual([])

    expect(wrapper.text()).toContain('Is “9005” the quantity, or a part of the name?')
    await wrapper.find('form').trigger('submit')
    expect(button('Save')?.attributes()).toHaveProperty('disabled')
    expect(api.writes()).toEqual([])
    await press('No, a part of the name')
    expect(button('Save')?.text()).toBe('Save 3 materials')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.writes()).toEqual([{ method: 'POST', path: '/api/stages/14/materials', body: { version: 4, items: [
      { name: 'Hinges', quantity: '24', unit: 'pcs' },
      { name: 'Oil', quantity: '2.5', unit: 'l' },
      { name: 'Paint RAL 9005', quantity: null, unit: null },
    ] } }])
  })

  it('an unclear line in the field is shown before it can be saved', async () => {
    const api = fakeApi()
    const { wrapper, press } = await openStage(orderWith(14, []))
    await press('Materials')
    await wrapper.find('input[placeholder="Hinges 24 pcs"]').setValue('Bolt M8x40 100')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Is “100” the quantity')
    expect(api.writes()).toEqual([])
  })

  it('shows what a date does before it is saved', async () => {
    const saved = orderWith(14, [material({ expectedOn: '2026-03-09', state: 'expected' })], { version: 5, forecast: { finish: '2026-03-12', lateDays: 1 } })
    const api = fakeApi({ writes: [DATE_PREVIEW, { data: { data: [saved] } }] })
    const { wrapper, press } = await openStage(orderWith(14, [material()]))
    await press('Set the date')
    await press('Monday')
    expect(wrapper.text()).toContain('WF-1001: finish 10 Mar → 12 Mar, 1 day late')

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(api.writes().map(call => [call.path, call.body])).toEqual([
      ['/api/materials/expected/preview', { materials: [71], expectedOn: '2026-03-09' }],
      ['/api/materials/expected', { orders: [{ id: 1, version: 4, materials: [71] }], expectedOn: '2026-03-09' }],
    ])
    expect(useNotice().notice.value?.text).toBe('Hinges: expected Mon 9 Mar. WF-1001: finish 10 Mar → 12 Mar.')
  })

  it('an empty date is not the answer "not known"', async () => {
    const api = fakeApi({ writes: [DATE_PREVIEW] })
    const { wrapper, press } = await openStage(orderWith(14, [material({ expectedOn: '2026-03-09', state: 'expected' })]))
    await press('Change the date')
    await wrapper.find('input[type=date]').setValue('')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Choose a day, or “Not known”.')
    expect(api.writes().map(call => call.path)).toEqual(['/api/materials/expected/preview'])
  })

  it('a second tap while the first one runs sends nothing, and a conflict is explained', async () => {
    const api = fakeApi({ writes: [{ status: 409, data: conflict() }] })
    const { wrapper, button } = await openStage(orderWith(14, [material()]))
    void button('Arrived')?.trigger('click')
    void button('Arrived')?.trigger('click')
    await flushPromises()
    expect(api.writes()).toHaveLength(1)
    expect(wrapper.find('[role=alert]').text()).toContain('Your action was not saved')
  })
})

describe('starting a stage', () => {
  async function card(order: Order) {
    givenState([order], session('worker'))
    const stage = { ...order.stages.find(item => item.id === 14) as Stage, ready: true, can: { ...order.stages[3]!.can, start: true } }
    return tools(await mountSuspended(JobCard, { props: { order, stage } }))
  }
  const order = orderWith(14, [material(), material({ id: 72, name: 'Oil', state: 'arrived', arrivedOn: '2026-03-03' })], {}, { change: false, setDate: false })

  it('asks when something is not marked, and "everything is here" marks it first', async () => {
    const marked = orderWith(14, [], { version: 5 })
    const api = fakeApi({ writes: [{ data: { data: [marked] } }, { data: { data: { ...marked, version: 6 } } }] })
    const { wrapper, press } = await card(order)
    await press('Start')
    expect(api.writes()).toEqual([])
    expect(wrapper.text()).toContain('Not marked as arrived')

    await press('Everything is here, start')
    expect(api.writes().map(call => [call.path, call.body])).toEqual([
      ['/api/materials/arrived', { orders: [{ id: 1, version: 4, materials: [71] }], arrived: true }],
      ['/api/stages/14/start', { version: 5 }],
    ])
  })

  it('may go on without them', async () => {
    const api = fakeApi({ writes: [{ data: { data: exampleOrder({ version: 5 }) } }] })
    const { press } = await card(order)
    await press('Start')
    await press('Start without this')
    expect(api.writes()).toMatchObject([{ path: '/api/stages/14/start', body: { version: 4 } }])
  })

  it('does not ask when there are no materials', async () => {
    const api = fakeApi({ writes: [{ data: { data: exampleOrder({ version: 5 }) } }] })
    const { press } = await card(exampleOrder())
    await press('Start')
    expect(api.writes()).toHaveLength(1)
  })
})

describe('the page of deliveries', () => {
  const first = orderWith(14, [material({ id: 71 })])
  const second = orderWith(15, [material({ id: 81, name: 'hinges', quantity: '6' })], { id: 2, number: 'WF-1002', title: 'Second' })

  async function page(orders: Order[], options: Parameters<typeof fakeApi>[0] = {}, role: 'manager' | 'worker' = 'manager') {
    const api = fakeApi({ reads: { '/api/orders?state=active': { data: orders } }, ...options })
    givenState(orders, session(role))
    const wrapper = await mountSuspended(Deliveries)
    await flushPromises()
    return { api, ...tools(wrapper) }
  }

  it('marks a delivery for several orders in one request', async () => {
    const { api, wrapper, press } = await page([first, second], { writes: [{ data: { data: [orderWith(14, [], { version: 5 }), orderWith(15, [], { id: 2, version: 5 })] } }] })
    await press('Select all')
    expect(wrapper.text()).toContain('2 selected')
    await press('Arrived')
    expect(api.writes()).toMatchObject([{ path: '/api/materials/arrived', body: { arrived: true, orders: [
      { id: 1, version: 4, materials: [71] }, { id: 2, version: 4, materials: [81] },
    ] } }])
    expect(wrapper.text()).toContain('Nothing is on its way')
  })

  it('names the order that has changed and keeps the selection', async () => {
    const { wrapper, press } = await page([first, second], { writes: [{ status: 409, data: conflict({ ...second, version: 9 }) }] })
    await press('Select all')
    await press('Arrived')
    expect(wrapper.find('[role=alert]').text()).toContain('This is about WF-1002. Nothing in your selection was marked.')
    expect(wrapper.text()).toContain('2 selected')
  })

  it('a worker cannot mark a material of another team', async () => {
    const foreign = orderWith(14, [material()], {}, { change: false, setDate: false, arrive: false })
    const { wrapper, button, press } = await page([foreign], {}, 'worker')
    await wrapper.find('input[type=checkbox]').setValue(true)
    expect(button('Arrived')?.attributes()).toHaveProperty('disabled')
    expect(button('Set the date')).toBeUndefined()
    await press('Cancel')
    expect(wrapper.find('.bar').exists()).toBe(false)
  })

  it('shows the text when the browser does not allow to copy', async () => {
    vi.stubGlobal('navigator', { clipboard: undefined })
    const { wrapper, press } = await page([first, second])
    await press('Select all')
    await press('Copy the list')
    expect((wrapper.find('textarea').element as HTMLTextAreaElement).value).toBe('Hinges: 30 pcs')
  })
})

it('the module leaves no trace in the menu when it is off', async () => {
  givenState([])
  expect((await mountSuspended(AppHeader)).text()).toContain('Deliveries')
  givenState([], { ...session(), modules: { materials: false } })
  expect((await mountSuspended(AppHeader)).text()).not.toContain('Deliveries')
})

it('a forecast without all dates is not confirmed', async () => {
  const badge = async (order: Order) => (await mountSuspended(LateBadge, { props: { order } })).text()
  expect(await badge(exampleOrder())).not.toContain('Not confirmed')
  expect(await badge(exampleOrder({ forecastConfirmed: false }))).toContain('Not confirmed')
})
