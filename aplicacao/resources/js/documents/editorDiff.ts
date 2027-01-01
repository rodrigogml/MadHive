import { diff } from '@codemirror/merge'

type Chunk = { fromA: number; toA: number; fromB: number; toB: number }
type Piece = { text: string; changed: boolean }
type Line = { number: number; pieces: Piece[]; ending: string; kind: 'removed' | 'added' | '' }
type Row = { left?: Line; right?: Line; chunk?: number; gap?: boolean }

export type EditorDiff = { a: Uint32Array; b: Uint32Array; chunks: Chunk[]; added: number; removed: number }

/**
 * Um símbolo por linha, inclusive o terminador. Assim espaços e recuos não
 * confundem o alinhamento dos blocos. Os limites apontam para o texto bruto.
 */
function tokenize(text: string, dictionary: Map<string, number>) {
  const starts = new Uint32Array(text.length + 1)
  const separator = /\r\n?|\n/g
  const ids = new Uint32Array(text.length)
  let count = 0
  while (starts[count] < text.length) {
    const end = separator.test(text) ? separator.lastIndex : text.length
    const line = text.slice(starts[count], end)
    const id = dictionary.get(line) ?? dictionary.size
    if (id === dictionary.size) dictionary.set(line, id)
    ids[count] = id
    starts[++count] = end
  }
  return { ids: ids.subarray(0, count), starts: starts.slice(0, count + 1) }
}

// Evita manter um vetor de milhões de strings de um caractere para arquivos de linhas curtas.
function encode(ids: Uint32Array, width: number) {
  if (width === 2) {
    for (let i = 0; i < ids.length; i++) ids[i] += 0x10000
  }
  let tokens = ''
  for (let i = 0; i < ids.length; i += 4096) tokens += String.fromCodePoint(...ids.subarray(i, i + 4096))
  return tokens
}

export function compareLines(before: string, after: string): EditorDiff {
  const dictionary = new Map<string, number>()
  const a = tokenize(before, dictionary)
  const b = tokenize(after, dictionary)
  // Um dicionário grande exige duas unidades UTF-16 por símbolo. O algoritmo
  // do CodeMirror não separa pares substitutos ao escolher os limites.
  const width = dictionary.size > 0xd800 ? 2 : 1
  const changes = diff(encode(a.ids, width), encode(b.ids, width), { scanLimit: 2000, timeout: 500 })
  let added = 0, removed = 0
  const chunks = changes.map(({ fromA, toA, fromB, toB }) => {
    removed += (toA - fromA) / width
    added += (toB - fromB) / width
    return { fromA: fromA / width, toA: toA / width, fromB: fromB / width, toB: toB / width }
  })
  return { a: a.starts, b: b.starts, chunks, added, removed }
}

export function restoreChange(result: EditorDiff, before: string, index: number) {
  const { a, b, chunks } = result
  const { fromA, toA, fromB, toB } = chunks[index]
  return { from: b[fromB], to: b[toB], insert: before.slice(a[fromA], a[toA]) }
}

function lineAt(text: string, starts: Uint32Array, index: number, kind: Line['kind']): Line {
  const raw = text.slice(starts[index], starts[index + 1])
  const eol = raw.endsWith('\r\n') ? 'CRLF' : raw.endsWith('\r') ? 'CR' : raw.endsWith('\n') ? 'LF' : ''
  const length = eol === 'CRLF' ? 2 : Number(!!eol)
  return {
    number: index + 1, kind, ending: eol || 'Fim',
    pieces: [{ text: raw.slice(0, raw.length - length), changed: false }],
  }
}

function highlight(text: string, changes: readonly Chunk[], left: boolean) {
  const pieces: Piece[] = []
  let start = 0
  for (const change of changes) {
    const from = left ? change.fromA : change.fromB
    const to = left ? change.toA : change.toB
    if (start < from) pieces.push({ text: text.slice(start, from), changed: false })
    if (from < to) pieces.push({ text: text.slice(from, to), changed: true })
    start = to
  }
  if (start < text.length) pieces.push({ text: text.slice(start), changed: false })
  return pieces
}

