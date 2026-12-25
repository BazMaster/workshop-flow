import { describe, expect, it } from 'vitest'
import { draftProblem, normalQuantity, parseLine, parseList, toItem, withoutQuantity } from '~/utils/materialList'

const read = (line: string) => {
  const { name, quantity, unit } = parseLine(line)
  return [name, quantity, unit]
}

describe('clear lines', () => {
  it.each([
    ['Hinges 24 pcs', ['Hinges', '24', 'pcs']],
    ['Петли 24 шт', ['Петли', '24', 'шт']],
    ['Петли 24 шт.', ['Петли', '24', 'шт']],
    ['Плита 18 мм 3 листа', ['Плита 18 мм', '3', 'листа']],
    ['Board 18mm - 3 sheets', ['Board 18mm', '3', 'sheets']],
    ['Oak oil 2,5 l', ['Oak oil', '2.5', 'l']],
    ['Oak oil: 2.50 l', ['Oak oil', '2.5', 'l']],
    ['Glue 0,75kg', ['Glue', '0.75', 'kg']],
    ['Hinges x24', ['Hinges', '24', '']],
    ['Hinges x 24', ['Hinges', '24', '']],
    ['Hinges (24 pcs)', ['Hinges', '24', 'pcs']],
    ['24 x hinges', ['hinges', '24', '']],
    ['3 sheets birch plywood 18 mm', ['birch plywood 18 mm', '3', 'sheets']],
    ['- Drawing pins 2 boxes', ['Drawing pins', '2', 'boxes']],
    ['1. Hinges 24 pcs', ['Hinges', '24', 'pcs']],
    ['  Oak\u00A0board \t 5 pcs ', ['Oak board', '5', 'pcs']],
    ['Board 2.5 m 3 pcs', ['Board 2.5 m', '3', 'pcs']],
    ['Tube 40x40x2 6 pcs', ['Tube 40x40x2', '6', 'pcs']],
    ['Screw 1/2" 100 pcs', ['Screw 1/2"', '100', 'pcs']],
  ])('%s', (line, expected) => {
    expect(read(line)).toEqual(expected)
    expect(parseLine(line).question).toBeNull()
  })

  it.each(['Clear varnish', 'Pipe 1/2"', 'Pipe 2 "', 'Board 18 mm', 'Board 18mm', 'Tube 40x40', 'Tube 40 x 40', 'Труба 40х40', 'Screw M8x40', 'Труба 2 дюйма'])(
    'a size is a part of the name: %s', (line) => {
      expect(read(line)).toEqual([line, '', ''])
      expect(parseLine(line).question).toBeNull()
    })
})

describe('a line that can be read in two ways is a question, not a guess', () => {
  it.each([
    ['Болт M8x40 100', ['Болт M8x40', '100', '']],
    ['Paint RAL 9005', ['Paint RAL', '9005', '']],
    ['24 hinges', ['hinges', '24', '']],
    ['Cable 5 m', ['Cable', '5', 'm']],
    ['3 sheets plywood 5 pcs', ['3 sheets plywood', '5', 'pcs']],
    ['Screws 1.000 pcs', ['Screws 1.000 pcs', '', '']],
    ['Screws 1 000 pcs', ['Screws 1 000 pcs', '', '']],
    ['Paint RAL 9005 matt', ['Paint RAL 9005 matt', '', '']],
    ['Hinges 0 pcs', ['Hinges 0 pcs', '', '']],
    ['24 pcs', ['', '24', 'pcs']],
  ])('%s', (line, expected) => {
    expect(read(line)).toEqual(expected)
    expect(parseLine(line).question).not.toBeNull()
  })

  it('the person can take the number back into the name', () => {
    expect(withoutQuantity(parseLine('Paint  RAL 9005'))).toMatchObject({ name: 'Paint RAL 9005', quantity: '', unit: '', question: null })
  })
})

describe('a list', () => {
  it('skips empty lines and takes every kind of line break', () => {
    const { drafts, problem } = parseList('Hinges 24 pcs\r\n\r\n  \nGlue\rOil 1 l\n')
    expect(drafts.map(draft => draft.name)).toEqual(['Hinges', 'Glue', 'Oil'])
    expect(problem).toBeNull()
  })

  it('is refused as a whole when it is too long', () => {
    expect(parseList(Array(50).fill('a').join('\n')).drafts).toHaveLength(50)
    expect(parseList(Array(51).fill('a').join('\n'))).toEqual({ drafts: [], problem: 'The list has 51 lines. Add at most 50 at once.' })
    expect(parseList(`ok\n${'a'.repeat(300)}`)).toMatchObject({ drafts: [], problem: expect.stringContaining('Line 2 is too long') })
  })
})

describe('before saving', () => {
  it.each([['24', '24'], ['2,50', '2.5'], ['007', '7'], ['0.001', '0.001'], ['0', null], ['0,0', null], ['1.2345', null], ['12345678', null], ['-1', null], ['1e3', null], ['a', null], ['', null]])(
    'the quantity %j is sent as %j', (text, expected) => expect(normalQuantity(text)).toBe(expected))

  it('names the problem of a line', () => {
    const draft = parseLine('Hinges 24 pcs')
    expect(draftProblem(draft)).toBeNull()
    expect(draftProblem({ ...draft, name: ' ' })).toContain('name')
    expect(draftProblem({ ...draft, name: 'a'.repeat(121) })).toContain('at most 120')
    expect(draftProblem({ ...draft, quantity: 'many' })).toContain('above zero')
    expect(draftProblem({ ...draft, unit: 'a'.repeat(21) })).toContain('at most 20')
  })

  it('an empty quantity and unit are sent as "nothing"', () => {
    expect(toItem({ name: ' Glue ', quantity: '', unit: ' ' })).toEqual({ name: 'Glue', quantity: null, unit: null })
  })
})
