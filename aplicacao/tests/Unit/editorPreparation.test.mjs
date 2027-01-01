import assert from 'node:assert/strict'
import test from 'node:test'
import { compareLines } from '../../resources/js/documents/editorDiff.ts'
import { composeChange, withOriginalEndings } from '../../resources/js/documents/editorPreparation.ts'

const apply = (before, after, selected = [], reverse = false, chunk = 0) =>
  composeChange(compareLines(before ?? '', after ?? ''), before, after, chunk, new Set(selected), reverse)

test('Git prepara ou desfaz um trecho mantendo o restante e os terminadores da versão de destino', () => {
  const before = '\ufeffTítulo\r\nA\r\nB\r\nC\r\nD'
  const after = '\ufeffTítulo\r\na\nB\r\nC\r\nd'
  assert.equal(apply(before, after), '\ufeffTítulo\r\na\nB\r\nC\r\nD')
  assert.equal(apply(before, after, [], true, 1), '\ufeffTítulo\r\na\nB\r\nC\r\nD')
  assert.equal(apply(before, after, [-2, 2, -5, 5]), after)
  assert.equal(apply(before, after, [-2, 2, -5, 5], true), before)
})

test('Git substitui linhas adjacentes na posição original, com adições e remoções independentes', () => {
  const before = 'A\nB\nC\n'
  const after = 'a\nb\nc\nd\n'
  assert.equal(apply(before, after, [-1, 1]), 'a\nB\nC\n')
  assert.equal(apply(before, after, [-2, 2, 4]), 'A\nb\nC\nd\n')
  assert.equal(apply(before, after, [-2]), 'A\nC\n')
  assert.equal(apply(before, after, [2]), 'A\nB\nb\nC\n')
  assert.equal(apply(before, after, [-2, 2], true), 'a\nB\nc\nd\n')
  assert.equal(apply(before, after, [4], true), 'a\nb\nc\n')
})

test('Git distingue exclusão de um arquivo vazio e permite preparar partes de uma criação ou exclusão', () => {
  assert.equal(apply(null, 'A\nB\n', [2]), 'B\n')
  assert.equal(apply(null, 'A\nB\n', [], true), null)
  assert.equal(apply('A\nB\n', null, [-1]), 'B\n')
  assert.equal(apply('A\nB\n', null), null)
  assert.equal(apply('A\n', ''), '')
  assert.equal(apply('', 'A\n', [], true), '')
  assert.equal(apply('A\n', 'A\n'), 'A\n')
})

test('Git preserva separadores originais no ajuste manual e aceita linhas adicionais', () => {
  assert.equal(withOriginalEndings('a\r\nb\rc\n', '1\n2\n3\n4\n'), '1\r\n2\r3\n4\r\n')
  assert.equal(withOriginalEndings('', 'a\nb\n'), 'a\nb\n')
  assert.equal(withOriginalEndings('a\r\n', ''), '')
})