/** Mantém palavras e identificadores inteiros e evita tokenizar uma linha minificada sem limite. */
function wordChanges(a: string, b: string): readonly Chunk[] {
  if (a.length + b.length > 24000) return [{ fromA: 0, toA: a.length, fromB: 0, toB: b.length }]
  const ids = new Map<string, number>()
  function words(text: string) {
    const offsets = [0]
    let encoded = ''
    for (const [token] of text.matchAll(/[\p{L}\p{N}\p{M}_]+|\s+|./gu)) {
      if (!ids.has(token)) ids.set(token, ids.size)
      encoded += String.fromCharCode(ids.get(token)!)
      offsets.push(offsets[offsets.length - 1] + token.length)
    }
    return { encoded, offsets }
  }
  const left = words(a), right = words(b)
  return diff(left.encoded, right.encoded, { scanLimit: 200, timeout: 5 }).map(change => ({
    fromA: left.offsets[change.fromA], toA: left.offsets[change.toA],
    fromB: right.offsets[change.fromB], toB: right.offsets[change.toB],
  }))
}

function highlightPair(left: Line, right: Line, words: boolean, spaces: boolean) {
  const a = left.pieces[0].text, b = right.pieces[0].text
  if (!spaces && left.ending === right.ending) left.ending = right.ending = ''
  if (a === b) return
  const changes = words ? wordChanges(a, b) : diff(a, b, { scanLimit: 200, timeout: 5 })
  left.pieces = highlight(a, changes, true)
  right.pieces = highlight(b, changes, false)
}

/**
 * Reúne as alterações pequenas e linhas de contexto sem sobreposição. Lotes
 * grandes mostram um trecho por vez e paginam só a apresentação do trecho.
 */
export function reviewPage(result: EditorDiff, before: string, after: string, index: number, page: number,
  unified: boolean, words = false, spaces = false) {
  const { a, b, chunks } = result
  const together = result.added + result.removed <= 100 && chunks.length <= 16
  const first = together ? 0 : index, last = together ? chunks.length - 1 : index
  const rows: Row[] = []
  let pages = 1
  function context(i: number, j: number) {
    const left = lineAt(before, a, i, '')
    if (!spaces) left.ending = ''
    rows.push({ left, right: { ...left, number: j + 1 } })
  }
  let previous = chunks[first - 1]?.toA ?? 0
  for (let chunk = first; chunk <= last; chunk++) {
    const { fromA, toA, fromB, toB } = chunks[chunk]
    const length = Math.max(toA - fromA, toB - fromB)
    const start = page * 100, end = Math.min(start + 100, length)
    pages = Math.ceil(length / 100)
    if (!start) {
      if (chunk > first && fromA - previous > 6) rows.push({ gap: true })
      for (let i = Math.min(6, fromA - previous); i > 0; i--) context(fromA - i, fromB - i)
    }
    const additions: Row[] = []
    for (let i = start; i < end; i++) {
      const left = fromA + i < toA ? lineAt(before, a, fromA + i, 'removed') : undefined
      const right = fromB + i < toB ? lineAt(after, b, fromB + i, 'added') : undefined
      if (left && right) highlightPair(left, right, words, spaces)
      if (unified) {
        if (left) rows.push({ left, chunk })
        if (right) additions.push({ right, chunk })
      } else rows.push({ left, right, chunk })
    }
    rows.push(...additions)
    if (end === length) {
      const next = chunks[chunk + 1]?.fromA ?? a.length - 1
      previous = Math.min(toA + 6, next)
      for (let i = 0; i < previous - toA; i++) context(toA + i, toB + i)
    }
  }
  return { rows, pages }
}
