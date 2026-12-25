import type { Day, Material, Order, Stage } from '~/types/api'
import type { ApiResult } from '~/utils/apiClient'
import { formatDay, formatDayLong } from '~/utils/calendar'
import { missingOf, nameList, type DateConsequence } from '~/utils/materials'
import type { toItem } from '~/utils/materialList'

export interface Selected {
  /** The order as the person saw it. Its version goes to the server. */
  order: Order
  material: Material
}

type Item = ReturnType<typeof toItem>

/** The actions with materials. Like the actions of a stage, none of them is repeated after a conflict. */
export function useMaterials() {
  const { accept, loadOrder } = useOrders()
  const { showNotice } = useNotice()

  /** Takes the new orders, or the newest state after a problem, and says what else has moved. */
  async function finish(before: Order[], request: Promise<ApiResult<{ data: Order | Order[] }>>, done: string): Promise<ApiResult<Order[]>> {
    const result = await request
    if (result.ok) {
      const after = [result.data.data].flat()
      after.forEach(accept)
      showNotice([done, ...movedOrders(before, after)].join(' '))
      return { ok: true, data: after }
    }
    if (result.kind === 'conflict') accept(result.conflict.order)
    if (result.kind === 'not_found') await Promise.all(before.map(order => loadOrder(order.id)))
    return result
  }

  /** One request for all orders: the server changes all of them or none. */
  function byOrder(selected: Selected[]) {
    const orders = new Map<number, { id: number, version: number, materials: number[] }>()
    for (const { order, material } of selected) {
      const group = orders.get(order.id) ?? { id: order.id, version: order.version, materials: [] }
      group.materials.push(material.id)
      orders.set(order.id, group)
    }
    return [...orders.values()]
  }

  const ordersOf = (selected: Selected[]) => [...new Map(selected.map(({ order }) => [order.id, order])).values()]
  const namesOf = (selected: Selected[]) => nameList(selected.map(({ material }) => material))

  const arrive = (selected: Selected[], arrived: boolean) => finish(
    ordersOf(selected),
    useApi().put('/api/materials/arrived', { orders: byOrder(selected), arrived }),
    arrived ? `${namesOf(selected)}: arrived.` : `${namesOf(selected)}: not here yet.`)

  return {
    arrive,

    add: (order: Order, stage: Stage, version: number, items: Item[]) => finish(
      [order], useApi().post(`/api/stages/${stage.id}/materials`, { version, items }), `${nameList(items)}: added to ${stage.name}.`),

    change: (order: Order, material: Material, version: number, item: Item) => finish(
      [order], useApi().put(`/api/materials/${material.id}`, { version, ...item }), `${item.name}: saved.`),

    remove: (order: Order, material: Material, version: number) => finish(
      [order], useApi().delete(`/api/materials/${material.id}?version=${version}`), `${material.name}: removed.`),

    expect: (selected: Selected[], expectedOn: Day | null) => finish(
      ordersOf(selected),
      useApi().put('/api/materials/expected', { orders: byOrder(selected), expectedOn }),
      expectedOn ? `${namesOf(selected)}: expected ${formatDayLong(expectedOn)}.` : `${namesOf(selected)}: the date is not known.`),

    /** "Everything is here, start." Two steps: if the second one fails, it is still true that everything is here. */
    async arriveAndStart(order: Order, stage: Stage, version: number): Promise<ApiResult<unknown>> {
      const seen = { ...order, version }
      const result = await arrive(missingOf(stage).map(material => ({ order: seen, material })), true)
      const latest = result.ok ? result.data[0] : undefined
      return latest ? useStageActions().start(latest, stage, latest.version) : result
    },

    preview: (selected: Selected[], expectedOn: Day | null) => useApi().post<{ data: DateConsequence[] }>(
      '/api/materials/expected/preview', { materials: selected.map(({ material }) => material.id), expectedOn }),

    names: () => useApi().get<{ data: string[] }>('/api/material-names'),
  }
}

/** "WF-1001: finish 11 Mar → 13 Mar." for every order whose finish has moved. */
function movedOrders(before: Order[], after: Order[]): string[] {
  return after.flatMap((order) => {
    const old = before.find(({ id }) => id === order.id)?.forecast?.finish
    const now = order.forecast?.finish
    return old && now && old !== now ? [`${order.number}: finish ${formatDay(old)} → ${formatDay(now)}.`] : []
  })
}
