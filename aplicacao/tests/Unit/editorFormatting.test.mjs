import test from 'node:test'
import assert from 'node:assert/strict'
import { EditorSelection, EditorState } from '@codemirror/state'
import { history, undo, redo } from '@codemirror/commands'
import { analyzeSource } from '../../resources/js/documents/analysis/analyze.ts'
import { readerLanguage } from '../../resources/js/documents/analysis/language.ts'
import { editorLineEndings, editorText } from '../../resources/js/documents/editorLineEndings.ts'
import { applyEdits, canFormat, formatPreview, selectionRanges } from '../../resources/js/documents/editorFormatting.ts'

function editor(doc, selection) {
  const view = {
    state: EditorState.create({ doc, selection, extensions: [
      history(), editorLineEndings(doc), EditorState.allowMultipleSelections.of(true),
    ] }),
    dispatch(tr) { view.state = tr.state ?? view.state.update(tr).state },
  }
  return view
}

test('A prévia reutiliza o formatador de cada linguagem e só aceita alterações de espaço', () => {
  for (const name of ['arquivo.txt', 'registros.jsonl', 'dados.ndjson', 'dados.csv', 'yaml.yml', 'Guia.md']) {
    assert.equal(canFormat(name), false, name)
  }
  const files = {
    'Conta.java': 'class Conta{int valor=2;}', 'app.ts': 'function add(a:number){return a+2;}',
    'tema.css': 'a{color:red;}', 'base.xml': '<base><a/><b/></base>', 'mapa.json': '{"a":3,"b":2}',
    'home.html': '<main><p>A</p><p>B</p></main>',
  }
  for (const [name, source] of Object.entries(files)) {
    assert.ok(canFormat(name), name)
    const result = analyzeSource(source, readerLanguage(name))
    assert.equal(result.formatted, true, name)
    const preview = formatPreview(source, result.edits)
    assert.notEqual(preview.text, source, name)
    assert.equal(preview.text.replace(/\s/g, ''), source.replace(/\s/g, ''), name)
    const view = editor(source)
    assert.ok(applyEdits(view, preview.changes))
    assert.equal(editorText(view.state), preview.text)
    assert.ok(undo(view))
    assert.equal(editorText(view.state), source)
    assert.ok(redo(view))
    assert.equal(editorText(view.state), preview.text)
  }
  assert.throws(() => formatPreview('a', [{ from: 0, to: 1, insert: ' ' }]), /incompatível/)
})

test('As alterações respeitam os dois limites de cada seleção, inclusive no meio de um arquivo com CRLF', () => {
  const text = 'a:b\r\nc:d\ne:f\rg:h'
  const view = editor(text, EditorSelection.create([
    EditorSelection.range(0, 3), EditorSelection.cursor(5), EditorSelection.range(11, 8),
  ]))
  const ranges = selectionRanges(view.state)
  assert.deepEqual(ranges, [{ from: 0, to: 3 }, { from: 9, to: 12 }])
  const edits = [14, 12, 11, 9, 7, 3, 2, 0].map(from => ({ from, to: from, insert: ' ' }))
  const preview = formatPreview(text, edits, ranges)
  assert.equal(preview.text, 'a: b\r\nc:d\ne: f\rg:h')
  assert.ok(applyEdits(view, preview.changes))
  assert.equal(editorText(view.state), preview.text)
  assert.ok(undo(view))
  assert.equal(editorText(view.state), text)
  assert.deepEqual(selectionRanges(view.state), ranges)
})

test('Preserva quebras existentes e acompanha o terminador local ao introduzir linhas em texto misto', () => {
  const text = 'ab\r\ncd\ref'
  const edits = [1, 5, 8].map(from => ({ from, to: from, insert: '\n' }))
  edits.push({ from: 2, to: 4, insert: '\n' })
  const preview = formatPreview(text, edits)
  assert.equal(preview.text, 'a\r\nb\r\nc\rd\re\rf')
  assert.equal(preview.changes.length, 3)
  const view = editor(text)
  assert.ok(applyEdits(view, preview.changes))
  assert.equal(editorText(view.state), preview.text)
  assert.ok(undo(view))
  assert.equal(editorText(view.state), text)
})

test('Restaurar um trecho recolhe a seleção interna e admite desfazer e refazer', () => {
  const view = editor('abcd', { anchor: 1, head: 2 })
  const changes = [{ from: 0, to: 4, insert: 'x' }]
  assert.ok(!applyEdits(view, []))
  assert.ok(!applyEdits({ state: EditorState.create({ extensions: [EditorState.readOnly.of(true)] }) }, changes))
  assert.ok(applyEdits(view, changes))
  assert.ok(view.state.selection.main.empty)
  assert.ok(undo(view))
  assert.deepEqual(selectionRanges(view.state), [{ from: 1, to: 2 }])
  assert.ok(redo(view))
  assert.ok(view.state.selection.main.empty)
})
