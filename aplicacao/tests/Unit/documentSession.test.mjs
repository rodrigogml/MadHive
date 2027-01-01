import assert from 'node:assert/strict'
import test from 'node:test'
import { reactive } from 'vue'
import { useDocumentWindows } from '../../resources/js/documents/useDocumentWindows.ts'
import { applyDocumentChanges } from '../../resources/js/documents/documentChanges.ts'

test('comparações são independentes de arquivos homônimos, atualizam por chave e não bloqueiam renomeações', () => {
  const session = useDocumentWindows()
  const before = { name: 'antes.md', label: 'Original', text: null }
  const after = { name: 'guia.md', label: 'Atual', text: '' }
  const source = { projectId: 'mh', key: '1', before, after }
  const comparison = session.openComparison(source)
  assert.equal(session.selected.value.title, 'Comparar antes.md → guia.md · Original → Atual')
  assert.equal(session.selected.value.label, 'guia.md · Original → Atual')
  assert.equal(session.selected.value.document.comparison.before.text, null)
  assert.equal(session.selected.value.document.comparison.after.text, '')
  const file = session.register('mh', { path: '', name: 'guia.md' }, 'markdown')
  assert.notEqual(comparison, file)
  assert.equal(session.selected.value.label, 'guia.md')
  assert.equal(session.openComparison({ ...source, after: { ...after, text: 'nova versão' } }), comparison)
  assert.equal(session.selected.value.document.comparison.after.text, 'nova versão')
  assert.equal(session.tabs.value.length, 2)
  const alternate = session.openComparison({ ...source, key: '2', before: after })
  assert.equal(session.selected.value.title, 'Comparar guia.md · Atual → Atual')
  assert.notEqual(alternate, comparison)
  assert.equal(session.goBack(), true)
  assert.equal(session.current.value, comparison)
  applyDocumentChanges(session.documents, { projectId: 'mh', items: [
    { from: 'guia.md', directory: false, kind: 'move', to: 'antes.md' },
  ] })
  assert.equal(session.documents.get(file).name, 'antes.md')
  assert.equal(session.documents.get(comparison).name, 'guia.md')
  applyDocumentChanges(session.documents, { projectId: 'mh', items: [
    { from: 'antes.md', directory: false, kind: 'move', to: 'guia.md' },
  ] })
  assert.equal(session.documents.get(file).issue, undefined)
  assert.equal(session.documents.get(file).name, 'guia.md')
  session.openComparison({ ...source, key: '3', before: after, after: { name: '', label: 'Removido', text: null } })
  assert.equal(session.selected.value.document.name, 'guia.md')
  assert.equal(session.dirty.value, false)
  assert.deepEqual(session.editedTabs(), [])
  session.suspend()
  assert.deepEqual(session.tabs.value.map(tab => tab.id), [file])
  assert.equal(session.current.value, file)
})

test('o instantâneo do rascunho só existe para arquivos alterados e preserva texto vazio e quebras originais', () => {
  const session = useDocumentWindows()
  const file = session.register('mh', { path: 'pasta', name: 'a.txt' }, 'text')
  const other = session.register('mh', { path: '', name: 'a.txt' }, 'text')
  const draft = session.newDraft('mh')
  const edit = reactive({ dirty: true, readDraft: () => '\uFEFFum\r\ndois\n' })
  session.edits.set(file, edit)
  session.edits.set(draft, { dirty: true, readDraft: () => assert.fail('Sem arquivo') })
  session.edits.set(other, { dirty: true, readDraft: () => '' })
  assert.deepEqual(session.dirtyPaths.value, ['pasta/a.txt', 'a.txt'])
  assert.equal(session.readDraft('pasta/a.txt'), '\uFEFFum\r\ndois\n')
  assert.equal(session.readDraft('a.txt'), '')
  assert.equal(session.readDraft('Sem título 1'), undefined)
  assert.equal(session.readDraft('outra/pasta/a.txt'), undefined)
  assert.equal(session.current.value, draft)
  edit.dirty = false
  assert.equal(session.readDraft('pasta/a.txt'), undefined)
  assert.deepEqual(session.dirtyPaths.value, ['a.txt'])
  session.remove(other)
  assert.deepEqual(session.dirtyPaths.value, [])
  assert.equal(session.dirty.value, true)
  session.clear()
  assert.equal(session.readDraft('a.txt'), undefined)
})

