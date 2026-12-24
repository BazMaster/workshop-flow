import { describe, expect, it } from 'vitest'
import { filterFromQuery, filterToQuery } from '~/utils/orders'

describe('the filter in the address of the board', () => {
  it.each([
    [{}, { state: 'active', lateOnly: false, search: '' }],
    [{ state: 'cancelled', late: '1' }, { state: 'cancelled', lateOnly: true, search: '' }],
    [{ search: 'WF-1001' }, { state: 'active', lateOnly: false, search: 'WF-1001' }],
  ] as const)('%o is read and written back', (query, filter) => {
    expect(filterFromQuery(query)).toEqual(filter)
    expect(filterToQuery(filter)).toEqual(query)
  })

  it('ignores what it does not know', () => {
    expect(filterFromQuery({ state: 'deleted', late: 'yes', search: ['a', 'b'] }))
      .toEqual({ state: 'active', lateOnly: false, search: '' })
  })
})
