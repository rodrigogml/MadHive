import test from 'node:test'
import assert from 'node:assert/strict'
import { EditorSelection, EditorState } from '@codemirror/state'
import { history, redo, undo, undoDepth } from '@codemirror/commands'
import { indentUnit } from '@codemirror/language'
import { editorLanguage } from '../../resources/js/documents/editorLanguage.ts'
import { editorLineEndings, editorText } from '../../resources/js/documents/editorLineEndings.ts'
import {
  copyLineDown, copyLineUp, deleteLine, duplicateSelection, insertLineAbove, insertLineBelow, joinLines,
  moveLineDown, moveLineUp, selectLine,
} from '../../resources/js/documents/editorLines.ts'

function editor(text, anchor = 0, head = anchor, extensions = []) {
  const target = {
    state: EditorState.create({
      doc: text,
      selection: { anchor, head },
      extensions: [editorLineEndings(text), history(), ...extensions],
    }),
    dispatch(transaction) { target.state = transaction.state },
  }
  return target
}

function checkEdit(target, command, expected, anchor, head = anchor) {
  const initial = target.state
  assert.ok(command(target))
  assert.equal(editorText(target.state), expected)
  assert.equal(target.state.selection.main.anchor, anchor)
  assert.equal(target.state.selection.main.head, head)
  const changed = target.state
  assert.equal(undoDepth(changed), 1)
  assert.ok(undo(target))
  assert.equal(editorText(target.state), editorText(initial))
  assert.ok(target.state.selection.eq(initial.selection))
  assert.ok(redo(target))
  assert.equal(editorText(target.state), expected)
  assert.ok(target.state.selection.eq(changed.selection))
}

function selection(ranges, main) {
  return EditorSelection.create(ranges.map(([anchor, head = anchor]) => EditorSelection.range(anchor, head)), main)
}

function multiple(source, ranges, main) {
  const target = editor(source, 0, 0, [EditorState.allowMultipleSelections.of(true)])
  target.dispatch(target.state.update({ selection: selection(ranges, main) }))
  return target
}

function checkMultiple(target, command, expected, ranges, main) {
  const wanted = selection(ranges, main)
  checkEdit(target, command, expected, wanted.main.anchor, wanted.main.head)
  assert.ok(target.state.selection.eq(wanted), JSON.stringify(target.state.selection.toJSON()))
  assert.ok(target.state.doc.eq(editor(expected).state.doc))
}

test('Selecionar e mover uma linha até o final não inclui a próxima nem cria uma quebra final', () => {
  const target = editor('A\r\nBB\nCCC', 3)
  assert.ok(selectLine(target))
  assert.equal(target.state.selection.main.from, 2)
  assert.equal(target.state.selection.main.to, 5)
  assert.equal(undoDepth(target.state), 0)
  checkEdit(target, moveLineDown, 'A\r\nCCC\nBB', 6, 8)
})

test('Mover um bloco mantém a seleção invertida e as posições das quebras mistas', () => {
  const source = 'A\r\nBB\nCCC\rD'
  checkEdit(editor(source, 9, 2), moveLineUp, 'BB\r\nCCC\nA\rD', 7, 0)
  checkEdit(editor(source, 9, 2), moveLineDown, 'A\r\nD\nBB\rCCC', 10, 4)
  checkEdit(editor(source, 0), moveLineDown, 'BB\r\nA\nCCC\rD', 3)
})

test('Duplicar linhas ativa a cópia na direção pedida e preserva os terminadores de cada linha', () => {
  const source = 'A\r\nBB\nCCC\rD'
  const result = 'A\r\nBB\nCCC\rBB\nCCC\rD'
  checkEdit(editor(source, 2, 9), copyLineUp, result, 2, 9)
  checkEdit(editor(source, 2, 9), copyLineDown, result, 9, 16)
  checkEdit(editor('', 0), copyLineDown, '\n', 1)
  checkEdit(editor('a\r\n', 2), copyLineUp, 'a\r\n\r\n', 2)
  checkEdit(editor('a\rb\nc', 2, 5), copyLineDown, 'a\rb\nc\nb\nc', 6, 9)
})