test('Salvar todos mantém a aba ativa e grava apenas alterações na ordem das abas', async () => {
  const session = useDocumentWindows()
  const first = session.register('mh', { path: 'docs', name: 'guia.md' }, 'markdown')
  const clean = session.register('mh', { path: '', name: 'sem.txt' }, 'text')
  const draft = session.newDraft('mh')
  const reader = session.register('mh', { path: '', name: 'manual.pdf' }, 'pdf')
  assert.deepEqual(await session.savePending(), { saved: 0 })
  const writes = []
  for (const id of [draft, clean, first]) {
    session.edits.set(id, reactive({
      dirty: id !== clean,
      async save() {
        assert.equal(session.saving.value, true)
        writes.push(id)
        this.dirty = false
        return true
      },
      finish: () => assert.fail('Salvar todos deve manter a edição aberta'),
    }))
  }
  assert.deepEqual(session.editedTabs((file, id) => file.untitled || id === first).map(item => item.title),
    ['docs/guia.md', 'Sem título 1 (rascunho)'])
  assert.deepEqual(await session.savePending(), { saved: 2 })
  assert.deepEqual(writes, [first, draft])
  assert.equal(session.current.value, reader)
  assert.equal(session.dirty.value, false)
  assert.equal(session.saving.value, false)
  assert.equal(session.edits.size, 3)
  assert.equal(session.goBack(), true)
  assert.equal(session.current.value, draft)
})

test('um conflito ou cancelamento interrompe o lote sem repetir as gravações confirmadas', async () => {
  const session = useDocumentWindows()
  const ids = ['a', 'b', 'c'].map(name => session.register('mh', { path: '', name }, 'text'))
  const writes = []
  for (const id of ids) {
    session.edits.set(id, reactive({
      dirty: true, error: id === ids[1] ? 'Versão alterada' : '',
      async save() {
        writes.push(id)
        if (this.error || id === ids[2]) return false
        this.dirty = false
        return true
      },
    }))
  }
  assert.deepEqual(await session.savePending(), {
    saved: 1, stopped: { id: ids[1], title: 'b', error: 'Versão alterada' },
  })
  assert.deepEqual(writes, ids.slice(0, 2))
  session.edits.get(ids[1]).error = ''
  assert.deepEqual(await session.savePending(), { saved: 1, stopped: { id: ids[2], title: 'c', error: '' } })
  assert.deepEqual(writes, [ids[0], ids[1], ids[1], ids[2]])
  assert.deepEqual(session.tabs.value.map(tab => tab.dirty), [false, false, true])
  assert.equal(session.savingAll.value, false)
})

test('a sessão bloqueia lotes sobrepostos e respeita a seleção confirmada no fechamento', async () => {
  const session = useDocumentWindows()
  const first = session.newDraft('mh')
  const second = session.newDraft('mh')
  let release
  const request = new Promise(resolve => { release = resolve })
  const edit = reactive({ saving: true, dirty: true, save: () => request })
  session.edits.set(first, edit)
  session.edits.set(second, { dirty: true, save: () => assert.fail('Aba fora do escopo') })
  assert.equal(await session.savePending(), undefined)
  edit.saving = false
  const batch = session.savePending(session.editedTabs((_, id) => id === first))
  assert.equal(session.savingAll.value, true)
  assert.equal(await session.savePending(), undefined)
  release(true)
  assert.deepEqual(await batch, { saved: 1 })
  assert.equal(session.saving.value, false)
})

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

