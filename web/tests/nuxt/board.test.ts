import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import Board from '~/pages/index.vue'
import { exampleOrder, lateOrder } from '../fixtures'
import { fakeApi, givenState } from './fakeApi'

let mounted: VueWrapper | undefined
afterEach(() => {
  mounted?.unmount()
  vi.unstubAllGlobals()
})

async function openBoard(route: string) {
  const orders = [
    exampleOrder(),
    lateOrder({ id: 2, title: 'Late sign' }),
    exampleOrder({ id: 3, title: 'Ticket kiosk', state: 'cancelled', forecast: null }),
  ]
  givenState(orders)
  fakeApi({ reads: {
    '/api/orders?state=active': { data: orders.slice(0, 2) },
    '/api/orders?state=cancelled': { data: orders.slice(2) },
  } })
  const wrapper = await mountSuspended(Board, { route })
  mounted = wrapper
  await flushPromises()
  const tab = (name: string) => wrapper.findAll('.tabs button').find(button => button.text() === name)!
  return { wrapper, tab }
}

/** Typing sends only "input". setValue would also send "change", as if the person had left the field. */
function type(wrapper: VueWrapper, text: string) {
  const search = wrapper.find<HTMLInputElement>('.search')
  search.element.value = text
  return search.trigger('input')
}

const addressBecomes = (address: string) =>
  vi.waitFor(() => expect(useRouter().currentRoute.value.fullPath).toBe(address))

it('takes the tab and the filters from the address', async () => {
  const cancelled = await openBoard('/?state=cancelled')
  expect(cancelled.tab('Cancelled').attributes('aria-pressed')).toBe('true')
  expect(cancelled.wrapper.text()).toContain('Ticket kiosk')
  mounted?.unmount()

  const { wrapper } = await openBoard('/?late=1&search=sign')
  expect(wrapper.find<HTMLInputElement>('.late-only input').element.checked).toBe(true)
  expect(wrapper.find<HTMLInputElement>('.search').element.value).toBe('sign')
  expect(wrapper.text()).toContain('Late sign')
  expect(wrapper.text()).not.toContain('Oak counter')
})

it('writes the tab and the filters into the address', async () => {
  const { wrapper, tab } = await openBoard('/')
  await wrapper.find('.late-only input').setValue(true)
  await type(wrapper, 'sign')
  await addressBecomes('/?late=1&search=sign')

  await tab('Cancelled').trigger('click')
  await addressBecomes('/?state=cancelled&late=1&search=sign')
})

it('shows the plain board again after the link to it', async () => {
  const { wrapper, tab } = await openBoard('/?state=cancelled&search=kiosk')
  await useRouter().push('/')
  await flushPromises()
  expect(tab('Active').attributes('aria-pressed')).toBe('true')
  expect(wrapper.find<HTMLInputElement>('.search').element.value).toBe('')
})

it('keeps letters that are typed while the address is changing', async () => {
  const { wrapper } = await openBoard('/')
  const search = wrapper.find<HTMLInputElement>('.search')
  await type(wrapper, 's')
  await addressBecomes('/?search=s')
  // This letter is typed after the address got the first one, and before the page hears about it.
  const stop = useRouter().afterEach(() => {
    stop()
    void type(wrapper, 'sign')
  })
  await type(wrapper, 'si')
  await addressBecomes('/?search=sign')
  expect(search.element.value).toBe('sign')
})

it('writes the search at once when the person leaves the field, for example to open an order', async () => {
  const { wrapper } = await openBoard('/')
  const replace = vi.spyOn(useRouter(), 'replace')
  await type(wrapper, 'sign')
  expect(replace).not.toHaveBeenCalled()
  void wrapper.find('.search').trigger('change')
  expect(replace).toHaveBeenCalledWith({ query: { search: 'sign' } })
  replace.mockRestore()
})

it('does not write a search into the address of another page', async () => {
  const { wrapper } = await openBoard('/')
  await type(wrapper, 'sign')
  wrapper.unmount()
  mounted = undefined
  await useRouter().push('/shop')
  await new Promise(resolve => setTimeout(resolve, 400))
  expect(useRouter().currentRoute.value.fullPath).toBe('/shop')
})
