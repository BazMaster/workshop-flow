/**
 * Turns a typed or pasted list into materials: "Hinges 24 pcs", "Board 18 mm 3 sheets", "Bolt M8x40 100".
 *
 * A number in a name can be a size or a colour, so the rule is: take a quantity only from a known place,
 * and ask about everything that can be read in two ways. The person sees the result before it is saved.
 */

export const MAX_LINES = 50
export const MAX_NAME = 120
export const MAX_UNIT = 20

export interface DraftMaterial {
  name: string
  /** As the server wants it: "2.5". Empty when there is no quantity. */
  quantity: string
  unit: string
  /** What the person should check. Null when the line is clear. */
  question: string | null
  /** The line as it was typed. */
  source: string
}

/** Units of a quantity. People paste lists in the language of their supplier. */
const COUNT_UNITS = new Set([
  'pcs', 'pc', 'piece', 'pieces', 'ea', 'sheet', 'sheets', 'set', 'sets', 'pair', 'pairs', 'box', 'boxes', 'roll', 'rolls',
  'pack', 'packs', 'bag', 'bags', 'can', 'cans', 'tube', 'tubes', 'kg', 'g', 'l', 'litre', 'litres', 'liter', 'liters', 'm2', 'm²', 'm3', 'm³',
  'шт', 'штука', 'штуки', 'штук', 'лист', 'листа', 'листов', 'комплект', 'комплекта', 'комплектов', 'компл', 'пара', 'пары', 'пар',
  'коробка', 'коробки', 'коробок', 'рулон', 'рулона', 'рулонов', 'упаковка', 'упаковки', 'упаковок', 'упак', 'уп', 'пачка', 'пачки', 'пачек',
  'мешок', 'мешка', 'мешков', 'банка', 'банки', 'банок', 'кг', 'г', 'л', 'литр', 'литра', 'литров', 'м2', 'м²', 'м3', 'м³',
])
/** Metres can be the quantity of a cable or the length of one board. */
const LENGTH_UNITS = new Set(['m', 'metre', 'metres', 'meter', 'meters', 'м', 'метр', 'метра', 'метров'])
const SIZE_UNITS = new Set(['mm', 'cm', 'мм', 'см', '"', '″', '”', '\'\'', 'inch', 'inches', 'дюйм', 'дюйма', 'дюймов'])

const NUMBER = /^\d+(?:[.,]\d+)?$/
const NUMBER_WITH_UNIT = /^(\d+(?:[.,]\d+)?)([^\d.,/].*)$/
/** 40x60, 1/2", 40x60x2mm. The second "х" is Cyrillic. */
const SIZE = /^\d+(?:[.,]\d+)?(?:[x×х*/]\d+(?:[.,]\d+)?)+\D*$/i
const TIMES = /^[x×х]$/i

const unitOf = (word: string) => word.toLowerCase().replace(/\.$/, '')
const isAmountUnit = (word: string) => COUNT_UNITS.has(unitOf(word)) || LENGTH_UNITS.has(unitOf(word))

interface Amount {
  number: string
  unit: string
  /** The words of the line without this amount. */
  rest: string[]
  /** Set when the amount may be something else. */
  question: string | null
}

const bareNumberQuestion = (number: string) => `Is “${number}” the quantity, or a part of the name?`

/** "24 pcs", "24pcs", "x24" or "24" at the end of the line. */
function amountAtEnd(words: string[]): Amount | null {
  const last = words.at(-1) ?? ''
  const before = words.at(-2) ?? ''
  const askAboutLength = (number: string, unit: string) => LENGTH_UNITS.has(unitOf(unit))
    ? `Is “${number} ${unit}” the quantity, or the length of one piece?`
    : null

  if (isAmountUnit(last) && NUMBER.test(before)) {
    return { number: before, unit: last.replace(/\.$/, ''), rest: words.slice(0, -2), question: askAboutLength(before, last) }
  }

  const [, number = '', unit = ''] = NUMBER_WITH_UNIT.exec(last) ?? []
  if (number && isAmountUnit(unit)) {
    return { number, unit: unit.replace(/\.$/, ''), rest: words.slice(0, -1), question: askAboutLength(number, unit) }
  }

  const times = /^[x×х](\d+)$/i.exec(last)?.[1]
  if (times) return { number: times, unit: '', rest: words.slice(0, -1), question: null }

  if (NUMBER.test(last)) {
    // "Tube 40 x 40" is a size, "Hinges x 24" is a quantity.
    if (TIMES.test(before)) {
      return NUMBER.test(words.at(-3) ?? '') ? null : { number: last, unit: '', rest: words.slice(0, -2), question: null }
    }
    return { number: last, unit: '', rest: words.slice(0, -1), question: bareNumberQuestion(last) }
  }

  return null
}

/** "3 sheets of plywood", "24 x hinges" or "24 hinges". */
function amountAtStart(words: string[]): Amount | null {
  const [first = '', second = ''] = words
  if (!NUMBER.test(first)) return null
  if (COUNT_UNITS.has(unitOf(second))) return { number: first, unit: second.replace(/\.$/, ''), rest: words.slice(2), question: null }
  if (TIMES.test(second) && !NUMBER.test(words[2] ?? '')) return { number: first, unit: '', rest: words.slice(2), question: null }
  if (TIMES.test(second) || SIZE_UNITS.has(unitOf(second))) return null
  return { number: first, unit: '', rest: words.slice(1), question: bareNumberQuestion(first) }
}

