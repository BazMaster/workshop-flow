import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import ClosedDaysPage from '~/pages/closed-days.vue'
import type { ClosedDays } from '~/types/api'
import { fakeApi, givenState } from './fakeApi'

let mounted: VueWrapper | undefined
afterEach(() => {
  mounted?.unmount()
  vi.unstubAllGlobals()
})

function list(overrides: Partial<ClosedDays> = {}): ClosedDays {
  return {
    days: [{ day: '2026-01-01', name: 'New Year' }, { day: '2026-04-03', name: null }],
    changes: [{ id: 1, action: 'closed', actor: null, days: ['2026-01-01', '2026-04-03'], name: null, createdAt: '2026-03-01T09:00:00Z' }],
    can: { edit: true },
    ...overrides,
  }
}

async function openPage(data: ClosedDays, writes: Parameters<typeof fakeApi>[0] = {}) {
  givenState([])
  const api = fakeApi({ ...writes, reads: { '/api/closed-days': { data } } })
  const wrapper = await mountSuspended(ClosedDaysPage)
  mounted = wrapper
  await flushPromises()
  return { api, wrapper }
}

it('shows coming days, past days and who changed them', async () => {
  const { wrapper } = await openPage(list())
  expect(wrapper.find('[aria-labelledby=coming-title]').text()).toContain('Fri 3 Apr 2026')
  expect(wrapper.find('[aria-labelledby=coming-title]').text()).not.toContain('New Year')
  expect(wrapper.find('details').text()).toContain('Thu 1 Jan 2026')
  expect(wrapper.text()).toContain('Taken from the settings file: Thu 1 Jan 2026 – Fri 3 Apr 2026 (2 days)')
})

it('closes one day: the last day follows the first', async () => {
  const added = list({
    days: [{ day: '2026-03-09', name: 'Stocktaking' }],
    changes: [{ id: 2, action: 'closed', actor: 'Mia Hart', days: ['2026-03-09'], name: 'Stocktaking', createdAt: '2026-03-04T09:00:00Z' }],
  })
  const { api, wrapper } = await openPage(list(), { writes: [{ status: 201, data: { data: added } }] })
  await wrapper.find('#closed-from').setValue('2026-03-09')
  expect(wrapper.find<HTMLInputElement>('#closed-to').element.value).toBe('2026-03-09')
  await wrapper.find('#closed-name').setValue(' Stocktaking ')
  await wrapper.find('form').trigger('submit')
  await flushPromises()

  expect(api.writes()).toEqual([{ method: 'POST', path: '/api/closed-days', body: { from: '2026-03-09', to: '2026-03-09', name: 'Stocktaking' } }])
  expect(wrapper.text()).toContain('Mia Hart closed Mon 9 Mar 2026: Stocktaking')
  expect(wrapper.find<HTMLInputElement>('#closed-from').element.value).toBe('')
})

it('opens a day again', async () => {
  const { api, wrapper } = await openPage(list(), { writes: [{ data: { data: list({ days: [] }) } }] })
  await wrapper.find('[aria-label="Open the workshop on Fri 3 Apr 2026"]').trigger('click')
  await flushPromises()
  expect(api.writes()).toEqual([{ method: 'DELETE', path: '/api/closed-days/2026-04-03', body: undefined }])
  expect(wrapper.text()).toContain('No closed days are planned')
})

it('keeps the typed days when the server refuses them', async () => {
  const { wrapper } = await openPage(list(), { writes: [{ status: 422, data: { message: 'Already closed.', errors: { from: ['Already closed.'] } } }] })
  await wrapper.find('#closed-from').setValue('2026-04-03')
  await wrapper.find('form').trigger('submit')
  await flushPromises()
  expect(wrapper.find('#closed-from').attributes('aria-invalid')).toBe('true')
  expect(wrapper.find<HTMLInputElement>('#closed-from').element.value).toBe('2026-04-03')
})

it('is read-only for people who may not change it', async () => {
  const { wrapper } = await openPage(list({ can: { edit: false } }))
  expect(wrapper.text()).toContain('Fri 3 Apr 2026')
  expect(wrapper.find('form').exists()).toBe(false)
  expect(wrapper.findAll('button')).toHaveLength(0)
})
