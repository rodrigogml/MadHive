import assert from 'node:assert/strict'
import test from 'node:test'
import { applyDocumentChanges, operationChanges } from '../../resources/js/documents/documentChanges.ts'

const file = (path, name) => ({ path, name, type: 'file' })
const folder = (path, name) => ({ path, name, type: 'directory' })
const tab = (path, name, extra = {}) => Object.freeze({ projectId: 'p', path, name, format: 'text', ...extra })
const tabs = (...documents) => new Map(documents.map((document, i) => ['document-' + (i + 1), document]))
const done = entry => ({ path: entry.path, name: entry.name, status: 'done' })

test('Renomear preserva a identidade, o leitor, o fragmento e a ordem das abas', () => {
  const guide = tab('guias', 'GUIA.md', { format: 'markdown', heading: { fragment: 'início' } })
  const sameName = tab('web', 'GUIA.md', { format: 'markdown' })
  const otherProject = tab('guias', 'GUIA.md', { format: 'markdown', projectId: 'q' })
  const documents = tabs(guide, sameName, otherProject)
  applyDocumentChanges(documents, {
    projectId: 'p', items: [{ kind: 'move', from: 'guias/GUIA.md', to: 'guias/guia.md', directory: false }],
  })
  assert.deepEqual([...documents.keys()], ['document-1', 'document-2', 'document-3'])
  assert.deepEqual(documents.get('document-1'), { ...guide, name: 'guia.md' })
  assert.equal(documents.get('document-1').heading, guide.heading)
  assert.equal(documents.get('document-2'), sameName)
  assert.equal(documents.get('document-3'), otherProject)
})

test('Mover pasta atualiza todos os descendentes e mantém prefixos semelhantes fora do lote', () => {
  const parent = folder('área', 'docs')
  const nearby = tab('área/docs 2', 'manual.txt')
  const documents = tabs(tab('área/docs', 'manual.txt'), tab('área/docs/📁/sub', 'manual.txt'), nearby)
  const changes = operationChanges('p', [parent], [done(parent)], 'move', '')
  applyDocumentChanges(documents, changes)
  assert.deepEqual([...documents.values()], [tab('docs', 'manual.txt'), tab('docs/📁/sub', 'manual.txt'), nearby])
  assert.equal(documents.get('document-3'), nearby)
})

test('o caminho sugerido para um rascunho não ocupa o destino de um arquivo real', () => {
  const draft = tab('destino', 'Sem título 1', { untitled: true })
  const source = file('origem', draft.name)
  const documents = tabs(draft, tab(source.path, source.name, { asText: true }))
  applyDocumentChanges(documents, operationChanges('p', [source], [done(source)], 'move', 'destino'))
  assert.equal(documents.get('document-1'), draft)
  assert.deepEqual(documents.get('document-2'), tab('destino', draft.name, { asText: true }))
})

test('mover o arquivo homônimo ou excluir sua pasta não altera o rascunho local', () => {
  const draft = tab('docs/sub', 'Sem título 1', { untitled: true })
  const source = file(draft.path, draft.name)
  const documents = tabs(draft, tab(source.path, source.name, { asText: true }), tab('docs', 'guia.txt'))
  applyDocumentChanges(documents, operationChanges('p', [source], [done(source)], 'move', ''))
  assert.equal(documents.get('document-1'), draft)
  assert.equal(documents.get('document-2').path, '')
  const parent = folder('', 'docs')
  applyDocumentChanges(documents, operationChanges('p', [parent], [done(parent)], 'delete', ''))
  assert.equal(documents.get('document-1'), draft)
  assert.equal(documents.get('document-3').issue, 'missing')
})

test('Nomes novos usam o caminho confirmado pelo servidor para cada origem da busca', () => {
  const first = file('a', 'nota.txt')
  const second = file('b', 'nota.txt')
  const directory = folder('b', 'guias')
  const documents = tabs(tab('a', 'nota.txt'), tab('b', 'nota.txt'), tab('b/guias', 'ação.md', { format: 'markdown' }))
  const results = [
    { ...done(second), destinationName: 'nota (3).txt' },
    { ...done(first), destinationName: 'nota.txt' },
    { ...done(directory), destinationName: 'guias (1)' },
  ]
  applyDocumentChanges(documents, operationChanges('p', [first, second, directory], results, 'move', 'fim', 'rename'))
  assert.deepEqual([...documents.values()], [
    tab('fim', 'nota.txt'), tab('fim', 'nota (3).txt'), tab('fim/guias (1)', 'ação.md', { format: 'markdown' }),
  ])
})

