import { fileError, postProjectFiles } from '../workspace/projectFilesApi'
import type { OpenDocument } from './useDocumentWindows'

/** Intervalo de bytes [start, end) do arquivo na versão indicada. */
export type TextPage = { start: number; end: number; size: number; version: string }
export type TextRequest = { offset?: number; before?: number; version?: string; encoding?: string }
export type TextContent = { kind: 'text'; text: string; encoding?: string; page?: TextPage }
export type DocumentContent = TextContent
  | { kind: 'markdown'; text: string; html: string; encoding?: string }
  | { kind: 'pdf'; data: Uint8Array }

export class EncodingError extends Error {}

export async function preview(project: string, path: string, name: string, signal: AbortSignal, options?: object) {
  const endpoint = '/api/projects/' + encodeURIComponent(project) + '/files/preview'
  const response = await postProjectFiles(endpoint, { path, name, ...options }, signal)
  if (response.status === 415) {
    const error = await response.json().catch(() => null)
    if (error?.code === 'encoding') throw new EncodingError(error.message)
    throw new Error(error?.message ?? 'Este formato não tem visualização disponível.')
  }
  if (response.status === 413) {
    const error = await response.json().catch(() => null)
    throw new Error(error?.message ?? 'O arquivo ultrapassa o limite de visualização. Use Baixar para consultá-lo.')
  }
  if (!response.ok) throw await fileError(response)
  return response
}

export async function readDocument(
  { projectId, path, name, format, asText }: OpenDocument, signal: AbortSignal, options: TextRequest = {},
): Promise<DocumentContent> {
  const response = await preview(projectId, path, name, signal, format === 'pdf' ? undefined : { paged: true, asText, ...options })
  if (format === 'pdf') {
    if (response.headers.get('Content-Type')?.split(';')[0] === 'application/pdf') {
      return { kind: 'pdf', data: new Uint8Array(await response.arrayBuffer()) }
    }
  } else {
    const content = await response.json()
    if (typeof content?.text === 'string') {
      if (content.kind === 'markdown' && format === 'markdown' && typeof content.html === 'string') return content
      if (content.kind === 'text' && (format === 'text' || content.page)) {
        const page: TextPage | undefined = content.page
        if (!page || ([page.start, page.end, page.size].every(Number.isSafeInteger) && page.start >= 0
          && page.end > page.start && page.end <= page.size && typeof page.version === 'string' && page.version)) {
          return content
        }
      }
    }
  }
  throw new Error('O conteúdo recebido não corresponde ao formato do arquivo.')
}

export async function readDocumentImage(project: string, path: string, name: string, signal: AbortSignal) {
  const response = await preview(project, path, name, signal)
  if (!/^image\/(png|jpeg|webp|gif)$/i.test(response.headers.get('Content-Type')?.split(';')[0] ?? '')) {
    throw new Error('Imagem indisponível.')
  }
  return response.blob()
}
