import assert from 'node:assert/strict'
import test from 'node:test'
import { markdownImage, markdownTarget } from '../../resources/js/documents/markdownReferences.ts'

const guide = { path: 'projeto/docs', name: 'índice.md' }
const root = { path: '', name: 'README.md' }

test('o Markdown resolve a pasta do documento e conserva o nome original, inclusive na raiz', () => {
  assert.deepEqual(markdownTarget(guide, 'guia.md'), { path: 'projeto/docs', name: 'guia.md' })
  assert.deepEqual(markdownTarget(guide, './a/../b/Manual%20do%20usu%C3%A1rio.PDF'),
    { path: 'projeto/docs/b', name: 'Manual do usuário.PDF' })
  assert.deepEqual(markdownTarget(guide, '../../README.md'), root)
  assert.deepEqual(markdownTarget(root, 'projeto/docs/%C3%ADndice.md'), guide)
  assert.deepEqual(markdownTarget(root, '100%25%20%23%2520.txt'), { path: '', name: '100% #%20.txt' })
})

test('uma âncora sozinha aponta para a janela atual e pode incluir acentos', () => {
  assert.deepEqual(markdownTarget(guide, '#a%C3%A7%C3%A3o'), { ...guide, fragment: 'ação' })
  assert.deepEqual(markdownTarget(guide, 'faq.md#seção-2'),
    { path: 'projeto/docs', name: 'faq.md', fragment: 'seção-2' })
  assert.deepEqual(markdownTarget(guide, '../../README.md#'), root)
})

test('referências externas, pastas, endereços malformados e caminhos fora do projeto são descartados', () => {
  for (const ref of [
    null, undefined, '', '#', '.', '..', './', './sub/', '/x.md', 'a//b.md', 'x.md?y', 'x%3Fy.md', 'x.md#%00',
    '//site/guia.md', 'https://site/guia.md', 'file:///x.md', 'javascript%3Aalert(1)', 'data:text/html,a',
    'C:\\pasta\\x.md', '\\\\servidor\\x.txt', '..\\x.md', '%5cx.md', '%2Fx.md', 'x%0a.txt', '%', '#%ff',
    '../../../x.md', '../%2E%2E/%2e./x.md', '..%2f..%2f..%2fx.md',
  ]) assert.equal(markdownTarget(guide, ref), undefined, ref)
  assert.equal(markdownTarget(root, '../externo.md'), undefined)
})

test('imagens usam a mesma resolução e aceitam somente formatos gráficos suportados', () => {
  for (const ext of ['png', 'jpg', 'jpeg', 'WEBP', 'gIf']) {
    const name = 'foto.' + ext
    assert.deepEqual(markdownImage(guide, '../imagens/' + name), { path: 'projeto/imagens', name })
  }
  for (const ref of [null, 'foto.svg', 'foto.png.md', 'foto', 'foto.jpg#fragmento', 'https://site/foto.jpg']) {
    assert.equal(markdownImage(guide, ref), undefined, ref)
  }
})