test('Exclusão em lote distingue itens removidos, recusados, ignorados e sem confirmação', () => {
  const entries = [folder('', 'guias'), file('', '1.txt'), file('', '2.txt'), file('', '3.txt'), file('', '4.txt')]
  const results = [done(entries[0]), done(entries[1]), { ...entries[2], status: 'failed' }, { ...entries[3], status: 'skipped' }]
  const originals = [tab('guias/sub', 'um.txt'), tab('', '1.txt'), tab('', '2.txt'), tab('', '3.txt'), tab('', '4.txt')]
  const documents = tabs(...originals)
  applyDocumentChanges(documents, operationChanges('p', entries, results, 'delete', ''))
  assert.deepEqual([...documents.values()].map(item => item.issue), ['missing', 'missing', undefined, undefined, 'uncertain'])
  assert.equal(documents.get('document-3'), originals[2])
  assert.equal(documents.get('document-4'), originals[3])
  assert.equal(documents.get('document-5').name, '4.txt')
  assert.equal(documents.size, 5)
})

test('Uma interrupção na transmissão mantém os destinos confirmados sem adivinhar os demais', () => {
  const entries = [file('a', '1.txt'), folder('b', '2')]
  const documents = tabs(tab('a', '1.txt'), tab('b/2', 'x.txt'), tab('fim/2', 'y.txt'))
  const results = [done(entries[0]), { ...entries[1], status: 'unknown' }]
  applyDocumentChanges(documents, operationChanges('p', entries, results, 'move', 'fim', 'replace'))
  assert.deepEqual([...documents.values()], [
    tab('fim', '1.txt'), tab('b/2', 'x.txt', { issue: 'uncertain' }), tab('fim/2', 'y.txt', { issue: 'uncertain' }),
  ])
})

test('Uma transferência com outro arquivo aberto no destino não reaproveita a aba nem troca sua leitura', () => {
  const origin = folder('a', 'src')
  const documents = tabs(tab('a/src', '1.txt'), tab('fim/src', '1.txt'), tab('fim/src', '2.txt'), tab('a/src', '3.txt'))
  applyDocumentChanges(documents, operationChanges('p', [origin], [done(origin)], 'move', 'fim', 'replace'))
  assert.deepEqual([...documents.values()], [
    tab('a/src', '1.txt', { issue: 'collision' }), tab('fim/src', '1.txt', { issue: 'uncertain' }),
    tab('fim/src', '2.txt', { issue: 'uncertain' }), tab('fim/src', '3.txt'),
  ])
})

test('Cópia não desloca a origem e a substituição avisa sobre descendentes da pasta substituída', () => {
  const origin = file('a', 'pasta')
  const source = tab('a', 'pasta', { asText: true })
  const target = tab('b/pasta/sub', 'outra.txt')
  const documents = tabs(source, target)
  applyDocumentChanges(documents, operationChanges('p', [origin], [done(origin)], 'copy', 'b', 'rename'))
  assert.equal(documents.get('document-2'), target)
  applyDocumentChanges(documents, operationChanges('p', [origin], [done(origin)], 'copy', 'b', 'replace'))
  assert.equal(documents.get('document-1'), source)
  assert.equal(documents.get('document-2').issue, 'uncertain')
})

test('Nomes ausentes, ambíguos ou inválidos nunca definem um novo caminho de leitura', () => {
  const source = file('a', 'um.txt')
  for (const destinationName of [undefined, '', '.', '..', '../dois.txt', 'pasta\\dois.txt', 'a\0b']) {
    const documents = tabs(tab('a', 'um.txt'))
    const changes = operationChanges('p', [source], [{ ...done(source), destinationName }], 'move', '', 'rename')
    applyDocumentChanges(documents, changes)
    assert.deepEqual(documents.get('document-1'), tab('a', 'um.txt', { issue: 'uncertain' }))
  }
  const sources = [source, file('b', 'um.txt')]
  const documents = tabs(tab('a', 'um.txt'), tab('b', 'um.txt'))
  applyDocumentChanges(documents, operationChanges('p', sources, sources.map(done), 'move', 'fim'))
  assert.deepEqual([...documents.values()].map(item => item.issue), ['collision', 'collision'])
})

test('Troca de extensão mantém o leitor até a decisão do usuário e nunca associa a aba a um nome protegido', () => {
  const documents = tabs(tab('', 'antes.txt'), tab('', 'manual.pdf', { format: 'binary' }), tab('', 'arquivo', { asText: true }))
  const rename = (from, to) => applyDocumentChanges(documents, { projectId: 'p', items: [{ kind: 'move', from, to, directory: false }] })
  rename('antes.txt', 'depois.pdf')
  assert.deepEqual(documents.get('document-1'), tab('', 'depois.pdf', { issue: 'format' }))
  rename('depois.pdf', 'restaurado.txt')
  assert.deepEqual(documents.get('document-1'), tab('', 'restaurado.txt'))
  rename('manual.pdf', 'imagem.png')
  assert.deepEqual(documents.get('document-2'), tab('', 'imagem.png', { format: 'binary' }))
  rename('arquivo', 'outro')
  assert.deepEqual(documents.get('document-3'), tab('', 'outro', { asText: true }))
  rename('restaurado.txt', '.env.local')
  const missing = documents.get('document-1')
  assert.deepEqual(missing, tab('', 'restaurado.txt', { issue: 'missing' }))
  rename('restaurado.txt', 'novo.txt')
  assert.equal(documents.get('document-1'), missing)
})
