import assert from 'node:assert/strict'
import test from 'node:test'
import { fixed, progress, reviewKey, savedPair, saveReview } from '../../resources/js/git/gitReview.ts'
import { empty, head, pair as compare, revision } from '../../resources/js/git/gitPanel.ts'
import { compareLines, restoreChange, reviewPage } from '../../resources/js/documents/editorDiff.ts'

test('Git revisa palavras Unicode e terminadores sem transformar os textos do preparo', () => {
  const before = 'const chave = "ação01"\t\r\nfim\n'
  const after = 'const chave = "ação02"\t\nfim\n'
  const diff = compareLines(before, after)
  const [row, context] = reviewPage(diff, before, after, 0, 0, false, true, true).rows
  assert.deepEqual(row.left.pieces.filter(x => x.changed).map(x => x.text), ['ação01'])
  assert.deepEqual(row.right.pieces.filter(x => x.changed).map(x => x.text), ['ação02'])
  assert.equal(row.left.ending, 'CRLF')
  assert.equal(row.right.ending, 'LF')
  assert.equal(context.left.ending, 'LF')
  for (const text of ['hoje 🐝', 'hoje 🐞', 'a'.repeat(25000)]) {
    const parts = reviewPage(compareLines('', text), '', text, 0, 0, true, true).rows[0].right.pieces
    assert.equal(parts.map(x => x.text).join(''), text)
  }
  const long = 'a'.repeat(25000)
  assert.deepEqual(reviewPage(compareLines(long, 'b'), long, 'b', 0, 0, false, true).rows[0].left.pieces, [{ text: long, changed: true }])
  assert.deepEqual(restoreChange(diff, before, 0), { from: 0, to: after.indexOf('fim'), insert: before.slice(0, before.indexOf('fim')) })
})

test('Git guarda progresso por projeto, raiz e par ordenado de hashes, sem atribuí-lo a versões móveis', t => {
  const a = '0'.repeat(40), b = 'b'.repeat(64)
  const pair = { from: a, to: b, fromLabel: 'A', toLabel: 'B' }
  assert.equal(head({ head: null }), empty)
  assert.deepEqual(compare(revision(a), head({ head: b })), {
    from: a, fromLabel: '00000000', to: b, toLabel: 'HEAD · bbbbbbbb',
  })
  const key = reviewKey('id', 'raiz', pair)
  assert.notEqual(key, reviewKey('id', 'raiz'))
  for (const revision of ['', 'disk', 'HEAD', 'index', 'worktree:' + b, a + 'f']) assert.equal(fixed(revision), false)
  assert.equal(fixed(a) && fixed(b), true)
  assert.notEqual(key, reviewKey('id', 'raiz', { from: b, to: a }))
  assert.notEqual(key, reviewKey('outro', 'raiz', pair))
  assert.notEqual(key, reviewKey('id', '', pair))
  const store = new Map()
  const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage')
  t.after(() => original ? Object.defineProperty(globalThis, 'localStorage', original) : delete globalThis.localStorage)
  Object.defineProperty(globalThis, 'localStorage', { configurable: true, value: {
    setItem: (k, value) => store.set(k, value), getItem: k => store.get(k), removeItem: k => store.delete(k),
  } })
  assert.equal(saveReview(key, pair), true)
  assert.deepEqual(savedPair(key), pair)
  assert.equal(saveReview(key), true)
  assert.equal(savedPair(key), undefined)
  assert.deepEqual(progress(key, new Set()), { reviewed: new Set(), last: '', tree: false })
  saveReview(key, { last: 'a', reviewed: ['a', 'b'], tree: true })
  assert.deepEqual(progress(key, new Set(['a'])), { reviewed: new Set(['a']), tree: true, last: 'a' })
  assert.deepEqual(progress(key, new Set(['b'])), { reviewed: new Set(['b']), tree: true, last: '' })
  store.set(key, '{')
  assert.equal(savedPair(key), undefined)
  assert.equal(progress(key, new Set()).reviewed.size, 0)
  Object.defineProperty(globalThis, 'localStorage', { configurable: true, get() { throw Error() } })
  assert.equal(saveReview(key, pair), false)
  assert.equal(savedPair(key), undefined)
})
