import { expect, test } from '@playwright/test'
import { createOrder, enterAs, readOrder, stageOf, uniqueTitle } from './helpers.js'

test('a late stage moves the dependent ones, and a second window sees it without a reload', async ({ browser }) => {
  const manager = await enterAs(browser, 'manager')
  const before = await createOrder(manager, uniqueTitle('Late counter'))

  // The worker starts the work on a phone.
  const worker = await enterAs(browser, 'worker', { phone: true })
  await expect(worker).toHaveURL(/\/shop$/)
  await worker.getByRole('button', { name: `Start Cutting, ${before.number}` }).click()
  await expect(worker.getByRole('button', { name: `Finish Cutting, ${before.number}` })).toBeVisible()

  // The designer only watches the board.
  const designer = await enterAs(browser, 'designer')
  const watched = (stage: string) => designer.getByRole('button', { name: `${before.title}, ${stage}` })
  await expect(watched('Cutting')).toHaveAccessibleName(/in progress/)
  let reloads = 0
  designer.on('framenavigated', () => reloads++)

  // The manager drags the right edge of the bar two days further.
  const bar = manager.getByRole('button', { name: `${before.title}, Cutting` })
  await expect(bar).toHaveAccessibleName(/in progress/)
  await bar.scrollIntoViewIfNeeded()
  const box = (await bar.locator('.edge').boundingBox())!
  await manager.mouse.move(box.x + box.width / 2, box.y + box.height / 2)
  await manager.mouse.down()
  await manager.mouse.move(box.x + 200, box.y + box.height / 2, { steps: 8 })
  await manager.mouse.up()

  // Nothing is saved before the person says why.
  const dialog = manager.getByRole('dialog')
  await expect(dialog.getByRole('heading', { name: 'Report a delay' })).toBeVisible()
  expect((await readOrder(manager, before.id)).version).toBe(2)
  await dialog.getByLabel('Extra working days').fill('2')
  await dialog.getByLabel('What happened?').fill('The blade broke')
  await dialog.getByRole('button', { name: 'Save the delay' }).click()
  await expect(dialog).toBeHidden()

  // The other window shows the new dates of all stages in the chain, but not of the independent one.
  await expect(watched('Cutting')).toHaveAccessibleName(/2 days later than planned/)
  await expect(watched('Painting')).toHaveAccessibleName(/2 days later than planned/)
  await expect(watched('Assembly')).toHaveAccessibleName(/2 days later than planned/)
  await expect(watched('Lettering')).not.toHaveAccessibleName(/later than planned/)
  expect(reloads).toBe(0)

  const after = await readOrder(manager, before.id)
  expect(after.forecast.finish > before.forecast.finish).toBe(true)
  expect(stageOf(after, 'Lettering').finish).toBe(stageOf(before, 'Lettering').finish)

  // The history tells who, what and why.
  await designer.goto(`/orders/${before.id}`)
  const history = designer.getByRole('region', { name: 'History' })
  await expect(history).toContainText('The blade broke')
  await expect(history).toContainText('Nora Alder')
  await expect(history).toContainText('Tess Rowan')
})

test('the board works with a keyboard alone', async ({ browser }) => {
  const page = await enterAs(browser, 'manager')
  const order = await createOrder(page, uniqueTitle('Keyboard counter'))
  const bar = (stage: string) => page.getByRole('button', { name: `${order.title}, ${stage}` })

  await bar('Cutting').focus()
  await page.keyboard.press('Enter')
  await page.getByRole('dialog').getByRole('button', { name: 'Start', exact: true }).focus()
  await page.keyboard.press('Enter')
  await expect(page.getByRole('dialog')).toBeHidden()
  await expect(bar('Cutting')).toHaveAccessibleName(/in progress/)

  // The pressed button is replaced by a form, and the next Tab must be inside that form.
  await bar('Cutting').focus()
  await page.keyboard.press('Enter')
  await page.getByRole('dialog').getByRole('button', { name: 'Report a delay' }).focus()
  await page.keyboard.press('Enter')
  await page.keyboard.press('Tab')
  await expect(page.getByRole('button', { name: 'One day less' })).toBeFocused()
  await page.keyboard.press('Escape')

  await bar('Cutting').focus()
  await page.keyboard.press('Shift+ArrowRight')
  await page.getByRole('dialog').getByLabel('What happened?').focus()
  await page.keyboard.type('No power')
  await page.keyboard.press('Tab')
  await page.keyboard.press('Enter')
  await expect(page.getByRole('dialog')).toBeHidden()
  await expect(bar('Assembly')).toHaveAccessibleName(/1 day later than planned/)
})
