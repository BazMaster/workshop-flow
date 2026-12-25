import type { Day, Material, Order, Stage } from '~/types/api'
import { addDays, formatDay, formatDayLong, mondayOf, openDayFrom } from '~/utils/calendar'

/** Texts and lists of the module "materials and deliveries". The dates themselves come from the server. */

export const materialsOf = (stage: Stage): Material[] => stage.materials?.items ?? []

export const missingOf = (stage: Stage): Material[] => materialsOf(stage).filter(item => item.state !== 'arrived')

/** "24 pcs", or an empty text. */
export function amountText({ quantity, unit }: Pick<Material, 'quantity' | 'unit'>): string {
  return [quantity, unit].filter(Boolean).join(' ')
}

/** "Hinges", "Hinges and Glue", "Hinges and 2 more" */
export function nameList(items: Pick<Material, 'name'>[]): string {
  const names = [...new Set(items.map(item => item.name))]
  return names.length <= 2 ? names.join(' and ') : `${names[0]} and ${names.length - 1} more`
}

export function stateText(material: Material, today: Day): string {
  switch (material.state) {
    case 'arrived': return `Arrived ${formatDayLong(material.arrivedOn ?? today)}${material.arrivedBy ? `, ${material.arrivedBy}` : ''}`
    case 'no_date': return 'No date yet'
    case 'late': return `Late, expected ${formatDayLong(material.expectedOn ?? today)}`
    case 'expected': return material.expectedOn === today ? 'Expected today' : `Expected ${formatDayLong(material.expectedOn ?? today)}`
  }
}

/** The materials with the latest date: they decide when the stage can start. */
function lastToCome(stage: Stage): { items: Material[], day: Day } | null {
  const dated = missingOf(stage).filter(item => item.expectedOn !== null)
  const day = dated.map(item => item.expectedOn ?? '').sort().at(-1)
  return day ? { items: dated.filter(item => item.expectedOn === day), day } : null
}

/** "3 of 4 here" */
export function hereText(stage: Stage): string {
  const all = materialsOf(stage).length
  return `${all - missingOf(stage).length} of ${all} here`
}

/** What is still to come, when it does not hold the stage: "Hinges expected Mon 9 Mar. No date for Glue" */
export function comingText(stage: Stage, today: Day): string | null {
  const undated = missingOf(stage).filter(item => item.state === 'no_date')
  const last = lastToCome(stage)
  return [
    ...(last ? [`${nameList(last.items)} ${last.day < today ? 'late' : last.day === today ? 'expected today' : `expected ${formatDayLong(last.day)}`}`] : []),
    ...(undated.length > 0 ? [`No date for ${nameList(undated)}`] : []),
  ].join('. ') || null
}

/**
 * Why the stage does not start earlier, to show next to its dates. Null when materials are not the reason:
 * the stage has started, or something else holds it longer.
 */
export function waitText(stage: Stage, today: Day, holidays: Day[]): string | null {
  if (stage.status !== 'todo' || !stage.start) return null
  const undated = missingOf(stage).filter(item => item.state === 'no_date')
  const last = lastToCome(stage)
  const holds = last && stage.start === openDayFrom(last.day < today ? today : last.day, holidays)
  return [
    ...(last && holds
      ? [last.day < today
          ? `Waits for ${nameList(last.items)}, late since ${formatDayLong(last.day)}`
          : `Waits for ${nameList(last.items)} until ${formatDayLong(last.day)}`]
      : []),
    ...(undated.length > 0 ? [`No date for ${nameList(undated)}`] : []),
  ].join('. ') || null
}

export interface Delivery {
  order: Order
  stage: Stage
  material: Material
}

/** What has not arrived yet for work that is not done, in all active orders. */
export function deliveriesOf(orders: Order[]): Delivery[] {
  return orders
    .filter(order => order.state === 'active')
    .flatMap(order => order.stages
      .filter(stage => stage.status !== 'done')
      .flatMap(stage => missingOf(stage).map(material => ({ order, stage, material }))))
}

/** To take back a wrong mark. Tomorrow it is still possible in the order. */
export function arrivedToday(orders: Order[], today: Day): Delivery[] {
  return orders
    .filter(order => order.state === 'active')
    .flatMap(order => order.stages.flatMap(stage => materialsOf(stage)
      .filter(material => material.arrivedOn === today)
      .map(material => ({ order, stage, material }))))
    .sort((a, b) => nameKey(a.material.name).localeCompare(nameKey(b.material.name)) || a.order.id - b.order.id)
}

