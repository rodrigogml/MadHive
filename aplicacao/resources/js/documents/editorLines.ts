import { isolateHistory } from '@codemirror/commands'
import { getIndentation, IndentContext, indentString } from '@codemirror/language'
import { countColumn, findColumn, type EditorState, type Line, type StateCommand, type TransactionSpec } from '@codemirror/state'
import { editorLineSeparator, editorText, pastedText } from './editorLineEndings.ts'

export { selectLine } from '@codemirror/commands'

type EditLines = (state: EditorState, first: Line, last: Line) => TransactionSpec | undefined

/** A seleção até o início da próxima linha não inclui essa linha. Cada ação é um passo de histórico. */
function lineCommand(userEvent: string, edit: EditLines): StateCommand {
  return ({ state, dispatch }) => {
    if (state.readOnly) return false
    const { from, to, empty } = state.selection.main
    const change = edit(state, state.doc.lineAt(from), state.doc.lineAt(empty ? to : to - 1))
    if (!change) return false
    const tr = state.update(change, { userEvent, scrollIntoView: true, annotations: isolateHistory.of('full') })
    dispatch(tr)
    // O histórico usa a primeira seleção após a alteração ao refazer. Mapear
    // só a posição antiga perderia a seleção de um bloco que mudou de lugar.
    dispatch(tr.state.update({ selection: tr.state.selection }))
    return true
  }
}

function shiftSelection(state: EditorState, offset: number, limit = Infinity) {
  const { anchor, head } = state.selection.main
  return { anchor: Math.min(anchor + offset, limit), head: Math.min(head + offset, limit) }
}

function move(down: boolean) {
  return lineCommand('move.line', (state, first, last) => {
    const { doc } = state
    if (down ? last.number === doc.lines : first.number === 1) return
    const neighbor = doc.line(down ? last.number + 1 : first.number - 1)
    const block = doc.sliceString(first.from, last.to)
    // Substituir em uma só faixa conserva as quebras em suas posições, inclusive em arquivos mistos.
    const changes = down
      ? { from: first.from, to: neighbor.to, insert: neighbor.text + '\n' + block }
      : { from: neighbor.from, to: last.to, insert: block + '\n' + neighbor.text }
    return { changes, selection: shiftSelection(state, (neighbor.length + 1) * (down ? 1 : -1), doc.length) }
  })
}

export const moveLineUp = move(false)
export const moveLineDown = move(true)

function copy(down: boolean) {
  return lineCommand('input.copyline', (state, first, last) => {
    const insert = editorText(state, first.from, last.to) + editorLineSeparator(state, last.number)
    return {
      changes: { from: first.from, insert },
      annotations: pastedText.of(insert),
      selection: shiftSelection(state, down ? last.to - first.from + 1 : 0),
    }
  })
}

export const copyLineUp = copy(false)
export const copyLineDown = copy(true)

export const duplicateSelection = lineCommand('input.duplicate', state => {
  const { from, to } = state.selection.main
  if (from === to) return
  const insert = editorText(state, from, to)
  return { changes: { from: to, insert }, annotations: pastedText.of(insert), selection: shiftSelection(state, to - from) }
})

export const deleteLine = lineCommand('delete.line', (state, first, last) => {
  const { doc } = state
  if (!doc.length) return
  if (last.number === doc.lines) {
    const from = Math.max(0, first.from - 1)
    return { changes: { from, to: last.to }, selection: { anchor: from } }
  }
  const { head } = state.selection.main
  const line = doc.lineAt(head)
  const column = countColumn(line.text, state.tabSize, head - line.from)
  const offset = findColumn(doc.line(last.number + 1).text, column, state.tabSize)
  return { changes: { from: first.from, to: last.to + 1 }, selection: { anchor: first.from + offset } }
})

export const insertLineAbove = lineCommand('input.line', (state, first) => {
  const indent = indentString(state, new IndentContext(state).lineIndent(first.from))
  return { changes: { from: first.from, insert: indent + '\n' }, selection: { anchor: first.from + indent.length } }
})

export const insertLineBelow = lineCommand('input.line', (state, _first, last) => {
  const context = new IndentContext(state, { simulateBreak: last.to })
  const width = getIndentation(context, last.to) ?? context.lineIndent(last.from, -1)
  const indent = indentString(state, width)
  return { changes: { from: last.to, insert: '\n' + indent }, selection: { anchor: last.to + 1 + indent.length } }
})

export const joinLines = lineCommand('input.join', (state, first, last) => {
  if (last.number === first.number) {
    if (last.number === state.doc.lines) return
    last = state.doc.line(last.number + 1)
  }
  const parts = state.doc.sliceString(first.from, last.to).split(/\n[ \t]*/)
  const insert = parts.map((part, i) => i === parts.length - 1 ? part : part.trimEnd()).filter(Boolean).join(' ')
  const { anchor, head } = state.selection.main
  const start = first.from, end = start + insert.length
  const selection = anchor === head ? { anchor: start + parts[0].trimEnd().length }
    : anchor < head ? { anchor: start, head: end } : { anchor: end, head: start }
  return { changes: { from: start, to: last.to, insert }, selection }
})
