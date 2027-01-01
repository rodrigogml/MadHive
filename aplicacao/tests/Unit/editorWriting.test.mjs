import assert from 'node:assert/strict'
import test from 'node:test'
import { EditorSelection, EditorState } from '@codemirror/state'
import { EditorView, keymap } from '@codemirror/view'
import { history, insertNewlineAndIndent, undo } from '@codemirror/commands'
import { indentUnit } from '@codemirror/language'
import {
  clearSnippet, CompletionContext, hasNextSnippetField, nextSnippetField, prevSnippetField,
} from '@codemirror/autocomplete'
import { editorLanguage } from '../../resources/js/documents/editorLanguage.ts'
import { editorLineEndings, editorText } from '../../resources/js/documents/editorLineEndings.ts'
import { registerWritingView, writingCommands, writingSupport, writingSource } from '../../resources/js/documents/editorWriting.ts'
import {
  writingLanguage, languageModels, languageWords,
} from '../../resources/js/documents/editorWritingCatalog.ts'
import {
  chooseWritingPreferences, readWritingPreferences, writingDefaults, writingPreferences,
} from '../../resources/js/documents/editorWritingPreferences.ts'
import { deleteEmptyPairs, pairInput } from '../../resources/js/documents/editorWritingPairs.ts'

async function editor(doc = '', name = 'A.java', selection, options, locked = false) {
  const language = writingLanguage(name)
  const prefs = { ...writingDefaults, ...options }
  const support = await editorLanguage(name)
  const view = {
    state: EditorState.create({
      doc, selection: selection ?? { anchor: doc.replace(/\r\n/g, '\n').length },
      extensions: [
        EditorState.allowMultipleSelections.of(true), EditorState.readOnly.of(locked),
        editorLineEndings(doc), history(), indentUnit.of('    '), writingSupport(name, prefs), support ?? [],
      ],
    }),
    dispatch(tr) { view.state = tr.state },
    type(ch) {
      const { state } = view
      const pair = pairInput(state, ch, language, prefs)
      view.dispatch(pair ?? state.update(state.replaceSelection(ch)))
      return !!pair
    },
    text() { return editorText(view.state) },
    selected() { return view.state.selection.ranges.map(r => view.state.sliceDoc(r.from, r.to)) },
    query(explicit = false, views) {
      const context = new CompletionContext(view.state, view.state.selection.main.head, explicit)
      return writingSource(language, prefs, views)(context)?.options ?? []
    },
    command(label) { return writingCommands(name).find(command => command.label === label) },
  }
  return view
}

test('Preferências de escrita respeitam os tipos, limites, corrupção e indisponibilidade do armazenamento', t => {
  const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage')
  const saved = new Map()
  t.after(() => {
    writingPreferences.value = writingDefaults
    if (original) Object.defineProperty(globalThis, 'localStorage', original)
    else delete globalThis.localStorage
  })
  Object.defineProperty(globalThis, 'localStorage', {
    configurable: true, value: { getItem: key => saved.get(key), setItem: (key, value) => saved.set(key, value) },
  })
  assert.deepEqual(readWritingPreferences(), writingDefaults)
  const options = { ...writingDefaults, automatic: false, threshold: 8, otherTabs: true }
  chooseWritingPreferences(options)
  options.threshold = 2
  assert.equal(writingPreferences.value.threshold, 8)
  assert.deepEqual(readWritingPreferences(), writingPreferences.value)
  const [key] = saved.keys()
  for (const bad of ['null', '{', '{"threshold":9}', '{"threshold":0}', '{"threshold":1.5}', '{"automatic":"false"}']) {
    saved.set(key, bad)
    assert.deepEqual(readWritingPreferences(), writingDefaults)
  }
  delete globalThis.localStorage
  chooseWritingPreferences({ ...writingDefaults, threshold: 1 })
  assert.equal(writingPreferences.value.threshold, 1)
  assert.deepEqual(readWritingPreferences(), writingDefaults)
})

