import type { Day, Order, Plan, PlanStage, Stage } from '~/types/api'

/** The order form: how it is filled, what is locked, and where server errors belong. */

export type StageLock = 'none' | 'duration_only' | 'all'

export function emptyStage(key: string): PlanStage {
  return { key, name: '', team: 'shop', durationDays: 1, notBefore: null, dependsOn: [] }
}

export function emptyPlan(today: Day): Plan {
  return {
    title: '',
    customer: '',
    customerContact: null,
    internalNote: null,
    startDate: today,
    dueDate: '',
    stages: [emptyStage('new-1')],
  }
}

export function planFromOrder(order: Order): Plan {
  return {
    title: order.title,
    customer: order.customer,
    customerContact: order.customerContact,
    internalNote: order.internalNote ?? null,
    startDate: order.startDate,
    dueDate: order.dueDate,
    stages: order.stages.map(stage => ({
      key: String(stage.id),
      name: stage.name,
      team: stage.team,
      durationDays: stage.durationDays,
      notBefore: stage.notBefore,
      dependsOn: stage.dependsOn.map(String),
    })),
  }
}

/** Done stages are locked. A stage in progress can change only its duration. */
export function stageLock(stage: Stage | undefined): StageLock {
  if (stage?.status === 'done') return 'all'
  if (stage?.status === 'in_progress') return 'duration_only'
  return 'none'
}

/** Why a stage cannot be removed from the plan, or null when it can. */
export function removalProblem(plan: Plan, key: string, saved: Stage | undefined): string | null {
  if (saved && saved.status !== 'todo') return 'A stage that has started cannot be removed.'
  if (plan.stages.length === 1) return 'An order needs at least one stage.'
  const dependent = plan.stages.find(stage => stage.dependsOn.includes(key))
  return dependent ? `${dependent.name || 'Another stage'} depends on this stage.` : null
}

export function nextStageKey(plan: Plan): string {
  const used = new Set(plan.stages.map(stage => stage.key))
  let number = 1
  while (used.has(`new-${number}`)) number++
  return `new-${number}`
}

export function moveStage(stages: PlanStage[], index: number, step: -1 | 1): PlanStage[] {
  const moved = stages[index]
  const target = index + step
  if (!moved || target < 0 || target >= stages.length) return stages
  const result = stages.filter((_, position) => position !== index)
  result.splice(target, 0, moved)
  return result
}

export interface PlanErrors {
  /** By field name: "title", "dueDate". */
  fields: Record<string, string>
  /** By stage key, then by field name. */
  stages: Record<string, Record<string, string>>
  /** Messages that do not belong to one input, for example a circle. */
  general: string[]
}

export function noErrors(): PlanErrors {
  return { fields: {}, stages: {}, general: [] }
}

const PLAN_FIELDS = ['title', 'customer', 'customerContact', 'internalNote', 'startDate', 'dueDate']
const STAGE_FIELDS = ['name', 'team', 'durationDays', 'notBefore', 'dependsOn']

/**
 * The server names a stage by its position ("stages.2.name"). The form uses its key instead, so
 * the message stays with the stage when the person moves it.
 */
export function placeErrors(errors: Record<string, string[]>, sent: Plan): PlanErrors {
  const placed = noErrors()
  for (const [path, messages] of Object.entries(errors)) {
    const message = messages.join(' ')
    const [root = '', position, field = ''] = path.split('.')
    const stage = root === 'stages' ? sent.stages[Number(position)] : undefined
    if (stage && STAGE_FIELDS.includes(field)) (placed.stages[stage.key] ??= {})[field] = message
    else if (PLAN_FIELDS.includes(path)) placed.fields[path] = message
    else placed.general.push(message)
  }
  return placed
}

/** "Cutting, Painting", or "nothing". */
export function stageNames(plan: Plan, keys: string[]): string {
  const names = plan.stages.filter(stage => keys.includes(stage.key)).map(stage => stage.name || 'unnamed stage')
  return names.join(', ') || 'nothing'
}
