import assert from 'node:assert/strict'
import { test } from 'node:test'
import { parser as css } from '@lezer/css'
import { parser as yaml } from '@lezer/yaml'
import { analyzeJson, analyzeTable } from '../../resources/js/documents/analysis/data.ts'
import { analyzeStyle, configStructure, yamlStructure } from '../../resources/js/documents/analysis/style.ts'
import { createLayout, outline, sourceView } from '../../resources/js/documents/analysis/layout.ts'

function slices(text, ranges) {
  return ranges.map(({ from, to }) => text.slice(from, to))
}

test('JSON preserva ordem, chaves repetidas, escapes, números e BOM ao formatar', () => {
  const text = '\uFEFF{"":"📁","a":1.23e+04,"a":-0,"\\u0062" : [true,null,{"s":"\\u00f4"}],"x": { }}'
  const { blocks, highlights, edits, formatted } = analyzeJson(text, false)
  const layout = createLayout(text, edits)
  const tree = outline(blocks)
  assert.equal(formatted, true)
  assert.equal(layout.text, [
    '\uFEFF{',
    '  "": "📁",',
    '  "a": 1.23e+04,',
    '  "a": -0,',
    '  "\\u0062": [',
    '    true,',
    '    null,',
    '    {',
    '      "s": "\\u00f4"',
    '    }',
    '  ],',
    '  "x": {}',
    '}',
  ].join('\n'))
  assert.deepEqual(analyzeJson(layout.text, false).edits, [])
  assert.deepEqual(tree.map(node => node.label), ['Objeto', '""', 'a', 'a', 'b', '[0]', '[1]', '[2]', 's', 'x'])
  assert.deepEqual(tree.map(node => node.depth), [0, 1, 1, 1, 1, 2, 2, 2, 3, 1])
  assert.equal(tree[0].from, 1)
  assert.equal(tree[4].kind, 'array')
  assert.equal(tree[7].kind, 'object')
  assert.equal(tree[8].kind, 'property')
  assert.equal(tree[9].foldFrom, undefined)
  const view = sourceView(text, tree, highlights, layout)
  assert.deepEqual(view.folds.map(fold => fold.label), ['Objeto', 'b', '[2]'])
  assert.equal(slices(view.text, view.folds)[2], '\n      "s": "\\u00f4"\n    ')
  assert.equal(layout.original(view.folds[1].start), text.indexOf('"\\u0062"'))
  assert.deepEqual(slices(view.text, view.highlights), slices(text, highlights))
})

test('JSON Schema distingue propriedades homônimas nos objetos aninhados', () => {
  const text = '{"properties":{"aluno":{"properties":{"nome":{"type":"string"}}},"nome":{"type":"number"}}}'
  const { blocks } = analyzeJson(text, false)
  const tree = outline(blocks)
  const names = tree.filter(block => block.label === 'nome')
  assert.deepEqual(names.map(node => node.depth), [4, 2])
  assert.deepEqual(slices(text, names), ['"nome":{"type":"string"}', '"nome":{"type":"number"}'])
  assert.notEqual(names[0].parent, names[1].parent)
})

test('JSON aceita uma lista raiz, contêineres vazios e valores primitivos', () => {
  const text = '[ [] , {  },null,42 ]'
  const { blocks, edits } = analyzeJson(text, false)
  assert.deepEqual(blocks.map(node => node.label), ['Lista', '[0]', '[1]', '[2]', '[3]'])
  assert.equal(blocks.filter(node => node.foldFrom !== undefined).length, 1)
  assert.equal(createLayout(text, edits).text, '[\n  [],\n  {},\n  null,\n  42\n]')
  const value = analyzeJson('123', false)
  assert.deepEqual(value.blocks, [])
  assert.deepEqual(value.edits, [])
  assert.deepEqual(slices('123', value.highlights), ['123'])
  const key = 'á'.repeat(175)
  const source = '{"' + key + '":true}'
  const item = analyzeJson(source, false).blocks[1]
  assert.equal(item.label, key.slice(0, 160))
  assert.equal(source.slice(item.from, item.to), '"' + key + '":true')
})

