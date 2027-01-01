import type { Pair } from './gitPanel'

export function fixed(revision: string) {
  return /^(?:[0-9a-f]{40}|[0-9a-f]{64})$/.test(revision)
}

export function reviewKey(project: string, root: string, pair?: Pair) {
  return 'madhive.git.review.' + JSON.stringify([project, root, ...(pair ? [pair.from, pair.to] : [])])
}

export function savedPair(key: string): Pair | undefined {
  try {
    const value = JSON.parse(localStorage.getItem(key) ?? 'null')
    if (value && fixed(value.from) && fixed(value.to) && typeof value.fromLabel === 'string' &&
      typeof value.toLabel === 'string') return value
  } catch { /* A revisão permanece disponível mesmo sem armazenamento. */ }
}

/** Só os nomes e o ponto de leitura são locais. Nunca gravar conteúdo, patches ou rascunhos. */
export function saveReview(key: string, value?: unknown) {
  try {
    if (value === undefined) localStorage.removeItem(key)
    else localStorage.setItem(key, JSON.stringify(value))
    return true
  } catch { return false }
}

export function progress(key: string, paths: Set<string>) {
  const reviewed = new Set<string>()
  let last = '', tree = false
  try {
    const saved = JSON.parse(localStorage.getItem(key) ?? 'null')
    if (saved && Array.isArray(saved.reviewed)) {
      for (const path of saved.reviewed) if (paths.has(path)) reviewed.add(path)
      if (paths.has(saved.last)) last = saved.last
      tree = saved.tree === true
    }
  } catch { /* Ignora dados incompletos. */ }
  return { reviewed, last, tree }
}
