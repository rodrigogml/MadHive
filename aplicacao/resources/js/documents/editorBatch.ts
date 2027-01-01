import { isolateHistory } from '@codemirror/commands'
import {
  countColumn, EditorSelection, findColumn, type ChangeSpec, type EditorState, type StateCommand, type Text,
} from '@codemirror/state'

type Span = { from: number; to: number }
type Edit = (state: EditorState, spans: Span[], changes: ChangeSpec[]) => EditorSelection | void

/** Os cursores vazios só indicam o arquivo inteiro quando não houver texto selecionado. */
function batch(edit: Edit): StateCommand {
  return ({ state, dispatch }) => {
    if (state.readOnly || !state.doc.length) return false
    const selected = state.selection.ranges.filter(range => !range.empty)
    const changes: ChangeSpec[] = []
    const selection = edit(state, selected.length ? selected : [{ from: 0, to: state.doc.length }], changes)
    if (!changes.length) return false
    const tr = state.update({
      changes, selection: selection || undefined, annotations: isolateHistory.of('full'), userEvent: 'input.batch',
    })
    dispatch(tr)
    // Registra a seleção resultante para refazer inclusive transformações que mudam o comprimento.
    dispatch(tr.state.update({ selection: tr.state.selection }))
    return true
  }
}

function convertCase(convert: (text: string) => string) {
  return batch((state, spans, changes) => {
    for (const { from, to } of spans) {
      const text = state.sliceDoc(from, to)
      const insert = convert(text)
      if (text !== insert) changes.push({ from, to, insert })
    }
    const { ranges, mainIndex } = state.selection
    if (ranges.some(range => !range.empty)) return
    // Por exemplo, ß vira SS. Reposiciona os cursores sem converter o mesmo prefixo várias vezes.
    let previous = 0, position = 0
    return EditorSelection.create(ranges.map(({ head }) => {
      position += convert(state.sliceDoc(previous, head)).length
      previous = head
      return EditorSelection.cursor(position)
    }), mainIndex)
  })
}

export const upperCase = convertCase(text => text.toLocaleUpperCase('pt-BR'))
export const lowerCase = convertCase(text => text.toLocaleLowerCase('pt-BR'))

/** Une apenas blocos sobrepostos. Uma seleção encerrada na margem da linha seguinte não a inclui. */
function lineBlocks(doc: Text, spans: Span[]) {
  const blocks: Span[] = []
  for (const span of spans) {
    const from = doc.lineAt(span.from).from
    const to = doc.lineAt(span.to - 1).to
    const previous = blocks.at(-1)
    if (previous && previous.to >= from) previous.to = to
    else blocks.push({ from, to })
  }
  return blocks
}

const collator = new Intl.Collator('pt-BR', { numeric: true })

function sortLines(order: number) {
  return batch((state, spans, changes) => {
    for (const { from, to } of lineBlocks(state.doc, spans)) {
      const text = state.sliceDoc(from, to)
      const insert = text.split('\n').sort((a, b) => order * collator.compare(a, b)).join('\n')
      // O campo editorLineEndings conserva cada terminador na posição original do bloco.
      if (text !== insert) changes.push({ from, to, insert })
    }
    if (!changes.length) return
    const sorted = state.changes(changes).apply(state.doc)
    const { ranges, mainIndex } = state.selection
    return EditorSelection.create(ranges.map(range => {
      const first = state.doc.lineAt(range.from)
      const line = sorted.line(first.number)
      if (range.empty) {
        const column = countColumn(first.text, state.tabSize, range.head - first.from)
        return EditorSelection.cursor(line.from + findColumn(line.text, column, state.tabSize))
      }
      const last = state.doc.lineAt(range.to - 1)
      const end = sorted.line(last.number).to + (range.to > last.to ? 1 : 0)
      return range.anchor < range.head ? EditorSelection.range(line.from, end) : EditorSelection.range(end, line.from)
    }), mainIndex)
  })
}

export const sortAscending = sortLines(1)
export const sortDescending = sortLines(-1)

/** Mantém a primeira ocorrência exata de cada linha e o terminador na borda do bloco. */
export const removeDuplicateLines = batch((state, spans, changes) => {
  for (const { from, to } of lineBlocks(state.doc, spans)) {
    const seen = new Set<string>()
    let repeated: number | undefined
    let start = from
    for (const line of state.doc.iterLines(state.doc.lineAt(from).number, state.doc.lineAt(to).number + 1)) {
      if (seen.has(line)) repeated ??= start
      else {
        if (repeated !== undefined) changes.push({ from: repeated, to: start })
        repeated = undefined
        seen.add(line)
      }
      start += line.length + 1
    }
    if (repeated !== undefined) changes.push({ from: repeated - 1, to })
  }
})

function trimLines(markdown: boolean) {
  return batch((state, spans, changes) => {
    for (const { from, to } of lineBlocks(state.doc, spans)) {
      let start = from
      for (const line of state.doc.iterLines(state.doc.lineAt(from).number, state.doc.lineAt(to).number + 1)) {
        const end = start + line.length
        let length = line.length
        while (line[length - 1] === ' ' || line[length - 1] === '\t') length--
        const hardBreak = markdown && length > 0 && end < state.doc.length && line.endsWith('  ')
        const limit = hardBreak ? end - 2 : end
        if (start + length < limit) changes.push({ from: start + length, to: limit })
        start = end + 1
      }
    }
  })
}

export const trimTrailingSpaces = trimLines(false)
export const trimMarkdownSpaces = trimLines(true)
