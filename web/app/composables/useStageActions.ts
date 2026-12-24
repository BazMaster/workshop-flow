import type { Day, Order, Stage } from '~/types/api'
import type { ApiResult } from '~/utils/apiClient'
import { formatDay } from '~/utils/calendar'
import { countDays, TEAM_LABELS } from '~/utils/labels'
import { unlockedStages } from '~/utils/orders'

/**
 * The actions of one stage. `version` is the version the person was looking at.
 *
 * After a conflict the newest order is shown, but the action is never repeated here: the person
 * looks at the new state and decides again.
 */
export function useStageActions() {
  const { accept } = useOrders()
  const { showNotice } = useNotice()

  async function finishAction(
    before: Order,
    request: Promise<ApiResult<{ data: Order }>>,
    done: string,
  ): Promise<ApiResult<{ data: Order }>> {
    const result = await request
    if (result.ok) {
      accept(result.data.data)
      showNotice([done, ...consequences(before, result.data.data)].join(' '))
    }
    else if (result.kind === 'conflict') {
      accept(result.conflict.order)
    }
    return result
  }

  return {
    start: (order: Order, stage: Stage, version: number) => finishAction(
      order, useApi().post(`/api/stages/${stage.id}/start`, { version }), `${stage.name} started.`),

    finish: (order: Order, stage: Stage, version: number) => finishAction(
      order, useApi().post(`/api/stages/${stage.id}/finish`, { version }), `${stage.name} finished.`),

    stepBack: (order: Order, stage: Stage, version: number, reason: string) => finishAction(
      order, useApi().post(`/api/stages/${stage.id}/step-back`, { version, reason }), `${stage.name} moved one step back.`),

    delay: (order: Order, stage: Stage, version: number, days: number, reason: string) => finishAction(
      order, useApi().put(`/api/stages/${stage.id}/delay`, { version, days, reason: reason || null }),
      days === 0 ? `${stage.name}: delay removed.` : `${stage.name}: ${countDays(days)} of delay saved.`),

    hold: (order: Order, stage: Stage, version: number, until: Day | null, reason: string) => finishAction(
      order, useApi().put(`/api/stages/${stage.id}/hold`, { version, until, reason: reason || null }),
      until ? `${stage.name} is on hold until ${formatDay(until)}.` : `${stage.name}: hold removed.`),

    correctDates: (order: Order, stage: Stage, version: number, startedOn: Day, finishedOn: Day | null, reason: string) => finishAction(
      order, useApi().put(`/api/stages/${stage.id}/dates`, { version, startedOn, finishedOn, reason }),
      `${stage.name}: dates corrected.`),
  }
}

/** What else changed: stages that can start now and a new finish date. */
export function consequences(before: Order, after: Order): string[] {
  const unlocked = unlockedStages(before, after).map(stage => `${stage.name} (${TEAM_LABELS[stage.team]})`)
  const oldFinish = before.forecast?.finish
  const newFinish = after.forecast?.finish
  return [
    ...(unlocked.length > 0 ? [`Ready now: ${unlocked.join(', ')}.`] : []),
    ...(after.state === 'completed' ? [`${after.number} is completed.`] : []),
    ...(oldFinish && newFinish && oldFinish !== newFinish
      ? [`Forecast: ${formatDay(oldFinish)} → ${formatDay(newFinish)}.`]
      : []),
  ]
}
