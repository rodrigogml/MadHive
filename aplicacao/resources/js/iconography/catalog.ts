export type IconDefinition = {
  id: string
  title: string
  scope: string
  category: string
  identity?: boolean
  symbol: string
  use: string
  avoid: string
  examples: string[]
  tone?: string
  patterns?: string[]
}

export const scopes = { general: 'Uso geral', madhive: 'Módulos do MadHive' } as const
export type IconScope = keyof typeof scopes

function normalize(value: string) {
  return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
}

/** Uma extensão cadastrada com ponto busca o padrão exato. Alertas de uso ficam fora da pesquisa. */
export function groupIcons(icons: readonly IconDefinition[], scope: IconScope, category: string, query: string) {
  const groups = new Map<string, IconDefinition[]>()
  const terms = normalize(query).split(/\s+/).filter(Boolean)
  const exact = terms.filter(term => term.startsWith('.') && icons.some(icon =>
    icon.patterns?.some(pattern => normalize(pattern) === term)))
  for (const icon of icons) {
    if (icon.scope !== scope) continue
    if (category && icon.category !== category) continue
    if (!exact.every(term => icon.patterns?.some(pattern => normalize(pattern) === term))) continue
    const index = normalize([icon.id, icon.title, icon.symbol, icon.category, ...icon.examples, ...(icon.patterns ?? [])].join(' '))
    if (!terms.every(term => index.includes(term))) continue
    const name = icon.identity ? (category ? 'Identidade do módulo' : 'Identidades dos módulos') : icon.category
    const group = groups.get(name) ?? []
    group.push(icon)
    groups.set(name, group)
  }
  return groups
}
