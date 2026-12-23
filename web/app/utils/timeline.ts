import type { Day, Order, Stage } from '~/types/api'
import { addDays, addWorkingDays, daysBetween, isClosed, mondayOf, openDayFrom, weekdayOf, workingDaysBetween } from '~/utils/calendar'

/** Geometry of the board: which day is at which pixel, and which stage is on which line. */

export const DAY_WIDTH = 40
export const LANE_HEIGHT = 30
export const MAX_DELAY_DAYS = 60

/** One far date must not make a board of thousands of days. */
const DRAWN_DAYS_BACK = 365
const DRAWN_DAYS_AHEAD = 3 * 365

export interface AxisDay {
  day: Day
  x: number
  closed: boolean
  monday: boolean
}

export interface Axis {
  first: Day
  last: Day
  width: number
  days: AxisDay[]
  months: { label: Day, x: number, width: number }[]
}

export function dayToX(day: Day, first: Day): number {
  return daysBetween(first, day) * DAY_WIDTH
}

export function xToDay(x: number, first: Day): Day {
  return addDays(first, Math.floor(x / DAY_WIDTH))
}

/** A bar covers its start and finish days completely. */
export function spanBox(start: Day, finish: Day, first: Day): { x: number, width: number } {
  return { x: dayToX(start, first), width: (daysBetween(start, finish) + 1) * DAY_WIDTH }
}

export function axisBetween(first: Day, last: Day, holidays: Day[]): Axis {
  const count = daysBetween(first, last) + 1
  const days = Array.from({ length: count }, (_, index): AxisDay => {
    const day = addDays(first, index)
    return { day, x: index * DAY_WIDTH, closed: isClosed(day, holidays), monday: weekdayOf(day) === 1 }
  })

  const months: Axis['months'] = []
  for (const { day, x } of days) {
    const current = months.at(-1)
    if (current && current.label.slice(0, 7) === day.slice(0, 7)) current.width += DAY_WIDTH
    else months.push({ label: day, x, width: DAY_WIDTH })
  }

  return { first, last, width: count * DAY_WIDTH, days, months }
}

/** The axis starts on a Monday, so small changes of dates do not shift the whole board. */
export function boardAxis(orders: Order[], today: Day, holidays: Day[]): Axis {
  let first = addDays(today, -7)
  let last = addDays(today, 28)
  for (const order of orders) {
    const days = [order.dueDate, ...order.stages.flatMap(stage => [stage.start, stage.finish])]
    for (const day of days) {
      if (day && day < first) first = day
      if (day && day > last) last = day
    }
  }
  const earliest = addDays(today, -DRAWN_DAYS_BACK)
  const latest = addDays(today, DRAWN_DAYS_AHEAD)
  if (first < earliest) first = earliest
  if (last > latest) last = latest
  return axisBetween(mondayOf(first), addDays(mondayOf(last), 13), holidays)
}

/**
 * The part of a bar that is on the axis. A bar completely outside becomes one day at the edge, so
 * it can still be opened. Its label and the dialog always tell the real dates.
 */
export function drawnBox(start: Day, finish: Day, axis: Axis): { x: number, width: number } {
  const inside = (day: Day) => day < axis.first ? axis.first : day > axis.last ? axis.last : day
  return spanBox(inside(start), inside(finish), axis.first)
}

export type DatedStage = Stage & { start: Day, finish: Day }

/** A cancelled order has no dates for the work that was not done. */
export function datedStages(stages: Stage[]): DatedStage[] {
  return stages.filter((stage): stage is DatedStage => stage.start !== null && stage.finish !== null)
}

/** A close estimate for the board font. It avoids measuring hundreds of labels in the browser. */
export function labelWidth(text: string): number {
  return Math.ceil(text.length * 6.1)
}

/** The name goes inside the bar when it fits, otherwise to the right of it. */
export function nameFitsInside(stage: DatedStage): boolean {
  const checkMark = stage.status === 'done' ? 17 : 0
  const { width } = spanBox(stage.start, stage.finish, stage.start)
  return labelWidth(stage.name) + checkMark + 15 <= width
}

/** The last day covered by the bar or by the name next to it. */
function lastCoveredDay(stage: DatedStage): Day {
  if (nameFitsInside(stage)) return stage.finish
  return addDays(stage.finish, Math.ceil((labelWidth(stage.name) + 10) / DAY_WIDTH))
}

/**
 * Puts stages that share a day on separate lanes. The name of a short stage needs a place too,
 * so the next stage goes to another lane instead of covering it. A stage stays on the lane of the stage it
 * depends on when that lane is free, so a chain reads as one line.
 */
