import assert from 'node:assert/strict'
import test from 'node:test'
import { hunkSides, selectedPatch, splitPatch } from '../../resources/js/git/gitPatch.ts'

const header = 'diff --git a/a b/a\nindex 123..456 100644\n--- a/a\n+++ b/a\n'
const first = '@@ -1,2 +1,2 @@\n a\r\n-b\r\n+c\r\n'
const last = '@@ -20 +20 @@ função\n-ç\n\\ No newline at end of file\n+ü\n'
const second = 'diff --git a/b b/b\ndeleted file mode 100644\n--- a/b\n+++ /dev/null\n@@ -1 +0,0 @@\n-b\n'

test('Trechos preservam CRLF, Unicode, exclusões, seleção vazia, completa e parcial', () => {
  const all = header + first + last + second
  const files = splitPatch(all)
  assert.deepEqual(files.map(f => f.path), ['a', 'b'])
  assert.equal(selectedPatch(files, new Set([1, 2, 3])), all)
  assert.equal(selectedPatch(files, new Set([2])), header.replace(/^index .*\n/m, '') + last)
  assert.equal(selectedPatch(files, new Set([3])), second)
  assert.equal(selectedPatch(files, new Set()), '')
  assert.deepEqual(hunkSides(files[0].hunks[0]), { before: 'a\r\nb\r\n', after: 'a\r\nc\r\n' })
  assert.deepEqual(hunkSides(files[0].hunks[1]), { before: 'ç', after: 'ü\n' })
  assert.deepEqual(hunkSides(files[1].hunks[0]), { before: 'b\n', after: '' })
  const created = splitPatch('diff --git a/c b/c\nnew file mode 100644\n--- /dev/null\n+++ b/c\n@@ -0,0 +1 @@\n+novo\n')
  assert.deepEqual(created[0].hunks[0].title, 'L0 → L1 · −0 +1')
  assert.deepEqual(hunkSides(created[0].hunks[0]), { before: '', after: 'novo\n' })
})

test('Trechos separam marcadores sem quebra de linha em cada lado e recusam cabeçalhos sem contexto', () => {
  const body = '@@ -1 +1 @@\n-a\n\\ No newline at end of file\n+b\n\\ No newline at end of file\n'
  assert.deepEqual(hunkSides({ body }), { before: 'a', after: 'b' })
  assert.deepEqual(hunkSides({ body: '@@ -1 +1 @@\n x\n\\ No newline at end of file\n' }), { before: 'x', after: 'x' })
  for (const source of ['', header, header + '@@ ?\n', first, header + first.repeat(2001)]) {
    assert.throws(() => splitPatch(source))
  }
})
