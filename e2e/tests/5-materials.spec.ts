import { expect, test, type Page } from '@playwright/test'
import { callApi, createOrder, enterAs, readOrder, stageOf, uniqueTitle, type Order } from './helpers.js'

/** The project may run with WORKSHOP_MATERIALS=false. Then only the last scenario has something to check. */
const isOn = async (page: Page) => (await (await callApi(page, 'GET', '/api/session')).json()).modules.materials as boolean

const inDays = (days: number) => new Date(Date.now() + days * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)

/** Adds one material and returns its id. */
async function addMaterial(manager: Page, order: Order, stage: string, name: string): Promise<number> {
  const { version } = await readOrder(manager, order.id)
  const answer = await callApi(manager, 'POST', `/api/stages/${stageOf(order, stage).id}/materials`, { version, items: [{ name }] })
  expect(answer.status()).toBe(201)
  const stages: { materials: { items: { id: number, name: string }[] } }[] = (await answer.json()).data.stages
  return stages.flatMap(item => item.materials.items).find(item => item.name === name)!.id
}

test('a delivery date moves the stage and the finish in every window, "arrived" moves them back', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  test.skip(!await isOn(manager), 'The materials module is off.')
  const order = await createOrder(manager, uniqueTitle('Hinges counter'))

  const designer = await enterAs(browser, 'designer')
  const watched = (stage: string) => designer.getByRole('button', { name: `${order.title}, ${stage}` })
  await expect(watched('Assembly')).not.toHaveAccessibleName(/later than planned/)
  let reloads = 0
  designer.on('framenavigated', () => reloads++)

  // The manager types one line and pastes a list. The doubtful line is a question.
  await manager.goto(`/orders/${order.id}`)
  await manager.getByRole('button', { name: 'Materials for Painting' }).click()
  const line = manager.getByLabel('What does Painting need?')
  await expect(line).toBeFocused()
  await manager.keyboard.type('Hinges 24 pcs')
  await manager.keyboard.press('Enter')
  await line.evaluate((field) => {
    const clipboardData = new DataTransfer()
    clipboardData.setData('text/plain', 'Oak oil 2,5 l\n\nBolt M8x40 100')
    field.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }))
  })
  // Firefox does not give the text of an event that a page has made. There the lines are typed.
  if (await manager.getByLabel('Name 2').count() === 0) {
    for (const text of ['Oak oil 2,5 l', 'Bolt M8x40 100']) {
      await line.fill(text)
      await line.press('Enter')
    }
  }
  await expect(manager.getByRole('button', { name: 'Save 3 materials' })).toBeDisabled()
  await manager.getByRole('button', { name: 'Yes, the quantity' }).click()
  await manager.getByRole('button', { name: 'Save 3 materials' }).click()
  const list = manager.getByRole('listitem').filter({ has: manager.getByRole('button', { name: 'Painting', exact: true }) })
  await expect(list).toContainText('Materials: 0 of 3 here')
  await expect(list).toContainText('No date for Hinges and 2 more')
  expect((await readOrder(manager, order.id)).forecast.finish).toBe(order.forecast.finish)

  // The date: first the consequence, then the change.
  await list.locator('summary').click()
  await list.getByRole('button', { name: 'Set the date for Hinges' }).click()
  await list.getByLabel('The first day on which it can be used').fill(inDays(21))
  await expect(list.getByRole('status')).toContainText(`${order.number}: finish`)
  await expect(list.getByRole('status')).toContainText('→')
  expect((await readOrder(manager, order.id)).forecast.finish).toBe(order.forecast.finish)
  await list.getByRole('button', { name: 'Save the date' }).click()
  await expect(list).toContainText('Waits for Hinges until')

  await expect(watched('Painting')).toHaveAccessibleName(/later than planned/)
  await expect(watched('Painting')).toHaveAccessibleName(/waits for hinges until/)
  await expect(watched('Assembly')).toHaveAccessibleName(/later than planned/)
  await expect(watched('Cutting')).not.toHaveAccessibleName(/later than planned/)
  expect((await readOrder(manager, order.id)).forecast.finish > inDays(21)).toBe(true)

  // The worker marks it on a phone, by mistake, and takes it back.
  const worker = await enterAs(browser, 'worker', { phone: true })
  await worker.goto(`/orders/${order.id}`)
  await worker.getByText('Materials: 0 of 3 here').click()
  await worker.getByRole('button', { name: 'Arrived Hinges' }).click()
  await expect(watched('Assembly')).not.toHaveAccessibleName(/later than planned/)
  await worker.getByRole('button', { name: 'Undo Hinges' }).click()
  await expect(watched('Assembly')).toHaveAccessibleName(/later than planned/)
  expect(reloads).toBe(0)

  await designer.goto(`/orders/${order.id}`)
  const history = designer.getByRole('region', { name: 'History' })
  await expect(history).toContainText('Nora Alder set the delivery date')
  await expect(history).toContainText('Tess Rowan took back “arrived”')
})

