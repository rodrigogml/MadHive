import assert from 'node:assert/strict'
import test from 'node:test'
import { EditorState, EditorSelection } from '@codemirror/state'
import { editorLineEndings } from '../../resources/js/documents/editorLineEndings.ts'
import { editorCommands, editorPosition, shortcutLabel } from '../../resources/js/documents/editorCommands.ts'
import {
  allOccurrences, clipboardText, columnSelection, cursorLimit, maxCursors, nextOccurrence, skipOccurrence,
} from '../../resources/js/documents/editorSelections.ts'
import { trimMarkdownSpaces, trimTrailingSpaces } from '../../resources/js/documents/editorBatch.ts'

function editor(doc, spans = [[0, 0]], main = 0) {
  const target = {
    state: EditorState.create({
      doc, selection: EditorSelection.create(spans.map(([a, b]) => EditorSelection.range(a, b)), main),
      extensions: [EditorState.allowMultipleSelections.of(true), editorLineEndings(doc)],
    }),
    effects: [],
    dispatch(tr) { target.state = tr.state; target.effects.push(...tr.effects) },
    ranges() { return target.state.selection.ranges.map(({ anchor, head }) => [anchor, head]) },
  }
  return target
}

test('Adicionar e pular usam a última ocorrência ativa, voltam ao início e nunca repetem uma seleção', () => {
  const target = editor('gás gás gás gás', [[5, 5]])
  assert.ok(nextOccurrence(target))
  assert.deepEqual(target.ranges(), [[4, 7]])
  assert.ok(nextOccurrence(target))
  assert.deepEqual(target.ranges(), [[4, 7], [8, 11]])
  assert.ok(skipOccurrence(target))
  assert.deepEqual(target.ranges(), [[4, 7], [12, 15]])
  assert.ok(nextOccurrence(target))
  assert.deepEqual(target.ranges(), [[0, 3], [4, 7], [12, 15]])
  assert.equal(target.state.selection.mainIndex, 0)
  assert.ok(nextOccurrence(target))
  assert.equal(target.state.selection.mainIndex, 2)
  assert.equal(nextOccurrence(target), false)
  assert.equal(skipOccurrence(target), false)
  assert.equal(nextOccurrence(editor('')), false)
  assert.equal(allOccurrences(editor('')), false)
  assert.equal(nextOccurrence(editor('aaaa', [[0, 3]])), false)
  const cursor = editor('x   sol   lua', [[0, 1], [5, 5]], 1)
  assert.ok(nextOccurrence(cursor))
  assert.deepEqual(cursor.ranges(), [[0, 1], [4, 7]])
  assert.equal(nextOccurrence(cursor), false)
})

test('Selecionar todas respeita caixa, trechos literais, quebras e o cursor principal', () => {
  const target = editor('id|ID|id', [[7, 7]])
  assert.ok(allOccurrences(target))
  assert.deepEqual(target.ranges(), [[0, 2], [6, 8]])
  assert.equal(target.state.selection.mainIndex, 1)
  const multiline = editor('a.\r\nb\na.\rb', [[0, 4]])
  assert.ok(allOccurrences(multiline))
  assert.deepEqual(multiline.ranges(), [[0, 4], [5, 9]])
  assert.equal(clipboardText('', multiline.state), 'a.\r\nb\na.\rb')
  assert.equal(clipboardText('linha', editor('linha').state), 'linha')
  const pos = editorPosition(multiline.state)
  assert.equal(pos.size, 8)
  assert.equal(pos.cursors, 2)
})

test('Coluna preserva orientação e posição principal, inclusive em linhas curtas e tabuladas', () => {
  const target = editor('abc\nx\ndef', [[9, 1]])
  assert.ok(columnSelection(target))
  assert.deepEqual(target.ranges(), [[3, 1], [5, 5], [9, 7]])
  assert.equal(target.state.selection.mainIndex, 0)
  const tabs = editor('\tx\n12345', [[1, 8]])
  assert.ok(columnSelection(tabs))
  assert.deepEqual(tabs.ranges(), [[1, 2], [7, 8]])
  assert.equal(tabs.state.selection.mainIndex, 1)
  assert.equal(columnSelection(editor('abc', [[0, 3]])), false)
})

test('Acima do limite, a seleção fica intacta e a interface recebe um aviso', () => {
  const text = 'x\n'.repeat(maxCursors) + 'x'
  for (const action of [allOccurrences, columnSelection]) {
    const target = editor(text, action === allOccurrences ? [[0, 1]] : [[0, text.length]])
    const original = target.ranges()
    assert.equal(action(target), false)
    assert.deepEqual(target.ranges(), original)
    assert.ok(target.effects.some(effect => effect.is(cursorLimit)))
  }
})

test('O menu indica as operações aplicáveis e usa a limpeza própria do Markdown', () => {
  const action = (name, markdown = false) => editorCommands('blocks', false, markdown).find(item => item.label === name)
  assert.equal(action('Remover espaços finais').run, trimTrailingSpaces)
  assert.equal(action('Remover espaços finais', true).run, trimMarkdownSpaces)
  assert.equal(shortcutLabel(action('Pular ocorrência').key), 'Ctrl+K Ctrl+D')
  const { state } = editor('a\nb\nc', [[0, 3], [5, 5]])
  assert.ok(action('Manter somente o cursor principal').available(state))
  assert.ok(action('Selecionar em coluna').available(state))
  assert.ok(action('Duplicar seleção').available(state))
})