test('JSONL numera registros não vazios e conserva seus destinos sob BOM, CR, LF e CRLF', () => {
  const text = '\uFEFF{"id":1}\r\n \r\n[true,2]\n"📁"\rnull'
  const { blocks, edits, highlights } = analyzeJson(text, true)
  const records = blocks.filter(block => block.kind === 'record')
  assert.deepEqual(records.map(block => block.label), ['Registro 1', 'Registro 2', 'Registro 3', 'Registro 4'])
  assert.deepEqual(slices(text, records), ['{"id":1}', '[true,2]', '"📁"', 'null'])
  const layout = createLayout(text, edits)
  assert.equal(layout.text, '\uFEFF{\n  "id": 1\n}\r\n \r\n[\n  true,\n  2\n]\n"📁"\rnull')
  assert.equal(layout.display(records[2].from), layout.text.indexOf('"📁"'))
  const view = sourceView(text, outline(blocks), highlights, layout)
  assert.deepEqual(view.folds.map(fold => fold.label), ['Registro 1', 'Registro 2'])
  assert.deepEqual(slices(view.text, view.highlights), slices(text, highlights))
  assert.deepEqual(analyzeJson('', true).blocks, [])
})

test('JSON e JSONL recusam sintaxe inválida e estruturas acima dos limites', () => {
  assert.throws(() => analyzeJson('{"id":1,}', false), SyntaxError)
  assert.throws(() => analyzeJson('{"id":1}\n{invalido}\n{"id":2}', true), SyntaxError)
  const nested = depth => '['.repeat(depth) + '0' + ']'.repeat(depth)
  assert.equal(analyzeJson(nested(100), false).blocks.length, 101)
  assert.throws(() => analyzeJson(nested(101), false), RangeError)
  const many = length => JSON.stringify(Array(length).fill(null))
  assert.equal(analyzeJson(many(3999), false).blocks.length, 4000)
  assert.throws(() => analyzeJson(many(4000), false), RangeError)
})

test('CSV detecta ponto e vírgula fora de aspas e preserva quebras, aspas e fórmulas como texto', () => {
  const text = '\uFEFFnome;"detalhe, com, vírgulas, internas";fórmula\r\n"📁";"uma ""fala""\r\noutra";=1+2\r\nfinal;;'
  const { table, blocks, edits } = analyzeTable(text, 'csv')
  assert.deepEqual(table, [
    ['nome', 'detalhe, com, vírgulas, internas', 'fórmula'],
    ['📁', 'uma "fala"\r\noutra', '=1+2'],
    ['final', '', ''],
  ])
  assert.deepEqual(blocks.map(node => node.label), ['1 · nome', '2 · 📁', '3 · final'])
  assert.deepEqual(slices(text, blocks), [
    'nome;"detalhe, com, vírgulas, internas";fórmula',
    '"📁";"uma ""fala""\r\noutra";=1+2',
    'final;;',
  ])
  assert.deepEqual(edits, [])
})

test('TSV, PSV e CSV usam os respectivos delimitadores e distinguem final de linha e célula vazia', () => {
  assert.deepEqual(analyzeTable('a,b\tc;d\r1\t2\r', 'tsv').table, [['a,b', 'c;d'], ['1', '2']])
  assert.deepEqual(analyzeTable('a,b|c;d\n"1|x"|"2"', 'psv').table, [['a,b', 'c;d'], ['1|x', '2']])
  assert.deepEqual(analyzeTable('a,b\n,2\n3,\n4,""', 'csv').table, [['a', 'b'], ['', '2'], ['3', ''], ['4', '']])
  assert.deepEqual(analyzeTable('', 'csv'), { table: [], blocks: [], edits: [] })
  const long = 'a'.repeat(150)
  const { blocks, table } = analyzeTable(long, 'csv')
  assert.equal(blocks[0].label, '1 · ' + long.slice(0, 100))
  assert.equal(table[0][0], long)
})

test('CSV recusa aspas abertas e caracteres indevidos depois de uma célula entre aspas', () => {
  assert.throws(() => analyzeTable('a,b\n1,"aberto', 'csv'), SyntaxError)
  assert.throws(() => analyzeTable('a,b\n1,"fim"x', 'csv'), SyntaxError)
})

test('Tabelas limitam linhas, colunas e células inclusive quando o arquivo termina com um separador', () => {
  const columns = Array(256).fill('x').join(',')
  assert.equal(analyzeTable(columns, 'csv').table[0].length, 256)
  assert.throws(() => analyzeTable(columns + ',x', 'csv'), RangeError)
  assert.throws(() => analyzeTable(columns + ',', 'csv'), RangeError)
  assert.equal(analyzeTable('x\n'.repeat(4000), 'csv').table.length, 4000)
  assert.throws(() => analyzeTable('x\n'.repeat(4001), 'csv'), RangeError)
  const cells = Array(100).fill(Array(200).fill('x').join(',')).join('\n')
  assert.equal(analyzeTable(cells, 'csv').table.flat().length, 20_000)
  assert.throws(() => analyzeTable(cells + ',x', 'csv'), RangeError)
  assert.throws(() => analyzeTable(cells + ',', 'csv'), RangeError)
})

