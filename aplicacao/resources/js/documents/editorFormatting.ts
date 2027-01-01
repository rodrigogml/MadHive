import { isolateHistory } from '@codemirror/commands'
import type { EditorState } from '@codemirror/state'
import type { EditorView } from '@codemirror/view'
import { readerLanguage } from './analysis/language.ts'
import { createLayout } from './analysis/layout.ts'
import type { LayoutEdit, Span } from './analysis/types'
import { editorOffset, insertedText, originalOffset } from './editorLineEndings.ts'
import { mappedSelection } from './editorSplit.ts'

// JSON Lines usa o fim da linha como fronteira de cada registro. Expandir objetos quebraria o formato.
const formats = new Set(['javascript', 'typescript', 'jsx', 'tsx', 'python', 'java', 'php', 'cpp', 'rust',
  'html', 'xml', 'svg', 'xsd', 'css', 'json'])

export function canFormat(name: string) {
  return formats.has(readerLanguage(name) ?? '')
}

export function selectionRanges(state: EditorState): Span[] {
  return state.selection.ranges.filter(r => !r.empty).map(({ from, to }) => ({
    from: originalOffset(state, from), to: originalOffset(state, to),
  }))
}

/**
 * O analisador considera a sintaxe do arquivo completo. Restringir depois as trocas
 * de espaços mantém o contexto de recuo sem tocar nos vizinhos de uma seleção.
 * As faixas vêm ordenadas do CodeMirror, em coordenadas do texto original.
 */
export function formatPreview(source: string, edits: LayoutEdit[], ranges?: Span[]) {
  const changes: LayoutEdit[] = []
  const breaks = /\r\n?|\n/g
  let index = 0
  let local = breaks.exec(source)
  let previous = '\n'
  for (const { from, to, insert } of edits.slice().sort((a, b) => a.from - b.from)) {
    if (ranges) {
      while (ranges[index]?.to <= from) index++
      const range = ranges[index]
      if (!range || from < range.from || to > range.to || to === range.from) continue
    }
    while (local && local.index < from) {
      previous = local[0]
      local = breaks.exec(source)
    }
    const before = source.slice(from, to)
    const existing = before.match(/\r\n?|\n/g) ?? []
    let n = 0
    const value = insert.replace(/\r\n?|\n/g, () => existing[n++] ?? local?.[0] ?? previous)
    if (value !== before) changes.push({ from, to, insert: value })
  }
  return { changes, text: createLayout(source, changes).text }
}

/** Aplica o lote aprovado sem substituir o documento inteiro, preservando posições e marcadores. */
export function applyEdits(view: EditorView, edits: LayoutEdit[]) {
  const { state } = view
  if (state.readOnly || !edits.length) return false
  const changes = state.changes(edits.map(({ from, to, insert }) => ({
    from: editorOffset(state, from), to: editorOffset(state, to), insert,
  })))
  const selection = mappedSelection(state, changes)
  view.dispatch({
    changes, selection,
    annotations: [insertedText.of(edits.map(e => e.insert)), isolateHistory.of('full')],
    userEvent: 'input.replace', filter: false,
  })
  if (selection) view.dispatch({ selection })
  return true
}
