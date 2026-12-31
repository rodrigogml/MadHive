import assert from 'node:assert/strict'
import { test } from 'node:test'
import { parsePackage } from '../../resources/js/documents/packagePreview.ts'

const entry = { name: 'ação/logo.svg', directory: false, encrypted: true, size: 99, packed: 32 }
const archive = { kind: 'archive', offset: 100, total: 101, limit: 100, entries: [entry] }
const row = { number: 1204, cells: ['=1+2', '<x>'] }
const sheet = {
  kind: 'spreadsheet', sheets: ['Vazia', 'Ações'], sheet: 1,
  offset: 0, total: 1, limit: 100, columns: ['A', 'XFD'], rows: [row],
}

test('Pacotes aceitam a página final parcial e preservam os valores textuais e endereços da planilha', () => {
  assert.deepEqual(parsePackage(archive).entries, [entry])
  assert.deepEqual(parsePackage(sheet).rows, [row])
  const empty = { ...sheet, total: 0, sheet: 0, rows: [], columns: [] }
  assert.deepEqual(parsePackage(empty), empty)
})

test('Pacotes recusam tipos e intervalos inconsistentes sem aplicar resultados parciais', () => {
  for (const data of [undefined, null, false, 'A', {}, { ...archive, kind: 'image' }, { ...archive, offset: 101 },
    { ...archive, limit: 0 }, { ...archive, limit: 101 }, { ...archive, total: -1 }, { ...archive, total: 1.5 },
    { ...archive, offset: 0 }, { ...archive, entries: [null] }, { ...archive, entries: [{ ...entry, packed: null }] },
    { ...archive, entries: [{ ...entry, directory: 1 }] }, { ...archive, entries: [{ ...entry, encrypted: 'sim' }] }]) {
    assert.throws(() => parsePackage(data), /pacote/)
  }
})

test('Planilhas recusam referências de aba, colunas ou células incompatíveis', () => {
  for (const change of [{ sheet: 2 }, { sheets: null }, { sheets: Array(257).fill('Aba') },
    { columns: ['A', 'B2'] }, { columns: ['A'] }, { rows: [null] }, { rows: [{ ...row, number: 0 }] },
    { rows: [{ ...row, cells: [1, 'a'] }] }, { rows: [] }]) {
    assert.throws(() => parsePackage({ ...sheet, ...change }), /pacote/)
  }
})
