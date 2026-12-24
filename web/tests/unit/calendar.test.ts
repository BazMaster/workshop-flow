import { describe, expect, it } from 'vitest'
import { addDays, addWorkingDays, daysBetween, formatDayLong, formatMoment, formatSpan, mondayOf, openDayFrom, workingDaysBetween } from '~/utils/calendar'

const HOLIDAYS = ['2026-04-03', '2026-04-06']

describe('day arithmetic', () => {
  it('crosses months, years and a leap day', () => {
    expect(addDays('2026-02-28', 1)).toBe('2026-03-01')
    expect(addDays('2028-02-28', 1)).toBe('2028-02-29')
    expect(addDays('2026-01-01', -1)).toBe('2025-12-31')
  })

  it.each(['America/Los_Angeles', 'Europe/Berlin', 'Pacific/Auckland'])('does not depend on the time zone or summer time (%s)', (zone) => {
    const before = process.env.TZ
    process.env.TZ = zone
    try {
      expect(addDays('2026-03-28', 2)).toBe('2026-03-30')
      expect(daysBetween('2026-03-01', '2026-04-01')).toBe(31)
      expect(daysBetween('2026-10-20', '2026-11-05')).toBe(16)
      expect(formatDayLong('2026-03-12')).toBe('Thu 12 Mar')
    }
    finally {
      if (before === undefined) delete process.env.TZ
      else process.env.TZ = before
    }
  })

  it('finds the Monday of a week, also for a Sunday', () => {
    expect(mondayOf('2026-03-08')).toBe('2026-03-02')
    expect(mondayOf('2026-03-02')).toBe('2026-03-02')
  })
})

describe('working days', () => {
  it('skips weekends and holidays in both directions', () => {
    expect(addWorkingDays('2026-04-02', 1, HOLIDAYS)).toBe('2026-04-07')
    expect(addWorkingDays('2026-04-07', -1, HOLIDAYS)).toBe('2026-04-02')
    expect(openDayFrom('2026-03-07', [])).toBe('2026-03-09')
  })

  it('counts working days between two dates', () => {
    expect(workingDaysBetween('2026-03-05', '2026-03-09', [])).toBe(2)
    expect(workingDaysBetween('2026-03-09', '2026-03-05', [])).toBe(-2)
    expect(workingDaysBetween('2026-04-02', '2026-04-07', HOLIDAYS)).toBe(1)
  })
})

it('writes a one-day stage as one date', () => {
  expect(formatSpan('2026-03-10', '2026-03-10')).toBe('Tue 10 Mar')
  expect(formatSpan('2026-03-04', '2026-03-05')).toBe('Wed 4 Mar – Thu 5 Mar')
  expect(formatSpan(null, null)).toBe('No dates')
})

describe('moments', () => {
  it('are shown in the time zone of the workshop, not of the reader', () => {
    expect(formatMoment('2026-12-23T23:51:00Z', 'UTC')).toBe('23 Dec, 23:51')
    expect(formatMoment('2026-12-23T23:51:00Z', 'Europe/Berlin')).toBe('24 Dec, 00:51')
  })
})
