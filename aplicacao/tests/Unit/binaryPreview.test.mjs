import assert from 'node:assert/strict'
import test from 'node:test'
import { bytePosition, byteRows, parseBinary } from '../../resources/js/documents/binaryPreview.ts'

test('posição em bytes aceita zero, decimal ou hexadecimal e rejeita frações e posições externas', () => {
  for (const [input, expected] of [['0', 0], ['010', 10], ['0xff', 255], [' 0X1E ', 30]]) {
    assert.equal(bytePosition(input, 256), expected)
  }
  for (const input of ['', ' ', '-1', '1.5', 'a', '0x', '0x100', '256', '3e1', '0b01', '1.0']) {
    assert.equal(bytePosition(input, 256), undefined)
  }
  assert.equal(bytePosition('0', 0), undefined)
})

test('a última linha mantém a posição absoluta e o ASCII usa pontos somente nos bytes não imprimíveis', () => {
  const content = { kind: 'binary', bytes: '1f20417e7fff', offset: 65536, limit: 4096, size: 65542 }
  assert.equal(parseBinary(content), content)
  assert.deepEqual(byteRows(content, 4), [
    { start: 65536, label: '00010000', hex: ['1F', '20', '41', '7E'], ascii: ['·', ' ', 'A', '~'] },
    { start: 65540, label: '00010004', hex: ['7F', 'FF'], ascii: ['·', '·'] },
  ])
  const empty = { kind: 'binary', bytes: '', offset: 0, limit: 4096, size: 0 }
  assert.deepEqual(byteRows(parseBinary(empty), 16), [])
  for (const invalid of [null, true, {}, { ...content, size: -1 }, { ...content, bytes: null },
    { ...content, offset: 65542 }, { ...content, limit: 4097 }, { ...content, bytes: '3d' },
    { ...content, limit: 0 }, { ...content, bytes: '1f20417e7fgg' }]) assert.throws(() => parseBinary(invalid))
})

test('o catálogo valida posição, total, objetos e definições de cada página', () => {
  const item = { type: 'table', name: 'teste', owner: 'teste', definition: 'CREATE TABLE teste(id)', truncated: false }
  const content = { kind: 'sqlite', offset: 0, total: 1, limit: 50, entries: [item] }
  assert.equal(parseBinary(content), content)
  for (const entries of [[], null, [null], [{ ...item, type: 'execute' }], [{ ...item, name: null }],
    [{ ...item, owner: null }], [{ ...item, definition: 0 }], [{ ...item, truncated: 1 }]]) {
    assert.throws(() => parseBinary({ ...content, entries }))
  }
  assert.throws(() => parseBinary({ ...content, limit: 51 }))
})
