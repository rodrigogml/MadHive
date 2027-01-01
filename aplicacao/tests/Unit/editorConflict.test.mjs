import assert from 'node:assert/strict'
import test from 'node:test'
import { conflictBlocks, conflictLines } from '../../resources/js/documents/editorConflict.ts'
import { useDocumentWindows } from '../../resources/js/documents/useDocumentWindows.ts'

test('Conflitos renovam a aba limpa entre passos do rebase e preservam o rascunho de uma revisão anterior', () => {
  const session = useDocumentWindows()
  const source = { projectId: 'prj', before: { name: 'a.txt', label: 'Atual' }, after: { name: 'a.txt', label: 'Entrada' },
    conflict: { root: '', path: 'a.txt' } }
  const id = session.openComparison({ ...source, key: 'inicial' })
  assert.equal(session.openComparison({ ...source, key: 'novo' }), id)
  assert.equal(session.tabs.value.length, 1)
  session.edits.set(id, { dirty: true })
  assert.equal(session.openComparison({ ...source, key: 'novo' }), id)
  assert.notEqual(session.openComparison({ ...source, key: 'outro' }), id)
  assert.equal(session.tabs.value.length, 2)
  assert.equal(session.documents.get(id).comparison.key, 'novo')
  assert.equal(session.dirty.value, true)
  assert.deepEqual(session.dirtyPaths.value, [])
  assert.equal(session.editedTabs()[0].title, 'Resolver conflito · a.txt')
})

test('Conflitos preservam linhas, CRLF, offsets, marcas Unicode e últimos trechos sem quebra final', () => {
  const prefix = '\ufeff📝\r\n'
  const first = '<<<<<<< HEAD\r\num\r\n=======\r\ndois\r\n>>>>>>> outra\r\n'
  const second = '<<<<<<<< ALT\n|||||||| base\norigem\n========\n>>>>>>>> REM'
  const result = conflictBlocks(prefix + first + 'fim\n' + second)
  const start = prefix.length + first.length + 4
  assert.equal(result.malformed, false)
  assert.deepEqual(result.blocks, [
    { from: prefix.length, to: prefix.length + first.length, ours: 'um\r\n', theirs: 'dois\r\n', base: undefined },
    { from: start, to: start + second.length, ours: '', base: 'origem\n', theirs: '' },
  ])
})

test('Marcadores incompletos, fora de ordem ou com larguras diferentes impedem a confirmação', () => {
  for (const text of ['<<<<<<< HEAD\n', '>>>>>>>', '||||||| base\r', '<<<<<<<\n>>>>>>>>',
    '<<<<<<< HEAD\n<<<<<<< outro\n=======\n>>>>>>>', '<<<<<<<\n=======\n=======\n>>>>>>>',
    '<<<<<<<\n|||||||\n|||||||\n=======\n>>>>>>>', '<<<<<<<\n>>>>>>>']) {
    assert.equal(conflictBlocks(text).malformed, true, text)
  }
  for (const text of ['', 'Sobre\n=======\n', 'x <<<<<<< HEAD', '<<<<<<<literal\n>>>>>>>>literal']) {
    assert.deepEqual(conflictBlocks(text), { blocks: [], malformed: false })
  }
})

test('Seleção parcial no textarea recupera linhas completas do lado original sem converter terminadores', () => {
  const source = 'a\r\nbcd\nef\rgh'
  assert.equal(conflictLines(source, 2, 2), '')
  assert.equal(conflictLines(source, 0, 2), 'a\r\n')
  assert.equal(conflictLines(source, 3, 5), 'bcd\n')
  assert.equal(conflictLines(source, 2, 8), 'bcd\nef\r')
  assert.equal(conflictLines(source, 9, 10), 'gh')
  assert.equal(conflictLines('💛', 0, 2), '💛')
})
