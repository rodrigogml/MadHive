import { fileError, postProjectFiles } from '../workspace/projectFilesApi'
import { parseBinary, type Catalog, type HexContent } from './binaryPreview'
import { parseMedia, type MediaContent } from './mediaPreview'
import { parsePackage, type PackageContent } from './packagePreview'
import type { OpenDocument } from './useDocumentWindows'

/** Intervalo de bytes [start, end) do arquivo na versão indicada. */
export type TextPage = { start: number; end: number; size: number; version: string }
export type TextRequest = { offset?: number; before?: number; version?: string; encoding?: string }
export type TextContent = { editVersion?: string; kind: 'text'; text: string; encoding?: string; page?: TextPage }
export type DocumentContent = TextContent
  | { editVersion?: string; kind: 'markdown'; text: string; html: string; encoding?: string }
  | { kind: 'pdf'; data: Uint8Array }
export type BinaryContent = MediaContent | ((HexContent | Catalog | PackageContent) & { version: string })
export type BinaryPage = { sheet?: number; offset?: number }

export function isBinaryContent(value: DocumentContent | BinaryContent): value is BinaryContent {
  return value.kind !== 'text' && value.kind !== 'markdown' && value.kind !== 'pdf'
}

export type EditableContent = Exclude<DocumentContent, { kind: 'pdf' }> & { editVersion: string }

export function canSaveAs(content?: DocumentContent): content is Exclude<DocumentContent, { kind: 'pdf' }> {
  return !!content && content.kind !== 'pdf' && (content.kind !== 'text' || !content.page)
    && (!content.encoding || content.encoding === 'utf-8')
}

export function editable(content?: DocumentContent): content is EditableContent {
  return !!content && content.kind !== 'pdf' && !!content.editVersion && (content.kind !== 'text' || !content.page)
}

export class EncodingError extends Error {}
export class DocumentConflict extends Error {}

export async function preview(project: string, path: string, name: string, signal: AbortSignal, options?: object, keepDraft = false) {
  const endpoint = '/api/projects/' + encodeURIComponent(project) + '/files/preview'
  const response = await postProjectFiles(endpoint, { path, name, ...options }, signal, keepDraft ? 'keepDraft' : 'reload')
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

/** A detecção usa a própria resposta de leitura. O nome só admite troca de leitor no modo automático. */
export async function readDocument(
  { projectId, path, name, format, asText }: OpenDocument, signal: AbortSignal,
  options: TextRequest & BinaryPage & { asHex?: boolean } = {}, keepDraft = false,
): Promise<DocumentContent | BinaryContent> {
  const expected = options.asHex ? 'binary' : format
  const media = expected === 'image' || expected === 'media' || expected === 'font'
  const response = await preview(projectId, path, name, signal, expected === 'pdf' || media ? undefined : {
    paged: true, asText: asText || undefined, ...options, asHex: expected === 'binary' || undefined,
  }, keepDraft)
  const type = response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase()
  const auto = expected === 'auto'
  const invalid = new Error('O conteúdo recebido não corresponde ao formato do arquivo.')
  if (expected === 'pdf' || (auto && type === 'application/pdf')) {
    if (type !== 'application/pdf') throw invalid
    return { kind: 'pdf', data: new Uint8Array(await response.arrayBuffer()) }
  }
  if (media || (expected === 'auto' && type !== 'application/json')) return parseMedia(response, expected)

  const content = await response.json()
  if (expected === 'text' || expected === 'markdown' || (auto && content?.kind === 'text')) {
    const editVersion = response.headers.get('X-Edit-Version') || undefined
    if (typeof content?.text === 'string') {
      if (content.kind === 'markdown' && expected === 'markdown' && typeof content.html === 'string') return { ...content, editVersion }
      if (content.kind === 'text' && (expected !== 'markdown' || content.page)) {
        const page: TextPage | undefined = content.page
        if (!page || ([page.start, page.end, page.size].every(Number.isSafeInteger) && page.start >= 0
          && page.end > page.start && page.end <= page.size && typeof page.version === 'string' && page.version)) {
          return { ...content, editVersion: page ? undefined : editVersion }
        }
      }
    }
    throw invalid
  }

  const result = content?.kind === 'spreadsheet' || content?.kind === 'archive' ? parsePackage(content) : parseBinary(content)
  if ((!auto && result.kind !== expected) || result.offset !== (options.offset ?? 0)
    || (result.kind === 'spreadsheet' && result.sheet !== (options.sheet ?? 0))) {
    throw new Error('O conteúdo recebido não corresponde à página solicitada.')
  }
  const version = response.headers.get('X-Preview-Version')
  if (!version || (options.version && version !== options.version)) throw new Error('Versão inesperada. Atualize o arquivo.')
  if (result.kind === 'binary') result.limited = response.headers.get('X-Preview-Fallback') === '413'
  return { ...result, version }
}

export type ExistingDestination = { version: string; bom: boolean }

/** A resposta atualiza a base da próxima gravação e a prévia sem uma segunda leitura do caminho. */
export async function saveDocument(
  { projectId, path, name, asText, format }: OpenDocument, { version, bom }: ExistingDestination, text: string,
): Promise<EditableContent> {
  const endpoint = '/api/projects/' + encodeURIComponent(projectId) + '/files/save'
  const response = await postProjectFiles(endpoint, { path, name, asText: format === 'auto' || asText, text, version }, undefined, 'keepDraft')
  if (response.status === 409) throw new DocumentConflict((await fileError(response)).message)
  if (!response.ok) throw await fileError(response)
  return confirmed(response, format === 'auto' ? 'text' : format, bom ? '\uFEFF' + text : text)
}

/** A primeira tentativa nunca substitui um item. A versão só será usada após confirmação explícita. */
export async function createDocument(
  { projectId, path, name, asText, format }: OpenDocument, text: string,
): Promise<EditableContent | ExistingDestination> {
  const endpoint = '/api/projects/' + encodeURIComponent(projectId) + '/files/create'
  const response = await postProjectFiles(endpoint, { path, name, asText, text }, undefined, 'keepDraft')
  if (response.status === 409) {
    const version = response.headers.get('X-Edit-Version')
    if (version) {
      const { bom } = await response.json()
      if (typeof bom === 'boolean') return { version, bom }
      throw new Error('Já existe um item com esse nome. Escolha outro nome.')
    }
  }
  if (!response.ok) throw await fileError(response)
  return confirmed(response, format, text)
}

async function confirmed(response: Response, format: string, text: string): Promise<EditableContent> {
  const editVersion = response.headers.get('X-Edit-Version')
  const result = await response.json()
  if (!editVersion || result?.kind !== format || result.text !== text
    || result.page || (result.kind === 'markdown' && typeof result.html !== 'string')) {
    throw new Error('Não foi possível confirmar a versão gravada. Confira o arquivo antes de tentar novamente.')
  }
  return { ...result, editVersion }
}

export async function readDocumentImage(project: string, path: string, name: string, signal: AbortSignal) {
  const response = await preview(project, path, name, signal)
  if (!/^image\/(png|jpeg|webp|gif)$/i.test(response.headers.get('Content-Type')?.split(';')[0] ?? '')) {
    throw new Error('Imagem indisponível.')
  }
  return response.blob()
}
