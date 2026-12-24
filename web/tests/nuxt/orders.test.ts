import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import JobCard from '~/components/JobCard.vue'
import { conflict, exampleOrder, lateOrder } from '../fixtures'
import { fakeApi, givenState } from './fakeApi'

afterEach(() => vi.unstubAllGlobals())

it('a slow list answer does not replace a newer order', async () => {
  givenState([exampleOrder()])
  const { promise, resolve: answer } = Promise.withResolvers<Response>()
  vi.stubGlobal('fetch', () => promise)
  const { loadList, accept, orders, lists } = useOrders()

  const loading = loadList('active')
  accept(lateOrder())
  answer(Response.json({ data: [exampleOrder()] }))
  await loading
  expect(lists.value.active).toEqual({ loading: false, loaded: true, error: null })
  expect(orders.value[1]?.version).toBe(5)
})

it('marks the stages that a live update moved', () => {
  givenState([exampleOrder()])
  useOrders().accept(lateOrder())
  expect(useOrders().movedStages.value).toEqual([12, 14, 15])
})

it('an answer for the previous person is thrown away after signing out', async () => {
  givenState([])
  const { promise, resolve: answer } = Promise.withResolvers<Response>()
  vi.stubGlobal('fetch', () => promise)
  const { loadList, orders } = useOrders()
  const loading = loadList('active')
  useSession().forgetPerson()
  answer(Response.json({ data: [exampleOrder()] }))
  await loading
  expect(orders.value).toEqual({})
})

it('one tap on the team screen: a conflict is explained and never repeated on its own', async () => {
  const api = fakeApi({ writes: [{ status: 409, data: conflict() }] })
  const order = exampleOrder()
  givenState([order])
  const wrapper = await mountSuspended(JobCard, { props: { order, stage: order.stages[1]! } })
  await wrapper.findAll('button').find(button => button.text().startsWith('Finish'))?.trigger('click')
  await flushPromises()
  expect(wrapper.text()).toContain('Tom Reed reported a delay for Cutting')
  expect(wrapper.text()).toContain('tap again')
  expect(api.writes()).toEqual([{ method: 'POST', path: '/api/stages/12/finish', body: { version: 4 } }])
  expect(useOrders().orders.value[1]?.version).toBe(5)
})
