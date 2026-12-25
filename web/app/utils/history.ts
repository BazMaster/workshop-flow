import type { HistoryChange, HistoryEntry, Team } from '~/types/api'
import { formatDay, formatDayLong } from '~/utils/calendar'
import { countDays, TEAM_LABELS } from '~/utils/labels'

export interface HistoryText {
  /** "Mia Hart reported a delay for Cutting" */
  sentence: string
  /** One line per changed value. */
  details: string[]
  reason: string | null
  /** "Forecast: 10 Mar → 12 Mar", or null when the finish date did not move. */
  forecast: string | null
}

const FIELD_LABELS: Record<string, string> = {
  title: 'Title',
  customer: 'Customer',
  customerContact: 'Customer contact',
  internalNote: 'Internal note',
  startDate: 'Start date',
  dueDate: 'Due date',
  name: 'Name',
  team: 'Team',
  durationDays: 'Duration',
  delayDays: 'Delay',
  notBefore: 'Not before',
  holdUntil: 'On hold until',
  dependsOn: 'Depends on',
  startedOn: 'Started on',
  finishedOn: 'Finished on',
  status: 'Status',
  state: 'State',
  position: 'Position',
  expectedOn: 'Expected on',
  arrivedOn: 'Arrived on',
}

const DAY_COUNT_FIELDS = ['durationDays', 'delayDays']

const VALUE_LABELS: Record<string, string> = {
  todo: 'to do',
  in_progress: 'in progress',
  done: 'done',
  active: 'active',
  completed: 'completed',
  cancelled: 'cancelled',
}

/** "customerContact" becomes "Customer contact", so an unknown field is still readable. */
function fieldLabel(field: string): string {
  const words = field.replace(/([A-Z])/g, ' $1').toLowerCase()
  return FIELD_LABELS[field] ?? words.charAt(0).toUpperCase() + words.slice(1)
}

function formatValue(field: string, value: string | number | null): string {
  if (value === null || value === '') return 'empty'
  if (typeof value === 'number') return DAY_COUNT_FIELDS.includes(field) ? countDays(value) : String(value)
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return formatDayLong(value)
  if (field === 'team') return TEAM_LABELS[value as Team] ?? value
  if (field === 'status' || field === 'state') return VALUE_LABELS[value] ?? value
  return value
}

export function describeChange(change: HistoryChange): string {
  if (change.field === 'stage' && !change.hidden) {
    return change.from === null ? `Stage added: ${change.to}` : `Stage removed: ${change.from}`
  }
  if (change.field === 'material') {
    const where = change.stage ? `${change.stage}: ` : ''
    if (change.from === null) return `${where}${change.to}`
    return change.to === null ? `${where}${change.from}` : `${where}${change.from} → ${change.to}`
  }
  if (change.field === 'startedWithout') return `Not there yet: ${change.to}`
  if (change.item) {
    const label = [change.stage, change.item].filter(Boolean).join(', ')
    // "Hinges: Mon 9 Mar → empty" would be a riddle.
    const day = (value: string | number | null) => value === null ? 'no date' : formatValue(change.field, value)
    return change.field === 'expectedOn' ? `${label}: ${day(change.from)} → ${day(change.to)}` : label
  }
  const label = change.stage ? `${change.stage}, ${fieldLabel(change.field).toLowerCase()}` : fieldLabel(change.field)
  if (change.hidden) return `${label}: changed (hidden for your role)`
  return `${label}: ${formatValue(change.field, change.from)} → ${formatValue(change.field, change.to)}`
}

function describeAction(entry: HistoryEntry): string {
  const stage = entry.stage ?? 'a stage'
  const valueOf = (field: string) => entry.changes.find(change => change.field === field)?.to
  switch (entry.action) {
    case 'order.created': return 'created the order'
    case 'order.updated': return 'changed the plan'
    case 'order.cancelled': return 'cancelled the order'
    case 'order.restored': return 'restored the order'
    case 'stage.started': return `started ${stage}`
    case 'stage.finished': return `finished ${stage}`
    case 'stage.stepped_back': return `moved ${stage} one step back`
    case 'stage.delayed': return valueOf('delayDays') === 0
      ? `removed the delay of ${stage}`
      : `reported a delay for ${stage}`
    case 'stage.held': return valueOf('holdUntil') === null
      ? `removed the hold from ${stage}`
      : `put ${stage} on hold`
    case 'stage.dates_corrected': return `corrected the dates of ${stage}`
    case 'materials.added': return `added materials to ${stage}`
    case 'materials.changed': return `changed a material of ${stage}`
    case 'materials.expected': return entry.changes.every(change => change.to === null)
      ? 'removed the delivery date'
      : 'set the delivery date'
    case 'materials.arrived': return 'marked as arrived'
    case 'materials.arrival_undone': return 'took back “arrived”'
    case 'materials.removed': return `removed a material from ${stage}`
    case 'file.added': return 'added a file'
    case 'file.version_added': return 'added a new version of a file'
  }
}

export function describeEntry(entry: HistoryEntry): HistoryText {
  const { forecastBefore: before, forecastAfter: after } = entry
  return {
    sentence: `${entry.actor.name} ${describeAction(entry)}`,
    // The first entry repeats the whole order, which is already on the page.
    details: entry.action === 'order.created'
      ? []
      : entry.changes
          .map(change => change.stage === entry.stage && !change.item ? { ...change, stage: null } : change)
          .map(describeChange),
    reason: entry.reason,
    forecast: before === after
      ? null
      : `Forecast: ${before ? formatDay(before) : 'none'} → ${after ? formatDay(after) : 'none'}`,
  }
}
