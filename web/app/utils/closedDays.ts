import type { ClosedDayChange, Day } from '~/types/api'
import { formatDayLong } from '~/utils/calendar'
import { countDays } from '~/utils/labels'

/** "Fri 25 Dec 2026". Closed days are planned for the next year too, so the year matters here. */
export function formatDayWithYear(day: Day): string {
  return `${formatDayLong(day)} ${day.slice(0, 4)}`
}

/** "Nora Alder closed Mon 3 Aug 2026 – Fri 14 Aug 2026 (10 days): Summer break" */
export function describeClosedDayChange({ action, actor, days, name }: ClosedDayChange): string {
  const first = days[0] ?? ''
  const last = days.at(-1) ?? first
  const span = first === last
    ? formatDayWithYear(first)
    : `${formatDayWithYear(first)} – ${formatDayWithYear(last)} (${countDays(days.length)})`
  const what = actor === null
    ? `Taken from the settings file: ${span}`
    : `${actor} ${action === 'closed' ? 'closed' : 'opened'} ${span}`
  return name ? `${what}: ${name}` : what
}
