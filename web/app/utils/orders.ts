import type { Order, OrderFile, OrderState, Stage, Team } from '~/types/api'
import { countDays } from '~/utils/labels'

/** What the browser holds: the newest known copy of each order, by id. */
export type OrderMap = Record<number, Order>

/**
 * Keeps the newer copy. Answers can arrive in any order, so an older version never replaces a
 * newer one. The same version is taken, because its forecast depends on today.
 */
export function withNewer(held: OrderMap, incoming: Order): OrderMap {
  const current = held[incoming.id]
  if (current && current.version > incoming.version) return held
  return { ...held, [incoming.id]: incoming }
}

/**
 * Takes a list answer. An order that was held when the request left, has not changed since and
 * is missing from the answer does not belong to this list any more.
 */
export function withList(held: OrderMap, state: OrderState, incoming: Order[], atRequest: OrderMap): OrderMap {
  const ids = new Set(incoming.map(order => order.id))
  let next = Object.fromEntries(
    Object.entries(held).filter(([, order]) =>
      order.state !== state || ids.has(order.id) || atRequest[order.id]?.version !== order.version),
  )
  for (const order of incoming) next = withNewer(next, order)
  return next
}

export interface OrderFilter {
  state: OrderState
  lateOnly: boolean
  search: string
}

/** The filter in the address of the board, for example `/?state=cancelled&late=1`. Unknown values are ignored. */
export function filterFromQuery(query: Record<string, unknown>): OrderFilter {
  return {
    state: query.state === 'completed' || query.state === 'cancelled' ? query.state : 'active',
    lateOnly: query.late === '1',
    search: typeof query.search === 'string' ? query.search : '',
  }
}

/** Only what differs from the plain board, so its address stays short. */
export function filterToQuery({ state, lateOnly, search }: OrderFilter): Record<string, string> {
  return {
    ...(state === 'active' ? {} : { state }),
    ...(lateOnly ? { late: '1' } : {}),
    ...(search ? { search } : {}),
  }
}

export function isLate(order: Order): boolean {
  return (order.forecast?.lateDays ?? 0) > 0
}

export function filterOrders(orders: Order[], filter: OrderFilter): Order[] {
  const words = filter.search.trim().toLowerCase()
  return orders
    .filter(order => order.state === filter.state)
    .filter(order => !filter.lateOnly || isLate(order))
    .filter(order => `${order.number} ${order.title} ${order.customer}`.toLowerCase().includes(words))
    // Sorted by a date that live updates rarely change, so rows do not jump.
    .sort((a, b) => a.dueDate.localeCompare(b.dueDate) || a.id - b.id)
}

export function lateText(order: Order): string {
  return isLate(order) ? `${countDays(order.forecast?.lateDays ?? 0)} late` : 'On time'
}

/** Ids of stages whose dates are different in the new copy of the order. */
export function movedStageIds(before: Order | undefined, after: Order): number[] {
  if (!before || before.version === after.version) return []
  const old = new Map(before.stages.map(stage => [stage.id, stage]))
  return after.stages
    .filter((stage) => {
      const previous = old.get(stage.id)
      return previous?.start !== stage.start || previous?.finish !== stage.finish
    })
    .map(stage => stage.id)
}

/** Stages that became ready between two copies of an order. */
export function unlockedStages(before: Order, after: Order): Stage[] {
  const readyBefore = new Set(before.stages.filter(stage => stage.ready).map(stage => stage.id))
  return after.stages.filter(stage => stage.ready && !readyBefore.has(stage.id))
}

export interface TeamJob {
  order: Order
  stage: Stage
}

export interface TeamWork {
  inProgress: TeamJob[]
  ready: TeamJob[]
  next: TeamJob[]
}

/** The work of one team in all active orders, the earliest first. */
export function teamWork(orders: Order[], team: Team): TeamWork {
  const jobs = orders
    .filter(order => order.state === 'active')
    .flatMap(order => order.stages.map(stage => ({ order, stage })))
    .filter(({ stage }) => stage.team === team && stage.status !== 'done')
    .sort((a, b) => (a.stage.start ?? '').localeCompare(b.stage.start ?? '')
      || a.order.dueDate.localeCompare(b.order.dueDate)
      || a.stage.id - b.stage.id)
  return {
    inProgress: jobs.filter(({ stage }) => stage.status === 'in_progress'),
    ready: jobs.filter(({ stage }) => stage.status === 'todo' && stage.ready),
    next: jobs.filter(({ stage }) => stage.status === 'todo' && !stage.ready),
  }
}

export function newestFiles(files: OrderFile[], limit: number): OrderFile[] {
  const uploadedAt = (file: OrderFile) => file.versions[0]?.createdAt ?? ''
  return [...files].sort((a, b) => uploadedAt(b).localeCompare(uploadedAt(a))).slice(0, limit)
}
