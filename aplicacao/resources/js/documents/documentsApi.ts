import { fileError, postProjectFiles } from '../workspace/projectFilesApi'
import type { OpenDocument } from './useDocumentWindows'

export type DocumentContent =
  | { kind: 'text'; text: string }
  | { kind: 'markdown'; text: string; html: string }
  | { kind: 'pdf'; data: Uint8Array }

async function preview(project: string, path: string, name: string, signal: AbortSignal) {
  const endpoint = '/api/projects/' + encodeURIComponent(project) + '/files/preview'
  const response = await postProjectFiles(endpoint, { path, name }, signal)
  if (response.status === 413) {
    const error = await response.json().catch(() => null)
    throw new Error(error?.message ?? 'O arquivo ultrapassa o limite de visualização. Use Baixar para consultá-lo.')
  }
  if (!response.ok) throw await fileError(response)
  return response
}

export async function readDocument({ projectId, path, name, format }: OpenDocument, signal: AbortSignal): Promise<DocumentContent> {
  const response = await preview(projectId, path, name, signal)
  if (format === 'pdf') {
    if (response.headers.get('Content-Type')?.split(';')[0] === 'application/pdf') {
      return { kind: 'pdf', data: new Uint8Array(await response.arrayBuffer()) }
    }
  } else {
    const content = await response.json()
    if (content?.kind === format && typeof content.text === 'string'
      && (format === 'text' || typeof content.html === 'string')) return content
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
