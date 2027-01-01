import test from 'node:test'
import assert from 'node:assert/strict'
import { EditorState } from '@codemirror/state'
import { history, undo, redo, undoDepth, insertNewline, moveLineDown } from '@codemirror/commands'
import {
  editorLineEnding, editorLineEndings, editorOffset, editorText, lineEnding, originalOffset, pastedText,
} from '../../resources/js/documents/editorLineEndings.ts'

function editor(text) {
  const target = {
    state: EditorState.create({ doc: text, extensions: [editorLineEndings(text), history()] }),
    dispatch(transaction) { target.state = transaction.state },
    update(spec) { target.dispatch(target.state.update(spec)) },
  }
  return target
}

test('Editor preserva a fonte e mapeia offsets UTF-16 nos dois sentidos, inclusive no interior de CRLF', () => {
  for (const source of ['', 'uma linha', '\n\n', '\r\r', '\r\n\r\n', '🐝\r\n\n中\rA\r\nb', '\r\n\r\np\r\n']) {
    const { state } = editor(source)
    assert.equal(editorText(state), source)
    for (let i = 0; i <= state.doc.length; i++) {
      const offset = originalOffset(state, i)
      assert.equal(editorOffset(state, offset), i)
      assert.equal(state.doc.sliceString(0, i), source.slice(0, offset).replace(/\r\n?/g, '\n'))
    }
    for (const breakAt of source.matchAll(/\r\n/g)) {
      assert.equal(editorOffset(state, breakAt.index + 1), editorOffset(state, breakAt.index))
    }
    assert.equal(editorOffset(state, -10), 0)
    assert.equal(editorOffset(state, source.length + 10), state.doc.length)
  }
})

test('Enter segue a linha em edição e a última quebra no fim do arquivo', () => {
  const target = editor('a\r\nb\rc\nd')
  assert.deepEqual([1, 2, 3, 4].map(n => lineEnding(target.state, n)), ['CRLF', 'CR', 'LF', undefined])
  for (const pos of [7, 3, 0]) {
    target.update({ selection: { anchor: pos } })
    assert.ok(insertNewline(target))
  }
  assert.equal(editorText(target.state), '\r\na\r\nb\r\rc\nd\n')
  const empty = editor('')
  insertNewline(empty)
  assert.equal(editorText(empty.state), '\n')
})

test('A edição em várias linhas e o histórico preservam os terminadores fora de cada alteração', () => {
  const source = 'a\r\nb\rc\nd\r\ne'
  const target = editor(source)
  target.update({ changes: [{ from: 0, to: 1, insert: 'A' }, { from: 2, to: 5, insert: 'B\nC' }, { from: 7, to: 8 }] })
  assert.equal(editorText(target.state), 'A\r\nB\rC\nde')
  assert.ok(undo(target))
  assert.equal(editorText(target.state), source)
  assert.ok(redo(target))
  assert.equal(editorText(target.state), 'A\r\nB\rC\nde')
})

test('Desfazer e refazer exclusões agrupadas restaura inclusive os tipos das quebras internas', () => {
  const source = 'a\r\nb\rc\nd'
  const target = editor(source)
  for (let i = 6; i > 1; i--) {
    target.update({ changes: { from: i - 1, to: i }, userEvent: 'delete.backward' })
  }
  assert.equal(undoDepth(target.state), 1)
  assert.equal(editorText(target.state), 'ad')
  assert.ok(undo(target))
  assert.equal(editorText(target.state), source)
  assert.ok(redo(target))
  assert.equal(editorText(target.state), 'ad')
})

test('Colar sobre uma seleção multilinha conserva as quebras do texto colado e das linhas restantes', () => {
  const target = editor('a\r\nb\rc\nd')
  const insert = 'A\rB\r\nC\nD'
  target.update({ changes: { from: 2, to: 5, insert }, annotations: pastedText.of(insert), userEvent: 'input.paste' })
  assert.equal(editorText(target.state), 'a\r\n' + insert + '\nd')
  assert.ok(undo(target))
  assert.equal(editorText(target.state), 'a\r\nb\rc\nd')
  assert.ok(redo(target))
  assert.equal(editorText(target.state), 'a\r\n' + insert + '\nd')
})

test('Desfazer restaura as quebras mistas mesmo quando a troca de linhas manteve os tipos nas mesmas posições', () => {
  const source = 'A\r\nB\nC'
  const target = editor(source)
  assert.ok(moveLineDown(target))
  assert.equal(editorText(target.state), 'B\r\nA\nC')
  assert.ok(undo(target))
  assert.equal(editorText(target.state), source)
  assert.ok(redo(target))
  assert.equal(editorText(target.state), 'B\r\nA\nC')
})

test('O indicador de quebra acompanha a aba, a edição e o histórico', () => {
  for (const [source, label] of [
    ['', 'LF'], ['texto', 'LF'], ['a\nb', 'LF'], ['\r\n\r\n', 'CRLF'], ['a\rb\r', 'CR'], ['a\rb\nc', 'Misto'],
  ]) {
    assert.equal(editorLineEnding(editor(source).state), label)
  }
  const target = editor('linha\r\n')
  const pasted = 'fim\n'
  target.update({ changes: { from: 6, insert: pasted }, annotations: pastedText.of(pasted) })
  assert.equal(editorLineEnding(target.state), 'Misto')
  assert.ok(undo(target))
  assert.equal(editorLineEnding(target.state), 'CRLF')
  assert.ok(redo(target))
  assert.equal(editorLineEnding(target.state), 'Misto')
})
