import { expect, test } from '@playwright/test'
import { callApi, createOrder, enterAs, readOrder, stageOf, uniqueTitle } from './helpers.js'

test('a worker cannot do the work of a manager, even with a direct request', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  const order = await createOrder(manager, uniqueTitle('Protected counter'))
  const worker = await enterAs(browser, 'worker')

  // The interface does not offer it.
  await worker.goto(`/orders/${order.id}`)
  await expect(worker.getByRole('heading', { name: order.title })).toBeVisible()
  await manager.goto(`/orders/${order.id}`)
  const forManagers = (page: typeof manager) => [
    page.getByRole('link', { name: 'Change the plan' }),
    page.getByRole('button', { name: 'Cancel the order' }),
    page.getByText('Only for managers', { exact: true }),
  ]
  for (const item of forManagers(manager)) await expect(item).toBeVisible()
  for (const item of forManagers(worker)) await expect(item).toHaveCount(0)

  // The server refuses it.
  const plan = { version: 1, title: 'Mine', customer: 'x', startDate: '2026-01-01', dueDate: '2030-01-01', stages: [{ key: 'a', name: 'A', team: 'shop', durationDays: 1, dependsOn: [] }] }
  const forbidden: [string, string, unknown][] = [
    ['POST', '/api/orders', plan],
    ['PUT', `/api/orders/${order.id}`, plan],
    ['POST', `/api/orders/${order.id}/cancel`, { version: 1, reason: 'x' }],
    ['POST', `/api/stages/${stageOf(order, 'Cutting').id}/step-back`, { version: 1, reason: 'x' }],
    ['POST', '/api/broadcasting/auth', { socket_id: '1234.5678', channel_name: `presence-orders.${order.id}.plan` }],
  ]
  for (const [method, path, body] of forbidden) {
    expect((await callApi(worker, method, path, body)).status(), `${method} ${path}`).toBe(403)
  }

  const now = await readOrder(worker, order.id)
  expect(now).toMatchObject({ version: 1, title: order.title })
  expect(now).not.toHaveProperty('internalNote')
})

test('a request without the token of the page is refused', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  const order = await createOrder(manager, uniqueTitle('Forged counter'))

  const answer = await manager.request.post(`/api/orders/${order.id}/cancel`, {
    data: { version: 1, reason: 'x' },
    headers: { 'Accept': 'application/json', 'Sec-Fetch-Site': 'cross-site' },
  })

  expect(answer.status()).toBe(419)
  expect((await readOrder(manager, order.id)).version).toBe(1)
})
