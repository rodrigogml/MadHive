import assert from 'node:assert/strict'
import test from 'node:test'
import { history, redo, undo } from '@codemirror/commands'
import { EditorState } from '@codemirror/state'
import { compareLines, restoreChange, reviewPage } from '../../resources/js/documents/editorDiff.ts'
import { applyEdits } from '../../resources/js/documents/editorFormatting.ts'
import { editorLineEndings, editorText } from '../../resources/js/documents/editorLineEndings.ts'

test('Revisão de arquivos vazios, idênticos, criados e apagados não inventa linha pelo terminador final', () => {
  for (const text of ['', '🐝\r\n', '\r\n\n\r', 'a\nb']) {
    const result = compareLines(text, text)
    assert.deepEqual(result.chunks, [])
    assert.equal(result.added, 0)
    assert.equal(result.removed, 0)
  }
  const source = 'ab\r\ncd\ref\n'
  const created = compareLines('', source)
  assert.equal(created.added, 3)
  assert.equal(created.removed, 0)
  assert.deepEqual(restoreChange(created, '', 0), { from: 0, to: source.length, insert: '' })
  const deleted = compareLines(source, '')
  assert.deepEqual(restoreChange(deleted, source, 0), { from: 0, to: 0, insert: source })
  for (const unified of [true, false]) {
    const added = reviewPage(created, '', source, 0, 0, unified)
    assert.deepEqual(added.rows.map(row => row.right.ending), ['CRLF', 'CR', 'LF'])
    const removed = reviewPage(deleted, source, '', 0, 0, unified)
    assert.deepEqual(removed.rows.map(row => row.left.number), [1, 2, 3])
  }
})

test('Restaurar uma alteração usa posições UTF-16 originais e mantém os demais trechos intactos', () => {
  const before = '🐝\r\nantes\rcorpo\noutra alteração\r\n'
  const after = '🐝\r\ndepois\r\ncorpo\nfim'
  const result = compareLines(before, after)
  assert.equal(result.chunks.length, 2)
  assert.deepEqual(restoreChange(result, before, 0), { from: 4, to: 12, insert: 'antes\r' })
  assert.deepEqual(restoreChange(result, before, 1), { from: 18, to: 21, insert: 'outra alteração\r\n' })
  const { from, to, insert } = restoreChange(result, before, 0)
  assert.equal(after.slice(0, from) + insert + after.slice(to), '🐝\r\nantes\rcorpo\nfim')
  const { rows } = reviewPage(result, before, after, 1, 0, false)
  assert.deepEqual(rows.map(row => row.chunk), [undefined, 0, undefined, 1])
  assert.deepEqual(rows.map(row => row.right.number), [1, 2, 3, 4])
  assert.equal(rows[3].right.ending, 'Fim')
})

test('Revisão identifica inclusive alterações somente de CRLF, CR, LF e última quebra', () => {
  const before = 'a\r\nb\rc\nd'
  const after = 'a\rb\nc\r\nd\n'
  const result = compareLines(before, after)
  const { rows } = reviewPage(result, before, after, 0, 0, true)
  assert.deepEqual(rows.map(row => (row.left ?? row.right).ending), ['CRLF', 'CR', 'LF', 'Fim', 'CR', 'LF', 'CRLF', 'LF'])
  assert.ok(rows.every(row => (row.left ?? row.right).pieces.every(piece => !piece.changed)))
  assert.deepEqual(restoreChange(result, before, 0), { from: 0, to: after.length, insert: before })
})

test('Restaura e desfaz cada trecho de forma independente mesmo quando só o terminador mudou', () => {
  const before = 'a\r\nb\nc\rd\n', after = 'a\rb\nc\r\r\nd\n'
  const result = compareLines(before, after)
  const view = {
    state: EditorState.create({ doc: after, extensions: [editorLineEndings(after), history()] }),
    dispatch(update) { view.state = update.newDoc ? update.state : view.state.update(update).state },
  }
  applyEdits(view, [restoreChange(result, before, 1)])
  assert.equal(editorText(view.state), 'a\rb\nc\rd\n')
  applyEdits(view, [restoreChange(result, before, 0)])
  assert.equal(editorText(view.state), before)
  undo(view)
  assert.equal(editorText(view.state), 'a\rb\nc\rd\n')
  undo(view)
  assert.equal(editorText(view.state), after)
  redo(view)
  redo(view)
  assert.equal(editorText(view.state), before)
})

