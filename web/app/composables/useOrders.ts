import type { Order, OrderState } from '~/types/api'
import { movedStageIds, withList, withNewer, type OrderMap } from '~/utils/orders'

export interface ListStatus {
  loading: boolean
  loaded: boolean
  error: string | null
}

const HIGHLIGHT_MS = 2500

/**
 * All orders the browser knows. Every answer goes through `accept` or `withList`, so an old
 * answer cannot replace a newer one.
 */
export function useOrders() {
  const orders = useState<OrderMap>('orders', () => ({}))
  const lists = useState<Partial<Record<OrderState, ListStatus>>>('order-lists', () => ({}))
  /** The order whose page is open. It may belong to a list that is not loaded. */
  const openOrderId = useState<number | null>('open-order', () => null)
  /** Stages that have just moved, for a short highlight on the board. */
  const movedStages = useState<number[]>('moved-stages', () => [])
  /** Grows with every request for a list or an order, so only the newest answer is used. */
  const requests = useState<Record<string, number>>('order-requests', () => ({}))

  /** Grows when a person leaves. An answer for the previous person may have fields that the next one must not see. */
  const visits = useState<number>('order-visits', () => 0)

  function accept(order: Order) {
    const next = withNewer(orders.value, order)
    if (next === orders.value) return
    const moved = movedStageIds(orders.value[order.id], order)
    orders.value = next
    if (moved.length > 0) highlight(moved)
  }

  function highlight(stageIds: number[]) {
    movedStages.value = [...movedStages.value, ...stageIds]
    setTimeout(() => {
      movedStages.value = movedStages.value.filter(id => !stageIds.includes(id))
    }, HIGHLIGHT_MS)
  }

  async function loadList(state: OrderState) {
    const request = (requests.value[state] ?? 0) + 1
    requests.value[state] = request
    const wasLoaded = lists.value[state]?.loaded ?? false
    lists.value[state] = { loading: true, loaded: wasLoaded, error: null }
    const atRequest = orders.value

    const result = await useApi().get<{ data: Order[] }>(`/api/orders?state=${state}`)
    if (requests.value[state] !== request) return
    if (result.ok) {
      orders.value = withList(orders.value, state, result.data.data, atRequest)
      lists.value[state] = { loading: false, loaded: true, error: null }
    }
    else {
      lists.value[state] = { loading: false, loaded: wasLoaded, error: result.message }
    }
  }

  async function loadOrder(id: number) {
    // Another closed day changes the dates but not the version, so the version alone does not tell which answer is newer.
    const key = `order-${id}`
    const request = (requests.value[key] ?? 0) + 1
    requests.value[key] = request
    const visit = visits.value
    const result = await useApi().get<{ data: Order }>(`/api/orders/${id}`)
    if (!result.ok || visit !== visits.value) return result
    // An older answer is still better than nothing or than an older version.
    const order = result.data.data
    const isNewest = requests.value[key] === request
    if (isNewest || (orders.value[id]?.version ?? 0) < order.version) accept(order)
    return result
  }

  /**
   * After a new connection or a new day: everything on the screen may be old. A list that is
   * still loading is asked for again too, because its answer may be older than the connection.
   */
  async function refreshVisible() {
    const states = Object.keys(lists.value) as OrderState[]
    const open = openOrderId.value
    await Promise.all([...states.map(loadList), ...(open === null ? [] : [loadOrder(open)])])
  }

  /** After a new day or another closed day: holidays are in the session, and the dates of all orders may be new. */
  async function refreshCalendar() {
    await useSession().loadSession()
    if (useSession().user.value) await refreshVisible()
  }

  function forgetOrders() {
    visits.value++
    orders.value = {}
    lists.value = {}
    movedStages.value = []
    // An answer that is still on its way belongs to the previous person.
    for (const state of Object.keys(requests.value)) requests.value[state] = (requests.value[state] ?? 0) + 1
  }

  return { orders, lists, openOrderId, movedStages, accept, loadList, loadOrder, refreshVisible, refreshCalendar, forgetOrders }
}
