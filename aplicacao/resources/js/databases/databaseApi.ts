import { checkSession } from '../access/session'

export const environments = {
  development: 'Desenvolvimento', test: 'Teste', staging: 'Homologação',
  production: 'Produção', other: 'Outro',
}

export type ProfileFields = {
  name: string; environment: keyof typeof environments; engine: 'mysql'
  host: string; port: number; user: string; database: string | null; tls: boolean
}
export type Profile = ProfileFields & {
  id: string; revision: number; hasPassword: boolean; projectIds: string[]; connected: boolean
  metadata?: { store: boolean; export: boolean }; favorites?: Favorite[]
}
export type Favorite = Pick<DbObject, 'schema' | 'type' | 'object'>
export type DbConnection = Pick<Profile, 'id' | 'revision'> & { projectId: string | null }
export type DbSchema = DbConnection & { schema: string }
export type DbObject = DbSchema & { object: string; type: 'table' | 'view' }
export type Page<T> = { items: T[]; nextOffset: number | null }
export type DbEntry = { name: string; type: DbObject['type'] }

export const profilePath = (id: string) => '/' + encodeURIComponent(id)
export class DatabaseError extends Error {
  constructor(message: string, readonly status: number) { super(message) }
}

export async function databaseRequest<T>(path: string, method: 'GET' | 'POST' | 'PUT' | 'DELETE',
  body?: object, signal?: AbortSignal): Promise<T> {
  const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content
  if (!token) throw new Error('Recarregue a página para renovar a sessão.')
  const response = await fetch('/api/databases' + path, {
    method, signal, cache: 'no-store', body: JSON.stringify(body),
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
  }).catch(error => {
    if (signal?.aborted) throw error
    throw new Error('Sem comunicação com o MadHive. Confira a rede e tente novamente.')
  })
  if (!signal?.aborted) checkSession(response)
  if (!response.ok) {
    const problem = await response.json().catch(() => null)
    const detail = problem?.errors ? Object.values<string[]>(problem.errors)[0]?.[0] : null
    const unavailable = response.status === 503 ? 'Serviço indisponível. Verifique o servidor MySQL, a porta e o driver.'
      : response.status === 504 ? 'Consulta demorada. Reduza o conjunto de dados e tente novamente.' : undefined
    throw new DatabaseError(detail || (response.status < 500 && problem?.message) || unavailable
      || 'Não foi possível acessar o banco de dados. Verifique a conexão e tente novamente.', response.status)
  }
  return response.status === 204 ? undefined as T : response.json()
}

export function readCatalog<T>(target: DbConnection, action: 'schemas' | 'objects' | 'diagram' | 'structure' | 'rows' | 'extras',
  data: Record<string, unknown>, signal?: AbortSignal) {
  return databaseRequest<T>(profilePath(target.id) + '/' + action, 'POST',
    { ...data, revision: target.revision, projectId: target.projectId }, signal)
}

export function readObject<T>(target: DbObject, action: 'structure' | 'rows' | 'extras',
  data: Record<string, unknown> = {}, signal?: AbortSignal): Promise<T> {
  return readCatalog<T>(target, action, { ...data, schema: target.schema, object: target.object }, signal)
}
