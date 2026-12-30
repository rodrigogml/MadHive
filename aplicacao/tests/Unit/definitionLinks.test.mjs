import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { knowledge } from '../Fixtures/knowledge.mjs'
import test from 'node:test'
import { definitionLinks } from '../../resources/js/briefing/definitionLinks.ts'
import { buildCatalog } from '../../resources/js/knowledge/catalog.ts'

const base = new URL('../../../definitions/', import.meta.url)
const read = file => JSON.parse(readFileSync(new URL(file, base), 'utf8'))
const work = read('repertoires/discovery-briefing.json')
const extension = read('extensions/madhive/discovery-briefing.json')
const data = {
  dimensions: [read('dimensions/human-interaction.json')],
  modules: knowledge.modules,
  repertoires: [work],
}
const catalog = buildCatalog(data)
const ids = (path, source = catalog) => definitionLinks(source, work.schemaVersion, path).map(entry => entry.definition.card.id)

test('o destino exato identifica tanto cartões na árvore quanto cartões exclusivos do catálogo', () => {
  assert.deepEqual(ids('/topics/channels'), ['operation.channels'])
  assert.deepEqual(ids('/topics/projectPurpose'), ['vision.project-purpose'])
  assert.deepEqual(ids('/topics/priorities'), ['product.priorities'])
  assert.deepEqual(ids('/topics/channels/value'), [])
  assert.deepEqual(ids('/topics/Channels'), [])
  assert.deepEqual(ids('/topics/coordinationAuthority'), [])
  const project = buildCatalog({
    ...data,
    modules: [...data.modules, ...extension.modules],
    repertoires: [{ ...work, bindings: [...work.bindings, ...extension.bindings] }],
  })
  assert.deepEqual(ids('/topics/coordinationAuthority', project), ['operation.authority'])
})

test('cada decisão tem um vínculo próprio por grupo e contexto, inclusive quando o nome se repete', () => {
  assert.deepEqual(ids('/contexts/web/humanAccess/decisions/authenticationRequired'), ['access.authentication'])
  assert.deepEqual(ids('/contexts/web/machineAccess/decisions/authenticationRequired'), ['machine.authentication'])
  assert.deepEqual(ids('/contexts/console-linux/humanText/decisions/rtl'), ['language.rtl'])
  assert.deepEqual(ids('/contexts/web/humanText'), [])
  assert.deepEqual(ids('/contexts/web/humanText/applies'), [])
  assert.deepEqual(ids('/contexts/web/humanText/decisions/rtl/'), [])
})

test('um vínculo incompatível ou inexistente não sugere um cartão de título semelhante', () => {
  const path = '/topics/channels'
  for (const schema of [null, '', '9.9']) assert.deepEqual(definitionLinks(catalog, schema, path), [])
  for (const override of [{ work: 'outro' }, { artifactType: 'outro' }]) {
    assert.deepEqual(ids(path, buildCatalog({ ...data, repertoires: [{ ...work, ...override }] })), [])
  }
  const binding = work.bindings.find(item => item.module === 'operation')
  for (const override of [{ module: 'product' }, { moduleVersion: '9.9' }, { targets: { ausente: { path } } }]) {
    const repertoire = { ...work, bindings: [{ ...binding, ...override }] }
    assert.deepEqual(ids(path, buildCatalog({ ...data, repertoires: [repertoire] })), [])
  }
})

test('a coleção declarada delimita a substituição de um segmento válido de JSON Pointer', () => {
  for (const path of [null, '', 'topics/channels', '/contexts//humanText/decisions/rtl',
    '/contexts/{context}/humanText/decisions/rtl', '/contexts/a~2b/humanText/decisions/rtl',
    '/contexts/a/b/humanText/decisions/rtl']) assert.deepEqual(ids(path), [])
  assert.deepEqual(ids('/contexts/a~1b~0c/humanText/decisions/rtl'), ['language.rtl'])
  const binding = work.bindings.find(item => item.module === 'human-text')
  for (const override of [{ forEach: undefined }, { forEach: '/other' }, {
    targets: { 'language.rtl': { path: '/contexts/web/humanText/decisions/rtl' } },
  }]) {
    const repertoire = { ...work, bindings: [{ ...binding, ...override }] }
    assert.deepEqual(ids('/contexts/web/humanText/decisions/rtl', buildCatalog({ ...data, repertoires: [repertoire] })), [])
  }
})

test('a superfície correspondente prevalece sobre a primeira posição do cartão, sem duplicatas', () => {
  const module = data.modules.find(item => item.id === 'ui-coverage')
  const binding = {
    module: module.id, moduleVersion: module.version, forEach: '/contexts',
    targets: { 'ui.coverage': { path: '/contexts/{context}/operations' } },
  }
  const source = buildCatalog({ ...data, repertoires: [{ ...work, bindings: [binding, binding] }] })
  const positions = source.positions.get('ui.coverage')
  assert.deepEqual(definitionLinks(source, work.schemaVersion, '/contexts/cli/operations'),
    [positions.find(item => item.parents.at(-1).group.surface === 'cli')])
})
