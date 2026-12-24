import { expect, type APIResponse, type Browser, type Page } from '@playwright/test'

export type Role = 'manager' | 'designer' | 'worker'

interface Stage { id: number, name: string, start: string, finish: string }
export interface Order {
  id: number
  number: string
  title: string
  version: number
  forecast: { finish: string, lateDays: number }
  stages: Stage[]
}

/** Opens a separate browser window, as another person would have, and enters with the demo button. */
export async function enterAs(browser: Browser, role: Role, options: { phone?: boolean } = {}): Promise<Page> {
  const context = await browser.newContext(options.phone
    // Playwright cannot imitate a phone in Firefox completely, so there it is a small touch screen.
    ? { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: browser.browserType().name() !== 'firefox' }
    : {})
  const page = await context.newPage()
  await page.goto('/')
  await page.getByRole('button', { name: `Enter as ${role}` }).click()
  await expect(page.getByRole('status').filter({ hasText: 'Live' })).toBeVisible()
  return page
}

/** Calls the API directly with the session of the page, without the interface. */
export async function callApi(page: Page, method: string, path: string, data?: unknown): Promise<APIResponse> {
  const cookie = (await page.context().cookies()).find(item => item.name === 'XSRF-TOKEN')
  return page.request.fetch(path, {
    method,
    data,
    headers: { 'Accept': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie?.value ?? '') },
  })
}

/** Each scenario makes its own order, so scenarios do not depend on each other or on the demo data. */
export async function createOrder(manager: Page, title: string): Promise<Order> {
  const today = new Date().toISOString().slice(0, 10)
  const dueDate = new Date(Date.now() + 90 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
  const stage = (key: string, name: string, team: string, durationDays: number, dependsOn: string[]) =>
    ({ key, name, team, durationDays, dependsOn, notBefore: null })

  const answer = await callApi(manager, 'POST', '/api/orders', {
    title,
    customer: 'Test Customer',
    customerContact: null,
    internalNote: 'Only for managers',
    startDate: today,
    dueDate,
    stages: [
      stage('cutting', 'Cutting', 'shop', 2, []),
      stage('lettering', 'Lettering', 'shop', 1, []),
      stage('painting', 'Painting', 'shop', 2, ['cutting']),
      stage('assembly', 'Assembly', 'shop', 1, ['painting', 'lettering']),
    ],
  })
  expect(answer.status()).toBe(201)
  return (await answer.json()).data
}

export async function readOrder(page: Page, id: number): Promise<Order> {
  return (await (await callApi(page, 'GET', `/api/orders/${id}`)).json()).data
}

export function stageOf(order: Order, name: string): Stage {
  const stage = order.stages.find(item => item.name === name)
  if (!stage) throw new Error(`No stage ${name}`)
  return stage
}

export function uniqueTitle(text: string): string {
  return `${text} ${Date.now().toString(36)}`
}
