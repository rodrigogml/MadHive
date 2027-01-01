export type SearchOptions = { term: string; caseSensitive: boolean; wholeWord: boolean; regex: boolean }
export type SearchRange = { from: number; to: number }
export type SearchMatch = SearchRange & { insert?: string }
export type SearchResult = { matches: SearchMatch[]; error?: string }

const maxMatches = 50_000
const maxBytes = 4 * 1024 * 1024
const oversized = new RangeError('A substituição excede 4 MiB. Reduza a seleção ou o texto de substituição.')
const word = /[\p{L}\p{M}\p{N}\p{Pc}]/u
const encoder = new TextEncoder()

const normalized = (text: string) => text.replace(/\r\n?/g, '\n')

function expression(options: SearchOptions, replace: boolean) {
  const term = normalized(options.term)
  const query = options.regex ? term : term.replace(/[.*+?^$()|[\]{}\\]/g, '\\$&')
  const pattern = options.wholeWord ? '(?<!' + word.source + ')(?:' + query + ')(?!' + word.source + ')' : query
  const flags = 'gmu' + (options.caseSensitive ? '' : 'i') + (options.regex && replace ? 'd' : '')
  return new RegExp(pattern, flags)
}

/** Só CRLF ocupa duas posições na fonte. O mapa permite reordenar capturas sem perder os terminadores. */
function sourcePositions(source: string, text: string) {
  if (source.length === text.length) return (offset: number) => offset
  const positions = new Uint32Array(text.length + 1)
  let pos = 0
  for (let i = 0; i <= text.length; i++) {
    positions[i] = pos
    pos += source[pos] === '\r' && source[pos + 1] === '\n' ? 2 : 1
  }
  return (offset: number) => positions[offset]
}

function replacementFor(source: string, text: string, template: string, regex: boolean) {
  const position = sourcePositions(source, text)
  let remaining = maxBytes
  let nextBreak = -1
  const lastBreak = text.lastIndexOf('\n')
  // Cada nova quebra segue a linha substituída ou, na última linha, a última quebra do arquivo.
  function separator(from: number) {
    if (nextBreak < from) nextBreak = from > lastBreak ? lastBreak : text.indexOf('\n', from)
    return nextBreak < 0 ? '\n' : source.slice(position(nextBreak), position(nextBreak + 1))
  }

  return (match: RegExpExecArray, start: number) => {
    const from = start + match.index
    let available = remaining
    function capture(offsets?: [number, number]) {
      if (!offsets) return ''
      const from = position(start + offsets[0])
      const to = position(start + offsets[1])
      // Verifica antes da concatenação, inclusive se a mesma captura grande for repetida.
      available -= to - from
      if (available < 0) throw oversized
      return source.slice(from, to)
    }
    function expand(token: string) {
      if (token === '$$') return '$'
      if (token === '\\\\') return '\\'
      if (token === '\\t') return '\t'
      if (token[0] !== '$') return separator(from)
      const indices = match.indices!
      if (token === '$&') return capture(indices[0])
      if (token[1] === '<') {
        const name = token.slice(2, -1)
        return Object.hasOwn(indices.groups ?? {}, name) ? capture(indices.groups![name]) : token
      }
      const number = Number(token.slice(1))
      if (number > 0 && number < indices.length) return capture(indices[number])
      const first = Number(token[1])
      if (token.length === 3 && first > 0 && first < indices.length) return capture(indices[first]) + token[2]
      return token
    }

    // Como no editor, um CR e um LF que ficaram lado a lado ainda representam duas quebras.
    let afterCR = -1
    const insert = regex
      ? template.replace(/\$(?:[&$]|\d{1,2}|<[^>]+>)|\\[\\nt]|\r\n?|\n/g, (token, offset) => {
        const part = expand(token)
        const followsCR = offset === afterCR
        if (part.endsWith('\r') || (!part && followsCR)) afterCR = offset + token.length
        return followsCR && part.startsWith('\n') ? '\r' + part : part
      })
      : template.replace(/\r\n?|\n/g, () => separator(from))
    remaining -= encoder.encode(insert).length
    if (remaining < 0) throw oversized
    return insert
  }
}

/** Impede que o recorte da seleção transforme parte de uma palavra em uma palavra inteira. */
function partialWord(text: string, from: number, to: number, range: SearchRange) {
  return (from === range.from && /[\p{L}\p{M}\p{N}\p{Pc}]$/u.test(text.slice(Math.max(0, from - 2), from)))
    || (to === range.to && /^[\p{L}\p{M}\p{N}\p{Pc}]/u.test(text.slice(to, to + 2)))
}

/**
 * Busca sobre LF com posições UTF-16 do CodeMirror. Cada seleção é um trecho independente.
 * A entrada e os textos de substituição conservam as quebras originais. Uma falha descarta
 * o lote inteiro. Execute expressões regulares somente no worker de searchDocument.
 */
export function scanMatches(
  source: string, options: SearchOptions, ranges?: SearchRange[], replacement?: string,
): SearchResult {
  if (!options.term) return { matches: [] }
  const text = normalized(source)
  const matches: SearchMatch[] = []
  try {
    const query = expression(options, replacement !== undefined)
    const replace = replacement === undefined ? undefined : replacementFor(source, text, replacement, options.regex)
    let previousEnd = 0
    for (const range of ranges ?? [{ from: 0, to: text.length }]) {
      const { from: start, to: end } = range
      if (!Number.isInteger(start) || !Number.isInteger(end) || start < previousEnd || end < start || end > text.length) {
        return { matches: [], error: 'Seleção inválida. Selecione o trecho novamente.' }
      }
      previousEnd = end
      // matchAll avança um ponto de código mesmo quando a correspondência é vazia.
      for (const found of text.slice(start, end).matchAll(query)) {
        const from = start + found.index
        const to = from + found[0].length
        if (options.wholeWord && partialWord(text, from, to, range)) continue
        if (from === to && matches.at(-1)?.from === from) continue
        if (matches.length >= maxMatches) {
          return { matches: [], error: 'Mais de 50.000 ocorrências. Refine a busca ou limite à seleção.' }
        }
        matches.push(replace ? { from, to, insert: replace(found, start) } : { from, to })
      }
    }
    return { matches }
  } catch (error) {
    return { matches: [], error: error === oversized ? oversized.message : 'Expressão regular inválida.' }
  }
}
