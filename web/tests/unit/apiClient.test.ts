import { describe, expect, it, vi } from 'vitest'
import { createApiClient, type SendOptions } from '~/utils/apiClient'
import { conflict } from '../fixtures'

function setup(answers: (unknown | { status: number, data?: unknown })[], cookies = 'other=1; XSRF-TOKEN=abc%3D') {
  const calls: { path: string, options: SendOptions }[] = []
  const onSignedOut = vi.fn()
  const client = createApiClient({
    cookies: () => cookies,
    onSignedOut,
    send: async (path, options) => {
      calls.push({ path, options })
      const answer = answers.shift()
      if (answer instanceof Error) throw answer
      return answer
    },
  })
  return { client, calls, onSignedOut }
}

const httpError = (status: number, data: unknown = {}) => Object.assign(new Error('http'), { status, data })

describe('request forgery token', () => {
  it('is decoded and sent with a write', async () => {
    const { client, calls } = setup([{ data: 1 }])
    await client.put('/api/orders/1', { version: 4 })
    expect(calls[0]?.options.headers).toEqual({ 'Accept': 'application/json', 'X-XSRF-TOKEN': 'abc=' })
  })

  it('is not sent with a read', async () => {
    const { client, calls } = setup([{}])
    await client.get('/api/orders')
    expect(calls[0]?.options.headers).not.toHaveProperty('X-XSRF-TOKEN')
  })
})

describe('an expired session (419)', () => {
  it('is refreshed and the request is sent again once', async () => {
    const { client, calls } = setup([httpError(419), {}, { data: 'saved' }])
    expect(await client.post('/api/stages/1/start', { version: 1 })).toEqual({ ok: true, data: { data: 'saved' } })
    expect(calls.map(({ path }) => path)).toEqual(['/api/stages/1/start', '/api/session', '/api/stages/1/start'])
  })

  it('is not retried forever', async () => {
    const { client, calls } = setup([httpError(419), {}, httpError(419), {}, {}])
    expect((await client.post('/api/x')).ok).toBe(false)
    expect(calls).toHaveLength(3)
  })
})

describe('problems become typed results', () => {
  it('409 carries the latest order and the changes, and is never retried', async () => {
    const { client, calls } = setup([httpError(409, conflict())])
    const result = await client.post('/api/stages/12/finish', { version: 4 })
    expect(result).toMatchObject({ kind: 'conflict', conflict: { order: { version: 5 }, changes: [{ reason: 'The blade broke' }] } })
    expect(calls).toHaveLength(1)
  })

  it('422 carries field errors', async () => {
    const { client } = setup([httpError(422, { message: 'Wrong', errors: { title: ['Required'] } })])
    expect(await client.post('/api/orders')).toMatchObject({ kind: 'invalid', errors: { title: ['Required'] } })
  })

  it('401 reports that the person is signed out', async () => {
    const { client, onSignedOut } = setup([httpError(401)])
    expect(await client.get('/api/orders')).toMatchObject({ kind: 'signed_out' })
    expect(onSignedOut).toHaveBeenCalledOnce()
  })

  it('no answer at all is a network problem', async () => {
    const { client } = setup([new TypeError('fetch failed')])
    expect(await client.get('/api/orders')).toMatchObject({ kind: 'network' })
  })
})
