import { describe, expect, it } from 'vitest'
import { fileProblem } from '~/utils/files'
import { filterOrders, movedStageIds, teamWork, unlockedStages, withList, withNewer } from '~/utils/orders'
import { exampleOrder, lateOrder } from '../fixtures'

describe('answers that arrive out of order', () => {
  it('never replaces a newer version by an older one', () => {
    const held = withNewer({}, lateOrder())
    expect(withNewer(held, exampleOrder())[1]?.version).toBe(5)
  })

  it('takes the same version again, because the forecast depends on today', () => {
    const held = withNewer({}, exampleOrder())
    const tomorrow = exampleOrder({ forecast: { finish: '2026-03-11', lateDays: 0 } })
    expect(withNewer(held, tomorrow)[1]?.forecast?.finish).toBe('2026-03-11')
  })

  it('keeps a newer order when an old list answer arrives', () => {
    const atRequest = { 1: exampleOrder() }
    const held = { 1: lateOrder() }
    expect(withList(held, 'active', [exampleOrder()], atRequest)[1]?.version).toBe(5)
  })

  it('drops an order that left the list, but not one that appeared after the request', () => {
    const old = exampleOrder({ id: 1 })
    const fresh = exampleOrder({ id: 2 })
    const next = withList({ 1: old, 2: fresh }, 'active', [], { 1: old })
    expect(Object.keys(next)).toEqual(['2'])
  })
})

it('filters by state, lateness and words', () => {
  const orders = [exampleOrder(), lateOrder({ id: 2, customer: 'Harbour Books' })]
  const ids = (lateOnly: boolean, search: string) =>
    filterOrders(orders, { state: 'active', lateOnly, search }).map(order => order.id)
  expect(ids(false, '')).toEqual([1, 2])
  expect(ids(true, '')).toEqual([2])
  expect(ids(false, 'harbour')).toEqual([2])
  expect(filterOrders(orders, { state: 'completed', lateOnly: false, search: '' })).toEqual([])
})

it('knows which stages moved', () => {
  expect(movedStageIds(exampleOrder(), lateOrder())).toEqual([12, 14, 15])
})

it('knows what a finished stage unlocked', () => {
  const after = exampleOrder({ version: 5 })
  after.stages = after.stages.map(item => item.id === 14 ? { ...item, ready: true } : item)
  expect(unlockedStages(exampleOrder(), after).map(item => item.name)).toEqual(['Painting'])
})

it('sorts the work of a team into sections', () => {
  const work = teamWork([exampleOrder()], 'shop')
  expect(work.inProgress.map(job => job.stage.name)).toEqual(['Cutting', 'Sign lettering'])
  expect(work.ready).toEqual([])
  expect(work.next.map(job => job.stage.name)).toEqual(['Painting', 'Assembly'])
  expect(teamWork([exampleOrder()], 'design').inProgress).toEqual([])
})

it('checks a file before the upload', () => {
  const limits = { maxBytes: 1000, extensions: ['pdf', 'png'] }
  expect(fileProblem({ name: 'counter.PDF', size: 900 }, limits)).toBeNull()
  expect(fileProblem({ name: 'counter.exe', size: 900 }, limits)).toContain('not allowed')
  expect(fileProblem({ name: 'counter.pdf', size: 2048 }, limits)).toContain('limit')
})
