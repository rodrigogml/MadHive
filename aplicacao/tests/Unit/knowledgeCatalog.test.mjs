import assert from 'node:assert/strict'
import { knowledge as data } from '../Fixtures/knowledge.mjs'
import test from 'node:test'
import {
  branchStats, buildCatalog, choicesFor, conditionOf, describeRule, pathLabel, search, usesFor, visibleEntries,
} from '../../resources/js/knowledge/catalog.ts'

const catalog = buildCatalog(data)
const [root] = catalog.roots

test('as dimensões preservam as 24 posições de Interação humana e incluem as decisões do Briefing', () => {
  assert.deepEqual(catalog.roots.map(entry => entry.key), ['human-interaction', 'product-scope', 'technology-architecture', 'vision-purpose'])
  assert.equal(root.title, 'Interação humana')
  assert.equal(data.modules.length, 23)
  assert.equal(catalog.cards.length, 35)
  assert.equal(catalog.positions.size, 30)
  assert.deepEqual(branchStats(root), { groups: 9, positions: 24, cards: 20 })
  assert.equal(catalog.cards.filter(item => !item.leaf).length, 5)
  assert.equal(catalog.definitions.has('operation.authority'), false)
  const titles = catalog.cards.map(item => item.title)
  assert.deepEqual(titles, [...titles].sort((a, b) => a.localeCompare(b, 'pt-BR')))
})

test('a expansão respeita a ordem das definições e oculta descendentes ao recolher o pai', () => {
  const access = root.children.find(item => item.group?.group === 'access')
  const expanded = new Set([root.key, access.key])
  assert.deepEqual(visibleEntries(catalog.roots, expanded).map(item => item.group?.group ?? item.leaf?.card ?? item.key), [
    'human-interaction', 'operation.channels', 'access', 'access.multiple-users',
    'access.authentication', 'language', 'ui.number-format', 'ui', 'product-scope', 'technology-architecture', 'vision-purpose',
  ])
  expanded.delete(root.key)
  assert.deepEqual(visibleEntries(catalog.roots, expanded), catalog.roots)
  assert.deepEqual(branchStats(access), { groups: 0, positions: 2, cards: 2 })
})

test('uma mesma definição mantém escopos e caminhos próprios em cada superfície', () => {
  assert.equal(catalog.positions.get('operation.channels')[0].leaf.scope, 'product')
  const [access] = catalog.positions.get('access.authentication')
  assert.equal(access.leaf.scope, undefined)
  assert.equal(access.parents.some(item => item.group?.surface), false)
  const paths = catalog.positions.get('ui.recovery')
  assert.deepEqual(paths.map(item => item.parents.at(-1).group.surface), ['desktop', 'tui', 'cli'])
  assert.equal(new Set(paths.map(item => item.key)).size, 3)
  for (const occurrence of paths) {
    assert.equal(occurrence.definition, catalog.definitions.get('ui.recovery'))
    assert.deepEqual(conditionOf(occurrence), { fact: 'manual-entry' })
    assert.equal(describeRule(occurrence, catalog).text, 'A pessoa informa dados manualmente.')
  }
  assert.equal(pathLabel(paths[1]), 'Interação humana › Operação direta › Terminal › Menus interativos (TUI)')
  assert.deepEqual(describeRule(root, catalog), { text: '', links: [] })
})

test('a ficha de modo de uso aponta para menus, comandos ou ambos, com retorno pela condição do grupo', () => {
  const [source] = catalog.positions.get('terminal.modes')
  const options = choicesFor(source)
  assert.deepEqual(options.map(option => [option.value, option.destinations.map(item => item.group.group)]), [
    ['menus', ['tui']], ['commands', ['cli']], ['both', ['tui', 'cli']],
  ])
  const menus = options[0].destinations[0]
  const rule = describeRule(menus, catalog)
  assert.match(rule.text, /“Somente menus interativos” ou “Menus e comandos”/)
  assert.deepEqual(rule.links, [source])
  assert.deepEqual(choicesFor(menus), [])
  assert.deepEqual(choicesFor(catalog.positions.get('language.rtl')[0]).map(item => item.value), [true, false])
})

