import assert from 'node:assert/strict'
import test from 'node:test'
import { firstIndex, textChunks, textPositions } from '../../resources/js/documents/textPositions.ts'

test('a última quebra pertence à linha que a antecede e linhas vazias internas têm número próprio', () => {
  assert.deepEqual([...textPositions('').lines], [])
  assert.deepEqual([...textPositions('sem quebra').lines], [0])
  assert.deepEqual([...textPositions('\n').lines], [0])
  assert.deepEqual([...textPositions('\r\n\r\n').lines], [0, 1])
  assert.deepEqual([...textPositions('a\n\nb\r\nc\rd').lines], [0, 2, 3, 5, 7])
  assert.deepEqual([...textPositions('a\n\nb\r\nc\rd\n').lines], [0, 2, 3, 5, 7])
})

test('cada quebra tem uma única marca, distinguindo CR, LF, CRLF, tabulação e os três espaços', () => {
  const positions = textPositions('x \t\u00a0\u200b\r\n\n\rX')
  assert.equal(positions.text, 'x \t\u00a0\u200b\n\n\nX')
  assert.deepEqual(Array.from(positions.text, (_, i) => positions.markAt(i)),
    [undefined, 'SPACE', 'TAB', 'NBSP', 'ZWSP', 'CRLF', 'LF', 'CR', undefined])
})

test('a cópia de seleções parciais recupera exatamente os terminadores, os tabs e os espaços finais', () => {
  const original = '🐝\r\n\tOi  \rFim\n  \r\n'
  const { text, originalOffset, displayOffset } = textPositions(original)
  assert.equal(text, '🐝\n\tOi  \nFim\n  \n')
  assert.equal(original.slice(originalOffset(2), originalOffset(9)), '\r\n\tOi  \r')
  assert.equal(original.slice(originalOffset(12), originalOffset(text.length)), '\n  \r\n')
  assert.equal(originalOffset(text.length), original.length)
  for (let i = 0; i <= text.length; i++) assert.equal(displayOffset(originalOffset(i)), i)
})

test('a busca usa posições UTF-16 do arquivo e pode encontrar qualquer metade de um CRLF', () => {
  const { text, displayOffset } = textPositions('🐝\r\nx\r\ny')
  assert.equal(text.slice(displayOffset(2), displayOffset(3, true)), '\n')
  assert.equal(text.slice(displayOffset(3), displayOffset(4, true)), '\n')
  assert.equal(text.slice(displayOffset(4), displayOffset(5, true)), 'x')
  assert.equal(text.slice(displayOffset(5), displayOffset(8, true)), '\ny')
})

test('a delimitação da área visível é inclusiva no início e exclusiva no fim', () => {
  assert.equal(firstIndex(1, 7, i => i >= 4), 4)
  assert.equal(firstIndex(2, 9, () => false), 9)
  assert.equal(firstIndex(3, 6, () => true), 3)
  assert.equal(firstIndex(0, 0, () => true), 0)
})

test('uma linha longa é dividida sem cortar pares substitutos nem inserir caracteres', () => {
  const text = 'a'.repeat(1023) + '🐝' + 'z'.repeat(1025)
  const starts = textChunks(text)
  assert.deepEqual(starts, [0, 1025, 2049])
  const chunks = starts.map((start, i) => text.slice(start, starts[i + 1]))
  assert.equal(chunks[0], 'a'.repeat(1023) + '🐝')
  assert.equal(chunks.join(''), text)
  assert.deepEqual(textChunks(''), [])
})
