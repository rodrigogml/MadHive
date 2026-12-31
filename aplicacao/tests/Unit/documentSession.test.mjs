import assert from 'node:assert/strict'
import test from 'node:test'
import { useDocumentWindows } from '../../resources/js/documents/useDocumentWindows.ts'

test('as abas distinguem homônimos pelo menor sufixo e voltam ao nome simples ao fechar outra', () => {
  const { tabs, selected, register, remove } = useDocumentWindows()
  const ids = ['', 'src/api', 'test/api', 'src/web'].map(path => register('mh', { path, name: 'a.txt' }, 'text'))
  assert.deepEqual(tabs.value.map(tab => tab.label), ['a.txt', 'src/api/a.txt', 'test/api/a.txt', 'web/a.txt'])
  assert.equal(selected.value.title, 'src/web/a.txt')
  remove(ids[2])
  assert.equal(tabs.value[1].label, 'api/a.txt')
  remove(ids[0])
  remove(ids[3])
  assert.equal(selected.value.id, ids[1])
  assert.equal(selected.value.label, 'a.txt')
})

test('Voltar ignora repetições e abas fechadas, preserva a ordem e termina sem ciclos', () => {
  const session = useDocumentWindows()
  const { current, register, select, goBack, remove, tabs } = session
  const [a, b, c, d] = ['a', 'b', 'c', 'd'].map(name => register('mh', { path: '', name }, 'text'))
  select(b)
  select(b)
  select('document-123')
  remove(c)
  assert.deepEqual(tabs.value.map(tab => tab.id), [a, b, d])
  assert.equal(current.value, b)
  assert.equal(goBack(), true)
  assert.equal(current.value, d)
  assert.equal(goBack(), true)
  assert.equal(current.value, a)
  assert.equal(goBack(), false)
  remove(a)
  assert.equal(current.value, d)
  remove(d)
  assert.equal(current.value, b)
  remove(b)
  assert.equal(current.value, undefined)
  assert.equal(goBack(), false)
})

test('fechar uma janela retém a seleção e a ordem sem repetir uma âncora já visitada', () => {
  const { current, selected, tabs, register, suspend, clear, goBack, select } = useDocumentWindows()
  const file = { path: 'docs', name: 'Notas.md', fragment: 'prazo' }
  const a = register('mh', file, 'markdown')
  const b = register('mh', { path: '', name: 'atual.txt' }, 'text')
  select(a)
  assert.equal(selected.value.document.heading.fragment, 'prazo')
  suspend()
  assert.equal(goBack(), false)
  assert.deepEqual(tabs.value.map(tab => tab.id), [a, b])
  assert.equal(current.value, a)
  assert.equal(selected.value.document.heading, undefined)
  select(b)
  clear()
  assert.equal(current.value, undefined)
  assert.equal(selected.value, undefined)
  assert.equal(goBack(), false)
  assert.deepEqual(tabs.value, [])
  assert.notEqual(register('mh', file, 'markdown'), a)
})

test('a troca de leitor reusa a aba e uma referência indisponível preserva o último conteúdo', () => {
  const { documents, register, selected } = useDocumentWindows()
  const file = { name: 'dados', path: 'migracao' }
  const id = register('mh', { ...file, asText: true }, 'text')
  assert.equal(register('mh', file, 'binary'), id)
  assert.equal(selected.value.document.format, 'binary')
  const missing = { ...documents.get(id), issue: 'missing' }
  documents.set(id, missing)
  assert.equal(register('mh', { ...file, asText: true }, 'text'), id)
  assert.equal(selected.value.document, missing)
})
