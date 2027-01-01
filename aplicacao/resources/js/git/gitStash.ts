import type { GitFiles } from './gitApi'
import { empty, pair } from './gitPanel.ts'

export type GitStashContents = { staged: GitFiles; disk: GitFiles; untracked: GitFiles }

/** A consulta no grafo e a reaplicação usam exatamente os mesmos pares de versões de cada entrada. */
export function stashLayers(content: GitStashContents, { hash, index }: { hash: string; index: number }) {
  const side = (part: string, name: string) => ({ id: 'stash:' + hash + ':' + part, label: 'Stash ' + index + ' · ' + name })
  const prepared = side('index', 'Preparado')
  return [
    { name: 'Preparados', layer: content.staged, versions: pair(side('base', 'Base'), prepared) },
    { name: 'No disco', layer: content.disk, versions: pair(prepared, side('disk', 'Disco')) },
    { name: 'Não rastreados', layer: content.untracked, versions: pair(empty, side('new', 'Novo')) },
  ].filter(item => item.layer.files.length)
}
