import { checkSession } from '../access/session'
import type { Project } from '../workspace/project'

export type ProjectDetails = Project & { path: string }
export type ProjectInput = Omit<ProjectDetails, 'id'>

export interface DirectoryPage {
  path: string | null
  parent: string | null
  name: string
  entries: { name: string; path: string }[]
  nextOffset: number | null
}

async function request<T>(url: string, method = 'GET', body?: object, signal?: AbortSignal): Promise<T> {
  const headers = new Headers({ Accept: 'application/json' })
  if (method !== 'GET') {
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content
    if (!token) throw new Error('Recarregue a página para renovar a sessão.')
    headers.set('Content-Type', 'application/json')
    headers.set('X-CSRF-TOKEN', token)
  }
  const response = await fetch(url, { headers, method, body: JSON.stringify(body), signal })
  checkSession(response)
  if (response.status === 204 && method === 'DELETE') return undefined as T
  const data = await response.json().catch(() => null)
  if (!response.ok || data == null) {
    const validation = data?.errors
    const message = validation?.name?.[0] || validation?.path?.[0] || validation?.logo?.[0] || data?.message
    if (message && response.status < 500) throw new Error(message)
    throw new Error('Não foi possível concluir a operação. Tente novamente.')
  }
  return data
}

export function projectError(error: unknown) {
  if (error instanceof Error && !(error instanceof TypeError)) return error.message
  return 'Não foi possível consultar o servidor. Confira a conexão e tente novamente.'
}

const url = (id: string) => '/api/projects/' + encodeURIComponent(id)

export const projectsApi = {
  get: (id: string) => request<ProjectDetails>(url(id)),
  save: (id: string, input: ProjectInput) => id
    ? request<ProjectDetails>(url(id), 'PUT', input)
    : request<ProjectDetails>('/api/projects', 'POST', input),
  remove: (id: string) => request<void>(url(id), 'DELETE', {}),
  check: (path: string) => request<{ path: string }>('/api/project-folders/check', 'POST', { path }),
  browse: (path: string | null, offset: number, signal: AbortSignal) =>
    request<DirectoryPage>('/api/project-folders/browse', 'POST', { path, offset }, signal),
}
