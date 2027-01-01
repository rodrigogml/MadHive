import assert from 'node:assert/strict'
import test from 'node:test'
import { history, redo, undo, undoDepth } from '@codemirror/commands'
import { EditorSelection, EditorState } from '@codemirror/state'
import { editorLineEndings, editorText, originalOffset, pastedText } from '../../resources/js/documents/editorLineEndings.ts'
import { markResults, replaceMatches, searchHighlights } from '../../resources/js/documents/editorReplacements.ts'
import { scanMatches } from '../../resources/js/documents/editorSearch.ts'

function editor(text, readOnly = false) {
  const target = {
    state: EditorState.create({
      doc: text, extensions: [editorLineEndings(text), searchHighlights, history(), EditorState.readOnly.of(readOnly)],
    }),
    dispatch(tr) { target.state = tr.state },
  }
  return target
}

test('As marcas acompanham a busca, excluem posições vazias e saem após editar ou fechar', () => {
  const target = editor('uma\nlinha')
  const marks = () => target.state.field(searchHighlights).size
  target.dispatch(target.state.update({ effects: markResults.of([{ from: 0, to: 3 }, { from: 4, to: 4 }]) }))
  assert.equal(marks(), 1)
  target.dispatch(target.state.update({ selection: { anchor: 1 } }))
  assert.equal(marks(), 1)
  target.dispatch(target.state.update({ effects: markResults.of([]) }))
  assert.equal(marks(), 0)
  target.dispatch(target.state.update({ effects: markResults.of([{ from: 4, to: 9 }]) }))
  target.dispatch(target.state.update({ changes: { from: 4, insert: 'outra ' } }))
  assert.equal(marks(), 0)
})

test('Substituir tudo preserva quebras por trecho e restaura bytes e histórico em um passo', () => {
  const source = 'a\r\nb\nc\rd'
  const target = editor(source)
  const result = scanMatches(source, { term: '(\\w)(\\n)', regex: true }, undefined, '$2$1$2')
  const tr = replaceMatches(target.state, result.matches)
  target.dispatch(tr)
  const changed = '\r\na\r\n\nb\n\rc\rd'
  assert.equal(editorText(target.state), changed)
  assert.equal(undoDepth(target.state), 1)
  assert.ok(undo(target))
  assert.equal(editorText(target.state), source)
  assert.ok(redo(target))
  assert.equal(editorText(target.state), changed)
})

test('O lote ignora exclusões adjacentes ao associar os novos terminadores e recusa resultados incompletos', () => {
  const { state } = editor('abc')
  const remove = { from: 0, to: 1, insert: '' }
  assert.equal(replaceMatches(editor('a', true).state, [remove]), undefined)
  assert.equal(replaceMatches(state, []), undefined)
  assert.equal(replaceMatches(state, [remove, { from: 1, to: 3 }]), undefined)
  const tr = replaceMatches(state, [remove, { from: 1, to: 2, insert: '' }, { from: 2, to: 3, insert: 'A\r\nB' }])
  assert.equal(editorText(tr.state), 'A\r\nB')
})

test('A colagem repetida em seleções vizinhas conserva todas as quebras e os deslocamentos no histórico', () => {
  const target = editor('xx')
  target.state = EditorState.create({
    doc: 'xx', extensions: [EditorState.allowMultipleSelections.of(true), history(), editorLineEndings('xx')],
    selection: EditorSelection.create([EditorSelection.range(0, 1), EditorSelection.range(1, 2)], 1),
  })
  const raw = 'a\r\nb\nc'
  target.dispatch(target.state.update({
    ...target.state.replaceSelection(raw), userEvent: 'input.paste', annotations: pastedText.of(raw),
  }))
  assert.equal(editorText(target.state), raw.repeat(2))
  assert.equal(originalOffset(target.state, target.state.selection.main.head), raw.length * 2)
  assert.ok(undo(target))
  assert.equal(editorText(target.state), 'xx')
  assert.equal(originalOffset(target.state, target.state.selection.main.head), 2)
  assert.ok(redo(target))
  assert.equal(editorText(target.state), raw.repeat(2))
  assert.equal(originalOffset(target.state, target.state.selection.main.head), raw.length * 2)
})