test('CSS recua regras e declarações sem reescrever seletores, valores, URLs ou strings', () => {
  const text = '@media screen and (min-width:30em){.card:hover,.tag {margin:0  4px;color:var(--cor);content:"{  x }";}.empty{ }}body{background:url("https://x.test/a:b");}'
  const { blocks, edits } = analyzeStyle(text, css.parse(text))
  const layout = createLayout(text, edits)
  assert.equal(layout.text, [
    '@media screen and (min-width:30em) {',
    '  .card:hover,.tag {',
    '    margin: 0  4px;',
    '    color: var(--cor);',
    '    content: "{  x }";',
    '  }',
    '  .empty {}',
    '}',
    '',
    'body {',
    '  background: url("https://x.test/a:b");',
    '}',
  ].join('\n'))
  const tree = outline(blocks)
  assert.deepEqual(tree.map(node => node.label), ['@media screen and (min-width:30em)', '.card:hover,.tag', '.empty', 'body'])
  assert.deepEqual(tree.map(node => node.depth), [0, 1, 1, 0])
  assert.equal(text.slice(tree[1].foldFrom, tree[1].foldTo), 'margin:0  4px;color:var(--cor);content:"{  x }";')
  assert.equal(layout.display(tree[3].from), layout.text.indexOf('body'))
  assert.deepEqual(analyzeStyle(layout.text, css.parse(layout.text)).edits, [])
})

test('CSS preserva blocos vazios e rejeita erros sintáticos e aninhamento excessivo', () => {
  assert.deepEqual(analyzeStyle('', css.parse('')), { blocks: [], edits: [] })
  const empty = '.vazio {}'
  assert.deepEqual(analyzeStyle(empty, css.parse(empty)).edits, [])
  const invalid = 'div{'
  assert.throws(() => analyzeStyle(invalid, css.parse(invalid)), SyntaxError)
  const nested = '@media screen{'.repeat(101) + '}'.repeat(101)
  assert.throws(() => analyzeStyle(nested, css.parse(nested)), RangeError)
})

test('YAML recolhe apenas pares multilinha e preserva níveis de mapas e listas', () => {
  const text = 'versao: 1\r\nusuario:\r\n  nome: "📁"\r\n  perfil:\r\n    - teste\r\n'
  const tree = outline(yamlStructure(text, yaml.parse(text)))
  assert.deepEqual(tree.map(node => node.label), ['versao', 'usuario', 'nome', 'perfil'])
  assert.deepEqual(tree.map(node => node.depth), [0, 0, 1, 1])
  const view = sourceView(text, tree, [])
  assert.deepEqual(view.folds.map(fold => fold.label), ['usuario', 'perfil'])
  assert.deepEqual(slices(text, view.folds), ['\r\n  nome: "📁"\r\n  perfil:\r\n    - teste', '\r\n    - teste'])
  assert.deepEqual(yamlStructure('', yaml.parse('')), [])
})

test('INI limita as seções à linha anterior ao próximo título e realça comentários e nomes', () => {
  const text = '; cabeçalho\r\n[um]\r\nchave=valor\r\n[dois]\nx=1\n[tres]\n# fim'
  const { blocks, highlights } = configStructure(text)
  assert.deepEqual(slices(text, blocks), ['[um]\r\nchave=valor', '[dois]\nx=1', '[tres]\n# fim'])
  assert.deepEqual(slices(text, sourceView(text, outline(blocks), highlights).folds), ['\r\nchave=valor', '\nx=1', '\n# fim'])
  assert.deepEqual(highlights.map(span => span.style), [
    'tok-comment', 'tok-heading', 'tok-propertyName', 'tok-heading', 'tok-propertyName', 'tok-heading', 'tok-comment',
  ])
  assert.deepEqual(slices(text, highlights), ['; cabeçalho', '[um]', 'chave', '[dois]', 'x', '[tres]', '# fim'])
})

test('TOML ignora títulos, comentários e propriedades em strings multilinha', () => {
  const text = [
    '[app]', 'descricao="""', '[falso]', 'x=1', '# oculto', "'''", '"""',
    "literal='''", '[[interno]]', "'''", 'linha="""ok"""', '[[servicos]] # ativo', 'nome="api"', 'sem chave',
  ].join('\n')
  const { blocks, highlights } = configStructure(text)
  assert.deepEqual(blocks.map(node => node.label), ['[app]', '[[servicos]] # ativo'])
  assert.deepEqual(slices(text, highlights), ['[app]', 'descricao', 'literal', 'linha', '[[servicos]] # ativo', 'nome'])
  assert.deepEqual(configStructure(''), { blocks: [], highlights: [] })
})
