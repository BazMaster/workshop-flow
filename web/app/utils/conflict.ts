import type { Plan, PlanStage } from '~/types/api'
import { formatDayLong } from '~/utils/calendar'
import { countDays, TEAM_LABELS } from '~/utils/labels'
import { stageNames } from '~/utils/plan'

/** Compares the text a person has typed with the latest saved plan after a conflict. */

type PlanField = Exclude<keyof Plan, 'stages'>
type StageField = Exclude<keyof PlanStage, 'key'>

const PLAN_FIELDS: Record<PlanField, string> = {
  title: 'Title',
  customer: 'Customer',
  customerContact: 'Customer contact',
  internalNote: 'Internal note',
  startDate: 'Start date',
  dueDate: 'Due date',
}

const STAGE_FIELDS: Record<StageField, string> = {
  name: 'name',
  team: 'team',
  durationDays: 'days',
  notBefore: 'not before',
  dependsOn: 'depends on',
}

interface DifferenceText {
  id: string
  label: string
  mine: string
  latest: string
}

export type Difference = DifferenceText & (
  | { kind: 'field', field: PlanField }
  | { kind: 'stage_field', key: string, field: StageField }
  /** The latest plan has it, the form does not. Saving would remove it. */
  | { kind: 'missing_stage', key: string }
  /** The form has it, the latest plan does not. Saving would add it. */
  | { kind: 'extra_stage', key: string }
  | { kind: 'stage_order' }
)

function dayText(day: string | null): string {
  return day ? formatDayLong(day) : 'empty'
}

function planValue(plan: Plan, field: PlanField): string {
  if (field === 'startDate' || field === 'dueDate') return dayText(plan[field])
  return plan[field] || 'empty'
}

function stageValue(plan: Plan, stage: PlanStage, field: StageField): string {
  switch (field) {
    case 'name': return stage.name || 'empty'
    case 'team': return TEAM_LABELS[stage.team]
    case 'durationDays': return countDays(stage.durationDays)
    case 'notBefore': return dayText(stage.notBefore)
    case 'dependsOn': return stageNames(plan, stage.dependsOn)
  }
}

function sameValue(mine: PlanStage, latest: PlanStage, field: StageField): boolean {
  if (field !== 'dependsOn') return (mine[field] ?? '') === (latest[field] ?? '')
  return [...mine.dependsOn].sort().join() === [...latest.dependsOn].sort().join()
}

export function planDifferences(mine: Plan, latest: Plan): Difference[] {
  const differences: Difference[] = []

  for (const field of Object.keys(PLAN_FIELDS) as PlanField[]) {
    if ((mine[field] ?? '') === (latest[field] ?? '')) continue
    differences.push({
      kind: 'field', field, id: field, label: PLAN_FIELDS[field],
      mine: planValue(mine, field), latest: planValue(latest, field),
    })
  }

  for (const stage of latest.stages) {
    const own = mine.stages.find(({ key }) => key === stage.key)
    if (!own) {
      differences.push({
        kind: 'missing_stage', key: stage.key, id: `${stage.key}.missing`,
        label: `Stage ${stage.name}`, mine: 'not in your form', latest: 'in the plan',
      })
      continue
    }
    for (const field of Object.keys(STAGE_FIELDS) as StageField[]) {
      if (sameValue(own, stage, field)) continue
      differences.push({
        kind: 'stage_field', key: stage.key, field, id: `${stage.key}.${field}`,
        label: `${stage.name}, ${STAGE_FIELDS[field]}`,
        mine: stageValue(mine, own, field), latest: stageValue(latest, stage, field),
      })
    }
  }

  for (const stage of mine.stages) {
    if (latest.stages.some(({ key }) => key === stage.key)) continue
    differences.push({
      kind: 'extra_stage', key: stage.key, id: `${stage.key}.extra`,
      label: `Stage ${stage.name || 'without a name'}`, mine: 'in your form', latest: 'not in the plan',
    })
  }

  const shared = (plan: Plan, other: Plan) => plan.stages
    .filter(({ key }) => other.stages.some(stage => stage.key === key))
  const myOrder = shared(mine, latest)
  const latestOrder = shared(latest, mine)
  if (myOrder.some((stage, index) => stage.key !== latestOrder[index]?.key)) {
    differences.push({
      kind: 'stage_order', id: 'stage_order', label: 'Order of the stages',
      mine: myOrder.map(({ name }) => name).join(', '),
      latest: latestOrder.map(({ name }) => name).join(', '),
    })
  }
  return differences
}

/** Returns the form with one difference replaced by the latest saved value. */
export function takeLatest(mine: Plan, latest: Plan, difference: Difference): Plan {
  switch (difference.kind) {
    case 'field':
      return { ...mine, [difference.field]: latest[difference.field] }
    case 'stage_field': {
      const saved = latest.stages.find(({ key }) => key === difference.key)
      if (!saved) return mine
      return {
        ...mine,
        stages: mine.stages.map(stage => stage.key === difference.key
          ? { ...stage, [difference.field]: saved[difference.field] }
          : stage),
      }
    }
    case 'missing_stage': {
      const position = latest.stages.findIndex(({ key }) => key === difference.key)
      const saved = latest.stages[position]
      if (!saved) return mine
      const stages = [...mine.stages]
      stages.splice(position, 0, { ...saved, dependsOn: [...saved.dependsOn] })
      return { ...mine, stages }
    }
    case 'extra_stage':
      return {
        ...mine,
        stages: mine.stages
          .filter(({ key }) => key !== difference.key)
          .map(stage => ({ ...stage, dependsOn: stage.dependsOn.filter(key => key !== difference.key) })),
      }
    case 'stage_order': {
      const place = (stage: PlanStage) => {
        const index = latest.stages.findIndex(({ key }) => key === stage.key)
        return index === -1 ? latest.stages.length : index
      }
      return { ...mine, stages: [...mine.stages].sort((a, b) => place(a) - place(b)) }
    }
  }
}
