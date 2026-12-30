import assert from 'node:assert/strict'
import test from 'node:test'
import {
  entryKey, fileSize, modifiedDate, readOperationStream, selectionInput, topLevelEntries,
} from '../../resources/js/workspace/projectFileSelection.ts'

test('a seleção identifica os homônimos e agrupa nomes de uma única pasta', () => {
  const root = { path: '', name: 'nota.md', type: 'file' }
  const nested = { path: 'docs', name: 'nota.md', type: 'file' }
  assert.equal(entryKey(root), 'nota.md')
  assert.equal(entryKey(nested), 'docs/nota.md')
  assert.deepEqual(selectionInput([root]), { path: '', items: ['nota.md'] })
  assert.deepEqual(selectionInput([nested, { path: 'docs', name: '0' }]), { path: 'docs', items: ['nota.md', '0'] })
  assert.deepEqual(selectionInput([nested, root]), { entries: [{ path: 'docs', name: 'nota.md' }, { path: '', name: 'nota.md' }] })
})

test('a seleção de uma pasta abrange descendentes, preservando caminhos de prefixo parecido', () => {
  const item = { path: 'A/docs/sub', name: 'parte.txt', type: 'file' }
  const sub = { path: 'A/docs', name: 'sub', type: 'directory' }
  const folder = { path: 'A', name: 'docs', type: 'directory' }
  const other = { path: 'A/docs 2', name: 'parte.txt', type: 'file' }
  assert.deepEqual(topLevelEntries([item, sub, other, folder]), [other, folder])
  assert.deepEqual(topLevelEntries([other, item]), [other, item])
  assert.deepEqual(topLevelEntries([]), [])
})

test('detalhes exibem zero bytes, unidades binárias e data local ou ausente', () => {
  assert.equal(fileSize(0), '0 B')
  assert.equal(fileSize(1023), '1.023 B')
  assert.equal(fileSize(1536), '1,5 KiB')
  assert.equal(fileSize(1024 ** 2), '1 MiB')
  assert.equal(fileSize(1024 ** 4), '1 TiB')
  assert.equal(fileSize(1024 ** 5), '1.024 TiB')
  assert.equal(modifiedDate(null), 'Data indisponível')
  assert.match(modifiedDate(1700000000), /11\/2023/)
})

test('o progresso reconstrói UTF-8 dividido entre leituras e aceita a última linha sem quebra', async () => {
  const entries = [{ path: 'ação', name: '1', status: 'done' }, { path: '', name: '😀', status: 'skipped' }]
  const bytes = new TextEncoder().encode(entries.map(entry => JSON.stringify(entry)).join('\r\n\n'))
  const stream = new ReadableStream({
    start(controller) {
      for (const byte of bytes) controller.enqueue(Uint8Array.of(byte))
      controller.close()
    },
  })
  const seen = []
  await readOperationStream(stream, item => seen.push(item))
  assert.deepEqual(seen, entries)
  assert.equal(stream.locked, false)
})

test('um erro no fim da transmissão preserva os resultados já confirmados e libera o leitor', async () => {
  const first = { path: 'docs', name: 'texto', status: 'done' }
  const stream = new Response(JSON.stringify(first) + '\n{"status":').body
  const seen = []
  await assert.rejects(readOperationStream(stream, item => seen.push(item)), SyntaxError)
  assert.deepEqual(seen, [first])
  assert.equal(stream.locked, false)
  await readOperationStream(new Response('\n').body, assert.fail)
})