export function assignLanes(stages: DatedStage[]): Map<number, number> {
  const lanes = new Map<number, number>()
  const lastDay: Day[] = []
  const byStart = stages
    .map((stage, index) => ({ stage, index }))
    .sort((a, b) => a.stage.start.localeCompare(b.stage.start) || a.index - b.index)

  for (const { stage } of byStart) {
    const isFree = (lane: number) => (lastDay[lane] ?? '') < stage.start
    const preferred = stage.dependsOn
      .map(id => lanes.get(id))
      .filter((lane): lane is number => lane !== undefined && isFree(lane))
      .sort((a, b) => a - b)[0]
    let lane = preferred ?? 0
    while (!isFree(lane)) lane++
    lanes.set(stage.id, lane)
    lastDay[lane] = lastCoveredDay(stage)
  }
  return lanes
}

export function laneCount(lanes: Map<number, number>): number {
  return Math.max(0, ...lanes.values()) + 1
}

/** Everything that directly or through other stages depends on this stage. */
export function followersOf(stageId: number, stages: Stage[]): Set<number> {
  const followers = new Set<number>()
  const queue = [stageId]
  while (queue.length > 0) {
    const current = queue.pop()
    for (const stage of stages) {
      if (current !== undefined && stage.dependsOn.includes(current) && !followers.has(stage.id)) {
        followers.add(stage.id)
        queue.push(stage.id)
      }
    }
  }
  return followers
}

/** The finish of a started stage without any delay. */
export function finishWithoutDelay(stage: Pick<Stage, 'start' | 'durationDays'>, holidays: Day[]): Day | null {
  if (!stage.start) return null
  return addWorkingDays(stage.start, stage.durationDays - 1, holidays)
}

/** The number to put into the delay dialog when the right edge of a bar is dropped on a day. */
export function delayForFinish(stage: Pick<Stage, 'start' | 'durationDays'>, target: Day, holidays: Day[]): number {
  const planned = finishWithoutDelay(stage, holidays)
  if (!planned) return 0
  const days = workingDaysBetween(planned, openDayFrom(target, holidays), holidays)
  return Math.min(MAX_DELAY_DAYS, Math.max(0, days))
}

/** What a drag or a key press on the board asks for. The dialog opens with it, nothing is saved yet. */
export type StageProposal = { form: 'delay', days: number } | { form: 'hold', until: Day }

/**
 * For a stage in progress the target is its new finish, for a stage to do it is its new start.
 * Null means that nothing would change or that the person may not do it.
 */
export function proposalFor(stage: DatedStage, target: Day, holidays: Day[]): StageProposal | null {
  if (stage.status === 'in_progress' && stage.can.delay) {
    const days = delayForFinish(stage, target, holidays)
    return days === stage.delayDays ? null : { form: 'delay', days }
  }
  if (stage.status === 'todo' && stage.can.hold) {
    const until = openDayFrom(target, holidays)
    // An earlier start is possible only by moving an existing hold.
    const possible = until > stage.start || (until < stage.start && stage.holdUntil !== null)
    return possible ? { form: 'hold', until } : null
  }
  return null
}

/** The date that a drag or a key press moves: the finish of started work, the start of the rest. */
export function movableDay(stage: DatedStage): Day {
  return stage.status === 'in_progress' ? stage.finish : stage.start
}

export type BoardKey = 'ArrowLeft' | 'ArrowRight' | 'ArrowUp' | 'ArrowDown' | 'Home' | 'End'

/** The stage that gets the focus after an arrow key. Rows are orders from top to bottom. */
export function stageAfterKey(rows: DatedStage[][], currentId: number, key: BoardKey): number {
  const sorted = rows
    .map(stages => [...stages].sort((a, b) => a.start.localeCompare(b.start) || a.id - b.id))
    .filter(stages => stages.length > 0)
  const rowIndex = sorted.findIndex(stages => stages.some(stage => stage.id === currentId))
  const row = sorted[rowIndex]
  const position = row?.findIndex(stage => stage.id === currentId) ?? -1
  const current = row?.[position]
  if (!row || !current) return sorted[0]?.[0]?.id ?? currentId

  if (key === 'Home') return row[0]?.id ?? currentId
  if (key === 'End') return row.at(-1)?.id ?? currentId
  if (key === 'ArrowLeft') return row[Math.max(0, position - 1)]?.id ?? currentId
  if (key === 'ArrowRight') return row[position + 1]?.id ?? currentId

  const target = sorted[rowIndex + (key === 'ArrowUp' ? -1 : 1)]
  if (!target) return currentId
  const distance = (stage: DatedStage) => Math.abs(daysBetween(stage.start, current.start))
  return target.reduce((best, stage) => distance(stage) < distance(best) ? stage : best).id
}
