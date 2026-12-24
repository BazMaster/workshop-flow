import { describe, expect, it } from 'vitest'
import { planDifferences, takeLatest } from '~/utils/conflict'
import { moveStage, nextStageKey, placeErrors, planFromOrder, removalProblem, stageLock } from '~/utils/plan'
import { exampleOrder } from '../fixtures'

const plan = () => planFromOrder(exampleOrder())

describe('locking rules', () => {
  it('follows the state of the stage', () => {
    const [drawing, cutting, , painting] = exampleOrder().stages
    expect(stageLock(drawing)).toBe('all')
    expect(stageLock(cutting)).toBe('duration_only')
    expect(stageLock(painting)).toBe('none')
    expect(stageLock(undefined)).toBe('none')
  })

  it('refuses to remove a started stage or one that others need', () => {
    const stages = exampleOrder().stages
    expect(removalProblem(plan(), '12', stages[1])).toContain('started')
    expect(removalProblem(plan(), '14', stages[3])).toBe('Assembly depends on this stage.')
    expect(removalProblem(plan(), '15', stages[4])).toBeNull()
  })
})

it('gives a new stage a free key and moves stages inside the list', () => {
  expect(nextStageKey({ ...plan(), stages: [{ ...plan().stages[0]!, key: 'new-1' }] })).toBe('new-2')
  expect(moveStage(plan().stages, 0, 1).map(stage => stage.key).slice(0, 2)).toEqual(['12', '11'])
  expect(moveStage(plan().stages, 0, -1)).toEqual(plan().stages)
})

it('puts server errors next to the stage they belong to', () => {
  const errors = placeErrors({
    'title': ['The title is required.'],
    'stages.2.name': ['The name is required.'],
    'stages': ['Cutting and Painting depend on each other.'],
  }, plan())
  expect(errors.fields.title).toBe('The title is required.')
  expect(errors.stages['13']?.name).toBe('The name is required.')
  expect(errors.general).toEqual(['Cutting and Painting depend on each other.'])
})

describe('comparing the form with the latest plan', () => {
  it('finds nothing in an untouched form', () => {
    expect(planDifferences(plan(), plan())).toEqual([])
  })

  it('lists every difference, also a stage that someone else added', () => {
    const mine = { ...plan(), title: 'My title' }
    const latest = plan()
    latest.stages.push({ key: '16', name: 'Redraw', team: 'design', durationDays: 1, notBefore: null, dependsOn: ['11'] })
    latest.stages[3]!.durationDays = 4
    const differences = planDifferences(mine, latest)
    expect(differences.map(({ label, mine: own, latest: saved }) => [label, own, saved])).toEqual([
      ['Title', 'My title', 'Oak counter with sign'],
      ['Painting, days', '2 days', '4 days'],
      ['Stage Redraw', 'not in your form', 'in the plan'],
    ])
  })

  it('can take the latest value for every kind of difference', () => {
    const latest = plan()
    let mine = plan()
    mine.dueDate = '2026-03-20'
    mine.stages[4]!.dependsOn = ['13']
    mine.stages = moveStage(mine.stages.filter(stage => stage.key !== '14'), 1, 1)
    mine.stages.push({ key: 'new-1', name: 'Packing', team: 'shop', durationDays: 1, notBefore: null, dependsOn: [] })
    expect(new Set(planDifferences(mine, latest).map(({ kind }) => kind)))
      .toEqual(new Set(['field', 'stage_field', 'missing_stage', 'extra_stage', 'stage_order']))
    for (let round = 0; round < 10; round++) {
      const [difference] = planDifferences(mine, latest)
      if (difference) mine = takeLatest(mine, latest, difference)
    }
    expect(mine).toEqual(latest)
  })
})
