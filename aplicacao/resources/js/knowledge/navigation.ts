import { stageTitles, type Catalog, type Entry } from './catalog.ts'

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

export function stageTitle(entry: Entry) {
  for (const item of [...entry.parents, entry].reverse()) {
    const stage = item.source.stage
    if (stage) return stageTitles[stage]
  }
}

export function conditionPath(entry: Entry) {
  return [...entry.parents, entry].flatMap(item => {
    const conditions = item.source.conditions
    return conditions ? [{ item, conditions }] : []
  })
}

export function instructionPath(entry: Entry) {
  return [...entry.parents, entry].flatMap(item => {
    const instructions = item.source.instructions
    return instructions ? [{ item, instructions }] : []
  })
}

function cardTarget(catalog: Catalog, id: string) {
  return catalog.positions.get(id)?.[0]
}

// Cada posição do cartão declara seus próprios pré-requisitos.
export function directDependencies(entry: Entry, catalog: Catalog) {
  const { source } = entry
  if (!('dependsOn' in source)) return []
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

export function referenceParts(text: string, catalog: Catalog) {
  const parts: { text: string; target?: Entry }[] = []
  let start = 0
  for (const match of text.matchAll(/\{\{(card|group):([a-z][a-z0-9.-]*)\}\}/g)) {
    const [reference, kind, id] = match
    if (match.index > start) parts.push({ text: text.slice(start, match.index) })
    // Um cartão tem uma ficha com várias posições. Grupos homônimos podem ter conteúdos distintos.
    const groups = kind === 'group' ? catalog.branches.filter(group => group.source.id === id) : []
    const target = kind === 'card' ? cardTarget(catalog, id) : groups.length === 1 ? groups[0] : undefined
    parts.push({ text: reference, target })
    start = match.index + reference.length
  }
  if (start < text.length) parts.push({ text: text.slice(start) })
  return parts
}
