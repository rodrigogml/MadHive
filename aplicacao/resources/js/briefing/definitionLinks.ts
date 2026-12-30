import type { Catalog, Entry } from '../knowledge/catalog'

/** Consulta os vínculos do repertório vigente para uma decisão, pelo JSON Pointer do artefato. */
export function definitionLinks(catalog: Catalog, schemaVersion: string, path: string): Entry[] {
  if (!schemaVersion || !path?.startsWith('/') || /~(?![01])|\{context\}/.test(path)) return []
  const links = new Map<string, Entry>()
  for (const work of catalog.data.repertoires) {
    if (work.work !== 'discovery-briefing' || work.artifactType !== 'discovery.briefing'
      || work.schemaVersion !== schemaVersion) continue

    for (const binding of work.bindings) {
      let context = ''
      if (binding.forEach) {
        const prefix = binding.forEach + '/'
        if (!path.startsWith(prefix)) continue
        context = path.slice(prefix.length).split('/', 1)[0]
        if (!context) continue
      }

      for (const [id, target] of Object.entries(binding.targets)) {
        if (binding.forEach && !target.path.startsWith(binding.forEach + '/{context}/')) continue
        const destination = context ? target.path.replaceAll('{context}', () => context) : target.path
        if (destination !== path) continue
        const card = catalog.cards.find(item => item.definition?.card.id === id)
        if (!card?.definition || card.definition.module.id !== binding.module
          || card.definition.module.version !== binding.moduleVersion) continue

        const surface = context.replaceAll('~1', '/').replaceAll('~0', '~')
        const position = catalog.positions.get(id)?.find(item =>
          item.parents.some(parent => parent.group?.surface === surface))
        links.set(id, position ?? card)
      }
    }
  }
  return [...links.values()]
}
