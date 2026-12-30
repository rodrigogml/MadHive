import type { Enumeration } from './enumerations'

type Choice = { value: boolean | number | string; label: string }
type Condition = { fact: string } | { answer: string; in: Choice['value'][] } | { at: string; label: string }
  | { all: Condition[] } | { any: Condition[] } | { not: Condition }
type Leaf = { card: string; scope?: 'product'; when?: Condition }
type Group = { group: string; title: string; surface?: string; when?: Condition; children: (Group | Leaf)[] }
type Dimension = { id: string; title: string; version: string | number; facts: Record<string, string>; children: (Group | Leaf)[] }
export type EvaluationExample = { answer: unknown; evaluation: 'sufficient' | 'insufficient'; reason: string }
export type AnswerFormat = Record<string, unknown> & Enumeration & {
  type?: string
  title?: string
  description?: string
  properties?: Record<string, AnswerFormat>
  items?: AnswerFormat
  oneOf?: AnswerFormat[]
  cell?: AnswerFormat
}
type Card = {
  id: string
  version?: number
  reviewRevision?: string
  title: string
  intent: string
  answer?: AnswerFormat
  sourceAnswer?: Record<string, unknown>
  question?: string
  choices?: Choice[]
  probes?: string[]
  sufficiency: { sufficient: string; insufficient: string; examples?: EvaluationExample[] }
  recommendation?: string
}
type Module = { id: string; title: string; version: string; cards: Card[]; sourceFile?: string }
const priorities = { high: 'Alta', normal: 'Normal', low: 'Baixa' }
const coverage = { required: 'Obrigatória', optional: 'Opcional' }
const sources = {
  owner: 'responsável pelo produto',
  'approved-document': 'documento aprovado',
  observation: 'comportamento observado',
}
const sourceList = new Intl.ListFormat('pt-BR', { type: 'disjunction' })
type Policy = {
  priority: keyof typeof priorities
  coverage: keyof typeof coverage
  sources: (keyof typeof sources)[]
}
type Target = { path: string; reviewIf?: string } & Partial<Policy>
type Repertoire = {
  specialist: string
  work: string
  version: string
  artifactType: string
  schemaVersion: string
  defaults: Policy
  bindings: {
    module: string; moduleVersion: string; targets: Record<string, Target>
    forEach?: string; when?: Condition; clarify?: string
  }[]
  reviewOnChange?: Record<string, string[]>
  suggestions?: Record<string, unknown>
}
export type Knowledge = {
  version: string
  dimensions: Dimension[]
  modules: Module[]
  repertoires: Repertoire[]
  templates: { id: string; title: string; context: string; answers: Record<string, string> }[]
  warnings: string[]
}

type Definition = { card: Card; sourceCard: Card; module: Module; reviewRevision?: string; plainIntent?: string }
export type Entry = {
  key: string
  title: string
  parents: Entry[]
  children: Entry[]
  dimension?: Dimension
  group?: Group
  leaf?: Leaf
  definition?: Definition
}

export type Catalog = ReturnType<typeof buildCatalog>

/** A mesma pergunta pode ocupar vários caminhos e herdar regras diferentes em cada um. */
export function buildCatalog(data: Knowledge) {
  const definitions = new Map<string, Definition>()
  const positions = new Map<string, Entry[]>()
  const branches: Entry[] = []
  for (const module of data.modules) {
    for (const { reviewRevision, sourceAnswer, ...card } of module.cards) {
      const sourceCard = sourceAnswer ? { ...card, answer: sourceAnswer } : card
      definitions.set(card.id, { module, card, sourceCard, reviewRevision })
    }
  }

  function populate(parent: Entry, children: (Group | Leaf)[]) {
    const parents = [...parent.parents, parent]
    const occurrences = new Map<string, number>()
    for (const node of children) {
      const path = 'group' in node ? '/group/' + node.group : '/card/' + node.card
      const count = occurrences.get(path) ?? 0
      occurrences.set(path, count + 1)
      const key = parent.key + path + (count ? '#' + count : '')
      if ('group' in node) {
        const group: Entry = { key, title: node.title, parents,
          dimension: parent.dimension, group: node, children: [] }
        branches.push(group)
        parent.children.push(group)
        populate(group, node.children)
      } else {
        const definition = definitions.get(node.card)
        if (!definition) continue
        const entry: Entry = { key, title: definition.card.title, parents,
          dimension: parent.dimension, definition, leaf: node, children: [] }
        parent.children.push(entry)
        const paths = positions.get(node.card) ?? []
        paths.push(entry)
        positions.set(node.card, paths)
      }
    }
  }

  const roots = data.dimensions.map(dimension => {
    const root: Entry = { key: dimension.id, title: dimension.title, dimension, parents: [], children: [] }
    branches.push(root)
    populate(root, dimension.children)
    return root
  })
  const cards: Entry[] = Array.from(definitions, ([id, definition]) => positions.get(id)?.[0] ?? {
    key: 'card/' + id, title: definition.card.title, definition, parents: [], children: [],
  })
  cards.sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'))
  return { data, roots, cards, branches, positions, definitions }
}

