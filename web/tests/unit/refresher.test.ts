import { expect, it, vi } from 'vitest'
import { createRefresher } from '~/utils/refresher'

/** A server whose answers wait until the test lets them go. */
function setup(startVersion: number, serverVersion: number) {
  let held = startVersion
  const server = { version: serverVersion }
  const waiting: (() => void)[] = []
  const load = vi.fn(() => new Promise<void>((resolve) => {
    const answer = server.version
    waiting.push(() => {
      held = Math.max(held, answer)
      resolve()
    })
  }))
  const answerNext = async () => {
    waiting.shift()?.()
    await new Promise(resolve => setTimeout(resolve))
  }
  return { orderChanged: createRefresher({ heldVersion: () => held, load }), load, server, answerNext, held: () => held }
}

it('ignores a message about a version that is already held', async () => {
  const { orderChanged, load } = setup(5, 5)
  await orderChanged({ id: 1, version: 5 })
  expect(load).not.toHaveBeenCalled()
})

it('makes one request for several messages', async () => {
  const { orderChanged, load, answerNext } = setup(1, 3)
  void orderChanged({ id: 1, version: 2 })
  void orderChanged({ id: 1, version: 3 })
  await answerNext()
  expect(load).toHaveBeenCalledTimes(1)
})

it('asks again when a change arrives during the request', async () => {
  const { orderChanged, load, server, answerNext, held } = setup(1, 2)
  void orderChanged({ id: 1, version: 2 })
  server.version = 3
  void orderChanged({ id: 1, version: 3 })
  await answerNext()
  await answerNext()
  expect(load).toHaveBeenCalledTimes(2)
  expect(held()).toBe(3)
})

it('stops when the promised version never arrives', async () => {
  const { orderChanged, load, answerNext } = setup(1, 1)
  const done = orderChanged({ id: 1, version: 2 })
  await answerNext()
  await done
  expect(load).toHaveBeenCalledTimes(1)
})
