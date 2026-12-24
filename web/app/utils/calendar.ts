import type { Day, Moment } from '~/types/api'

/**
 * Day arithmetic on YYYY-MM-DD strings.
 *
 * A day is turned into "days since 1970-01-01" in UTC, so the time zone and the summer time
 * of the browser can never move it.
 *
 * These helpers only place things on the screen and turn a drop on the board into a number of
 * days. The real dates of stages always come from the server.
 */

const MS_PER_DAY = 86_400_000
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as const
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] as const

export function toDayNumber(day: Day): number {
  const [year = 0, month = 1, date = 1] = day.split('-').map(Number)
  return Date.UTC(year, month - 1, date) / MS_PER_DAY
}

export function fromDayNumber(dayNumber: number): Day {
  return new Date(dayNumber * MS_PER_DAY).toISOString().slice(0, 10)
}

export function addDays(day: Day, days: number): Day {
  return fromDayNumber(toDayNumber(day) + days)
}

/** Calendar days from one day to another. Negative when `to` is earlier. */
export function daysBetween(from: Day, to: Day): number {
  return toDayNumber(to) - toDayNumber(from)
}

/** 0 is Sunday, 6 is Saturday. */
export function weekdayOf(day: Day): number {
  return new Date(toDayNumber(day) * MS_PER_DAY).getUTCDay()
}

export function mondayOf(day: Day): Day {
  return addDays(day, -((weekdayOf(day) + 6) % 7))
}

export function isClosed(day: Day, holidays: Day[]): boolean {
  const weekday = weekdayOf(day)
  return weekday === 0 || weekday === 6 || holidays.includes(day)
}

/** The day itself when the workshop is open, otherwise the next open day. */
export function openDayFrom(day: Day, holidays: Day[]): Day {
  let result = day
  while (isClosed(result, holidays)) result = addDays(result, 1)
  return result
}

/** Moves by working days. Zero only moves a closed day to the next open one. */
export function addWorkingDays(day: Day, workingDays: number, holidays: Day[]): Day {
  let result = openDayFrom(day, holidays)
  const step = workingDays < 0 ? -1 : 1
  for (let left = Math.abs(workingDays); left > 0; left--) {
    do {
      result = addDays(result, step)
    } while (isClosed(result, holidays))
  }
  return result
}

/** Working days after `from`, up to and including `to`. Negative when `to` is earlier. */
export function workingDaysBetween(from: Day, to: Day, holidays: Day[]): number {
  if (to < from) return -workingDaysBetween(to, from, holidays)
  let count = 0
  for (let day = addDays(from, 1); day <= to; day = addDays(day, 1)) {
    if (!isClosed(day, holidays)) count++
  }
  return count
}

/** "12 Mar" */
export function formatDay(day: Day): string {
  const [, month = 1, date = 1] = day.split('-').map(Number)
  return `${date} ${MONTHS[month - 1]}`
}

/** "Thu 12 Mar" */
export function formatDayLong(day: Day): string {
  return `${WEEKDAYS[weekdayOf(day)]} ${formatDay(day)}`
}

export function formatMonth(day: Day): string {
  const [year, month = 1] = day.split('-').map(Number)
  return `${MONTHS[month - 1]} ${year}`
}

/** "Wed 9 Dec – Fri 11 Dec", or one date for a one-day stage. */
export function formatSpan(start: Day | null, finish: Day | null): string {
  if (!start) return 'No dates'
  if (!finish) return `From ${formatDayLong(start)}`
  if (start === finish) return formatDayLong(start)
  return `${formatDayLong(start)} – ${formatDayLong(finish)}`
}

/** A moment in the time zone of the workshop, so that history agrees with the days on the board. */
export function formatMoment(moment: Moment, timeZone: string): string {
  return new Date(moment).toLocaleString('en-GB', {
    day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone,
  })
}
