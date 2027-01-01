import type { GitFiles, GitStatus } from './gitApi'

export type ModuleLink = {
  path: string; folder: string; recorded: string | null; indexed: string | null; url: string | null; warning: string | null
}
export type Identity = { name: string; email: string }
export type Profile = Identity & { label: string }
export type RepositorySettings = { profiles: Profile[]; favorites: string[]; token: string }
export type Repository = Pick<GitStatus, 'branch' | 'bare' | 'head' | 'version' | 'ahead' | 'behind' | 'truncated' | 'operation'> & {
  changed: number; staged: number; conflicts: number; identity: Partial<Identity>; files: string[]
  remotes: { name: string; url: string | null; pushUrl: string | null; warning?: string }[]
  modules: ModuleLink[]; warning?: string
}
export type Root = { root: string; item?: Repository; error?: string; loading?: boolean }
export type BatchAction = 'fetch' | 'publish' | 'identity'
export type PendingBatch = { mode: BatchAction; rows: { root: string; remote: string }[] }
export type Publication = GitFiles & {
  head: string; oid: string; expected: string; count: number; commits: { hash: string; subject: string }[]
  review: string; skipped?: boolean; dependencies: ModuleLink[]
}

export function rootName(root: string) { return root || 'Raiz do projeto' }

/** A retomada nunca restaura autorizações, prévias, endereços ou identidade de autoria. */
export function pendingBatch(value: unknown): PendingBatch | undefined {
  const record = value as PendingBatch | null
  if (!record || !['fetch', 'publish', 'identity'].includes(record.mode) || !Array.isArray(record.rows)
    || !record.rows.length || record.rows.length > 2048) return
  const seen = new Set<string>()
  for (const row of record.rows) {
    if (!row || typeof row.root !== 'string' || row.root.length > 4096 || seen.has(row.root)
      || typeof row.remote !== 'string' || row.remote.length > 120) return
    seen.add(row.root)
  }
  return { mode: record.mode, rows: record.rows.map(({ root, remote }) => ({ root, remote })) }
}

/** A dependência define a ordem, nunca a seleção. Um filho ausente do lote será verificado no remoto. */
export function planRoots(rows: Root[]) {
  const map = new Map(rows.map(row => [row.root, row]))
  const ordered = new Set<string>()
  const visiting = new Set<string>()
  function visit(path: string) {
    if (ordered.has(path) || !map.has(path)) return
    if (visiting.has(path)) throw Error('Há uma dependência circular entre as raízes.')
    visiting.add(path)
    for (const link of map.get(path)?.item?.modules ?? []) {
      if (link.recorded) visit(link.folder)
    }
    visiting.delete(path)
    ordered.add(path)
  }
  for (const row of rows) visit(row.root)
  return [...ordered]
}

export function matchesRoot(row: Root, query: string) {
  const item = row.item
  if (!query) return true
  return [rootName(row.root), item?.branch, item?.head, item?.identity.name, ...(item?.files ?? [])]
    .some(value => value?.toLocaleLowerCase().includes(query.toLocaleLowerCase()))
}