test('Os três terminadores uniformes são mantidos inclusive na última linha sem quebra', () => {
  for (const end of ['\n', '\r\n', '\r']) {
    const source = 'a' + end + 'b'
    checkEdit(editor(source, 3), moveLineUp, 'b' + end + 'a', 1)
    checkEdit(editor(source, 2), copyLineDown, source + end + 'b', 4)
    checkEdit(editor(source, 0), insertLineAbove, end + source, 0)
    checkEdit(editor(source, 2), insertLineBelow, source + end, 4)
  }
})

test('Uma linha vazia inserida ou movida entre CR e LF continua visível ao reabrir o arquivo', () => {
  for (const [source, offset, command] of [['a\rb\nc', 2, insertLineAbove], ['a\rb\n\nc', 4, moveLineUp]]) {
    const target = editor(source, offset)
    checkEdit(target, command, 'a\r\r\nb\nc', 2)
    assert.ok(target.state.doc.eq(editor(editorText(target.state)).state.doc))
  }
})

test('Duplicar seleção copia somente os caracteres marcados, inclusive quebras internas', () => {
  checkEdit(editor('abc', 1, 2), duplicateSelection, 'abbc', 2, 3)
  checkEdit(editor('ab\r\ncd\nef', 7, 1), duplicateSelection, 'ab\r\ncd\neb\r\ncd\nef', 13, 7)
})

test('Inserir linhas respeita o recuo e os limites da seleção, mesmo até o início da linha seguinte', async () => {
  const text = '\tx\r\n  y\nz'
  checkEdit(editor(text, 1, 7, [indentUnit.of('\t')]), insertLineAbove, '\t\r\n' + text, 1)
  checkEdit(editor(text, 1, 7, [indentUnit.of('    ')]), insertLineAbove, '    \r\n' + text, 4)
  checkEdit(editor(text, 1, 7), insertLineBelow, '\tx\r\n  y\n  \nz', 9)
  const language = await editorLanguage('f.java')
  const target = editor('class A {\r\n}', 2, 2, [language, indentUnit.of('    ')])
  checkEdit(target, insertLineBelow, 'class A {\r\n    \r\n}', 14)
})

test('Juntar linhas normaliza apenas as bordas internas e mantém a direção da seleção', () => {
  checkEdit(editor('  ab  \r\n   cd  \ne', 3), joinLines, '  ab cd  \ne', 4)
  const text = '  a  \r\n    b\n\r\n c \rd'
  const end = editor(text).state.doc.line(5).from
  checkEdit(editor(text, 0, end), joinLines, '  a b c \rd', 0, 8)
  checkEdit(editor(text, end, 0), joinLines, '  a b c \rd', 8, 0)
  checkEdit(editor('a\n'), joinLines, 'a', 1)
})

test('Excluir linhas preserva as quebras vizinhas e a coluna visual quando há próxima linha', () => {
  checkEdit(editor('ab\n🐝h', 1), deleteLine, '🐝h', 2)
  checkEdit(editor('a\r\nb\nc\rd', 2, 6), deleteLine, 'a\r\nd', 2)
  checkEdit(editor('a\r\nb', 3), deleteLine, 'a', 1)
  checkEdit(editor('a\r\nb', 0, 3), deleteLine, '', 0)
})

test('Comandos consecutivos são desfeitos em passos separados', () => {
  const target = editor('abc', 1)
  copyLineDown(target)
  copyLineDown(target)
  assert.equal(undoDepth(target.state), 2)
  assert.ok(undo(target))
  assert.equal(editorText(target.state), 'abc\nabc')
  assert.ok(undo(target))
  assert.equal(editorText(target.state), 'abc')
})

test('Limites e documentos protegidos ficam intactos sem criar histórico', () => {
  const empty = editor('')
  for (const command of [moveLineUp, moveLineDown, deleteLine, joinLines, duplicateSelection]) {
    assert.equal(command(empty), false)
  }
  assert.equal(undoDepth(empty.state), 0)
  const locked = editor('a\nb\nc', 2, 3, [EditorState.readOnly.of(true)])
  for (const command of [moveLineUp, moveLineDown, copyLineUp, copyLineDown, insertLineAbove, insertLineBelow,
    joinLines, duplicateSelection, deleteLine]) {
    assert.equal(command(locked), false)
  }
  assert.equal(editorText(locked.state), 'a\nb\nc')
  assert.equal(undoDepth(locked.state), 0)
})