function normalize(value: string) {
  return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
}

export function search(catalog: Catalog, query: string) {
  const term = normalize(query.trim())
  if (!term) return catalog.cards
  return [...catalog.branches, ...catalog.cards].filter(entry => {
    const card = entry.definition?.card
    const id = card?.id ?? entry.group?.group ?? entry.dimension?.id
    return [entry.title, id, card?.question ?? entry.definition?.plainIntent ?? card?.intent].some(text => text && normalize(text).includes(term))
  })
}

export function visibleEntries(roots: Entry[], expanded: Set<string>): Entry[] {
  return roots.flatMap(item => expanded.has(item.key) ? [item, ...visibleEntries(item.children, expanded)] : [item])
}

export function branchStats(entry: Entry) {
  let groups = 0
  let positions = 0
  const cards = new Set<string>()
  function count(parent: Entry) {
    for (const item of parent.children) {
      if (item.definition) {
        positions++
        cards.add(item.definition.card.id)
      } else {
        groups++
        count(item)
      }
    }
  }
  count(entry)
  return { groups, positions, cards: cards.size }
}

export function pathLabel(entry: Entry) {
  return entry.parents.map(item => item.title).join(' › ')
}

export function conditionOf(entry: Entry) {
  return entry.group?.when ?? entry.leaf?.when
}

/** Traduz a regra sem assumir respostas de um produto. Uma combinação continua visível por inteiro. */
export function describeRule(entry: Entry, catalog: Catalog, when = conditionOf(entry)) {
  const links = new Set<Entry>()
  function describe(rule: Condition): string {
    if ('at' in rule) return rule.label
    if ('fact' in rule) return entry.dimension?.facts[rule.fact] ?? rule.fact
    if ('answer' in rule) {
      const card = catalog.definitions.get(rule.answer)?.card
      const source = entry.parents.at(-1)?.children.find(item => item.leaf?.card === rule.answer)
      if (source) links.add(source)
      const labels = rule.in.map(value => card?.choices?.find(choice => choice.value === value)?.label ?? String(value))
      return 'Em “' + (card?.title ?? rule.answer) + '”, a resposta é ' + labels.map(text => '“' + text + '”').join(' ou ') + '.'
    }
    if ('not' in rule) return 'Inverter a condição (' + describe(rule.not) + ')'
    const terms = 'all' in rule ? rule.all : rule.any
    return terms.map(term => '(' + describe(term) + ')').join('all' in rule ? ' e ' : ' ou ')
  }
  return { text: when ? describe(when) : '', links: [...links] }
}

export function choicesFor(entry: Entry) {
  const siblings = entry.parents.at(-1)?.children ?? []
  return (entry.definition?.card.choices ?? []).map(choice => ({
    ...choice,
    destinations: siblings.filter(sibling => {
      const rule = conditionOf(sibling)
      return rule && 'answer' in rule && rule.answer === entry.leaf?.card && rule.in.includes(choice.value)
    }),
  }))
}

export function usesFor(entry: Entry, catalog: Catalog) {
  const id = entry.definition?.card.id
  if (!id) return []
  return catalog.data.repertoires.flatMap(work => work.bindings.flatMap(binding => {
    const target = binding.targets[id]
    if (!target || binding.module !== entry.definition?.module.id) return []
    const related = (work.reviewOnChange?.[id] ?? []).flatMap(key =>
      catalog.cards.filter(item => item.definition?.card.id === key))
    const policy = { ...work.defaults, ...target }
    return [{
      work, target, related, clarify: binding.clarify,
      specialist: work.specialist === 'mh-flora-sdd-discovery-briefing' ? 'Flora · Entrevistadora de Requisitos' : work.specialist,
      title: work.work === 'discovery-briefing' ? 'Discovery Briefing' : work.work,
      moduleVersion: binding.moduleVersion,
      collection: binding.forEach,
      condition: binding.when && describeRule(entry, catalog, binding.when).text,
      priority: priorities[policy.priority],
      coverage: coverage[policy.coverage],
      sources: sourceList.format(policy.sources.map(source => sources[source])),
    }]
  }))
}