test('Delimitadores fecham, avançam sem duplicação e Backspace só apaga pares gerados', async () => {
  for (const [left, right] of ['()', '[]', '{}', '""', "''", '``']) {
    const view = await editor('', 'a.ts')
    assert.equal(view.type(left), true)
    assert.equal(view.text(), left + right)
    assert.equal(view.state.selection.main.head, 1)
    assert.equal(deleteEmptyPairs(view), true)
    assert.equal(view.text(), '')
    view.type(left)
    assert.equal(view.type('abc'), false)
    assert.equal(deleteEmptyPairs(view), false)
    assert.equal(view.type(right), true)
    assert.equal(view.text(), left + 'abc' + right)
    assert.equal(view.state.selection.main.head, 5)
    const old = await editor(left + right, 'a.ts', { anchor: 1 })
    assert.equal(deleteEmptyPairs(old), false)
  }
  const nested = await editor()
  for (const ch of '([{x}])') nested.type(ch)
  assert.equal(nested.text(), '([{x}])')
  assert.equal(nested.type(')'), false)
})

test('Pares respeitam literais, comentários, escapes, nomes com apóstrofo e preferências de digitação', async () => {
  for (const [name, doc, ch, pos] of [
    ['a.js', '// comentário ', '('], ['a.ts', '/* bloco */', '{', 4], ['a.java', '"texto "', '[', 7],
    ['a.java', 'String s = "', '{'], ['a.py', '# nota ', '['], ['a.md', '`texto `', '(', 7],
    ['a.java', 'abc', '(', 0], ['a.txt', "d", "'"], ['a.json', '', "'"], ['a.java', '', '`'],
    ['a.js', '\\', '"'], ['a.js', '"x\\"', '('], ['a.xml', '<a b="valor ">', '[', 12],
  ]) {
    const view = await editor(doc, name, { anchor: pos ?? doc.length })
    assert.equal(view.type(ch), false, name + ' ' + doc + ch)
  }
  for (const doc of ['"abc"', '/* fechado */', '\\\\']) assert.ok((await editor(doc)).type('('))
  assert.ok((await editor('"abc" + x-- ')).type('('))
  assert.ok((await editor('/* fechado */ ')).type('('))
  assert.equal((await editor('/* aberto ')).type('('), false)
  assert.equal((await editor('SELECT -- nota ', 'a.sql')).type('('), false)
  for (const [key, ch] of [['parentheses', '('], ['brackets', '['], ['braces', '{'], ['quotes', '"']]) {
    assert.equal((await editor('', 'A.java', undefined, { [key]: false })).type(ch), false)
  }
  const literal = await editor('abc', 'a.md', { anchor: 0, head: 3 }, { surround: false })
  assert.equal(literal.type('('), false)
  assert.equal(literal.text(), '(')
})

test('Seleções vizinhas, reversas, mistas e múltiplos cursores preservam posições e terminadores', async () => {
  const selected = await editor('a\r\nb\nc', 'a.md', EditorSelection.create([
    EditorSelection.range(3, 0), EditorSelection.range(3, 5),
  ]))
  selected.type('(')
  assert.equal(selected.text(), '(a\r\nb)(\nc)')
  assert.deepEqual(selected.selected(), ['a\nb', '\nc'])
  assert.equal(selected.state.selection.main.head, 1)
  assert.ok(undo(selected))
  assert.equal(selected.text(), 'a\r\nb\nc')
  const doc = await editor('a\nb', 'a.java', EditorSelection.create([EditorSelection.cursor(1), EditorSelection.cursor(3)]))
  doc.type('[')
  assert.ok(deleteEmptyPairs(doc))
  assert.equal(doc.text(), 'a\nb')
  doc.type('[')
  doc.type(']')
  assert.equal(doc.text(), 'a[]\nb[]')
  const mixed = await editor('A\n// nota ', 'a.java', EditorSelection.create([EditorSelection.cursor(1), EditorSelection.cursor(10)]))
  assert.ok(mixed.type('('))
  assert.equal(mixed.text(), 'A()\n// nota (')
})

test('Digitação ignora composição, diferenças de seleção e editores bloqueados. Enter segue o recuo escolhido', async () => {
  const view = await editor('if (ok) {', 'A.java')
  const [handler] = view.state.facet(EditorView.inputHandler)
  assert.equal(handler({ ...view, composing: true }, 9, 9, '('), false)
  assert.equal(handler(view, 8, 9, '('), false)
  assert.equal(handler(view, 9, 10, '('), false)
  assert.equal(handler(view, 9, 9, 'x'), false)
  assert.equal(handler(view, 9, 9, '('), true)
  const block = await editor('class Exemplo { void f() { if (ok) ')
  block.type('{')
  insertNewlineAndIndent(block)
  assert.match(block.text(), /\{\n    \n\}$/)
  const disabled = await editor('  if (ok) {}', 'a.java', { anchor: 11 }, { indent: false })
  const enter = disabled.state.facet(keymap).flat().findLast(k => k.key === 'Enter')
  assert.ok(enter.run(disabled))
  assert.equal(disabled.text(), '  if (ok) {\n  }')
  const locked = await editor('foo', 'a.java', undefined, undefined, true)
  assert.equal(enter.run(locked), false)
  assert.equal(deleteEmptyPairs(locked), false)
  assert.equal(pairInput(locked.state, '(', 'java', writingDefaults), undefined)
  assert.deepEqual(locked.query(true), [])
})

