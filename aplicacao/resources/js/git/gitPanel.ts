import type { GitChange, GitComparison, GitFile, GitHistoryMode, GitResult, GitStatus } from './gitApi'
import type { DocumentComparison } from '../documents/useDocumentWindows'

export type PanelFile = GitFile & Pick<GitChange, 'mode'>
export type Revision = { id: string; label: string }
export type Pair = Pick<GitComparison, 'from' | 'to' | 'fromLabel' | 'toLabel'>
export type HistorySelection = {
  mode: GitHistoryMode; ref?: Revision; path?: string; follow?: boolean
  line?: number; endLine?: number; blame?: boolean
}
export type GitPanelContext = {
  project: string
  status: GitStatus
  dirty: ReadonlySet<string>
  tree: boolean
  busy: boolean
  run<T = GitResult>(action: string, data?: Record<string, unknown>): Promise<T>
  runAt<T = GitResult>(root: string, version: string, action: string, data?: Record<string, unknown>): Promise<T>
  switchRoot(root: string): void
  changes(): void
  worktrees(task?: string, branch?: string): void
  tasks(): void
  largeFiles(): void
  query<T>(action: string, data?: Record<string, unknown>, signal?: AbortSignal): Promise<T>
  manageFile(file: GitFile, action: 'ignore' | 'untrack' | 'clean'): void
  compare(file: GitFile, versions: Pair): void
  openConflict(comparison: DocumentComparison): void
  open(path: string): void
  copy(value: string, confirmation: string): void
  inspect(selection: HistorySelection): void
  recover(commit?: string): void
  shelves(path?: string, revision?: string): void
  selectBase(revision: Revision, target?: Revision): void
}

export const disk = { id: 'disk', label: 'Disco' }
export const index = { id: 'index', label: 'Preparado' }
export const empty = { id: 'empty', label: 'Vazio' }
export const draft = { id: 'draft', label: 'Rascunho' }
export const ours = { id: 'ours', label: 'Nosso lado' }
export const theirs = { id: 'theirs', label: 'Outro lado' }
export const ancestor = { id: 'base', label: 'Base comum' }

export function pair(base: Revision, current: Revision): Pair {
  return { from: base.id, fromLabel: base.label, to: current.id, toLabel: current.label }
}

export function revision(hash: string): Revision {
  return { id: hash, label: hash.slice(0, 8) }
}

export function head(status: GitStatus) {
  return status.head ? { id: status.head, label: 'HEAD · ' + status.head.slice(0, 8) } : empty
}
