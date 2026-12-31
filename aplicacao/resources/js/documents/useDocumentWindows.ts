import { shallowReactive } from 'vue'
import type { DocumentFormat, DocumentTarget } from './documentFormats'

export type DocumentId = `document-${number}`
export type OpenDocument = {
  projectId: string
  path: string
  name: string
  format: DocumentFormat
  asText?: boolean
  heading?: { fragment: string }
}

/** O id usado no DOM independe do nome do arquivo. Só um novo vínculo solicita reposicionar a leitura. */
export function useDocumentWindows() {
  const documents = shallowReactive(new Map<string, OpenDocument>())
  let sequence = 0

  function register(projectId: string, { path, name, fragment, asText }: DocumentTarget, format: DocumentFormat): DocumentId {
    const heading = fragment === undefined ? undefined : { fragment }
    for (const [id, current] of documents) {
      if (current.projectId === projectId && current.path === path && current.name === name) {
        if (format !== current.format) documents.set(id, { projectId, path, name, format, heading, asText })
        else if (heading) documents.set(id, { ...current, heading })
        return id as DocumentId
      }
    }
    const id: DocumentId = `document-${++sequence}`
    documents.set(id, { projectId, path, name, format, heading, asText })
    return id
  }

  return { documents, register }
}