test('Markdown envolve sem destruir o original e HTML/XML vinculam os dois nomes de tag', async () => {
  for (const [kind, result] of [
    ['negrito', '**item**'], ['itálico', '*item*'], ['tachado', '~~item~~'], ['código', '`item`'], ['link', '[item](endereço)'],
  ]) {
    const view = await editor('item', 'a.md', { anchor: 4, head: 0 })
    const command = view.command('Envolver com ' + kind)
    assert.ok(command.available(view.state))
    assert.ok(command.run(view))
    assert.equal(view.text(), result)
    assert.deepEqual(view.selected(), [kind === 'link' ? 'endereço' : 'item'])
    assert.ok(undo(view))
    assert.equal(view.text(), 'item')
    const empty = await editor('', 'a.md')
    assert.equal(command.run(empty), false)
  }
  for (const name of ['a.xml', 'a.html']) {
    const source = '#{literal}\r\na\nb'
    const view = await editor(source, name, { anchor: 0, head: source.length - 1 })
    const command = view.command('Envolver com tag')
    assert.ok(command.run(view))
    assert.equal(view.text(), '<tag>' + source + '</tag>')
    assert.deepEqual(view.selected(), ['tag', 'tag'])
    assert.equal(command.run(view), false)
    view.type('elemento')
    assert.equal(view.text(), '<elemento>' + source + '</elemento>')
  }
})

test('O primeiro modelo Java vincula os índices, percorre os campos e preserva as quebras da linha', async () => {
  const view = await editor('a\n    for\r\nb', 'a.java', { anchor: 9 })
  const [model] = view.query()
  assert.equal(model.label, 'for')
  assert.equal(model.type, 'snippet')
  model.apply(view, model, 6, 9)
  assert.equal(view.text(), 'a\n    for (int i = 0; i < limite; i++) {\r\n        \r\n    }\r\nb')
  assert.deepEqual(view.selected(), ['i', 'i', 'i'])
  view.type('indice')
  assert.match(view.text(), /int indice = 0; indice < limite; indice\+\+/)
  assert.equal(view.query(true).length, 0)
  assert.ok(nextSnippetField(view))
  assert.deepEqual(view.selected(), ['limite'])
  assert.ok(prevSnippetField(view))
  assert.deepEqual(view.selected(), ['indice', 'indice', 'indice'])
  assert.ok(nextSnippetField(view))
  assert.ok(nextSnippetField(view))
  assert.equal(hasNextSnippetField(view.state), false)
  const simple = await editor('if')
  assert.equal(simple.query().length, 0)
  const [conditional] = simple.query(true)
  conditional.apply(simple, conditional, 0, 2)
  assert.ok(clearSnippet(simple))
  assert.equal(hasNextSnippetField(simple.state), false)
})

