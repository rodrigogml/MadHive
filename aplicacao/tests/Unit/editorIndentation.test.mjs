import test from 'node:test'
import assert from 'node:assert/strict'
import { EditorSelection, EditorState } from '@codemirror/state'
import { indentUnit } from '@codemirror/language'
import { history, insertNewlineAndIndent, redo, undo, undoDepth } from '@codemirror/commands'
import { editorIndent, editorLanguage } from '../../resources/js/documents/editorLanguage.ts'
import { editorLineEndings, editorText } from '../../resources/js/documents/editorLineEndings.ts'
import {
  convertIndentation, indentBackward, indentForward, resolvedIndent,
} from '../../resources/js/documents/editorIndentation.ts'

function editor(doc, selection, mode = 'spaces', width = 4, extra = []) {
  const indent = resolvedIndent({ mode, width }, editorIndent('exemplo.txt', doc))
  const target = {
    state: EditorState.create({
      doc, selection,
      extensions: [
        history(), editorLineEndings(doc), indentUnit.of(indent.unit), EditorState.tabSize.of(indent.width), extra,
      ],
    }),
    dispatch(tr) { target.state = tr.state },
  }
  return target
}

test('O modo automático respeita o arquivo e a escolha explícita de unidade prevalece sobre a detecção', () => {
  assert.deepEqual(resolvedIndent({ mode: 'auto', width: 4 }, '   '), { unit: '   ', width: 3 })
  assert.deepEqual(resolvedIndent({ mode: 'auto', width: 8 }, '\t'), { unit: '\t', width: 8 })
  assert.deepEqual(resolvedIndent({ mode: 'tabs', width: 2 }, '    '), { unit: '\t', width: 2 })
  assert.deepEqual(resolvedIndent({ mode: 'spaces', width: 1 }, '\t'), { unit: ' ', width: 1 })
  for (const width of [0, null, NaN, -4, 1.5, 9]) {
    assert.deepEqual(resolvedIndent({ mode: 'auto', width }, ''), { unit: '    ', width: 4 })
  }
})

test('Tab avança à próxima parada visual a partir do cursor, inclusive com tabulações e grafemas compostos', () => {
  for (const [before, inserted] of [
    ['', '    '], ['   ', ' '], ['abcd', '    '], ['🐝e\u0301', '  '], ['a\tb', '   '],
  ]) {
    const target = editor(before + 'fim', { anchor: before.length })
    assert.ok(indentForward(target))
    assert.equal(editorText(target.state), before + inserted + 'fim')
    assert.equal(target.state.selection.main.head, before.length + inserted.length)
    assert.ok(undo(target))
    assert.equal(editorText(target.state), before + 'fim')
  }
  const tabs = editor('um dois', { anchor: 2 }, 'tabs', 8)
  assert.ok(indentForward(tabs))
  assert.equal(editorText(tabs.state), 'um\t dois')
})

test('Tab e Shift+Tab preservam o desnível do bloco e ignoram a linha que começa no fim da seleção', () => {
  const text = 'a\r\n  b\nc'
  for (const mode of ['tabs', 'spaces']) {
    const unit = mode === 'tabs' ? '\t' : '  '
    const target = editor(text, { anchor: 6, head: 0 }, mode, 2)
    assert.ok(indentForward(target))
    assert.equal(editorText(target.state), unit + 'a\r\n' + unit + '  b\nc')
    assert.ok(target.state.selection.main.anchor > target.state.selection.main.head)
    assert.ok(indentBackward(target))
    assert.equal(editorText(target.state), text)
    assert.equal(target.state.selection.main.head, 0)
    assert.equal(target.state.selection.main.anchor, 6)
  }
})

test('Shift+Tab remove só um nível do recuo inicial, sem alterar o restante da linha nem os espaços de conteúdo', () => {
  for (const [before, after] of [
    ['', ''], ['palavra', 'palavra'], ['  nome', 'nome'], [' \t  corpo', '  corpo'],
    ['    \tcorpo', '\tcorpo'], ['\t\tcorpo', '\tcorpo'], ['\u00a0texto', '\u00a0texto'],
  ]) {
    const target = editor(before, { anchor: before.length })
    assert.ok(indentBackward(target))
    assert.equal(editorText(target.state), after)
    assert.equal(target.state.selection.main.head, after.length)
    assert.equal(undoDepth(target.state), before === after ? 0 : 1)
  }
  const sameLine = editor('        teste', EditorSelection.create([
    EditorSelection.cursor(9), EditorSelection.cursor(11),
  ]), 'spaces', 4, EditorState.allowMultipleSelections.of(true))
  assert.ok(indentBackward(sameLine))
  assert.equal(editorText(sameLine.state), '    teste')
})

test('Converter os recuos exige comando explícito e mantém alinhamento, espaços internos, quebras e histórico', () => {
  const original = ' \t  abc\tdef\r\n  \txyz\n\ta\rb'
  const spaces = '      abc\tdef\r\n    xyz\n    a\rb'
  const target = editor(original, { anchor: original.indexOf('abc') })
  assert.equal(editorText(target.state), original)
  assert.ok(convertIndentation(target))
  assert.equal(editorText(target.state), spaces)
  assert.equal(target.state.selection.main.head, spaces.indexOf('abc'))
  assert.ok(convertIndentation(target))
  assert.equal(undoDepth(target.state), 1)
  assert.ok(undo(target))
  assert.equal(editorText(target.state), original)
  assert.ok(redo(target))
  assert.equal(editorText(target.state), spaces)
  const tabs = editor(spaces, { anchor: 0 }, 'tabs')
  assert.ok(convertIndentation(tabs))
  assert.equal(editorText(tabs.state), '\t  abc\tdef\r\n\txyz\n\ta\rb')
})

test('Enter usa a unidade escolhida com a gramática da linguagem', async () => {
  for (const [file, source, mode, width, inserted] of [
    ['Exemplo.java', 'class Exemplo {', 'spaces', 2, '  '],
    ['exemplo.py', 'if pronto:', 'tabs', 4, '\t'],
  ]) {
    const target = editor(source, { anchor: source.length }, mode, width, await editorLanguage(file))
    assert.ok(insertNewlineAndIndent(target))
    assert.equal(editorText(target.state), source + '\n' + inserted)
  }
})

test('Somente leitura bloqueia recuo e conversão durante a gravação', () => {
  const target = editor('\ttexto', { anchor: 1 }, 'spaces', 4, EditorState.readOnly.of(true))
  for (const command of [indentForward, indentBackward, convertIndentation]) assert.equal(command(target), false)
  assert.equal(editorText(target.state), '\ttexto')
  assert.equal(undoDepth(target.state), 0)
})
