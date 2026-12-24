import { expect, it } from 'vitest'
import { describeClosedDayChange, openedText } from '~/utils/closedDays'

const change = { id: 1, action: 'closed', actor: 'Mia Hart', name: null, createdAt: '2026-03-01T09:00:00Z' } as const

it('names every closed day: days in a row become one span, also over a weekend', () => {
  const days = ['2026-08-06', '2026-08-07', '2026-08-10', '2026-08-12']
  expect(describeClosedDayChange({ ...change, days }))
    .toBe('Mia Hart closed Thu 6 Aug 2026 – Mon 10 Aug 2026, Wed 12 Aug 2026 (4 days)')
})

it('does not promise work on a Saturday that is removed from the list', () => {
  expect(openedText('2026-12-26')).toContain('closed on weekends anyway')
  expect(openedText('2026-12-25')).toBe('Fri 25 Dec 2026 is a working day again.')
})
