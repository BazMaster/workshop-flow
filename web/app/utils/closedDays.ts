import type { ClosedDayChange, Day } from '~/types/api'
import { formatDayLong, isClosed, workingDaysBetween } from '~/utils/calendar'
import { countDays } from '~/utils/labels'

/** "Fri 25 Dec 2026". Closed days are planned for the next year too, so the year matters here. */
export function formatDayWithYear(day: Day): string {
  return `${formatDayLong(day)} ${day.slice(0, 4)}`
}

/** What to say after a day was removed from the list. The settings of v0.1 could name a Saturday, which stays closed. */
export function openedText(day: Day): string {
  return isClosed(day, [])
    ? `${formatDayWithYear(day)} is removed from the list. The workshop is closed on weekends anyway.`
    : `${formatDayWithYear(day)} is a working day again.`
}

/** Days in a row become one span. A weekend between them does not break it. */
function spans(days: Day[]): string[] {
  const runs: [Day, Day][] = []
  for (const day of days) {
    const run = runs.at(-1)
    if (run && workingDaysBetween(run[1], day, []) <= 1) run[1] = day
    else runs.push([day, day])
  }
  return runs.map(([first, last]) => first === last
    ? formatDayWithYear(first)
    : `${formatDayWithYear(first)} – ${formatDayWithYear(last)}`)
}

/** "Nora Alder closed Mon 3 Aug 2026 – Fri 14 Aug 2026 (10 days): Summer break" */
export function describeClosedDayChange({ action, actor, days, name }: ClosedDayChange): string {
  const span = spans(days).join(', ') + (days.length > 1 ? ` (${countDays(days.length)})` : '')
  const what = actor === null
    ? `Taken from the settings file: ${span}`
    : `${actor} ${action === 'closed' ? 'closed' : 'opened'} ${span}`
  return name ? `${what}: ${name}` : what
}
