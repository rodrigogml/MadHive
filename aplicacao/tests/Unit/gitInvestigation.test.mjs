import assert from 'node:assert/strict'
import test from 'node:test'
import { historySettings } from '../../resources/js/git/gitInvestigation.ts'
import { stashLayers } from '../../resources/js/git/gitStash.ts'

test('Git restaura somente favoritos, opções e filtros válidos e tolera armazenamento indisponível', t => {
  const original = Object.getOwnPropertyDescriptor(globalThis, 'localStorage')
  t.after(() => original ? Object.defineProperty(globalThis, 'localStorage', original) : delete globalThis.localStorage)
  const storage = new Map()
  Object.defineProperty(globalThis, 'localStorage', { configurable: true, value: { getItem: key => storage.get(key) } })
  const defaults = historySettings('projeto')
  assert.equal(defaults.layout.stashes, false)
  assert.equal(defaults.layout.graph, true)
  const favorite = { hash: 'a'.repeat(40), subject: 'Restaura taxa' }
  const named = { name: 'Código', search: { mode: 'local', view: 'history', pattern: '*.php' } }
  const selection = { name: 'Linhas', search: { mode: 'local', view: 'selection', ref: { id: favorite.hash }, path: 'a.php', line: 1 } }
  storage.set('projeto', JSON.stringify({
    layout: { graph: false, stashes: true, date: 'incorreto', desconhecida: true },
    favorites: [null, { hash: 'inexistente' }, { hash: favorite.hash }, favorite],
    searches: [null, {}, { name: 'sem modo' }, { name: 'inválido', search: { mode: 'local' } },
      { name: 'ref', search: { mode: 'local', view: 'history', ref: { id: 'HEAD' } } }, named, selection],
  }))
  assert.deepEqual(historySettings('projeto'), {
    layout: { ...defaults.layout, graph: false, stashes: true }, favorites: [favorite], searches: [named, selection],
  })
  for (const invalid of ['{', 'null', '[]', '{"favorites":[]}']) {
    storage.set('outro', invalid)
    assert.deepEqual(historySettings('outro'), defaults)
  }
  Object.defineProperty(globalThis, 'localStorage', { configurable: true, get() { throw Error() } })
  assert.deepEqual(historySettings('projeto'), defaults)
})

test('Git exibe só as camadas com alterações e mantém os pares exatos da entrada do stash', () => {
  const empty = { files: [], truncated: false }
  const changed = { files: [{ path: 'src/taxa.ts', status: 'M' }], truncated: false }
  const entry = { hash: 'b'.repeat(64), index: 3 }
  assert.deepEqual(stashLayers({ staged: empty, disk: empty, untracked: empty }, entry), [])
  const groups = stashLayers({ staged: changed, disk: changed, untracked: changed }, entry)
  const key = 'stash:' + entry.hash + ':'
  assert.deepEqual(groups.map(({ name, versions }) => [name, versions.from, versions.to]), [
    ['Preparados', key + 'base', key + 'index'],
    ['No disco', key + 'index', key + 'disk'],
    ['Não rastreados', 'empty', key + 'new'],
  ])
  assert.equal(groups[1].versions.fromLabel, 'Stash 3 · Preparado')
  assert.equal(groups[2].versions.toLabel, 'Stash 3 · Novo')
})