export type DeliveryGroupName = 'late' | 'no_date' | 'today' | 'week' | 'later'

export interface DeliveryGroup {
  name: DeliveryGroupName
  title: string
  rows: Delivery[]
}

const GROUP_TITLES: [DeliveryGroupName, string][] = [
  ['late', 'Late'],
  ['no_date', 'Without a date'],
  ['today', 'Today'],
  ['week', 'This week'],
  ['later', 'Later'],
]

function groupOf(day: Day | null, today: Day): DeliveryGroupName {
  if (day === null) return 'no_date'
  if (day < today) return 'late'
  if (day === today) return 'today'
  return day <= addDays(mondayOf(today), 6) ? 'week' : 'later'
}

/** "hinges" and "Hinges" are the same thing in one delivery. */
const nameKey = (name: string) => name.trim().toLowerCase()

/** Only groups with rows. The same names stand together; the name that comes first is on top. */
export function deliveryGroups(rows: Delivery[], today: Day): DeliveryGroup[] {
  return GROUP_TITLES.map(([name, title]) => {
    const group = rows.filter(row => groupOf(row.material.expectedOn, today) === name)
    const first = new Map<string, Day>()
    for (const { material } of group) {
      const key = nameKey(material.name)
      const day = material.expectedOn ?? ''
      if (day < (first.get(key) ?? '9999')) first.set(key, day)
    }
    const order = ({ material }: Delivery) => first.get(nameKey(material.name)) ?? ''
    return {
      name,
      title,
      rows: group.sort((a, b) => order(a).localeCompare(order(b))
        || nameKey(a.material.name).localeCompare(nameKey(b.material.name))
        || (a.material.expectedOn ?? '').localeCompare(b.material.expectedOn ?? '')
        || a.order.id - b.order.id || a.material.id - b.material.id),
    }
  }).filter(group => group.rows.length > 0)
}

/**
 * The list for a letter to a supplier. The same name and unit are added together; orders and customers
 * are not named, because they are nobody else's business.
 */
export function supplierList(rows: Delivery[]): string {
  const lines = new Map<string, { name: string, unit: string | null, thousandths: number | null }>()
  for (const { material } of rows) {
    const { name, unit, quantity } = material
    // Without a quantity there is nothing to add, so it stays a line of its own.
    const key = JSON.stringify([nameKey(name), unit?.toLowerCase() ?? null, quantity === null])
    const thousandths = quantity === null ? null : Math.round(Number(quantity) * 1000)
    const line = lines.get(key)
    if (line) line.thousandths = line.thousandths === null || thousandths === null ? null : line.thousandths + thousandths
    else lines.set(key, { name: name.trim(), unit, thousandths })
  }
  return [...lines.values()].map(({ name, unit, thousandths }) => {
    const amount = amountText({ quantity: thousandths === null ? null : String(thousandths / 1000), unit })
    return amount ? `${name}: ${amount}` : name
  }).join('\n')
}

/** The days that people name most often. */
export function quickDays(today: Day): { label: string, day: Day | null }[] {
  return [
    { label: 'Tomorrow', day: addDays(today, 1) },
    { label: 'Monday', day: addDays(mondayOf(today), 7) },
    { label: 'In a week', day: addDays(today, 7) },
    { label: 'Not known', day: null },
  ]
}

export interface DateConsequence {
  orderId: number
  number: string
  dueDate: Day
  finishBefore: Day | null
  finishAfter: Day | null
  lateDays: number
  confirmed: boolean
}

/** "WF-1001: finish 11 Mar → 13 Mar, 2 days late" */
export function consequenceText({ number, finishBefore, finishAfter, lateDays, confirmed }: DateConsequence): string {
  if (!finishBefore || !finishAfter) return `${number}: no dates`
  return [
    finishBefore === finishAfter
      ? `${number}: finish stays ${formatDay(finishAfter)}`
      : `${number}: finish ${formatDay(finishBefore)} → ${formatDay(finishAfter)}`,
    lateDays > 0 ? `${lateDays} ${lateDays === 1 ? 'day' : 'days'} late` : 'on time',
    ...(confirmed ? [] : ['not confirmed']),
  ].join(', ')
}
