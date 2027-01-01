import assert from 'node:assert/strict'
import test from 'node:test'
import { EditorState, EditorSelection, Transaction } from '@codemirror/state'
import { history, isolateHistory, undo, redo, undoDepth } from '@codemirror/commands'
import {
  bookmarkGutter, bookmarks, navigationChanged, navigationCommands, navigationSupport, sharedNavigation,
} from '../../resources/js/documents/editorNavigation.ts'
import { editorLineEndings, editorText, pastedText } from '../../resources/js/documents/editorLineEndings.ts'
import { deleteLine, moveLineDown, moveLineUp } from '../../resources/js/documents/editorLines.ts'
import {
  dispatchEditorTransactions, dispatchMirror, mappedSelection, mirrorChange, splitRatio,
} from '../../resources/js/documents/editorSplit.ts'

function editor(doc = 'ab\ncd\nef\ngh', anchor = 0, extension = []) {
  const target = {
    state: EditorState.create({
      doc, selection: { anchor },
      extensions: [navigationSupport, history(), EditorState.allowMultipleSelections.of(true), editorLineEndings(doc), extension],
    }),
    dispatch(tr) { target.state = tr.state; target.last = tr },
    send(spec) { target.dispatch(target.state.update(spec)) },
    select(anchor, userEvent) { target.send({ selection: { anchor }, userEvent }) },
    head() { return target.state.selection.main.head },
    focus() { target.focused = true },
    run(key) { return navigationCommands.find(cmd => cmd.key === key).run(target) },
    available(key) { return navigationCommands.find(cmd => cmd.key === key).available(target.state) },
  }
  return target
}

test('Os marcadores permitem circular nos dois sentidos, alternar e limpar sem criar edições', () => {
  const view = editor('ab\r\ncd\ref\ngh', 8)
  const clear = navigationCommands.find(cmd => cmd.label === 'Remover todos os marcadores')
  for (const key of ['F2', 'Shift-F2', 'Alt-ArrowLeft', 'Alt-ArrowRight', 'Ctrl-q']) {
    assert.equal(view.available(key), false)
    assert.equal(view.run(key), false)
  }
  assert.equal(clear.run(view), false)
  assert.ok(view.run('Ctrl-F2'))
  assert.ok(navigationChanged(view.last))
  view.select(1)
  assert.equal(navigationChanged(view.last), false)
  view.run('Ctrl-F2')
  assert.deepEqual(bookmarks(view.state), [1, 3])
  assert.ok(view.available('F2'))
  for (const [key, expected] of [['F2', 6], ['F2', 0], ['Shift-F2', 6], ['Shift-F2', 0]]) {
    assert.ok(view.run(key))
    assert.equal(view.head(), expected)
  }
  view.run('Ctrl-F2')
  assert.deepEqual(bookmarks(view.state), [3])
  assert.ok(clear.available(view.state))
  assert.ok(clear.run(view))
  assert.deepEqual(bookmarks(view.state), [])
  assert.equal(editorText(view.state), 'ab\r\ncd\ref\ngh')
  assert.equal(undoDepth(view.state), 0)
})

test('A margem alterna a linha clicada, mesmo quando ela está vazia ou distante do cursor', () => {
  const view = editor('abc\n\nx')
  const line = { from: 4 }
  const startState = view.state
  assert.equal(bookmarkGutter.lineMarker(view, line), null)
  assert.ok(bookmarkGutter.domEventHandlers.click(view, line))
  assert.ok(view.focused)
  assert.equal(view.head(), 0)
  assert.equal(bookmarkGutter.lineMarker(view, line).elementClass, 'cm-bookmark')
  assert.ok(bookmarkGutter.lineMarkerChange({ startState, state: view.state }))
  assert.deepEqual(bookmarks(view.state), [2])
  const blocked = editor('', 0, EditorState.readOnly.of(true))
  assert.equal(bookmarkGutter.domEventHandlers.click(blocked, { from: 0 }), false)
})