test('Sugestões manuais, automáticas e fontes respeitam contexto, preferências e origem do símbolo', async () => {
  const java = await editor('class NomeCliente { String nomeCompleto; void nomeExato() {}\n nom')
  const byName = new Map(java.query().map(o => [o.label, o.type]))
  assert.equal(byName.get('nomeCompleto'), 'variable')
  assert.equal(byName.get('NomeCliente'), 'class')
  assert.equal(byName.get('nomeExato'), 'function')
  assert.equal((await editor('pub')).query()[0].label, 'public')
  assert.equal((await editor('class X { // pub')).query().length, 0)
  assert.equal((await editor('objeto.pub')).query().length, 0)
  const quiet = await editor('abcde abc', 'a.txt', undefined, { automatic: false })
  assert.equal(quiet.query().length, 0)
  assert.equal(quiet.query(true)[0].label, 'abcde')
  const code = await editor('if', 'a.js', undefined, { threshold: 2 })
  assert.equal(code.query()[0].label, 'if')
  assert.equal(code.command('Mostrar sugestões').key, 'Ctrl-Space')
  const mirrored = new CompletionContext(java.state, java.state.doc.length, false, { hasFocus: false })
  assert.equal(writingSource('java', writingDefaults)(mirrored), null)
  assert.equal((await editor('for', 'a.java', undefined, { words: false, language: false, snippets: false })).query().length, 0)
  assert.equal((await editor('f', 'a.java', undefined, { snippets: false })).query(true)[0].type, 'keyword')
  assert.equal((await editor('ab', 'a.txt', { anchor: 0, head: 2 })).query(true).length, 0)
  assert.equal((await editor('<div pla', 'a.html')).query()[0].label, 'placeholder')
  assert.equal((await editor('<section><art', 'a.html')).query()[0].label, 'article')
  assert.equal((await editor('background-c', 'a.css')).query()[0].label, 'background-color')
  assert.equal((await editor('SELECT', 'A.SQL')).query()[0].label, 'select')
  assert.equal((await editor('<raiz atributo="x"><rai', 'a.xml')).query()[0].type, 'class')
  assert.equal((await editor('<raiz atributo="x" atr', 'a.xml')).query()[0].type, 'property')
  assert.equal((await editor('desconhecido des', 'a.txt')).query()[0].boost, 3)
  assert.equal((await editor('açãoAcentuada açã', 'a.txt')).query()[0].label, 'açãoAcentuada')
  assert.equal((await editor('for\nfor', 'a.java', EditorSelection.create([EditorSelection.cursor(3), EditorSelection.cursor(7)]))).query().some(o => o.type === 'snippet'), false)
})

test('Sugestões reconhecem prefixos distantes e usam outras abas somente enquanto abertas e mediante opção', async () => {
  const lines = ['ApenasDistante', ...Array.from({ length: 1600 }, (_, i) => 'palavra' + i), 'Ape']
  const view = await editor(lines.join('\n'), 'a.txt')
  assert.equal(view.query()[0].label, 'ApenasDistante')
  assert.equal(view.query()[0].boost, 0)
  const external = await editor('ApenasExterno', 'outro.txt')
  assert.deepEqual(view.query(false, [external]).map(o => o.label), ['ApenasDistante'])
  const live = await editor('Ape', 'a.txt', undefined, { otherTabs: true })
  const tab = registerWritingView(external)
  assert.equal(live.query()[0].label, 'ApenasExterno')
  tab.destroy()
  assert.deepEqual(live.query(), [])
  assert.equal((await editor('')).query().length, 0)
  assert.ok((await editor('')).query(true).length)
  assert.equal(live.query(false, [live, external])[0].detail, 'Outra aba')
  const many = await editor(lines.join('\n') + ' pal', 'a.txt')
  assert.equal(many.query().length, 256)
  const extra = await editor('pal', 'a.txt', undefined, { otherTabs: true })
  assert.equal(extra.query(false, [many]).length, 256)
  const dense = await editor('a'.repeat(110) + ' ' + Array.from({ length: 4100 }, (_, i) => 'b' + i).join(' ') + ' aaa', 'a.txt')
  assert.deepEqual(dense.query(), [])
  const local = await editor(Array.from({ length: 600 }, (_, i) => 'palavra' + i).join(' ') + ' pal', 'a.txt')
  assert.equal(local.query().length, 256)
})

test('Todos os modelos são aplicáveis, com linguagem de marcação e catálogo específico por extensão', async () => {
  assert.equal(languageWords('jsx', 'const ').includes('const'), true)
  assert.equal(languageWords('html', '').includes('title'), true)
  assert.equal(languageWords('xml', '').length, 0)
  assert.equal(languageWords('sql', '').includes('SELECT'), true)
  assert.deepEqual(languageModels('text'), [])
  for (const ext of ['java', 'php', 'js', 'ts', 'jsx', 'tsx', 'py', 'cpp', 'rs', 'html', 'xml', 'svg', 'xsd', 'vue', 'css', 'md', 'sql']) {
    const models = languageModels(writingLanguage('file.' + ext))
    assert.ok(models.length, ext)
    for (const model of models) {
      const view = await editor('', 'x.txt')
      model.apply(view, model, 0, 0)
      assert.ok(view.text().length, model.label)
      assert.doesNotMatch(view.text(), /#\{/, ext + ' ' + model.label)
    }
  }
})
