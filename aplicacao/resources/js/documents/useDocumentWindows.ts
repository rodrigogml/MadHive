import { computed, ref, shallowReactive } from 'vue'
import type { InjectionKey } from 'vue'
import type { EditableContent } from './documentsApi'
import type { DocumentFormat, DocumentTarget } from './documentFormats'
import type { ConflictSession } from './editorConflict'

export type DocumentId = `document-${number}`
/** Texto nulo sem aviso representa um arquivo ausente. Uma string vazia representa um arquivo vazio. */
export type ComparisonSide = { name: string; label: string; text: string | null; notice?: string; size?: number; image?: string }
export type DocumentComparison = {
  projectId: string; key: string; before: ComparisonSide; after: ComparisonSide
  conflict?: ConflictSession
  positionKey?: string
  external?: (signal: AbortSignal) => Promise<string>
  preparation?: { source: 'staged' | 'disk'; apply(text: string | null, restore: boolean): Promise<string> }
}
export type OpenDocument = {
  projectId: string
  path: string
  name: string
  format: DocumentFormat
  /** Só a troca explícita de leitor recria a tela. Salvar como preserva a edição em andamento. */
  readerKey?: number
  asText?: boolean
  untitled?: boolean
  comparison?: DocumentComparison
  heading?: { fragment: string }
  issue?: 'missing' | 'collision' | 'uncertain' | 'format'
}

export type DocumentEdit = {
  readonly dirty: boolean
  readonly saving: boolean
  readonly error: string
  readDraft?(): string
  save(): Promise<boolean>
  finish(): void
}
export type EditedTab = { id: DocumentId; title: string; edit: DocumentEdit }
type BatchResult = { saved: number; stopped?: { id: DocumentId; title: string; error: string } }
export type SaveAs = (id: DocumentId, text: string, bom: boolean) => Promise<EditableContent | undefined>
export const saveAsKey: InjectionKey<SaveAs> = Symbol('saveAs')

export type EditScope = (document: OpenDocument, id: DocumentId) => boolean
export type ProtectEdits = (action: string, scope?: EditScope) => Promise<boolean>
export const protectEditsKey: InjectionKey<ProtectEdits> = Symbol('protectEdits')

export type DocumentSession = ReturnType<typeof useDocumentWindows>

/** Acrescenta somente as pastas necessárias para distinguir homônimos. */
function describeTabs(documents: Map<DocumentId, OpenDocument>) {
  const entries = Array.from(documents, ([id, document]) => {
    const { path, name, comparison } = document
    if (comparison) {
      const { before, after } = comparison
      if (comparison.conflict) {
        return { id, document, title: 'Resolver conflito · ' + after.name, label: name + ' · Conflito' }
      }
      const files = before.name === after.name ? after.name : before.name + ' → ' + after.name
      const versions = before.label + ' → ' + after.label
      return { id, document, title: 'Comparar ' + files + ' · ' + versions, label: name + ' · ' + versions }
    }
    return { id, document, title: path && !document.untitled ? path + '/' + name : name }
  })
  const suffixes = new Map<string, number>()
  for (const { title, document } of entries) {
    if (document.comparison) continue
    let suffix = title
    while (true) {
      suffixes.set(suffix, (suffixes.get(suffix) ?? 0) + 1)
      const separator = suffix.indexOf('/')
      if (separator === -1) break
      suffix = suffix.slice(separator + 1)
    }
  }
  return entries.map(entry => {
    if (entry.label) return { ...entry, label: entry.label }
    let label = entry.document.name
    if (!entry.document.untitled && entry.document.path && suffixes.get(label)! > 1) {
      for (const folder of entry.document.path.split('/').reverse()) {
        label = folder + '/' + label
        if (suffixes.get(label) === 1) break
      }
    }
    return { ...entry, label }
  })
}

