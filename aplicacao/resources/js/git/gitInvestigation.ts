import type { GitHistorySearch } from './gitApi'
import type { HistorySelection } from './gitPanel'
import { fixed } from './gitReview.ts'

export const columns = {
  graph: 'Grafo', refs: 'Referências', hash: 'Hash', author: 'Autor', date: 'Data',
}
export const actions = {
  links: 'Pais, filhos e referências', copy: 'Copiar hash', compare: 'Comparar',
  verify: 'Verificar assinatura', branches: 'Branches e tags', recover: 'Operações no commit',
}
export type GitLayout = Record<keyof typeof columns | keyof typeof actions, boolean> & { stashes: boolean }

export type GitSearch = HistorySelection & Omit<GitHistorySearch, 'ref'> & {
  view: 'history' | 'selection' | 'blame' | 'activity'
}

export type GitHistorySettings = {
  layout: GitLayout
  searches: { name: string; search: GitSearch }[]
  favorites: { hash: string; subject: string }[]
}

/** Salva somente filtros explicitamente nomeados, favoritos e opções de exibição. Nenhum conteúdo de linha. */
export function historySettings(key: string): GitHistorySettings {
  const layout: GitLayout = {
    graph: true, refs: true, hash: true, author: true, date: true, stashes: false,
    links: true, copy: true, compare: true, verify: true, branches: true, recover: true,
  }
  try {
    const previous = JSON.parse(localStorage.getItem(key) || '{}')
    if (Array.isArray(previous.favorites) && Array.isArray(previous.searches)) {
      for (const field of Object.keys(layout) as (keyof GitLayout)[]) {
        if (typeof previous.layout?.[field] === 'boolean') layout[field] = previous.layout[field]
      }
      const favorites = previous.favorites.filter((item: GitHistorySettings['favorites'][number]) =>
        fixed(item?.hash) && typeof item.subject === 'string')
      const searches = previous.searches.filter((item: GitHistorySettings['searches'][number]) =>
        typeof item?.name === 'string' && ['local', 'in', 'out'].includes(item.search?.mode)
        && ['history', 'selection', 'blame', 'activity'].includes(item.search.view)
        && (!item.search.ref || fixed(item.search.ref.id)))
      return { layout, favorites, searches }
    }
  } catch { /* As preferências permanecem disponíveis em memória. */ }
  return { layout, favorites: [], searches: [] }
}

export type GitLine = {
  hash: string; author: string; subject: string; date: string; line: number; origin: number; path: string; text: string
}
export type GitLines = { lines: GitLine[]; total: number; more: boolean }

type Volume = { added: number; removed: number; binary: number }
export type GitActivity = Volume & {
  count: number; pathCount: number; truncated: boolean
  days: Record<string, number>
  authors: (Volume & { name: string; commits: number })[]
  paths: (Volume & { path: string; touches: number })[]
}
