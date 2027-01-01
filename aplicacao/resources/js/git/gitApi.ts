import { fileError, postProjectFiles } from '../workspace/projectFilesApi'

export type GitRef = { name: string; hash: string; type: 'local' | 'remote' | 'tag' }
export type GitChange = {
  path: string; oldPath?: string | null; x: string; y: string; conflict: boolean
  mode?: 'chmod' | 'symlink' | 'submodule' | 'type'
}
export type GitStatus = {
  version: string
  roots: string[]
  root: string
  branch: string | null
  head: string | null
  bare: boolean
  shallow: boolean
  remote: boolean
  upstream: string | null
  push: string | null
  ahead: number | null
  behind: number | null
  operation: string | null
  refs: GitRef[]
  changes: GitChange[]
  truncated: boolean
}
export type GitCommit = { hash: string; parents: string[]; subject: string; author: string; date: string }
export type GitFile = { path: string; oldPath?: string | null; status: string }
export type GitFiles = { files: GitFile[]; truncated: boolean }
export type GitTreeEntry = { path: string; name: string; type: 'directory' | 'file' }
export type GitHistoryMode = 'local' | 'out' | 'in'
export type GitHistorySearch = {
  mode: GitHistoryMode; ref?: string; hash?: string; q?: string; author?: string; changed?: string
  path?: string; pattern?: string; follow?: boolean; since?: string; until?: string
}
export type GitCommitPage = { commits: GitCommit[]; more: boolean }
export type GitContent = { text: string | null; notice?: string; size?: number; image?: string }
export type GitContents = { before: GitContent; after: GitContent; external?: boolean }
type GitPair = { root: string; path: string; oldPath?: string | null; from: string; to: string }
/** Cada revisão é um hash completo ou disk, index, empty, base, ours, theirs. draft só existe no MadEditor. */
export type GitComparison = GitPair & {
  fromLabel: string; toLabel: string
  preparation?: { source: 'staged' | 'disk'; version: string }
}
export type GitResult = { message?: string }

export async function gitLocal<T = GitResult>(projectId: string, action: string, root: string, version: string,
  data: Record<string, unknown> = {}, signal?: AbortSignal): Promise<T> {
  const route = action.startsWith('remote-') ? 'remote/' + action.slice(7) : 'local/' + action
  const response = await postProjectFiles('/api/projects/' + encodeURIComponent(projectId) + '/git/' + route,
    { ...data, root, version }, signal, 'keepDraft')
  if (!response.ok) throw await fileError(response)
  return response.json()
}

type GitQueries = {
  status: [{ root?: string; folder?: string; ignored?: boolean }, GitStatus]
  history: [GitHistorySearch & { root: string; offset: number; stashes?: boolean }, GitCommitPage & { stashes?: GitCommitPage }]
  commit: [{ root: string; hash: string; parent?: string }, GitFiles]
  changes: [{ root: string; from: string; to: string }, GitFiles]
  tree: [{ root: string; ref: string; path: string }, { entries: GitTreeEntry[]; truncated: boolean }]
  compare: [GitPair, GitContents]
}

export async function gitQuery<K extends keyof GitQueries>(projectId: string, op: K, input: GitQueries[K][0],
  signal?: AbortSignal): Promise<GitQueries[K][1]> {
  const response = await postProjectFiles('/api/projects/' + encodeURIComponent(projectId) + '/git/' + op,
    input, signal, 'keepDraft')
  if (!response.ok) throw await fileError(response)
  return response.json()
}