test('A marcação acompanha a linha de origem com inserções anteriores, remoções, quebras e edições simultâneas', () => {
  const view = editor()
  for (const anchor of [0, 3, 6, 9]) {
    view.select(anchor)
    view.run('Ctrl-F2')
  }
  view.send({ changes: [{ from: 0, insert: 'antes\n' }, { from: 4, insert: 'x\ny' }, { from: 6, insert: '\n' }] })
  assert.deepEqual(bookmarks(view.state), [2, 3, 6, 7])
  assert.ok(navigationChanged(view.last))
  assert.ok(undo(view))
  assert.deepEqual(bookmarks(view.state), [1, 2, 3, 4])
  view.send({ changes: { from: 0, to: view.state.doc.length, insert: 'um\ndois\ntrês\nquatro' } })
  assert.deepEqual(bookmarks(view.state), [1, 2, 3, 4])
  view.send({ changes: { from: 0, to: 8, insert: '' } })
  assert.deepEqual(bookmarks(view.state), [1, 2])
  view.send({ changes: { from: 0, to: view.state.doc.length, insert: '' } })
  assert.deepEqual(bookmarks(view.state), [1])
  view.send({ changes: [{ from: 0, insert: 'a\n' }] })
  assert.deepEqual(bookmarks(view.state), [2])
  view.send({ changes: [{ from: 2, insert: 'original' }] })
  view.send({ changes: [{ from: 3, insert: 'a' }, { from: 4, insert: 'b' }] })
  assert.deepEqual(bookmarks(view.state), [2])
})

test('Mover blocos e desfazer preservam a identidade das linhas inclusive após alterar os marcadores', () => {
  const view = editor('a\nb\nc\nd\ne\nf', 2)
  view.run('Ctrl-F2')
  view.select(6)
  view.run('Ctrl-F2')
  view.send({ selection: { anchor: 2, head: 5 } })
  assert.ok(moveLineDown(view))
  assert.equal(editorText(view.state), 'a\nd\nb\nc\ne\nf')
  assert.deepEqual(bookmarks(view.state), [2, 3])
  view.select(6)
  view.run('Ctrl-F2')
  assert.ok(undo(view))
  assert.deepEqual(bookmarks(view.state), [2, 3, 4])
  assert.ok(redo(view))
  assert.deepEqual(bookmarks(view.state), [2, 3, 4])
  view.select(2)
  view.run('Ctrl-F2')
  assert.ok(moveLineUp(view))
  assert.deepEqual(bookmarks(view.state), [3, 4])
  view.send({ selection: EditorSelection.create([EditorSelection.cursor(0), EditorSelection.cursor(4)]) })
  assert.ok(moveLineUp(view))
  assert.deepEqual(bookmarks(view.state), [2, 4])
})

test('O histórico ignora passos de digitação, acompanha saltos, avança e bifurca sem editar', () => {
  const view = editor()
  view.select(1, 'select')
  view.select(4, 'select')
  assert.equal(view.available('Alt-ArrowLeft'), false)
  view.select(10, 'select')
  view.select(11, 'select.pointer')
  view.send({ selection: { anchor: 11, head: 9 }, userEvent: 'select.pointer' })
  view.select(8, 'select.search')
  view.select(8)
  assert.ok(view.run('Alt-ArrowLeft'))
  assert.equal(view.head(), 9)
  assert.ok(view.run('Alt-ArrowLeft'))
  assert.equal(view.head(), 10)
  assert.ok(view.run('Alt-ArrowLeft'))
  assert.equal(view.head(), 4)
  assert.equal(view.run('Alt-ArrowLeft'), false)
  assert.ok(view.run('Alt-ArrowRight'))
  assert.equal(view.head(), 10)
  assert.ok(view.run('Alt-ArrowRight'))
  assert.equal(view.head(), 9)
  view.select(3)
  assert.equal(view.run('Alt-ArrowRight'), false)
  assert.equal(undoDepth(view.state), 0)
  assert.equal(view.available('Ctrl-q'), false)
})

test('Voltar à última edição considera o cursor principal, a posição zero e mudanças sem seleção explícita', () => {
  const view = editor()
  view.send({ changes: { from: 0, to: 1, insert: '' }, selection: { anchor: 0 } })
  view.select(8)
  assert.equal(view.available('Ctrl-q'), true)
  assert.ok(view.run('Ctrl-q'))
  assert.equal(view.head(), 0)
  assert.ok(view.run('Alt-ArrowLeft'))
  assert.equal(view.head(), 8)
  view.send({ changes: { from: 1, insert: 'insert' } })
  assert.equal(view.run('Alt-ArrowRight'), false)
  assert.ok(view.run('Ctrl-q'))
  assert.equal(view.head(), 7)
  assert.ok(view.run('Alt-ArrowLeft'))
  assert.equal(view.head(), 14)
  assert.ok(view.run('Alt-ArrowLeft'))
  assert.equal(view.head(), 0)
})

