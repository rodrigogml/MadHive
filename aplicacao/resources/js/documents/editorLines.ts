import { isolateHistory } from '@codemirror/commands'
import { getIndentation, IndentContext, indentString } from '@codemirror/language'
import {
  countColumn, EditorSelection, findColumn, type ChangeSpec, type EditorState, type Line, type SelectionRange, type StateCommand,
} from '@codemirror/state'
import { editorLineSeparator, editorText, insertedText } from './editorLineEndings.ts'

type Grouping = 'block' | 'above' | 'below' | 'join' | 'selection'
type Block = { first: Line; last: Line; ranges: SelectionRange[] }
type Edit = { from: number; to: number; insert: string; preserveBreaks?: boolean; select: (range: SelectionRange) => SelectionRange }

/** Move e copia linhas contíguas em bloco. Uma seleção até o início da linha seguinte a deixa de fora. */
function groups({ doc, selection }: EditorState, mode: Grouping) {
  const result: Block[] = []
  for (const range of selection.ranges) {
    let first = doc.lineAt(range.from)
    let last = doc.lineAt(range.empty ? range.to : range.to - 1)
    if (mode === 'above') last = first
    if (mode === 'below') first = last
    if (mode === 'join' && first.number === last.number && last.number < doc.lines) last = doc.line(last.number + 1)
    const previous = result.at(-1)
    if (previous && mode !== 'selection' && first.number <= previous.last.number + Number(mode === 'block')) {
      previous.last = last
      previous.ranges.push(range)
    } else {
      result.push({ first, last, ranges: [range] })
    }
  }
  return result
}

export const selectLine: StateCommand = ({ state, dispatch }) => {
  const blocks = groups(state, 'block')
  const main = blocks.findIndex(block => block.ranges.includes(state.selection.main))
  const ranges = blocks.map(({ first, last }) =>
    EditorSelection.undirectionalRange(first.from, Math.min(last.to + 1, state.doc.length)))
  dispatch(state.update({ selection: EditorSelection.create(ranges, main), userEvent: 'select' }))
  return true
}

function shift(range: SelectionRange, offset: number, limit = Infinity) {
  return EditorSelection.range(Math.min(range.anchor + offset, limit), Math.min(range.head + offset, limit))
}

/** Todas as mudanças usam posições do texto original. Só as seleções acumulam o deslocamento dos blocos anteriores. */
function lineCommand(userEvent: string, mode: Grouping, edit: (state: EditorState, block: Block) => Edit | undefined): StateCommand {
  return ({ state, dispatch }) => {
    if (state.readOnly) return false
    const changes: ChangeSpec[] = [], ranges: SelectionRange[] = [], originals: string[] = []
    let offset = 0
    for (const block of groups(state, mode)) {
      const change = edit(state, block)
      for (const range of block.ranges) ranges.push(shift(change ? change.select(range) : range, offset))
      if (!change) continue
      const { from, to, insert } = change
      const text = state.toText(insert)
      changes.push({ from, to, insert: text })
      offset += text.length - (to - from)
      if (change.preserveBreaks) originals.push(insert)
    }
    if (!changes.length) return false
    const history = isolateHistory.of('full')
    const tr = state.update({
      changes, selection: EditorSelection.create(ranges, state.selection.mainIndex),
      userEvent, scrollIntoView: true, annotations: originals.length ? [history, insertedText.of(originals)] : history,
    })
    dispatch(tr)
    // O histórico usa a primeira seleção após a alteração ao refazer. Mapear
    // só a posição antiga perderia a seleção de um bloco que mudou de lugar.
    dispatch(tr.state.update({ selection: tr.state.selection }))
    return true
  }
}

function move(down: boolean) {
  return lineCommand('move.line', 'block', ({ doc }, { first, last }) => {
    if (down ? last.number === doc.lines : first.number === 1) return
    const neighbor = doc.line(down ? last.number + 1 : first.number - 1)
    const block = doc.sliceString(first.from, last.to)
    // Substituir em uma só faixa conserva as quebras em suas posições, inclusive em arquivos mistos.
    const select = (range: SelectionRange) => shift(range, (neighbor.length + 1) * (down ? 1 : -1), doc.length)
    return down
      ? { from: first.from, to: neighbor.to, insert: neighbor.text + '\n' + block, select }
      : { from: neighbor.from, to: last.to, insert: block + '\n' + neighbor.text, select }
  })
}

export const moveLineUp = move(false)
export const moveLineDown = move(true)

function copy(down: boolean) {
  return lineCommand('input.copyline', 'block', (state, { first, last }) => {
    const insert = editorText(state, first.from, last.to) + editorLineSeparator(state, last.number)
    return {
      from: first.from, to: first.from, insert, preserveBreaks: true,
      select: range => shift(range, down ? last.to - first.from + 1 : 0),
    }
  })
}

export const copyLineUp = copy(false)
export const copyLineDown = copy(true)

export const duplicateSelection = lineCommand('input.duplicate', 'selection', (state, { ranges }) => {
  const { from, to } = ranges[0]
  if (from === to) return
  return { from: to, to, insert: editorText(state, from, to), preserveBreaks: true, select: range => shift(range, to - from) }
})

export const deleteLine = lineCommand('delete.line', 'block', (state, { first, last, ranges }) => {
  const { doc } = state
  if (!doc.length) return
  if (last.number === doc.lines) {
    const from = Math.max(0, first.from - 1)
    return { from, to: last.to, insert: '', select: () => EditorSelection.cursor(from) }
  }
  // Um cursor por bloco evita espalhar as ocorrências removidas pela linha que ficou.
  const { head } = ranges.includes(state.selection.main) ? state.selection.main : ranges[0]
  const line = doc.lineAt(head)
  const column = countColumn(line.text, state.tabSize, head - line.from)
  const offset = findColumn(doc.line(last.number + 1).text, column, state.tabSize)
  return { from: first.from, to: last.to + 1, insert: '', select: () => EditorSelection.cursor(first.from + offset) }
})

export const insertLineAbove = lineCommand('input.line', 'above', (state, { first }) => {
  const indent = indentString(state, new IndentContext(state).lineIndent(first.from))
  return { from: first.from, to: first.from, insert: indent + '\n', select: () => EditorSelection.cursor(first.from + indent.length) }
})

export const insertLineBelow = lineCommand('input.line', 'below', (state, { last }) => {
  const context = new IndentContext(state, { simulateBreak: last.to })
  const width = getIndentation(context, last.to) ?? context.lineIndent(last.from, -1)
  const indent = indentString(state, width)
  return { from: last.to, to: last.to, insert: '\n' + indent, select: () => EditorSelection.cursor(last.to + 1 + indent.length) }
})

export const joinLines = lineCommand('input.join', 'join', ({ doc }, { first, last }) => {
  if (first.number === last.number) return
  const parts = doc.sliceString(first.from, last.to).split(/\n[ \t]*/)
  const ends: number[] = []
  let insert = ''
  for (let i = 0; i < parts.length; i++) {
    const part = i === parts.length - 1 ? parts[i] : parts[i].trimEnd()
    if (part) insert += (insert ? ' ' : '') + part
    ends.push(first.from + insert.length)
  }
  const start = first.from, end = start + insert.length
  return {
    from: start, to: last.to, insert,
    select({ anchor, head }) {
      if (anchor === head) return EditorSelection.cursor(ends[doc.lineAt(anchor).number - first.number])
      return anchor < head ? EditorSelection.range(start, end) : EditorSelection.range(end, start)
    },
  }
})
