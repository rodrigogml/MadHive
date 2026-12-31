import assert from 'node:assert/strict'
import test from 'node:test'
import { createLayout, nodeAt, outline, sourceView } from '../../resources/js/documents/analysis/layout.ts'
import { markdownSections } from '../../resources/js/documents/analysis/markdownStructure.ts'
import { analyzeSource } from '../../resources/js/documents/analysis/analyze.ts'
import { readerLanguage } from '../../resources/js/documents/analysis/language.ts'
import { readAnalysis } from '../../resources/js/documents/analysis/readAnalysis.ts'

test('as bordas de um token não englobam as quebras novas e a posição volta à fonte original', () => {
  const text = 'x{🐝;}'
  const layout = createLayout(text, [{ from: 5, to: 5, insert: '\n' }, { from: 2, to: 2, insert: '\n  ' }])
  assert.equal(layout.text, 'x{\n  🐝;\n}')
  assert.deepEqual(layout.generated, [{ from: 2, to: 3 }, { from: 3, to: 5 }, { from: 8, to: 9 }])
  assert.equal(layout.display(2, true), 2)
  assert.equal(layout.display(2), 5)
  assert.equal(layout.original(3), 2)
  for (let i = 0; i <= text.length; i++) assert.equal(layout.original(layout.display(i)), i)
  const tree = outline([
    { from: 2, to: 4, label: '🐝', kind: 'token' },
    { from: 0, to: 6, label: 'x', kind: 'function', foldFrom: 2, foldTo: 5 },
  ])
  assert.equal(tree[1].parent, 0)
  assert.ok(tree[0].children)
  assert.equal(nodeAt(tree, 2), tree[1])
  assert.equal(nodeAt(tree, 4), tree[0])
  assert.equal(nodeAt([], 0), undefined)
  assert.equal(outline([{ ...tree[0], to: 1 }, tree[0]])[1].parent, 0)
  const spans = [{ from: 2, to: 4, style: 'tok-string' }]
  const raw = sourceView(text, tree, spans)
  const display = sourceView(text, tree, spans, layout)
  assert.equal(raw.text, text)
  assert.deepEqual(raw.highlights, spans)
  assert.deepEqual(raw.folds[0], { id: 0, label: 'x', from: 2, to: 5, start: 0 })
  assert.deepEqual(display.folds[0], { id: 0, label: 'x', from: 2, to: 9, start: 0 })
  assert.deepEqual(display.highlights, [{ from: 5, to: 7, style: 'tok-string' }])
})

test('a apresentação distingue o recuo acrescentado e preserva os terminadores existentes', () => {
  const text = 'a\r\n b\rc d  e'
  const result = createLayout(text, [
    { from: 1, to: 4, insert: '\n  ' }, { from: 5, to: 6, insert: '\n' },
    { from: 7, to: 8, insert: ' ' }, { from: 9, to: 11, insert: '' },
  ])
  assert.equal(result.text, 'a\r\n  b\rc de')
  assert.deepEqual(result.generated, [{ from: 4, to: 5 }])
  assert.equal(result.display(10), 10)
  assert.equal(result.original(10), 11)
  assert.equal(result.original(0), 0)
})

test('somente espaços em intervalos válidos podem ser alterados e a saída é limitada', () => {
  for (const [from, to, insert] of [[0, 1, ''], [1, 2, 'x'], [1, 0, ''], [-1, 0, ' '], [1, 4, ''], [1, 1.5, ''], [0.5, 1, '']]) {
    assert.throws(() => createLayout('x z', [{ from, to, insert }]), /incompatível/)
  }
  assert.throws(() => createLayout('a   b', [{ from: 1, to: 3, insert: ' ' }, { from: 2, to: 4, insert: ' ' }]))
  const large = ' '.repeat(2097153)
  assert.throws(() => createLayout(large, []), /excede/)
  assert.throws(() => createLayout('a', [{ from: 1, to: 1, insert: large }]), /excede/)
})

test('títulos repetidos identificados pelo servidor mantêm seções e âncoras diferentes', () => {
  const source = '# Guia\r\n## Parte\r\nUma\r\n## Parte\nDuas\nÚltima\n==='
  const headings = [
    ['Guia', 1, 'guia', 1, 1], ['Parte', 2, 'parte', 2, 2], ['Parte', 2, 'parte-1', 4, 4],
    ['', 1, 'última', 6, 7], ['Inexistente', 1, 'fora', 99, 99],
  ].map(([label, level, anchor, line, end]) => ({ label, level, anchor, line, end }))
  const tree = outline(markdownSections(source, headings))
  assert.deepEqual(tree.map(t => t.depth), [0, 1, 1, 0])
  assert.equal(tree[3].label, 'Seção')
  assert.equal(tree[2].anchor, 'parte-1')
  assert.equal(source.slice(tree[1].foldFrom, tree[1].foldTo), '\r\nUma')
  assert.equal(source.slice(tree[2].foldFrom, tree[2].foldTo), '\nDuas')
  assert.equal(sourceView(source, tree, []).folds.length, 3)
})

