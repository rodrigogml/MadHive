import test from 'node:test'
import assert from 'node:assert/strict'
import { EditorState } from '@codemirror/state'
import { foldable, indentUnit } from '@codemirror/language'
import { insertNewlineAndIndent } from '@codemirror/commands'
import { editorIndent, editorLanguage } from '../../resources/js/documents/editorLanguage.ts'
import { editorLineEndings, editorText } from '../../resources/js/documents/editorLineEndings.ts'

test('Código, marcação e dados mantêm a fonte ao reconhecer blocos recolhíveis', async () => {
  for (const [file, doc] of [
    ['api.TS', 'function soma(a: number) {\r\n  return a\r\n}'],
    ['artigo.md', '# Título\n\nParágrafo **forte**'],
    ['pagina.html', '<div>\n  <strong>Texto</strong>\n</div>'],
    ['dados.xml', '<pai>\r<filho/>\r</pai>'],
    ['consulta.py', 'def nome():\n    return "nome"'],
    ['composer.lock', '{\n "versao":1\n}'],
  ]) {
    const language = await editorLanguage(file)
    assert.ok(language, file)
    const state = EditorState.create({ doc, extensions: [editorLineEndings(doc), language] })
    assert.ok(foldable(state, 0, state.doc.line(1).to), file)
    assert.equal(editorText(state), doc)
  }
})

test('Enter mantém o recuo detectado e a quebra original no corpo de uma função', async () => {
  const doc = 'function f() {\r\n\treturn 1\r\n}'
  const unit = editorIndent('f.js', doc)
  assert.equal(unit, '\t')
  const state = EditorState.create({
    doc, selection: { anchor: doc.indexOf('\r') },
    extensions: [editorLineEndings(doc), await editorLanguage('f.js'), indentUnit.of(unit)],
  })
  let changed
  assert.ok(insertNewlineAndIndent({ state, dispatch: tr => { changed = editorText(tr.state) } }))
  assert.equal(changed, 'function f() {\r\n\t\r\n\treturn 1\r\n}')
  assert.equal(editorIndent('f.py', ''), '    ')
  assert.equal(editorIndent('f.py', 'def f():\n  pass'), '  ')
  assert.equal(editorIndent('f.js', ''), '  ')
  assert.equal(editorIndent('README', 'Texto simples'), '  ')
})

test('Arquivos sem gramática usam edição simples e as variantes de código carregam sob demanda', async () => {
  for (const name of ['LEIA-ME', 'notas.txt', 'lista.csv']) assert.equal(await editorLanguage(name), undefined)
  for (const name of ['a.jsx', 'b.tsx', 'a.java', 'b.php', 'c.h', 'd.rs', 'e.vue', 'f.svg', 'g.xsd', 'h.jsonl', 'i.css', 'j.yaml']) {
    assert.ok(await editorLanguage(name), name)
  }
})