test('Selecionar linha reúne os cursores da mesma linha e mantém o bloco principal', () => {
  const target = multiple('ab\ncd\nef', [[0], [1], [6], [7]], 3)
  assert.ok(selectLine(target))
  assert.ok(target.state.selection.eq(selection([[0, 3], [6, 8]], 1)))
  assert.equal(undoDepth(target.state), 0)
})

test('Mover linhas adjacentes em bloco conserva até os cursores sem espaço para se mover', () => {
  const text = 'A\r\nBB\nCCC\rD\r\nE\nFF'
  const ranges = [[0], [6, 5], [9, 10], [13]]
  checkMultiple(multiple(text, ranges, 2), moveLineUp, 'A\r\nCCC\nD\rBB\r\nFF\nE',
    [[0], [3, 2], [6, 7], [11]], 2)
  checkMultiple(multiple(text, ranges, 2), moveLineDown, 'BB\r\nA\nE\rCCC\r\nD\nFF',
    [[3], [8, 7], [11, 12], [13]], 2)
})

test('Duplicar linhas selecionadas em dois blocos preserva as quebras distintas de cada cópia', () => {
  const text = 'A\r\nBB\nCCC\rD\r\nE'
  const ranges = [[0], [3], [9, 10]]
  const copies = 'A\r\nBB\nA\r\nBB\nCCC\rD\r\nD\r\nE'
  checkMultiple(multiple(text, ranges, 1), copyLineDown, copies, [[5], [8], [16, 17]], 1)
  checkMultiple(multiple(text, ranges, 1), copyLineUp, copies, [[0], [3], [14, 15]], 1)
})

test('Duplicar trechos distingue seleções na mesma linha e mantém um cursor principal vazio', () => {
  const target = multiple('A\r\nBB\nCCC\rD\r\nE', [[0, 2], [4, 3], [5], [8, 10]], 2)
  checkMultiple(target, duplicateSelection, 'A\r\nA\r\nBBB\nCCC\rD\rD\r\nE', [[2, 4], [7, 6], [8], [13, 15]], 2)
  checkMultiple(multiple('abcd', [[1, 0], [2, 4]], 1), duplicateSelection, 'aabcdcd', [[2, 1], [5, 7]], 1)
})

test('Inserir linhas cria uma por destino, inclusive em linhas vizinhas com quebras diferentes', () => {
  const inputs = () => multiple('a\r\nb\nc', [[0], [1], [2], [4]], 2)
  checkMultiple(inputs(), insertLineAbove, '\r\na\r\n\nb\n\nc', [[0], [3], [6]], 1)
  checkMultiple(inputs(), insertLineBelow, 'a\r\n\r\nb\n\nc\n', [[2], [5], [8]], 1)
})

test('Juntar linhas sobrepostas atua uma vez em cada quebra e conserva os demais blocos', () => {
  const target = multiple('A\r\n  BB\nC\rD\n E', [[0], [3], [13, 9]], 1)
  checkMultiple(target, joinLines, 'A BB C\rD E', [[1], [4], [10, 7]], 1)
  checkMultiple(multiple('x\ny\nz', [[0], [4]], 1), joinLines, 'x y\nz', [[1], [4]], 1)
})

test('Excluir grupos de linhas separados conserva o texto no intervalo e a seleção principal', () => {
  const target = multiple('A\r\nBB\nCCC\rD\r\nE', [[0], [2], [9], [11]], 3)
  checkMultiple(target, deleteLine, 'CCC', [[0], [3]], 1)
})

test('Excluir uma linha com várias ocorrências deixa um só cursor na coluna da ocorrência principal', () => {
  const target = multiple('ab ab ab\n12345678', [[0, 2], [3, 5], [6, 8]], 1)
  checkMultiple(target, deleteLine, '12345678', [[5]], 0)
})
