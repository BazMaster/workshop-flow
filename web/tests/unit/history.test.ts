import { expect, it } from 'vitest'
import { describeEntry } from '~/utils/history'
import { historyEntry } from '../fixtures'

it('says who did what, the values, the reason and the new forecast', () => {
  expect(describeEntry(historyEntry())).toEqual({
    sentence: 'Tom Reed reported a delay for Cutting',
    details: ['Delay: 0 days → 2 days'],
    reason: 'The blade broke',
    forecast: 'Forecast: 10 Mar → 12 Mar',
  })
})

it('never shows a hidden value', () => {
  const text = describeEntry(historyEntry({
    action: 'order.updated', stage: null, reason: null,
    changes: [{ field: 'internalNote', stage: null, from: null, to: null, hidden: true }],
  }))
  expect(text.details).toEqual(['Internal note: changed (hidden for your role)'])
})

it('reads changes of the plan', () => {
  const text = describeEntry(historyEntry({
    action: 'order.updated', stage: null, reason: null, forecastAfter: '2026-03-10',
    changes: [
      { field: 'dueDate', stage: null, from: '2026-03-11', to: '2026-03-13', hidden: false },
      { field: 'durationDays', stage: 'Painting', from: 2, to: 1, hidden: false },
      { field: 'stage', stage: 'Redraw', from: null, to: 'Redraw', hidden: false },
      { field: 'stage', stage: 'Wiring', from: 'Wiring', to: null, hidden: false },
    ],
  }))
  expect(text.details).toEqual([
    'Due date: Wed 11 Mar → Fri 13 Mar',
    'Painting, duration: 2 days → 1 day',
    'Stage added: Redraw',
    'Stage removed: Wiring',
  ])
  expect(text.forecast).toBeNull()
})

it('tells a removed delay and a removed hold from new ones', () => {
  const sentence = (action: 'stage.delayed' | 'stage.held', field: string, to: number | null) =>
    describeEntry(historyEntry({ action, changes: [{ field, stage: 'Cutting', from: 'x', to, hidden: false }] })).sentence
  expect(sentence('stage.delayed', 'delayDays', 0)).toBe('Tom Reed removed the delay of Cutting')
  expect(sentence('stage.held', 'holdUntil', null)).toBe('Tom Reed removed the hold from Cutting')
})
