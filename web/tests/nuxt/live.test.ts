import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { exampleOrder, lateOrder, session } from '../fixtures'
import { fakeApi, givenState } from './fakeApi'

/** Stands in for the WebSocket library: the test decides when the server answers. */
const server = vi.hoisted(() => ({
  connection: (_status: string) => {},
  confirmed: () => {},
  refused: () => {},
  message: (_data: { id: number, version: number }) => {},
  calendarChanged: () => {},
  subscribe: () => {},
}))

vi.mock('laravel-echo', () => ({
  default: class {
    connector = {
      onConnectionChange: (callback: typeof server.connection) => {
        server.connection = callback
      },
    }

    private() {
      return {
        listen: (event: string, callback: () => void) => {
          if (event === '.calendar.changed') server.calendarChanged = callback
          else server.message = callback
        },
        subscribed: (callback: () => void) => {
          server.confirmed = callback
        },
        error: (callback: () => void) => {
          server.refused = callback
        },
        subscribe: () => server.subscribe(),
      }
    }

    disconnect() {}
  },
}))

beforeEach(() => {
  vi.useFakeTimers()
  server.subscribe = vi.fn()
  givenState([exampleOrder()])
})
afterEach(() => {
  useLive().stop()
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

const listRequests = (api: ReturnType<typeof fakeApi>) =>
  api.calls.filter(call => call.path === '/api/orders?state=active').length

it('is live only after the channel is confirmed, and then asks for the data again', async () => {
  const api = fakeApi({ reads: { '/api/orders?state=active': { data: [lateOrder()] } } })
  const { start, state } = useLive()
  start('key')

  server.connection('connected')
  expect(state.value).toBe('connecting')
  expect(listRequests(api)).toBe(0)

  server.confirmed()
  expect(state.value).toBe('live')
  // This change was made after the first request and before the channel was ready.
  await vi.waitFor(() => expect(useOrders().orders.value[1]?.version).toBe(5))
})

it('asks again for a list that was still loading', async () => {
  const api = fakeApi()
  useOrders().lists.value = { active: { loading: true, loaded: false, error: null } }
  useLive().start('key')
  server.confirmed()
  await vi.waitFor(() => expect(listRequests(api)).toBe(1))
})

it('takes the new closed days and the new dates when somebody closes a day', async () => {
  const closed = session()
  closed.workshop.holidays = ['2026-03-09']
  fakeApi({ reads: { '/api/session': closed, '/api/orders?state=active': { data: [{ ...exampleOrder(), forecast: { finish: '2026-03-11', lateDays: 0 } }] } } })
  useLive().start('key')
  server.calendarChanged()
  // The version of the order is the same: only the calendar changed.
  await vi.waitFor(() => expect(useOrders().orders.value[1]?.forecast?.finish).toBe('2026-03-11'))
  expect(useWorkshop().holidays.value).toEqual(['2026-03-09'])
})

it('says that data may be old until the channel is confirmed after a lost connection', async () => {
  const api = fakeApi()
  const { start, state } = useLive()
  start('key')
  server.confirmed()

  server.connection('reconnecting')
  server.connection('connected')
  expect(state.value).toBe('reconnecting')
  await vi.waitFor(() => expect(listRequests(api)).toBe(1))

  server.confirmed()
  expect(state.value).toBe('live')
  await vi.waitFor(() => expect(listRequests(api)).toBe(2))
})

it('is not live when the channel is refused, and tries again', () => {
  fakeApi()
  const { start, stop, state } = useLive()
  start('key')
  server.connection('connected')
  server.refused()
  expect(state.value).toBe('reconnecting')

  vi.advanceTimersByTime(10_000)
  expect(server.subscribe).toHaveBeenCalledTimes(1)

  server.refused()
  stop()
  vi.advanceTimersByTime(60_000)
  expect(server.subscribe).toHaveBeenCalledTimes(1)
  expect(state.value).toBe('off')
})
