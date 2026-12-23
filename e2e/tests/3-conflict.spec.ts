import { expect, test } from '@playwright/test'
import { callApi, createOrder, enterAs, readOrder, stageOf, uniqueTitle } from './helpers.js'

test('two managers edit one order: the second sees a conflict and loses nothing', async ({ browser }) => {
  const first = await enterAs(browser, 'manager')
  const order = await createOrder(first, uniqueTitle('Shared counter'))
  const second = await enterAs(browser, 'manager')

  await first.goto(`/orders/${order.id}/edit`)
  await second.goto(`/orders/${order.id}/edit`)
  await first.getByLabel('Customer', { exact: true }).fill('First Customer')
  await second.getByLabel('Title', { exact: true }).fill('Second title')

  await first.getByRole('button', { name: 'Save' }).click()
  await expect(first).toHaveURL(new RegExp(`/orders/${order.id}$`))

  // A live notice appears, and the text in the form stays.
  await expect(second.getByText('Someone has just changed this order')).toBeVisible()
  await expect(second.getByLabel('Title', { exact: true })).toHaveValue('Second title')

  // Saving anyway is refused by the server.
  await second.getByRole('button', { name: 'Save' }).click()
  const conflict = second.getByRole('alert').filter({ hasText: 'This order was changed while you were editing' })
  await expect(conflict).toContainText('First Customer')
  expect(await readOrder(second, order.id)).toMatchObject({ title: order.title, customer: 'First Customer', version: 2 })

  // The second manager takes the customer of the first one, keeps the own title and saves both.
  await conflict.getByRole('button', { name: 'Keep my text and check it against the latest' }).click()
  await conflict.getByRole('button', { name: 'Use the latest: Customer' }).click()
  await second.getByRole('button', { name: 'Save' }).click()
  await expect(second).toHaveURL(new RegExp(`/orders/${order.id}$`))
  expect(await readOrder(second, order.id)).toMatchObject({ title: 'Second title', customer: 'First Customer', version: 3 })
})

test('a new version of a file reaches the other window, and the old one stays', async ({ browser }) => {
  const designer = await enterAs(browser, 'designer')
  const manager = await enterAs(browser, 'manager')
  const order = await createOrder(manager, uniqueTitle('Drawn counter'))
  const drawing = (text: string, name: string) => ({ name, mimeType: 'image/vnd.dxf', buffer: Buffer.from(`0\nSECTION\n${text}\n0\nEOF\n`) })
  const files = (page: typeof manager) => page.getByRole('region', { name: 'Files' })
  const upload = async (label: string, file: { name: string, mimeType: string, buffer: Buffer }) => {
    await files(designer).getByLabel(label).setInputFiles(file)
    await files(designer).getByRole('button', { name: 'Upload', exact: true }).click()
  }

  await manager.goto(`/orders/${order.id}`)
  await designer.goto(`/orders/${order.id}`)
  await upload('Add a file', drawing('old', 'counter.dxf'))
  await expect(files(manager)).toContainText('counter.dxf')

  await upload('New version', drawing('new', 'counter-2.dxf'))
  await expect(files(manager)).toContainText('Version 2, newest')

  // A page that only pretends to be a picture is refused.
  await upload('Add a file', { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from('<html><script>1</script></html>') })
  await expect(files(designer)).toContainText('does not match')

  const versions = ((await readOrder(manager, order.id)) as unknown as { files: { versions: { id: number }[] }[] }).files[0]!.versions
  const contents = await Promise.all(versions.map(async item => (await manager.request.get(`/api/file-versions/${item.id}/download`)).text()))
  expect(contents[0]).toContain('new')
  expect(contents[1]).toContain('old')
})

test('of ten changes at the same moment exactly one is saved', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  const order = await createOrder(manager, uniqueTitle('Crowded counter'))
  const url = `/api/stages/${stageOf(order, 'Cutting').id}/hold`
  const until = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)

  const answers = await Promise.all(Array.from({ length: 10 }, (_, index) =>
    callApi(manager, 'PUT', url, { version: 1, until, reason: `Reason ${index}` })))

  const statuses = answers.map(answer => answer.status()).sort()
  expect(statuses).toEqual([200, ...Array(9).fill(409)])
  expect((await readOrder(manager, order.id)).version).toBe(2)
})

test('the files of the demo can be downloaded', async ({ browser }) => {
  // They are written by another container, so this proves that files are on the shared volume.
  const worker = await enterAs(browser, 'worker')
  await worker.goto('/shop')
  const download = worker.waitForEvent('download')
  await worker.getByRole('link', { name: 'Counter drawing, version 2' }).first().click()
  expect(await (await download).failure()).toBeNull()
  expect((await download).suggestedFilename()).toBe('counter-lower-shelf.dxf')
})
