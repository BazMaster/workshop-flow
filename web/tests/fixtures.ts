import type { Conflict, HistoryEntry, Material, Order, Session, Stage, StageMaterials } from '~/types/api'

/**
 * The example from docs/domain.md, as the server would send it on Wednesday 4 March 2026.
 * All names are invented and all dates are fixed.
 */

export const TODAY = '2026-03-04'

export function stage(overrides: Partial<Stage> & Pick<Stage, 'id' | 'name'>): Stage {
  return {
    team: 'shop', status: 'todo', ready: false, durationDays: 1, delayDays: 0, delayReason: null,
    notBefore: null, holdUntil: null, holdReason: null, dependsOn: [],
    start: '2026-03-04', finish: '2026-03-04', baselineStart: '2026-03-04', baselineFinish: '2026-03-04',
    movedDays: 0,
    can: { start: false, finish: false, delay: false, hold: false, stepBack: false, correctDates: false },
    ...overrides,
  }
}

export function exampleOrder(overrides: Partial<Order> = {}): Order {
  return {
    id: 1, number: 'WF-1001', title: 'Oak counter with sign', customer: 'Juniper Bakery',
    customerContact: 'Nora Finch, 14 Mill Lane', internalNote: 'Prefers calls in the morning',
    startDate: '2026-03-02', dueDate: '2026-03-11', state: 'active', cancelReason: null, version: 4,
    forecast: { finish: '2026-03-10', lateDays: 0 }, forecastConfirmed: true,
    stages: [
      stage({
        id: 11, name: 'Drawing', team: 'design', status: 'done', durationDays: 2,
        start: '2026-03-02', finish: '2026-03-03', baselineStart: '2026-03-02', baselineFinish: '2026-03-03',
        can: { start: false, finish: false, delay: false, hold: false, stepBack: false, correctDates: false },
      }),
      stage({
        id: 12, name: 'Cutting', status: 'in_progress', durationDays: 2, dependsOn: [11],
        start: '2026-03-04', finish: '2026-03-05', baselineStart: '2026-03-04', baselineFinish: '2026-03-05',
        can: { start: false, finish: true, delay: true, hold: false, stepBack: true, correctDates: true },
      }),
      stage({
        id: 13, name: 'Sign lettering', status: 'in_progress', durationDays: 3, dependsOn: [11],
        start: '2026-03-04', finish: '2026-03-06', baselineStart: '2026-03-04', baselineFinish: '2026-03-06',
        can: { start: false, finish: true, delay: true, hold: false, stepBack: true, correctDates: true },
      }),
      stage({
        id: 14, name: 'Painting', durationDays: 2, dependsOn: [12],
        start: '2026-03-06', finish: '2026-03-09', baselineStart: '2026-03-06', baselineFinish: '2026-03-09',
        can: { start: false, finish: false, delay: false, hold: true, stepBack: false, correctDates: false },
      }),
      stage({
        id: 15, name: 'Assembly', durationDays: 1, dependsOn: [14, 13],
        start: '2026-03-10', finish: '2026-03-10', baselineStart: '2026-03-10', baselineFinish: '2026-03-10',
        can: { start: false, finish: false, delay: false, hold: true, stepBack: false, correctDates: false },
      }),
    ],
    files: [],
    can: { edit: true, cancel: true, restore: false, upload: true },
    ...overrides,
  }
}

export function material(overrides: Partial<Material> = {}): Material {
  return {
    id: 71, name: 'Hinges', quantity: '24', unit: 'pcs', expectedOn: null, arrivedOn: null, arrivedBy: null, state: 'no_date',
    ...overrides,
  }
}

/** The example with materials for one stage. The dates of the stages stay as they are. */
export function orderWith(stageId: number, items: Material[], overrides: Partial<Order> = {}, can: Partial<StageMaterials['can']> = {}): Order {
  const order = exampleOrder(overrides)
  return {
    ...order,
    stages: order.stages.map(item => ({
      ...item,
      materials: { items: item.id === stageId ? items : [], can: { change: true, setDate: true, arrive: true, ...can } },
    })),
  }
}

/** The same order after "Cutting: 2 days late". */
export function lateOrder(overrides: Partial<Order> = {}): Order {
  const order = exampleOrder({ version: 5, forecast: { finish: '2026-03-12', lateDays: 1 }, ...overrides })
  const dates: Record<number, Partial<Stage>> = {
    12: { delayDays: 2, delayReason: 'The blade broke', finish: '2026-03-09', movedDays: 2 },
    14: { start: '2026-03-10', finish: '2026-03-11', movedDays: 2 },
    15: { start: '2026-03-12', finish: '2026-03-12', movedDays: 2 },
  }
  return { ...order, stages: order.stages.map(item => ({ ...item, ...dates[item.id] })) }
}

export function historyEntry(overrides: Partial<HistoryEntry> = {}): HistoryEntry {
  return {
    id: 501, action: 'stage.delayed', actor: { name: 'Tom Reed', role: 'worker' }, stage: 'Cutting',
    reason: 'The blade broke',
    changes: [{ field: 'delayDays', stage: 'Cutting', from: 0, to: 2, hidden: false }],
    forecastBefore: '2026-03-10', forecastAfter: '2026-03-12', orderVersion: 5,
    createdAt: '2026-03-04T09:12:00Z',
    ...overrides,
  }
}

export function conflict(order: Order = lateOrder(), changes: HistoryEntry[] = [historyEntry()]): Conflict {
  return { code: 'order_changed', message: 'The order has changed.', order, changes }
}

export function session(role: 'manager' | 'designer' | 'worker' = 'manager'): Session {
  return {
    user: { id: 1, name: 'Mia Hart', role },
    demoMode: true,
    workshop: { name: 'Alder & Finch Workshop', timeZone: 'UTC', today: TODAY, holidays: ['2026-04-03'] },
    modules: { materials: true },
    realtime: null,
    upload: { maxBytes: 1_000_000, extensions: ['pdf', 'png'] },
  }
}