test('a regra aninhada preserva conjunção, disjunção, negação e deduplica a referência à pergunta', () => {
  const [source] = catalog.positions.get('access.multiple-users')
  const [access] = catalog.positions.get('access.authentication')
  const when = { all: [
    { fact: 'direct-use' },
    { any: [
      { answer: 'access.multiple-users', in: [false] },
      { not: { answer: 'access.multiple-users', in: [true] } },
    ] },
  ] }
  const entry = { ...access, leaf: { ...access.leaf, when } }
  const rule = describeRule(entry, catalog)
  assert.equal(rule.text, '(Há operação direta por uma pessoa.) e (' +
    '(Em “Uso individual ou por várias pessoas”, a resposta é “Uma pessoa”.) ou ' +
    '(Inverter a condição (Em “Uso individual ou por várias pessoas”, a resposta é “Várias pessoas”.)))')
  assert.deepEqual(rule.links, [source])
})

test('a pesquisa ignora acentos, caixa e espaços e encontra dimensões, grupos, títulos, IDs e perguntas', () => {
  assert.deepEqual(search(catalog, '   '), catalog.cards)
  assert.deepEqual(search(catalog, 'human-interaction'), [root])
  assert.ok(search(catalog, ' CABECALHO ').some(item => item.group?.group === 'tui-header'))
  assert.equal(search(catalog, 'tui-header')[0].title, 'Cabeçalho')
  assert.equal(search(catalog, 'AUTENTICACAO HUMANA')[0].leaf.card, 'access.authentication')
  assert.equal(search(catalog, 'comprovar a identidade')[0].leaf.card, 'access.authentication')
  assert.deepEqual(search(catalog, 'UI.RECOVERY'), [catalog.positions.get('ui.recovery')[0]])
  assert.deepEqual(search(catalog, 'cartão inexistente'), [])
})

test('toda decisão do Briefing é navegável em um único caminho, com seu escopo de origem', () => {
  const work = data.repertoires.find(item => item.work === 'discovery-briefing')
  for (const binding of work.bindings) {
    for (const id of Object.keys(binding.targets)) {
      const positions = catalog.positions.get(id)
      assert.equal(positions?.length, 1, id)
      const [entry] = positions
      assert.equal(entry.leaf.scope, binding.forEach ? undefined : 'product', id)
      assert.equal(usesFor(entry, catalog)[0].target.path, binding.targets[id].path)
    }
  }
  const [constraints] = catalog.positions.get('operation.constraints')
  assert.equal(pathLabel(constraints), 'Produto e escopo')
  const [authentication] = catalog.positions.get('machine.authentication')
  assert.equal(pathLabel(authentication), 'Tecnologia e arquitetura › Integrações')
  assert.equal(describeRule(authentication.parents.at(-1), catalog).text, 'Há comunicação entre sistemas.')
})

test('um cartão fora da árvore continua consultável e mantém o vínculo ao repertório', () => {
  const partial = buildCatalog({ ...data, dimensions: [data.dimensions[0]] })
  const [entry] = search(partial, 'operation.constraints')
  assert.equal(entry.title, 'Restrições')
  assert.equal(entry.definition.module.id, 'operation')
  assert.equal(pathLabel(entry), '')
  assert.equal(partial.positions.has(entry.definition.card.id), false)
  assert.deepEqual(choicesFor(entry), [])
  const [usage] = usesFor(entry, partial)
  assert.equal(usage.work.work, 'discovery-briefing')
  assert.equal(usage.target.path, '/topics/constraints')
  assert.deepEqual(usage.related, [])
})

