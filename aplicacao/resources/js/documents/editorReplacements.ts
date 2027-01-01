import { isolateHistory } from '@codemirror/commands'
import { EditorSelection, StateEffect, StateField, type EditorState } from '@codemirror/state'
import { Decoration, EditorView } from '@codemirror/view'
import { insertedText } from './editorLineEndings.ts'
import type { SearchMatch, SearchRange } from './editorSearch.ts'

export const markResults = StateEffect.define<readonly SearchRange[]>()
const hit = Decoration.mark({ class: 'cm-search-hit' })

export const searchHighlights = StateField.define({
  create: () => Decoration.none,
  update(previous, tr) {
    for (const effect of tr.effects) {
      if (effect.is(markResults)) {
        return Decoration.set(effect.value.filter(item => item.from < item.to).map(item => hit.range(item.from, item.to)))
      }
    }
    return tr.docChanged ? Decoration.none : previous
  },
  provide: field => EditorView.decorations.from(field),
})

/** Uma única alteração de histórico, sem reutilizar os terminadores de outro resultado do lote. */
export function replaceMatches(state: EditorState, matches: SearchMatch[]) {
  if (state.readOnly || !matches.length || matches.some(match => match.insert === undefined)) return
  const changes = matches.map(({ from, to, insert }) => ({ from, to, insert: insert! }))
  return state.update({
    changes, annotations: [insertedText.of(changes.map(item => item.insert)), isolateHistory.of('full')],
    selection: EditorSelection.cursor(changes[0].from + state.toText(changes[0].insert).length),
    userEvent: 'input.replace', scrollIntoView: true,
  })
}
