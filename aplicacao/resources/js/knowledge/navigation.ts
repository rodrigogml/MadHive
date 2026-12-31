import { buildCatalog, type Entry, type Knowledge } from './catalog'
import { plainText } from './formattedText'

const sourceTab = { id: 'source', label: 'Origem' } as const
const cardTabs = [
  { id: 'card', label: 'Cartão' },
  { id: 'examples', label: 'Exemplos de avaliação' },
  sourceTab,
] as const
const branchTabs = [{ id: 'cards', label: 'Cartões' }, sourceTab] as const

export function tabsFor(entry: Entry) {
  return entry.definition ? cardTabs : branchTabs
}
export type NavigationTab = ReturnType<typeof tabsFor>[number]['id']

export const conditionTitles = {
  applicableWhen: 'Aplicável',
  requiredWhen: 'Obrigatório',
  preferredWhen: 'Preferencial',
}
const stageTitles = {
  briefing: 'Briefing',
  constitution: 'Constituição',
  specification: 'Especificação',
  planning: 'Planejamento',
}
type Conditions = Partial<Record<keyof typeof conditionTitles, boolean | string[]>>
type Item = { id: string; stage?: keyof typeof stageTitles; conditions?: Conditions; instructions?: string[] }
type Reference = Item & { dependsOn?: string[] }
type Group = Item & { title: string; children: ({ card: Reference } | { group: Group })[] }
type Root = Group & { version: number }
type Card = Knowledge['modules'][number]['cards'][number] & { version: number; answer: Record<string, unknown> }
type Navigation = { dimensions: Root[]; cards: Card[]; warnings: string[] }

// A estrutura original permanece disponível na ficha. Só a projeção visual usa o índice comum.
const sources = new WeakMap<object, Reference | Group>()

export function sourceOf(entry: Entry) {
  return sources.get(entry.leaf ?? entry.group ?? entry.dimension ?? {})
}

export function stageTitle(entry: Entry) {
  for (const item of [...entry.parents, entry].reverse()) {
    const stage = sourceOf(item)?.stage
    if (stage) return stageTitles[stage]
  }
}

export function conditionPath(entry: Entry) {
  return [...entry.parents, entry].flatMap(item => {
    const conditions = sourceOf(item)?.conditions
    return conditions ? [{ item, conditions }] : []
  })
}

export function instructionPath(entry: Entry) {
  return [...entry.parents, entry].flatMap(item => {
    const instructions = sourceOf(item)?.instructions
    return instructions ? [{ item, instructions }] : []
  })
}

function cardTarget(catalog: ReturnType<typeof buildCatalog>, id: string) {
  return catalog.positions.get(id)?.[0]
}

// Cada posição do cartão declara seus próprios pré-requisitos.
export function directDependencies(entry: Entry, catalog: ReturnType<typeof buildCatalog>) {
  const source = sourceOf(entry)
  if (!source || !('dependsOn' in source)) return []
  return (source.dependsOn ?? []).map(id => ({
    id, target: id === source.id ? undefined : cardTarget(catalog, id),
  }))
}

// A ficha descreve o caminho na base corporativa, sem inferir respostas do projeto.
export function conditionBadge(entry: Entry) {
  const path = conditionPath(entry)
  if (path.some(({ conditions }) => conditions.applicableWhen === false)) return 'Não aplicável'
  if (path.some(({ conditions }) => Object.values(conditions).some(Array.isArray))) return 'Condicional'
  if (path.some(({ conditions }) => conditions.requiredWhen === true)) return 'Obrigatório'
  if (path.some(({ conditions }) => conditions.preferredWhen === true)) return 'Preferencial'
}

export function referenceParts(text: string, catalog: ReturnType<typeof buildCatalog>) {
  const parts: { text: string; target?: Entry }[] = []
  let start = 0
  for (const match of text.matchAll(/\{\{(card|group):([a-z][a-z0-9.-]*)\}\}/g)) {
    const [reference, kind, id] = match
    if (match.index > start) parts.push({ text: text.slice(start, match.index) })
    // Um cartão tem uma ficha com várias posições. Grupos homônimos podem ter conteúdos distintos.
    const groups = kind === 'group' ? catalog.branches.filter(group => sourceOf(group)?.id === id) : []
    const target = kind === 'card' ? cardTarget(catalog, id) : groups.length === 1 ? groups[0] : undefined
    parts.push({ text: reference, target })
    start = match.index + reference.length
  }
  if (start < text.length) parts.push({ text: text.slice(start) })
  return parts
}

export function buildNavigation(data: Navigation) {
  type Children = Knowledge['dimensions'][number]['children']
  function children(parent: Group): Children {
    return parent.children.map(node => {
      if ('card' in node) {
        const leaf = { card: node.card.id }
        sources.set(leaf, node.card)
        return leaf
      }
      const group = { group: node.group.id, title: node.group.title, children: children(node.group) }
      sources.set(group, node.group)
      return group
    })
  }
  const dimensions = data.dimensions.map(root => {
    const dimension = { id: root.id, title: root.title, version: root.version, children: children(root), facts: {} }
    sources.set(dimension, root)
    return dimension
  })
  // Ordem de leitura das dimensões iniciais, sem impor uma sequência à entrevista.
  const opening = [
    'vision-purpose', 'users', 'interfaces-channels', 'scope-priorities',
    'constraints', 'technical-context', 'quality-standards', 'future-outlook',
  ]
  const rank = (id: string) => opening.includes(id) ? opening.indexOf(id) : opening.length
  dimensions.sort((a, b) => rank(a.id) - rank(b.id))
  const catalog = buildCatalog({
    dimensions, warnings: data.warnings, templates: [], repertoires: [], version: '',
    modules: data.cards.map(card => ({ id: card.id, title: card.title, version: '', cards: [card] })),
  })
  for (const definition of catalog.definitions.values()) definition.plainIntent = plainText(definition.card.intent)
  return catalog
}
