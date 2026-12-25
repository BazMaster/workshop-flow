import { describe, expect, it } from 'vitest'
import type { Material, Stage } from '~/types/api'
import { arrivedToday, comingText, consequenceText, deliveriesOf, deliveryGroups, hereText, quickDays, stateText, supplierList, waitText } from '~/utils/materials'
import { describeChange } from '~/utils/history'
import { material, orderWith, stage, TODAY } from '../fixtures'

const late = material({ id: 1, name: 'Hinges', expectedOn: '2026-03-02', state: 'late' })
const monday = material({ id: 2, name: 'Handles', expectedOn: '2026-03-09', state: 'expected' })
const undated = material({ id: 3, name: 'Glue' })
const here = material({ id: 4, name: 'Oil', expectedOn: '2026-03-03', arrivedOn: TODAY, arrivedBy: 'Tom Reed', state: 'arrived' })

const withItems = (items: Material[], overrides: Partial<Stage> = {}) =>
  stage({ id: 9, name: 'Assembly', materials: { items, can: { change: true, setDate: true, arrive: true } }, ...overrides })

describe('the line of a stage', () => {
  it('counts what is here and names what is not', () => {
    const assembly = withItems([here, undated, monday])
    expect(hereText(assembly)).toBe('1 of 3 here')
    expect(comingText(assembly, TODAY)).toBe('Handles expected Mon 9 Mar. No date for Glue')
    expect(comingText(withItems([here]), TODAY)).toBeNull()
  })

  it.each([
    ['the day of the delivery', withItems([monday], { start: '2026-03-09' }), 'Waits for Handles until Mon 9 Mar'],
    ['a late delivery', withItems([late], { start: TODAY }), 'Waits for Hinges, late since Mon 2 Mar'],
    ['the first open day after a closed one', withItems([{ ...monday, expectedOn: '2026-03-07' }], { start: '2026-03-09' }), 'Waits for Handles until Sat 7 Mar'],
    ['no date', withItems([undated]), 'No date for Glue'],
    ['the plan is later than the delivery', withItems([monday], { start: '2026-03-20' }), null],
    ['work has started', withItems([late, undated], { status: 'in_progress' }), null],
    ['no materials', withItems([]), null],
    ['the module is off', stage({ id: 9, name: 'x' }), null],
  ])('the reason next to the dates: %s', (_, item, expected) => {
    expect(waitText(item, TODAY, [])).toBe(expected)
  })

  it('every state has words, not only a colour', () => {
    expect([late, monday, undated, here].map(item => stateText(item, TODAY))).toEqual([
      'Late, expected Mon 2 Mar', 'Expected Mon 9 Mar', 'No date yet', 'Arrived Wed 4 Mar, Tom Reed',
    ])
    expect(stateText({ ...monday, expectedOn: TODAY }, TODAY)).toBe('Expected today')
  })
})

describe('deliveries of all orders', () => {
  const first = orderWith(14, [undated, monday, material({ id: 5, name: 'Screws', expectedOn: TODAY, state: 'expected' })])
  const second = orderWith(15, [late, here, material({ id: 6, name: ' handles', quantity: '1.5', expectedOn: '2026-03-06', state: 'expected' })], { id: 2, number: 'WF-1002' })

  it('are grouped by urgency, and the same names stand together', () => {
    const more = orderWith(15, [
      material({ id: 7, name: 'Bolts', expectedOn: '2026-03-12', state: 'expected' }),
      material({ id: 8, name: 'handles', expectedOn: '2026-03-20', state: 'expected' }),
    ], { id: 3 })
    const groups = deliveryGroups(deliveriesOf([first, second, more]), TODAY)
    expect(groups.map(group => [group.title, group.rows.map(row => row.material.id)])).toEqual([
      ['Late', [1]], ['Without a date', [3]], ['Today', [5]], ['This week', [6]], ['Later', [2, 8, 7]],
    ])
  })

  it('leave out done stages, other orders and what is here', () => {
    expect(deliveriesOf([orderWith(11, [late]), orderWith(14, [late], { state: 'cancelled' }), orderWith(14, [here])])).toEqual([])
    expect(arrivedToday([second, orderWith(14, [{ ...here, arrivedOn: '2026-03-03' }])], TODAY).map(row => row.material.id)).toEqual([4])
  })

  it('a letter to a supplier has sums, and no orders or customers', () => {
    const rows = deliveriesOf([
      orderWith(14, [material({ quantity: '0.1' }), material({ quantity: '4', unit: 'boxes' }), material({ name: 'Glue', quantity: null, unit: null })]),
      orderWith(15, [material({ name: 'hinges', quantity: '0.2' }), material({ name: 'Glue', quantity: null, unit: null }), material({ name: 'Glue', quantity: '2', unit: null })], { id: 2 }),
    ])
    expect(supplierList(rows)).toBe('Hinges: 0.3 pcs\nHinges: 4 boxes\nGlue\nGlue: 2')
  })
})

it('"Monday" is always the next one', () => {
  expect(quickDays('2026-03-04').map(({ day }) => day)).toEqual(['2026-03-05', '2026-03-09', '2026-03-11', null])
  expect(quickDays('2026-03-09')[1]?.day).toBe('2026-03-16')
  expect(quickDays('2026-03-08')[1]?.day).toBe('2026-03-09')
})

it('the consequence says what happens to the finish', () => {
  const item = { orderId: 1, number: 'WF-1001', dueDate: '2026-03-11', finishBefore: '2026-03-11', finishAfter: '2026-03-13', lateDays: 2, confirmed: true }
  expect(consequenceText(item)).toBe('WF-1001: finish 11 Mar → 13 Mar, 2 days late')
  expect(consequenceText({ ...item, finishAfter: '2026-03-11', lateDays: 0, confirmed: false })).toBe('WF-1001: finish stays 11 Mar, on time, not confirmed')
})

it('the history names the material', () => {
  const change = { stage: 'Assembly', from: null, to: null, hidden: false }
  expect(describeChange({ ...change, field: 'material', to: 'Hinges, 24 pcs' })).toBe('Assembly: Hinges, 24 pcs')
  expect(describeChange({ ...change, field: 'material', from: 'Hinges', to: 'Hinges, 24 pcs' })).toBe('Assembly: Hinges → Hinges, 24 pcs')
  expect(describeChange({ ...change, field: 'expectedOn', item: 'Hinges', to: '2026-03-09' })).toBe('Assembly, Hinges: no date → Mon 9 Mar')
  expect(describeChange({ ...change, field: 'arrivedOn', item: 'Hinges', to: '2026-03-09' })).toBe('Assembly, Hinges')
  expect(describeChange({ ...change, field: 'startedWithout', to: 'Hinges, Glue' })).toBe('Not there yet: Hinges, Glue')
})
