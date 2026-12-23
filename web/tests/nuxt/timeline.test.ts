import { mountSuspended } from '@nuxt/test-utils/runtime'
import type { VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import OrderTimeline from '~/components/OrderTimeline.vue'
import type { Order } from '~/types/api'
import { DAY_WIDTH } from '~/utils/timeline'
import { exampleOrder, stage, TODAY } from '../fixtures'
import { givenState } from './fakeApi'

let mounted: VueWrapper | undefined
afterEach(() => mounted?.unmount())

const second = exampleOrder({ id: 2, number: 'WF-1002', stages: [
  stage({ id: 21, name: 'Drawing', team: 'design' }),
  stage({ id: 22, name: 'Welding', start: '2026-03-10', finish: '2026-03-11' }),
] })

async function board(orders: Order[] = [exampleOrder(), second]) {
  givenState(orders)
  const wrapper = await mountSuspended(OrderTimeline, {
    props: { orders, today: TODAY, holidays: [], movedIds: [], showOrders: true },
    attachTo: document.body,
  })
  mounted = wrapper
  const bar = (id: number) => wrapper.find<HTMLButtonElement>(`[data-stage="${id}"]`)
  return { wrapper, bar }
}

/** happy-dom has no pointer capture. */
function drag(element: Element, from: Element, distance: number) {
  Object.assign(element, { setPointerCapture: () => {} })
  const event = (type: string, clientX: number) =>
    new PointerEvent(type, { clientX, button: 0, pointerType: 'mouse', bubbles: true })
  from.dispatchEvent(event('pointerdown', 100))
  element.dispatchEvent(event('pointermove', 100 + distance))
  element.dispatchEvent(event('pointerup', 100 + distance))
  element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
}

describe('dragging', () => {
  it('the right edge of started work opens the dialog once with the number of working days', async () => {
    const { wrapper, bar } = await board()
    // Thursday 5 March + 4 calendar days = Monday 9 March, which is 2 working days.
    drag(bar(12).element, bar(12).find('.edge').element, 4 * DAY_WIDTH)
    expect(wrapper.emitted('open')).toEqual([[1, 12, { form: 'delay', days: 2 }]])
  })

  it('a stage to do is put on hold until the next working day', async () => {
    const { wrapper, bar } = await board()
    // Friday 6 March + 1 = Saturday, so Monday.
    drag(bar(14).element, bar(14).element, DAY_WIDTH)
    expect(wrapper.emitted('open')).toEqual([[1, 14, { form: 'hold', until: '2026-03-09' }]])
  })

  it('does nothing for a stage the person may not change', async () => {
    const { wrapper, bar } = await board()
    drag(bar(21).element, bar(21).element, 3 * DAY_WIDTH)
    expect(wrapper.emitted('open')?.every(([, , proposal]) => proposal === null) ?? true).toBe(true)
    expect(bar(12).find('.edge').exists()).toBe(true)
    expect(bar(11).find('.edge').exists()).toBe(false)
  })
})

describe('keyboard', () => {
  it('has one stop for the Tab key and moves the focus with arrows', async () => {
    const { wrapper, bar } = await board()
    expect(wrapper.findAll('[data-stage][tabindex="0"]')).toHaveLength(1)
    bar(12).element.focus()
    await bar(12).trigger('keydown', { key: 'ArrowRight' })
    expect(document.activeElement).toBe(bar(13).element)
    await bar(13).trigger('keydown', { key: 'ArrowDown' })
    expect(document.activeElement).toBe(bar(21).element)
    expect(bar(21).attributes('tabindex')).toBe('0')
    expect(wrapper.findAll('[data-stage][tabindex="0"]')).toHaveLength(1)
  })

  it('Shift with an arrow asks for one working day more', async () => {
    const { wrapper, bar } = await board()
    await bar(12).trigger('keydown', { key: 'ArrowRight', shiftKey: true })
    await bar(14).trigger('keydown', { key: 'ArrowRight', shiftKey: true })
    expect(wrapper.emitted('open')).toEqual([
      [1, 12, { form: 'delay', days: 1 }],
      [1, 14, { form: 'hold', until: '2026-03-09' }],
    ])
  })
})

it('a bar tells a screen reader everything it shows', async () => {
  const order = exampleOrder()
  order.stages = order.stages.map(item => item.id === 12 ? { ...item, movedDays: 2 } : item)
  const { bar } = await board([order])
  expect(bar(12).attributes('aria-label')).toBe(
    'WF-1001 Oak counter with sign, Cutting, team Shop, in progress, Wed 4 Mar – Thu 5 Mar, 2 days later than planned')
})
