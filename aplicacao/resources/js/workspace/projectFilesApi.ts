import { checkSession } from '../access/session'
import { readOperationStream, selectionInput } from './projectFileSelection'

export type FileEntry = {
  name: string; path: string; type: 'directory' | 'file'; size: number | null; modifiedAt: number | null
}
export type FileFilter = {
  q: string; scope: 'folder' | 'project'; sort: 'name' | 'size' | 'modifiedAt'; direction: 'asc' | 'desc'
}
export const defaultFilter: FileFilter = { q: '', scope: 'folder', sort: 'name', direction: 'asc' }
export type FilePage = { entries: FileEntry[]; nextOffset: number | null; totals: { directories: number; files: number } }
export type FileAction = 'copy' | 'move' | 'delete'
export type ConflictAction = 'rename' | 'skip' | 'replace'
export type FileResult = {
  name: string; path: string; status: 'done' | 'failed' | 'skipped' | 'unknown'; message?: string; destinationName?: string
}

const url = (project: string) => '/api/projects/' + encodeURIComponent(project) + '/files'

export async function readProjectShareFile(project: string, path: string, name: string, signal: AbortSignal): Promise<File> {
  const response = await postProjectFiles(url(project) + '/share-content', { path, name }, signal)
  if (!response.ok) {
    const body = await response.json().catch(() => null)
    throw new Error(body?.message ?? 'Não foi possível preparar o arquivo ' + name + '.')
  }
  const blob = await response.blob()
  return new File([blob], name, { type: blob.type.split(';', 1)[0] })
}

type Expiration = 'reload' | 'keepDraft'
function checkFileSession(response: Response, onExpired: Expiration) {
  if (onExpired === 'keepDraft' && (response.status === 401 || response.status === 419)) {
    throw new Error('A sessão expirou. Copie o texto antes de entrar novamente.')
  }
  checkSession(response)
}

export async function postProjectFiles(endpoint: string, input: object, signal?: AbortSignal, onExpired: Expiration = 'reload') {
  const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content
  if (!token) throw new Error('Recarregue a página para renovar a sessão.')
  const headers = new Headers({ Accept: 'application/json', 'X-CSRF-TOKEN': token })
  if (!(input instanceof FormData)) headers.set('Content-Type', 'application/json')
  const response = await fetch(endpoint, {
    method: 'POST',
    headers, body: input instanceof FormData ? input : JSON.stringify(input), signal,
  })
  if (!signal?.aborted) checkFileSession(response, onExpired)
  return response
}

export async function listProjectFiles(project: string, path: string, offset: number, signal: AbortSignal,
  filter = defaultFilter, all = false, onExpired: Expiration = 'reload'): Promise<FilePage> {
  const { q, scope, sort, direction } = filter
  const query = new URLSearchParams({ path, offset: String(offset), sort, direction })
  if (q) {
    query.set('q', q)
    query.set('scope', scope)
  }
  if (all) query.set('all', '1')
  const response = await fetch(url(project) + '?' + query, { headers: { Accept: 'application/json' }, signal })
  if (!signal.aborted) checkFileSession(response, onExpired)
  if (!response.ok) throw new Error()
  const page: FilePage = await response.json()
  for (const entry of page.entries) entry.path ??= path
  return page
}

export async function fileError(response: Response) {
  if (response.status === 413) return new Error('O arquivo ultrapassa o limite de envio do servidor.')
  const body = await response.json().catch(() => null)
  const errors = body?.errors ? Object.values<string[]>(body.errors) : []
  return new Error(errors[0]?.[0] ?? (response.status < 500 ? body?.message : undefined)
    ?? 'Não foi possível concluir a operação.')
}

export async function saveProjectName(project: string, path: string, name: string, previous?: string) {
  const response = previous === undefined
    ? await postProjectFiles(url(project) + '/folder', { path, name })
    : await postProjectFiles(url(project) + '/rename', { path, name: previous, newName: name })
  if (!response.ok) throw await fileError(response)
}

export async function uploadProjectFile(project: string, path: string, file: File, signal: AbortSignal) {
  const input = new FormData()
  input.append('path', path)
  input.append('file', file)
  const response = await postProjectFiles(url(project) + '/upload', input, signal)
  if (!response.ok) throw await fileError(response)
}

export async function downloadProjectFiles(project: string, entries: FileEntry[], signal: AbortSignal,
  onProgress: (received: number, total: number) => void) {
  const response = await postProjectFiles(url(project) + '/download', selectionInput(entries), signal)
  if (!response.ok) throw await fileError(response)
  const total = Number(response.headers.get('content-length'))
  let received = 0
  const stream = response.body?.pipeThrough(new TransformStream<Uint8Array, Uint8Array>({
    transform(chunk, controller) {
      received += chunk.byteLength
      onProgress(received, total)
      controller.enqueue(chunk)
    },
  }))
  const blob = stream ? await new Response(stream, { headers: response.headers }).blob() : await response.blob()
  signal.throwIfAborted()
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = entries.length > 1 ? 'arquivos.zip'
    : entries[0].name + (entries[0].type === 'directory' ? '.zip' : '')
  link.click()
  window.setTimeout(() => URL.revokeObjectURL(link.href), 60000)
}

export async function operateOnProjectFiles(project: string, entries: FileEntry[], input: {
  operation: FileAction; destination: string; conflict?: ConflictAction
}, onResult: (item: FileResult) => void): Promise<string[]> {
  const response = await postProjectFiles(url(project), { ...input, ...selectionInput(entries), progress: true })
  if (response.ok && response.body && response.headers.get('Content-Type')?.includes('application/x-ndjson')) {
    await readOperationStream(response.body, onResult)
    return []
  }
  if (response.status === 409) {
    const body = await response.json()
    if (Array.isArray(body.conflicts)) return body.conflicts
    throw new Error(body.message)
  }
  if (!response.ok) throw await fileError(response)
  const body = await response.json()
  for (const item of body.results) onResult({ path: entries[0].path, ...item })
  return []
}
