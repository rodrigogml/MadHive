import assert from 'node:assert/strict'
import { parser as xml } from '@lezer/xml'
import { staticHtml } from '../../resources/js/documents/analysis/staticHtml.ts'
import test from 'node:test'
import { analyzeMarkup } from '../../resources/js/documents/analysis/markup.ts'

function formatted(text, language) {
  const result = analyzeMarkup(text, language)
  assert.equal(result.error, undefined)
  let end = 0
  let output = ''
  for (const { from, to, insert } of result.edits) {
    assert.ok(from >= end && from <= to && to <= text.length)
    assert.doesNotMatch(text.slice(from, to) + insert, /[^ \t\r\n]/)
    output += text.slice(end, from) + insert
    end = to
  }
  return { ...result, text: output + text.slice(end) }
}

test('XML organiza tags e atributos sem tocar em conteúdo misto, CDATA, referências ou xml:space herdado', () => {
  const lines = [
    '<p>Antes  <b>de <i>mim</i></b> e depois.</p>',
    '<a><![CDATA[<foo>\n  texto & "q"]]><i/><i/></a>',
    '<s xml:space="preserve"> \t<n><b/><a/></n>  \r\n</s>',
    '<v><b/>&#32;<z/>&amp;</v>',
    '<!-- <não-formatar/> -->',
  ]
  const raw = '<?xml version="1.0"?><doc>' + lines.join('') + '<e   a="1" b=" 2 " c="&gt;" d="4"/></doc>'
  const result = formatted(raw, 'xml')
  assert.equal(result.text, '<?xml version="1.0"?>\n<doc>\n  ' + lines.join('\n  ')
    + '\n  <e\n    a="1"\n    b=" 2 "\n    c="&gt;"\n    d="4"/>\n</doc>')
  assert.equal(result.preview, undefined)
  assert.deepEqual(formatted(result.text, 'xml').edits, [])
  assert.equal(formatted('<r xml:space="preserve"><s xml:space="default"><x/></s></r>', 'xml').text,
    '<r xml:space="preserve"><s xml:space="default">\n    <x/>\n  </s></r>')
})

test('XSD mantém os intervalos UTF-16 de tipos, propriedades e do interior recolhível, inclusive após acentos e emoji', () => {
  const prefix = '<!-- 📦 cartão -->\r\n<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
  const inner = '<xs:sequence><xs:element name="título" type="xs:string"/></xs:sequence><xs:attribute ref="id"/>'
  const type = '<xs:complexType name="Cartão">' + inner + '</xs:complexType>'
  const source = prefix + type + '</xs:schema>'
  const { blocks, text } = formatted(source, 'xsd')
  assert.deepEqual(blocks.map(item => item.kind), ['tag', 'type', 'tag', 'property', 'property'])
  assert.equal(blocks[1].from, prefix.length)
  assert.equal(source.slice(blocks[1].from, blocks[1].to), type)
  assert.equal(source.slice(blocks[1].foldFrom, blocks[1].foldTo), inner)
  assert.match(blocks[1].label, /Cartão/)
  assert.match(blocks[3].label, /título/)
  assert.match(blocks[4].label, /ref="id"/)
  assert.equal(blocks[3].foldFrom, undefined)
  assert.match(text, /\n      <xs:element/)
})

test('SVG é apenas fonte e conserva o espaçamento de texto e segmentos tspan', () => {
  const content = '<text><tspan>A</tspan><tspan>B</tspan></text>'
  const raw = '<svg><g>' + content + '<use href="other.svg#icon"/></g></svg>'
  const result = formatted(raw, 'svg')
  assert.equal(result.preview, undefined)
  assert.equal(result.text, '<svg>\n  <g>\n    ' + content + '\n    <use href="other.svg#icon"/>\n  </g>\n</svg>')
})

test('HTML indenta blocos, mantém pre e trechos em linha e associa elementos visíveis à posição da fonte', () => {
  const paragraph = '<p>Olá 🌎, <b>mundo</b>!</p>'
  const nested = '<div><span>R$</span><span>10</span></div>'
  const pre = '<pre> \n  <b>um</b>\t <b>outro</b>\n</pre>'
  const source = '<article id="conta">' + paragraph + nested + pre + '</article>'
  const { text, blocks, preview } = formatted(source, 'html')
  assert.equal(text, '<article id="conta">\n  ' + paragraph + '\n  ' + nested + '\n  ' + pre + '\n</article>')
  assert.equal(blocks[0].label, '<article id="conta">')
  assert.equal(source.slice(blocks[0].foldFrom, blocks[0].foldTo), paragraph + nested + pre)
  for (const { from } of blocks) assert.ok(preview.includes(`id="source-${from}" tabindex="-1"`))
  assert.match(formatted('<ul><li>um<li>dois</ul>', 'html').text, /\n  <li>dois/)
})

