import { expect, test } from '@playwright/test'
import { callApi, createOrder, enterAs, readOrder, stageOf, uniqueTitle } from './helpers.js'

test('a forgotten "Start" is corrected by the manager, and the worker sees it in the history', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  const order = await createOrder(manager, uniqueTitle('Forgotten counter'))
  const worker = await enterAs(browser, 'worker')
  await worker.goto(`/orders/${order.id}`)
  await worker.getByRole('button', { name: 'Cutting', exact: true }).click()
  await worker.getByRole('dialog').getByRole('button', { name: 'Start', exact: true }).click()
  await expect(worker.getByRole('dialog')).toBeHidden()

  // The team that forgot cannot change the date itself.
  await worker.getByRole('button', { name: 'Cutting', exact: true }).click()
  await expect(worker.getByRole('dialog').getByRole('button', { name: 'Report a delay' })).toBeVisible()
  await expect(worker.getByRole('button', { name: 'Correct the dates' })).toHaveCount(0)
  await worker.keyboard.press('Escape')

  await manager.goto(`/orders/${order.id}`)
  await manager.getByRole('button', { name: 'Cutting', exact: true }).click()
  await manager.getByRole('button', { name: 'Correct the dates' }).click()
  const lastWeek = new Date(Date.now() - 7 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
  await manager.getByLabel('Really started on').fill(lastWeek)
  await manager.getByLabel('Why was the date wrong?').fill('The phone was in the office')
  await manager.getByRole('button', { name: 'Save the dates' }).click()
  await expect(manager.getByRole('dialog')).toBeHidden()

  expect(stageOf(await readOrder(manager, order.id), 'Cutting').start).toBe(lastWeek)
  const history = worker.getByRole('region', { name: 'History' })
  await expect(history).toContainText('Nora Alder corrected the dates of Cutting')
  await expect(history).toContainText('The phone was in the office')
})

test('a day closed by the manager moves the dates in another window', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  const order = await createOrder(manager, uniqueTitle('Holiday counter'))
  const designer = await enterAs(browser, 'designer')
  await designer.goto(`/orders/${order.id}`)
  const assembly = designer.getByRole('listitem').filter({ has: designer.getByRole('button', { name: 'Assembly', exact: true }) })
  await expect(assembly).toContainText('Waiting')
  const before = await assembly.innerText()

  const day = stageOf(order, 'Assembly').start
  try {
    await manager.getByRole('link', { name: 'Closed days' }).click()
    await manager.getByLabel('First day').fill(day)
    await manager.getByLabel('Name, if you like').fill('Power cut')
    await manager.getByRole('button', { name: 'Close these days' }).click()
    await expect(manager.getByRole('region', { name: 'Coming' })).toContainText('Power cut')

    await expect(assembly).toContainText('1 day later than planned')
    expect((await readOrder(manager, order.id)).forecast.finish > order.forecast.finish).toBe(true)
  }
  finally {
    // The calendar is shared by all scenarios.
    await callApi(manager, 'DELETE', `/api/closed-days/${day}`)
  }
  await expect(assembly).toHaveText(before, { useInnerText: true })
})

test('the board keeps its tab and filters after Back and after a reload', async ({ browser }) => {
  const page = await enterAs(browser, 'manager')
  const order = await createOrder(page, uniqueTitle('Filtered counter'))
  await callApi(page, 'POST', `/api/orders/${order.id}/cancel`, { version: 1, reason: 'x' })

  await page.getByRole('button', { name: 'Cancelled' }).click()
  await page.getByLabel('Search orders').pressSequentially(order.title)
  await expect(page).toHaveURL(/state=cancelled&search=/)
  await page.getByRole('link', { name: order.title }).click()
  await expect(page.getByRole('heading', { name: order.title })).toBeVisible()

  await page.goBack()
  for (const step of ['after Back', 'after a reload']) {
    await expect(page.getByRole('button', { name: 'Cancelled' }), step).toHaveAttribute('aria-pressed', 'true')
    await expect(page.getByLabel('Search orders'), step).toHaveValue(order.title)
    await expect(page.getByRole('link', { name: order.title }), step).toBeVisible()
    await page.reload()
  }
})
