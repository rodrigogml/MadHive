import {
  countColumn, EditorSelection, findColumn, StateEffect, type EditorState, type SelectionRange, type StateCommand,
} from '@codemirror/state'
import { editorText } from './editorLineEndings.ts'

// Cada cursor participa da pintura e do histórico. Substituir tudo dispensa criar cursores.
export const maxCursors = 1000
export const cursorLimit = StateEffect.define<null>()

function selectRanges({ state, dispatch }: Parameters<StateCommand>[0], ranges: SelectionRange[], main: number) {
  if (ranges.length > maxCursors) {
    dispatch(state.update({ effects: cursorLimit.of(null) }))
    return false
  }
  dispatch(state.update({
    selection: EditorSelection.create(ranges, main), userEvent: 'select.search', scrollIntoView: true,
  }))
  return true
}

/** Seleciona o próximo trecho literal, voltando ao início sem reutilizar uma faixa já marcada. */
function occurrence(skip: boolean): StateCommand {
  return target => {
    const { state } = target
    const { main, ranges, mainIndex } = state.selection
    if (main.empty) {
      const word = state.wordAt(main.head)
      if (!word) return false
      return selectRanges(target, ranges.map(item => item === main ? word : item), mainIndex)
    }
    const term = state.sliceDoc(main.from, main.to)
    const text = state.doc.toString()
    const gaps = ranges.map((item, i) => ({ from: item.to, to: ranges[i + 1]?.from ?? text.length }))
    gaps.push({ from: 0, to: ranges[0].from })
    for (let i = 0; i < gaps.length; i++) {
      const { from, to } = gaps[(i + mainIndex) % gaps.length]
      if (to - from < term.length) continue
      const index = text.slice(from, to).indexOf(term)
      if (index < 0) continue
      const next = EditorSelection.range(from + index, from + index + term.length)
      const others = skip ? ranges.filter(range => range !== main) : ranges
      return selectRanges(target, [...others, next], others.length)
    }
    return false
  }
}

export const nextOccurrence = occurrence(false)
export const skipOccurrence = occurrence(true)

export const allOccurrences: StateCommand = target => {
  const { state } = target
  const { main } = state.selection
  const source = main.empty ? state.wordAt(main.head) : main
  if (!source) return false
  const term = state.sliceDoc(source.from, source.to)
  const text = state.doc.toString()
  const ranges: SelectionRange[] = []
  let primary = 0
  for (let i = text.indexOf(term); i >= 0; i = text.indexOf(term, i + term.length)) {
    if (i <= source.from) primary = ranges.length
    ranges.push(EditorSelection.range(i, i + term.length))
    if (ranges.length > maxCursors) break
  }
  return selectRanges(target, ranges, primary)
}

/** Cria também pelo teclado ou toque o retângulo entre as duas extremidades da seleção. */
export const columnSelection: StateCommand = target => {
  const { state } = target
  const { anchor, head } = state.selection.main
  const start = state.doc.lineAt(anchor), end = state.doc.lineAt(head)
  if (start.number === end.number) return false
  const left = countColumn(start.text, state.tabSize, anchor - start.from)
  const right = countColumn(end.text, state.tabSize, head - end.from)
  const first = Math.min(start.number, end.number)
  const last = Math.max(start.number, end.number)
  const ranges: SelectionRange[] = []
  for (let n = first; n <= Math.min(last, first + maxCursors); n++) {
    const line = state.doc.line(n)
    ranges.push(EditorSelection.range(
      line.from + findColumn(line.text, left, state.tabSize), line.from + findColumn(line.text, right, state.tabSize),
    ))
  }
  return selectRanges(target, ranges, end.number - first)
}

export function clipboardText(text: string, state: EditorState) {
  const selected = state.selection.ranges.filter(range => !range.empty)
  return selected.length ? selected.map(range => editorText(state, range.from, range.to)).join('\n') : text
}
