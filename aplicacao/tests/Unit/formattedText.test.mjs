import assert from 'node:assert/strict'
import { test } from 'node:test'
import { inlineText, plainText, textBlocks } from '../../resources/js/knowledge/formattedText.ts'

test('busca pelo texto visível preserva escapes e ignora os marcadores de ênfase e os destinos', () => {
  assert.equal(plainText(''), '')
  assert.equal(plainText('**Canal** de ***acesso*** [*externo*](https://example.org/doc) e `null`'),
    'Canal de acesso externo e null')
  assert.equal(plainText('\\*literal\\* e `**literal**`'), '*literal* e **literal**')
  assert.equal(plainText('primeiro  \nsegundo'), 'primeiro\nsegundo')
  assert.equal(plainText('**incompleto'), '**incompleto')
})

test('só links explícitos com rótulo e endereço HTTP ou HTTPS absoluto geram âncoras', () => {
  for (const href of ['http://example.org/', 'HTTPS://EXAMPLE.ORG/a?x=1&y=2#b']) {
    const [link] = inlineText('[Manual](' + href + ')')
    assert.equal(link.kind, 'link')
    assert.equal(link.href, new URL(href).href)
  }
  for (const text of [
    '[Portal](/inicio)', '[Portal](//example.org)', '[Portal](javascript:alert(1))',
    '[Portal](data:text/html,script)', '[Portal](file:///C:/)', '[Portal](mailto:contato@example.org)',
    '[](https://example.org)', '[Portal](https://[bad])', '[Portal](https://login@example.org)',
    '[Portal](https:///example.org)', 'https://example.org', '<https://example.org>',
    '![logo](https://example.org/logo.png)', '<img src="x">', '~~risco~~', '```js\nalert(1)\n```',
  ]) {
    assert.equal(plainText(text), text)
    assert.ok(inlineText(text).every(part => ['text', 'literal'].includes(part.kind)), text)
  }
})

test('listas ficam restritas aos critérios e conservam a numeração inicial e a ênfase', () => {
  const text = 'Critério.\n\n- **Canal**\n- Interface\n\n3. Acesso\n\n4. Descrição'
  const blocks = textBlocks(text, 'blocks')
  assert.deepEqual(blocks.map(block => block.kind), ['p', 'ul', 'ol'])
  assert.equal(blocks[1].items[0][0].kind, 'strong')
  assert.equal(blocks[2].start, 3)
  assert.equal(blocks[2].items.length, 2)
  assert.deepEqual(textBlocks('A\r\n \r\n- B', 'paragraphs').map(block => block.content[0].text), ['A', '- B'])
  assert.equal(textBlocks('', 'blocks').length, 0)
})

test('sintaxe fora do escopo permanece legível sem produzir estruturas HTML', () => {
  for (const text of [
    '# Título', '> Citação', '- Primeiro\n  - Interno', '<script>1</script>',
    '```mermaid\ngraph TD\n```', 'X|Y\n---|---\n1|2',
  ]) {
    const [block] = textBlocks(text, 'blocks')
    assert.equal(block.kind, 'p')
    assert.equal(block.content[0].text, text)
  }
})
