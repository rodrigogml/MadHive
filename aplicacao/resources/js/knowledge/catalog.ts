import { plainText } from './formattedText.ts'
import type { Enumeration } from './enumerations'

export const conditionTitles = {
  applicableWhen: 'Aplicável',
  requiredWhen: 'Obrigatório',
  preferredWhen: 'Preferencial',
}
export const stageTitles = {
  briefing: 'Briefing',
  constitution: 'Constituição',
  specification: 'Especificação',
  planning: 'Planejamento',
}
type Conditions = Partial<Record<keyof typeof conditionTitles, boolean | string[]>>
type Item = { id: string; stage?: keyof typeof stageTitles; conditions?: Conditions; instructions?: string[] }
type Reference = Item & { dependsOn?: string[] }
type Group = Item & { title: string; children: ({ card: Reference } | { group: Group })[] }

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
  reviewRevision?: string
  title: string
  intent: string
  answer: AnswerFormat
  sourceAnswer?: Record<string, unknown>
  sufficiency: { sufficient: string; insufficient: string; examples?: EvaluationExample[] }
}

type Navigation = { dimensions: Group[]; cards: Card[]; warnings: string[] }
type Definition = {
  card: Card
  sourceCard: Omit<Card, 'answer'> & { answer: Record<string, unknown> }
  reviewRevision?: string
  plainIntent: string
}
export type Entry = {
  key: string
  title: string
  parents: Entry[]
  children: Entry[]
  dimension: Group
  source: Group | Reference
  definition?: Definition
}
export type Catalog = ReturnType<typeof buildCatalog>

// Ordem de leitura das dimensões iniciais, sem impor uma sequência à entrevista.
const opening = [
  'vision-purpose', 'users', 'interfaces-channels', 'scope-priorities',
  'constraints', 'technical-context', 'quality-standards', 'future-outlook',
]
function rank(id: string) {
  const index = opening.indexOf(id)
  return index < 0 ? opening.length : index
}

/** Cada posição conserva seu trecho de navegação e compartilha a definição com as demais. */
export function buildCatalog(data: Navigation) {
  const definitions = new Map<string, Definition>()
  const positions = new Map<string, Entry[]>()
  const branches: Entry[] = []
  for (const { reviewRevision, sourceAnswer, ...card } of data.cards) {
    const sourceCard = sourceAnswer ? { ...card, answer: sourceAnswer } : card
    definitions.set(card.id, { card, sourceCard, reviewRevision, plainIntent: plainText(card.intent) })
  }

  function populate(parent: Entry, children: Group['children']) {
    const parents = [...parent.parents, parent]
    const occurrences = new Map<string, number>()
    for (const node of children) {
      const path = 'group' in node ? '/group/' + node.group.id : '/card/' + node.card.id
      const count = occurrences.get(path) ?? 0
      occurrences.set(path, count + 1)
      const key = parent.key + path + (count ? '#' + count : '')
      if ('group' in node) {
        const group: Entry = { key, title: node.group.title, parents,
          dimension: parent.dimension, source: node.group, children: [] }
        branches.push(group)
        parent.children.push(group)
        populate(group, node.group.children)
      } else {
        const definition = definitions.get(node.card.id)
        if (!definition) continue
        const entry: Entry = { key, title: definition.card.title, parents,
          dimension: parent.dimension, definition, source: node.card, children: [] }
        parent.children.push(entry)
        const paths = positions.get(node.card.id) ?? []
        paths.push(entry)
        positions.set(node.card.id, paths)
      }
    }
  }

  const dimensions = [...data.dimensions].sort((a, b) => rank(a.id) - rank(b.id))
  const roots = dimensions.map(dimension => {
    const root: Entry = { key: dimension.id, title: dimension.title, source: dimension, dimension, parents: [], children: [] }
    branches.push(root)
    populate(root, dimension.children)
    return root
  })
  const cards = Array.from(positions.values(), entries => entries[0])
  cards.sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'))
  return { roots, cards, branches, positions, warnings: data.warnings }
}

function normalize(value: string) {
  return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
}

export function search(catalog: Catalog, query: string) {
  const term = normalize(query.trim())
  if (!term) return catalog.cards
  return [...catalog.branches, ...catalog.cards].filter(entry => {
    return [entry.title, entry.source.id, entry.definition?.plainIntent].some(text => text && normalize(text).includes(term))
  })
}

export function visibleEntries(roots: Entry[], expanded: Set<string>): Entry[] {
  return roots.flatMap(item => expanded.has(item.key) ? [item, ...visibleEntries(item.children, expanded)] : [item])
}

export function cardCount(entry: Entry) {
  const cards = new Set<string>()
  function count(parent: Entry) {
    for (const item of parent.children) {
      if (item.definition) cards.add(item.definition.card.id)
      else count(item)
    }
  }
  count(entry)
  return cards.size
}

export function pathLabel(entry: Entry) {
  return entry.parents.map(item => item.title).join(' › ')
}