/** A number that is neither a quantity nor clearly a size. */
function hasUnclearNumber(words: string[]): boolean {
  return words.some((word, index) => {
    if (!/^\d/.test(word) || SIZE.test(word)) return false
    const [, , unit = ''] = NUMBER_WITH_UNIT.exec(word) ?? []
    const next = words[index + 1] ?? ''
    const isSize = SIZE_UNITS.has(unitOf(unit)) || SIZE_UNITS.has(unitOf(next)) || SIZE.test(next)
      || TIMES.test(next) || TIMES.test(words[index - 1] ?? '')
    return !isSize
  })
}

/** "2,50" becomes "2.5". Null when the server would refuse it. */
export function normalQuantity(text: string): string | null {
  const [, whole = '', part = ''] = /^0*(\d+)(?:[.,](\d+))?$/.exec(text.trim()) ?? []
  const decimals = part.replace(/0+$/, '')
  if (!whole || whole.length > 7 || decimals.length > 3) return null
  const result = decimals ? `${whole}.${decimals}` : whole
  return Number(result) > 0 ? result : null
}

export function parseLine(source: string): DraftMaterial {
  const words = source
    .replace(/\s+/g, ' ').trim()
    // A bullet or a number of the line: "- ", "• ", "3. ", "3) ".
    .replace(/^(?:[-–—•*]|\d{1,3}[.)]) /, '')
    // "Hinges (24 pcs)"
    .replace(/\((\d[^()]*)\)$/, ' $1')
    .split(' ').filter(Boolean)
  const whole = (question: string | null): DraftMaterial => ({ name: words.join(' '), quantity: '', unit: '', question, source })

  const atEnd = amountAtEnd(words)
  const amount = atEnd ?? amountAtStart(words)
  if (!amount) {
    return whole(hasUnclearNumber(words) ? 'There is a number here, but it is not clear whether it is the quantity. Write the quantity if you know it.' : null)
  }

  const { number, unit, rest } = amount
  if (/^[1-9]\d{0,2}[.,]\d{3}$/.test(number)) {
    return whole(`“${number}” can mean ${number.replace(/[.,]/, '')} or ${normalQuantity(number)}. Write the quantity.`)
  }
  if (/^\d{3}$/.test(number) && /^\d{1,3}$/.test(rest.at(-1) ?? '') && amount === atEnd) {
    return whole(`“${rest.at(-1)} ${number}” can be one number or two. Write the quantity.`)
  }
  const quantity = normalQuantity(number)
  if (!quantity) return whole(`“${number}” cannot be a quantity. Write the quantity if you know it.`)

  const name = rest.join(' ').replace(/[\s,;:=–—-]+$/, '')
  if (!name) return { name: '', quantity, unit, question: 'Write the name of the material.', source }

  const second = atEnd ? amountAtStart(rest) : null
  const question = second && second.question === null
    ? 'There are two quantities in this line. Check which one is right.'
    : amount.question
  return { name, quantity, unit, question, source }
}

/** The whole line as the name, for "Paint RAL 9005". */
export function withoutQuantity(draft: DraftMaterial): DraftMaterial {
  return { ...draft, name: draft.source.replace(/\s+/g, ' ').trim(), quantity: '', unit: '', question: null }
}

/** Empty lines are skipped. A list that is too long is not cut silently: nothing is taken. */
export function parseList(text: string): { drafts: DraftMaterial[], problem: string | null } {
  const lines = text.split(/\r\n|\r|\n/).filter(line => line.trim() !== '')
  if (lines.length > MAX_LINES) {
    return { drafts: [], problem: `The list has ${lines.length} lines. Add at most ${MAX_LINES} at once.` }
  }
  const long = lines.findIndex(line => line.trim().length > 2 * MAX_NAME)
  if (long >= 0) {
    return { drafts: [], problem: `Line ${long + 1} is too long. A name has at most ${MAX_NAME} characters.` }
  }
  return { drafts: lines.map(parseLine), problem: null }
}

/** Why the draft cannot be saved yet, or null. */
export function draftProblem(draft: DraftMaterial): string | null {
  if (!draft.name.trim()) return 'Write the name of the material.'
  if (draft.name.trim().length > MAX_NAME) return `The name is too long: at most ${MAX_NAME} characters.`
  if (draft.quantity.trim() && !normalQuantity(draft.quantity)) return 'The quantity is a number above zero, for example 24 or 2.5.'
  if (draft.unit.trim().length > MAX_UNIT) return `The unit is too long: at most ${MAX_UNIT} characters.`
  return null
}

/** What the server gets. */
export function toItem(draft: Pick<DraftMaterial, 'name' | 'quantity' | 'unit'>) {
  return { name: draft.name.trim(), quantity: normalQuantity(draft.quantity), unit: draft.unit.trim() || null }
}