test('rascunhos locais usam a raiz por padrão e pulam títulos já abertos', () => {
  const { newDraft, register, selected, tabs, initial, remove, clear } = useDocumentWindows()
  const first = newDraft('mh')
  assert.deepEqual(selected.value.document, {
    projectId: 'mh', path: '', name: 'Sem título 1', untitled: true, format: 'text',
  })
  assert.equal(initial.size, 0)
  register('mh', { path: '', name: 'Sem título 2', asText: true }, 'text')
  const third = newDraft('mh')
  assert.equal(selected.value.id, third)
  assert.deepEqual(tabs.value.map(tab => tab.title), ['Sem título 1', 'Sem título 2', 'Sem título 3'])
  remove(first)
  newDraft('mh')
  assert.equal(selected.value.label, 'Sem título 4')
  clear()
  newDraft('outro')
  assert.equal(selected.value.label, 'Sem título 1')
  assert.equal(selected.value.document.projectId, 'outro')
})

test('a pasta sugerida pelo rascunho não reserva o caminho nem impede abrir um arquivo homônimo', () => {
  const { register, newDraft, selected, tabs, goBack } = useDocumentWindows()
  register('mh', { path: 'docs/guias', name: 'índice.md' }, 'markdown')
  const draft = newDraft('mh')
  assert.equal(selected.value.document.path, 'docs/guias')
  assert.equal(selected.value.title, 'Sem título 1')
  const target = { path: 'docs/guias', name: 'Sem título 1', asText: true }
  const file = register('mh', target, 'text')
  assert.notEqual(file, draft)
  assert.equal(selected.value.title, 'docs/guias/Sem título 1')
  assert.deepEqual(tabs.value.map(tab => tab.label), ['índice.md', 'Sem título 1', 'guias/Sem título 1'])
  assert.equal(goBack(), true)
  assert.equal(selected.value.id, draft)
  assert.equal(register('mh', target, 'text'), file)
})

test('o conteúdo inicial pertence à aba criada e é liberado ao fechar a aba, a janela ou a sessão', () => {
  const { register, newDraft, initial, remove, suspend, clear, tabs, current, goBack } = useDocumentWindows()
  const first = register('mh', { path: '', name: 'um.txt' }, 'text')
  const second = register('mh', { path: 'docs', name: 'dois.txt' }, 'text')
  const content = { kind: 'text', text: '', encoding: 'utf-8', editVersion: 'b'.repeat(64) }
  initial.set(first, { ...content, editVersion: 'a'.repeat(64) })
  initial.set(second, content)
  remove(first)
  assert.equal(initial.has(first), false)
  assert.equal(initial.get(second), content)
  newDraft('mh')
  newDraft('mh')
  suspend()
  assert.equal(initial.size, 0)
  assert.deepEqual(tabs.value.map(tab => tab.id), [second])
  assert.equal(current.value, second)
  assert.equal(goBack(), false)
  const third = register('mh', { path: '', name: 'três.txt' }, 'text')
  initial.set(third, content)
  clear()
  assert.equal(initial.size, 0)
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
  assert.equal(register('mh', { ...file, fragment: 'revisão' }, 'markdown'), a)
  assert.equal(selected.value.document.heading.fragment, 'revisão')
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

test('a edição bloqueia a troca de leitor e agrega alterações e gravações de abas em segundo plano', () => {
  const { register, tabs, edits, dirty, saving, remove, suspend, clear } = useDocumentWindows()
  const file = { path: 'docs', name: 'notas.txt' }
  const a = register('mh', file, 'text')
  const b = register('mh', { path: '', name: 'outro.txt' }, 'text')
  assert.equal(dirty.value, false)
  assert.equal(saving.value, false)
  edits.set(a, { dirty: true, saving: false })
  edits.set(b, { dirty: false, saving: true })
  assert.equal(dirty.value, true)
  assert.equal(saving.value, true)
  assert.equal(register('mh', file, 'binary'), a)
  assert.equal(tabs.value[0].document.format, 'text')
  assert.deepEqual(tabs.value.map(tab => tab.dirty), [true, false])
  remove(a)
  assert.equal(edits.has(a), false)
  assert.equal(dirty.value, false)
  suspend()
  assert.equal(saving.value, false)
  edits.set(b, { dirty: true, saving: false })
  clear()
  assert.equal(edits.size, 0)
  assert.equal(dirty.value, false)
})
