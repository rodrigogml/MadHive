import assert from 'node:assert/strict'
import test from 'node:test'
import { knowledge as data } from '../Fixtures/knowledge.mjs'
import {
  buildCatalog, cardCount, pathLabel, search, visibleEntries,
} from '../../resources/js/knowledge/catalog.ts'
import {
  conditionBadge, directDependencies, instructionPath, referenceParts, stageTitle,
} from '../../resources/js/knowledge/navigation.ts'

const catalog = buildCatalog(data)
const purpose = 'vision.project-purpose'
const value = 'vision.value-proposition'

test('o catálogo monta a árvore de navegação e conserva os dados de origem', () => {
  const snapshot = structuredClone(data)
  const { roots, cards, positions, warnings } = buildCatalog(data)
  assert.deepEqual(warnings, [])
  assert.equal(roots[0].source.id, 'vision-purpose')
  assert.equal(roots.length, data.dimensions.length)
  assert.equal(cards.length, data.cards.length)
  assert.deepEqual([...positions.keys()].sort(), data.cards.map(card => card.id).sort())
  for (const entry of cards) {
    const { card, sourceCard, reviewRevision } = entry.definition
    const original = data.cards.find(item => item.id === entry.source.id)
    assert.equal(card.id, entry.source.id)
    assert.equal(reviewRevision, original.reviewRevision)
    assert.deepEqual(card.answer, original.answer)
    assert.deepEqual(sourceCard.answer, original.sourceAnswer ?? original.answer)
    assert.equal('reviewRevision' in sourceCard, false)
    assert.equal('sourceAnswer' in sourceCard, false)
  }
  assert.deepEqual(data, snapshot)
})

test('a expansão respeita a ordem das definições e oculta descendentes ao recolher o pai', () => {
  const { roots } = catalog
  const expanded = new Set()
  assert.deepEqual(visibleEntries(roots, expanded), roots)
  expanded.add(roots[0].key)
  const entries = visibleEntries(roots, expanded)
  assert.deepEqual(entries.map(entry => entry.key), [roots[0], ...roots[0].children, ...roots.slice(1)].map(entry => entry.key))
  expanded.clear()
  assert.deepEqual(visibleEntries(roots, expanded), roots)
})

test('a mesma definição ocupa dois caminhos com escopos próprios e aparece uma vez na lista', () => {
  const first = { id: value, dependsOn: [purpose], conditions: { requiredWhen: true }, instructions: ['Detalhe o valor.'] }
  const second = { id: value, conditions: { applicableWhen: ['Quando houver plano de evolução.'] } }
  const group = { id: 'future', title: 'Previsões', stage: 'constitution', children: [{ card: second }] }
  const root = { id: 'vision', title: 'Visão', stage: 'briefing', instructions: ['Identifique o produto.'],
    children: [{ card: { id: purpose } }, { card: first }, { group }] }
  const tree = buildCatalog({ dimensions: [root], cards: data.cards.filter(card => [purpose, value].includes(card.id)), warnings: [] })
  const [a, b] = tree.positions.get(value)
  assert.equal(a.definition, b.definition)
  assert.equal(a.source, first)
  assert.equal(b.source, second)
  assert.equal(cardCount(tree.roots[0]), 2)
  assert.deepEqual(search(tree, value).map(entry => entry.key), [a.key])
  assert.equal(pathLabel(a), 'Visão')
  assert.equal(pathLabel(b), 'Visão › Previsões')
  assert.equal(stageTitle(a), 'Briefing')
  assert.equal(stageTitle(b), 'Constituição')
  assert.equal(conditionBadge(a), 'Obrigatório')
  assert.equal(conditionBadge(b), 'Condicional')
  assert.deepEqual(instructionPath(a).flatMap(path => path.instructions), ['Identifique o produto.', 'Detalhe o valor.'])
  assert.deepEqual(instructionPath(b).flatMap(path => path.instructions), ['Identifique o produto.'])
  assert.equal(directDependencies(a, tree)[0].target.source.id, purpose)
  assert.deepEqual(directDependencies(b, tree), [])
  assert.equal(referenceParts('{{group:future}}', tree)[0].target.source, group)
  assert.equal(referenceParts('{{card:vision.value-proposition}}', tree)[0].target, a)
})

test('a pesquisa normaliza acentos, caixa e espaços e encontra títulos, IDs e objetivos', () => {
  assert.equal(search(catalog, '  VISAO E PROPOSITO ')[0].source.id, 'vision-purpose')
  for (const term of [' FUNCAO OU PROPOSITO ', purpose, 'RAZAO DE EXISTIR']) {
    assert.equal(search(catalog, term)[0].source.id, purpose)
  }
  assert.equal(search(catalog, '   '), catalog.cards)
  assert.deepEqual(search(catalog, 'sem correspondência no catálogo'), [])
})

test('ausências e referências quebradas preservam as definições disponíveis', () => {
  const empty = buildCatalog({ dimensions: [], cards: [], warnings: [] })
  assert.deepEqual(empty.roots, [])
  assert.deepEqual(search(empty, ''), [])
  const dimension = { id: 'test', title: 'Teste', children: [
    { card: { id: 'missing' } }, { card: { id: purpose, dependsOn: ['missing'] } },
  ] }
  const tree = buildCatalog({ dimensions: [dimension], cards: [data.cards.find(card => card.id === purpose)], warnings: ['Ausente'] })
  assert.deepEqual(tree.warnings, ['Ausente'])
  assert.deepEqual(tree.roots[0].children.map(entry => entry.source.id), [purpose])
  assert.deepEqual(directDependencies(tree.cards[0], tree), [{ id: 'missing', target: undefined }])
  assert.deepEqual(referenceParts('{{card:missing}}', tree), [{ text: '{{card:missing}}', target: undefined }])
})
