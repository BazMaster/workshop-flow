import { vi } from 'vitest'
import type { Order, Session } from '~/types/api'
import { session as makeSession } from '../fixtures'

export interface Call {
  method: string
  path: string
  body?: Record<string, unknown>
}

type Answer = { status?: number, data: unknown } | 'offline'

/**
 * Replaces `$fetch`, so no test calls a server. Answers are given in the order of the writes;
 * reads are answered by path.
 */
export function fakeApi(options: { writes?: Answer[], reads?: Record<string, unknown> } = {}) {
  const calls: Call[] = []
  const writes = [...options.writes ?? []]

  vi.stubGlobal('$fetch', async (path: string, request: { method: string, body?: Record<string, unknown> }) => {
    calls.push({ method: request.method, path, body: request.body })
    const answer: Answer = request.method === 'GET'
      ? { data: options.reads?.[path] ?? { data: [] } }
      : writes.shift() ?? { status: 500, data: {} }
    if (answer === 'offline') throw new TypeError('fetch failed')
    if ((answer.status ?? 200) >= 400) throw Object.assign(new Error('http'), { status: answer.status, data: answer.data })
    return answer.data
  })

  return { calls, writes: () => calls.filter(call => call.method !== 'GET') }
}

/** Signs a person in and puts orders into the shared state, without any request. */
export function givenState(orders: Order[], session: Session = makeSession()) {
  useSession().session.value = session
  const store = useOrders()
  store.forgetOrders()
  for (const order of orders) store.accept(order)
  store.lists.value = { active: { loading: false, loaded: true, error: null } }
  store.movedStages.value = []
}