test('one delivery for two orders is marked at once, and all or nothing when one order has changed', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  test.skip(!await isOn(manager), 'The materials module is off.')
  const name = uniqueTitle('Brackets')
  const first = await createOrder(manager, uniqueTitle('First shelf'))
  const second = await createOrder(manager, uniqueTitle('Second shelf'))
  const materials = [await addMaterial(manager, first, 'Cutting', name), await addMaterial(manager, second, 'Cutting', name)] as const
  const body = (order: 'forward' | 'back') => {
    const orders = [{ id: first.id, version: 2, materials: [materials[0]] }, { id: second.id, version: 2, materials: [materials[1]] }]
    return { orders: order === 'forward' ? orders : orders.reverse(), arrived: true }
  }

  // An old version of the second order: the first one is not marked either.
  const old = body('forward')
  old.orders[1]!.version = 1
  const refused = await callApi(manager, 'PUT', '/api/materials/arrived', old)
  expect(refused.status()).toBe(409)
  expect((await refused.json()).order.number).toBe(second.number)
  expect((await readOrder(manager, first.id)).version).toBe(2)

  // Two people mark the same orders at the same moment in the opposite order. Nobody waits for ever, and only one is first.
  const worker = await enterAs(browser, 'worker')
  const answers = await Promise.all([
    callApi(manager, 'PUT', '/api/materials/arrived', body('forward')),
    callApi(worker, 'PUT', '/api/materials/arrived', body('back')),
  ])
  expect(answers.map(answer => answer.status()).sort()).toEqual([200, 409])
  expect([(await readOrder(manager, first.id)).version, (await readOrder(manager, second.id)).version]).toEqual([3, 3])

  // On the page: take both back, then mark them together.
  await worker.goto('/deliveries')
  for (const order of [first, second]) {
    await worker.getByRole('button', { name: `Undo ${name}, ${order.number}` }).click()
    await expect(worker.getByRole('checkbox', { name }).and(worker.getByRole('checkbox', { name: order.number }))).toBeVisible()
  }
  for (const box of await worker.getByRole('checkbox', { name }).all()) await box.press('Space')
  const bar = worker.getByRole('region', { name: 'Selected materials' })
  await expect(bar).toContainText('2 selected')
  await expect(bar.getByRole('button', { name: 'Set the date' })).toHaveCount(0)
  await bar.getByRole('button', { name: 'Arrived' }).click()
  await expect(worker.getByRole('checkbox', { name })).toHaveCount(0)
  expect([(await readOrder(manager, first.id)).version, (await readOrder(manager, second.id)).version]).toEqual([5, 5])
})

test('the server refuses what a role may not do with materials', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  test.skip(!await isOn(manager), 'The materials module is off.')
  const order = await createOrder(manager, uniqueTitle('Guarded shelf'))
  const id = await addMaterial(manager, order, 'Cutting', 'Brackets')
  const orders = [{ id: order.id, version: 2, materials: [id] }]
  const add = ['POST', `/api/stages/${stageOf(order, 'Cutting').id}/materials`, { version: 2, items: [{ name: 'x' }] }] as const
  const setDate = ['PUT', '/api/materials/expected', { orders, expectedOn: inDays(7) }] as const
  const arrive = ['PUT', '/api/materials/arrived', { orders, arrived: true }] as const

  const worker = await enterAs(browser, 'worker')
  const designer = await enterAs(browser, 'designer')
  for (const [page, [method, path, data]] of [[worker, add], [worker, setDate], [designer, setDate]] as const) {
    expect((await callApi(page, method, path, data)).status(), `${method} ${path}`).toBe(403)
  }
  expect((await readOrder(manager, order.id)).version).toBe(2)
  expect((await callApi(worker, ...arrive)).status()).toBe(200)
})

test('starting asks about what is not marked, and never forbids', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  test.skip(!await isOn(manager), 'The materials module is off.')
  const order = await createOrder(manager, uniqueTitle('Quick shelf'))
  await addMaterial(manager, order, 'Cutting', 'Brackets')
  await addMaterial(manager, order, 'Lettering', 'Foil')

  const worker = await enterAs(browser, 'worker', { phone: true })
  const all = worker.getByRole('button', { name: /^Show all/ })
  if (await all.count() > 0) await all.click()
  await worker.getByRole('button', { name: `Start Cutting, ${order.number}` }).click()
  await worker.getByRole('button', { name: 'Everything is here, start' }).click()
  await expect(worker.getByRole('button', { name: `Finish Cutting, ${order.number}` })).toBeVisible()
  await worker.getByRole('button', { name: `Start Lettering, ${order.number}` }).click()
  await worker.getByRole('button', { name: 'Start without this' }).click()
  await expect(worker.getByRole('button', { name: `Finish Lettering, ${order.number}` })).toBeVisible()

  await manager.goto(`/orders/${order.id}`)
  const history = manager.getByRole('region', { name: 'History' })
  await expect(history).toContainText('Not there yet: Foil')
  await expect(history).not.toContainText('Not there yet: Brackets')
})

test('without the module there is no menu item, no page and no address', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  test.skip(await isOn(manager), 'The materials module is on.')
  await expect(manager.getByRole('link', { name: 'Closed days' })).toBeVisible()
  await expect(manager.getByRole('link', { name: 'Deliveries' })).toHaveCount(0)
  await manager.goto('/deliveries')
  await expect(manager).toHaveURL(/\/$/)
  expect((await callApi(manager, 'GET', '/api/material-names')).status()).toBe(404)
  const order = await createOrder(manager, uniqueTitle('Plain shelf'))
  await manager.goto(`/orders/${order.id}`)
  await expect(manager.getByRole('heading', { name: 'Stages' })).toBeVisible()
  await expect(manager.getByText('Materials')).toHaveCount(0)
})