test('Duas vistas compartilham marcadores e última edição, com caminhos e cursores independentes', () => {
  const left = editor()
  const right = editor()
  right.send({ selection: { anchor: 8 }, effects: sharedNavigation(left.state) })
  assert.equal(right.available('Alt-ArrowLeft'), false)
  right.select(9)
  right.run('Alt-ArrowLeft')
  left.run('Ctrl-F2')
  right.send({ effects: sharedNavigation(left.state) })
  assert.deepEqual(bookmarks(right.state), [1])
  assert.equal(right.head(), 8)
  assert.equal(navigationChanged(right.last), false)
  left.send({ changes: { from: 0, insert: '\n' }, selection: { anchor: 1 } })
  right.send({ changes: left.last.changes, effects: sharedNavigation(left.state) })
  assert.deepEqual(bookmarks(right.state), [2])
  assert.equal(right.head(), 9)
  assert.ok(right.run('Alt-ArrowRight'))
  assert.equal(right.head(), 10)
  assert.ok(right.run('Ctrl-q'))
  assert.equal(right.head(), 1)
  assert.equal(left.available('Alt-ArrowLeft'), false)
  assert.equal(left.head(), 1)
})

test('Mover na segunda vista também desloca marcas posteriores ao desfazer pela primeira vista', () => {
  const left = editor(), right = editor()
  right.select(3)
  right.run('Ctrl-F2')
  left.dispatch(mirrorChange(right.last, left.state))
  assert.ok(moveLineDown({
    state: right.state,
    dispatch(tr) {
      right.dispatch(tr)
      dispatchMirror(tr, left)
    },
  }))
  assert.equal(left.head(), 0)
  assert.equal(right.head(), 6)
  assert.deepEqual(bookmarks(left.state), [3])
  left.run('Ctrl-q')
  assert.equal(left.head(), 6)
  left.select(3)
  left.run('Ctrl-F2')
  left.select(6)
  left.run('Ctrl-F2')
  assert.deepEqual(bookmarks(left.state), [2])
  assert.ok(undo(left))
  right.dispatch(mirrorChange(left.last, right.state))
  assert.deepEqual(bookmarks(left.state), [3])
  assert.deepEqual(bookmarks(right.state), [3])
  assert.ok(redo(left))
  assert.deepEqual(bookmarks(left.state), [2])
})

test('Desfazer a união de linhas devolve todas as marcas, mas não restaura as removidas manualmente', () => {
  const view = editor()
  for (const anchor of [0, 3, 6, 9]) {
    view.select(anchor)
    view.run('Ctrl-F2')
  }
  view.send({ changes: { from: 2, to: 9 }, userEvent: 'delete.selection' })
  assert.deepEqual(bookmarks(view.state), [1])
  assert.ok(undo(view))
  assert.deepEqual(bookmarks(view.state), [1, 2, 3, 4])
  assert.ok(redo(view))
  view.run('Ctrl-F2')
  assert.ok(undo(view))
  assert.deepEqual(bookmarks(view.state), [])
  view.send({ changes: { from: 0, to: 2, insert: 'AB' }, userEvent: 'move.line' })
  assert.equal(editorText(view.state), 'AB\ncd\nef\ngh')
})

test('Marcar uma linha recém-criada separa as digitações anterior e posterior sem criar uma edição de texto', () => {
  const view = editor('a')
  view.send({ changes: { from: 1, insert: '\n' }, selection: { anchor: 2 }, userEvent: 'input.type' })
  view.run('Ctrl-F2')
  view.send({ changes: { from: 2, insert: '\n' }, selection: { anchor: 3 }, userEvent: 'input.type' })
  assert.deepEqual(bookmarks(view.state), [3])
  assert.equal(undoDepth(view.state), 2)
  assert.ok(undo(view))
  assert.equal(editorText(view.state), 'a\n')
  assert.deepEqual(bookmarks(view.state), [2])
  assert.ok(undo(view))
  assert.equal(editorText(view.state), 'a')
  assert.deepEqual(bookmarks(view.state), [1])
  assert.ok(view.run('F2'))
})

