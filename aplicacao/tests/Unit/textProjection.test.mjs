import assert from 'node:assert/strict'
import test from 'node:test'
import { colorSpans } from '../../resources/js/documents/textColors.ts'
import { textPositions } from '../../resources/js/documents/textPositions.ts'
import { foldGroups, generatedAt, lineAt, projectText } from '../../resources/js/documents/textProjection.ts'

test('a leitura sem blocos reutiliza a numeração e preserva os limites de CRLF', () => {
  const source = textPositions('🐝\r\n\tfim')
  const view = projectText(source)
  assert.equal(view.lines, source.lines)
  assert.equal(view.text, '🐝\n\tfim')
  assert.equal(view.sourceLine(1), 1)
  assert.equal(view.visibleLine(1), 1)
  assert.equal(view.displayOffset(3), 2)
  assert.equal(view.displayOffset(3, true), 3)
  assert.equal(view.originalOffset(3), 4)
  assert.equal(view.markAt(3), 'TAB')
  assert.equal(lineAt(view.lines, 2), 0)
  assert.equal(lineAt(view.lines, 3), 1)
  assert.equal(lineAt(textPositions('').lines, 0), -1)
  assert.equal(view.containing(0), undefined)
})

test('a seleção atravessa a reticência e copia o bloco inteiro, mesmo com quebras e espaços misturados', () => {
  const text = 'a {\r\n  [🐝]\r}\n\tfim\r\n'
  const outer = { id: 1, label: 'externo', start: 0, from: 3, to: text.indexOf('}') }
  const inner = { id: 2, label: 'interno', start: 7, from: 8, to: 10 }
  const blocks = [inner, outer]
  const view = projectText(textPositions(text), blocks, new Set([1, 2]))
  assert.equal(view.text, 'a {…}\n\tfim\n')
  assert.equal(view.markAt(3), undefined)
  assert.equal(view.markAt(5), 'LF')
  assert.equal(view.markAt(6), 'TAB')
  assert.equal(view.markAt(10), 'CRLF')
  assert.equal(text.slice(view.originalOffset(3), view.originalOffset(4)), '\r\n  [🐝]\r')
  assert.equal(view.originalOffset(view.text.length), text.length)
  assert.equal(view.displayOffset(8), 3)
  assert.equal(view.displayOffset(8, true), 4)
  assert.equal(view.containing(3), outer)
  assert.equal(view.containing(8), outer)
  assert.equal(view.containing(outer.to), undefined)
  assert.equal(view.visibleLine(1), 0)
  assert.equal(view.visibleLine(2), 0)
  assert.equal(view.visibleLine(3), 1)
  assert.equal(view.sourceLine(1), 3)
  assert.deepEqual([...foldGroups(view, blocks)], [[0, [outer]]])
  for (let i = 0; i <= view.text.length; i++) assert.equal(view.displayOffset(view.originalOffset(i)), i)
  const opened = projectText(view.source, blocks, new Set([2]))
  assert.equal(opened.text, 'a {\n  […]\n}\n\tfim\n')
  assert.deepEqual([...foldGroups(opened, blocks)], [[1, [inner]], [0, [outer]]])
})

test('a margem agrupa todos os blocos visíveis do JSON minificado e descarta controles sem intervalo válido', () => {
  const text = '[{"A":1},[2]]'
  const root = { id: 0, label: 'raiz', from: 1, to: 12, start: 0 }
  const object = { id: 1, label: 'objeto', from: 2, to: 7, start: 1 }
  const list = { id: 2, label: 'lista', from: 10, to: 11, start: 9 }
  const blocks = [root, object, list, { ...root, from: 12 }, { ...root, start: -1 }, { ...root, start: 12 }]
  const view = projectText(textPositions(text), blocks, new Set([1, 2]))
  assert.equal(view.text, '[{…},[…]]')
  assert.deepEqual([...foldGroups(view, blocks)], [[0, [root, object, list]]])
  assert.equal(view.originalOffset(6), 10)
  assert.equal(view.originalOffset(7), 11)
  assert.equal(view.displayOffset(12), 8)
})

test('intervalos de mesmo início privilegiam o maior e blocos contíguos têm fronteiras independentes', () => {
  const root = { id: 0, label: 'a', from: 0, to: 3, start: 0 }
  const blocks = [{ ...root, to: 1 }, root, { ...root, from: 3, to: 6 },
    { ...root, from: 6, to: 6 }, { ...root, from: 6, to: 10 }]
  const view = projectText(textPositions('abcdef!'), blocks, new Set([0]))
  assert.equal(view.text, '……!')
  assert.equal(view.originalOffset(1), 3)
  assert.equal(view.displayOffset(3), 1)
  assert.equal(view.displayOffset(3, true), 1)
  assert.equal(view.displayOffset(6), 2)
})

test('a marca de geração se aplica só aos recuos e quebras inseridos, inclusive edições contíguas', () => {
  const edits = [{ from: 2, to: 3 }, { from: 3, to: 5 }, { from: 7, to: 8 }]
  assert.equal(generatedAt([], 0), false)
  assert.deepEqual(Array.from({ length: 9 }, (_, i) => generatedAt(edits, i)),
    [false, false, true, true, true, false, false, true, false])
})

test('o realce limita os tokens ao trecho visível e aceita apenas as classes de sintaxe do leitor', () => {
  const tokens = [
    { from: 0, to: 2, style: 'tok-keyword' },
    { from: 2, to: 10, style: 'tok-variableName tok-definition' },
    { from: 10, to: 11, style: 'classe-estranha' },
    { from: 11, to: 20, style: 'tok-string' },
    { from: 21, to: 25, style: 'tok-comment' },
  ]
  assert.deepEqual(colorSpans(tokens, 5, 14), [
    { from: 5, to: 10, color: 'document-syntax-blue' },
    { from: 11, to: 14, color: 'document-syntax-green' },
  ])
  assert.deepEqual(colorSpans(tokens, 20, 21), [])
  assert.deepEqual(colorSpans(tokens, 25, 30), [])
})