/** A sessão pertence à raiz atual. Os leitores vivem só enquanto a janela estiver aberta. */
export function useDocumentWindows() {
  const documents = shallowReactive(new Map<DocumentId, OpenDocument>())
  const initial = new Map<DocumentId, EditableContent>()
  const edits = shallowReactive(new Map<DocumentId, DocumentEdit>())
  const descriptions = computed(() => describeTabs(documents))
  const tabs = computed(() => descriptions.value.map(tab => ({ ...tab, dirty: !!edits.get(tab.id)?.dirty })))
  const dirty = computed(() => tabs.value.some(tab => tab.dirty))
  const drafts = computed(() => {
    const pending = new Map<string, DocumentId>()
    for (const { id, document, dirty } of tabs.value) {
      if (!dirty || document.untitled || document.comparison) continue
      const { path, name } = document
      pending.set(path ? path + '/' + name : name, id)
    }
    return pending
  })
  const dirtyPaths = computed(() => Array.from(drafts.value.keys()))
  const savingAll = ref(false)
  const saving = computed(() => savingAll.value || Array.from(edits.values()).some(edit => edit.saving))
  const current = ref<DocumentId>()
  const selected = computed(() => tabs.value.find(tab => tab.id === current.value))
  let sequence = 0
  let unnamed = 0
  let history: DocumentId[] = []
  let recent: DocumentId[] = []

  function readDraft(path: string) {
    const id = drafts.value.get(path)
    return id && edits.get(id)?.readDraft?.()
  }

  function editedTabs(scope?: EditScope): EditedTab[] {
    return tabs.value.flatMap(({ id, title, document }) => {
      const edit = edits.get(id)
      if (!edit || (scope && !scope(document, id))) return []
      return [{ id, title: document.untitled ? title + ' (rascunho)' : title, edit }]
    })
  }

  /** Grava na ordem das abas, sem encerrar edições. Um cancelamento ou erro interrompe o lote. */
  async function savePending(items = editedTabs()): Promise<BatchResult | undefined> {
    if (saving.value) return
    savingAll.value = true
    let saved = 0
    try {
      for (const { id, title, edit } of items) {
        if (!edit.dirty) continue
        if (!await edit.save()) return { saved, stopped: { id, title, error: edit.error } }
        saved++
      }
      return { saved }
    } finally {
      savingAll.value = false
    }
  }

  function select(id: DocumentId, remember = true) {
    if (!documents.has(id) || current.value === id) return
    if (remember && current.value) {
      history = [...history.filter(other => other !== id && other !== current.value), current.value]
    }
    recent = [...recent.filter(other => other !== id), id]
    current.value = id
  }

  function register(projectId: string, { path, name, fragment, asText }: DocumentTarget, format: DocumentFormat): DocumentId {
    const heading = fragment === undefined ? undefined : { fragment }
    for (const [id, document] of documents) {
      if (document.untitled || document.comparison || document.projectId !== projectId || document.path !== path || document.name !== name) continue
      if (!document.issue && !edits.has(id)) {
        if (format !== document.format) {
          documents.set(id, { projectId, path, name, format, heading, asText, readerKey: (document.readerKey ?? 0) + 1 })
        } else if (heading) documents.set(id, { ...document, heading })
      }
      select(id)
      return id
    }
    const id: DocumentId = `document-${++sequence}`
    documents.set(id, { projectId, path, name, format, heading, asText })
    select(id)
    return id
  }

  /** A chave identifica o par de versões. Reabrir atualiza a comparação sem tocar na aba do arquivo. */
  function openComparison(comparison: DocumentComparison) {
    const { projectId, key, before, after, conflict } = comparison
    const matching = tabs.value.find(({ document }) => document.projectId === projectId && document.comparison?.key === key)
      // Um novo passo do rebase pode parar no mesmo caminho com revisões diferentes.
      // Só reciclamos a aba anterior quando ela não possui um resultado em edição.
      ?? (conflict && tabs.value.find(({ document, dirty }) => {
        const previous = document.comparison?.conflict
        return !dirty && document.projectId === projectId && previous?.root === conflict.root && previous.path === conflict.path
      }))
    const id: DocumentId = matching?.id ?? `document-${++sequence}`
    const path = after.name || before.name
    const name = path.slice(path.lastIndexOf('/') + 1)
    documents.set(id, { projectId, path: '', name, format: 'text', comparison })
    select(id)
    return id
  }

  /** Um rascunho local não reserva um nome na pasta. O caminho só sugere o destino inicial. */
  function newDraft(projectId: string) {
    const id: DocumentId = `document-${++sequence}`
    const path = selected.value?.document.path ?? ''
    let name: string
    do name = 'Sem título ' + ++unnamed
    while (tabs.value.some(tab => tab.title === name))
    documents.set(id, { projectId, path, name, untitled: true, format: 'text' })
    select(id)
    return id
  }

  function goBack() {
    const id = history.pop()
    if (!id) return false
    select(id, false)
    return true
  }

  function remove(id: DocumentId) {
    initial.delete(id)
    edits.delete(id)
    documents.delete(id)
    recent = recent.filter(other => other !== id)
    history = history.filter(other => other !== id)
    if (current.value === id) {
      current.value = recent.at(-1)
      history = history.filter(other => other !== current.value)
    }
  }

  /** Uma âncora já atendida não deve disparar outra navegação ao reabrir a janela. */
  function suspend() {
    initial.clear()
    edits.clear()
    history = []
    for (const [id, document] of documents) {
      if (document.untitled || document.comparison) remove(id)
      else if (document.heading) documents.set(id, { ...document, heading: undefined })
    }
  }

  function clear() {
    current.value = undefined
    initial.clear()
    unnamed = 0
    history = []
    recent = []
    edits.clear()
    documents.clear()
  }

  return {
    documents, initial, newDraft, openComparison, edits, dirty, dirtyPaths, readDraft, saving, savingAll, editedTabs, savePending,
    tabs, current, selected, register, select, remove, goBack, suspend, clear,
  }
}
