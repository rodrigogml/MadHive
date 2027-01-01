import assert from 'node:assert/strict'
import test from 'node:test'
import { history, redo, undo, undoDepth } from '@codemirror/commands'
import { EditorSelection, EditorState } from '@codemirror/state'
import { editorLineEndings, editorText } from '../../resources/js/documents/editorLineEndings.ts'
import {
  lowerCase, removeDuplicateLines, sortAscending, sortDescending, trimMarkdownSpaces, trimTrailingSpaces, upperCase,
} from '../../resources/js/documents/editorBatch.ts'

function editor(text, ranges = [[0]], readOnly = false) {
  const selection = EditorSelection.create(ranges.map(([anchor, head = anchor]) => EditorSelection.range(anchor, head)), ranges.length - 1)
  const target = {
    state: EditorState.create({
      doc: text, selection, extensions: [
        EditorState.allowMultipleSelections.of(true), EditorState.readOnly.of(readOnly), history(), editorLineEndings(text),
      ],
    }),
    dispatch(tr) { target.state = tr.state },
  }
  return target
}

function verify(target, command, expected) {
  const original = target.state
  assert.ok(command(target))
  const changed = target.state
  assert.equal(editorText(changed), expected)
  assert.ok(changed.doc.eq(editor(expected).state.doc))
  assert.equal(undoDepth(changed), 1)
  assert.ok(undo(target))
  assert.equal(editorText(target.state), editorText(original))
  assert.ok(target.state.selection.eq(original.selection))
  assert.ok(redo(target))
  assert.equal(editorText(target.state), expected)
  assert.ok(target.state.selection.eq(changed.selection))
}

test('Caixa respeita trechos disjuntos, direção, caracteres acentuados e expansões de tamanho variável', () => {
  const target = editor('áß z🐝\r\nà a', [[2, 0], [4], [7, 8]])
  verify(target, upperCase, 'ÁSS z🐝\r\nÀ a')
  assert.deepEqual(target.state.selection.ranges.map(r => [r.anchor, r.head]), [[3, 0], [5, 5], [8, 9]])
  assert.equal(target.state.selection.mainIndex, 2)
  verify(editor('FORA ÁGUA\r\nAÇÚCAR\nFIM', [[5, 16]]), lowerCase, 'FORA água\r\naçúcar\nFIM')
})

test('Somente cursores convertem o arquivo uma vez e acompanham a variação de tamanho da caixa', () => {
  const target = editor('ß\r\nx🐝\ra', [[1], [3], [7]])
  verify(target, upperCase, 'SS\r\nX🐝\rA')
  assert.deepEqual(target.state.selection.ranges.map(r => r.head), [2, 4, 8])
  verify(editor('AÇÃO e ΣΟΣ', [[9]]), lowerCase, 'ação e σος')
})

test('Ordenação natural em português mantém números, acentos, linhas vazias e o terminador final', () => {
  const target = editor('item10\r\nitem2\nÁgua\rbola\r\n', [[0], [4]])
  verify(target, sortAscending, 'Água\r\nbola\nitem2\ritem10\r\n')
  assert.deepEqual(target.state.selection.ranges.map(r => r.head), [0, 4])
  verify(editor('item2\ra\nitem10'), sortDescending, 'item10\ritem2\na')
  verify(editor('c\n\nb\na\n'), sortAscending, '\na\nb\nc\n')
})

test('Ordenar blocos expande até as linhas tocadas e exclui a próxima quando a seleção termina na sua margem', () => {
  const target = editor('fora\nzz\na\n0\nF\nDD\nfim', [[10, 6], [12, 16]])
  verify(target, sortAscending, 'fora\na\nzz\n0\nDD\nF\nfim')
  assert.equal(target.state.selection.ranges.length, 2)
  assert.ok(target.state.selection.ranges[0].anchor > target.state.selection.ranges[0].head)
  verify(editor('z\ncc\na\nb', [[0, 3], [3, 6]]), sortAscending, 'a\ncc\nz\nb')
})

test('Eliminar duplicatas mantém a primeira ocorrência exata, inclusive diferenças de caixa e de espaços', () => {
  verify(editor('A\r\na\nA\rA\nA \r\nB\nB\n'), removeDuplicateLines, 'A\r\na\nA \r\nB\n')
  verify(editor('a\r\nb\nb\rc\r\nd'), removeDuplicateLines, 'a\r\nb\nc\r\nd')
  verify(editor('aa\nbb\raa\r\naa'), removeDuplicateLines, 'aa\nbb')
  verify(editor('a\r\na\ra\n'), removeDuplicateLines, 'a\n')
  verify(editor('\n\n\na\n\n'), removeDuplicateLines, '\na\n')
})

test('A remoção de duplicatas e a limpeza de espaços finais são locais a cada bloco selecionado', () => {
  verify(editor('a\na\nb\nb\na\na\nx', [[0, 4], [8, 11]]), removeDuplicateLines, 'a\nb\nb\na\nx')
  verify(editor('a  \nb  \rc\t\r\nd ', [[0, 1], [8, 9]]), trimTrailingSpaces, 'a\nb  \rc\r\nd ')
})

test('A limpeza limita-se aos espaços comuns e tabulações e preserva quebras intencionais de Markdown', () => {
  const text = 'uma  \r\nduas   \rtrês \n  \nquatro\t\ncinco\u00a0 \nseis  '
  verify(editor(text), trimTrailingSpaces, 'uma\r\nduas\rtrês\n\nquatro\ncinco\u00a0\nseis')
  verify(editor(text), trimMarkdownSpaces, 'uma  \r\nduas  \rtrês\n\nquatro\ncinco\u00a0\nseis')
  verify(editor('a\rb \nc'), trimTrailingSpaces, 'a\rb\nc')
  verify(editor('a\r \nb'), trimTrailingSpaces, 'a\r\r\nb')
})

test('Os comandos respeitam somente leitura e não registram alterações vazias', () => {
  for (const command of [lowerCase, upperCase, sortAscending, sortDescending, trimTrailingSpaces, trimMarkdownSpaces, removeDuplicateLines]) {
    for (const target of [editor('Z\na \nZ', [[0]], true), editor(''), editor('1')]) {
      const before = target.state
      assert.equal(command(target), false)
      assert.equal(target.state, before)
      assert.equal(undoDepth(target.state), 0)
    }
  }
})

test('Cada ação em lote pode ser desfeita separadamente', () => {
  const target = editor('z \r\na')
  for (const command of [upperCase, sortAscending, trimTrailingSpaces]) assert.ok(command(target))
  assert.equal(undoDepth(target.state), 3)
  for (const expected of ['A\r\nZ ', 'Z \r\nA', 'z \r\na']) {
    assert.ok(undo(target))
    assert.equal(editorText(target.state), expected)
  }
})