test('o analisador seleciona a gramática e limita a prévia estática aos arquivos HTML', () => {
  assert.equal(readerLanguage('html'), undefined)
  for (const [name, value] of [
    ['classe.JAVA', 'class N {}'], ['tema.css', '.n{color:red}'], ['detalhe.Blade.php', '<b>{{x}}</b>'],
    ['exemplo.HTML', '<div><p>Oi</p></div>'], ['dados.xml', '<a><b/></a>'], ['Guia.mdown', '# Projeto'],
    ['regras.YML', 'a: 1'], ['config.ini', '[app]'], ['composer.lock', '{"x":true}'], ['dados.ndjson', '[]\n{}'],
    ['precos.csv', 'a,b'], ['layout.vue', '<template><main/></template>'],
  ]) {
    const language = readerLanguage(name)
    const result = analyzeSource(value, language)
    assert.equal(result.error, undefined, name)
    assert.equal(!!result.preview, language === 'html')
    assert.ok(result.highlights.length || result.table?.length, name)
  }
  for (const [language, value] of [['json', '{'], ['xml', '<a>'], ['javascript', 'function (']]) {
    const result = analyzeSource(value, language)
    assert.equal(result.formatted, false)
    assert.ok(result.error)
  }
  const many = analyzeSource('[x]\n'.repeat(4001), 'config')
  assert.ok(analyzeSource('function x( {', 'javascript').highlights.length)
  assert.match(analyzeSource('('.repeat(120) + '1' + ')'.repeat(120), 'javascript').error, /complexidade/)
  assert.match(many.error, /complexidade/)
  assert.equal(many.blocks.length, 0)
})

test('arquivos sem linguagem, paginados, grandes, vazios ou cancelados dispensam o worker', async () => {
  const signal = new AbortController().signal
  const check = (name, options, status = signal) => readAnalysis(name, { kind: 'text', text: 'texto', ...options }, status)
  for (const args of [['arquivo.log'], ['x.ts', { text: '' }], ['x.ts', { kind: 'pdf' }],
    ['x.ts', {}, AbortSignal.abort()], ['guia.md', { kind: 'markdown', text: 'a'.repeat(524289) }]]) {
    assert.equal((await check(...args)).error, undefined)
  }
  assert.match((await check('a.js', { page: { start: 0 } })).error, /grande/)
  assert.match((await check('a.js', { text: 'x'.repeat(524289) })).error, /grande/)
  assert.match((await check('a.js')).error, /indisponível/)
})

test('o worker libera recursos ao concluir, ao falhar ou quando o leitor fecha', async t => {
  const controller = new AbortController()
  let closures = 0
  globalThis.window = globalThis
  globalThis.Worker = class {
    terminate() { closures++ }
    postMessage({ text, language }) {
      if (text === 'cancelar') return controller.abort()
      if (text === 'falhar') return this.onerror({ preventDefault() {} })
      return this.onmessage({ data: analyzeSource(text, language) })
    }
  }
  t.after(() => { delete globalThis.Worker; delete globalThis.window })
  const read = text => readAnalysis('a.json', { kind: 'text', text }, controller.signal)
  assert.equal((await read('[0]')).layout.text, '[\n  0\n]')
  assert.equal((await read('{')).layout, undefined)
  assert.match((await read('falhar')).error, /indisponível/)
  assert.match((await read('cancelar')).error, /indisponível/)
  assert.equal(closures, 4)
})

test('estrutura do rascunho Markdown reconhece títulos Setext e ATX, preserva offsets e ignora cercas', () => {
  const text = 'Guia\r\n====\r\n\r\n## Detalhes ##\r\n\r\n~~~md\r\n# Ignorado\r\n~~~\r\n\r\n## Detalhes\r\n\r\n# Fim'
  const tree = outline(analyzeSource(text, 'markdown').blocks)
  assert.deepEqual(tree.map(item => [item.label, item.depth]), [
    ['Guia', 0], ['Detalhes', 1], ['Detalhes', 1], ['Fim', 0],
  ])
  assert.equal(tree[0].to, text.indexOf('# Fim'))
  assert.equal(tree[1].from, text.indexOf('## Detalhes'))
  assert.equal(tree[1].to, text.lastIndexOf('## Detalhes'))
  assert.equal(tree[3].to, text.length)
})
