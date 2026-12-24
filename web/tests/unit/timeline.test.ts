import { describe, expect, it } from 'vitest'
import { assignLanes, boardAxis, DAY_WIDTH, dayToX, datedStages, delayForFinish, drawnBox, followersOf, laneCount, proposalFor, spanBox, stageAfterKey, xToDay } from '~/utils/timeline'
import { exampleOrder, stage, TODAY } from '../fixtures'

describe('axis', () => {
  it('starts on a Monday and contains every date of the orders', () => {
    const axis = boardAxis([exampleOrder({ dueDate: '2026-05-20' })], TODAY, [])
    expect(axis.first).toBe('2026-02-23')
    expect(axis.days.at(-1)?.day.localeCompare('2026-05-20')).toBe(1)
  })

  it('marks weekends and holidays as closed', () => {
    const axis = boardAxis([], TODAY, ['2026-03-05'])
    const closed = axis.days.filter(day => day.closed && day.day >= '2026-03-02' && day.day <= '2026-03-08')
    expect(closed.map(day => day.day)).toEqual(['2026-03-05', '2026-03-07', '2026-03-08'])
  })

  it('draws a limited range even when one date is far away', () => {
    const far = exampleOrder({ dueDate: '2126-03-11', stages: [
      stage({ id: 1, name: 'Old', start: '1926-03-02', finish: '2026-03-04' }),
      stage({ id: 2, name: 'Far', start: '2126-03-02', finish: '2126-03-04' }),
    ] })
    const axis = boardAxis([far], TODAY, [])
    expect(axis.days.length).toBeLessThan(6.1 * 366)
    expect(axis.first <= TODAY && axis.last >= TODAY).toBe(true)

    const [old, next] = datedStages(far.stages).map(item => drawnBox(item.start, item.finish, axis))
    expect(old).toEqual({ x: 0, width: dayToX('2026-03-05', axis.first) })
    expect(next).toEqual({ x: axis.width - DAY_WIDTH, width: DAY_WIDTH })
  })

  it('keeps the bars of a two-year-old order apart', () => {
    const old = exampleOrder({ dueDate: '2024-03-20', stages: [
      stage({ id: 1, name: 'First', start: '2024-03-04', finish: '2024-03-05' }),
      stage({ id: 2, name: 'Second', start: '2024-03-06', finish: '2024-03-07' }),
    ] })
    const axis = boardAxis([old], TODAY, [])
    const [first, second] = datedStages(old.stages).map(item => drawnBox(item.start, item.finish, axis))
    expect(second!.x).toBe(first!.x + first!.width)
  })

  it('turns days into pixels and back', () => {
    expect(xToDay(dayToX('2026-03-12', '2026-03-02'), '2026-03-02')).toBe('2026-03-12')
    expect(spanBox('2026-03-04', '2026-03-05', '2026-03-02')).toEqual({ x: 2 * DAY_WIDTH, width: 2 * DAY_WIDTH })
  })
})

describe('lanes', () => {
  it('puts parallel stages on separate lanes and keeps a chain on one', () => {
    const lanes = assignLanes(datedStages(exampleOrder().stages))
    expect(lanes.get(12)).not.toBe(lanes.get(13))
    expect(lanes.get(14)).toBe(lanes.get(12))
    expect(laneCount(lanes)).toBe(2)
  })

  it('never puts two stages that share a day on one lane', () => {
    const stages = datedStages([
      stage({ id: 1, name: 'A', start: '2026-03-02', finish: '2026-03-04' }),
      stage({ id: 2, name: 'B', start: '2026-03-04', finish: '2026-03-05', dependsOn: [1] }),
      stage({ id: 3, name: 'C', start: '2026-03-03', finish: '2026-03-03' }),
    ])
    const lanes = assignLanes(stages)
    for (const a of stages) {
      for (const b of stages.filter(other => other.id !== a.id)) {
        const shareADay = a.start <= b.finish && b.start <= a.finish
        expect(shareADay && lanes.get(a.id) === lanes.get(b.id)).toBe(false)
      }
    }
    expect(laneCount(lanes)).toBe(2)
  })

  it('leaves out stages without dates', () => {
    expect(datedStages([stage({ id: 1, name: 'A', start: null, finish: null })])).toEqual([])
  })
})

it('finds direct and indirect followers', () => {
  expect(followersOf(12, exampleOrder().stages)).toEqual(new Set([14, 15]))
})

describe('delay from a dropped edge', () => {
  const cutting = { start: '2026-03-04', durationDays: 2 }

  it('counts working days after the planned finish', () => {
    expect(delayForFinish(cutting, '2026-03-09', [])).toBe(2)
  })

  it('snaps a closed day to the next working day', () => {
    expect(delayForFinish(cutting, '2026-03-07', [])).toBe(2)
  })

  it('stays between 0 and 60', () => {
    expect(delayForFinish(cutting, '2026-03-01', [])).toBe(0)
    expect(delayForFinish(cutting, '2026-12-01', [])).toBe(60)
  })
})

describe('what a drop on the board asks for', () => {
  const [, cutting, , painting] = datedStages(exampleOrder().stages)

  it('a later finish of a started stage is a delay', () => {
    expect(proposalFor(cutting!, '2026-03-09', [])).toEqual({ form: 'delay', days: 2 })
  })

  it('a later start of a waiting stage is a hold, on a working day', () => {
    expect(proposalFor(painting!, '2026-03-14', [])).toEqual({ form: 'hold', until: '2026-03-16' })
  })

  it('nothing happens on the same place, to the left without a hold, or without the right', () => {
    expect(proposalFor(cutting!, '2026-03-05', [])).toBeNull()
    expect(proposalFor(painting!, '2026-03-05', [])).toBeNull()
    expect(proposalFor({ ...cutting!, can: { ...cutting!.can, delay: false } }, '2026-03-09', [])).toBeNull()
  })
})

describe('arrow keys', () => {
  const second = exampleOrder({ id: 2, stages: [
    stage({ id: 21, name: 'Drawing', start: '2026-03-02', finish: '2026-03-03' }),
    stage({ id: 22, name: 'Welding', start: '2026-03-09', finish: '2026-03-10' }),
  ] })
  const rows = [datedStages(exampleOrder().stages), datedStages(second.stages)]

  it('left and right walk along the order and stop at its ends', () => {
    expect(stageAfterKey(rows, 11, 'ArrowRight')).toBe(12)
    expect(stageAfterKey(rows, 11, 'ArrowLeft')).toBe(11)
    expect(stageAfterKey(rows, 15, 'ArrowRight')).toBe(15)
    expect(stageAfterKey(rows, 12, 'End')).toBe(15)
  })

  it('up and down go to the nearest stage in time of the next order', () => {
    expect(stageAfterKey(rows, 15, 'ArrowDown')).toBe(22)
    expect(stageAfterKey(rows, 21, 'ArrowUp')).toBe(11)
    expect(stageAfterKey(rows, 11, 'ArrowUp')).toBe(11)
  })
})

it('keeps the name of a short stage free from the next stage', () => {
  const stages = datedStages([
    stage({ id: 1, name: 'Installation', start: '2026-03-02', finish: '2026-03-02' }),
    stage({ id: 2, name: 'Oil', start: '2026-03-03', finish: '2026-03-06', dependsOn: [1] }),
  ])
  expect(assignLanes(stages).get(2)).toBe(1)
})
