import { indentMore } from '@codemirror/commands'
import { getIndentUnit, indentString, indentUnit } from '@codemirror/language'
import { countColumn, EditorSelection, type ChangeSpec, type StateCommand } from '@codemirror/state'

export type Indentation = { mode: 'auto' | 'spaces' | 'tabs'; width: number }

/** A unidade do modo automático vem da fonte original. A largura controla também a exibição das tabulações. */
export function resolvedIndent(preference: Indentation, detected: string) {
  const { mode, width } = preference
  const size = Number.isInteger(width) && width >= 1 && width <= 8 ? width : 4
  if (mode === 'auto' && /^ {1,8}$/.test(detected)) return { unit: detected, width: detected.length }
  const tabs = mode === 'tabs' || (mode === 'auto' && detected === '\t')
  return { unit: tabs ? '\t' : ' '.repeat(size), width: size }
}

/** Tab recua um conjunto de linhas ou avança o cursor até a próxima parada visual. */
export const indentForward: StateCommand = ({ state, dispatch }) => {
  if (state.readOnly) return false
  if (state.selection.ranges.some(range => !range.empty)) return indentMore({ state, dispatch })
  const unit = state.facet(indentUnit)
  const changes = state.changeByRange(({ from }) => {
    const line = state.doc.lineAt(from)
    const insert = unit === '\t' ? unit : unit.slice(countColumn(line.text, state.tabSize, from - line.from) % unit.length)
    return { changes: { from, insert }, range: EditorSelection.cursor(from + insert.length) }
  })
  dispatch(state.update(changes, { userEvent: 'input.indent', scrollIntoView: true }))
  return true
}

/** Remove apenas o primeiro nível, sem converter os demais recuos nem consumir outros espaços Unicode. */
export const indentBackward: StateCommand = ({ state, dispatch }) => {
  if (state.readOnly) return false
  const width = getIndentUnit(state)
  const changes: ChangeSpec[] = []
  let last = 0
  for (const range of state.selection.ranges) {
    for (let pos = range.from; pos === range.from || pos < range.to;) {
      const { number, text, from, to } = state.doc.lineAt(pos)
      pos = to + 1
      if (number === last) continue
      last = number
      let end = 0
      while (end < width && text[end] === ' ') end++
      if (end < width && text[end] === '\t') end++
      if (end) changes.push({ from, to: from + end })
    }
  }
  if (changes.length) dispatch(state.update({ changes, userEvent: 'delete.dedent', scrollIntoView: true }))
  return true
}

/** Converte só o recuo inicial de cada linha, mantendo as colunas visuais e os espaços de alinhamento. */
export const convertIndentation: StateCommand = ({ state, dispatch }) => {
  if (state.readOnly) return false
  const changes: ChangeSpec[] = []
  let from = 0
  for (const text of state.doc.iterLines()) {
    const prefix = /^[ \t]+/.exec(text)?.[0]
    if (prefix) {
      const insert = indentString(state, countColumn(prefix, state.tabSize))
      if (insert !== prefix) changes.push({ from, to: from + prefix.length, insert })
    }
    from += text.length + 1
  }
  if (changes.length) dispatch(state.update({ changes, userEvent: 'indent' }))
  return true
}
