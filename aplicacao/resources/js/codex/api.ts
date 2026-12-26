import { checkSession } from '../access/session'

export interface CodexSettings {
  model: string | null
  effort: string | null
  timeout: number
  serviceTier: string | null
  reasoningSummary: 'none' | 'auto' | 'concise' | 'detailed'
  showComments: boolean
  showExecution: boolean
}

export interface CodexStatus {
  version: string | null
  executable: string | null
  installationId: string
  source: 'path' | 'managed' | 'missing'
  authenticated: boolean
  email: string | null
  workspace: string
  defaultModel: string | null
  models: {
    id: string; label: string; efforts: string[]; defaultEffort: string | null
    serviceTiers: { id: string; label: string }[]
  }[]
  settings: CodexSettings
  managedVersion: string | null
  sharedExecutable: string | null
  ready: boolean
}

export interface ManagedInstallation {
  id: string
  version: string
}

export interface CodexInstallations {
  system: boolean
  shared: string[]
  managed: ManagedInstallation[]
}

export interface UsageWindow {
  kind: 'primary' | 'secondary'
  used_percent: number | null
  duration_minutes: number | null
  resets_at: number | null
}

export interface UsageBucket {
  name: string
  plan: string | null
  windows: UsageWindow[]
  has_credits: boolean | null
  unlimited_credits: boolean | null
  credit_balance: string | null
  block_reason: string | null
}

export interface RenewalCredit {
  title: string
  expires_at: number | null
  expiry_known: boolean
  selection: string | null
}

export type CodexUsageReport = { status: 'unavailable' | 'unsupported' | 'signed_out' } | {
  status: 'available'
  buckets: UsageBucket[]
  ordinary_usage_allowed: boolean | null
  ordinary_usage_block_reason: string | null
  reset_credits: RenewalCredit[] | null
  available_reset_credits: number | null
  reset_window_exhausted: boolean
  reset_block_reason: string | null
}

export interface CodexLogin {
  id: string
  state: 'starting' | 'waiting' | 'success' | 'error' | 'expired' | 'cancelled'
  url?: string
  code?: string
  message?: string
}

export type Progress = (step: string) => void

/** Aceita eventos divididos entre leituras e exige um resultado final explícito. */
async function readOperation<T>(stream: ReadableStream<Uint8Array>, progress: Progress): Promise<T> {
  const reader = stream.getReader()
  const decoder = new TextDecoder()
  let pending = ''
  try {
    while (true) {
      const { done, value } = await reader.read()
      if (done) break
      pending += decoder.decode(value, { stream: true })
      const lines = pending.split('\n')
      pending = lines.pop()!
      for (const line of lines) {
        if (!line.trim()) continue
        let event
        try {
          event = JSON.parse(line)
        } catch {
          throw new Error('O servidor enviou uma resposta inválida. Recarregue o painel para conferir a instalação.')
        }
        if (event?.error) throw new Error(event.error)
        if (event?.result) return event.result
        if (event?.step) progress(event.step)
      }
    }
    throw new Error('A transmissão terminou sem confirmar o resultado. Recarregue o painel antes de repetir a operação.')
  } finally {
    reader.releaseLock()
  }
}

async function request<T>(path: string, body?: object, installationId?: string, progress?: Progress): Promise<T> {
  const headers = new Headers({ Accept: 'application/json' })
  if (progress) headers.set('Accept', 'application/x-ndjson, application/json;q=0.9')
  if (installationId) headers.set('X-Codex-Installation', installationId)
  if (body) {
    const token = document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content
    if (!token) throw new Error('Recarregue a página para renovar a sessão.')
    headers.set('Content-Type', 'application/json')
    headers.set('X-CSRF-TOKEN', token)
  }
  const response = await fetch('/api/codex' + path, {
    method: body ? 'POST' : 'GET',
    headers,
    body: JSON.stringify(body),
  })
  checkSession(response)
  if (response.ok && progress && response.body && response.headers.get('Content-Type')?.includes('application/x-ndjson')) {
    return readOperation<T>(response.body, progress)
  }
  const data = await response.json().catch(() => null)
  if (!response.ok || !data) {
    const fallback = response.status === 403 ? 'O servidor recusou a solicitação. Confira o endereço de acesso ao MadHive.'
      : 'Não foi possível ' + (body ? 'confirmar a operação' : 'consultar o Codex CLI') + ' (HTTP ' + response.status + ').'
    throw new Error(data?.message || fallback)
  }
  return data
}

export const codex = {
  diagnose: () => request<CodexStatus>(''),
  usage: (installationId: string) => request<CodexUsageReport>('/usage', undefined, installationId),
  redeem: (installationId: string, selection: string) =>
    request<{ message: string }>('/usage/redeem', { installationId, selection }),
  save: (settings: CodexSettings) => request<CodexStatus>('', settings),
  release: (installationId?: string) => request<{ version: string }>('/release', undefined, installationId),
  upgrade: (installationId: string, version: string, progress: Progress) =>
    request<CodexStatus>('/update', { installationId, version }, undefined, progress),
  installations: () => request<CodexInstallations>('/installations'),
  useManaged: (installation: ManagedInstallation) => request<CodexStatus>('/managed', installation),
  remove: (installation: ManagedInstallation) => request<CodexInstallations>('/managed/remove', installation),
  login: (installationId: string) => request<CodexLogin>('/login', { installationId }),
  loginStatus: (id: string) => request<CodexLogin>('/login/' + encodeURIComponent(id)),
  cancelLogin: (id: string) => request<CodexLogin>('/login/' + encodeURIComponent(id) + '/cancel', {}),
  logout: (installationId: string) => request<CodexStatus>('/logout', { installationId }),
  install: (version: string, progress: Progress) => request<CodexStatus>('/install', { version }, undefined, progress),
  useSystem: (executable?: string) => request<CodexStatus>('/system', executable ? { executable } : {}),
}

export function isNewer(version: string, current: string) {
  const comparison = version.localeCompare(current.split(/[-+]/)[0], 'en', { numeric: true })
  return comparison > 0 || (comparison === 0 && current.includes('-'))
}

export function errorMessage(error: unknown) {
  return error instanceof Error && !(error instanceof TypeError) ? error.message : 'Não foi possível acessar o servidor.'
}