test('prévia reconstrói somente HTML passivo, sem URLs, scripts, estilos, eventos, frames, formulários ou namespaces ativos', () => {
  const source = `<!DOCTYPE html><html><head>
    <base href="https://example.org/"><meta http-equiv="refresh" content="0;url=/redirect">
    <link rel="stylesheet" href="/css"><style>html{background:url(/x)}</style><script src="/js"></script>
    </head><body onload="run()"><main id="original" style="background:url(/x)">
    <h1>Olá &amp; adeus</h1><p>Texto <a href="javascript:run()" ping="/x">aqui</a>!</p>
    <img src="/x" srcset="foo 2x" alt="&lt;iframe&gt;" onerror="run()">
    <form action="/x"><input name="key"><button>Entrar</button></form>
    <iframe srcdoc="&lt;script&gt;run()&lt;/script&gt;"></iframe>
    <svg><foreignObject><div>oculto</div></foreignObject></svg>
    <math><mi>segredo</mi></math><object data="file"></object>
    <template><img src="/foo"></template><script>run()</script>
    </main></body></html>`
  const { preview, text } = formatted(source, 'html')
  assert.match(text, /<script>run\(\)<\/script>/)
  assert.match(preview, /Olá &amp; adeus/)
  assert.match(preview, />aqui<\/span>!/)
  assert.match(preview, /&lt;iframe&gt;/)
  assert.doesNotMatch(preview, /https?:|javascript:|original|run\(|oculto|segredo|Entrar/)
  for (const [tag] of preview.matchAll(/<[^>]*>/g)) {
    assert.match(tag, /^<\/?(?:div|main|h1|p|span)(?: id="source-\d+" tabindex="-1")?>$/)
  }
})

test('marcação incompleta, DTDs e entidades sem definição segura mantêm somente o Raw', () => {
  for (const [language, source] of [
    ['html', '<div><b></div>'], ['html', '<div><p>oi</p>'], ['html', '<script>run()'],
    ['xml', ''], ['xml', '<a/><b/>'], ['xml', 'texto<r/>'], ['xml', '<a></A>'],
    ['xsd', '<x:r a="b" a="c"/>'], ['xml', '<r a="&externa;"/>'],
    ['svg', '<!DOCTYPE svg [<!ENTITY ext SYSTEM "file:///private">]><svg>&ext;</svg>'],
  ]) {
    const result = analyzeMarkup(source, language)
    assert.match(result.error, /Raw/, source)
    assert.deepEqual(result.blocks, [])
    assert.deepEqual(result.edits, [])
    assert.equal(result.preview, undefined)
  }
})

test('profundidade, número de destinos e tamanho acima dos limites recusam formatação parcial', () => {
  const nested = n => '<r>'.repeat(n) + '</r>'.repeat(n)
  assert.equal(formatted(nested(100), 'xml').blocks.length, 100)
  for (const source of [nested(101), '<r>' + '<i/>'.repeat(4000) + '</r>', '<r>' + 'a'.repeat(512 * 1024) + '</r>']) {
    assert.match(analyzeMarkup(source, 'xml').error, /limite/)
  }
})

test('a prévia aceita quebras estáticas, rejeita erros de HTML e limita a profundidade da reconstrução', () => {
  assert.match(staticHtml('<p>Olá<br>mundo</p>'), /Olá<br [^>]*>mundo/)
  assert.throws(() => staticHtml('<p id=x id=y></p>'), /inválido/)
  assert.throws(() => staticHtml('<div>'.repeat(111) + '</div>'.repeat(111)), /profundo/)
})

test('uma árvore desatualizada não pode substituir conteúdo de uma tag e a lista de edições é limitada', () => {
  const doc = xml.parse('<r a="b"/>')
  assert.match(analyzeMarkup('<r!a="b"/>', 'xml', doc).error, /inválida/)
  const attrs = Array.from('abcdefghijklmnopqrst', name => ' ' + name + '=""').join('')
  const many = '<r>' + ('<i' + attrs + '/>').repeat(3001) + '</r>'
  assert.match(analyzeMarkup(many, 'xml').error, /limite/)
})