test('O realce isola caracteres substituídos, acrescentados e removidos sem dividir pares Unicode', () => {
  const before = 'A🐝Z\nfim\npré-x\n!xyz\n'
  const after = 'A🐛Z\nfim aqui\npré-\nxyz\n'
  const result = compareLines(before, after)
  const { rows } = reviewPage(result, before, after, 0, 0, false)
  assert.equal(rows[0].left.ending, '')
  assert.deepEqual(rows[0].left.pieces, [
    { text: 'A', changed: false }, { text: '🐝', changed: true }, { text: 'Z', changed: false },
  ])
  assert.equal(rows[0].right.pieces[1].text, '🐛')
  assert.deepEqual(rows[1].right.pieces[1], { text: ' aqui', changed: true })
  assert.equal(rows[2].left.pieces[1].text, 'x')
  assert.deepEqual(rows[3].right.pieces, [{ text: 'xyz', changed: false }])
})

test('O contexto de mudanças próximas aparece uma única vez e marca lacunas entre trechos distantes', () => {
  const before = 'antes\n' + 'igual\n'.repeat(20) + 'fim'
  const after = 'depois\nmais\n' + 'igual\n'.repeat(20) + 'fim!'
  const result = compareLines(before, after)
  const { rows } = reviewPage(result, before, after, 1, 0, true)
  assert.equal(rows.filter(row => row.gap).length, 1)
  assert.equal(rows.length, 18)
  assert.equal(rows[3].left.number, 2)
  assert.equal(rows[3].right.number, 3)
  assert.equal(rows.at(-1).right.number, 23)
})

test('Muitos trechos permanecem navegáveis em sequência, sem mostrar trechos alheios no contexto', () => {
  const before = 'igual\nA\n'.repeat(18)
  const after = 'igual\nB\n'.repeat(18)
  const result = compareLines(before, after)
  assert.equal(result.chunks.length, 18)
  const { rows } = reviewPage(result, before, after, 12, 0, false)
  assert.deepEqual(rows.map(row => row.left.number), [25, 26, 27])
  assert.deepEqual(rows.map(row => row.chunk), [undefined, 12, undefined])
})

test('A página de um trecho longo limita somente a exibição e a restauração sempre abrange o trecho inteiro', () => {
  const before = 'início\n' + 'A\n'.repeat(201) + 'fim'
  const after = 'início\n' + 'B\n'.repeat(201) + 'fim'
  const result = compareLines(before, after)
  const first = reviewPage(result, before, after, 0, 0, false)
  const middle = reviewPage(result, before, after, 0, 1, false)
  const last = reviewPage(result, before, after, 0, 2, true)
  assert.equal(first.pages, 3)
  assert.equal(first.rows.length, 101)
  assert.equal(middle.rows[0].left.number, 102)
  assert.equal(middle.rows.length, 100)
  assert.equal(last.rows.length, 3)
  assert.equal(last.rows[0].left.number, 202)
  assert.equal(last.rows.at(-1).left.number, 203)
  assert.deepEqual(restoreChange(result, before, 0), { from: 7, to: 409, insert: 'A\n'.repeat(201) })
})

test('O worker transfere posições sem perder a identidade de mais de 65 mil linhas distintas', async t => {
  t.after(() => { delete globalThis.self })
  const prefix = Array.from({ length: 66_000 }, (_, i) => i + '\n').join('')
  let result
  globalThis.self = {
    postMessage(data, options) { result = structuredClone(data, options) },
  }
  await import('../../resources/js/documents/editorDiff.worker.ts')
  self.onmessage({ data: [prefix + 'A', prefix + 'B'] })
  assert.equal(result.chunks[0].fromA, 66_000)
  assert.deepEqual(restoreChange(result, prefix + 'A', 0), { from: prefix.length, to: prefix.length + 1, insert: 'A' })
})