test('Os trajetos ignoram destinos coincidentes depois de uma remoção e limitam a memória a cem posições', () => {
  const view = editor('x'.repeat(150))
  for (let pos = 1; pos <= 150; pos++) view.select(pos)
  for (let i = 0; i < 100; i++) assert.ok(view.run('Alt-ArrowLeft'))
  assert.equal(view.run('Alt-ArrowLeft'), false)
  assert.equal(view.head(), 50)
  view.select(51)
  view.select(50, 'select')
  view.select(52)
  view.send({ changes: { from: 50, to: 52 } })
  assert.equal(view.run('Alt-ArrowLeft'), false)
})

test('A substituição em outra vista recolhe somente as seleções englobadas, preservando o cursor principal', () => {
  for (const [anchor, head, expected] of [[1, 2, 0], [2, 1, 1]]) {
    const left = editor('abcd\nxyz'), right = editor('abcd\nxyz')
    left.send({ selection: EditorSelection.create([EditorSelection.range(anchor, head), EditorSelection.range(7, 6)], 1) })
    assert.equal(mappedSelection(left.state, left.state.changes({ from: 4, insert: '!' })), undefined)
    right.send({ changes: { from: 0, to: 4, insert: 'x' }, selection: { anchor: 1 } })
    dispatchMirror(right.last, left)
    const { selection } = left.state
    assert.deepEqual(selection.ranges.map(r => [r.anchor, r.head]), [[expected, expected], [4, 3]])
    assert.equal(selection.mainIndex, 1)
    assert.ok(undo(left))
    assert.ok(redo(left))
    assert.ok(left.state.selection.eq(selection))
    assert.ok(deleteLine(left))
    assert.equal(editorText(left.state), '')
    assert.ok(undo(left))
    assert.equal(editorText(left.state), 'x\nxyz')
    assert.ok(left.state.selection.eq(selection))
  }
})

test('Desfazer novamente após refazer um movimento evita que os extremos da seleção se cruzem no histórico', () => {
  const view = editor('abcd\r\nefgh')
  view.update = transactions => { view.state = transactions.at(-1).state }
  view.dispatch = tr => dispatchEditorTransactions([tr], view)
  view.send({ selection: { anchor: 2, head: 1 } })
  view.run('Ctrl-F2')
  assert.ok(moveLineDown(view))
  for (let i = 0; i < 3; i++) {
    assert.ok(undo(view))
    assert.equal(editorText(view.state), 'abcd\r\nefgh')
    assert.deepEqual(bookmarks(view.state), [1])
    assert.ok(view.state.selection.main.from <= view.state.selection.main.to)
    assert.equal(undoDepth(view.state), 0)
    assert.ok(redo(view))
    assert.equal(editorText(view.state), 'efgh\r\nabcd')
    assert.deepEqual(bookmarks(view.state), [2])
    assert.ok(view.state.selection.main.from <= view.state.selection.main.to)
    assert.equal(undoDepth(view.state), 1)
  }
  assert.ok(deleteLine(view))
})

test('A sincronização conserva as quebras, respeita as fronteiras do histórico e não devolve a troca à origem', () => {
  const left = editor(), right = editor()
  right.send({
    changes: { from: 1, insert: '\r\nA\rB' },
    annotations: [pastedText.of('\r\nA\rB'), isolateHistory.of('full')], userEvent: 'input.paste',
  })
  left.dispatch(mirrorChange(right.last, left.state))
  assert.equal(left.last.annotation(isolateHistory), 'full')
  assert.ok(left.last.isUserEvent('input.paste'))
  assert.equal(editorText(left.state), 'a\r\nA\rBb\ncd\nef\ngh')
  assert.equal(mirrorChange(left.last, right.state), undefined)
  assert.equal(undoDepth(left.state), 1)
  right.send({ changes: { from: 0, insert: 'abc' }, annotations: Transaction.addToHistory.of(false) })
  left.dispatch(mirrorChange(right.last, left.state))
  assert.equal(left.last.annotation(Transaction.addToHistory), false)
  assert.equal(undoDepth(left.state), 1)
  assert.ok(undo(left))
  assert.equal(editorText(left.state), 'abcab\ncd\nef\ngh')
})

test('O divisor conserva espaço para as duas vistas e volta ao centro sem dimensões utilizáveis', () => {
  assert.equal(splitRatio(-5), 20)
  assert.equal(splitRatio(40.5), 41)
  assert.equal(splitRatio(101), 80)
  assert.equal(splitRatio(NaN), 50)
  assert.equal(splitRatio(Infinity), 50)
})
