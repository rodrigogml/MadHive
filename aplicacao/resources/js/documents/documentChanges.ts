import { entryKey, selectedFolder } from '../workspace/projectFileSelection.ts'
import type { ConflictAction, FileAction, FileEntry, FileResult } from '../workspace/projectFilesApi'
import { documentFormat } from './documentFormats.ts'
import type { DocumentId, OpenDocument } from './useDocumentWindows'

type Change = { from: string; directory: boolean } & (
  | { kind: 'move'; to: string }
  | { kind: 'missing' | 'uncertain' }
)
export type DocumentChanges = { projectId: string; items: Change[] }

/** Associa cada resultado à origem da seleção, inclusive em buscas com arquivos homônimos. */
export function operationChanges(
  projectId: string, entries: FileEntry[], results: FileResult[], action: FileAction,
  destination: string, conflict?: ConflictAction,
): DocumentChanges {
  const items: Change[] = []
  const confirmed = new Map(results.map(result => [entryKey(result), result]))
  for (const entry of entries) {
    const from = entryKey(entry)
    const directory = entry.type === 'directory'
    const result = confirmed.get(from)
    if (result?.status === 'failed' || result?.status === 'skipped') continue
    const done = result?.status === 'done'
    if (action === 'delete') {
      items.push({ from, directory, kind: done ? 'missing' : 'uncertain' })
      continue
    }
    // Em uma substituição, o destino anterior pode ser uma pasta mesmo quando a origem é arquivo.
    if (conflict === 'replace' && (action === 'copy' || !done)) {
      items.push({ kind: 'uncertain', from: entryKey({ path: destination, name: entry.name }), directory: true })
    }
    if (action === 'copy') continue
    const name = conflict === 'rename' ? result?.destinationName : entry.name
    if (!done || !name || name === '.' || name === '..' || /[\\/\0]/.test(name)) {
      items.push({ from, directory, kind: 'uncertain' })
    } else {
      items.push({ from, directory, kind: 'move', to: entryKey({ path: destination, name }) })
    }
  }
  return { projectId, items }
}

/** Mantém a identidade do leitor. A nova extensão só muda o modo de leitura por decisão do usuário. */
function relocated(document: OpenDocument, target: string, occupied: Set<string>): OpenDocument {
  if (occupied.has(target)) return { ...document, issue: 'collision' }
  const slash = target.lastIndexOf('/')
  const path = slash < 0 ? '' : target.slice(0, slash)
  const name = target.slice(slash + 1)
  // A consulta hexadecimal também passa pelos bloqueios de nomes e extensões sensíveis.
  if (!documentFormat(name, false, true)) return { ...document, issue: 'missing' }
  const format = documentFormat(name, document.asText, document.format === 'binary')
  const moved = { ...document, path, name }
  if (format !== document.format) moved.issue = 'format'
  else delete moved.issue
  return moved
}

/** Calcula o lote sobre os caminhos originais. Nenhuma aba é removida, relida ou reaproveitada por outra. */
function changedDocuments(documents: ReadonlyMap<DocumentId, OpenDocument>, { projectId, items }: DocumentChanges) {
  const sources = new Map(items.map(item => [item.from, item]))
  const folders = new Set(items.filter(item => item.directory).map(item => item.from))
  const destinations = new Set<string>()
  const occupied = new Set<string>()
  for (const item of items) {
    if (item.kind !== 'move') continue
    if (destinations.has(item.to)) occupied.add(item.to)
    destinations.add(item.to)
  }
  for (const document of documents.values()) {
    if (!document.untitled && !document.comparison && document.projectId === projectId) occupied.add(entryKey(document))
  }
  const changes = new Map<DocumentId, OpenDocument>()
  for (const [id, document] of documents) {
    if (document.untitled || document.comparison || document.projectId !== projectId || (document.issue && document.issue !== 'format')) continue
    const key = entryKey(document)
    const source = sources.get(key) ?? sources.get(selectedFolder(document.path, folders))
    if (source?.kind === 'move') {
      const target = source.to + key.slice(source.from.length)
      if (target !== key) changes.set(id, relocated(document, target, occupied))
    } else if (source || selectedFolder(key, destinations)) {
      changes.set(id, { ...document, issue: source?.kind ?? 'uncertain' })
    }
  }
  return changes
}

/** Publica apenas as mudanças calculadas, preservando a ordem e as referências das demais abas. */
export function applyDocumentChanges(documents: Map<DocumentId, OpenDocument>, changes: DocumentChanges) {
  for (const [id, next] of changedDocuments(documents, changes)) documents.set(id, next)
}