test('o repertório mantém o destino por contexto, o esclarecimento e as revisões relacionadas', () => {
  const bound = catalog.cards.filter(item => usesFor(item, catalog).length)
  assert.equal(bound.length, 16)
  assert.equal(bound.filter(item => item.leaf).length, 16)
  const [purpose] = catalog.positions.get('vision.project-purpose')
  assert.equal(pathLabel(purpose), 'Visão e Propósito')
  assert.equal(purpose.definition.card.question, undefined)
  assert.equal(purpose.definition.card.answer.type, 'string')
  const [purposeUsage] = usesFor(purpose, catalog)
  assert.equal(purposeUsage.coverage, 'Obrigatória')
  assert.equal(purposeUsage.target.requirement, 'required')
  assert.equal(purposeUsage.target.path, '/topics/projectPurpose')
  const [usage] = usesFor(catalog.positions.get('access.multiple-users')[0], catalog)
  assert.equal(usage.target.path, '/contexts/{context}/humanAccess/decisions/multipleUsers')
  assert.equal(usage.collection, '/contexts')
  assert.equal(usage.condition, 'Existe acesso direto de pessoas.')
  assert.equal(usage.clarify, 'Alguma pessoa terá acesso direto por este canal?')
  assert.deepEqual(usage.related.map(item => item.definition.card.id), [
    'product.actors', 'operation.constraints', 'access.authentication',
  ])
  assert.deepEqual(usesFor(root, catalog), [])
  assert.deepEqual(usesFor(catalog.positions.get('ui.coverage')[0], catalog), [])
})

test('Canais identifica as versões de cada vínculo e a política efetiva sem alterar o repertório', () => {
  const original = structuredClone(data.repertoires)
  const [usage] = usesFor(catalog.positions.get('operation.channels')[0], catalog)
  assert.equal(usage.specialist, 'Flora · Entrevistadora de Requisitos')
  assert.equal(usage.title, 'Discovery Briefing')
  assert.equal(usage.work.version, '0.2')
  assert.equal(usage.moduleVersion, '0.2')
  assert.equal(usage.work.artifactType, 'discovery.briefing')
  assert.equal(usage.work.schemaVersion, '0.1')
  assert.equal(usage.target.path, '/topics/channels')
  assert.equal(usage.condition, undefined)
  assert.equal(usage.priority, 'Alta')
  assert.equal(usage.coverage, 'Obrigatória')
  assert.equal(usage.sources, 'responsável pelo produto ou documento aprovado')
  assert.equal(usesFor(search(catalog, 'product.priorities')[0], catalog)[0].sources, 'responsável pelo produto')
  assert.equal(usesFor(search(catalog, 'product.outlook')[0], catalog)[0].priority, 'Baixa')
  assert.equal(usesFor(search(catalog, 'operation.constraints')[0], catalog)[0].priority, 'Normal')
  assert.deepEqual(data.repertoires, original)
})

test('outro trabalho conserva seus identificadores e pode substituir cobertura e fontes por cartão', () => {
  const work = structuredClone(data.repertoires[0])
  work.specialist = 'outro-especialista'
  work.work = 'outro-trabalho'
  const target = work.bindings.find(binding => binding.module === 'operation').targets['operation.channels']
  target.coverage = 'optional'
  target.sources = ['observation']
  const other = buildCatalog({ ...data, repertoires: [work] })
  const [usage] = usesFor(other.positions.get('operation.channels')[0], other)
  assert.equal(usage.specialist, work.specialist)
  assert.equal(usage.title, work.work)
  assert.equal(usage.coverage, 'Opcional')
  assert.equal(usage.sources, 'comportamento observado')
})

test('um catálogo vazio ou com uma folha sem definição preserva os demais nós disponíveis', () => {
  const empty = buildCatalog({ ...data, dimensions: [], modules: [] })
  assert.deepEqual(empty.cards, [])
  assert.deepEqual(visibleEntries(empty.roots, new Set()), [])
  assert.deepEqual(search(empty, 'canal'), [])
  const partial = buildCatalog({ ...data, modules: data.modules.filter(item => item.id !== 'terminal-modes') })
  assert.equal(partial.positions.has('terminal.modes'), false)
  const menu = partial.branches.find(entry => entry.group?.group === 'tui')
  assert.deepEqual(describeRule(menu, partial), {
    text: 'Em “terminal.modes”, a resposta é “menus” ou “both”.',
    links: [],
  })
  const header = partial.branches.find(entry => entry.group?.group === 'tui-header')
  const missingFact = { ...header, dimension: { ...header.dimension, facts: {} } }
  assert.deepEqual(describeRule(missingFact, partial), { text: 'header', links: [] })
  assert.equal(branchStats(partial.roots[0]).positions, 23)
})
