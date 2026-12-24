import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import JobCard from '~/components/JobCard.vue'
import { conflict, exampleOrder, lateOrder, session as makeSession } from '../fixtures'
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

it('a slow answer from before a closed day does not bring the old dates back', async () => {
  givenState([exampleOrder()])
  const answers: ((response: Response) => void)[] = []
  vi.stubGlobal('fetch', () => new Promise<Response>(resolve => answers.push(resolve)))
  const { loadOrder, orders } = useOrders()
  const { loadSession, session } = useSession()
  const finish = (day: string) => exampleOrder({ forecast: { finish: day, lateDays: 0 } })
  const holidays = (days: string[]) => ({ ...makeSession(), workshop: { ...makeSession().workshop, holidays: days } })

  const loading = [loadOrder(1), loadOrder(1), loadSession(), loadSession()]
  await vi.waitFor(() => expect(answers).toHaveLength(4))
  answers[1]!(Response.json({ data: finish('2026-03-11') }))
  answers[3]!(Response.json(holidays(['2026-03-09'])))
  await Promise.all([loading[1], loading[3]])
  answers[0]!(Response.json({ data: finish('2026-03-10') }))
  answers[2]!(Response.json(holidays([])))
  await Promise.all(loading)

  expect(orders.value[1]?.forecast?.finish).toBe('2026-03-11')
  expect(session.value?.workshop.holidays).toEqual(['2026-03-09'])
})

it('an older answer is used when there is nothing better, but not after signing out', async () => {
  givenState([])
  const answers: ((response: Response) => void)[] = []
  vi.stubGlobal('fetch', () => new Promise<Response>(resolve => answers.push(resolve)))
  const { loadOrder, orders } = useOrders()

  const first = loadOrder(1)
  void loadOrder(1)
  await vi.waitFor(() => expect(answers).toHaveLength(2))
  answers[0]!(Response.json({ data: exampleOrder() }))
  await first
  expect(orders.value[1]?.version).toBe(4)

  const last = loadOrder(1)
  await vi.waitFor(() => expect(answers).toHaveLength(3))
  useSession().forgetPerson()
  answers[2]!(Response.json({ data: exampleOrder() }))
  await last
  expect(orders.value).toEqual({})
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
